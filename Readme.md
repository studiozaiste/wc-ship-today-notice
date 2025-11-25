# WooCommerce Ship Today Notice

![WordPress](https://img.shields.io/badge/WordPress-5.0%2B-blue)
![WooCommerce](https://img.shields.io/badge/WooCommerce-5.0%2B-purple)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4)
![License](https://img.shields.io/badge/license-GPL--2.0%2B-green)

Wtyczka WordPress/WooCommerce wyświetlająca dynamiczne powiadomienie z odliczaniem do wysyłki tego samego dnia. Informuje klientów ile czasu pozostało na złożenie zamówienia, aby przesyłka została wysłana jeszcze dzisiaj.

## Funkcjonalności

- **Dynamiczny countdown** — odliczanie w czasie rzeczywistym do godziny granicznej (cutoff time)
- **Automatyczne pobieranie świąt** — integracja z [OpenHolidays API](https://openholidaysapi.org/) dla automatycznego wykrywania dni wolnych
- **Konfigurowalne dni wysyłki** — wybór dni tygodnia, w których realizowana jest wysyłka
- **Wykluczenie dat** — możliwość ręcznego dodania dat, w których wysyłka nie jest realizowana
- **Trzy komunikaty** — osobne teksty przed cutoff, po cutoff i w dni bez wysyłki
- **Kompatybilność z WPML** — pełne wsparcie dla tłumaczeń stringów
- **AJAX rendering** — widget ładowany asynchronicznie (cache-friendly)
- **Responsywny design** — gotowe style CSS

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
| **Cutoff time** | Godzina graniczna zamówień (format HH:MM) |
| **Delivery weekdays** | Dni tygodnia, w których realizowana jest wysyłka |
| **Excluded dates** | Daty wykluczone z wysyłki (format dd-mm-yyyy, rozdzielone przecinkami) |

### API świąt publicznych

| Opcja | Opis |
|-------|------|
| **Country ISO code** | Dwuliterowy kod kraju (np. PL, DE, CZ) |
| **Language ISO code** | Dwuliterowy kod języka dla nazw świąt |
| **Manual fetch holidays** | Przycisk do ręcznego pobrania świąt |

### Teksty frontend

| Opcja | Opis |
|-------|------|
| **Text before cutoff** | Komunikat przed godziną graniczną. Dostępny token: `{countdown}` |
| **Text after cutoff** | Komunikat po przekroczeniu godziny granicznej |
| **Text when not a shipping day** | Komunikat w dni bez wysyłki (weekendy, święta) |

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
├── languages/                  # Pliki tłumaczeń (TODO)
│   └── wc-ship-today-notice-pl_PL.po
└── README.md
```

## Hooki i filtry

Wtyczka obecnie nie eksponuje dedykowanych hooków. Planowane w przyszłych wersjach.

## Wymagania

- WordPress 5.0+
- WooCommerce 5.0+
- PHP 7.4+

## Changelog

### 1.0.0
- Pierwsza wersja wtyczki
- Podstawowa funkcjonalność countdown
- Integracja z OpenHolidays API
- Panel administracyjny w WooCommerce
- Wsparcie WPML

---

## TODO — Planowane usprawnienia

Poniższa lista zawiera funkcjonalności do zaimplementowania w kolejnych wersjach:

### 🔧 Panel administracyjny (UI/UX)

- [ ] **1. Reorganizacja sekcji "Fetch holidays"**  
  Przycisk "Fetch holidays now" znajduje się u góry strony, przed formularzem ustawień. Należy przenieść go do sekcji "Public holidays API" lub dodać dedykowaną sekcję.

- [ ] **2. Cutoff time per dzień tygodnia**  
  Obecnie jest jeden globalny cutoff time. Dodać możliwość ustawienia różnych godzin granicznych dla każdego dnia (np. piątek do 10:00, poniedziałek do 18:00). Propozycja: rozszerzyć tabelę "Delivery weekdays" o kolumnę z inputem `type="time"`.

- [ ] **3. Excluded dates jako textarea**  
  Zmienić pole "Excluded dates" z `<input type="text">` na `<textarea>` dla lepszej czytelności przy większej liczbie dat. Rozważyć format jedna data per linia.

- [ ] **4. Opisy dla Country/Language ISO code**  
  Dodać pomocnicze opisy (descriptions) wyjaśniające co to są kody ISO i skąd je wziąć. Przykłady: "PL = Polska", "DE = Niemcy". Link do dokumentacji OpenHolidays API.

- [ ] **5. Lista świąt po fetch z możliwością wykluczenia**  
  Po kliknięciu "Fetch holidays" wyświetlić tabelę pobranych świąt z checkboxami pozwalającymi wykluczyć wybrane święta (np. niektóre firmy pracują w Święto Trzech Króli).

- [ ] **6. Checkbox aktywacji "Text after cutoff"**  
  Dodać checkbox włączający/wyłączający wyświetlanie komunikatu po cutoff. Jeśli wyłączony — widget może się ukrywać lub pokazywać inny fallback.

- [ ] **7. Checkbox aktywacji "Text when not a shipping day"**  
  Analogicznie jak powyżej — checkbox do włączenia/wyłączenia komunikatu w dni bez wysyłki.

- [ ] **8. Ustawienie widoczności widgetu**  
  Nowa opcja: "Wyświetlaj widget":
  - Zawsze (cały czas)
  - Tylko X godzin/minut przed cutoff (np. 1h przed deadlinem)
  - Nigdy po cutoff
  
  Pozwoli to na bardziej precyzyjne sterowanie kiedy widget jest widoczny.

- [ ] **9. Informacja o shortcode na stronie ustawień**  
  Dodać widoczną sekcję/box informujący jakiego shortcode użyć: `[ship_today_notice]` wraz z przykładami użycia.

### 🌍 Tłumaczenia

- [ ] **10. Dodać słownik polski (pl_PL)**  
  Utworzyć plik `.po`/`.mo` z polskimi tłumaczeniami wszystkich stringów wtyczki. Lista stringów do przetłumaczenia:
  - "Ship Today Notice"
  - "Main settings"
  - "Cutoff time (HH:MM)"
  - "Delivery weekdays"
  - "Excluded dates"
  - "Public holidays API"
  - "Country ISO code"
  - "Language ISO code"
  - "Manual fetch holidays"
  - "Frontend texts"
  - "Text before cutoff"
  - "Text after cutoff"
  - "Text when not a shipping day"
  - "Holidays updated."
  - "Failed to update holidays."
  - "Loading..."
  - Nazwy dni tygodnia
  - Etykiety countdown (h, min, s)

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

### 🐛 Znane problemy

- Brak walidacji odpowiedzi API przy pobieraniu świąt (tylko sprawdzenie kodu 200)
- Encoding znaków w komunikacie błędu JS (`â€"` zamiast `—`)

---

## Autorzy

- [MS-M.pl](https://ms-m.pl)
- [Studio Zaiste](https://zaiste.studio)

## Licencja

GPL-2.0+ — możesz swobodnie używać, modyfikować i dystrybuować.
