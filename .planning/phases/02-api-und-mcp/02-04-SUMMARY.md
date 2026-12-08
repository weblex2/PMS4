---
phase: 02-api-und-mcp
plan: 04
subsystem: api
tags: [api, sanctum, middleware, audit, rate-limit]
requires:
  - phase: 02-03
    provides: Token-Verwaltung
provides:
  - /api/v1 mit GET me und GET houses/current
  - RestrictApiTransport (api/*, mcp, docs/api*)
  - ApiErrors (einheitliches Fehlerformat)
  - EnterHouse (Hauszugang für REST und MCP), LogTokenAccess, Limiter pms-token
affects: [02-05, 02-06, 02-08, 02-09]
key-files:
  created:
    - app/Http/Middleware/RestrictApiTransport.php
    - app/Http/Middleware/ResolveApiHouse.php
    - app/Http/Middleware/LogTokenAccess.php
    - app/Support/Api/ApiErrors.php
    - app/Support/Api/EnterHouse.php
    - app/Exceptions/HouseUnavailable.php
    - app/Http/Controllers/Api/V1/MeController.php
    - app/Http/Resources/V1/UserResource.php
    - app/Http/Resources/V1/HouseResource.php
    - routes/api.php
    - tests/Feature/Api/{Transport,ErrorFormat,AccessLog,RateLimit,HouseHeader}Test.php
  modified:
    - bootstrap/app.php
    - app/Providers/AppServiceProvider.php
    - config/pms.php
    - lang/de/pms.php
    - lang/en/pms.php
    - tests/Pest.php
key-decisions:
  - "API/MCP/Doku nur HTTPS aus privaten Netzen, globale Middleware"
  - "Prioritätsliste: SetLocale und LogTokenAccess vor ThrottleRequests"
requirements-completed: []
completed: 2026-12-08
---

# Phase 02 Plan 04: API-Gerüst

**/api/v1 steht mit Transport-Schranke, Fehlerformat, Zugriffslog, Rate-Limit und Hauswahl.**

## Commits

| Task | Commit | Inhalt |
|------|--------|--------|
| 1 Test | 8b6974c | Transport, Fehlerformat (rot: 26 Fehler) |
| 1 | 62f473c | Schranke, ApiErrors, /me |
| 2 Test | 5ad81b0 | Log, Limit, Hauswahl (rot: 15 Fehler) |
| 2 | d2d5104 | Umsetzung |

## Prüfungen

- Volle Suite 571 grün, Smoke 200, Admin-Prüfung Exit 0
- Live: http://127.0.0.1/api/v1/me 403; https über Caddy ohne Token 401
- Gegenprobe: ohne den Prioritätseintrag für LogTokenAccess fehlt die 429-Zeile im Log
- Keine Migration, kein Schreibzugriff auf die Live-DB, Caddy unverändert
- Aufruf mit gültigem Token nur in Tests, nicht live (kein Live-Token angelegt)

## Deviations from Plan

- Zweiter Prioritätseintrag (SetLocale vor LogTokenAccess): sonst kommt die 429-Meldung nicht in der Benutzersprache.
- Fehlertexte unter pms.api_error (DE/EN), lang-Dateien standen nicht in der Dateiliste.
- Token-Probe-URLs in SanctumSetupTest und TokenActionsTest auf https umgestellt.
- houses/current ist eine Closure in routes/api.php (HouseController folgt in 02-05).
- API-02/03/05/06 nicht als erledigt markiert: Endpunkte und MCP-Teil folgen.

## Known Stubs

Keine.

## Self-Check: PASSED

Dateien und vier Commits vorhanden, Suite grün.
