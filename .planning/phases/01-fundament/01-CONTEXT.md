# Phase 1: Fundament - Context

**Gathered:** 2026-12-05
**Status:** Ready for planning

<domain>
## Phase Boundary

Phase 1 liefert das Fundament: Login (Filament-Panel `/admin`, Deutsch), Rollen/Rechte, Benutzer-Haus-Zuordnung mit Hausumschalter, eine eigene Datenbank je Haus (eigene schlanke Lösung), Audit-Log in der Haus-DB (10 Jahre Aufbewahrung) und die Pest-Testbasis gegen MariaDB.

Requirements: TEST-01, AUTH-01 bis AUTH-04, HOUSE-01 bis HOUSE-06, AUDIT-01, AUDIT-02.

**Nicht Teil von Phase 1:** Inventar, Preise, Reservierungen (ab Phase 2).

Zusammengeführt aus den bisherigen Dokumenten `archive/01-CONTEXT.md` (Discuss-Phase 1, Entscheidungen von Alex, 2026-12-05), `archive/01-CONTEXT-ADDENDUM.md`, `tasks/TEST-STRATEGY.md` und `tasks/PHASE1-MICROTASKS.md`.

</domain>

<decisions>
## Implementation Decisions

Alle Entscheidungen sind **locked** (von Alex freigegeben).

### Rollen und Login
- **D-01 (locked):** Rollen: Admin, Rezeption, Housekeeping, Buchhaltung (spatie/laravel-permission).
- **D-02 (locked):** Login mit E-Mail + Passwort. 2FA optional pro Benutzer, Default AUS (auch für Admins).
- **D-03 (locked):** Filament-Panel unter `/admin`, Oberfläche Deutsch (`APP_LOCALE=de`); nur Benutzer mit `users.is_active = true` kommen hinein (T10).

### Häuser und Mehrhaus-Datenbanken
- **D-04 (locked):** Benutzer können mehreren Häusern zugeordnet sein; Hauswechsel per Hausumschalter im Menü (nur zugeordnete Häuser).
- **D-05 (locked):** Jedes Haus hat eine eigene Datenbank `pms_house_<id>` (Präfix aus `PMS_HOUSE_DB_PREFIX` / `config('pms.house_db_prefix')`).
- **D-06 (locked):** Zentrale DB `pms` (landlord): users, roles, houses (inkl. DB-Name), house_user, Sessions, Jobs. Haus-DB (tenant): alle Fachdaten (Inventar, Preise, Reservierungen, Gäste, Folios, Rechnungen, Audit-Log).
- **D-07 (locked, Alex 2026-12-05):** Eigene schlanke Lösung, **kein stancl/tenancy**. Verbindung `house` in `config/database.php` (Kopie von `mariadb`, `database=null`), Umschalten per `config()` + `DB::purge('house')`, Migrationen in `database/migrations/house`, Artisan-Befehl für DB-Anlage/Migration. Gründe: stancl/tenancy v3 offiziell nur bis Laravel 12, v4 nicht stabil; Bedarf klein (~150 Zeilen), volle Kontrolle über DB-Anlage und Rechte, keine Paket-Abhängigkeit für Laravel 13. (Die frühere offene Alternative „stancl oder eigene Lösung, Verbindung `tenant`“ ist überholt.)
- **D-08 (locked):** Folgen: Migrationen getrennt (`database/migrations` zentral, `database/migrations/house`); Haus anlegen = DB anlegen + migrieren; hausübergreifende Berichte nur per Aggregation über mehrere DBs.
- **D-09 (locked):** Haus-Stammdaten: name, adresse, steuernr, ustid, logo, waehrung (EUR), zeitzone (Europe/Berlin), checkin/out-Zeiten (siehe T02).
- **D-10 (locked):** `HouseDatabase::create()` prüft den Namen (`[a-z0-9_]`, Präfix), überschreibt nichts und löscht nie. Produktions-Code löscht nie Datenbanken.

### DB-Rechte
- **D-11 (locked):** DB-Benutzer `pms` hat nur Rechte auf `pms` und `pms_house_%` (inkl. CREATE) sowie für Tests auf `pms_test` und `pms_test_house_%`. Keine globalen Rechte, kein GRANT OPTION.
  ```sql
  GRANT ALL PRIVILEGES ON `pms`.* TO 'pms'@'localhost';
  GRANT ALL PRIVILEGES ON `pms\_house\_%`.* TO 'pms'@'localhost';
  CREATE DATABASE IF NOT EXISTS pms_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  GRANT ALL PRIVILEGES ON `pms\_test`.* TO 'pms'@'localhost';
  GRANT ALL PRIVILEGES ON `pms\_test\_house\_%`.* TO 'pms'@'localhost';
  FLUSH PRIVILEGES;
  ```

