# Requirements: PMS – Property Management System für Hotels & Hostels

**Defined:** 2026-12-05
**Core Value:** Eine Reservierung wird nie überbucht und jede Rechnung ist GoBD-konform unveränderlich.

Quelle: `.planning/REQUIREMENTS-CATALOG.md` (Einträge mit Priorität MVP) und `.planning/ROADMAP.md`.
**API/MCP (D-R14):** Das ganze PMS soll per REST-API und MCP steuerbar sein.
**Fokus:** Jugendherbergen und Hostels (Gruppen/Schulklassen, Verpflegung); Hotels bleiben möglich. Neue Anforderungen von Alex vom 05.12.2026 sind aufgenommen (I18N, AUTH-05/06, MD, ACC, NUM, PRICE-05/06, GUEST, GRP, MEAL, CAL-03).
**Hinweis:** Alle rechtlichen Angaben (Meldeschein, City-Tax, GoBD, DSGVO, MwSt.) sind **fachlich ungeprüft** (Katalog von KI erstellt) und vor Produktivbetrieb prüfen zu lassen.

## v1 Requirements

Requirements für den MVP. Jedes ist genau einer Phase zugeordnet.

### Test-Basis

- [x] **TEST-01**: Pest läuft gegen eigene MariaDB `pms_test` (nie `pms`, nie SQLite); Haus-Test-DBs mit Präfix `pms_test_house_` werden nach jedem Test über einen abgesicherten Helper gelöscht (Setup bereits committet `5a18f8e`, Helper wird ab T04 genutzt)

### API und MCP

- [x] **API-01**: Admin erstellt und widerruft API-Tokens je Benutzer (laravel/sanctum); Token-Rechte = Rollen des Benutzers (D-R14)
- [x] **API-02**: REST-API unter `/api/v1` mit Token-Auth; Haus-Auswahl per Header `X-House-Id` mit derselben Prüfung wie `SetCurrentHouse` (D-R8)
- [x] **API-03**: Einheitliches JSON-Fehlerformat und Versionierung der API
- [x] **API-04**: OpenAPI-Dokumentation der API abrufbar
- [x] **API-05**: API- und MCP-Zugriffe werden mit Benutzer/Token im Audit-Log protokolliert
- [x] **API-06**: Rate-Limit pro Token
- [x] **MCP-01**: MCP-Server mit offiziellem `laravel/mcp` (Version bei Einführung prüfen), Auth über dieselben Tokens
- [x] **MCP-02**: MCP-Tools für Phase-1-Funktionen (Häuser, Benutzer, Hauswahl); Tools rufen dieselben Actions wie Filament und REST-API
- [x] **MCP-03**: Querschnitt ab Phase 3: Jede Phase liefert ihre Funktionen auch als REST-Endpunkt und MCP-Tool mit gleichen Rechten (Abnahme je Phase; Fachlogik in Actions, keine Logik in Filament-Resources)

### Mehrsprachigkeit

- [x] **I18N-01**: Oberfläche ist in Deutsch und Englisch verfügbar; keine hart codierten UI-Texte, eigene Strings in `lang/de/pms.php` + `lang/en/pms.php`, Filament-Overrides je Sprache; Fallback `de` (D-R10)
- [x] **I18N-02**: Sprache wird pro Benutzer gespeichert (`users.locale`, Default `de`) und im Profil gewählt (D-R10)
- [x] **I18N-03**: Oberflächentexte (lang-Gruppen + Filament-Overrides) werden zusätzlich aus der zentralen Tabelle `translations` gelesen (DB überschreibt Datei, Dateien bleiben Fallback, auch bei DB-Ausfall) und auf der Seite "Übersetzungen" gepflegt (Suche, Filter "fehlt", Bearbeiten in der Liste, Zurücksetzen, Audit) (Phase 03.1)
- [x] **I18N-04**: Neue Sprachen sind in der Oberfläche anlegbar; fehlende Texte fallen auf Deutsch zurück; aktive Sprachen sind im Profil wählbar (Phase 03.1, D-02)
- [x] **I18N-05**: Recht "Übersetzungen pflegen" (`translations.manage`), an Rollen vergebbar, gilt installationsweit (Recht in irgendeinem Haus oder Admin); Funktionen auch per REST und MCP (Phase 03.1, D-03)

