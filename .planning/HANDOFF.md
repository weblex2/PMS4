# Übergabe an Claude Code – Stand 05.12.2026

Bisher lief das Projekt über einen Hermes-Gruppenchat (PM, coder-opus, researcher, Designer, Gwen). Ab jetzt soll Claude Code direkt übernehmen. Diese Datei fasst alles zusammen, was nicht aus Code und Git ablesbar ist.

## 1. Ziel
PMS für Hotels und Hostels inkl. Gruppenbuchungen, Mehrhaus-Betrieb. Oberfläche Filament + Livewire, Deutsch. MVP = Roadmap Phase 1–8 (`.planning/ROADMAP.md`), inkl. Meldeschein und City-Tax.

## 2. Entscheidungen von Alex (verbindlich)
- Filament + Livewire, Mehrhaus-Betrieb, MVP mit Meldeschein und City-Tax.
- Rollen: Admin, Rezeption, Housekeeping, Buchhaltung.
- 2FA optional, Standard aus (auch für Admins).
- Ein Benutzer kann mehreren Häusern zugeordnet sein, wechselt per Hausumschalter im Menü.
- **Jedes Haus hat eine eigene Datenbank**; eigene schlanke Lösung statt stancl/tenancy.
- Audit-Log mit Benutzer + Zeitpunkt, Aufbewahrung 10 Jahre (GoBD).
- Haus-Stammdaten: name, adresse, steuernr, ustid, logo, waehrung, zeitzone, checkin/out (siehe T02).
- Veröffentlichung unter **`pms.noppenberger.org`** (eigene Subdomain); Dashboard home.noppenberger.org bleibt unverändert. Öffentlich erst nach Login (T10).
- Ressourcen-Wächter CT 105: max. 4 GB RAM, 4 Kerne, 40 GB Disk.

Details/Begründungen: `.planning/01-CONTEXT.md`, `.planning/phase-1/01-CONTEXT-ADDENDUM.md`.
Hinweis: `PROJECT.md` und `STATE.md` sind teilweise überholt (Mehrhaus-Entscheidung, Phase 1 läuft bereits) – bei Gelegenheit aktualisieren.

## 3. Erledigt (Phase 1 „Fundament“: 3 von 16 Tasks)
| Task | Commit | Inhalt |
|---|---|---|
| T01 | `bf03adf` | Verbindung `house`, `PMS_HOUSE_DB_PREFIX` |
| T02 | `d429704` | Migration/Model/Factory `House` (zentral) |
| T09 | `0fa090c` | Enum `Role`, `RoleSeeder`, `HasRoles` am User |

Vorher: Testsetup (`5a18f8e`), spatie/laravel-permission 8.5 (`9a00b30`), Proxy-Vertrauen für Caddy 192.168.178.11 + `APP_URL` (`80cea8a`).
`php artisan test`: 13/13 grün (geprüft 05.12., 17:26).

## 4. Nächste Schritte
Aufgabenblätter fertig (noch nicht umgesetzt), empfohlene Reihenfolge **T10 → T03 → T04 → T05**:
- `phase-1/T10.md` – Filament 5.12.4 / Livewire 4.4.11 unter `/admin`, Login Deutsch (`APP_LOCALE=de`), neue Spalte `users.is_active`, inaktive → kein Login.
- `phase-1/T03.md` – Pivot `house_user`, `houses()`, `users()`, `hasHouse()`.
- `phase-1/T04.md` – `HouseDatabase::create()` mit Namensprüfung (`[a-z0-9_]`, Präfix), überschreibt nichts, löscht nie.
- `phase-1/T05.md` – `HouseDatabase::connect()` / `current()`, zentrale Verbindung bleibt unberührt.

Danach: Blätter für T06–T08, T11–T16 schreiben (Kurzbeschreibung in `phase-1/PHASE1-MICROTASKS.md`, inkl. Abhängigkeiten). T04–T08 sind Architekturteile → besonders sorgfältig prüfen.
Nach T10: Designer-Spezifikation umsetzen (Filament-Theme, Login Deutsch, rollenbasierte Navigation, Hausumschalter oben, WCAG AA).

## 5. Umgebung
- CT 105: Debian 12 arm64, 2 Kerne, 2 GB RAM, 20 GB (local-lvm), IP 192.168.178.134 (DHCP, feste IP noch offen).
- DB-Benutzer `pms`: Rechte auf `pms`, `pms_house_%`, CREATE; für Tests `pms_test`, `pms_test_house_%`. Keine globalen Rechte, kein GRANT OPTION.
- Locale `de_DE.UTF-8` fehlt im Container (nur Warnungen).
- Claude Code / Node sind in CT 105 nicht installiert → Claude Code vom Pi aus nutzen (Zugriff siehe CLAUDE.md) oder im Container installieren.
- Ressourcen-Wächter auf dem Host: `/usr/local/sbin/ct105-watchdog.sh`, Cron `/etc/cron.d/ct105-watchdog` (alle 5 Min.), Log `/var/log/ct105-watchdog.log`. Kopie: `.planning/ops/ct105-watchdog.sh`. Regeln: RAM > 85 % (2 Läufe) +512 MB; CPU > 90 % (3 Läufe) +1 Kern; Disk > 80 % +5 GB, nie verkleinern; jeweils nur mit Reserve auf dem Host.
- RTK 1.3.0 auf dem Pi installiert (Token-Sparer für Shell-Ausgaben).

## 6. Offen / Blocker (meist bei Alex)
1. **Passwörter wechseln:** Root von CT 105 und DB-Benutzer `pms` wurden im Chat gepostet → vor Veröffentlichung ändern.
2. **Subdomain (Alex manuell):** DNS `pms` → CNAME `home.noppenberger.org`; Fritzbox: feste IP für CT 105; Zugang zum Caddy-Host 192.168.178.11. Caddy-Block vorbereitet, nicht aktiv: `.planning/ops/Caddyfile.pms.disabled`, `.planning/ops/env-changes.txt`. Aktivieren erst nach T10, dann `APP_DEBUG=false`, `APP_ENV=production`.
3. Wächter: Live-Nachweis eines echten Cron-Laufs im Log steht aus.
4. Rechtliche Angaben im `REQUIREMENTS-CATALOG.md` sind nicht fachlich geprüft.
5. Bestätigung Oberflächensprache Deutsch durch Alex nicht ausdrücklich dokumentiert (wird aber so umgesetzt).
