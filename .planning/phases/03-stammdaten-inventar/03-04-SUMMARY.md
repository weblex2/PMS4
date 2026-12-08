---
phase: 03-stammdaten-inventar
plan: 04
subsystem: api-mcp-muster
tags: [rest, mcp, parity, live]
requires: [03-03]
provides: [REST-Muster Haus-Stammdaten, MCP-Muster Haus-Stammdaten, 03-admin-check.php]
key-files:
  created:
    - app/Http/Controllers/Api/V1/AmenityController.php
    - app/Http/Resources/V1/AmenityResource.php
    - app/Mcp/Tools/MasterData/ListAmenities.php
    - app/Mcp/Tools/MasterData/SaveAmenity.php
    - tests/Feature/Mcp/ToolListTest.php
    - .planning/ops/03-admin-check.php
  modified:
    - app/Mcp/Servers/PmsServer.php
    - routes/api.php
    - tests/Feature/MasterData/AmenitiesTest.php
    - tests/Feature/Mcp/ParityTest.php
    - tests/Feature/Mcp/HouseUserToolsTest.php
requirements-completed: []
completed: 2026-12-08
---

# Phase 3 Plan 04: REST- und MCP-Muster Summary

Ausstattung ist per Oberfläche, REST (`GET/POST amenities`, `PATCH amenities/{id}`) und MCP (`list-amenities`, `save-amenity`) pflegbar, live.

## Muster für Folgepläne
- **REST:** Routen in der `ResolveApiHouse`-Gruppe, id als Zahl; Controller reicht `$request->all()` an die Action, `#[BodyParameter]` für die Doku, Liste paginiert.
- **MCP:** `HouseTool`, erste Zeile `enterHouse`; ein Save-Tool mit optionaler `id`, nur gesendete Felder per `Arr::only` weitergeben.
- **Neue Tools** auch in `ParityTest` und in die `$read`-Liste von `HouseUserToolsTest` eintragen.
- `PmsServer`: erste Seite bis 100 Tools.

## Commits
Präfix `T03-04:`, je Task Test, dann Umsetzung.

## Prüfung
Suite 768 grün, Smoke 200, `03-admin-check.php` Exit 0 (inkl. `/admin/amenities`). Keine Migration, daher kein Dump. REST/MCP nicht mit echtem Token gegen die Live-Instanz aufgerufen.

## Deviations from Plan
- [Rule 3] `HouseUserToolsTest` führt die Tool-Liste fest auf und wurde um die zwei Tools ergänzt.
- Der Rot-Lauf der MCP-Tests lief wegen eines Quoting-Fehlers im Filter nicht; die Tests wurden vor der Umsetzung committet.
- INV-01 nicht als erledigt markiert: Zimmertypen folgen.

## Self-Check: PASSED
