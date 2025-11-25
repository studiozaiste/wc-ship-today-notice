# WooCommerce Ship Today Notice

![WordPress](https://img.shields.io/badge/WordPress-5.0%2B-blue)
![WooCommerce](https://img.shields.io/badge/WooCommerce-5.0%2B-purple)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4)
![License](https://img.shields.io/badge/license-GPL--2.0%2B-green)

Wtyczka WordPress/WooCommerce wyświetlająca dynamiczne powiadomienie z odliczaniem do wysyłki tego samego dnia. Informuje klientów ile czasu pozostało na złożenie zamówienia, aby przesyłka została wysłana jeszcze dzisiaj.

## Funkcjonalności

- ✅ **Dynamiczny countdown** — odliczanie w czasie rzeczywistym do godziny granicznej
- ✅ **Różne cutoff times per dzień** — możliwość ustawienia różnych godzin granicznych dla każdego dnia tygodnia
- ✅ **Automatyczne pobieranie świąt** — integracja z [OpenHolidays API](https://openholidaysapi.org/)
- ✅ **Lista świąt z możliwością wykluczenia** — po fetch można zaznaczyć które święta ignorować
- ✅ **Konfigurowalne dni wysyłki** — wybór dni tygodnia, w których realizowana jest wysyłka
- ✅ **Wykluczenie dat** — textarea do wprowadzenia dat wykluczonych
- ✅ **Trzy komunikaty z checkboxami** — osobne teksty przed cutoff, po cutoff i w dni bez wysyłki, z możliwością włączenia/wyłączenia
- ✅ **Ustawienia widoczności widgetu** — zawsze / tylko przed cutoff / X godzin przed cutoff
- ✅ **Informacja o shortcode** — widoczna na stronie ustawień
- ✅ **Opisy pól ISO** — wyjaśnienia dla Country/Language ISO codes
- ✅ **Tłumaczenie polskie** — pełny słownik pl_PL
- ✅ **Kompatybilność z WPML** — pełne wsparcie dla tłumaczeń stringów
- ✅ **AJAX rendering** — widget ładowany asynchronicznie (cache-friendly)
- ✅ **Responsywny design** — gotowe style CSS

## Instalacja

1. Pobierz wtyczkę i rozpakuj do katalogu `/wp-content/plugins/wc-ship-today-notice/`
2. Aktywuj wtyczkę w panelu WordPress → Wtyczki
3. Przejdź do WooCommerce → Ship Today Notice aby skonfigurować ustawienia
4. Dodaj shortcode `[ship_today_notice]` w wybranym miejscu

## Użycie

### Shortcode

```
[ship_today_notice]
```

Umieść shortcode na stronie produktu, w koszyku, w widgetach lub dowolnym innym miejscu.

### Przykładowe umiejscowienia

- Strona pojedynczego produktu (przez edycję szablonu lub Elementor/Gutenberg)
- Strona koszyka
- Sidebar jako widget tekstowy
- Header lub footer sklepu

## Konfiguracja

### Ustawienia główne

| Opcja | Opis |
|-------|------|
| **Delivery weekdays & cutoff times** | Tabela dni tygodnia z checkboxami i osobnymi godzinami granicznymi dla każdego dnia |
| **Excluded dates** | Textarea z datami wykluczonymi z wysyłki (format dd-mm-yyyy, jedna na linię lub przecinkami) |

### Widoczność widgetu

| Opcja | Opis |
|-------|------|
| **Always visible** | Widget widoczny zawsze |
| **Only before cutoff time** | Widget ukrywa się po godzinie granicznej |
| **X hour(s) before cutoff** | Widget pokazuje się tylko określoną liczbę godzin przed cutoff |

### API świąt publicznych

| Opcja | Opis |
|-------|------|
| **Country ISO code** | Dwuliterowy kod kraju (np. PL, DE, CZ) z opisem i linkiem do dokumentacji |
| **Language ISO code** | Dwuliterowy kod języka dla nazw świąt |
| **Fetched holidays** | Lista pobranych świąt z checkboxami do ignorowania wybranych |

### Teksty frontend

| Opcja | Opis |
|-------|------|
| **Text before cutoff** | Komunikat przed godziną graniczną. Token: `{countdown}` |
| **Text after cutoff** | Komunikat po przekroczeniu godziny granicznej + checkbox aktywacji |
| **Text when not a shipping day** | Komunikat w dni bez wysyłki + checkbox aktywacji |

### Przykładowe teksty

```
Text before cutoff:
🚚 Zamów w ciągu {countdown} — wyślemy dziś!

Text after cutoff:
📦 Zamówienie zostanie wysłane jutro.

Text when not a shipping day:
📦 Wyślemy w najbliższy dzień roboczy.
```

## Struktura plików

```
wc-ship-today-notice/
├── wc-ship-today-notice.php    # Główny plik wtyczki
├── index.php                   # Pusty plik zabezpieczający
├── assets/
│   ├── css/
│   │   └── notice.css          # Style widgetu
│   └── js/
│       └── notice.js           # Logika countdown
├── languages/
│   ├── wc-ship-today-notice.pot           # Template tłumaczeń
│   ├── wc-ship-today-notice-pl_PL.po      # Polskie tłumaczenia (source)
│   └── wc-ship-today-notice-pl_PL.mo      # Polskie tłumaczenia (compiled)
└── README.md
```

## Hooki i filtry

Wtyczka obecnie nie eksponuje dedykowanych hooków. Planowane w przyszłych wersjach.

## Wymagania

- WordPress 5.0+
- WooCommerce 5.0+ (zalecane, ale nie wymagane)
- PHP 7.4+

## Changelog

### 1.1.0
- ✅ Różne godziny cutoff dla każdego dnia tygodnia
- ✅ Excluded dates jako textarea (jedna data per linia)
- ✅ Opisy dla Country/Language ISO code z linkami do dokumentacji
- ✅ Lista pobranych świąt z możliwością wykluczenia (ignorowania)
- ✅ Checkbox aktywacji dla "Text after cutoff"
- ✅ Checkbox aktywacji dla "Text when not a shipping day"
- ✅ Ustawienia widoczności widgetu (zawsze / przed cutoff / X godzin przed)
- ✅ Informacja o shortcode na stronie ustawień
- ✅ Przeniesienie przycisku "Fetch holidays" na dół strony
- ✅ Pełne tłumaczenie polskie (pl_PL)
- ✅ Ulepszone style CSS dla różnych stanów widgetu

### 1.0.0
- Pierwsza wersja wtyczki
- Podstawowa funkcjonalność countdown
- Integracja z OpenHolidays API
- Panel administracyjny w WooCommerce
- Wsparcie WPML

---

## Planowane usprawnienia (TODO)

### 🚀 Funkcjonalności

- [ ] **Hooki i filtry**  
  Dodać filtry pozwalające deweloperom modyfikować:
  - `wc_ship_today_notice_cutoff_time` — dynamiczna zmiana cutoff
  - `wc_ship_today_notice_is_shipping_day` — własna logika dni wysyłki
  - `wc_ship_today_notice_text` — modyfikacja tekstu przed renderowaniem

- [ ] **Wsparcie dla stref czasowych per użytkownik**  
  Opcjonalnie wykrywać strefę czasową klienta i dostosowywać countdown.

- [ ] **Integracja z WooCommerce Shipping Zones**  
  Możliwość różnych cutoff times dla różnych stref wysyłkowych.

- [ ] **Podgląd na żywo (Live Preview)**  
  W panelu admina pokazać jak będzie wyglądał widget z aktualnymi ustawieniami.

- [ ] **Automatyczne odświeżanie po cutoff**  
  Widget automatycznie odświeża treść po minięciu godziny granicznej.

---

## Autorzy

- [MS-M.pl](https://ms-m.pl)
- [Studio Zaiste](https://zaiste.studio)

## Licencja

GPL-2.0+ — możesz swobodnie używać, modyfikować i dystrybuować.
