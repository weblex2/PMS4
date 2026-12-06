---
phase: 01-fundament
plan: 10
subsystem: i18n
tags: [lang, validation, de, en]
requires: [01-07]
provides: [pms.dashboard.*, pms.switcher.*, pms.errors.*, lang/{de,en}/validation.php]
affects: [01-11]
key-files:
  created:
    - lang/de/validation.php
    - lang/en/validation.php
    - tests/Feature/I18nDashboardKeysTest.php
    - tests/Feature/I18nErrorKeysTest.php
    - tests/Feature/I18nValidationTest.php
  modified:
    - lang/de/pms.php
    - lang/en/pms.php
    - tests/Feature/LocaleTest.php
requirements: [I18N-01]
completed: 2026-12-06
---

# Phase 1 Plan 10: Übersetzungen dashboard/switcher/errors + Validierung Summary

Gruppen `dashboard`, `switcher` (22 Keys) und `errors` (9 Keys) in de/en angehängt, Validierungstexte in `lang/{de,en}/validation.php`, `LocaleTest` prüft den Sprach-Fehlertext. Damit sind auch die in 01-09 fehlenden `pms.switcher.*`-Keys vorhanden.

## Tasks
- T11a: Test `096c991`, Impl `82164ba`
- T10g: Test `a5e8e0f`, Impl `4d7ec68`
- T10i: Test `1c4f580` (+ Korrektur `845f583`), Impl `79fad5b`

Gwen ist deaktiviert, alle Tasks direkt von Claude umgesetzt (Sprachdaten aus den Test-Erwartungen generiert; Gate: 0 gelöschte Zeilen in `lang/`).

## Deviations from Plan
- [Rule 1] Der erste T10i-Testcommit enthielt versehentlich den falschen Codeblock aus dem Blatt (Parse-Fehler); in `845f583` korrigiert, danach sauber rot.
- [Rule 1] Filament-Formulare validieren unter dem Statepfad `data.locale`, nicht `locale`. Zusätzlich zu `custom.locale.in` wurde `custom.data.locale.in` in beiden validation-Dateien ergänzt (gleiche Keys in de/en, Parity erhalten). Sonst erschien der Generik-Text mit kleingeschriebenem „sprache“.
- Zusätzlicher Test-Commit für T10i statt Amend.

## Verification
Volle Suite im Container: 138 Tests grün (984 Assertions).

## Known Stubs
Keine.

## Self-Check: PASSED
