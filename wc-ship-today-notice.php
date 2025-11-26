<?php

/**
 * Plugin Name: Powiadomienie o wysyłce dziś
 * Description: Wyświetla powiadomienie "wyślij dziś, jeśli zamówienie zostanie złożone przed upływem terminu". Użycie przez shortcode [ship_today_notice].
 * Version: 1.2.0
 * Author: MS-M.pl, Studio Zaiste
 * Text Domain: wc-ship-today-notice
 * Domain Path: /languages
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

        // Load translations early (before admin_menu and admin_init)
        add_action('plugins_loaded', [$this, 'load_textdomain']);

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

    /**
     * Load plugin text domain for translations
     */
    public function load_textdomain()
    {
        $domain = 'wc-ship-today-notice';
        $locale = determine_locale();

        // Try to load from WP languages directory first (wp-content/languages/plugins/)
        $mofile = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale . '.mo';

        if (file_exists($mofile)) {
            load_textdomain($domain, $mofile);
        } else {
            // Fallback to plugin's languages directory
            load_plugin_textdomain(
                $domain,
                false,
                dirname(plugin_basename(__FILE__)) . '/languages/'
            );
        }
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

        // --- Sekcja: Shortcode Info ---
        add_settings_section(
            'wc_ship_today_shortcode',
            __('Shortcode', 'wc-ship-today-notice'),
            [$this, 'section_shortcode_info'],
            'wc-ship-today-notice'
        );

        // --- Sekcja: Main settings ---
        add_settings_section(
            'wc_ship_today_main',
            __('Main settings', 'wc-ship-today-notice'),
            '__return_false',
            'wc-ship-today-notice'
        );

        add_settings_field('delivery_days', __('Delivery weekdays & cutoff times', 'wc-ship-today-notice'), [$this, 'field_delivery_days'], 'wc-ship-today-notice', 'wc_ship_today_main');
        add_settings_field('excluded_dates', __('Excluded dates', 'wc-ship-today-notice'), [$this, 'field_excluded_dates'], 'wc-ship-today-notice', 'wc_ship_today_main');

        // --- Sekcja: Visibility ---
        add_settings_section(
            'wc_ship_today_visibility',
            __('Widget visibility', 'wc-ship-today-notice'),
            '__return_false',
            'wc-ship-today-notice'
        );

        add_settings_field('visibility_mode', __('Display widget', 'wc-ship-today-notice'), [$this, 'field_visibility_mode'], 'wc-ship-today-notice', 'wc_ship_today_visibility');

        // --- Sekcja: Countdown format ---
        add_settings_section(
            'wc_ship_today_countdown',
            __('Countdown format', 'wc-ship-today-notice'),
            '__return_false',
            'wc-ship-today-notice'
        );

        add_settings_field('countdown_format', __('Time labels', 'wc-ship-today-notice'), [$this, 'field_countdown_format'], 'wc-ship-today-notice', 'wc_ship_today_countdown');

        // --- Sekcja: Public holidays API ---
        add_settings_section(
            'wc_ship_today_holidays',
            __('Public holidays API', 'wc-ship-today-notice'),
            [$this, 'section_holidays_info'],
            'wc-ship-today-notice'
        );

        add_settings_field('country_code', __('Country ISO code', 'wc-ship-today-notice'), [$this, 'field_country_code'], 'wc-ship-today-notice', 'wc_ship_today_holidays');
        add_settings_field('language_code', __('Language ISO code', 'wc-ship-today-notice'), [$this, 'field_language_code'], 'wc-ship-today-notice', 'wc_ship_today_holidays');
        add_settings_field('holidays_list', __('Fetched holidays', 'wc-ship-today-notice'), [$this, 'field_holidays_list'], 'wc-ship-today-notice', 'wc_ship_today_holidays');

        // --- Sekcja: Frontend texts ---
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

        // Cutoff time - legacy fallback
        $options['cutoff_time'] = preg_match('/^\d{2}:\d{2}$/', $input['cutoff_time'] ?? '') ? $input['cutoff_time'] : '14:00';

        // Delivery days
        $options['delivery_days'] = array_map('intval', $input['delivery_days'] ?? []);

        // Cutoff times per day
        if (!empty($input['cutoff_times']) && is_array($input['cutoff_times'])) {
            foreach ($input['cutoff_times'] as $day => $time) {
                $day = (int) $day;
                if ($day >= 1 && $day <= 7 && preg_match('/^\d{2}:\d{2}$/', $time)) {
                    $options['cutoff_times'][$day] = $time;
                }
            }
        }

        // Excluded dates (now from textarea, one per line or comma-separated)
        $options['excluded_dates'] = sanitize_textarea_field($input['excluded_dates'] ?? '');

        // Excluded holidays (array of holiday IDs)
        $options['excluded_holidays'] = array_map('intval', $input['excluded_holidays'] ?? []);

        // Country & language codes
        $options['country_code'] = strtoupper(sanitize_text_field($input['country_code'] ?? 'PL'));
        $options['language_code'] = strtoupper(sanitize_text_field($input['language_code'] ?? 'PL'));

        // Frontend texts
        $options['text_before_cutoff'] = wp_kses_post($input['text_before_cutoff'] ?? '');
        $options['text_after_cutoff'] = wp_kses_post($input['text_after_cutoff'] ?? '');
        $options['text_not_shipping_day'] = wp_kses_post($input['text_not_shipping_day'] ?? '');

        // Activation checkboxes
        $options['show_after_cutoff'] = !empty($input['show_after_cutoff']);
        $options['show_not_shipping_day'] = !empty($input['show_not_shipping_day']);

        // Visibility settings
        $allowed_modes = ['disabled', 'always', 'before_cutoff_only', 'hours_before'];
        $options['visibility_mode'] = in_array($input['visibility_mode'] ?? '', $allowed_modes, true)
            ? $input['visibility_mode']
            : 'always';
        $options['visibility_hours_before'] = max(0, (float) ($input['visibility_hours_before'] ?? 1));

        // Countdown format settings
        $options['countdown_label_h'] = sanitize_text_field($input['countdown_label_h'] ?? 'h');
        $options['countdown_label_m'] = sanitize_text_field($input['countdown_label_m'] ?? 'min');
        $options['countdown_label_s'] = sanitize_text_field($input['countdown_label_s'] ?? 's');
        $options['countdown_show_seconds'] = !empty($input['countdown_show_seconds']);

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

            <form method="post" action="options.php">
                <?php
                settings_fields(self::OPTION_KEY);
                do_settings_sections('wc-ship-today-notice');
                submit_button();
                ?>
            </form>

            <hr style="margin: 30px 0;">

            <h2><?php esc_html_e('Fetch holidays', 'wc-ship-today-notice'); ?></h2>
            <p class="description"><?php esc_html_e('Click the button below to manually fetch public holidays from the API. Holidays are also fetched automatically every 4 months.', 'wc-ship-today-notice'); ?></p>
            <form method="post" style="margin-top:12px;">
                <?php wp_nonce_field('wc_ship_today_manual_sync', 'wc_ship_today_manual_sync_nonce'); ?>
                <input type="hidden" name="wc_ship_today_manual_sync" value="1" />
                <?php submit_button(__('Fetch holidays now', 'wc-ship-today-notice'), 'secondary', 'submit', false); ?>
            </form>
        </div>
    <?php
    }

    private function get_options()
    {
        $defaults = [
            'cutoff_time' => '14:00', // fallback global cutoff
            // ISO-8601 numeric: 1=Mon ... 7=Sun
            'delivery_days' => [1, 2, 3, 4, 5],
            // Cutoff times per day (HH:MM format)
            'cutoff_times' => [
                1 => '14:00', // Monday
                2 => '14:00', // Tuesday
                3 => '14:00', // Wednesday
                4 => '14:00', // Thursday
                5 => '14:00', // Friday
                6 => '12:00', // Saturday
                7 => '12:00', // Sunday
            ],
            'excluded_dates' => '',
            'excluded_holidays' => [], // holiday IDs to exclude from blocking
            'country_code' => 'PL',
            'language_code' => 'PL',
            'text_before_cutoff' => __('Order within: {countdown} — we will ship today!', 'wc-ship-today-notice'),
            'text_after_cutoff' => __('We will ship tomorrow.', 'wc-ship-today-notice'),
            'text_not_shipping_day' => __('We will ship on the next business day.', 'wc-ship-today-notice'),
            // Activation checkboxes
            'show_after_cutoff' => true,
            'show_not_shipping_day' => true,
            // Visibility settings
            'visibility_mode' => 'always', // 'disabled', 'always', 'before_cutoff_only', 'hours_before'
            'visibility_hours_before' => 1, // hours before cutoff to show widget
            // Countdown format settings
            'countdown_label_h' => 'h',
            'countdown_label_m' => 'min',
            'countdown_label_s' => 's',
            'countdown_show_seconds' => true,
        ];

        $saved = get_option(self::OPTION_KEY, []);
        return wp_parse_args($saved, $defaults);
    }

    /* ---------------------------------------------------------
     * Settings fields
     * --------------------------------------------------------- */

    /**
     * Section callback: Shortcode info
     */
    public function section_shortcode_info()
    {
        ?>
        <div style="background:#f0f6fc;border:1px solid #c3d9ed;border-radius:4px;padding:12px 16px;margin-bottom:20px;">
            <strong><?php esc_html_e('Use this shortcode to display the widget:', 'wc-ship-today-notice'); ?></strong>
            <code style="display:inline-block;margin:8px 0;padding:6px 12px;background:#fff;border-radius:3px;font-size:14px;">[ship_today_notice]</code>
            <p class="description" style="margin:0;">
                <?php esc_html_e('Place it on product pages, cart, sidebar, or anywhere you want to show the shipping countdown.', 'wc-ship-today-notice'); ?>
            </p>
        </div>
        <?php
    }

    /**
     * Section callback: Holidays API info
     */
    public function section_holidays_info()
    {
        ?>
        <p class="description">
            <?php
            printf(
                /* translators: %s: link to OpenHolidays API */
                esc_html__('Public holidays are fetched from %s. Configure your country and language below.', 'wc-ship-today-notice'),
                '<a href="https://openholidaysapi.org/" target="_blank">OpenHolidays API</a>'
            );
            ?>
        </p>
        <?php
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

        $cutoff_times = $o['cutoff_times'] ?? [];

        echo '<table class="widefat striped" style="max-width:500px">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('Day', 'wc-ship-today-notice') . '</th>';
        echo '<th>' . esc_html__('Shipping', 'wc-ship-today-notice') . '</th>';
        echo '<th>' . esc_html__('Cutoff time', 'wc-ship-today-notice') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($days as $num => $label) {
            $checked = in_array($num, (array)$o['delivery_days'], true) ? 'checked' : '';
            $cutoff = $cutoff_times[$num] ?? '14:00';
            printf(
                '<tr>
                    <td>%s</td>
                    <td><input type="checkbox" name="%s[delivery_days][]" value="%d" %s /></td>
                    <td><input type="time" name="%s[cutoff_times][%d]" value="%s" style="width:100px" /></td>
                </tr>',
                esc_html($label),
                esc_attr(self::OPTION_KEY),
                (int)$num,
                $checked,
                esc_attr(self::OPTION_KEY),
                (int)$num,
                esc_attr($cutoff)
            );
        }

        echo '</tbody></table>';
        echo '<p class="description">' . esc_html__('Set different cutoff times for each day. Orders placed after the cutoff time will be shipped the next business day.', 'wc-ship-today-notice') . '</p>';
    }

    public function field_excluded_dates()
    {
        $o = $this->get_options();
        printf(
            '<textarea name="%s[excluded_dates]" rows="4" class="large-text" style="max-width:400px" placeholder="24-12-2025&#10;31-12-2025&#10;02-01-2026">%s</textarea>',
            esc_attr(self::OPTION_KEY),
            esc_textarea($o['excluded_dates'])
        );
        echo '<p class="description">' . esc_html__('Enter dates in dd-mm-yyyy format, one per line or comma-separated. These dates are excluded even if they are weekdays.', 'wc-ship-today-notice') . '</p>';
    }

    public function field_country_code()
    {
        $o = $this->get_options();
        printf(
            '<input type="text" name="%s[country_code]" value="%s" maxlength="2" style="width:60px;text-transform:uppercase" />',
            esc_attr(self::OPTION_KEY),
            esc_attr($o['country_code'])
        );
        echo '<p class="description">';
        esc_html_e('Two-letter ISO 3166-1 country code. Examples: PL (Poland), DE (Germany), CZ (Czech Republic), FR (France), GB (United Kingdom).', 'wc-ship-today-notice');
        echo ' <a href="https://openholidaysapi.org/Countries" target="_blank">' . esc_html__('See supported countries', 'wc-ship-today-notice') . '</a></p>';
    }

    public function field_language_code()
    {
        $o = $this->get_options();
        printf(
            '<input type="text" name="%s[language_code]" value="%s" maxlength="2" style="width:60px;text-transform:uppercase" />',
            esc_attr(self::OPTION_KEY),
            esc_attr($o['language_code'])
        );
        echo '<p class="description">';
        esc_html_e('Two-letter ISO 639-1 language code for holiday names. Examples: PL (Polish), DE (German), EN (English), FR (French).', 'wc-ship-today-notice');
        echo '</p>';
    }

    /**
     * Field: Holidays list with exclusion checkboxes
     */
    public function field_holidays_list()
    {
        global $wpdb;
        $o = $this->get_options();
        $table = $wpdb->prefix . self::TABLE_NAME;

        $year = (int) wp_date('Y');
        $holidays = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, holiday_date, holiday_name FROM {$table} WHERE country_code = %s AND YEAR(holiday_date) = %d ORDER BY holiday_date ASC",
                $o['country_code'],
                $year
            )
        );

        if (empty($holidays)) {
            echo '<p class="description">' . esc_html__('No holidays found. Click "Fetch holidays now" at the bottom of this page.', 'wc-ship-today-notice') . '</p>';
            return;
        }

        $excluded = (array) ($o['excluded_holidays'] ?? []);

        echo '<div style="max-height:300px;overflow-y:auto;border:1px solid #ddd;padding:10px;background:#fff;max-width:500px">';
        echo '<table class="widefat striped" style="margin:0">';
        echo '<thead><tr>';
        echo '<th style="width:30px">' . esc_html__('Block', 'wc-ship-today-notice') . '</th>';
        echo '<th>' . esc_html__('Date', 'wc-ship-today-notice') . '</th>';
        echo '<th>' . esc_html__('Holiday name', 'wc-ship-today-notice') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($holidays as $h) {
            $is_excluded = in_array((int)$h->id, $excluded, true);
            $date_formatted = wp_date(get_option('date_format'), strtotime($h->holiday_date));
            printf(
                '<tr%s>
                    <td><input type="checkbox" name="%s[excluded_holidays][]" value="%d" %s title="%s" /></td>
                    <td>%s</td>
                    <td>%s</td>
                </tr>',
                $is_excluded ? ' style="opacity:0.5"' : '',
                esc_attr(self::OPTION_KEY),
                (int)$h->id,
                $is_excluded ? 'checked' : '',
                esc_attr__('Check to IGNORE this holiday (shipping will be available)', 'wc-ship-today-notice'),
                esc_html($date_formatted),
                esc_html($h->holiday_name ?: '—')
            );
        }

        echo '</tbody></table>';
        echo '</div>';
        echo '<p class="description">' . esc_html__('Check holidays to IGNORE them (shipping will be available on these days). Unchecked holidays block shipping.', 'wc-ship-today-notice') . '</p>';
    }

    /**
     * Field: Visibility mode
     */
    public function field_visibility_mode()
    {
        $o = $this->get_options();
        $mode = $o['visibility_mode'] ?? 'always';
        $hours = $o['visibility_hours_before'] ?? 1;

        ?>
        <fieldset>
            <label>
                <input type="radio" name="<?php echo esc_attr(self::OPTION_KEY); ?>[visibility_mode]" value="disabled" <?php checked($mode, 'disabled'); ?> />
                <?php esc_html_e('Disabled (widget completely hidden)', 'wc-ship-today-notice'); ?>
            </label>
            <br>
            <label>
                <input type="radio" name="<?php echo esc_attr(self::OPTION_KEY); ?>[visibility_mode]" value="always" <?php checked($mode, 'always'); ?> />
                <?php esc_html_e('Always visible', 'wc-ship-today-notice'); ?>
            </label>
            <br>
            <label>
                <input type="radio" name="<?php echo esc_attr(self::OPTION_KEY); ?>[visibility_mode]" value="before_cutoff_only" <?php checked($mode, 'before_cutoff_only'); ?> />
                <?php esc_html_e('Only before cutoff time (hide after cutoff)', 'wc-ship-today-notice'); ?>
            </label>
            <br>
            <label>
                <input type="radio" name="<?php echo esc_attr(self::OPTION_KEY); ?>[visibility_mode]" value="hours_before" <?php checked($mode, 'hours_before'); ?> />
                <?php esc_html_e('Only', 'wc-ship-today-notice'); ?>
                <input type="number" name="<?php echo esc_attr(self::OPTION_KEY); ?>[visibility_hours_before]" value="<?php echo esc_attr($hours); ?>" min="0.5" max="24" step="0.5" style="width:60px" />
                <?php esc_html_e('hour(s) before cutoff', 'wc-ship-today-notice'); ?>
            </label>
        </fieldset>
        <p class="description"><?php esc_html_e('Control when the widget is displayed to customers.', 'wc-ship-today-notice'); ?></p>
        <?php
    }

    /**
     * Field: Countdown format settings
     */
    public function field_countdown_format()
    {
        $o = $this->get_options();
        $label_h = $o['countdown_label_h'] ?? 'h';
        $label_m = $o['countdown_label_m'] ?? 'min';
        $label_s = $o['countdown_label_s'] ?? 's';
        $show_seconds = !empty($o['countdown_show_seconds']);
        ?>
        <table class="form-table" style="margin:0;width:auto;">
            <tr>
                <td style="padding:5px 10px 5px 0;">
                    <label><?php esc_html_e('Hours label:', 'wc-ship-today-notice'); ?></label>
                </td>
                <td style="padding:5px 10px;">
                    <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[countdown_label_h]" value="<?php echo esc_attr($label_h); ?>" style="width:60px" placeholder="h" />
                </td>
            </tr>
            <tr>
                <td style="padding:5px 10px 5px 0;">
                    <label><?php esc_html_e('Minutes label:', 'wc-ship-today-notice'); ?></label>
                </td>
                <td style="padding:5px 10px;">
                    <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[countdown_label_m]" value="<?php echo esc_attr($label_m); ?>" style="width:60px" placeholder="min" />
                </td>
            </tr>
            <tr>
                <td style="padding:5px 10px 5px 0;">
                    <label><?php esc_html_e('Seconds label:', 'wc-ship-today-notice'); ?></label>
                </td>
                <td style="padding:5px 10px;">
                    <input type="text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[countdown_label_s]" value="<?php echo esc_attr($label_s); ?>" style="width:60px" placeholder="s" />
                </td>
            </tr>
            <tr>
                <td colspan="2" style="padding:5px 10px 5px 0;">
                    <label>
                        <input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[countdown_show_seconds]" value="1" <?php checked($show_seconds); ?> />
                        <?php esc_html_e('Show seconds in countdown', 'wc-ship-today-notice'); ?>
                    </label>
                </td>
            </tr>
        </table>
        <p class="description">
            <?php esc_html_e('Examples: "1h 30min 10s" or "01:30" (without seconds). Leave label empty to hide it completely.', 'wc-ship-today-notice'); ?>
        </p>
        <?php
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
        $show = !empty($o['show_after_cutoff']);
        ?>
        <label style="display:block;margin-bottom:8px;">
            <input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[show_after_cutoff]" value="1" <?php checked($show); ?> />
            <?php esc_html_e('Show this message after cutoff time', 'wc-ship-today-notice'); ?>
        </label>
        <textarea name="<?php echo esc_attr(self::OPTION_KEY); ?>[text_after_cutoff]" rows="3" class="large-text"><?php echo esc_textarea($o['text_after_cutoff']); ?></textarea>
        <p class="description"><?php esc_html_e('If disabled, the widget will be hidden after cutoff time.', 'wc-ship-today-notice'); ?></p>
        <?php
    }

    public function field_text_not_shipping_day()
    {
        $o = $this->get_options();
        $show = !empty($o['show_not_shipping_day']);
        ?>
        <label style="display:block;margin-bottom:8px;">
            <input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[show_not_shipping_day]" value="1" <?php checked($show); ?> />
            <?php esc_html_e('Show this message on non-shipping days', 'wc-ship-today-notice'); ?>
        </label>
        <textarea name="<?php echo esc_attr(self::OPTION_KEY); ?>[text_not_shipping_day]" rows="3" class="large-text"><?php echo esc_textarea($o['text_not_shipping_day']); ?></textarea>
        <p class="description"><?php esc_html_e('If disabled, the widget will be hidden on weekends, holidays, and excluded dates.', 'wc-ship-today-notice'); ?></p>
        <?php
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

        // Get holiday ID for this date
        $holiday_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE country_code = %s AND holiday_date = %s LIMIT 1",
                $o['country_code'],
                $date_ymd
            )
        );

        if (empty($holiday_id)) {
            return false;
        }

        // Check if this holiday is excluded (ignored)
        $excluded_holidays = (array) ($o['excluded_holidays'] ?? []);
        if (in_array((int)$holiday_id, $excluded_holidays, true)) {
            return false; // Holiday is ignored, shipping is available
        }

        return true;
    }

    private function is_excluded_date($date_ymd)
    {
        $o = $this->get_options();
        if (empty($o['excluded_dates'])) {
            return false;
        }

        // Support both comma-separated and newline-separated formats
        $raw = $o['excluded_dates'];
        $raw = str_replace(["\r\n", "\r", "\n"], ',', $raw);
        $items = array_map('trim', explode(',', $raw));
        $items = array_filter($items); // Remove empty

        foreach ($items as $item) {
            $dt = DateTime::createFromFormat('d-m-Y', $item, wp_timezone());
            if ($dt && $dt->format('Y-m-d') === $date_ymd) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get cutoff time for a specific weekday
     */
    private function get_cutoff_for_day($weekday)
    {
        $o = $this->get_options();
        $cutoff_times = $o['cutoff_times'] ?? [];

        if (isset($cutoff_times[$weekday]) && preg_match('/^\d{2}:\d{2}$/', $cutoff_times[$weekday])) {
            return $cutoff_times[$weekday];
        }

        // Fallback to global cutoff
        return $o['cutoff_time'] ?? '14:00';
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

        // Check if widget is disabled
        $visibilityMode = $o['visibility_mode'] ?? 'always';
        if ($visibilityMode === 'disabled') {
            wp_send_json_success([
                'shouldHide' => true,
                'disabled' => true,
            ]);
            return;
        }

        $now = new DateTime('now', wp_timezone());
        $todayYmd = $now->format('Y-m-d');
        $weekday = (int) $now->format('N'); // 1..7

        // Get cutoff time for today's weekday
        $cutoffTime = $this->get_cutoff_for_day($weekday);

        $cutoff = DateTime::createFromFormat(
            'Y-m-d H:i',
            $todayYmd . ' ' . $cutoffTime,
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

        // Visibility logic
        $visibilityHours = (float) ($o['visibility_hours_before'] ?? 1);
        $showAfterCutoff = !empty($o['show_after_cutoff']);
        $showNotShippingDay = !empty($o['show_not_shipping_day']);

        $shouldHide = false;
        $text = '';

        // Determine visibility and text
        if ($shippingPossibleToday) {
            if ($beforeCutoff) {
                // Check visibility mode
                if ($visibilityMode === 'hours_before') {
                    $hoursLeft = $secondsLeft / 3600;
                    if ($hoursLeft > $visibilityHours) {
                        $shouldHide = true;
                    }
                }
                $text = $this->t('text_before_cutoff', $o['text_before_cutoff']);
            } else {
                // After cutoff
                if (!$showAfterCutoff || $visibilityMode === 'before_cutoff_only') {
                    $shouldHide = true;
                }
                $text = $this->t('text_after_cutoff', $o['text_after_cutoff']);
            }
        } else {
            // Not a shipping day
            if (!$showNotShippingDay) {
                $shouldHide = true;
            }
            $text = $this->t('text_not_shipping_day', $o['text_not_shipping_day']);
        }

        // Countdown format labels
        $label_h = $o['countdown_label_h'] ?? 'h';
        $label_m = $o['countdown_label_m'] ?? 'min';
        $label_s = $o['countdown_label_s'] ?? 's';
        $show_seconds = !empty($o['countdown_show_seconds']);

        // return payload
        wp_send_json_success([
            'serverNow' => $now->getTimestamp(),
            'cutoffTs'  => $cutoff->getTimestamp(),
            'secondsLeft' => $secondsLeft,
            'shippingPossibleToday' => $shippingPossibleToday,
            'beforeCutoff' => $beforeCutoff,
            'shouldHide' => $shouldHide,
            'html' => $text, // contains {countdown} token
            'labels' => [
                'h' => $label_h,
                'm' => $label_m,
                's' => $label_s,
            ],
            'showSeconds' => $show_seconds,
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
            '1.2.0'
        );
        wp_register_script(
            'wc-ship-today-notice',
            plugins_url('assets/js/notice.js', __FILE__),
            [],
            '1.2.0',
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
            style="display:none;"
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
