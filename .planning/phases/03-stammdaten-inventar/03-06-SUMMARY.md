---
phase: 03-stammdaten-inventar
plan: 06
subsystem: inventar
tags: [rest, mcp, parity, live]
requires: [03-05]
provides: [REST und MCP für Zimmertypen, Zimmer, Betten, Units]
requirements-completed: [INV-01, INV-02, INV-03, INV-05]
completed: 2026-12-08
---

# Phase 3 Plan 06: Inventar per REST und MCP Summary

Das Inventar ist per REST (`room-types`, `rooms`, `rooms/{id}/beds`, `units`) und über sieben MCP-Tools (`app/Mcp/Tools/Inventory`) mit denselben Actions und Rechten wie in der Oberfläche nutzbar.

## Entscheidungen
- `SaveRoom` lehnt einen inaktiven Zimmertyp beim Anlegen und beim Typwechsel ab (Lücke aus 03-05). Ein bereits zugeordneter, inzwischen inaktiver Typ bleibt speicherbar.
- `ListInventoryTool` bündelt die Seitenausgabe der drei Listen-Tools.

## Prüfung
Volle Suite 805 grün (als www-data), Smoke und `03-admin-check.php` ok (200, Exit 0). Keine Migration, kein Dump. REST/MCP nicht mit echtem Token gegen die Live-Instanz aufgerufen.

## Deviations from Plan
- MCP-Tests: kein Rot-Lauf, Tools entstanden zusammen mit REST.
- Der REST-Commit allein lässt `ParityTest` rot; grün ab dem MCP-Commit.
- [Rule 3] `HouseUserToolsTest` führt die Tool-Liste fest auf und wurde ergänzt.

## Self-Check: PASSED
