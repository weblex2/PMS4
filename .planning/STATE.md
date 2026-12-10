---
gsd_state_version: 1.0
milestone: v1.0
milestone_name: milestone
status: executing
stopped_at: Phase 03.1 context gathered
last_updated: "2026-12-10T09:30:15.035Z"
last_activity: 2026-12-10 -- Phase 03.1 execution started
progress:
  total_phases: 14
  completed_phases: 4
  total_plans: 61
  completed_plans: 56
  percent: 29
---

# Project State

## Project Reference

See: .planning/PROJECT.md (updated 2026-12-05)

**Core value:** Eine Reservierung wird nie überbucht und jede Rechnung ist GoBD-konform unveränderlich.
**Current focus:** Phase 03.1 — uebersetzungen-pflegbar

## Current Position

Phase: 03.1 (uebersetzungen-pflegbar) — EXECUTING
Plan: 1 of 5
Status: Executing Phase 03.1
Last activity: 2026-12-10 -- Phase 03.1 execution started

Progress: [██████████] 100%

## Performance Metrics

**Velocity:**

- Total plans completed: 20
- Average duration: -
- Total execution time: -

**By Phase:**

| Phase | Plans | Total | Avg/Plan |
|-------|-------|-------|----------|
| 1 | 20 | - | - |

*Updated after each plan completion*
| Phase 01.1 P01 | 8min | 3 tasks | 6 files |
| Phase 01.1 P02 | 5min | 2 tasks | 10 files |
| Phase 01.1 P03 | 4min | 2 tasks | 3 files |
| Phase 01.1 P04 | 6min | 2 tasks | 12 files |
| Phase 01.1 P05 | 15min | 2 tasks | 27 files |
| Phase 01.1 P06 | 8min | 2 tasks | 15 files |
| Phase 01.1 P07 | 8min | 2 tasks | 25 files |
| Phase 01.1 P08 | 10min | 2 tasks | 9 files |
| Phase 01.1 P09 | 8min | 1 tasks | 10 files |
| Phase 01.1 P10 | 8min | 2 tasks | 5 files |
| Phase 01.1 PP11 | 12min | 2 tasks | 13 files |
| Phase 01.1 PP12 | 15min | 2 tasks | 9 files |
| Phase 02 P01 | 12min | 2 tasks | 15 files |
| Phase 02 P02 | 8min | 3 tasks | 8 files |
| Phase 02 P03 | 10min | 2 tasks | 10 files |
| Phase 02 PP04 | 10min | 2 tasks | 19 files |
| Phase 02 P05 | 10min | 2 tasks | 12 files |
| Phase 02 P06 | 10min | 2 tasks | 9 files |
| Phase 02 P07 | 12min | 2 tasks | 20 files |

## Accumulated Context

### Decisions

Decisions sind in PROJECT.md (Key Decisions) protokolliert. Aktuell wichtig:

- [Phase 1]: Jedes Haus hat eine eigene DB `pms_house_<id>`, eigene schlanke Lösung ohne stancl/tenancy
- [Phase 1]: Tests nur gegen `pms_test` / `pms_test_house_*`, nicht parallel
- [Phase 1]: Reihenfolge der nächsten Tasks T10 → T03 → T04 → T05; Blätter in `.planning/phases/01-fundament/tasks/`
- [Phase 1]: Blätter für T06–T08 und T11–T16 fehlen noch (Kurzbeschreibung in `PHASE1-MICROTASKS.md`)

- [Roadmap 05.12.]: Neue Anforderungen aufgenommen (Jugendherbergen/Hostels): 25 neue Requirements (I18N-01/02, AUTH-05/06, MD-01..04, NUM-01..04, ACC-01/02, PRICE-05/06, GUEST-01/02, GRP-01..03, MEAL-01..03, CAL-03), gesamt 78, später 87; Roadmap damals 10 Phasen (neu: Gruppen-Zimmerbelegung, Verpflegung; alt 5–8 → 8–11, danach durch D-R14 nochmals +1 ab Phase 2); Phase 1 bekommt I18N-01/02 (D-R10)
- [Roadmap 05.12.]: DATEV-Export bleibt v2+ (nicht v1); Debitorennummern über Nummernkreise in v1

