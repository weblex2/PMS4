---
phase: 2
slug: api-und-mcp
status: draft
nyquist_compliant: true
wave_0_complete: false
created: 2026-12-08
---

# Phase 2 — Validation Strategy

Grundlage: 02-RESEARCH.md, Abschnitt "Validation Architecture".

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Pest 5, MariaDB `pms_test` / `pms_test_house_*`, nicht parallel |
| **Config file** | `phpunit.xml` |
| **Quick run command** | Befehl aus LIVE-RUNBOOK Abschnitt 2 mit `--filter=...` |
| **Full suite command** | `ssh root@192.168.178.134 'cd /var/www/pms && test ! -f bootstrap/cache/config.php && rtk test runuser -u www-data -- env -u DB_DATABASE -u DB_URL php artisan test'` |
| **Estimated runtime** | nicht gemessen |
| **Ausgangsstand** | 478 Tests grün (01.1-Verifikation) |

## Sampling Rate

- Nach jedem Task-Commit: Quick run mit dem Filter des Tasks
- Am Ende jedes Plans: volle Suite, Smoke-Test (Runbook 3), Admin-Prüfung (3b)
- Vor `/gsd:verify-work`: volle Suite grün

## Per-Task Verification Map

02-02-01 (Paketprüfung) und 02-09-02 (Abnahme) sind Checkpoints, siehe Manual-Only.

| Task ID | Plan | Wave | Requirement | Threat Ref | Secure Behavior | Test Type | Automated Command | File Exists | Status |
|---------|------|------|-------------|------------|-----------------|-----------|-------------------|-------------|--------|
| 02-01-01 | 01 | 1 | API-02, MCP-02 | T-02-01 | Nur aktive Admins schreiben | feature | `--filter='ActionAuthorization\|HouseActions\|UserActions'` | ❌ W0 | ⬜ pending |
| 02-01-02 | 01 | 1 | API-02 | T-02-02 | Gleiche 403 für unbekannt und fremd | feature | `volle Suite` | — | ⬜ pending |
| 02-02-02 | 02 | 2 | API-04 | T-02-03 | Doku für Gäste gesperrt | smoke | `curl /docs/api(.json) ungleich 200 + voll` | — | ⬜ pending |
| 02-02-03 | 02 | 2 | API-01 | T-02-04 | Inaktiv/widerrufen/Session = 401, kein Ablauf | feature | `--filter='SanctumSetup'` | ❌ W0 | ⬜ pending |
| 02-03-01 | 03 | 3 | API-01 | T-02-06, T-02-08 | Selbst/Admin ja, fremd nein, Audit | feature | `--filter='TokenActions'` | ❌ W0 | ⬜ pending |
| 02-03-02 | 03 | 3 | API-01 | T-02-07 | Klartext einmalig | feature | `--filter='ApiTokensPage'` | ❌ W0 | ⬜ pending |
| 02-04-01 | 04 | 4 | API-03 | T-02-09, T-02-10 | http/öffentlich 403, Fehlerformat ohne Trace | feature | `--filter='Transport\|ErrorFormat'` | ❌ W0 | ⬜ pending |
| 02-04-02 | 04 | 4 | API-02, API-05, API-06 | T-02-11, T-02-12, T-02-14 | 429 wird auditiert, gleiche 403 | feature | `--filter='AccessLog\|RateLimit\|HouseHeader'` | ❌ W0 | ⬜ pending |
| 02-05-01 | 05 | 5 | API-02 | T-02-16 | Admin-only, Logo abgelehnt (D-07) | feature | `--filter='HousesApi'` | ❌ W0 | ⬜ pending |
| 02-05-02 | 05 | 5 | API-02, API-03 | T-02-15, T-02-17 | D-03, D-06, Selbstschutz bei 0/"0" | feature | `--filter='UsersApi'` | ❌ W0 | ⬜ pending |
| 02-06-01 | 06 | 6 | API-02 | T-02-19 | Ohne users.view 403 | feature | `--filter='PermissionTest'` | ❌ W0 | ⬜ pending |
| 02-06-02 | 06 | 6 | API-02 | T-02-18 | Delegation, nicht zuweisbare Rollen bleiben | feature | `--filter='RightsApi\|AssignUserHouseRoles\|EditUserRights'` | ❌ W0 | ⬜ pending |
| 02-07-01 | 07 | 7 | MCP-01, API-05, API-06 | T-02-23, T-02-26 | 401 ohne Token, 429 im Audit, keine Interna | feature | `--filter='McpHttp\|BaseTool'` | ❌ W0 | ⬜ pending |
| 02-07-02 | 07 | 7 | MCP-02 | T-02-20, T-02-21 | D-03, D-06, D-07, Selbstschutz | feature | `--filter='HouseUserTools'` | ❌ W0 | ⬜ pending |
| 02-08-01 | 08 | 8 | MCP-02 | T-02-27 | Gleiche Rechte wie REST | feature | `--filter='RightsTools'` | ❌ W0 | ⬜ pending |
| 02-08-02 | 08 | 8 | MCP-03 | — | Jede Route hat ein Tool | feature | `--filter='ParityTest'` | ❌ W0 | ⬜ pending |
| 02-09-01 | 09 | 9 | API-04 | T-02-24 | Doku nur für aktive Benutzer | feature | `--filter='OpenApi'` | ❌ W0 | ⬜ pending |

*Status: ⬜ pending · ✅ green · ❌ red*

## Wave 0 Requirements

Framework vorhanden. Die neuen Testdateien fehlen noch und entstehen test-zuerst im jeweiligen Task (kein eigener Wave-0-Plan):

- [ ] `tests/Feature/Api/`: ActionAuthorization, ReadActions, Transport, ErrorFormat, HouseHeader, AccessLog, RateLimit, HousesApi, UsersApi, Permission, RightsApi, OpenApi
- [ ] `tests/Feature/Tokens/`: SanctumSetup, TokenActions, ApiTokensPage
- [ ] `tests/Feature/Rights/AssignUserHouseRolesTest.php`
- [ ] `tests/Feature/Mcp/`: McpHttp, BaseTool, HouseUserTools, RightsTools, Parity
- [ ] `tests/Pest.php`: Helfer für HTTPS-URL, Token-Header, `forgetGuards` (Plan 04)

## Manual-Only Verifications

| Behavior | Requirement | Why Manual | Test Instructions |
|----------|-------------|------------|-------------------|
| Paketprüfung dedoc/scramble | API-04 | Vertrauensentscheidung | Plan 02, Task 1 |
| Echter MCP-Client per HTTPS | MCP-01 | Proxy und Client ausserhalb der Tests | Plan 09, Task 2 |
| Keine Portfreigabe von aussen (D-05) | — | Router-Konfiguration | Plan 09, Task 2 |

## Validation Sign-Off

- [x] Alle auto-Tasks haben `<automated>`
- [x] Keine 3 Tasks in Folge ohne automatische Prüfung
- [x] Keine Watch-Modi
- [x] `nyquist_compliant: true`
- [ ] Wave-0-Dateien angelegt

**Approval:** pending
