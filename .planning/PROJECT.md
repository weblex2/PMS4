# PMS – Property Management System für Jugendherbergen, Hostels & Hotels

## What This Is

Webbasiertes Property Management System (PMS) mit **Fokus auf Jugendherbergen und Hostels** (Gruppen/Schulklassen, Verpflegung, Schlafsäle); Hotels bleiben über dasselbe Modell möglich. Von Anfang an mehrhausfähig. Eine Installation gehört einer Firma (D-R11). Die Oberfläche (Filament + Livewire) ist zweisprachig (Deutsch/Englisch, Sprache pro Benutzer) und richtet sich an Rezeption, Küche, Housekeeping, Buchhaltung und Verwaltung. Inhaber und Entscheider ist Alex.

## Core Value

Eine Reservierung wird nie überbucht und jede Rechnung ist GoBD-konform unveränderlich – Überbuchung und nachträglich veränderbare Rechnungen dürfen nicht möglich sein.

## Requirements

### Validated

<!-- Shipped and confirmed valuable. -->

(None yet — ship to validate)

### Active

<!-- Current scope. Building toward these. Details und IDs: REQUIREMENTS.md -->

- [ ] Fundament: Login, Rollen, Filament-Panel, Fachlogik in Actions, DE/EN (Sprache pro Benutzer), Mehrhaus-Datenbanken (je Haus eigene DB), Audit-Log (Phase 1)
- [ ] API & MCP-Grundlage: Sanctum-Token, `/api/v1`, OpenAPI, MCP-Server, Audit, Rate-Limit (Phase 2)
- [ ] Stammdaten & Inventar: Zimmertypen, Zimmer, Betten als `units`, Sperren, Steuersätze, Verpflegungsarten, Gästekategorien, Artikel, Nummernkreise (Phase 3)
- [ ] Preise & Artikel: artikelbasiert (Preis/Steuersatz/Konto), Saisons, Extras, City-Tax-Regel, automatische Preisberechnung (Phase 4)
- [ ] Reservierungen, Gästestamm (per Haus oder firmenweit) mit Blacklist, Gruppen + Rooming-List, Verfügbarkeit ohne Überbuchung (Phase 5)
- [ ] Automatische Zimmerbelegung für Gruppen/Schulklassen (Phase 6)
- [ ] Verpflegung: Arten pro Gast/Gruppe und Tag, Allergien/Diäten, Küchenliste (Phase 7)
- [ ] Belegungskalender, An-/Abreiselisten, Tagesübersicht pro Raum (Phase 8)
- [ ] Front Office: Check-in/out, Meldeschein, City-Tax, Folio, Night Audit (Phase 9)
- [ ] Abrechnung: Rechnungen (GoBD), Stornorechnung, Zahlungen, Anzahlungen, PDF (Phase 10)
- [ ] Housekeeping, Reports, DSGVO-Export/Löschung, Rechte-Matrix je Rolle (Phase 11 – MVP fertig)

### Out of Scope

<!-- Explicit boundaries. Includes reasoning to prevent re-adding. -->

- Kontingente/Allotments — Später (v2), für den MVP nicht nötig
- Stornoregeln und -gebühren — Später (v2)
- MinLOS / Anreise-/Abreisesperren — Später (v2)
- E-Rechnung (XRechnung/ZUGFeRD) — Später (v2), Pflicht erst ab 2027/28 beim Versand
- Channel-Manager und Online-Buchungsmaschine — Später (v2), MVP ohne Online-Buchung
- Payment-Provider (Stripe, Adyen) — Später (v2)
- TSE / KassenSichV — im MVP keine Barkasse im System, daher keine TSE-Pflicht (steuerlich prüfen lassen)
- DATEV-Export — nicht v1 (Entscheidung Alex 05.12.2026); Debitorennummern über Nummernkreise sind in v1 vorbereitet

## Context