### Authentifizierung und Rollen

- [x] **AUTH-01**: Benutzer kann sich unter `/admin` (Filament-Panel, deutsche Oberfläche) mit E-Mail und Passwort anmelden; Benutzer mit `is_active = false` kommen nicht hinein (T10)
- [x] **AUTH-02**: Es gibt die vier Rollen Admin, Rezeption, Housekeeping, Buchhaltung (spatie/laravel-permission, Enum `Role`, `RoleSeeder`, `HasRoles` am User) (T09) – abgelöst durch AUTH-05
- [x] **AUTH-03**: Admin kann Benutzer inkl. Rollen und Haus-Zuordnung in Filament verwalten (T13)
- [x] **AUTH-04**: Benutzer kann 2FA optional aktivieren; Standard ist aus, auch für Admins (T14)
- [x] **AUTH-05**: Rollen sind selbst anlegbare Live-Vorlagen mit Matrix Rollen × Rechte; Zuweisung je Haus, mehrere Rollen; je Benutzer und Haus Einzelrechte wie Rolle/erlaubt/entzogen (D-R18, Phase 01.1 CONTEXT)
- [x] **AUTH-06**: Rechte vergeben und Rollen zuweisen sind delegierbar, begrenzt auf Zielrollen und eigene Häuser; Änderungen wirken sofort und werden auditiert (D-R19)

### Häuser und Mehrhaus-Datenbanken

- [x] **HOUSE-01**: Haus-Stammdaten (name, adresse, steuernr, ustid, logo, waehrung, zeitzone, checkin/out) werden in der zentralen DB gespeichert (Model/Migration/Factory `House`) (T02)
- [x] **HOUSE-02**: Benutzer kann mehreren Häusern zugeordnet sein und umgekehrt (Pivot `house_user`, Relationen, `hasHouse()`) (T03)
- [x] **HOUSE-03**: Es gibt eine Verbindung `house` ohne feste Datenbank und ein konfigurierbares Präfix der Haus-DBs (`PMS_HOUSE_DB_PREFIX`); `HouseDatabase::connect()` schaltet die Verbindung auf die DB eines Hauses, die zentrale Verbindung bleibt unberührt (T01, T05)
- [x] **HOUSE-04**: `HouseDatabase::create()` legt die DB `<Präfix><id>` an (Namensprüfung `[a-z0-9_]`, überschreibt und löscht nie); `house:migrate {id?}` migriert `database/migrations/house`; Anlegen eines Hauses erzeugt und migriert dessen DB automatisch (T04, T06, T07)
- [x] **HOUSE-05**: Middleware `SetCurrentHouse` setzt das aktuelle Haus aus der Session und prüft die Zugehörigkeit; Benutzer wechselt das Haus über einen Hausumschalter im Menü (nur zugeordnete Häuser) (T08, T11)
- [x] **HOUSE-06**: Admin kann Häuser in Filament anlegen und bearbeiten (T12)

### Audit-Log

- [x] **AUDIT-01**: Änderungen an Stammdaten (später Reservierungen, Rechnungen) werden mit Benutzer und Zeitpunkt in der Haus-DB protokolliert (Tabelle + Trait `Auditable`) (T15)
- [x] **AUDIT-02**: Audit-Einträge werden 10 Jahre aufbewahrt; Command `audit:prune` entfernt ältere und ist im Schedule (T16)

### Stammdaten

- [x] **MD-01**: Steuersätze je Haus pflegbar (Bezeichnung, Satz; Vorbelegung 7 %/19 %, fachlich ungeprüft)
- [x] **MD-02**: Verpflegungsarten pflegbar (Frühstück, Lunchpaket, Mittag, Abend, Halbpension, Vollpension)
- [x] **MD-03**: Gästekategorien pflegbar (Schüler, Lehrer, Begleiter, Erwachsene, Familie) mit Kennzeichen für Begleitpersonen (Grundlage für Preis und Gruppen-Zimmerbelegung)
- [x] **MD-04**: Artikelstamm pflegbar (Name, Artikelgruppe, Einheit, Steuersatz); Detailumfang hängt an ACC-01 (**Detailklärung mit Alex vor Phase-Planung nötig**). Haus-Stammdaten selbst: HOUSE-01 (Phase 1)
- [x] **NUM-01**: Nummernkreise konfigurierbar (Präfix, Startwert, Stellen, Geltungsbereich `house` | `shared` firmenweit); Definition und Zähler zentral, atomare Vergabe per Row-Lock (D-R13)