### Audit-Log
- **D-12 (locked):** Änderungen an Reservierungen, Rechnungen und Stammdaten werden mit Benutzer + Zeitpunkt protokolliert, Aufbewahrung 10 Jahre (GoBD, fachlich ungeprüft). Das Audit-Log liegt in der jeweiligen Haus-DB (T15 Tabelle + Trait `Auditable`, T16 `audit:prune` + Schedule).

### Teststrategie
- **D-13 (locked):** Eigene zentrale Test-DB `pms_test`; Tests laufen nie gegen `pms`. `phpunit.xml`: `DB_CONNECTION=mariadb`, `DB_DATABASE=pms_test`, `PMS_HOUSE_DB_PREFIX=pms_test_house_`. SQLite scheidet aus (`CREATE DATABASE` und Verbindungswechsel müssen echt getestet werden).
- **D-14 (locked):** Zentrale DB: `RefreshDatabase` (Trait in `tests/Pest.php` für `Feature`). Haus-DBs (ab T04): `RefreshDatabase` greift nicht (`CREATE DATABASE` committet implizit) → Aufräumen per Helper `dropTestHouseDatabases()` in `tests/Pest.php` nach jedem Test (`afterEach`); der Helper bricht ab, wenn das Präfix nicht mit `pms_test_` beginnt.
- **D-15 (locked):** Kein paralleles Testen (`--parallel`) in Phase 1, sonst kollidieren Haus-DB-Namen.
- **D-16 (locked):** Fertig = `php artisan test` grün; ein Commit pro Task, Message beginnt mit `Txx:`.

### Micro-Tasks (Zuschnitt der Phase)
Je Task ≤ ~80 Zeilen Code + Pest-Test (Blätter in `.planning/phases/01-fundament/tasks/`, Vorlage `.planning/MICROTASK-TEMPLATE.md`).

| # | Task | Abhängig von | Status |
|---|------|--------------|--------|
| T01 | Verbindung `house` in config/database.php + Präfix-Config + Test | – | erledigt (`bf03adf`) |
| T02 | Migration + Model `House` (zentral) + Test | – | erledigt (`d429704`) |
| T03 | Pivot `house_user` + Relationen User↔House + Test | T02 | Blatt fertig |
| T04 | Service `HouseDatabase::create(House)` + Test (Architekturteil) | T01, T02 | Blatt fertig |
| T05 | Service `HouseDatabase::connect(House)` (config setzen, DB::purge) + Test (Architekturteil) | T01 | Blatt fertig |
| T06 | Artisan `house:migrate {id?}` für database/migrations/house + Test (Architekturteil) | T04, T05 | Blatt fehlt |
| T07 | Observer: House created → create + migrate + Test (Architekturteil) | T04, T06 | Blatt fehlt |
| T08 | Middleware `SetCurrentHouse` (Session house_id, Zugriff prüfen) + Test (Architekturteil) | T03, T05 | Blatt fehlt |
| T09 | spatie/laravel-permission + Seeder 4 Rollen + Test | – | erledigt (`0fa090c`) |
| T10 | Filament-Panel installieren, Login, nur aktive Benutzer + Test | T09 | Blatt fertig |
| T11 | Filament-Hausumschalter im Menü + Test | T08, T10 | Blatt fehlt |
| T12 | Filament-Resource House (Admin) + Test | T02, T10 | Blatt fehlt |
| T13 | Filament-Resource User inkl. Rollen/Häuser (Admin) + Test | T03, T09, T10 | Blatt fehlt |
| T14 | 2FA optional (Filament MFA, default aus) + Test | T10 | Blatt fehlt |
| T15 | Audit-Log-Tabelle in Haus-DB + Trait `Auditable` + Test | T06 | Blatt fehlt |
| T16 | Command `audit:prune` (älter als 10 Jahre) + Schedule + Test | T15 | Blatt fehlt |

- **D-17 (locked):** Reihenfolge laut Entwurf: T01, T02, T09 → T03, T04, T05 → T06, T10 → T07, T08, T12, T13, T14, T15 → T11, T16. Empfohlen für die nächsten Tasks: T10 → T03 → T04 → T05.
- **D-18 (locked):** T04–T08 sind Architekturteile und werden besonders sorgfältig geprüft.

### Claude's Discretion
Die Aufteilung in GSD-Plans (Reihenfolge, Gruppierung der Micro-Tasks) liegt beim Planner, solange Abhängigkeiten und die locked Decisions eingehalten werden. Feste IP für CT 105 und Subdomain-Freischaltung sind nicht Teil der Code-Planung (siehe STATE.md).

</decisions>

<specifics>
## Specific Ideas

