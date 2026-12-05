# Roadmap: PMS – Property Management System für Hotels & Hostels

## Overview

Milestone v1 (MVP) liefert in zehn Phasen ein mehrhausfähiges, mehrsprachiges (DE/EN) PMS mit Fokus auf Jugendherbergen und Hostels (Gruppen/Schulklassen, Verpflegung), nutzbar auch für Hotels: zuerst das Fundament (Login, Rollen, Filament-Panel, DE/EN, eine eigene Datenbank je Haus, Audit-Log), dann Stammdaten und Inventar (inkl. Nummernkreise), Preise auf Artikelbasis, Reservierungen ohne Überbuchung mit Gästestamm, automatische Gruppen-Zimmerbelegung, Verpflegung mit Küchenliste, Kalender mit Raum-Tagesübersicht, Front Office mit Meldeschein und City-Tax, GoBD-konforme Abrechnung und zuletzt Housekeeping, Reports, DSGVO-Funktionen und die feingranulare Rechteverwaltung. Danach ist der MVP fertig; Kontingente, Stornoregeln, MinLOS, E-Rechnung, DATEV, Channel-Manager, Buchungsmaschine, Payment und TSE folgen später (v2+).

## Phases

**Phase Numbering:**
- Integer phases (1, 2, 3): Planned milestone work
- Decimal phases (2.1, 2.2): Urgent insertions (marked with INSERTED)

Decimal phases appear between their surrounding integers in numeric order.

- [ ] **Phase 1: Fundament** - Auth, Rollen, Filament-Panel, Mehrsprachigkeit DE/EN, Audit-Log, Häuser mit eigener DB, Pest-Basis
- [ ] **Phase 2: Stammdaten & Inventar** - Zimmertypen, Zimmer, Betten/Units, Sperren, Steuersätze, Verpflegungsarten, Gästekategorien, Artikelstamm, Nummernkreise
- [ ] **Phase 3: Preise & Artikel** - Artikelmodell (Preis/Steuersatz/Konto), Ratenpläne, Saisons, Extras, City-Tax-Regel, automatische Preisberechnung
- [ ] **Phase 4: Reservierungen & Gäste** - Gästestamm (per Haus oder firmenweit) mit Blacklist, Reservierung, Verfügbarkeit ohne Überbuchung, Bettzuweisung, Gruppen + Rooming-List
- [ ] **Phase 5: Gruppen-Zimmerbelegung** - Automatische Verteilung von Gruppen/Schulklassen auf Zimmer und Betten, manuell korrigierbar
- [ ] **Phase 6: Verpflegung** - Verpflegung pro Gast/Gruppe und Tag, Allergien/Diäten, Küchenliste
- [ ] **Phase 7: Kalender & Tagesübersicht** - Belegungskalender, An-/Abreiselisten, Tagesübersicht pro Raum
- [ ] **Phase 8: Front Office** - Check-in/out, Meldeschein, City-Tax-Posten, Folio, Night Audit
- [ ] **Phase 9: Abrechnung** - Rechnungen (GoBD), Stornorechnung, Zahlungen, Anzahlungen, PDF
- [ ] **Phase 10: Housekeeping, Reports & Rechte** - Zimmerstatus, Reinigungsliste, Reports, DSGVO, Rechte-Matrix je Rolle (MVP fertig)

## Phase Details

### Phase 1: Fundament
**Goal**: Benutzer können sich anmelden, haben Rollen und Häuser; jedes Haus hat eine eigene Datenbank (eigene Lösung, kein stancl/tenancy); Änderungen werden im Audit-Log protokolliert; Tests laufen sicher gegen `pms_test`; die Oberfläche ist in Deutsch und Englisch nutzbar (Sprache pro Benutzer, D-R10).
**Depends on**: Nothing (first phase)
**Requirements**: TEST-01, I18N-01, I18N-02, AUTH-01, AUTH-02, AUTH-03, AUTH-04, HOUSE-01, HOUSE-02, HOUSE-03, HOUSE-04, HOUSE-05, HOUSE-06, AUDIT-01, AUDIT-02
**Success Criteria** (what must be TRUE):
  1. Ein aktiver Benutzer kann sich unter `/admin` mit E-Mail und Passwort (deutsche Oberfläche) anmelden, ein inaktiver nicht
  2. Die vier Rollen Admin, Rezeption, Housekeeping, Buchhaltung existieren; Admin kann Benutzer mit Rollen und Häusern verwalten; 2FA ist optional und standardmäßig aus
  3. Admin kann ein Haus anlegen; dabei entsteht automatisch dessen Datenbank `<Präfix><id>` mit den Haus-Migrationen
  4. Ein Benutzer mit mehreren Häusern wechselt per Hausumschalter im Menü und sieht nur ihm zugeordnete Häuser
  5. Änderungen an Stammdaten landen mit Benutzer und Zeitpunkt im Audit-Log der Haus-DB; `audit:prune` entfernt Einträge älter als 10 Jahre
  6. `php artisan test` ist grün; Tests laufen nur gegen `pms_test` und `pms_test_house_*`
  7. Ein Benutzer kann im Profil Deutsch oder Englisch wählen; die Oberfläche (inkl. Filament-Texte) wechselt ohne hart codierte Texte; Standard ist Deutsch
