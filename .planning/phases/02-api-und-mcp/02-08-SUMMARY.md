---
phase: 02-api-und-mcp
plan: 08
subsystem: api
tags: [mcp, rights, parity]
requires:
  - phase: 02-07
    provides: PmsServer, PmsTool
provides:
  - Rechte-Tools, HouseTool, DescribeUserRights, Paritätstest, API-MCP-KONVENTION.md
affects: [02-09, Phase 3+]
key-files:
  created:
    - app/Mcp/Tools/HouseTool.php
    - app/Mcp/Tools/Rights/
    - app/Actions/Rights/DescribeUserRights.php
    - tests/Feature/Mcp/RightsToolsTest.php
    - tests/Feature/Mcp/ParityTest.php
    - .planning/API-MCP-KONVENTION.md
  modified:
    - app/Mcp/Servers/PmsServer.php
    - app/Http/Controllers/Api/V1/HouseUserController.php
    - tests/Feature/Mcp/HouseUserToolsTest.php
key-decisions:
  - "Hausgebundene Tools erben HouseTool und rufen zuerst enterHouse (EnterHouse)"
  - "Rechte-Tools sind für alle sichtbar, das Recht prüfen die Actions je Haus"
requirements-completed: [MCP-02, MCP-03]
completed: 2026-12-08
---

# Phase 02 Plan 08: Rechte-Tools, Parität, Konvention

**Fünf Rechte-Tools über dieselben Actions wie REST; ein REST-Endpunkt ohne Tool macht die Suite rot.**

## Commits

| Task | Commit | Inhalt |
|------|--------|--------|
| 1 Test | c0e7694 | Rechte-Tools (rot: 18 Fehler) |
| 1 | 0aee1a3 | Tools, HouseTool, DescribeUserRights |
| 2 | 1298aa4 | ParityTest, Konvention |

## Prüfungen

- Volle Suite 703 grün; Pint auf app/Mcp, app/Actions/Rights, app/Http, tests/Feature/Mcp sauber
- Smoke 200, Admin-Prüfung Exit 0, /mcp ohne Token: http 403, https 401
- Keine Migration, kein Schreibzugriff auf die Live-DB
- Nicht mit einem echten MCP-Client gegen die Live-App geprüft

## Deviations from Plan

- [Rule 2] `DescribeUserRights` aus dem Controller herausgezogen, damit REST und MCP dieselbe Antwort liefern.
- [Rule 2] `HouseTool` als gemeinsame Basis; setzt `house_id` für den `mcp_access`-Eintrag (Hinweis aus 02-07).
- Bestehender Test der Tool-Liste (HouseUserToolsTest) um die fünf Tools ergänzt.
- ParityTest war direkt grün (Task 2 hat keinen Produktionscode), daher kein roter Test-Commit.

## Deferred Issues

`pint --test app tests` meldet 8 Stilfehler in Dateien, die dieser Plan nicht geändert hat.

## Known Stubs

Keine.

## Self-Check: PASSED

Dateien und drei Commits vorhanden, Suite grün.