- Nach T10: Designer-Spezifikation umsetzen (Filament-Theme, Login Deutsch, rollenbasierte Navigation, Hausumschalter oben, WCAG AA).
- Kompatibilität per `composer --dry-run` geprüft: spatie/laravel-permission 8.5.2, filament/filament 5.12.4 (Livewire 4.4.11) lösen mit Laravel 13 auf.
- Setup-Schritt vor T01 (bereits erledigt, `5a18f8e`): `phpunit.xml` angepasst, `tests/Pest.php` mit `RefreshDatabase` + Helper, Rechte gesetzt, `php artisan test` grün. Aktueller Stand: 13/13 Tests grün.

</specifics>

<canonical_refs>
## Canonical References

**Downstream agents MUST read these before planning or implementing.**

### Projekt und Übergabe
- `CLAUDE.md` — Arbeitsweise, Mehrhaus-Architektur, harte Testregeln, Zugriff auf Container
- `.planning/HANDOFF.md` — Stand, verbindliche Entscheidungen (§2), Umgebung (§5), offene Punkte (§6)
- `.planning/PROJECT.md` — Key Decisions und Constraints
- `.planning/REQUIREMENTS.md` — Requirement-IDs und Traceability
- `.planning/REQUIREMENTS-CATALOG.md` — Anforderungskatalog (rechtliche Angaben fachlich ungeprüft)

### Aufgabenblätter und Tests
- `.planning/phases/01-fundament/tasks/PHASE1-MICROTASKS.md` — Kurzbeschreibung und Abhängigkeiten T01–T16
- `.planning/phases/01-fundament/tasks/TEST-STRATEGY.md` — Teststrategie mit Haus-Datenbanken
- `.planning/phases/01-fundament/tasks/T01.md`, `T02.md`, `T03.md`, `T04.md`, `T05.md`, `T09.md`, `T10.md` — vorhandene Aufgabenblätter
- `.planning/MICROTASK-TEMPLATE.md` — Vorlage für fehlende Blätter

### Archiv (Ursprung dieser Datei)
- `.planning/archive/01-CONTEXT.md` — ursprünglicher Phase-Kontext
- `.planning/archive/01-CONTEXT-ADDENDUM.md` — Begründung eigene Mehrhaus-Lösung, DB-Rechte

### Betrieb
- `.planning/ops/` — Ressourcen-Wächter, vorbereiteter (nicht aktiver) Caddy-Block, Env-Änderungen

</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets
- Verbindung `house` und `PMS_HOUSE_DB_PREFIX` / `config('pms.house_db_prefix')` (T01): Basis für `HouseDatabase`.
- `App\Models\House` mit Migration und Factory (T02, zentrale DB).
- Enum `Role`, `RoleSeeder`, `HasRoles` am `User` (T09).
- Testsetup mit `RefreshDatabase` und Haus-DB-Cleanup-Helper in `tests/Pest.php`.

### Established Patterns
- Pest-Tests gegen echte MariaDB (`pms_test`), nie SQLite.
- Je Task ein Commit, Message beginnt mit `Txx:`.
- Zentrale Migrationen in `database/migrations`, Haus-Migrationen in `database/migrations/house`.

### Integration Points
- Filament-Panel (T10) hängt am `User` (`FilamentUser`, `is_active`).
- `SetCurrentHouse` (T08) verbindet Session, `house_user` (T03) und `HouseDatabase::connect()` (T05).
- Observer auf `House` (T07) ruft `HouseDatabase::create()` und `house:migrate` (T04, T06).

</code_context>

<deferred>
## Deferred Ideas

- Inventar, Preise, Reservierungen — Phase 2 ff.
- Hausübergreifende Ansicht in einer gemeinsamen Oberfläche — später (v2).
- ~~Englische Oberfläche — später.~~ → superseded by D-R10 (DE + EN bereits in Phase 1).

</deferred>

---

*Phase: 01-fundament*
*Context gathered: 2026-12-05*