**Plans**: TBD

Plans:

*Hinweis Rechte:* Phase 1 kennt nur die vier festen Rollen mit grob codierten Zugriffsregeln (Policies je Rolle). Die feingranulare Rechte-Matrix folgt in Phase 10 (AUTH-05/06), weil erst dann alle Ressourcen und damit alle Permissions existieren; jede Phase benennt ihre Permissions ab Phase 2 nach dem Schema `<ressource>.<aktion>` vor.

### Phase 2: Stammdaten & Inventar
**Goal**: Alle Stammdaten eines Hauses (Zimmertypen, Zimmer, buchbare Units, Steuersätze, Verpflegungsarten, Gästekategorien, Artikel) und die Nummernkreise sind pflegbar; Units sind sperrbar.
**Depends on**: Phase 1
**Requirements**: INV-01, INV-02, INV-03, INV-04, INV-05, MD-01, MD-02, MD-03, MD-04, NUM-01
**Success Criteria** (what must be TRUE):
  1. Zimmertypen und Zimmer lassen sich pro Haus in der Haus-DB anlegen und bearbeiten
  2. Schlafsaal-Betten sind als eigene buchbare Units vorhanden; Schlafsäle können geschlechtsbeschränkt sein
  3. Units können mit Zeitraum und Grund gesperrt werden
  4. Steuersätze, Verpflegungsarten (Frühstück, Lunchpaket, Mittag, Abend, HP, VP), Gästekategorien (Schüler, Lehrer, Begleiter, Erwachsene, Familie) und Artikel sind pro Haus pflegbar (Anzeige DE/EN)
  5. Admin kann Nummernkreise (Präfix, Startwert, Stellen, Geltungsbereich je Haus oder firmenweit) anlegen; zwei parallele Vergaben liefern nie dieselbe Nummer (Test)
**Plans**: TBD
**UI hint**: yes

### Phase 3: Preise & Artikel
**Goal**: Der Gesamtpreis für einen Aufenthalt wird automatisch und nachvollziehbar aus Artikeln, Saisons, Gästekategorien, Gruppenrabatten, Verpflegung und City-Tax berechnet.
**Depends on**: Phase 2
**Requirements**: PRICE-01, PRICE-02, PRICE-03, PRICE-04, PRICE-05, PRICE-06, ACC-01
**Hinweis**: ACC-01 (artikelbasierte Buchhaltung) — **Detailklärung mit Alex vor Phase-Planung nötig** (Artikelarten, Kontenrahmen, Preisbildung je Artikel); prägt das Preismodell dieser Phase.
**Success Criteria** (what must be TRUE):
  1. Übernachtung, Verpflegung, Extras und City-Tax sind Artikel mit Preis, Steuersatz und Konto
  2. Ratenpläne, Saisons und Tagespreise sind pro Zimmertyp pflegbar (Preis pro Bett oder Zimmer); Extras und Altersgruppen/Gästekategorien fließen ein
  3. Der Preisberechnungs-Service liefert für Zeitraum, Gästezahl je Kategorie, Verpflegung und Gruppenrabatt per Test den korrekten Gesamtbetrag in Cent mit Aufschlüsselung je Artikel
  4. Die City-Tax-Regel (Prozent oder Pauschale pro Person/Nacht, Befreiungen) ist je Haus konfigurierbar und im Gesamtpreis enthalten (fachlich ungeprüft)
**Plans**: TBD
**UI hint**: yes

