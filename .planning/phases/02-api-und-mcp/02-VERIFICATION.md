---
phase: 02-api-und-mcp
verified: 2026-12-08
status: passed
score: 5/5 success criteria
overrides_applied: 0
---

# Phase 2: API & MCP-Grundlage, Verifikation

**Status:** passed (Erstverifikation)

## Erfolgskriterien

| # | Kriterium | Status | Beleg |
|---|-----------|--------|-------|
| 1 | Tokens erstellen/widerrufen, Rechte des Benutzers, sonst 401 | VERIFIED | `Actions/Tokens`, Seite `ApiTokens` (Profil und Benutzerliste), inaktive Benutzer über `authenticateAccessTokensUsing`; live ohne Token https 401 |
| 2 | `/api/v1` mit `X-House-Id`, unzulässiges Haus 403 | VERIFIED | `routes/api.php`, `ResolveApiHouse` über `EnterHouse`, `HouseHeaderTest` |
| 3 | Einheitliches Fehlerformat, Version, OpenAPI | VERIFIED | `ApiErrors` in `bootstrap/app.php`, `/docs/api(.json)`, `OpenApiTest`; live ohne Anmeldung 401, http 403 |
| 4 | MCP-Tools über dieselben Actions und Rechte | VERIFIED | 16 Tools in `PmsServer`, `ParityTest`, Tool-Tests |
| 5 | Audit und Rate-Limit | VERIFIED | `LogTokenAccess`, Limiter `pms-token` (120/min), `AccessLogTest`, `RateLimitTest` |

Volle Suite am 2026-12-08 selbst ausgeführt: 730 grün (5590 Assertions).

## Requirements

API-01, API-02, API-03, API-04, API-05, API-06, MCP-01, MCP-02, MCP-03: erfüllt (Belege oben; MCP-03 als Konvention `.planning/API-MCP-KONVENTION.md` plus `ParityTest`, Abnahme je Folgephase).

## Entscheidungen

| ID | Status | Beleg |
|----|--------|-------|
| D-01 | erfüllt | `CreateToken`/`RevokeToken`: Admin oder selbst |
| D-02 | erfüllt | `sanctum.expiration` null |
| D-03 | erfüllt | `CreateUserRemotely::assertAllowed`, keine Token-Route, kein Token-Tool |
| D-04 | erfüllt | Rollen/Rechte-Endpunkte und -Tools über `AssignUserHouseRoles`, `SetUserHouseRight`, `DelegationRules` |
| D-05 | erfüllt in der App | `RestrictApiTransport` (HTTPS, private Netze). FritzBox-Portfreigaben nicht selbst geprüft |
| D-06 | erfüllt (siehe Hinweis) | `/me` nur GET, kein Profil-Tool |
| D-07 | erfüllt | `RemoteHouseInput` in REST und MCP |

## Live-Stand (nur gelesen)

- `personal_access_tokens`: 0 Zeilen
- Audit: 1x `token_created` (12:03), 2x `mcp_access` (12:08, `server/discover`, `tools/list`), 1x `token_revoked` (12:09)
- Kein `tools/call` und kein `api_access` im Live-Audit

## Hinweise (nicht blockierend)

- Live wurde kein Tool aufgerufen; Prüfschritt 3 der Checkliste ist nur durch Tests und Alex' Gesamtabnahme gedeckt.
- Ein Admin kann über `PATCH users/{eigene ID}` bzw. `update-user` seinen eigenen Namen, E-Mail und Sprache ändern (Benutzerverwaltung). D-06 wird nach Research Q1 als "kein Profil-Endpunkt" gelesen. Falls strenger gemeint: Selbstsperre in `UpdateUserRemotely`.
- Live-`.env`: `APP_ENV=local`, `APP_DEBUG=true`.
- Restore des Abnahme-Dumps nach `pms` ungetestet.
