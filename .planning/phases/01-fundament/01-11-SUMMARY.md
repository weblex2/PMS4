---
phase: 01-fundament
plan: 11
subsystem: ui-haus
tags: [filament, house-switcher, dashboard, error-pages]
requires: [01-09, 01-10]
provides: [Hausumschalter (USER_MENU_BEFORE), App\Filament\Pages\Dashboard, errors/403,404,419]
affects: [01-18]
key-files:
  created:
    - resources/views/filament/house-switcher.blade.php
    - app/Filament/Pages/Dashboard.php
    - resources/views/filament/pages/dashboard.blade.php
    - resources/views/errors/layout.blade.php
    - resources/views/errors/403.blade.php
    - resources/views/errors/404.blade.php
    - resources/views/errors/419.blade.php
    - tests/Feature/HouseSwitcherTest.php
    - tests/Feature/DashboardPageTest.php
    - tests/Feature/ErrorPagesTest.php
  modified:
    - app/Providers/Filament/AdminPanelProvider.php
    - resources/css/filament/admin/theme.css
requirements: [HOUSE-05, AUTH-01, I18N-01]
completed: 2026-12-06
---

# Phase 1 Plan 11: Hausumschalter, Dashboard, Fehlerseiten Summary

Hausumschalter in der Topbar (Dropdown mit POST-Formularen je Haus, statisch bei einem Haus, Hinweis bei keinem), eigenes Dashboard mit Karte "Aktuelles Haus" samt Zuständen kein Haus/nicht verfügbar, und eigene 403/404/419-Seiten (de/en).

## Tasks
- T11b: Test `33988ce`, Impl `7311372`
- T11c: Test (rot) + Impl `1db1dfa`
- T10h: Test (rot) + Impl `36af123`

## Deviations from Plan
- Hook `PanelsRenderHook::USER_MENU_BEFORE` existiert in Filament 5.12, `TOPBAR_END` nicht nötig.
- Fehlerseiten teilen sich ein Layout `resources/views/errors/layout.blade.php` (die drei Seiten erweitern es), statt dreimal vollständiges HTML. `@csrf` steht wie gefordert einmal in `403.blade.php`.
- Dashboard: `getViewData()` ist in Filament 5 `protected` (BasePage); entsprechend deklariert. `$view` ist `protected string`.
- Aria-current am Listeneintrag wird als Attribut an `dropdown.list.item` durchgereicht.

## Verification
Volle Suite: 164 Tests grün (1092 Assertions). `npm run build` fehlerfrei.

## Known Stubs
Dashboard-Platzhaltertext (`pms.dashboard.placeholder`) ist gewollt; Inhalte folgen in späteren Phasen.

## Self-Check: PASSED
