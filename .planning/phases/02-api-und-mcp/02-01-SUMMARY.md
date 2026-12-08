---
phase: 02-api-und-mcp
plan: 01
subsystem: auth
tags: [rights, actions, api-prep]
requires:
  - phase: 01.1
    provides: DelegationRules, EffectivePermissions, AccessibleHouses
provides:
  - Admin-Prüfung in Haus- und Benutzer-Actions
  - VisibleHouses, UserDirectory, HouseUsers
affects: [02-05, 02-06, 02-07, 02-08]
key-files:
  created:
    - app/Actions/Houses/VisibleHouses.php
    - app/Actions/Users/UserDirectory.php
    - app/Actions/Rights/HouseUsers.php
    - tests/Feature/Api/ActionAuthorizationTest.php
    - tests/Feature/Api/ReadActionsTest.php
  modified:
    - app/Actions/Houses/CreateHouse.php
    - app/Actions/Houses/UpdateHouse.php
    - app/Actions/Houses/SetHouseActive.php
    - app/Actions/Users/SetUserActive.php
    - app/Filament/Resources/Houses/Tables/HousesTable.php
    - app/Filament/Resources/Houses/Pages/CreateHouse.php
    - app/Filament/Resources/Houses/Pages/EditHouse.php
    - app/Filament/Pages/UserRights.php
    - app/Filament/Pages/EditUserRights.php
    - tests/Feature/HouseActionsTest.php
key-decisions:
  - "Haus-Actions nehmen User $actor als ersten Parameter und prüfen selbst"
  - "UserDirectory::find: unbekannte ID ergibt für Admins ModelNotFound, für alle anderen vorher AuthorizationException"
requirements-completed: []
completed: 2026-12-08
---

# Phase 02 Plan 01: Rechteprüfung in die Actions

**Alle Haus- und Benutzer-Schreib-Actions prüfen den Akteur selbst; Oberfläche und spätere API/MCP teilen drei Lese-Actions.**

## Commits

| Task | Commit | Inhalt |
|------|--------|--------|
| 1 Test | 9dc9ac0 | Admin-Prüfung (rot: 30 Fehler) |
| 1 | 865a507 | Prüfung in vier Actions, Aufrufer angepasst |
| 2 Test | 1147d01 | Lese-Actions (rot: 9 Fehler) |
| 2 | 417909d | VisibleHouses, UserDirectory, HouseUsers; Filament delegiert |

## Prüfungen

- Volle Suite: 503 grün (vorher 482)
- Smoke-Test 200, Admin-Prüfung Exit 0
- Keine Migration, kein Schreibzugriff auf die Live-DB

## Deviations from Plan

- API-02 und MCP-02 nicht als erledigt markiert: Dieser Plan ist nur Vorarbeit, Endpunkte und Tools folgen in 02-05 bis 02-08.
- Runbook-Testbefehl mit `rtk test` zerlegt `--filter='A|B'` an den Pipes. Gefilterte Läufe deshalb ohne `rtk`, volle Suite wie im Runbook.

## Known Stubs

Keine.

## Self-Check: PASSED

Neue Dateien vorhanden, vier Commits vorhanden, Suite grün.
