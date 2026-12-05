# Requirements: PMS – Property Management System für Hotels & Hostels

**Defined:** 2026-12-05
**Core Value:** Eine Reservierung wird nie überbucht und jede Rechnung ist GoBD-konform unveränderlich.

Quelle: `.planning/REQUIREMENTS-CATALOG.md` (Einträge mit Priorität MVP) und `.planning/ROADMAP.md`.
**Hinweis:** Alle rechtlichen Angaben (Meldeschein, City-Tax, GoBD, DSGVO, MwSt.) sind **fachlich ungeprüft** (Katalog von KI erstellt) und vor Produktivbetrieb prüfen zu lassen.

## v1 Requirements

Requirements für den MVP. Jedes ist genau einer Phase zugeordnet.

### Test-Basis

- [ ] **TEST-01**: Pest läuft gegen eigene MariaDB `pms_test` (nie `pms`, nie SQLite); Haus-Test-DBs mit Präfix `pms_test_house_` werden nach jedem Test über einen abgesicherten Helper gelöscht (Setup bereits committet `5a18f8e`, Helper wird ab T04 genutzt)

### Authentifizierung und Rollen

- [ ] **AUTH-01**: Benutzer kann sich unter `/admin` (Filament-Panel, deutsche Oberfläche) mit E-Mail und Passwort anmelden; Benutzer mit `is_active = false` kommen nicht hinein (T10)
- [ ] **AUTH-02**: Es gibt die vier Rollen Admin, Rezeption, Housekeeping, Buchhaltung (spatie/laravel-permission, Enum `Role`, `RoleSeeder`, `HasRoles` am User) (T09)
- [ ] **AUTH-03**: Admin kann Benutzer inkl. Rollen und Haus-Zuordnung in Filament verwalten (T13)
- [ ] **AUTH-04**: Benutzer kann 2FA optional aktivieren; Standard ist aus, auch für Admins (T14)

### Häuser und Mehrhaus-Datenbanken

- [ ] **HOUSE-01**: Haus-Stammdaten (name, adresse, steuernr, ustid, logo, waehrung, zeitzone, checkin/out) werden in der zentralen DB gespeichert (Model/Migration/Factory `House`) (T02)
- [ ] **HOUSE-02**: Benutzer kann mehreren Häusern zugeordnet sein und umgekehrt (Pivot `house_user`, Relationen, `hasHouse()`) (T03)
- [ ] **HOUSE-03**: Es gibt eine Verbindung `house` ohne feste Datenbank und ein konfigurierbares Präfix der Haus-DBs (`PMS_HOUSE_DB_PREFIX`); `HouseDatabase::connect()` schaltet die Verbindung auf die DB eines Hauses, die zentrale Verbindung bleibt unberührt (T01, T05)
- [ ] **HOUSE-04**: `HouseDatabase::create()` legt die DB `<Präfix><id>` an (Namensprüfung `[a-z0-9_]`, überschreibt und löscht nie); `house:migrate {id?}` migriert `database/migrations/house`; Anlegen eines Hauses erzeugt und migriert dessen DB automatisch (T04, T06, T07)
- [ ] **HOUSE-05**: Middleware `SetCurrentHouse` setzt das aktuelle Haus aus der Session und prüft die Zugehörigkeit; Benutzer wechselt das Haus über einen Hausumschalter im Menü (nur zugeordnete Häuser) (T08, T11)
- [ ] **HOUSE-06**: Admin kann Häuser in Filament anlegen und bearbeiten (T12)

### Audit-Log

- [ ] **AUDIT-01**: Änderungen an Stammdaten (später Reservierungen, Rechnungen) werden mit Benutzer und Zeitpunkt in der Haus-DB protokolliert (Tabelle + Trait `Auditable`) (T15)
- [ ] **AUDIT-02**: Audit-Einträge werden 10 Jahre aufbewahrt; Command `audit:prune` entfernt ältere und ist im Schedule (T16)

### Inventar

- [ ] **INV-01**: Zimmertypen (EZ, DZ, Schlafsaal usw.) mit maximaler Belegung und Ausstattung pflegbar
- [ ] **INV-02**: Zimmer mit Nummer, Etage, Typ und Status pflegbar
- [ ] **INV-03**: Buchbare `units` (room oder bed), Betten in Schlafsälen als eigene Einheit
- [ ] **INV-04**: Units sperrbar (Out of Order/Service) mit Zeitraum und Grund
- [ ] **INV-05**: Schlafsäle können geschlechtsbeschränkt sein (female only / mixed)

