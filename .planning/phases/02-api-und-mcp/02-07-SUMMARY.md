---
phase: 02-api-und-mcp
plan: 07
subsystem: api
tags: [mcp, houses, users, audit, rate-limit]
requires:
  - phase: 02-06
    provides: Actions für Häuser, Benutzer und Rechte
provides:
  - MCP-Server unter /mcp mit whoami, Haus- und Benutzer-Tools
  - PmsTool (Vertrag für 02-08), Trait AdminOnly, Audit-Event mcp_access
affects: [02-08, 02-09]
key-files:
  created:
    - app/Mcp/Servers/PmsServer.php
    - app/Mcp/Tools/PmsTool.php
    - app/Mcp/Tools/AdminOnly.php
    - app/Mcp/Tools/Houses/
    - app/Mcp/Tools/Users/
    - routes/ai.php
    - tests/Feature/Mcp/McpHttpTest.php
    - tests/Feature/Mcp/BaseToolTest.php
    - tests/Feature/Mcp/HouseUserToolsTest.php
  modified:
    - app/Http/Middleware/LogTokenAccess.php
    - bootstrap/app.php
    - lang/de/pms.php
    - lang/en/pms.php
    - tests/Pest.php
key-decisions:
  - "Tools erben von PmsTool und implementieren execute(); handle() ist final"
  - "/mcp nutzt außerhalb der Tools das Fehlerformat der API"
requirements-completed: [API-05, API-06, MCP-01]
completed: 2026-12-08
---

# Phase 02 Plan 07: MCP-Server, Häuser und Benutzer

**/mcp ist live: elf Tools über dieselben Actions wie REST, mit Zugriffslog und gemeinsamem Rate-Limit.**

## Commits

| Task | Commit | Inhalt |
|------|--------|--------|
| 1 Test | 172b8b6 | Transport, Basis-Tool (rot) |
| 1 | d0bb48a | Server, Route, Log, PmsTool, whoami |
| 2 Test | e26e6f7 | Haus- und Benutzer-Tools (rot: 25 Fehler) |
| 2 | 8e4b6d4 | Zehn Tools, AdminOnly |

## Prüfungen

- Volle Suite 683 grün, Pint auf den geänderten Dateien sauber
- Smoke 200, Admin-Prüfung Exit 0
- Live ohne Token: http 403, https 401
- Keine Migration, kein Schreibzugriff auf die Live-DB; Aufrufe mit Token nur in Tests
- Nicht mit einem echten MCP-Client gegen die Live-App geprüft

## Deviations from Plan

- [Rule 2] `bootstrap/app.php`: ApiErrors gilt auch für `mcp`. Sonst hätten Fehler außerhalb der Tools bei APP_DEBUG=true den Exception-Text ausgegeben.
- [Rule 2] PmsTool beantwortet auch ModelNotFound mit "Nicht gefunden".
- Neuer Text `pms.api_error.confirm_house_removal` (DE/EN), Test-Helper `mcpCall`.
- MCP-02 bleibt offen (Hauswahl und Rechte-Tools in 02-08).

## Hinweise

- Nicht-Admins bekommen bei Admin-Tools über das Protokoll "Tool not found" (ausgeblendet); die Actions prüfen zusätzlich selbst (getestet).
- Anfragen mit falschen MCP-Kopfzeilen oder fremdem Origin weist laravel/mcp vor der Anmeldung ab; sie stehen nicht im Audit.
- `house_id` im `mcp_access`-Eintrag ist leer, bis ein Tool das Request-Attribut `ResolveApiHouse::ATTRIBUTE` setzt (02-08).

## Known Stubs

Keine.

## Self-Check: PASSED

Neue Dateien und vier Commits vorhanden, Suite grün.
