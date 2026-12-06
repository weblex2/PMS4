---
phase: 01-fundament
plan: 09
subsystem: mehrhaus-zugriff
tags: [house, middleware, session, authorization]
requires: [01-01, 01-02, 01-04, 01-05, 01-07]
provides: [AccessibleHouses, CurrentHouse, SetCurrentHouse (persistent), SwitchHouse, POST /admin/house/switch]
affects: [01-10, 01-11]
key-files:
  created:
    - app/Actions/Houses/AccessibleHouses.php
    - app/Actions/Houses/SwitchHouse.php
    - app/Support/CurrentHouse.php
    - app/Http/Middleware/SetCurrentHouse.php
    - app/Http/Controllers/SwitchHouseController.php
    - tests/Feature/AccessibleHousesTest.php
    - tests/Feature/SetCurrentHouseTest.php
    - tests/Feature/SwitchHouseTest.php
  modified:
    - app/Providers/AppServiceProvider.php
    - app/Providers/Filament/AdminPanelProvider.php
    - routes/web.php
    - bootstrap/app.php
requirements: [HOUSE-05]
completed: 2026-12-06
---

# Phase 1 Plan 09: Aktuelles Haus + Hauswechsel Summary

Zugriffsregel in einer Action (`AccessibleHouses`, Admin = alle aktiven Häuser), persistente Panel-Middleware `SetCurrentHouse` (auch Livewire), serverseitiger Wechsel per `POST /admin/house/switch` mit Prüfung in `SwitchHouse`.

## Tasks
- T08 (Claude): test (roter Lauf) committed, Impl `e1af958`.
- T11 (Claude): `666994e` (Test und Impl in einem Commit).

## Deviations from Plan
- Test-first bei T11 nicht als separater Test-Commit: Test und Implementierung wurden gemeinsam committed (der rote Lauf wurde vor der Notification-Anpassung gesehen, nicht separat festgehalten).
- [Rule 1] Filament 5 legt Notifications nicht in die Session, sondern in `NotificationMailbox` (Cache, Flush durch `PublishNotifications`). Tests lesen deshalb via `app(NotificationMailbox::class)->pull()`. Auch für eigene Web-Routen funktioniert das Senden.
- Die bestehenden zwei `authMiddleware`-Aufrufe wurden so belassen; der persistente Aufruf enthält jetzt `[SetLocale, SetCurrentHouse]`.

## Verification
Volle Suite: 130 Tests grün (692 Assertions). Route `pms.house.switch` vorhanden.

## Known Stubs
Keine. Übersetzungs-Keys `pms.switcher.*` liefert Plan 01-10 (bis dahin zeigt die Anwendung die Key-Namen als Text).

## Self-Check: PASSED