- Anforderungsquelle: `.planning/REQUIREMENTS-CATALOG.md` (von researcher/KI erstellt, **rechtliche Angaben nicht fachlich geprüft**).
- Bisher lief das Projekt über einen Hermes-Gruppenchat (PM, coder-opus, researcher, Designer); Übergabe an Claude Code: `.planning/HANDOFF.md` (Stand 2026-12-05).
- Umgebung: CT 105 „PMS“ (Debian 12 arm64, 2 Kerne, 2 GB RAM, 20 GB), IP 192.168.178.134 (DHCP), Webroot `/var/www/pms/public`. Veröffentlichung geplant unter `pms.noppenberger.org` (Caddy-Host 192.168.178.11), öffentlich erst nach Login (T10).
- Ressourcen-Wächter für CT 105 auf dem Host (max. 4 GB RAM, 4 Kerne, 40 GB Disk), Kopie in `.planning/ops/`.
- Kompatibilität per `composer --dry-run` geprüft: spatie/laravel-permission 8.5.2 und filament/filament 5.12.4 (Livewire 4.4.11) lösen mit Laravel 13 auf.
- Stand: Phase 1 läuft (T01, T02, T09 erledigt), siehe `STATE.md`.

## Constraints

- **Tech stack**: Laravel 13.45, PHP 8.4, MariaDB 10.11, Pest, Filament 5 + Livewire 4, nginx — Entscheidung von Alex
- **Datenbank**: MariaDB (nie SQLite), Tests nur gegen `pms_test` — `CREATE DATABASE` und Verbindungswechsel müssen echt getestet werden
- **Compliance**: GoBD (Rechnungen unveränderlich, Korrektur nur per Stornorechnung, Audit-Log 10 Jahre), DSGVO — gesetzliche Pflicht; Angaben fachlich ungeprüft
- **Geld/Datum**: Geld als Integer in Cent, Datumswerte als `date`, Nächte = [Anreise, Abreise)
- **Ressourcen**: CT 105 mit 2 GB RAM / 2 Kerne (Wächter erhöht bis max. 4 GB / 4 Kerne / 40 GB) — keine schwergewichtigen Abhängigkeiten
- **Arbeitsweise**: Micro-Tasks ≤ ~80 Zeilen Code mit Pest-Abnahmetest; Architekturfragen gehen an Alex
- **Sicherheit**: `.env` nie committen; `APP_DEBUG=false` und `APP_ENV=production` erst beim öffentlichen Freischalten; Produktions-Code löscht nie Datenbanken

## Key Decisions

<!-- Decisions that constrain future work. Add throughout project lifecycle. -->