### Inventar

- [x] **INV-01**: Zimmertypen (EZ, DZ, Schlafsaal usw.) mit maximaler Belegung und Ausstattung pflegbar
- [x] **INV-02**: Zimmer mit Nummer, Etage, Typ und Status pflegbar
- [x] **INV-03**: Buchbare `units` (room oder bed), Betten in Schlafsälen als eigene Einheit
- [x] **INV-04**: Units sperrbar (Out of Order/Service) mit Zeitraum und Grund
- [x] **INV-05**: Schlafsäle können geschlechtsbeschränkt sein (female only / mixed)

### Preise

- [ ] **PRICE-01**: Ratenpläne je Zimmertyp, Preis pro Bett oder Zimmer
- [ ] **PRICE-02**: Saisons und Tagespreise
- [ ] **PRICE-03**: Zusatzleistungen/Extras (Frühstück, Bettwäsche, Handtuch, Spind) und Altersgruppen (Kinder)
- [ ] **PRICE-04**: Preisberechnungs-Service liefert für einen Zeitraum den korrekten Preis (Geld als Integer in Cent, Nächte = [Anreise, Abreise))
- [ ] **PRICE-05**: Automatische Gesamtpreisberechnung aus Artikeln, Saisons, Gästekategorien, Gruppenrabatten, Verpflegung und City-Tax, mit Aufschlüsselung je Artikel
- [ ] **PRICE-06**: City-Tax als konfigurierbare Regel je Haus (Prozent oder Pauschale pro Person/Nacht, Befreiungen), im Preisservice berechnet (fachlich ungeprüft); Buchung als Folio-Posten: FO-03

### Artikelbasierte Buchhaltung

- [ ] **ACC-01**: Alle abrechenbaren Leistungen (Übernachtung, Verpflegung, Extras, City-Tax) sind Artikel mit Preis, Steuersatz und Konto. **Detailklärung mit Alex vor Phase-Planung nötig.** Auswirkung: prägt Preismodell Phase 4
- [ ] **ACC-02**: Folio- und Rechnungspositionen entstehen aus Artikeln (Steuersatz und Konto je Position). **Detailklärung mit Alex vor Phase-Planung nötig.** Auswirkung: Abrechnung Phase 10

### Gäste und Reservierungen

- [ ] **GUEST-01**: Gästestamm-Modus firmenweit einstellbar: `per_house` (Default, Gäste in Haus-DB) | `shared` (Gäste zentral, von allen Häusern genutzt); Zugriff nur über Repository/Service (D-R12)
- [ ] **GUEST-02**: Blacklist: Gast mit Grund sperren; Warnung bei Reservierung; Geltungsbereich folgt dem Gästestamm-Modus (fachlich ungeprüft, DSGVO)
- [ ] **NUM-02**: Jeder Gast/jede Firma erhält eine Debitorennummer aus einem Nummernkreis (haus- oder firmenweit); Vorbereitung für einen späteren Export, DATEV-Export selbst nicht v1
- [ ] **NUM-04**: Reservierungen erhalten eine Reservierungsnummer aus einem Nummernkreis

- [ ] **RES-01**: Gastprofil (Kontakt, Nationalität, Ausweis, Geburtsdatum, Notizen, Historie)
- [ ] **RES-02**: Reservierung anlegen, ändern, stornieren mit Status (angefragt, bestätigt, eingecheckt, ausgecheckt, storniert, No-Show)
- [ ] **RES-03**: Reservierung mit mehreren Units und Gästen
- [ ] **RES-04**: Verfügbarkeitsprüfung ohne Überbuchung (DB-Transaktion + Lock), per Test abgesichert
- [ ] **RES-05**: Automatische Bettzuweisung im Schlafsaal
- [ ] **RES-06**: Gruppenbuchung als Kopf mit Teilnehmerliste und Rooming-List-Import (CSV)
- [ ] **RES-07**: Buchungsquelle erfassen (Telefon, Walk-in, E-Mail, OTA)
- [ ] **RES-08**: Bestätigungs-E-Mail mit PDF

