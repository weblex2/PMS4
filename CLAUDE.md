# PMS – Property Management System (Hotels & Hostels mit Gruppen)

Laravel 13.45 · PHP 8.4 · MariaDB 10.11 · Pest · Filament 5 + Livewire 4 (ab T10) · nginx.
Läuft in CT 105 „PMS“ (Debian 12, arm64) auf dem Pimox-Host 192.168.178.76. Webroot `/var/www/pms/public`.
Inhaber/Entscheider: Alex. Sprache mit Alex: Deutsch, kurz; Details in Dateien.

**Vollständige Übergabe (Stand, Entscheidungen, offene Punkte): `.planning/HANDOFF.md` – zuerst lesen.**

## Arbeitsweise
- Arbeit läuft über GSD: `/gsd-plan-phase`, `/gsd-execute-phase` (Stand: `.planning/STATE.md`, Phase: `.planning/ROADMAP.md`, Phasen-Kontext: `.planning/phases/01-fundament/01-CONTEXT.md`).
- Aufgabenblätter liegen unter `.planning/phases/01-fundament/tasks/` (`Txx.md`, Vorlage `.planning/MICROTASK-TEMPLATE.md`): ≤ ~80 Zeilen Code, Pest-Test im Blatt.
- Fertig = `php artisan test` grün. Ein Commit pro Task, Commit-Messages für Task-Arbeit beginnen weiterhin mit `Txx:`.
- **Gwen ist seit 06.12.2026 deaktiviert (Entscheidung Alex nach Token-Messung):** Tasks/Blätter mit `Ausführung: gwen` bzw. `<executor>gwen</executor>` setzt der Claude-Executor direkt selbst um – kein `~/bin/gwen-task`. Test-zuerst bleibt: vorgegebenen Test anlegen, rot laufen lassen, als Test-Commit festhalten, dann umsetzen. Neue Blätter nicht mehr für Gwen zuschneiden. Historie/Regeln: `.planning/GWEN-TASK-RULES.md`.
- Kosten: Nach jeder Phase Token-Bericht mit `.planning/tools/token-report.py` erzeugen (siehe Abschnitt „Kosten-Nutzen“ in `GWEN-TASK-RULES.md`). Blätter nicht nur für Gwen kleiner schneiden.
- Bei rotem Test oder unklarem Blatt: anhalten, nicht raten. Architekturfragen → Alex fragen.
- `.env` nie committen. `APP_DEBUG` erst beim öffentlichen Freischalten auf `false`.

## Mehrhaus-Architektur (entschieden, eigene Lösung, KEIN stancl/tenancy)
- Zentrale DB `pms`: users, eigene Rechte-Tabellen (access_roles, user_house_roles, user_house_permissions), Admin = users.is_admin, houses, house_user.
- Je Haus eigene DB `pms_house_<id>` (Präfix aus `PMS_HOUSE_DB_PREFIX`), Verbindung `house` in `config/database.php`.
- Fachdaten (units, Preise, Reservierungen, Gäste, Rechnungen, Audit-Log) liegen in der Haus-DB, Migrationen in `database/migrations/house`.
- Hotel- und Hostel-Zimmer/Betten einheitlich als `units`.

## Haus-Muster (seit Phase 3)
- Actions auf Haus-Daten prüfen Haus und Recht über `HouseGate`.
- Jede Filament-Page und jeder RelationManager mit Haus-Daten nutzt `BoundToHouse` (ein alter Tab darf nach Hauswechsel nicht ins neue Haus schreiben).
- `tests/Concurrency` läuft mit echten Commits (`migrate:fresh`, nur `pms_test`).
- Nach dem Speichern zurück zur Übersicht. Jede Funktion auch als REST-Endpunkt und MCP-Tool (`.planning/API-MCP-KONVENTION.md`).

## Tests – harte Regeln
- Nur gegen `pms_test` (MariaDB, nie SQLite, nie `pms`). Haus-Test-DBs: Präfix `pms_test_house_` (in `phpunit.xml`).
- Cleanup-Helper in `tests/Pest.php` löscht nach jedem Test alle `pms_test_house_*`; bricht ab, wenn Präfix nicht mit `pms_test_` beginnt.
- Guard in `tests/TestCase.php`: bricht ab, wenn die verbundene DB nicht `pms_test` heißt.
- Keine parallelen Tests. `CREATE DATABASE` beendet die RefreshDatabase-Transaktion → Aufräumen nur über den Helper.
- Produktions-Code löscht nie Datenbanken.

## Fachliche Leitplanken
- GoBD: Rechnungen unveränderlich, Korrektur nur per Stornorechnung. Audit-Log 10 Jahre.
- Rollen: Admin (Kennzeichen) und frei anlegbare Rollen-Vorlagen je Haus (Start: Rezeption, Housekeeping, Buchhaltung). 2FA optional, Standard aus.
- MVP enthält Meldeschein und City-Tax. Roadmap Phase 1–8: `.planning/ROADMAP.md`.

## Zugriff
- Claude Code läuft auf dem Pi-Host (192.168.178.76 ist der Pi selbst). Das Repo ist per sshfs unter `/home/pi/pms` gemountet (echt: CT 105 `/var/www/pms`).
- PHP, composer, artisan und Tests **nur im Container**: `ssh root@192.168.178.134 'cd /var/www/pms && php artisan test'`.
- RTK ist im Container installiert (`/usr/local/bin/rtk`): Tests als `ssh root@192.168.178.134 'cd /var/www/pms && rtk test php artisan test'` (nur Fehler + Summary), composer/artisan mit viel Ausgabe als `rtk err …`.
- git darf direkt im Mount (`/home/pi/pms`) laufen.
- GitHub: privat `weblex2/PMS4`, Remote `origin` = `git@github-pms:weblex2/PMS4.git` (Deploy-Key `/root/.ssh/pms_deploy` in CT 105, write). **Push nur aus dem Container:** `ssh root@192.168.178.134 'cd /var/www/pms && git push'` (Pi-Key hat keinen GitHub-Zugang).
- CT 107 (mysql-server) auf dem Host nicht anfassen.