### Preise

- [ ] **PRICE-01**: Ratenpläne je Zimmertyp, Preis pro Bett oder Zimmer
- [ ] **PRICE-02**: Saisons und Tagespreise
- [ ] **PRICE-03**: Zusatzleistungen/Extras (Frühstück, Bettwäsche, Handtuch, Spind) und Altersgruppen (Kinder)
- [ ] **PRICE-04**: Preisberechnungs-Service liefert für einen Zeitraum den korrekten Preis (Geld als Integer in Cent, Nächte = [Anreise, Abreise))

### Gäste und Reservierungen

- [ ] **RES-01**: Gastprofil (Kontakt, Nationalität, Ausweis, Geburtsdatum, Notizen, Historie)
- [ ] **RES-02**: Reservierung anlegen, ändern, stornieren mit Status (angefragt, bestätigt, eingecheckt, ausgecheckt, storniert, No-Show)
- [ ] **RES-03**: Reservierung mit mehreren Units und Gästen
- [ ] **RES-04**: Verfügbarkeitsprüfung ohne Überbuchung (DB-Transaktion + Lock), per Test abgesichert
- [ ] **RES-05**: Automatische Bettzuweisung im Schlafsaal
- [ ] **RES-06**: Gruppenbuchung als Kopf mit Teilnehmerliste und Rooming-List-Import (CSV)
- [ ] **RES-07**: Buchungsquelle erfassen (Telefon, Walk-in, E-Mail, OTA)
- [ ] **RES-08**: Bestätigungs-E-Mail mit PDF

### Kalender und Listen

- [ ] **CAL-01**: Belegungskalender (Units × Tage) zeigt die Belegung je Unit
- [ ] **CAL-02**: An-/Abreiseliste und In-House-Liste

### Front Office

- [ ] **FO-01**: Check-in (Ausweis erfassen, Unit zuweisen) und Check-out (Folio ausgleichen)
- [ ] **FO-02**: Meldeschein pro Gast/Familie, Sammelmeldeschein für Gruppen, digital mit Unterschrift (fachlich ungeprüft: § 29–30 BMG, Pflicht seit 2025 nicht für deutsche Staatsangehörige, Aufbewahrung 1 Jahr, Löschung innerhalb 3 Monate danach)
- [ ] **FO-03**: City-Tax als konfigurierbare Regel je Haus (Prozent oder Pauschale pro Person/Nacht, Befreiungen) mit eigenem Folio-Posten (fachlich ungeprüft)
- [ ] **FO-04**: Gastfolio mit Übernachtung, Extras und Kurtaxe; mehrere Folios pro Reservierung (Split)
- [ ] **FO-05**: Night Audit bucht Übernachtungen automatisch und markiert No-Shows
- [ ] **LEGAL-01**: Angebote und Preisangaben zeigen Endpreise inkl. MwSt. und City-Tax (fachlich ungeprüft)

### Abrechnung

- [ ] **BILL-01**: Rechnung aus Folio mit fortlaufender Nummer, MwSt. 7 % (Übernachtung) / 19 % (sonstige Leistungen) und PDF (fachlich ungeprüft)
- [ ] **BILL-02**: Rechnungen sind unveränderlich; Korrektur nur per Stornorechnung (GoBD, fachlich ungeprüft)
- [ ] **BILL-03**: Zahlungen erfassen (bar, Karte, Überweisung), Teilzahlungen
- [ ] **BILL-04**: Anzahlungen erfassen und auf die Rechnung anrechnen
- [ ] **BILL-05**: Gruppen: Sammelrechnung oder Einzelrechnungen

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
- **PRICE-V2-02**: Gruppen- und Firmenpreise, Rabatte, Wochenendaufschlag
- **CAL-V2-01**: Drag & Drop im Belegungskalender
- **INV-V2-01**: Zimmer kombinieren/teilen

### Abrechnung und Anbindungen

- **BILL-V2-01**: E-Rechnung (XRechnung/ZUGFeRD)
- **BILL-V2-02**: Offene Posten, Mahnungen, Debitorenkonto
- **BILL-V2-03**: DATEV-Export
- **INT-V2-01**: Channel-Manager
- **INT-V2-02**: Eigene Buchungsmaschine
- **INT-V2-03**: Zahlungsanbieter (Stripe, Adyen)
- **INT-V2-04**: REST-API für Drittsysteme
- **LEGAL-V2-01**: TSE / KassenSichV (nur bei elektronischer Barkasse)

