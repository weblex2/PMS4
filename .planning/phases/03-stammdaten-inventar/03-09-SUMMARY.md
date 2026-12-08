---
phase: 03-stammdaten-inventar
plan: 09
subsystem: stammdaten
tags: [verpflegungsarten, filament, rest, mcp, live]
requires: [03-08]
provides: [MealType::components, SaveMealType]
key-files:
  created:
    - app/Models/House/MealType.php
    - app/Actions/MasterData/{ListMealTypes,SaveMealType}.php
    - app/Filament/Resources/MealTypes/
    - app/Http/Controllers/Api/V1/MealTypeController.php
    - app/Http/Resources/V1/MealTypeResource.php
    - app/Mcp/Tools/MasterData/{ListMealTypes,SaveMealType}.php
    - tests/Feature/MasterData/MealTypesTest.php
  modified:
    - app/Mcp/Servers/PmsServer.php
    - routes/api.php
    - lang/de/pms.php
    - lang/en/pms.php
    - tests/Feature/Mcp/ParityTest.php
    - tests/Feature/Mcp/HouseUserToolsTest.php
requirements-completed: [MD-02]
completed: 2026-12-08
---

# Phase 3 Plan 09: Verpflegungsarten Summary

Verpflegungsarten sind unter `/admin/meal-types`, per REST (`GET/POST meal-types`, `PATCH meal-types/{id}`) und MCP (`list-meal-types`, `save-meal-type`) pflegbar, live.

## Verhalten
- Bausteine nur eine Ebene: kein Selbstbezug, ein Typ mit Bausteinen ist kein Baustein, ein verwendeter Baustein bekommt keine.
- `component_ids` fehlt: Bausteine bleiben. `[]`: werden geleert. Änderungen stehen im Audit-Log.
- Inaktive Typen sind im Formular nicht neu wählbar (bereits zugeordnete bleiben); REST/MCP lassen sie zu.

## Prüfung
Volle Suite 841 grün (als www-data), Smoke 200, `03-admin-check.php` Exit 0. Keine Migration, kein Dump. Oberfläche nicht im Browser angesehen, REST/MCP nicht mit echtem Token live aufgerufen. Gleichzeitige Bausteinänderungen (Sperre) nicht per Test geprüft.

## Deviations from Plan
- [Rule 2] Zeilensperre auf `meal_types` beim Ändern der Bausteine.
- [Rule 3] `HouseUserToolsTest` um die zwei Tools ergänzt.

## Offen (außerhalb des Plans)
`pint --test app` meldet Stilfehler in vier unberührten Dateien (SwitchHouse, EditProfile, User, AppServiceProvider), ebenso in einigen älteren Tests.

## Commits
Vier Commits mit Präfix `T03-09:` (je Task Test, dann Umsetzung).

## Self-Check: PASSED