| Decision | Rationale | Outcome |
|----------|-----------|---------|
| Stack Laravel 13, PHP 8.4, MariaDB 10.11, Pest | Vorgabe Alex; Pest-Tests gegen echte MariaDB | — Pending |
| UI mit Filament 5 + Livewire 4 (Panel unter `/admin`) | Entscheidung Alex; Kompatibilität mit Laravel 13 geprüft | — Pending |
| Mehrhaus-Betrieb: **jedes Haus hat eine eigene Datenbank** `pms_house_<id>` | Entscheidung Alex; saubere Trennung der Hausdaten | — Pending |
| Eigene schlanke Mehrhaus-Lösung, **kein stancl/tenancy** | stancl/tenancy v3 nur bis Laravel 12 freigegeben, v4 nicht stabil; Bedarf klein (Verbindung `house` + Umschalten + DB-Anlage, ~150 Zeilen), volle Kontrolle über DB-Anlage/Rechte, keine Paket-Abhängigkeit | — Pending |
| Zentrale DB `pms`: users, Rollen (spatie/laravel-permission), houses, house_user, Sessions, Jobs | Landlord-Daten getrennt von Fachdaten | — Pending |
| Haus-DB: alle Fachdaten (units, Preise, Reservierungen, Gäste, Rechnungen, Audit-Log); Migrationen in `database/migrations/house` | Folge der DB-je-Haus-Entscheidung; hausübergreifende Berichte nur per Aggregation | — Pending |
| Haus-DB-Präfix konfigurierbar (`PMS_HOUSE_DB_PREFIX`, `config('pms.house_db_prefix')`): Produktion `pms_house_`, Tests `pms_test_house_` | Ein Test kann nie eine echte Haus-DB anlegen oder löschen | ✓ Good (T01) |
| DB-Benutzer `pms` nur mit Rechten auf `pms`, `pms_house_%`, `pms_test`, `pms_test_house_%`; kein GRANT OPTION, keine globalen Rechte | Minimale Rechte; `pms` darf nur Haus-DBs anlegen/löschen | — Pending |
| Produktions-Code löscht nie Datenbanken; Test-Cleanup nur über Helper in `tests/Pest.php` (bricht ab, wenn Präfix nicht mit `pms_test_` beginnt) | Schutz der Produktiv-DBs | — Pending |
| Tests nur gegen `pms_test` (MariaDB), keine parallelen Tests | `CREATE DATABASE` committet implizit (RefreshDatabase greift nicht); Haus-DB-Namen kollidieren sonst | ✓ Good (Testsetup 5a18f8e) |
| Buchbare Einheit einheitlich `units` (Zimmer oder Bett) | Hotel und Hostel mit gleichem Modell | — Pending |
| Rollen: Admin, Rezeption, Housekeeping, Buchhaltung (spatie/laravel-permission) | Entscheidung Alex | ✓ Good (T09) |
| Login E-Mail + Passwort; 2FA optional pro Benutzer, Standard aus (auch für Admins) | Entscheidung Alex | — Pending |
| Ein Benutzer kann mehreren Häusern zugeordnet sein; Wechsel per Hausumschalter im Menü | Entscheidung Alex | — Pending |
| Audit-Log mit Benutzer + Zeitpunkt für Reservierungen, Rechnungen, Stammdaten; Aufbewahrung 10 Jahre; liegt in der Haus-DB | GoBD | — Pending |
| Haus-Stammdaten: name, adresse, steuernr, ustid, logo, waehrung (EUR), zeitzone (Europe/Berlin), checkin/out-Zeiten | Entscheidung Alex (siehe T02) | ✓ Good (T02) |
| GoBD: Rechnungen unveränderlich, Korrektur nur per Stornorechnung | gesetzliche Vorgabe (fachlich ungeprüft) | — Pending |
| MVP = Phasen 1–8 inkl. Meldeschein und City-Tax; Channel-Manager/Online-Buchung später | Entscheidung Alex | — Pending |
| Oberfläche Deutsch (`APP_LOCALE=de`), Englisch später | Überholt durch D-R10 | Superseded (D-R10) |
| **D-R10** Mehrsprachigkeit DE + EN ab Phase 1; Sprache pro Benutzer (`users.locale`, Default `de`, Fallback `de`); keine hart codierten Texte | Alex 05.12.2026; Zielgruppe Jugendherbergen mit internationalen Gästen | — Pending |
| **D-R11** Eine Installation = eine Firma (zentrale DB `pms`), Häuser mit je eigener DB; kein Mandanten-Objekt; Admins sehen alle Häuser der Firma | Alex 05.12.2026; andere Kunden = getrennte Installationen | — Pending |
| **D-R12** Gästestamm-Modus `guest_pool` = `per_house` (Default) \| `shared` (zentral, mit gemeinsamer Blacklist); Zugriff nur über Repository/Service | Alex 05.12.2026; Umsetzung Phase 5 | — Pending |
| **D-R13** Nummernkreise (Debitor, Rechnung, Reservierung) mit Scope `house` \| `shared`, zentral, atomar vergeben; Rechnungs-Lücken protokollieren (GoBD fachlich ungeprüft) | Alex 05.12.2026; Umsetzung Phase 3, Nutzung Phase 5/10 | — Pending |
| **D-R14** API + MCP: Fachlogik in Actions/Services (`app/Actions`), von Filament, REST-API (`/api/v1`, Sanctum, `X-House-Id`) und MCP (`laravel/mcp`) gemeinsam genutzt; gleiche Rechte, Audit protokolliert API/MCP-Benutzer; Grundlage als Phase 2, ab Phase 3 liefert jede Phase API + MCP-Tools mit | Alex 05.12.2026; ganzes PMS per MCP steuerbar | — Pending |
| **D-R15** Keine Datenübernahme/Migration: Alt-PMS dient nur als Funktionsvorlage. Keine Benutzer-, Gäste-, Buchungs- oder Rechnungsdaten übernehmen, kein Migrations-/Importpfad aus dem Altsystem, Nummernkreise starten neu. Konfiguration (Codes, Parameter) aus dem Quellcode ableiten; nur wenn dort nicht ersichtlich, Werte gezielt bei Alex anfragen | Alex 06.12.2026 | — Pending |
| **D-R16** Optimistic Locking: keine Bearbeitungssperren, Konflikterkennung beim Speichern (Versions-/updated_at-Prüfung) als Querschnittsregel | Alex 06.12.2026 | — Pending |
| **D-R17** PDF-Erzeugung mit DomPDF (reines PHP, arm64/2 GB tauglich), kein Chromium/Stimulsoft | Alex 06.12.2026 | — Pending |
| **D-R18** Rollen & Rechte: Rollen selbst anlegbar und nur Vorlage (live: Rollenänderung wirkt auf Benutzer, persönliche Abweichungen bleiben); je Recht pro Benutzer wie Rolle/erlaubt/entzogen; Rechte **je Haus**; mehrere Rollen pro Benutzer; Rechte vergeben ist ein eigenes, delegierbares Recht (z. B. Manager verwaltet Rechte der Rezeptionisten) | Alex 07.12.2026 | — Pending |
| **D-R19** Delegation: Vergeber muss ein Recht NICHT selbst besitzen; Vergaberecht gilt für festgelegte Zielrollen und nur in den eigenen Häusern; nie eigene Rechte, nie die eines Admins; Rollen zuweisen ist ein eigenes zweites Recht; Rollen-Vorlagen ändern nur Admin; KEINE Einschränkung, welche Rechte weitergegeben werden dürfen (Alex: zu kompliziert) | Alex 07.12.2026 | — Pending |
| **D-R20** Alles mit Verbindung nach außen vorerst zurückgestellt: Fiskalisierung (TSE u. a.), eingehende/ausgehende API-Anbindungen an Fremdsysteme (Channel-Manager, Payment, DATEV-Schnittstelle, E-Rechnungs-Versand, Behörden usw.). Eigene REST-API/MCP im LAN (D-R14) bleibt | Alex 08.12.2026 | Gilt bis Widerruf |
| Rechte: Phase 1 nur vier feste Rollen; feingranulare Rechte-Matrix (spatie permissions) in Phase 11 | Permissions entstehen erst mit den Fachressourcen; Vorschlag, Bestätigung durch Alex offen | — Pending |
| Artikelbasierte Buchhaltung: jede Leistung ist Artikel mit Preis, Steuersatz, Konto | Alex 05.12.2026; **Detailklärung mit Alex vor Planung Phase 4 und 10 nötig** | ⚠️ Revisit |
| Roadmap auf 11 Phasen erweitert (API & MCP als Phase 2): Gruppen-Zimmerbelegung (6) und Verpflegung (7) als eigene Phasen nach Reservierungen | Eigener Umfang und eigene Arbeitsabläufe (Rezeption bzw. Küche) | — Pending |
| DATEV-Export nicht v1 | Alex 05.12.2026 | ✓ Good |
| Veröffentlichung unter `pms.noppenberger.org` (eigene Subdomain), erst nach Login (T10); Dashboard home.noppenberger.org bleibt unverändert | Entscheidung Alex; Caddy-Block vorbereitet, nicht aktiv (`.planning/ops/`) | — Pending |
| Arbeit über GSD; Task-Arbeit weiter in Micro-Tasks nach Aufgabenblatt, Commit-Message `Txx:` | Übergang von Hermes-Gruppenchat zu Claude Code | — Pending |

---
*Last updated: 2026-12-05 after neue Anforderungen von Alex (Jugendherbergen/Hostels, D-R10..D-R13)*
