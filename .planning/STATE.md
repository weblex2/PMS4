# Project State

## Project Reference

See: .planning/PROJECT.md (updated 2026-12-05)

**Core value:** Eine Reservierung wird nie überbucht und jede Rechnung ist GoBD-konform unveränderlich.
**Current focus:** Phase 1 – Fundament

## Current Position

Phase: 1 of 8 (Fundament)
Plan: 0 of TBD in current phase (Plans noch nicht erstellt)
Status: In progress (Micro-Tasks T01, T02, T09 erledigt; Planung der Phase offen)
Last activity: 2026-12-05 — .planning auf GSD-Layout migriert; zuvor T01 (`bf03adf`), T02 (`d429704`), T09 (`0fa090c`); `php artisan test` 13/13 grün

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

### Pending Todos

- Aufgabenblätter T06–T08, T11–T16 schreiben (T04–T08 sind Architekturteile, besonders sorgfältig prüfen)
- Nach T10: Designer-Spezifikation umsetzen (Filament-Theme, Login Deutsch, rollenbasierte Navigation, Hausumschalter oben, WCAG AA)

### Blockers/Concerns

- Passwörter wechseln: Root von CT 105 und DB-Benutzer `pms` wurden im Chat gepostet → vor Veröffentlichung ändern (Alex)
- Subdomain `pms.noppenberger.org` (Alex manuell): DNS `pms` → CNAME `home.noppenberger.org`; Fritzbox: feste IP für CT 105; Zugang zum Caddy-Host 192.168.178.11. Caddy-Block vorbereitet, nicht aktiv (`.planning/ops/Caddyfile.pms.disabled`, `env-changes.txt`); Aktivieren erst nach T10, dann `APP_DEBUG=false`, `APP_ENV=production`
- Ressourcen-Wächter CT 105: Live-Nachweis eines echten Cron-Laufs im Log steht aus
- Rechtliche Angaben im `REQUIREMENTS-CATALOG.md` sind fachlich nicht geprüft
- Bestätigung der Oberflächensprache Deutsch durch Alex nicht ausdrücklich dokumentiert (wird so umgesetzt)

## Deferred Items

Items acknowledged and carried forward from previous milestone close:

| Category | Item | Status | Deferred At |
|----------|------|--------|-------------|
| *(none)* | | | |

## Session Continuity

Last session: 2026-12-05
Stopped at: Migration auf GSD-Layout abgeschlossen; nächster Schritt `/gsd-plan-phase 1`
Resume file: None
