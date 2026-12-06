---
phase: 01-fundament
plan: 04
subsystem: auth
tags: [filament, login, theme, vite]
requires: [01-01, 01-02]
provides: [Filament-Panel /admin, deutscher Login, users.is_active, users.locale, Petrol-Theme]
affects: [01-05, 01-07, 01-19]
key-files:
  created:
    - app/Providers/Filament/AdminPanelProvider.php
    - database/migrations/2026_12_05_000010_add_is_active_and_locale_to_users_table.php
    - resources/css/filament/admin/theme.css
    - resources/views/filament/brand.blade.php
    - tests/Feature/FilamentLoginTest.php
    - tests/Feature/PanelThemeTest.php
  modified:
    - app/Models/User.php
    - composer.json
    - composer.lock
    - package.json
    - package-lock.json
    - vite.config.js
    - tests/TestCase.php
    - .gitignore
requirements: [AUTH-01, I18N-02]
completed: 2026-12-06
---

# Phase 1 Plan 04: Filament-Panel, Login, Theme Summary

Filament 5.12.5 (Livewire 4.4.11) unter /admin mit deutschem Login, Sperre inaktiver Benutzer (403) und eigenem Vite-Theme (Petrol, Inter lokal via @fontsource-variable/inter 5.3.0).

## Commits
- eb1ccca T10: Filament-Panel /admin, deutscher Login, nur aktive Benutzer
- 5b3dd42 T10b: Filament-Theme (Petrol, Inter lokal), Branding, keine externen Schriften

## Verifikation
- Volle Suite: 57 Tests grün (FilamentLogin 5, PanelTheme 4).
- Login-HTML ohne fonts.bunny.net/fonts.googleapis.com; https://pms.home.noppenberger.org/admin/login liefert 200.
- Prod: Migration gelaufen, RoleSeeder ausgeführt, `.env` APP_LOCALE/APP_FALLBACK_LOCALE=de. Admin noppenbe@gmx.de vorhanden (is_active true, locale de), übersprungen – nichts angelegt/geändert.

## Deviations from Plan

**1. [Rule 1 - Bug] User-Modell ohne Attribut-Defaults**
- Test "aktive Benutzer" scheiterte (403): `User::factory()->create()` liefert `is_active` = null, weil DB-Defaults nicht ins Modell kommen.
- Fix: `protected $attributes = ['is_active' => true, 'locale' => 'de']` in `User`.

**2. Hinweise**
- `filament:install` ergänzte `.gitignore` (Filament-Assets) – mitcommittet.
- `make:filament-theme` passte `@tailwindcss/vite`/`tailwindcss` auf ^4.3.5 an und ergänzte vite-Input/viteTheme selbst.
- Filament 5 akzeptiert Hex-Shade-Arrays (werden zu oklch gerendert); keine Umrechnung nötig.
- `welcome.blade.php` enthält noch `@fonts`; ohne Font-Konfiguration wirkungslos, ExampleTest grün.

## Known Stubs
Keine.

## Self-Check: PASSED
