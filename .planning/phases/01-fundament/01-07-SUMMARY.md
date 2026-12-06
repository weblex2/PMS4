---
phase: 01-fundament
plan: 07
subsystem: i18n-profile
tags: [locale, filament, profile, middleware]
requires: [01-04, 01-06]
provides: [SetLocale (persistent), EditProfile mit Sprachwahl, pms.profile.*, Titel ':page – PMS']
affects: [01-09, 01-10]
key-files:
  created:
    - app/Http/Middleware/SetLocale.php
    - app/Filament/Pages/Auth/EditProfile.php
    - resources/views/vendor/filament-panels/components/layout/base.blade.php
    - tests/Feature/LocaleTest.php
    - tests/Feature/I18nProfileKeysTest.php
  modified:
    - app/Providers/Filament/AdminPanelProvider.php
    - lang/de/pms.php
    - lang/en/pms.php
requirements: [I18N-01, I18N-02]
completed: 2026-12-06
---

# Phase 1 Plan 07: Sprache pro Benutzer Summary

Persistente `SetLocale`-Middleware (Whitelist de/en, Fallback de), Profilseite mit Sprachauswahl (`in:de,en`, Sofortwechsel per Vollredirect) und Seitentitel `:page – PMS`.

## Tasks
- T10e (Gwen): test 7447607, impl 2ddc452. Gwen-Lauf lief in den Timeout, Ergebnis aber vollständig (nur Additionen, 0 gelöschte Zeilen in lang/). Abweichung: Gwen setzte in en gerade statt typografische Anführungszeichen; manuell korrigiert.
- T10f (Claude): test 29afa7e, impl e044924.

## Decisions
- `afterSave()` setzt die neue Sprache vor der Erfolgsmeldung, damit der Titel in der neuen Sprache erscheint.
- Vendor-Feld "Aktuelles Passwort" bleibt im Profil erhalten (nur sichtbar bei Passwort-/E-Mail-Änderung, Sicherheit), Label aus Filament-Lang.

## Deviations from Plan
- [Rule 1] Test-Assertion `<html lang="…"` auf `lang="…"` gelockert, da Filament das html-Tag mehrzeilig rendert.
- Gwen-Quote-Fehler (siehe oben).

## Verification
Volle Suite: 97 Tests grün (LocaleTest 7 Tests).

## Self-Check: PASSED
