# Roadmap: PMS – Property Management System für Hotels & Hostels

## Overview

Milestone v1 (MVP) liefert in acht Phasen ein mehrhausfähiges PMS für Hotels und Hostels: zuerst das Fundament (Login, Rollen, Filament-Panel, eine eigene Datenbank je Haus, Audit-Log), dann Inventar und Preise, Reservierungen ohne Überbuchung, Kalender, Front Office mit Meldeschein und City-Tax, GoBD-konforme Abrechnung und zuletzt Housekeeping, Reports und DSGVO-Funktionen. Danach ist der MVP fertig; Kontingente, Stornoregeln, MinLOS, E-Rechnung, DATEV, Channel-Manager, Buchungsmaschine, Payment und TSE folgen später (v2+).

## Phases

**Phase Numbering:**
- Integer phases (1, 2, 3): Planned milestone work
- Decimal phases (2.1, 2.2): Urgent insertions (marked with INSERTED)

Decimal phases appear between their surrounding integers in numeric order.

- [ ] **Phase 1: Fundament** - Auth, Rollen/Rechte, Filament-Panel, Audit-Log, Häuser mit eigener DB, Pest-Basis
- [ ] **Phase 2: Inventar** - Zimmertypen, Zimmer, Betten/Units, Sperren
- [ ] **Phase 3: Preise** - Ratenpläne, Saisons, Tagespreise, Extras, Preisberechnungs-Service
- [ ] **Phase 4: Reservierungen** - Gäste, Reservierung, Verfügbarkeit ohne Überbuchung, Bettzuweisung, Gruppen + Rooming-List
- [ ] **Phase 5: Kalender** - Belegungskalender, An-/Abreiselisten
- [ ] **Phase 6: Front Office** - Check-in/out, Meldeschein, City-Tax, Folio, Night Audit
- [ ] **Phase 7: Abrechnung** - Rechnungen (GoBD), Stornorechnung, Zahlungen, Anzahlungen, PDF
- [ ] **Phase 8: Housekeeping & Reports** - Zimmerstatus, Reinigungsliste, Belegungs-/Umsatzreports, DSGVO-Export/Löschung (MVP fertig)

## Phase Details

### Phase 1: Fundament
**Goal**: Benutzer können sich anmelden, haben Rollen und Häuser; jedes Haus hat eine eigene Datenbank (eigene Lösung, kein stancl/tenancy); Änderungen werden im Audit-Log protokolliert; Tests laufen sicher gegen `pms_test`.
**Depends on**: Nothing (first phase)
**Requirements**: TEST-01, AUTH-01, AUTH-02, AUTH-03, AUTH-04, HOUSE-01, HOUSE-02, HOUSE-03, HOUSE-04, HOUSE-05, HOUSE-06, AUDIT-01, AUDIT-02
**Success Criteria** (what must be TRUE):
  1. Ein aktiver Benutzer kann sich unter `/admin` mit E-Mail und Passwort (deutsche Oberfläche) anmelden, ein inaktiver nicht
  2. Die vier Rollen Admin, Rezeption, Housekeeping, Buchhaltung existieren; Admin kann Benutzer mit Rollen und Häusern verwalten; 2FA ist optional und standardmäßig aus
  3. Admin kann ein Haus anlegen; dabei entsteht automatisch dessen Datenbank `<Präfix><id>` mit den Haus-Migrationen
  4. Ein Benutzer mit mehreren Häusern wechselt per Hausumschalter im Menü und sieht nur ihm zugeordnete Häuser
  5. Änderungen an Stammdaten landen mit Benutzer und Zeitpunkt im Audit-Log der Haus-DB; `audit:prune` entfernt Einträge älter als 10 Jahre
  6. `php artisan test` ist grün; Tests laufen nur gegen `pms_test` und `pms_test_house_*`
**Plans**: TBD

Plans:

### Phase 2: Inventar
**Goal**: Zimmertypen, Zimmer und buchbare Units (Zimmer oder Bett) sind pro Haus pflegbar und sperrbar.
**Depends on**: Phase 1
**Requirements**: INV-01, INV-02, INV-03, INV-04, INV-05
**Success Criteria** (what must be TRUE):
  1. Zimmertypen und Zimmer lassen sich pro Haus in der Haus-DB anlegen und bearbeiten
  2. Schlafsaal-Betten sind als eigene buchbare Units vorhanden; Schlafsäle können geschlechtsbeschränkt sein
  3. Units können mit Zeitraum und Grund gesperrt werden
**Plans**: TBD

### Phase 3: Preise
**Goal**: Der Preis für einen Zeitraum wird per Service korrekt berechnet.
**Depends on**: Phase 2
**Requirements**: PRICE-01, PRICE-02, PRICE-03, PRICE-04
**Success Criteria** (what must be TRUE):
  1. Ratenpläne, Saisons und Tagespreise sind pro Zimmertyp pflegbar (Preis pro Bett oder Zimmer)
  2. Extras und Altersgruppen fließen in die Preisberechnung ein
  3. Der Preisberechnungs-Service liefert für einen Zeitraum per Test den korrekten Betrag in Cent