## Out of Scope

| Feature | Reason |
|---------|--------|
| Kontingente, Stornoregeln, MinLOS | Später (v2), nicht MVP |
| E-Rechnung, DATEV | Später (v2) |
| Channel-Manager, Buchungsmaschine, Payment-Provider | Später (v2), MVP ohne Online-Buchung |
| TSE | Im MVP keine Barkasse im System |
| Englische Oberfläche | Später; Übersetzungsdateien von Anfang an |
| Mehrere Häuser in einer gemeinsamen Oberfläche (hausübergreifende Ansicht) | Später; im MVP wählt der Benutzer ein Haus |

## Traceability

| Requirement | Phase | Status |
|-------------|-------|--------|
| TEST-01 | Phase 1 | In Progress |
| AUTH-01 | Phase 1 | Pending |
| AUTH-02 | Phase 1 | In Progress |
| AUTH-03 | Phase 1 | Pending |
| AUTH-04 | Phase 1 | Pending |
| HOUSE-01 | Phase 1 | In Progress |
| HOUSE-02 | Phase 1 | Pending |
| HOUSE-03 | Phase 1 | In Progress |
| HOUSE-04 | Phase 1 | Pending |
| HOUSE-05 | Phase 1 | Pending |
| HOUSE-06 | Phase 1 | Pending |
| AUDIT-01 | Phase 1 | Pending |
| AUDIT-02 | Phase 1 | Pending |
| INV-01 | Phase 2 | Pending |
| INV-02 | Phase 2 | Pending |
| INV-03 | Phase 2 | Pending |
| INV-04 | Phase 2 | Pending |
| INV-05 | Phase 2 | Pending |
| PRICE-01 | Phase 3 | Pending |
| PRICE-02 | Phase 3 | Pending |
| PRICE-03 | Phase 3 | Pending |
| PRICE-04 | Phase 3 | Pending |
| RES-01 | Phase 4 | Pending |
| RES-02 | Phase 4 | Pending |
| RES-03 | Phase 4 | Pending |
| RES-04 | Phase 4 | Pending |
| RES-05 | Phase 4 | Pending |
| RES-06 | Phase 4 | Pending |
| RES-07 | Phase 4 | Pending |
| RES-08 | Phase 4 | Pending |
| CAL-01 | Phase 5 | Pending |
| CAL-02 | Phase 5 | Pending |
| FO-01 | Phase 6 | Pending |
| FO-02 | Phase 6 | Pending |
| FO-03 | Phase 6 | Pending |
| FO-04 | Phase 6 | Pending |
| FO-05 | Phase 6 | Pending |
| LEGAL-01 | Phase 6 | Pending |
| BILL-01 | Phase 7 | Pending |
| BILL-02 | Phase 7 | Pending |
| BILL-03 | Phase 7 | Pending |
| BILL-04 | Phase 7 | Pending |
| BILL-05 | Phase 7 | Pending |
| HK-01 | Phase 8 | Pending |
| HK-02 | Phase 8 | Pending |
| HK-03 | Phase 8 | Pending |
| REP-01 | Phase 8 | Pending |
| REP-02 | Phase 8 | Pending |
| REP-03 | Phase 8 | Pending |
| DSGVO-01 | Phase 8 | Pending |
| DSGVO-02 | Phase 8 | Pending |
| DSGVO-03 | Phase 8 | Pending |
| LEGAL-02 | Phase 8 | Pending |

**Coverage:**
- v1 requirements: 53 total
- Mapped to phases: 53
- Unmapped: 0 ✓

**Phase 1 – Abdeckung der Micro-Tasks:** T01 → HOUSE-03 · T02 → HOUSE-01 · T03 → HOUSE-02 · T04 → HOUSE-04, TEST-01 · T05 → HOUSE-03 · T06 → HOUSE-04 · T07 → HOUSE-04 · T08 → HOUSE-05 · T09 → AUTH-02 · T10 → AUTH-01 · T11 → HOUSE-05 · T12 → HOUSE-06 · T13 → AUTH-03 · T14 → AUTH-04 · T15 → AUDIT-01 · T16 → AUDIT-02

---
*Requirements defined: 2026-12-05*
*Last updated: 2026-12-05 after Migration von .planning auf GSD-Layout*
