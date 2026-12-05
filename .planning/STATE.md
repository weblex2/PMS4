---
gsd_state_version: 1.0
milestone: v1.0
milestone_name: milestone
status: executing
stopped_at: Migration auf GSD-Layout abgeschlossen; nächster Schritt `/gsd-plan-phase 1`
last_updated: "2026-12-05T20:01:00.541Z"
last_activity: 2026-12-05 -- Phase 1 planning complete
progress:
  total_phases: 11
  completed_phases: 0
  total_plans: 20
  completed_plans: 0
  percent: 0
---

# Project State

## Project Reference

See: .planning/PROJECT.md (updated 2026-12-05)

**Core value:** Eine Reservierung wird nie überbucht und jede Rechnung ist GoBD-konform unveränderlich.
**Current focus:** Phase 1 – Fundament

## Current Position

Phase: 1 of 11 (Fundament)
Plan: 0 of TBD in current phase (Plans noch nicht erstellt)
Status: Ready to execute
Last activity: 2026-12-05 -- Phase 1 planning complete

Progress: [░░░░░░░░░░] 0% (Plans) – Micro-Tasks: 3 von 16 erledigt

## Performance Metrics

**Velocity:**

- Total plans completed: 0
- Average duration: -
- Total execution time: -

**By Phase:**

| Phase | Plans | Total | Avg/Plan |
|-------|-------|-------|----------|
| - | - | - | - |

*Updated after each plan completion*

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

Last session: 2026-12-05
Stopped at: Migration auf GSD-Layout abgeschlossen; nächster Schritt `/gsd-plan-phase 1`
Resume file: None