**Plans**: TBD

### Phase 4: Reservierungen
**Goal**: Reservierungen und Gruppenbuchungen sind möglich, Überbuchung ist ausgeschlossen.
**Depends on**: Phase 3
**Requirements**: RES-01, RES-02, RES-03, RES-04, RES-05, RES-06, RES-07, RES-08
**Success Criteria** (what must be TRUE):
  1. Eine Reservierung mit mehreren Units und Gästen kann angelegt, geändert und storniert werden
  2. Überbuchung einer Unit ist per Test (Transaktion + Lock) ausgeschlossen
  3. Betten in Schlafsälen werden automatisch zugewiesen
  4. Eine Gruppenbuchung mit Teilnehmerliste kann per CSV (Rooming-List) importiert werden
  5. Eine Bestätigungs-E-Mail mit PDF wird erzeugt
**Plans**: TBD

### Phase 5: Kalender
**Goal**: Die Belegung ist je Unit und Tag sichtbar.
**Depends on**: Phase 4
**Requirements**: CAL-01, CAL-02
**Success Criteria** (what must be TRUE):
  1. Der Belegungskalender zeigt die Belegung je Unit und Tag
  2. An-/Abreiseliste und In-House-Liste zeigen die richtigen Reservierungen
**Plans**: TBD

### Phase 6: Front Office
**Goal**: Ein Gast kann komplett ein- und ausgecheckt werden, inklusive Meldeschein, City-Tax und Folio.
**Depends on**: Phase 5
**Requirements**: FO-01, FO-02, FO-03, FO-04, FO-05, LEGAL-01
**Success Criteria** (what must be TRUE):
  1. Check-in (mit Ausweiserfassung und Unit-Zuweisung) und Check-out (Folio ausgeglichen) funktionieren
  2. Ein Meldeschein wird erfasst, Gruppen erhalten einen Sammelmeldeschein
  3. City-Tax wird je Haus konfigurierbar berechnet und als eigener Folio-Posten gebucht
  4. Mehrere Folios pro Reservierung (Split) sind möglich; Night Audit bucht Übernachtungen und markiert No-Shows
  5. Angebote zeigen Endpreise inkl. MwSt. und City-Tax
**Plans**: TBD

### Phase 7: Abrechnung
**Goal**: GoBD-konforme Rechnungen mit Storno, Zahlungen und Anzahlungen.
**Depends on**: Phase 6
**Requirements**: BILL-01, BILL-02, BILL-03, BILL-04, BILL-05
**Success Criteria** (what must be TRUE):
  1. Aus einem Folio entsteht eine Rechnung mit fortlaufender Nummer, korrekter MwSt. und PDF
  2. Eine erstellte Rechnung ist unveränderlich; Korrektur geht nur per Stornorechnung
  3. Zahlungen (auch Teilzahlungen) und Anzahlungen werden erfasst und angerechnet
  4. Gruppen erhalten Sammelrechnung oder Einzelrechnungen
**Plans**: TBD

### Phase 8: Housekeeping & Reports
**Goal**: Housekeeping-Betrieb, Reports und DSGVO-Funktionen; danach ist der MVP fertig.
**Depends on**: Phase 7
**Requirements**: HK-01, HK-02, HK-03, REP-01, REP-02, REP-03, DSGVO-01, DSGVO-02, DSGVO-03, LEGAL-02
**Success Criteria** (what must be TRUE):
  1. Zimmer-/Bettstatus wird gepflegt und bei Check-out automatisch auf „schmutzig“ gesetzt
  2. Die Reinigungstagesliste ist mobil nutzbar
  3. Belegungs- und Umsatzreports sind verfügbar und als CSV/Excel exportierbar
  4. Gästedaten können per DSGVO-Export ausgegeben und gelöscht werden; Ausweisnummern sind verschlüsselt
**Plans**: TBD

## Progress

**Execution Order:**
Phases execute in numeric order: 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8

| Phase | Plans Complete | Status | Completed |
|-------|----------------|--------|-----------|
| 1. Fundament | 0/TBD | In progress | - |
| 2. Inventar | 0/TBD | Not started | - |
| 3. Preise | 0/TBD | Not started | - |
| 4. Reservierungen | 0/TBD | Not started | - |
| 5. Kalender | 0/TBD | Not started | - |
| 6. Front Office | 0/TBD | Not started | - |
| 7. Abrechnung | 0/TBD | Not started | - |
| 8. Housekeeping & Reports | 0/TBD | Not started | - |

Später (Milestone v2+): Kontingente, Stornoregeln, MinLOS, E-Rechnung, DATEV, Channel-Manager, Buchungsmaschine, Payment, TSE.