### Phase 4: Reservierungen & Gäste
**Goal**: Reservierungen und Gruppenbuchungen sind möglich, Überbuchung ist ausgeschlossen; Gäste liegen je Haus oder firmenweit im Gästestamm mit Blacklist.
**Depends on**: Phase 3
**Requirements**: RES-01, RES-02, RES-03, RES-04, RES-05, RES-06, RES-07, RES-08, GUEST-01, GUEST-02, NUM-02, NUM-04
**Success Criteria** (what must be TRUE):
  1. Eine Reservierung mit mehreren Units und Gästen kann angelegt, geändert und storniert werden; sie erhält eine Reservierungsnummer aus dem Nummernkreis
  2. Überbuchung einer Unit ist per Test (Transaktion + Lock) ausgeschlossen
  3. Betten in Schlafsälen werden automatisch zugewiesen
  4. Eine Gruppenbuchung mit Teilnehmerliste kann per CSV (Rooming-List) importiert werden
  5. Eine Bestätigungs-E-Mail mit PDF wird erzeugt
  6. Der Gästestamm läuft im Modus `per_house` (Default) oder `shared` (firmenweit); Gäste und Blacklist sind im jeweiligen Modus haus- bzw. hausübergreifend sichtbar; ein Blacklist-Gast löst bei der Reservierung eine Warnung aus (fachlich ungeprüft, DSGVO)
  7. Jeder Gast/jede Firma erhält eine Debitorennummer aus einem Nummernkreis (haus- oder firmenweit je Konfiguration)
**Plans**: TBD
**UI hint**: yes

### Phase 5: Gruppen-Zimmerbelegung
**Goal**: Gruppen und Schulklassen werden automatisch auf Zimmer und Betten verteilt; das Ergebnis ist ein Vorschlag, den die Rezeption manuell korrigieren kann.
**Depends on**: Phase 4
**Requirements**: GRP-01, GRP-02, GRP-03
**Success Criteria** (what must be TRUE):
  1. Zu einer Gruppe mit Teilnehmerliste erzeugt das System einen Verteilungsvorschlag nach Geschlecht und Zimmergrößen; Lehrer/Begleiter werden getrennt von Schülern untergebracht
  2. Zimmerwünsche (z. B. Teilnehmer zusammen/getrennt) werden berücksichtigt, soweit möglich; nicht erfüllbare Wünsche werden angezeigt
  3. Die Rezeption kann den Vorschlag manuell ändern (Teilnehmer verschieben/tauschen) und übernehmen; die Übernahme verletzt nie die Überbuchungsregel (RES-04)
**Plans**: TBD
**UI hint**: yes

### Phase 6: Verpflegung
**Goal**: Verpflegung ist pro Gast/Gruppe und Tag planbar; die Küche erhält pro Tag eine Liste mit Mengen, Allergien und Diäten.
**Depends on**: Phase 4
**Requirements**: MEAL-01, MEAL-02, MEAL-03
**Success Criteria** (what must be TRUE):
  1. Verpflegungsarten (Frühstück, Lunchpaket, Mittag, Abend, HP/VP) sind pro Gast oder Gruppe und Tag zuordenbar; Abrechnung läuft über die Verpflegungsartikel (ACC-01)
  2. Pro Gast sind Allergien/Diäten (vegetarisch, vegan, halal, Allergene) erfassbar
  3. Die Küchenliste pro Tag zeigt je Mahlzeit die Anzahl Portionen sowie Diäten/Allergien und ist druckbar
**Plans**: TBD
**UI hint**: yes

### Phase 7: Kalender & Tagesübersicht
**Goal**: Die Belegung ist je Unit und Tag sichtbar; die Rezeption sieht pro Raum, wer heute wo liegt.
**Depends on**: Phase 5
**Requirements**: CAL-01, CAL-02, CAL-03
**Success Criteria** (what must be TRUE):
  1. Der Belegungskalender zeigt die Belegung je Unit und Tag
  2. An-/Abreiseliste und In-House-Liste zeigen die richtigen Reservierungen
  3. Die Tagesübersicht pro Raum zeigt für ein Datum je Raum/Bett die Gäste, An-/Abreisen und die Belegung
**Plans**: TBD
**UI hint**: yes

