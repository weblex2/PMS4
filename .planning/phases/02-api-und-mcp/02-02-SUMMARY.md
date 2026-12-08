---
phase: 02-api-und-mcp
plan: 02
subsystem: auth
tags: [sanctum, scramble, mcp, migration]
requires:
  - phase: 02-01
    provides: Rechteprüfung in den Actions
provides:
  - Token-Auth über Guard sanctum (nur Bearer, kein Ablauf, inaktive Benutzer 401)
  - Tabelle personal_access_tokens live
  - OpenAPI-Doku unter /docs/api nur angemeldet
affects: [02-03, 02-04, 02-07, 02-09]
tech-stack:
  added: [laravel/sanctum 4.5.0, laravel/mcp 1.3.0, dedoc/scramble 0.13.55, symfony/yaml 8.2.0]
key-files:
  created:
    - config/scramble.php
    - config/sanctum.php
    - database/migrations/2026_12_08_111459_create_personal_access_tokens_table.php
    - tests/Feature/Tokens/SanctumSetupTest.php
  modified:
    - composer.json
    - composer.lock
    - app/Models/User.php
    - app/Providers/AppServiceProvider.php
key-decisions:
  - "sanctum.guard leer: Session-Cookies ersetzen keinen Token"
requirements-completed: []
completed: 2026-12-08
---

# Phase 02 Plan 02: Pakete, geschützte Doku, Sanctum

**Sanctum, MCP und Scramble installiert, Doku für Gäste gesperrt, Token-Tabelle live.**

## Task 1: Paketprüfung

Alex hat in der Hauptsitzung am 08.12.2026 (11:12 UTC) auf die Paketprüfung (Quelle, Sterne, Downloads, Maintainer) mit "ok" geantwortet. Im Sitzungsprotokoll nachgelesen.

## Commits

| Task | Commit | Inhalt |
|------|--------|--------|
| 2 | d161c54 | Scramble-Schutz, drei Pakete |
| 3 Test | 4cda9b9 | Sanctum-Setup (rot) |
| 3 | 63c1adb | Config, Migration, is_active-Prüfung, HasApiTokens |

## Prüfungen

- Dry-run: 4 Neuinstallationen, keine Updates, keine Advisories
- `/docs/api`, `/docs/api.json`, `/_scramble/dev-tools/devtools.js`: ohne Anmeldung 302 (JSON-Anfrage auf die Doku: 401)
- Volle Suite 510 grün, Smoke 200, Admin-Prüfung Exit 0

## Live-Migration (Runbook Abschnitt 4)

- Aktive Admins vorher: 1
- Dump `pms-pre-02-tokens-20261208-111509.sql` in `/root/backups` und `/home/pi/backups/pms` (sha256 gleich)
- Restore-Probe nach `pms_test`: users 3, houses 2, house_user 6 wie live
- Suite während der Probe: 506 grün, 4 rot (erwartet, `HasApiTokens` fehlte noch)
- Genau eine Migration ausstehend, ausgeführt; `personal_access_tokens` vorhanden und leer
- **Restore nach `pms` ist ungetestet.** Bei einem Restore `personal_access_tokens` per DROP entfernen.

## Deviations from Plan

- API-01, API-04, MCP-01 nicht als erledigt markiert: nur Grundlage, Rest in 02-03 bis 02-09.

## Hinweise

- Sanctum registriert zusätzlich `GET /sanctum/csrf-cookie` (offen, setzt nur ein CSRF-Cookie, keine Daten).
- `routes/ai.php` ist nicht veröffentlicht.

## Known Stubs

Keine.

## Self-Check: PASSED

Dateien und drei Commits vorhanden, Suite grün.