- [Roadmap 05.12.]: D-R14 API + MCP: neue Phase 2 „API & MCP-Grundlage“ (API-01..06, MCP-01..03), alle Folgephasen +1 → 11 Phasen, 87 Requirements; ab Phase 3 Querschnitts-Criterion API+MCP je Phase; Phase 1 Success Criterion 7: Fachlogik in Actions
- [Phase 01.1]: Neue Rechte-Tabellen heißen access_* (Spatie belegt roles)
- [Phase 01.1]: EffectivePermissions ist der einzige Rechte-Resolver (je Haus, ohne Cache)
- [Phase 01.1]: 100004 ist live: is_admin und Startrollen übernommen; bis Plan 05 schreibt die Oberfläche nur Spatie
- [Phase ?]: [Phase 01.1]: is_admin wird nur über SetUserAdminFlag geschrieben; AdminGuard sperrt alle aktiven Admins vor dem ersten Schreiben
- [Phase 01.1]: Admin wird nur noch über users.is_admin erkannt; Enum Role hat keinen Admin-Case mehr
- [Phase 01.1]: Kein Enum Role und kein HasRoles mehr; Spatie-Paket und Alttabellen bleiben bis Plan 14
- [Phase 01.1]: Hausentzug protokolliert rights_removed; UpdateUser nur für aktive Admins
- [Phase 01.1]: Rollen-Vorlagen nur über Actions in App/Actions/Rights; Pivot-Schreibwege in RoleRules mit Audit
- [Phase 01.1]: Delegation nur über DelegationRules; beide Schreib-Actions sperren zuerst Akteur und Ziel
- [Phase 01.1]: Rechteverlust bei offener Matrix endet mit 403 (Filament-Prüfung je Anfrage bleibt)
- [Phase 01.1]: Benutzerrechte listet je Haus nur Mitglieder (auch für Admins); Ziel ohne Mitgliedschaft ergibt 403
- [Phase 01.1]: Spatie entfernt (Migration 100005 live); CLAUDE.md-Patch in .planning/ops noch anzuwenden
- [Phase 02]: Haus- und Benutzer-Actions prüfen den Akteur selbst; Lesen über VisibleHouses, UserDirectory, HouseUsers
- [Phase 02]: Token-Auth nur per Bearer (sanctum.guard leer); Doku unter /docs/api nur angemeldet
- [Phase 02]: Token-Klartext nur in privater Livewire-Eigenschaft; Tokens erstellen nur in der Oberfläche
- [Phase 02]: API/MCP/Doku nur HTTPS aus privaten Netzen; Hauszugang für REST und MCP nur über EnterHouse
- [Phase 02]: Remote-Schreibwege (API/MCP) über CreateUserRemotely, UpdateUserRemotely, RemoteHouseInput
- [Phase 02]: Rollen setzen (Oberfläche, REST, MCP) nur über AssignUserHouseRoles
- [Phase 02]: MCP-Tools erben von PmsTool (execute); Fehlerbehandlung nur dort
- [Phase 3]: D-24: Steuerwerte korrigierbar, Sperre ab Verwendung in Phase 10 über TaxRateValueRules::isUsed

### Pending Todos

- Vor Planung Phase 4 und 10: Detailklärung artikelbasierte Buchhaltung (ACC-01/02) mit Alex
- Vor Planung Phase 10: GoBD-Umgang mit Lücken in Rechnungsnummern (NUM-03, fachlich ungeprüft)
- Alex bestätigen: Rechte-Matrix (AUTH-05/06) erst in Phase 11, Phase 1 nur feste Rollen

- Aufgabenblätter T06–T08, T11–T16 schreiben (T04–T08 sind Architekturteile, besonders sorgfältig prüfen)
- Nach T10: Designer-Spezifikation umsetzen (Filament-Theme, Login Deutsch, rollenbasierte Navigation, Hausumschalter oben, WCAG AA)

### Blockers/Concerns

- Passwörter wechseln: Root von CT 105 und DB-Benutzer `pms` wurden im Chat gepostet → vor Veröffentlichung ändern (Alex)
- Subdomain `pms.noppenberger.org` (Alex manuell): DNS `pms` → CNAME `home.noppenberger.org`; Fritzbox: feste IP für CT 105; Zugang zum Caddy-Host 192.168.178.11. Caddy-Block vorbereitet, nicht aktiv (`.planning/ops/Caddyfile.pms.disabled`, `env-changes.txt`); Aktivieren erst nach T10, dann `APP_DEBUG=false`, `APP_ENV=production`
- Ressourcen-Wächter CT 105: Live-Nachweis eines echten Cron-Laufs im Log steht aus
- Rechtliche Angaben im `REQUIREMENTS-CATALOG.md` sind fachlich nicht geprüft
- Neue fachliche Annahmen (Blacklist/DSGVO, Allergien als Gesundheitsdaten, Aufsichtsregeln bei Schulklassen, Nummernkreis-Lücken) sind fachlich ungeprüft

## Deferred Items

Items acknowledged and carried forward from previous milestone close:

| Category | Item | Status | Deferred At |
|----------|------|--------|-------------|
| *(none)* | | | |

## Session Continuity

Last session: 2026-12-10T09:22:19.314Z
Stopped at: Phase 03.1 context gathered
Resume file: .planning/phases/03.1-uebersetzungen-pflegbar/03.1-CONTEXT.md
