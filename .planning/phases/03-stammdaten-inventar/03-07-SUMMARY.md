---
phase: 03-stammdaten-inventar
plan: 07
subsystem: inventar
tags: [sperren, filament, rest, mcp, live]
requires: [03-06]
provides: [UnitBlock mit scopeOverlapping, Sperren in Oberfläche, REST und MCP]
key-files:
  created:
    - app/Models/House/UnitBlock.php
    - app/Actions/Inventory/SaveUnitBlock.php
    - app/Actions/Inventory/ListUnitBlocks.php
    - app/Actions/Inventory/DeleteUnitBlock.php
    - app/Filament/Resources/UnitBlocks/
    - app/Http/Controllers/Api/V1/UnitBlockController.php
    - app/Mcp/Tools/Inventory/
  modified:
    - app/Filament/Concerns/HouseMasterDataAccess.php
    - routes/api.php
    - lang/de/pms.php
    - lang/en/pms.php
requirements-completed: [INV-04]
completed: 2026-12-08
---

# Phase 3 Plan 07: Sperren Summary

Units sind unter `/admin/unit-blocks`, per REST (`unit-blocks`) und MCP (`list-`, `save-`, `delete-unit-block`) sperrbar. Schreiben braucht `units.block`, Lesen `units.block` oder `masterdata.view`.

## Für Phase 5
`UnitBlock::overlapping($from, $to)` mit halboffenem Zeitraum. Eine Sperre der Saal-Unit meint den ganzen Saal; die Auswertung (Saal/Betten) ist noch offen.

## Entscheidungen
- `HouseMasterDataAccess::houseRight()` nimmt mehrere Rechte; die Sperren-Resource überschreibt Ansehen, Anlegen, Ändern, Löschen.
- Auswahl im Formular: nur buchbare (aktive) Units plus die bereits gesperrte. REST/MCP nehmen jede vorhandene Unit an.
- Sperren werden beim Aufheben gelöscht (Audit-Eintrag bleibt).

## Prüfung
Volle Suite 817 grün (als www-data), Smoke 200, `03-admin-check.php` Exit 0. Keine Migration (`unit_blocks` war in beiden Haus-DBs vorhanden), kein Dump. Oberfläche nicht im Browser angesehen, REST/MCP nicht mit echtem Token live aufgerufen. Gleichzeitige Sperren (Zeilensperre) sind nicht per Test geprüft.

## Deviations from Plan
- [Rule 1] Konventionstest: Bestätigungsdialog braucht `requiresConfirmation` und beide Button-Texte; ergänzt.
- [Rule 3] `HouseUserToolsTest` führt die Tool-Liste fest auf und wurde ergänzt.

## Commits
Vier Commits mit Präfix `T03-07:` (je Task Test rot, dann Umsetzung).

## Self-Check: PASSED