### Phase 8: Front Office
**Goal**: Ein Gast kann komplett ein- und ausgecheckt werden, inklusive Meldeschein, City-Tax und Folio.
**Depends on**: Phase 7
**Requirements**: FO-01, FO-02, FO-03, FO-04, FO-05, LEGAL-01
**Success Criteria** (what must be TRUE):
  1. Check-in (mit Ausweiserfassung und Unit-Zuweisung) und Check-out (Folio ausgeglichen) funktionieren
  2. Ein Meldeschein wird erfasst, Gruppen erhalten einen Sammelmeldeschein
  3. City-Tax (Regel aus Phase 3) wird als eigener Folio-Posten gebucht
  4. Mehrere Folios pro Reservierung (Split) sind möglich; Night Audit bucht Übernachtungen und markiert No-Shows
  5. Angebote zeigen Endpreise inkl. MwSt. und City-Tax
**Plans**: TBD
**UI hint**: yes

### Phase 9: Abrechnung
**Goal**: GoBD-konforme Rechnungen mit Storno, Zahlungen und Anzahlungen; Positionen stammen aus Artikeln.
**Depends on**: Phase 8
**Requirements**: BILL-01, BILL-02, BILL-03, BILL-04, BILL-05, ACC-02, NUM-03
**Hinweis**: ACC-02 — **Detailklärung mit Alex vor Phase-Planung nötig** (Konten/Erlöskonten, Steuerschlüssel, Folio-Zuordnung je Artikel). NUM-03: Lücken in Rechnungsnummern sind GoBD-relevant — Behandlung fachlich ungeprüft, vor Planung klären.
**Success Criteria** (what must be TRUE):
  1. Aus einem Folio entsteht eine Rechnung mit Nummer aus dem Nummernkreis, korrekter MwSt. je Artikel und PDF
  2. Eine erstellte Rechnung ist unveränderlich; Korrektur geht nur per Stornorechnung
  3. Zahlungen (auch Teilzahlungen) und Anzahlungen werden erfasst und angerechnet
  4. Gruppen erhalten Sammelrechnung oder Einzelrechnungen
  5. Jede Rechnungsposition trägt Artikel, Steuersatz und Konto; vergebene, aber nicht verwendete Rechnungsnummern werden protokolliert
**Plans**: TBD
**UI hint**: yes

### Phase 10: Housekeeping, Reports & Rechte
**Goal**: Housekeeping-Betrieb, Reports, DSGVO-Funktionen und feingranulare Rechte je Rolle; danach ist der MVP fertig.
**Depends on**: Phase 9
**Requirements**: HK-01, HK-02, HK-03, REP-01, REP-02, REP-03, DSGVO-01, DSGVO-02, DSGVO-03, LEGAL-02, AUTH-05, AUTH-06
**Success Criteria** (what must be TRUE):
  1. Zimmer-/Bettstatus wird gepflegt und bei Check-out automatisch auf „schmutzig“ gesetzt
  2. Die Reinigungstagesliste ist mobil nutzbar
  3. Belegungs- und Umsatzreports sind verfügbar und als CSV/Excel exportierbar
  4. Gästedaten können per DSGVO-Export ausgegeben und gelöscht werden; Ausweisnummern sind verschlüsselt
  5. Admin sieht eine Rechte-Matrix (Permissions je Rolle) und kann Rechte je Rolle ändern; die Änderung wirkt sofort und wird im Audit-Log protokolliert
**Plans**: TBD
**UI hint**: yes

## Progress

**Execution Order:**
Phases execute in numeric order: 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8 → 9 → 10

| Phase | Plans Complete | Status | Completed |
|-------|----------------|--------|-----------|
| 1. Fundament | 0/TBD | In progress | - |
| 2. Stammdaten & Inventar | 0/TBD | Not started | - |
| 3. Preise & Artikel | 0/TBD | Not started | - |
| 4. Reservierungen & Gäste | 0/TBD | Not started | - |
| 5. Gruppen-Zimmerbelegung | 0/TBD | Not started | - |
| 6. Verpflegung | 0/TBD | Not started | - |
| 7. Kalender & Tagesübersicht | 0/TBD | Not started | - |
| 8. Front Office | 0/TBD | Not started | - |
| 9. Abrechnung | 0/TBD | Not started | - |
| 10. Housekeeping, Reports & Rechte | 0/TBD | Not started | - |

Später (Milestone v2+): Kontingente, Stornoregeln, MinLOS, E-Rechnung, DATEV-Export, Channel-Manager, Buchungsmaschine, Payment, TSE.
