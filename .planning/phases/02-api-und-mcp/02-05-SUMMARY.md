---
phase: 02-api-und-mcp
plan: 05
subsystem: api
tags: [api, houses, users]
requires:
  - phase: 02-04
    provides: API-Gerüst, Fehlerformat, Zugriffslog
provides:
  - /api/v1/houses und /api/v1/users (lesen, anlegen, ändern, aktivieren)
  - CreateUserRemotely, UpdateUserRemotely, RemoteHouseInput (auch für MCP, 02-07)
affects: [02-07, 02-09]
key-files:
  created:
    - app/Http/Controllers/Api/V1/HouseController.php
    - app/Http/Controllers/Api/V1/UserController.php
    - app/Actions/Houses/RemoteHouseInput.php
    - app/Actions/Users/CreateUserRemotely.php
    - app/Actions/Users/UpdateUserRemotely.php
    - app/Exceptions/HouseRemovalNeedsConfirmation.php
    - tests/Feature/Api/HousesApiTest.php
    - tests/Feature/Api/UsersApiTest.php
  modified:
    - app/Actions/Users/UpdateUser.php
    - app/Http/Resources/V1/UserResource.php
    - routes/api.php
    - tests/Pest.php
key-decisions:
  - "confirm_house_removal zählt nur als echtes true"
  - "Benutzer-Endpunkte liefern house_ids, /me nicht"
requirements-completed: [API-03]
completed: 2026-12-08
---

# Phase 02 Plan 05: Häuser und Benutzer per REST

**Häuser und Benutzer sind über /api/v1 nutzbar; Passwort, Admin-Kennzeichen und Logo bleiben gesperrt.**

## Commits

| Task | Commit | Inhalt |
|------|--------|--------|
| 1 Test | aa0df73 | Häuser-Endpunkte (rot: 15 Fehler) |
| 1 | 58159f3 | HouseController, RemoteHouseInput |
| 2 Test | ca6e0ad | Benutzer-Endpunkte (rot: 29 Fehler) |
| 2 | 0964b16 | UserController, Remote-Actions, bool-Cast in UpdateUser |

## Prüfungen

- Volle Suite 616 grün, Pint sauber
- Smoke 200, Admin-Prüfung Exit 0
- Live ohne Token: http 403, https 401
- Keine Migration, kein Schreibzugriff auf die Live-DB; Aufrufe mit Token nur in Tests

## Deviations from Plan

- [Rule 2] `house_ids` in den Benutzer-Antworten ergänzt: ohne den Ist-Stand lässt sich `houses` nicht sicher ändern.
- Test-Helper `apiSend` in `tests/Pest.php`.
- API-02 bleibt offen (02-06 folgt).

## Hinweise

- Wie in der Oberfläche setzt `PATCH houses/{id}` mit `is_active: true` nur das Kennzeichen; die Haus-DB legt nur `PUT houses/{id}/active` bei Bedarf an. Bestehendes Verhalten, nicht geändert.
- Ein Nicht-Admin, der beim eigenen Haus `logo` mitschickt, bekommt 422 statt 403 (geändert wird nichts).

## Known Stubs

Keine.

## Self-Check: PASSED

Neue Dateien und vier Commits vorhanden, Suite grün.
