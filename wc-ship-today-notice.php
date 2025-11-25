<?php

/**
 * Plugin Name: Powiadomienie o wysyłce dziś
 * Description: Wyświetla powiadomienie "wyślij dziś, jeśli zamówienie zostanie złożone przed upływem terminu". Użycie przez shortcode [ship_today_notice].
 * Version: 1.0.0
 * Author: MS-M.pl, Studio Zaiste
 * Text Domain: wc-ship-today-notice
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WC_Ship_Today_Notice
{
    const OPTION_KEY = 'wc_ship_today_notice_options';
    const CRON_HOOK  = 'wc_ship_today_notice_cron_sync_holidays';
    const TABLE_NAME = 'wc_ship_today_notice_holidays';
    const WPML_DOMAIN = 'wc-ship-today-notice';

    public function __construct()
    {
        register_activation_hook(__FILE__, [$this, 'on_activate']);
        register_deactivation_hook(__FILE__, [$this, 'on_deactivate']);

        add_action('admin_menu', [$this, 'register_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);

        add_action('init', [$this, 'register_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);

        add_action(self::CRON_HOOK, [$this, 'cron_sync_holidays']);
        add_filter('cron_schedules', [$this, 'add_cron_schedules']);

        // WPML string registration on option update
        add_action('update_option_' . self::OPTION_KEY, [$this, 'wpml_register_strings'], 10, 2);

        add_action('wp_ajax_wc_ship_today_notice_get', [$this, 'ajax_get_notice']);
        add_action('wp_ajax_nopriv_wc_ship_today_notice_get', [$this, 'ajax_get_notice']);
    }

    /* ---------------------------------------------------------
     * Activation / Deactivation
     * --------------------------------------------------------- */
    public function on_activate()
    {
        $this->maybe_create_table();

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'every_four_months', self::CRON_HOOK);
        }
    }

    public function on_deactivate()
    {
        $timestamp = wp_next_scheduled(self::CRON_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::CRON_HOOK);
        }
    }

    public function add_cron_schedules($schedules)
    {
        $schedules['every_four_months'] = [
            'interval' => 4 * 30 * DAY_IN_SECONDS, // ~4 months; 3x per year
            'display'  => __('Every four months', 'wc-ship-today-notice')
        ];
        return $schedules;
    }

    private function maybe_create_table()
    {
        global $wpdb;

        $table = $wpdb->prefix . self::TABLE_NAME;
        $charset_collate = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            country_code VARCHAR(4) NOT NULL,
            holiday_date DATE NOT NULL,
            holiday_name VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY country_date (country_code, holiday_date)
        ) {$charset_collate};";

        dbDelta($sql);
    }

    /* ---------------------------------------------------------
     * Admin Menu / Settings
     * --------------------------------------------------------- */
    public function register_admin_menu()
    {
        add_submenu_page(
            'woocommerce',
            __('Ship Today Notice', 'wc-ship-today-notice'),
            __('Ship Today Notice', 'wc-ship-today-notice'),
            'manage_woocommerce',
            'wc-ship-today-notice',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings()
    {
        register_setting(self::OPTION_KEY, self::OPTION_KEY, [$this, 'sanitize_options']);

        add_settings_section(
            'wc_ship_today_main',
            __('Main settings', 'wc-ship-today-notice'),
            '__return_false',
            'wc-ship-today-notice'
        );

        add_settings_field('cutoff_time', __('Cutoff time (HH:MM)', 'wc-ship-today-notice'), [$this, 'field_cutoff_time'], 'wc-ship-today-notice', 'wc_ship_today_main');
        add_settings_field('delivery_days', __('Delivery weekdays', 'wc-ship-today-notice'), [$this, 'field_delivery_days'], 'wc-ship-today-notice', 'wc_ship_today_main');
        add_settings_field('excluded_dates', __('Excluded dates (dd-mm-yyyy, comma separated)', 'wc-ship-today-notice'), [$this, 'field_excluded_dates'], 'wc-ship-today-notice', 'wc_ship_today_main');

        add_settings_section(
            'wc_ship_today_holidays',
            __('Public holidays API', 'wc-ship-today-notice'),
            '__return_false',
            'wc-ship-today-notice'
        );

        add_settings_field('country_code', __('Country ISO code', 'wc-ship-today-notice'), [$this, 'field_country_code'], 'wc-ship-today-notice', 'wc_ship_today_holidays');
        add_settings_field('language_code', __('Language ISO code', 'wc-ship-today-notice'), [$this, 'field_language_code'], 'wc-ship-today-notice', 'wc_ship_today_holidays');
        add_settings_field('manual_sync', __('Manual fetch holidays', 'wc-ship-today-notice'), [$this, 'field_manual_sync'], 'wc-ship-today-notice', 'wc_ship_today_holidays');

        add_settings_section(
            'wc_ship_today_texts',
            __('Frontend texts', 'wc-ship-today-notice'),
            '__return_false',
            'wc-ship-today-notice'
        );
        add_settings_field('text_before_cutoff', __('Text before cutoff', 'wc-ship-today-notice'), [$this, 'field_text_before_cutoff'], 'wc-ship-today-notice', 'wc_ship_today_texts');
        add_settings_field('text_after_cutoff', __('Text after cutoff', 'wc-ship-today-notice'), [$this, 'field_text_after_cutoff'], 'wc-ship-today-notice', 'wc_ship_today_texts');
        add_settings_field('text_not_shipping_day', __('Text when not a shipping day', 'wc-ship-today-notice'), [$this, 'field_text_not_shipping_day'], 'wc-ship-today-notice', 'wc_ship_today_texts');
    }

    public function sanitize_options($input)
    {
        $options = $this->get_options();

        $options['cutoff_time'] = preg_match('/^\d{2}:\d{2}$/', $input['cutoff_time'] ?? '') ? $input['cutoff_time'] : '14:00';

        $options['delivery_days'] = array_map('intval', $input['delivery_days'] ?? []);
        $options['excluded_dates'] = sanitize_text_field($input['excluded_dates'] ?? '');

        $options['country_code'] = strtoupper(sanitize_text_field($input['country_code'] ?? 'PL'));
        $options['language_code'] = strtoupper(sanitize_text_field($input['language_code'] ?? 'PL'));

        $options['text_before_cutoff'] = wp_kses_post($input['text_before_cutoff'] ?? '');
        $options['text_after_cutoff'] = wp_kses_post($input['text_after_cutoff'] ?? '');
        $options['text_not_shipping_day'] = wp_kses_post($input['text_not_shipping_day'] ?? '');

        return $options;
    }

    public function render_settings_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        // Manual sync action
        if (
            isset($_POST['wc_ship_today_manual_sync']) &&
            check_admin_referer('wc_ship_today_manual_sync', 'wc_ship_today_manual_sync_nonce')
        ) {
            $result = $this->fetch_and_store_holidays();
            add_settings_error(
                self::OPTION_KEY,
                'manual_sync',
                $result ? __('Holidays updated.', 'wc-ship-today-notice') : __('Failed to update holidays.', 'wc-ship-today-notice'),
                $result ? 'updated' : 'error'
            );
        }


        settings_errors(self::OPTION_KEY);
?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <form method="post" style="margin-top:18px;">
                <?php wp_nonce_field('wc_ship_today_manual_sync', 'wc_ship_today_manual_sync_nonce'); ?>
                <input type="hidden" name="wc_ship_today_manual_sync" value="1" />
                <?php submit_button(__('Fetch holidays now', 'wc-ship-today-notice'), 'secondary', 'submit', false); ?>
            </form>

            <form method="post" action="options.php">
                <?php
                settings_fields(self::OPTION_KEY);
                do_settings_sections('wc-ship-today-notice');
                submit_button();
                ?>
            </form>
        </div>
    <?php
    }

    private function get_options()
    {
        $defaults = [
            'cutoff_time' => '14:00',
            // ISO-8601 numeric: 1=Mon ... 7=Sun
            'delivery_days' => [1, 2, 3, 4, 5],
            'excluded_dates' => '',
            'country_code' => 'PL',
            'language_code' => 'PL',
            'text_before_cutoff' => __('Order within: {countdown} — we will ship today!', 'wc-ship-today-notice'),
            'text_after_cutoff' => __('We will ship tomorrow.', 'wc-ship-today-notice'),
            'text_not_shipping_day' => __('We will ship on the next business day.', 'wc-ship-today-notice'),
        ];

        $saved = get_option(self::OPTION_KEY, []);
        return wp_parse_args($saved, $defaults);
    }

    /* ---------------------------------------------------------
     * Settings fields
     * --------------------------------------------------------- */
    public function field_cutoff_time()
    {
        $o = $this->get_options();
        printf(
            '<input type="time" name="%s[cutoff_time]" value="%s" />',
            esc_attr(self::OPTION_KEY),
            esc_attr($o['cutoff_time'])
        );
    }

    public function field_delivery_days()
    {
        $o = $this->get_options();
        $days = [
            1 => __('Monday', 'wc-ship-today-notice'),
            2 => __('Tuesday', 'wc-ship-today-notice'),
            3 => __('Wednesday', 'wc-ship-today-notice'),
            4 => __('Thursday', 'wc-ship-today-notice'),
            5 => __('Friday', 'wc-ship-today-notice'),
            6 => __('Saturday', 'wc-ship-today-notice'),
            7 => __('Sunday', 'wc-ship-today-notice'),
        ];

        echo '<table class="widefat striped" style="max-width:420px">';
        echo '<thead><tr><th>' . esc_html__('Day', 'wc-ship-today-notice') . '</th><th>' . esc_html__('Shipping', 'wc-ship-today-notice') . '</th></tr></thead><tbody>';

        foreach ($days as $num => $label) {
            $checked = in_array($num, (array)$o['delivery_days'], true) ? 'checked' : '';
            printf(
                '<tr><td>%s</td><td><label><input type="checkbox" name="%s[delivery_days][]" value="%d" %s /></label></td></tr>',
                esc_html($label),
                esc_attr(self::OPTION_KEY),
                (int)$num,
                $checked
            );
        }

        echo '</tbody></table>';
    }

    public function field_excluded_dates()
    {
        $o = $this->get_options();
        printf(
            '<input type="text" class="regular-text" name="%s[excluded_dates]" value="%s" placeholder="24-12-2025, 31-12-2025" />',
            esc_attr(self::OPTION_KEY),
            esc_attr($o['excluded_dates'])
        );
        echo '<p class="description">' . esc_html__('These dates are excluded even if they are weekdays.', 'wc-ship-today-notice') . '</p>';
    }

    public function field_country_code()
    {
        $o = $this->get_options();
        printf(
            '<input type="text" name="%s[country_code]" value="%s" maxlength="2" style="width:60px;text-transform:uppercase" />',
            esc_attr(self::OPTION_KEY),
            esc_attr($o['country_code'])
        );
    }

    public function field_language_code()
    {
        $o = $this->get_options();
        printf(
            '<input type="text" name="%s[language_code]" value="%s" maxlength="2" style="width:60px;text-transform:uppercase" />',
            esc_attr(self::OPTION_KEY),
            esc_attr($o['language_code'])
        );
    }

    public function field_manual_sync()
    {
        echo '<p class="description">' . esc_html__('Use the button below to fetch holidays manually.', 'wc-ship-today-notice') . '</p>';
    }

    public function field_text_before_cutoff()
    {
        $o = $this->get_options();
        printf(
            '<textarea name="%s[text_before_cutoff]" rows="3" class="large-text">%s</textarea><p class="description">%s</p>',
            esc_attr(self::OPTION_KEY),
            esc_textarea($o['text_before_cutoff']),
            esc_html__('Available token: {countdown}', 'wc-ship-today-notice')
        );
    }

    public function field_text_after_cutoff()
    {
        $o = $this->get_options();
        printf(
            '<textarea name="%s[text_after_cutoff]" rows="3" class="large-text">%s</textarea>',
            esc_attr(self::OPTION_KEY),
            esc_textarea($o['text_after_cutoff'])
        );
    }

    public function field_text_not_shipping_day()
    {
        $o = $this->get_options();
        printf(
            '<textarea name="%s[text_not_shipping_day]" rows="3" class="large-text">%s</textarea>',
            esc_attr(self::OPTION_KEY),
            esc_textarea($o['text_not_shipping_day'])
        );
    }

    /* ---------------------------------------------------------
     * Holidays fetch + cron
     * --------------------------------------------------------- */
    public function cron_sync_holidays()
    {
        $this->fetch_and_store_holidays();
    }

    private function fetch_and_store_holidays()
    {
        $o = $this->get_options();

        $country = $o['country_code'];
        $lang    = $o['language_code'];

        $year = (int) wp_date('Y');
        $validFrom = $year . '-01-01';
        $validTo   = $year . '-12-31';

        $url = add_query_arg([
            'countryIsoCode'  => $country,
            'languageIsoCode' => $lang,
            'validFrom'       => $validFrom,
            'validTo'         => $validTo,
        ], 'https://openholidaysapi.org/PublicHolidays');

        $response = wp_remote_get($url, ['timeout' => 20]);
        if (is_wp_error($response)) {
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_NAME;

        // Remove current year for this country before insert
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE country_code = %s AND holiday_date BETWEEN %s AND %s",
                $country,
                $validFrom,
                $validTo
            )
        );

        foreach ($data as $row) {
            // The API returns date in ISO format under 'startDate' or 'date'
            $date = $row['startDate'] ?? $row['date'] ?? null;
            if (!$date) {
                continue;
            }

            $name = '';
            if (!empty($row['name']) && is_array($row['name'])) {
                // Try to find localized name
                foreach ($row['name'] as $n) {
                    if (($n['language'] ?? '') === $lang) {
                        $name = $n['text'] ?? '';
                        break;
                    }
                }
            }

            $wpdb->insert($table, [
                'country_code' => $country,
                'holiday_date' => $date,
                'holiday_name' => $name,
            ]);
        }

        return true;
    }

    private function is_holiday($date_ymd)
    {
        global $wpdb;
        $o = $this->get_options();
        $table = $wpdb->prefix . self::TABLE_NAME;

        $found = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE country_code = %s AND holiday_date = %s LIMIT 1",
                $o['country_code'],
                $date_ymd
            )
        );
        return !empty($found);
    }

    private function is_excluded_date($date_ymd)
    {
        $o = $this->get_options();
        if (empty($o['excluded_dates'])) {
            return false;
        }

        $items = array_map('trim', explode(',', $o['excluded_dates']));
        foreach ($items as $item) {
            $dt = DateTime::createFromFormat('d-m-Y', $item, wp_timezone());
            if ($dt && $dt->format('Y-m-d') === $date_ymd) {
                return true;
            }
        }
        return false;
    }

    private function is_shipping_weekday($date_ymd)
    {
        $o = $this->get_options();
        $dt = new DateTime($date_ymd, wp_timezone());
        $weekday = (int) $dt->format('N'); // 1..7
        return in_array($weekday, (array)$o['delivery_days'], true);
    }

    public function ajax_get_notice()
    {
        // optional nonce check (safe for public too)
        if (isset($_POST['nonce']) && !wp_verify_nonce($_POST['nonce'], 'wc_ship_today_notice_nonce')) {
            wp_send_json_error(['message' => 'Invalid nonce'], 403);
        }

        $o = $this->get_options();

        $now = new DateTime('now', wp_timezone());
        $todayYmd = $now->format('Y-m-d');

        $cutoff = DateTime::createFromFormat(
            'Y-m-d H:i',
            $todayYmd . ' ' . $o['cutoff_time'],
            wp_timezone()
        );

        if (!$cutoff) {
            $cutoff = (clone $now)->setTime(14, 0);
        }

        $isHoliday  = $this->is_holiday($todayYmd);
        $isExcluded = $this->is_excluded_date($todayYmd);
        $isWeekdayOk = $this->is_shipping_weekday($todayYmd);

        $shippingPossibleToday = $isWeekdayOk && !$isHoliday && !$isExcluded;
        $beforeCutoff = $now < $cutoff;

        $secondsLeft = max(0, $cutoff->getTimestamp() - $now->getTimestamp());

        // labels for countdown (WPML-translatable)
        $label_h = $this->t('label_hours', __('h', 'wc-ship-today-notice'));
        $label_m = $this->t('label_minutes', __('min', 'wc-ship-today-notice'));
        $label_s = $this->t('label_seconds', __('s', 'wc-ship-today-notice'));

        // choose text
        if ($shippingPossibleToday) {
            if ($beforeCutoff) {
                $text = $this->t('text_before_cutoff', $o['text_before_cutoff']);
            } else {
                $text = $this->t('text_after_cutoff', $o['text_after_cutoff']);
            }
        } else {
            $text = $this->t('text_not_shipping_day', $o['text_not_shipping_day']);
        }

        // return payload
        wp_send_json_success([
            'serverNow' => $now->getTimestamp(),
            'cutoffTs'  => $cutoff->getTimestamp(),
            'secondsLeft' => $secondsLeft,
            'shippingPossibleToday' => $shippingPossibleToday,
            'beforeCutoff' => $beforeCutoff,
            'html' => $text, // contains {countdown} token
            'labels' => [
                'h' => $label_h,
                'm' => $label_m,
                's' => $label_s,
            ],
        ]);
    }


    /* ---------------------------------------------------------
     * Shortcode + frontend logic
     * --------------------------------------------------------- */
    public function register_shortcode()
    {
        add_shortcode('ship_today_notice', [$this, 'shortcode_output']);
    }

    public function register_assets()
    {
        wp_register_style(
            'wc-ship-today-notice',
            plugins_url('assets/css/notice.css', __FILE__),
            [],
            '1.0.0'
        );
        wp_register_script(
            'wc-ship-today-notice',
            plugins_url('assets/js/notice.js', __FILE__),
            [],
            '1.0.0',
            true
        );

        wp_localize_script('wc-ship-today-notice', 'WcShipTodayNotice', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('wc_ship_today_notice_nonce'),
        ]);
    }

    public function shortcode_output($atts = [])
    {
        wp_enqueue_style('wc-ship-today-notice');
        wp_enqueue_script('wc-ship-today-notice');

        // unique id if multiple shortcodes on page
        $uid = 'wc-ship-today-notice-' . wp_rand(1000, 9999);

        ob_start();
    ?>
        <div id="<?php echo esc_attr($uid); ?>"
            class="wc-ship-today-notice wc-ship-today-notice--loading"
            role="status"
            aria-live="polite"
            data-instance="<?php echo esc_attr($uid); ?>">
            <?php echo esc_html__('Loading...', 'wc-ship-today-notice'); ?>
        </div>
<?php
        return ob_get_clean();
    }


    /* ---------------------------------------------------------
     * WPML helpers
     * --------------------------------------------------------- */
    public function wpml_register_strings($old, $new)
    {
        if (!function_exists('icl_register_string')) {
            return;
        }

        icl_register_string(self::WPML_DOMAIN, 'text_before_cutoff', $new['text_before_cutoff'] ?? '');
        icl_register_string(self::WPML_DOMAIN, 'text_after_cutoff', $new['text_after_cutoff'] ?? '');
        icl_register_string(self::WPML_DOMAIN, 'text_not_shipping_day', $new['text_not_shipping_day'] ?? '');
    }

    private function t($key, $fallback)
    {
        if (function_exists('icl_t')) {
            return icl_t(self::WPML_DOMAIN, $key, $fallback);
        }
        if (has_filter('wpml_translate_single_string')) {
            return apply_filters('wpml_translate_single_string', $fallback, self::WPML_DOMAIN, $key);
        }
        return $fallback;
    }
}

new WC_Ship_Today_Notice();