## Entscheidungen Alex nach Research (05.12.2026, locked)
- **D-R1 Auto-Provisioning per Schalter:** `config('pms.auto_provision')` (ENV `PMS_AUTO_PROVISION`, Default `true`). In `phpunit.xml` `false`; nur die Tests für das Anlegen der Haus-DB (T07) schalten ihn gezielt ein.
- **D-R2 Eigenes Filament-Theme bereits in Phase 1:** Node 22 wird in CT 105 installiert, Theme per Vite/Tailwind gebaut (`npm run build` im Container).
- **D-R3 Zentrales Audit-Log zusätzlich:** Tabelle `audits` auch in der zentralen DB `pms` für User-, Rollen-, Haus- und Hauszuordnungs-Änderungen; gleiche Technik (Trait `Auditable`) wie in den Haus-DBs.
- **D-R4 (aus Research, PM):** Keine Filament-Tenancy. Hauswahl über Session `house_id` + Middleware `SetCurrentHouse` (persistent auth middleware); User ohne Haus werden durchgelassen.
- **D-R5 (aus Research, PM):** DDL (`CREATE DATABASE`) über eigene Verbindung (`DB::connectUsing('house_admin', …)`), nie über die Default-Verbindung.
- **D-R6 Branding:** Name „PMS“ als Text + Heroicon Gebäude, kein Logo-File. Akzent `#115E59` (dunkles Petrol). Nur Light Mode.
- **D-R7 Passwort:** mindestens 8 Zeichen, keine Komplexitätsregeln. Kein „Passwort vergessen“/Mail-Reset in Phase 1; Admin setzt Passwörter.
- **D-R8 Admins sehen alle Häuser:** Rolle Admin sieht im Hausumschalter alle aktiven Häuser und darf in jedes wechseln, auch ohne `house_user`-Zuordnung (Middleware `SetCurrentHouse` prüft für Admin nur Existenz/aktiv). Alle anderen Rollen: nur zugeordnete Häuser (D-04 gilt für Nicht-Admins).
- **D-R9 Länderliste Hausformular:** DE, AT, CH, IT, FR, NL, ES, CZ, PL (fest).
- **D-R10 Mehrsprachigkeit DE + EN ab Phase 1:** keine hart codierten UI-Texte; eigene Strings in `lang/de/pms.php` + `lang/en/pms.php` (Filament-Overrides je Sprache unter `lang/vendor/filament-panels/{de,en}/`). Sprache pro Benutzer (`users.locale`, Default `de`), wählbar im Profil; Fallback `de`. Login-Seite folgt `APP_LOCALE` (de). Weitere Sprachen später nur als neue Dateien.
- **D-R11 Eine Installation = eine Firma:** zentrale DB `pms` gehört genau einer Firma (Betreiber) mit ihren Häusern (je Haus eigene DB). Andere Kunden laufen in getrennten Installationen/DBs. Kein Kunden-/Mandanten-Objekt in der App. D-R8 (Admins sehen alle Häuser) gilt damit firmenweit.
- **D-R12 Gästestamm-Modus (Umsetzung Phase 4, hier nur Vormerkung):** firmenweite Einstellung `guest_pool` = `per_house` (Default) | `shared`. `per_house`: Gäste + Blacklist in der Haus-DB. `shared`: Gäste + Blacklist zentral, von allen Häusern genutzt. Zugriff ausschließlich über ein Repository/Service, nie direkt über eine feste Verbindung.
- **D-R13 Nummernkreise (Umsetzung Phase 2 Stammdaten, Nutzung ab Phase 4/7):** konfigurierbare Nummernkreise (z. B. Debitorennummer für DATEV, Rechnungsnummer, Reservierungsnummer) mit Geltungsbereich `house` (je Haus) oder `shared` (firmenweit, mehrere/alle Häuser ziehen aus demselben Kreis). Definition + Zählerstand in der **zentralen DB**, Vergabe atomar (Row-Lock `SELECT … FOR UPDATE`), Format mit Präfix/Startwert/Stellen. Achtung: Vergabe zentral, Verwendung in Haus-DB → keine gemeinsame Transaktion; für GoBD-relevante Kreise (Rechnungen) Lücken protokollieren (fachlich ungeprüft, vor Phase 7 klären).
- **D-R14 API + MCP (Steuerung des ganzen PMS):** Gesamte Fachlogik liegt in Action-/Service-Klassen (`app/Actions/…`), die Filament, REST-API und MCP gemeinsam aufrufen — keine Fachlogik in Filament-Resources/Livewire (gilt ab Phase 1). REST-API unter `/api/v1` mit Token-Auth (laravel/sanctum), Haus-Auswahl per Header `X-House-Id` (gleiche Prüfung wie `SetCurrentHouse`/D-R8), gleiche Rollen/Rechte, Audit-Log protokolliert API-/MCP-Benutzer. MCP-Server mit offiziellem `laravel/mcp` (v1.3.x, Prüfung bei Einführung), Tools rufen dieselben Actions. Grundlage als eigene Phase direkt nach Phase 1; ab dann liefert jede Phase ihre API-Endpunkte + MCP-Tools als Success Criterion mit.
- **D-R15 Keine Datenübernahme (Alex 06.12.2026):** Das Alt-PMS ist nur Vorlage für den Funktionsumfang. Es werden keine Benutzer-, Gäste-, Buchungs- oder Rechnungsdaten übernommen und das System wird nicht migriert — kein Legacy-Import, keine `legacy_ident`-Spalten, Nummernkreise beginnen neu. Konfigurationswerte (Codegruppen, Parameter, Schalter) werden aus dem Alt-Quellcode abgeleitet; nur falls dort nicht ersichtlich, gezielt bei Alex anfragen (er besorgt sie).