### Gruppen-Zimmerbelegung

- [ ] **GRP-01**: Automatischer Verteilungsvorschlag für Gruppen/Schulklassen auf Zimmer und Betten nach Geschlecht und Zimmergrößen; Lehrer/Begleiter getrennt von Schülern (Aufsichts-/Jugendschutzregeln fachlich ungeprüft)
- [ ] **GRP-02**: Zimmerwünsche (zusammen/getrennt) werden berücksichtigt; nicht erfüllbare Wünsche werden angezeigt
- [ ] **GRP-03**: Vorschlag ist manuell korrigierbar (verschieben/tauschen) und wird erst bei Übernahme gebucht; RES-04 bleibt gewahrt

### Verpflegung

- [ ] **MEAL-01**: Verpflegungsarten (MD-02) pro Gast oder Gruppe und Tag zuordenbar, inkl. HP/VP-Pakete
- [ ] **MEAL-02**: Allergien/Diäten je Gast (vegetarisch, vegan, halal, Allergene; Gesundheitsdaten-Einstufung fachlich ungeprüft)
- [ ] **MEAL-03**: Küchenliste pro Tag mit Portionen je Mahlzeit sowie Diäten/Allergien, druckbar

### Kalender und Listen

- [ ] **CAL-01**: Belegungskalender (Units × Tage) zeigt die Belegung je Unit
- [ ] **CAL-02**: An-/Abreiseliste und In-House-Liste
- [ ] **CAL-03**: Tagesübersicht pro Raum: wer ist an einem Datum in welchem Raum/Bett, An-/Abreisen, Belegung

### Front Office

- [ ] **FO-01**: Check-in (Ausweis erfassen, Unit zuweisen) und Check-out (Folio ausgleichen)
- [ ] **FO-02**: Meldeschein pro Gast/Familie, Sammelmeldeschein für Gruppen, digital mit Unterschrift (fachlich ungeprüft: § 29–30 BMG, Pflicht seit 2025 nicht für deutsche Staatsangehörige, Aufbewahrung 1 Jahr, Löschung innerhalb 3 Monate danach)
- [ ] **FO-03**: City-Tax (Regel aus PRICE-06) wird als eigener Folio-Posten gebucht (fachlich ungeprüft)
- [ ] **FO-04**: Gastfolio mit Übernachtung, Extras und Kurtaxe; mehrere Folios pro Reservierung (Split)
- [ ] **FO-05**: Night Audit bucht Übernachtungen automatisch und markiert No-Shows
- [ ] **LEGAL-01**: Angebote und Preisangaben zeigen Endpreise inkl. MwSt. und City-Tax (fachlich ungeprüft)

### Abrechnung

- [ ] **BILL-01**: Rechnung aus Folio mit fortlaufender Nummer, MwSt. 7 % (Übernachtung) / 19 % (sonstige Leistungen) und PDF (fachlich ungeprüft)
- [ ] **BILL-02**: Rechnungen sind unveränderlich; Korrektur nur per Stornorechnung (GoBD, fachlich ungeprüft)
- [ ] **BILL-03**: Zahlungen erfassen (bar, Karte, Überweisung), Teilzahlungen
- [ ] **BILL-04**: Anzahlungen erfassen und auf die Rechnung anrechnen
- [ ] **BILL-05**: Gruppen: Sammelrechnung oder Einzelrechnungen
- [ ] **NUM-03**: Rechnungsnummern kommen aus einem Nummernkreis (haus- oder firmenweit); vergebene, nicht verwendete Nummern (Lücken) werden protokolliert (GoBD-Umgang fachlich ungeprüft, vor Phase 10 klären)

### Housekeeping

- [ ] **HK-01**: Zimmer-/Bettstatus (sauber, schmutzig, geprüft, außer Betrieb)
- [ ] **HK-02**: Tagesliste Reinigung (Abreisen, Bleiber), mobil nutzbar
- [ ] **HK-03**: Status wird bei Check-out automatisch auf „schmutzig“ gesetzt

### Reports

