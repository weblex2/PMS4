---
phase: 02-api-und-mcp
plan: 06
subsystem: api
tags: [api, rights, roles, delegation]
requires:
  - phase: 02-05
    provides: Häuser- und Benutzer-Endpunkte
provides:
  - GET house-users, house-users/{id}/rights, roles
  - PUT house-users/{id}/roles, house-users/{id}/rights/{permission}
  - ListRoles und AssignUserHouseRoles (auch für MCP, 02-08)
affects: [02-08, 02-09]
key-files:
  created:
    - app/Actions/Rights/ListRoles.php
    - app/Actions/Rights/AssignUserHouseRoles.php
    - app/Http/Controllers/Api/V1/HouseUserController.php
    - app/Http/Controllers/Api/V1/RoleController.php
    - tests/Feature/Api/PermissionTest.php
    - tests/Feature/Api/RightsApiTest.php
    - tests/Feature/Rights/AssignUserHouseRolesTest.php
  modified:
    - app/Filament/Pages/EditUserRights.php
    - routes/api.php
key-decisions:
  - "Rollen setzen nur über AssignUserHouseRoles: nicht zuweisbare vorhandene Rollen bleiben"
  - "role_ids nur als echte Ganzzahlen (integer:strict)"
requirements-completed: [API-02]
completed: 2026-12-08
---

# Phase 02 Plan 06: Rollen und Rechte per REST

**Rollen und persönliche Ausnahmen sind über /api/v1 lesbar und im Rahmen der Delegation setzbar.**

## Commits

| Task | Commit | Inhalt |
|------|--------|--------|
| 1 Test | 01db10e | Rechte lesen (rot) |
| 1 | ac914d1 | ListRoles, HouseUserController, RoleController |
| 2 Test | 14ec619 | Rollen und Ausnahmen setzen (rot) |
| 2 | d9a6589 | AssignUserHouseRoles, PUT-Endpunkte, EditUserRights delegiert |

## Prüfungen

- Volle Suite 647 grün, Pint auf den geänderten Dateien sauber
- Smoke 200, Admin-Prüfung Exit 0
- Live ohne Token: http 403, https 401
- Keine Migration, kein Schreibzugriff auf die Live-DB; Aufrufe mit Token nur in Tests

## Deviations from Plan

- Eigene Testfehler nach der Umsetzung korrigiert (im Commit d9a6589): Feldname `target` kollidierte mit dem Pest-Proxy; Audit-Test setzt die Ausnahme jetzt vor dem Entfernen aller Rollen.
- PermissionTest legt die Haus-Datenbank an (ohne sie 503), im Commit ac914d1.

## Hinweise

- Ein Nicht-Admin kann die Rechte eines Ziels ohne Rollen nicht ändern (`no_roles`, bestehende Delegationsregel).
- `effect: ""` wird durch die globale Laravel-Middleware zu `null` und löscht damit die Ausnahme.
- `pint --test` über das ganze Projekt meldet 8 ältere Stilfehler in nicht angefassten Dateien.

## Known Stubs

Keine.

## Self-Check: PASSED

Neue Dateien und vier Commits vorhanden, Suite grün.
