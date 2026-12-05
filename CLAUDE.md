# PMS – Property Management System (Hotels & Hostels mit Gruppen)

Laravel 13.45 · PHP 8.4 · MariaDB 10.11 · Pest · Filament 5 + Livewire 4 (ab T10) · nginx.
Läuft in CT 105 „PMS“ (Debian 12, arm64) auf dem Pimox-Host 192.168.178.76. Webroot `/var/www/pms/public`.
Inhaber/Entscheider: Alex. Sprache mit Alex: Deutsch, kurz; Details in Dateien.

**Vollständige Übergabe (Stand, Entscheidungen, offene Punkte): `.planning/HANDOFF.md` – zuerst lesen.**

## Arbeitsweise
- Micro-Tasks nach Aufgabenblatt `.planning/phase-1/Txx.md` (Vorlage `.planning/MICROTASK-TEMPLATE.md`): ≤ ~80 Zeilen Code, Pest-Test im Blatt.
- Fertig = `php artisan test` grün. Ein Commit pro Task, Message beginnt mit `Txx:`.
- Bei rotem Test oder unklarem Blatt: anhalten, nicht raten. Architekturfragen → Alex fragen.
- `.env` nie committen. `APP_DEBUG` erst beim öffentlichen Freischalten auf `false`.

## Mehrhaus-Architektur (entschieden, eigene Lösung, KEIN stancl/tenancy)
- Zentrale DB `pms`: users, Rollen (spatie/laravel-permission), houses, house_user.
- Je Haus eigene DB `pms_house_<id>` (Präfix aus `PMS_HOUSE_DB_PREFIX`), Verbindung `house` in `config/database.php`.
- Fachdaten (units, Preise, Reservierungen, Gäste, Rechnungen, Audit-Log) liegen in der Haus-DB, Migrationen in `database/migrations/house`.
- Hotel- und Hostel-Zimmer/Betten einheitlich als `units`.

## Tests – harte Regeln
- Nur gegen `pms_test` (MariaDB, nie SQLite, nie `pms`). Haus-Test-DBs: Präfix `pms_test_house_` (in `phpunit.xml`).
- Cleanup-Helper in `tests/Pest.php` löscht nach jedem Test alle `pms_test_house_*`; bricht ab, wenn Präfix nicht mit `pms_test_` beginnt.
- Keine parallelen Tests. `CREATE DATABASE` beendet die RefreshDatabase-Transaktion → Aufräumen nur über den Helper.
- Produktions-Code löscht nie Datenbanken.

## Fachliche Leitplanken
- GoBD: Rechnungen unveränderlich, Korrektur nur per Stornorechnung. Audit-Log 10 Jahre.
- Rollen: Admin, Rezeption, Housekeeping, Buchhaltung. 2FA optional, Standard aus.
- MVP enthält Meldeschein und City-Tax. Roadmap Phase 1–8: `.planning/ROADMAP.md`.

## Zugriff
- Vom Pi: `ssh pi@192.168.178.76` → `sudo pct exec 105 -- bash -c "cd /var/www/pms && …"`.
- CT 107 (mysql-server) auf dem Host nicht anfassen.