- [ ] **REP-01**: Belegungsreport (Zimmer und Betten)
- [ ] **REP-02**: Umsatzreport nach Kategorie
- [ ] **REP-03**: Export als CSV/Excel

### DSGVO und GoBD-Grundlagen

- [ ] **DSGVO-01**: Auskunft/Export pro Gast (fachlich ungeprüft)
- [ ] **DSGVO-02**: Löschung/Löschfristen für Gästedaten inkl. Meldeschein-Fristen (fachlich ungeprüft)
- [ ] **DSGVO-03**: Ausweisnummer wird verschlüsselt gespeichert (fachlich ungeprüft)
- [ ] **LEGAL-02**: Verfahrensdokumentation als GoBD-Grundlage liegt vor (fachlich ungeprüft)

## v2 Requirements

Zurückgestellt, nicht in der aktuellen Roadmap.

### Reservierung und Preise

- **RES-V2-01**: Stornobedingungen und -gebühren
- **RES-V2-02**: Kontingente/Allotments für Reiseveranstalter mit Abruffrist
- **PRICE-V2-01**: Mindestaufenthalt (MinLOS), geschlossen für An-/Abreise
- **PRICE-V2-02**: Firmenpreise, Wochenendaufschlag (Gruppenrabatte sind in v1: PRICE-05)
- **CAL-V2-01**: Drag & Drop im Belegungskalender
- **INV-V2-01**: Zimmer kombinieren/teilen

### Abrechnung und Anbindungen

- **BILL-V2-01**: E-Rechnung (XRechnung/ZUGFeRD)
- **BILL-V2-02**: Offene Posten, Mahnungen, Debitorenkonto
- **BILL-V2-03**: DATEV-Export (nicht v1, evtl. später; Debitorennummern NUM-02 sind vorbereitet)
- **INT-V2-01**: Channel-Manager
- **INT-V2-02**: Eigene Buchungsmaschine
- **INT-V2-03**: Zahlungsanbieter (Stripe, Adyen)
- **INT-V2-04**: Öffentliche REST-API für Drittsysteme (interne API/MCP: API-*/MCP-* in v1)
- **LEGAL-V2-01**: TSE / KassenSichV (nur bei elektronischer Barkasse)

## Out of Scope

| Feature | Reason |
|---------|--------|
| Kontingente, Stornoregeln, MinLOS | Später (v2), nicht MVP |
| E-Rechnung, DATEV | Später (v2) |
| Channel-Manager, Buchungsmaschine, Payment-Provider | Später (v2), MVP ohne Online-Buchung |
| TSE | Im MVP keine Barkasse im System |
| Mehrere Häuser in einer gemeinsamen Oberfläche (hausübergreifende Ansicht) | Später; im MVP wählt der Benutzer ein Haus |

## Traceability

| Requirement | Phase | Status |
|-------------|-------|--------|
| TEST-01 | Phase 1 | Complete |
| AUTH-01 | Phase 1 | Complete |
| AUTH-02 | Phase 1 | Complete |
| AUTH-03 | Phase 1 | Complete |
| AUTH-04 | Phase 1 | Complete |
| HOUSE-01 | Phase 1 | Complete |
| HOUSE-02 | Phase 1 | Complete |
| HOUSE-03 | Phase 1 | Complete |
| HOUSE-04 | Phase 1 | Complete |
| HOUSE-05 | Phase 1 | Complete |
| HOUSE-06 | Phase 1 | Complete |
| AUDIT-01 | Phase 1 | Complete |
| AUDIT-02 | Phase 1 | Complete |
| API-01 | Phase 2 | Complete |
| API-02 | Phase 2 | Complete |
| API-03 | Phase 2 | Complete |
| API-04 | Phase 2 | Complete |
| API-05 | Phase 2 | Complete |
| API-06 | Phase 2 | Complete |
| MCP-01 | Phase 2 | Complete |
| MCP-02 | Phase 2 | Complete |
| MCP-03 | Phase 2 | Complete |
| INV-01 | Phase 3 | Complete |
| INV-02 | Phase 3 | Complete |
| INV-03 | Phase 3 | Complete |
| INV-04 | Phase 3 | Complete |
| INV-05 | Phase 3 | Complete |
| PRICE-01 | Phase 4 | Pending |
| PRICE-02 | Phase 4 | Pending |
| PRICE-03 | Phase 4 | Pending |
| PRICE-04 | Phase 4 | Pending |
| RES-01 | Phase 5 | Pending |
| RES-02 | Phase 5 | Pending |
| RES-03 | Phase 5 | Pending |
| RES-04 | Phase 5 | Pending |
| RES-05 | Phase 5 | Pending |
| RES-06 | Phase 5 | Pending |
| RES-07 | Phase 5 | Pending |
| RES-08 | Phase 5 | Pending |
| CAL-01 | Phase 8 | Pending |
| CAL-02 | Phase 8 | Pending |
| FO-01 | Phase 9 | Pending |
| FO-02 | Phase 9 | Pending |
| FO-03 | Phase 9 | Pending |
| FO-04 | Phase 9 | Pending |
| FO-05 | Phase 9 | Pending |
| LEGAL-01 | Phase 9 | Pending |
| BILL-01 | Phase 10 | Pending |
| BILL-02 | Phase 10 | Pending |
| BILL-03 | Phase 10 | Pending |
| BILL-04 | Phase 10 | Pending |
| BILL-05 | Phase 10 | Pending |
| HK-01 | Phase 11 | Pending |
| HK-02 | Phase 11 | Pending |
| HK-03 | Phase 11 | Pending |
| REP-01 | Phase 11 | Pending |
| REP-02 | Phase 11 | Pending |
| REP-03 | Phase 11 | Pending |
| DSGVO-01 | Phase 11 | Pending |
| DSGVO-02 | Phase 11 | Pending |
| DSGVO-03 | Phase 11 | Pending |
| LEGAL-02 | Phase 11 | Pending |
| I18N-01 | Phase 1 | Complete |
| I18N-02 | Phase 1 | Complete |
| I18N-03 | Phase 03.1 | Complete |
| I18N-04 | Phase 03.1 | Complete |
| I18N-05 | Phase 03.1 | Complete |
| AUTH-05 | Phase 01.1 | Complete |
| AUTH-06 | Phase 01.1 | Complete |
| MD-01 | Phase 3 | Complete |
| MD-02 | Phase 3 | Complete |
| MD-03 | Phase 3 | Complete |
| MD-04 | Phase 3 | Complete |
| NUM-01 | Phase 3 | Complete |
| PRICE-05 | Phase 4 | Pending |
| PRICE-06 | Phase 4 | Pending |
| ACC-01 | Phase 4 | Pending |
| GUEST-01 | Phase 5 | Pending |
| GUEST-02 | Phase 5 | Pending |
| NUM-02 | Phase 5 | Pending |
| NUM-04 | Phase 5 | Pending |
| GRP-01 | Phase 6 | Pending |
| GRP-02 | Phase 6 | Pending |
| GRP-03 | Phase 6 | Pending |
| MEAL-01 | Phase 7 | Pending |
| MEAL-02 | Phase 7 | Pending |
| MEAL-03 | Phase 7 | Pending |
| CAL-03 | Phase 8 | Pending |
| ACC-02 | Phase 10 | Pending |
| NUM-03 | Phase 10 | Pending |

**Coverage:**
- v1 requirements: 87 total
- Mapped to phases: 87
- Unmapped: 0 ✓

**Phase 1 – Abdeckung der Micro-Tasks:** T01 → HOUSE-03 · T02 → HOUSE-01 · T03 → HOUSE-02 · T04 → HOUSE-04, TEST-01 · T05 → HOUSE-03 · T06 → HOUSE-04 · T07 → HOUSE-04 · T08 → HOUSE-05 · T09 → AUTH-02 · T10 → AUTH-01 · T11 → HOUSE-05 · T12 → HOUSE-06 · T13 → AUTH-03 · T14 → AUTH-04 · T15 → AUDIT-01 · T16 → AUDIT-02

---
*Requirements defined: 2026-12-05*
*Last updated: 2026-12-05 after neue Anforderungen (i18n, Gästestamm, Gruppen, Verpflegung, Artikel, Nummernkreise); API & MCP (D-R14) als neue Phase 2, Phasen neu nummeriert (11)*
