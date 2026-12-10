# Roadmap: PMS – Property Management System für Hotels & Hostels

## Overview

Milestone v1 (MVP) liefert in elf Phasen ein mehrhausfähiges, mehrsprachiges (DE/EN) PMS mit Fokus auf Jugendherbergen und Hostels (Gruppen/Schulklassen, Verpflegung), nutzbar auch für Hotels: zuerst das Fundament (Login, Rollen, Filament-Panel, DE/EN, eine eigene Datenbank je Haus, Audit-Log), dann die API- und MCP-Grundlage (das ganze PMS ist per REST-API und MCP steuerbar), Stammdaten und Inventar (inkl. Nummernkreise), Preise auf Artikelbasis, Reservierungen ohne Überbuchung mit Gästestamm, automatische Gruppen-Zimmerbelegung, Verpflegung mit Küchenliste, Kalender mit Raum-Tagesübersicht, Front Office mit Meldeschein und City-Tax, GoBD-konforme Abrechnung und zuletzt Housekeeping, Reports, DSGVO-Funktionen und die feingranulare Rechteverwaltung. Danach ist der MVP fertig; Kontingente, Stornoregeln, MinLOS, E-Rechnung, DATEV, Channel-Manager, Buchungsmaschine, Payment und TSE folgen später (v2+).

## Phases

**Phase Numbering:**

- Integer phases (1, 2, 3): Planned milestone work
- Decimal phases (2.1, 2.2): Urgent insertions (marked with INSERTED)

Decimal phases appear between their surrounding integers in numeric order.

- [x] **Phase 1: Fundament** - Auth, Rollen, Filament-Panel, Mehrsprachigkeit DE/EN, Audit-Log, Häuser mit eigener DB, Pest-Basis (completed 2026-12-07)
- [x] **Phase 2: API & MCP-Grundlage** - Sanctum-Token, REST-API `/api/v1`, OpenAPI-Doku, MCP-Server, Audit und Rate-Limit für API/MCP
- [x] **Phase 3: Stammdaten & Inventar** - Zimmertypen, Zimmer, Betten/Units, Sperren, Steuersätze, Verpflegungsarten, Gästekategorien, Artikelstamm, Nummernkreise (completed 2026-12-10)
- [x] **Phase 03.1: Übersetzungen pflegbar (INSERTED)** - Oberflächentexte aus Tabelle, Seite Übersetzungen, Sprachen anlegbar, Recht translations.manage, REST/MCP (completed 2026-12-10)
- [ ] **Phase 4: Preise & Artikel** - Artikelmodell (Preis/Steuersatz/Konto), Ratenpläne, Saisons, Extras, City-Tax-Regel, automatische Preisberechnung
- [ ] **Phase 5: Reservierungen & Gäste** - Gästestamm (per Haus oder firmenweit) mit Blacklist, Reservierung, Verfügbarkeit ohne Überbuchung, Bettzuweisung, Gruppen + Rooming-List
- [ ] **Phase 6: Gruppen-Zimmerbelegung** - Automatische Verteilung von Gruppen/Schulklassen auf Zimmer und Betten, manuell korrigierbar
- [ ] **Phase 7: Verpflegung** - Verpflegung pro Gast/Gruppe und Tag, Allergien/Diäten, Küchenliste
- [ ] **Phase 8: Kalender & Tagesübersicht** - Belegungskalender, An-/Abreiselisten, Tagesübersicht pro Raum
- [ ] **Phase 9: Front Office** - Check-in/out, Meldeschein, City-Tax-Posten, Folio, Night Audit
- [ ] **Phase 10: Abrechnung** - Rechnungen (GoBD), Stornorechnung, Zahlungen, Anzahlungen, PDF
- [ ] **Phase 11: Housekeeping, Reports & Rechte** - Zimmerstatus, Reinigungsliste, Reports, DSGVO, Rechte-Matrix je Rolle (MVP fertig)

## Cross-cutting (gilt ab Phase 3)

Jede Phase ab Phase 3 hat ein Success Criterion: **Die Funktionen dieser Phase sind per REST-API (`/api/v1`) und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und per Test abgesichert** (D-R14). Die Fachlogik liegt dafür in Actions/Services (`app/Actions/…`), die Filament, REST-API und MCP gemeinsam aufrufen.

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
  7. Fachlogik liegt in Action-/Service-Klassen (`app/Actions/…`); Filament-Resources und Livewire enthalten keine Fachlogik und rufen nur diese Actions auf (Basis für API/MCP, D-R14)
  8. Ein Benutzer kann im Profil Deutsch oder Englisch wählen; die Oberfläche (inkl. Filament-Texte) wechselt ohne hart codierte Texte; Standard ist Deutsch

**Plans**: 20 plans (11 waves; Gwen-Pläne nie parallel)

Plans:

- [x] 01-01-PLAN.md — Wave 0 Test-Sicherheit (Cleanup, Guard, auto_provision) + HouseDatabase create/connect (T00, T04, T05)
- [x] 01-02-PLAN.md — house_user-Pivot + Relationen User↔House (T03a–c, Gwen)
- [x] 01-03-PLAN.md — audits-Migrationen Haus-DB + zentral (T15a, T15b, Gwen)
- [x] 01-04-PLAN.md — Filament-Panel /admin, deutscher Login, is_active/locale, Theme (T10, T10b)
- [x] 01-05-PLAN.md — house:migrate + ProvisionHouseDatabase + HouseObserver (T06, T07)
- [x] 01-06-PLAN.md — UserFactory-States, lang/{de,en}/pms.php + Parity, Role::label() (T10a, T10d, T09a, Gwen)
- [x] 01-07-PLAN.md — Sprache pro Benutzer (SetLocale, Profil), Titel (T10e, T10f)
- [x] 01-08-PLAN.md — Audit-Modell + Trait Auditable, House/User zentral auditiert (T15, T15c)
- [x] 01-09-PLAN.md — SetCurrentHouse + AccessibleHouses, Hauswechsel POST (T08, T11)
- [x] 01-10-PLAN.md — Übersetzungen dashboard/switcher/errors + validation.php (T11a, T10g, T10i, Gwen)
- [x] 01-11-PLAN.md — Hausumschalter-UI, Dashboard, Fehlerseiten (T11b, T11c, T10h)
- [x] 01-12-PLAN.md — audit:prune + Scheduler (T16, T16a, Gwen)
- [x] 01-13-PLAN.md — Haus-Actions + Häuser-Übersetzungen (T12, T12a, T12b)
- [x] 01-14-PLAN.md — Optionale 2FA (T14)
- [x] 01-15-PLAN.md — Häuser-Resource + Tabelle (T12c, T12d)
- [x] 01-16-PLAN.md — Benutzer-Actions + Benutzer-Übersetzungen (T13, T13a, T13b)
- [x] 01-17-PLAN.md — Benutzer-Resource + Tabelle (T13c, T13d, T13e)
- [x] 01-18-PLAN.md — Abnahmetest, Deployment, visuelle Abnahme (T99, Checkpoint)
- [x] 01-19-PLAN.md — Filament-Overrides Login/Benutzermenü/Passwort + UI-SPEC-Keys (T10c, Wave 3)
- [x] 01-20-PLAN.md — 2FA-Texte de/en (T14b, Wave 8)

*Hinweis Rechte (durch Phase 01.1 erledigt):* Phase 1 kennt nur die vier festen Rollen mit grob codierten Zugriffsregeln (Policies je Rolle). Die feingranulare Rechte-Matrix folgt in Phase 11 (AUTH-05/06), weil erst dann alle Ressourcen und damit alle Permissions existieren; jede Phase benennt ihre Permissions ab Phase 3 nach dem Schema `<ressource>.<aktion>` vor.

### Phase 01.1: Rollen und Rechte (INSERTED)

**Goal:** Rollen sind selbst anlegbare Rechte-Vorlagen; je Benutzer und Haus lassen sich einzelne Rechte zusätzlich erlauben oder entziehen; das Vergeben von Rechten ist selbst ein delegierbares Recht (D-R18). Ersetzt AUTH-05/06 aus Phase 11.
**Requirements**: AUTH-05, AUTH-06 (neu gefasst in der Discuss-Phase)
**Depends on:** Phase 1
**Plans:** 14/14 plans complete
**Entscheidungen:** D-01 bis D-24 (`01.1-CONTEXT.md`)

Plans:

- [x] 01.1-01-PLAN.md — Test-Guard, Admin-Prüfskript, Schema, additive Live-Migration (Wave 1)
- [x] 01.1-02-PLAN.md — Modell, Katalog, Resolver (D-22, D-23) (Wave 2)
- [x] 01.1-03-PLAN.md — Startrollen und Datenübernahme (live, Migration 100004) (Wave 3)
- [x] 01.1-04-PLAN.md — Admin-Flag: Schutzregeln und Schreibwege (Wave 4)
- [x] 01.1-05-PLAN.md — Admin-Prüfungen und Oberfläche auf is_admin (D-24) (Wave 5)
- [x] 01.1-06-PLAN.md — Benutzerverwaltung ohne globale Rollen (Wave 6)
- [x] 01.1-07-PLAN.md — Enum und HasRoles entfernen (Wave 7)
- [x] 01.1-08-PLAN.md — Hausentzug, Dashboard-Hinweis (Wave 8)
- [x] 01.1-09-PLAN.md — Actions für Rollen-Vorlagen (Wave 9)
- [x] 01.1-10-PLAN.md — Delegations-Actions (Wave 10)
- [x] 01.1-11-PLAN.md — Rollen-Oberfläche und Rechte-Matrix (Wave 11)
- [x] 01.1-12-PLAN.md — Benutzerrechte-Oberfläche (Wave 12)
- [x] 01.1-13-PLAN.md — Abnahme und Freigabe Spatie-Abbau (zwei Checkpoints) (Wave 13)
- [x] 01.1-14-PLAN.md — Spatie-Abbau und Doku (Wave 14)

**Cross-cutting constraints:**

- Jede Änderung steht mit handelndem Benutzer im zentralen Audit-Log

### Phase 2: API & MCP-Grundlage

**Goal**: Das PMS lässt sich über eine versionierte REST-API und einen MCP-Server steuern; Zugriff nur mit Token, mit den Rechten der Rolle des Benutzers; alle Phase-1-Funktionen (Häuser, Benutzer, Hauswahl) sind darüber nutzbar.
**Depends on**: Phase 01.1
**Übertrag aus 01.1 (01.1 D-07)**: Ohne Leserecht liefert die API 403; Prüfung über `EffectivePermissions`, Delegation über `DelegationRules` (mit Test)
**Requirements**: API-01, API-02, API-03, API-04, API-05, API-06, MCP-01, MCP-02, MCP-03
**Success Criteria** (what must be TRUE):

  1. Admin kann API-Tokens je Benutzer erstellen und widerrufen; ein Token trägt genau die Rechte der Rollen seines Benutzers; ein widerrufener oder fehlender Token führt zu 401
  2. Unter `/api/v1` sind Häuser, Benutzer und Hauswahl nutzbar; das Haus wird per Header `X-House-Id` gewählt (gleiche Zugehörigkeitsprüfung wie `SetCurrentHouse`, Admins sehen alle Häuser, D-R8); ein unzulässiges Haus ergibt 403
  3. Fehler kommen in einem einheitlichen JSON-Format; die API ist versioniert; die OpenAPI-Dokumentation ist abrufbar und passt zu den Endpunkten
  4. Der MCP-Server (`laravel/mcp`) bietet Tools für Häuser, Benutzer und Hauswahl, die dieselben Actions aufrufen wie Filament und REST-API, mit denselben Rechten
  5. API- und MCP-Zugriffe (Benutzer, Token, Aktion) stehen im Audit-Log; ein Rate-Limit begrenzt Aufrufe pro Token (Test: Überschreitung ergibt 429)

**Plans:** 9/9 plans executed

Plans:

- [x] 02-01-PLAN.md — Admin-Prüfungen in Actions, Leselogik aus Filament (Wave 1)
- [x] 02-02-PLAN.md — Pakete, geschützte Doku, Sanctum, Live-Migration (Wave 2)
- [x] 02-03-PLAN.md — Token-Actions und Token-Seite (Wave 3)
- [x] 02-04-PLAN.md — API-Gerüst: HTTPS-Schranke, Fehlerformat, Hauswahl, Audit, Limit (Wave 4)
- [x] 02-05-PLAN.md — Häuser- und Benutzer-Endpunkte (Wave 5)
- [x] 02-06-PLAN.md — Rollen- und Rechte-Endpunkte (Wave 6)
- [x] 02-07-PLAN.md — MCP-Server, Basis-Tool, Haus- und Benutzer-Tools (Wave 7)
- [x] 02-08-PLAN.md — Rechte-Tools, Paritätstest, Konvention (Wave 8)
- [x] 02-09-PLAN.md — OpenAPI-Doku und Abnahme (Wave 9)

### Phase 3: Stammdaten & Inventar

**Goal**: Alle Stammdaten eines Hauses (Zimmertypen, Zimmer, buchbare Units, Steuersätze, Verpflegungsarten, Gästekategorien, Artikel) und die Nummernkreise sind pflegbar; Units sind sperrbar.
**Depends on**: Phase 2
**Requirements**: INV-01, INV-02, INV-03, INV-04, INV-05, MD-01, MD-02, MD-03, MD-04, NUM-01
**Success Criteria** (what must be TRUE):

  1. Zimmertypen und Zimmer lassen sich pro Haus in der Haus-DB anlegen und bearbeiten
  2. Schlafsaal-Betten sind als eigene buchbare Units vorhanden; Schlafsäle können geschlechtsbeschränkt sein
  3. Units können mit Zeitraum und Grund gesperrt werden
  4. Steuersätze, Verpflegungsarten (Frühstück, Lunchpaket, Mittag, Abend, HP, VP), Gästekategorien (Schüler, Lehrer, Begleiter, Erwachsene, Familie) und Artikel sind pro Haus pflegbar (Anzeige DE/EN)
  5. Admin kann Nummernkreise (Präfix, Startwert, Stellen, Geltungsbereich je Haus oder firmenweit) anlegen; zwei parallele Vergaben liefern nie dieselbe Nummer (Test)
  6. Die Funktionen dieser Phase sind per REST-API und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und getestet (D-R14)

**Plans**: 13 plans (Wellen 1-13, nacheinander)

Plans:
- [x] 03-01-PLAN.md — Rechte und Startrollen (live)
- [x] 03-02-PLAN.md — Haus-Schema mit Vorbelegungen, house:migrate (live)
- [x] 03-03-PLAN.md — Haus-Muster (Hausbindung) und Ausstattung in der Oberfläche
- [x] 03-04-PLAN.md — Ausstattung per REST und MCP, Admin-Prüfung
- [x] 03-05-PLAN.md — Zimmertypen, Zimmer, Units
- [x] 03-06-PLAN.md — Inventar per REST und MCP
- [x] 03-07-PLAN.md — Sperren
- [x] 03-08-PLAN.md — Steuersätze und Gästekategorien
- [x] 03-09-PLAN.md — Verpflegungsarten
- [x] 03-10-PLAN.md — Artikelgruppen und Artikel
- [x] 03-11-PLAN.md — Nummernkreise: Vergabe und Concurrency-Suite (live)
- [x] 03-12-PLAN.md — Nummernkreise: Verwaltung, REST, MCP
- [x] 03-13-PLAN.md — Gesamtprüfung und Abnahme
**UI hint**: yes

### Phase 03.1: Übersetzungen pflegbar (INSERTED)

**Goal**: Alle Oberflächentexte liegen in einer Tabelle und sind über eine Seite "Übersetzungen" pflegbar; neue Sprachen lassen sich ohne Programmierung anlegen.

**Entscheidungen Alex (10.12.2026):**
- **D-01:** Nur Oberflächentexte (lang-Dateien inkl. Filament-Overrides); Stammdaten-Namen (`name_de`/`name_en`) bleiben in ihren Formularen
- **D-02:** Neue Sprachen in der Oberfläche anlegbar; fehlende Texte fallen auf Deutsch zurück
- **D-03:** Eigenes Recht "Übersetzungen pflegen", an Rollen vergebbar
- Vorschlag Claude (in Discuss bestätigen): Dateien bleiben Ausgangsstand, Tabelle überschreibt; neue Schlüssel späterer Phasen kommen automatisch dazu; Suche, Filter "fehlt", Bearbeiten in der Liste; Änderungen im Audit-Log
**Requirements**: I18N-03, I18N-04, I18N-05
**Depends on:** Phase 3
**Plans:** 5/5 plans complete

Plans:
- [x] 03.1-01-PLAN.md — Tabellen languages/translations, Live-Migration mit Dump
- [x] 03.1-02-PLAN.md — Loader-Dekorator: DB überschreibt Datei, Cache, Ausfall-Fallback
- [x] 03.1-03-PLAN.md — Recht translations.manage (global), Katalog, Actions Übersetzungen/Sprachen
- [x] 03.1-04-PLAN.md — Sprachwahl dynamisch, Sprachen-Verwaltung, Seite "Übersetzungen"
- [x] 03.1-05-PLAN.md — REST/MCP + Parität, Gesamtprüfung, Abnahme Alex

### Phase 4: Preise & Artikel

**Goal**: Der Gesamtpreis für einen Aufenthalt wird automatisch und nachvollziehbar aus Artikeln, Saisons, Gästekategorien, Gruppenrabatten, Verpflegung und City-Tax berechnet.
**Depends on**: Phase 3
**Requirements**: PRICE-01, PRICE-02, PRICE-03, PRICE-04, PRICE-05, PRICE-06, ACC-01
**Hinweis**: ACC-01 (artikelbasierte Buchhaltung) — **Detailklärung mit Alex vor Phase-Planung nötig** (Artikelarten, Kontenrahmen, Preisbildung je Artikel); prägt das Preismodell dieser Phase.
**Success Criteria** (what must be TRUE):

  1. Übernachtung, Verpflegung, Extras und City-Tax sind Artikel mit Preis, Steuersatz und Konto
  2. Ratenpläne, Saisons und Tagespreise sind pro Zimmertyp pflegbar (Preis pro Bett oder Zimmer); Extras und Altersgruppen/Gästekategorien fließen ein
  3. Der Preisberechnungs-Service liefert für Zeitraum, Gästezahl je Kategorie, Verpflegung und Gruppenrabatt per Test den korrekten Gesamtbetrag in Cent mit Aufschlüsselung je Artikel
  4. Die City-Tax-Regel (Prozent oder Pauschale pro Person/Nacht, Befreiungen) ist je Haus konfigurierbar und im Gesamtpreis enthalten (fachlich ungeprüft)
  5. Die Funktionen dieser Phase sind per REST-API und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und getestet (D-R14)

**Plans**: TBD
**UI hint**: yes

### Phase 5: Reservierungen & Gäste

**Goal**: Reservierungen und Gruppenbuchungen sind möglich, Überbuchung ist ausgeschlossen; Gäste liegen je Haus oder firmenweit im Gästestamm mit Blacklist.
**Depends on**: Phase 4
**Requirements**: RES-01, RES-02, RES-03, RES-04, RES-05, RES-06, RES-07, RES-08, GUEST-01, GUEST-02, NUM-02, NUM-04
**Success Criteria** (what must be TRUE):

  1. Eine Reservierung mit mehreren Units und Gästen kann angelegt, geändert und storniert werden; sie erhält eine Reservierungsnummer aus dem Nummernkreis
  2. Überbuchung einer Unit ist per Test (Transaktion + Lock) ausgeschlossen
  3. Betten in Schlafsälen werden automatisch zugewiesen
  4. Eine Gruppenbuchung mit Teilnehmerliste kann per CSV (Rooming-List) importiert werden
  5. Eine Bestätigungs-E-Mail mit PDF wird erzeugt
  6. Der Gästestamm läuft im Modus `per_house` (Default) oder `shared` (firmenweit); Gäste und Blacklist sind im jeweiligen Modus haus- bzw. hausübergreifend sichtbar; ein Blacklist-Gast löst bei der Reservierung eine Warnung aus (fachlich ungeprüft, DSGVO)
  7. Jeder Gast/jede Firma erhält eine Debitorennummer aus einem Nummernkreis (haus- oder firmenweit je Konfiguration)
  8. Die Funktionen dieser Phase sind per REST-API und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und getestet (D-R14)

**Plans**: TBD
**UI hint**: yes

### Phase 6: Gruppen-Zimmerbelegung

**Goal**: Gruppen und Schulklassen werden automatisch auf Zimmer und Betten verteilt; das Ergebnis ist ein Vorschlag, den die Rezeption manuell korrigieren kann.
**Depends on**: Phase 5
**Requirements**: GRP-01, GRP-02, GRP-03
**Success Criteria** (what must be TRUE):

  1. Zu einer Gruppe mit Teilnehmerliste erzeugt das System einen Verteilungsvorschlag nach Geschlecht und Zimmergrößen; Lehrer/Begleiter werden getrennt von Schülern untergebracht
  2. Zimmerwünsche (z. B. Teilnehmer zusammen/getrennt) werden berücksichtigt, soweit möglich; nicht erfüllbare Wünsche werden angezeigt
  3. Die Rezeption kann den Vorschlag manuell ändern (Teilnehmer verschieben/tauschen) und übernehmen; die Übernahme verletzt nie die Überbuchungsregel (RES-04)
  4. Die Funktionen dieser Phase sind per REST-API und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und getestet (D-R14)

**Plans**: TBD
**UI hint**: yes

### Phase 7: Verpflegung

**Goal**: Verpflegung ist pro Gast/Gruppe und Tag planbar; die Küche erhält pro Tag eine Liste mit Mengen, Allergien und Diäten.
**Depends on**: Phase 5
**Requirements**: MEAL-01, MEAL-02, MEAL-03
**Success Criteria** (what must be TRUE):

  1. Verpflegungsarten (Frühstück, Lunchpaket, Mittag, Abend, HP/VP) sind pro Gast oder Gruppe und Tag zuordenbar; Abrechnung läuft über die Verpflegungsartikel (ACC-01)
  2. Pro Gast sind Allergien/Diäten (vegetarisch, vegan, halal, Allergene) erfassbar
  3. Die Küchenliste pro Tag zeigt je Mahlzeit die Anzahl Portionen sowie Diäten/Allergien und ist druckbar
  4. Die Funktionen dieser Phase sind per REST-API und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und getestet (D-R14)

**Plans**: TBD
**UI hint**: yes

### Phase 8: Kalender & Tagesübersicht

**Goal**: Die Belegung ist je Unit und Tag sichtbar; die Rezeption sieht pro Raum, wer heute wo liegt.
**Depends on**: Phase 6
**Requirements**: CAL-01, CAL-02, CAL-03
**Success Criteria** (what must be TRUE):

  1. Der Belegungskalender zeigt die Belegung je Unit und Tag
  2. An-/Abreiseliste und In-House-Liste zeigen die richtigen Reservierungen
  3. Die Tagesübersicht pro Raum zeigt für ein Datum je Raum/Bett die Gäste, An-/Abreisen und die Belegung
  4. Die Funktionen dieser Phase sind per REST-API und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und getestet (D-R14)

**Plans**: TBD
**UI hint**: yes

### Phase 9: Front Office

**Goal**: Ein Gast kann komplett ein- und ausgecheckt werden, inklusive Meldeschein, City-Tax und Folio.
**Depends on**: Phase 8
**Requirements**: FO-01, FO-02, FO-03, FO-04, FO-05, LEGAL-01
**Success Criteria** (what must be TRUE):

  1. Check-in (mit Ausweiserfassung und Unit-Zuweisung) und Check-out (Folio ausgeglichen) funktionieren
  2. Ein Meldeschein wird erfasst, Gruppen erhalten einen Sammelmeldeschein
  3. City-Tax (Regel aus Phase 4) wird als eigener Folio-Posten gebucht
  4. Mehrere Folios pro Reservierung (Split) sind möglich; Night Audit bucht Übernachtungen und markiert No-Shows
  5. Angebote zeigen Endpreise inkl. MwSt. und City-Tax
  6. Die Funktionen dieser Phase sind per REST-API und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und getestet (D-R14)

**Plans**: TBD
**UI hint**: yes

### Phase 10: Abrechnung

**Goal**: GoBD-konforme Rechnungen mit Storno, Zahlungen und Anzahlungen; Positionen stammen aus Artikeln.
**Depends on**: Phase 9
**Requirements**: BILL-01, BILL-02, BILL-03, BILL-04, BILL-05, ACC-02, NUM-03
**Hinweis**: ACC-02 — **Detailklärung mit Alex vor Phase-Planung nötig** (Konten/Erlöskonten, Steuerschlüssel, Folio-Zuordnung je Artikel). NUM-03: Lücken in Rechnungsnummern sind GoBD-relevant — Behandlung fachlich ungeprüft, vor Planung klären.
**Hinweis D-24**: Steuerwerte sind bis hier frei korrigierbar. Phase 10 muss `TaxRateValueRules::isUsed` gegen Rechnungen prüfen lassen (Sperre ab Verwendung).
**Success Criteria** (what must be TRUE):

  1. Aus einem Folio entsteht eine Rechnung mit Nummer aus dem Nummernkreis, korrekter MwSt. je Artikel und PDF
  2. Eine erstellte Rechnung ist unveränderlich; Korrektur geht nur per Stornorechnung
  3. Zahlungen (auch Teilzahlungen) und Anzahlungen werden erfasst und angerechnet
  4. Gruppen erhalten Sammelrechnung oder Einzelrechnungen
  5. Jede Rechnungsposition trägt Artikel, Steuersatz und Konto; vergebene, aber nicht verwendete Rechnungsnummern werden protokolliert
  6. Die Funktionen dieser Phase sind per REST-API und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und getestet (D-R14)

**Plans**: TBD
**UI hint**: yes

### Phase 11: Housekeeping, Reports & Rechte

**Goal**: Housekeeping-Betrieb, Reports, DSGVO-Funktionen und feingranulare Rechte je Rolle; danach ist der MVP fertig.
**Depends on**: Phase 10
**Requirements**: HK-01, HK-02, HK-03, REP-01, REP-02, REP-03, DSGVO-01, DSGVO-02, DSGVO-03, LEGAL-02
**Success Criteria** (what must be TRUE):

  1. Zimmer-/Bettstatus wird gepflegt und bei Check-out automatisch auf „schmutzig“ gesetzt
  2. Die Reinigungstagesliste ist mobil nutzbar
  3. Belegungs- und Umsatzreports sind verfügbar und als CSV/Excel exportierbar
  4. Gästedaten können per DSGVO-Export ausgegeben und gelöscht werden; Ausweisnummern sind verschlüsselt
  5. Admin sieht eine Rechte-Matrix (Permissions je Rolle) und kann Rechte je Rolle ändern; die Änderung wirkt sofort und wird im Audit-Log protokolliert *(durch Phase 01.1 erledigt)*
  6. Die Funktionen dieser Phase sind per REST-API und MCP-Tool nutzbar, mit denselben Rechten wie in der Oberfläche, und getestet (D-R14)

**Plans**: TBD
**UI hint**: yes

## Progress

**Execution Order:**
Phases execute in numeric order: 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8 → 9 → 10 → 11

| Phase | Plans Complete | Status | Completed |
|-------|----------------|--------|-----------|
| 1. Fundament | 20/20 | Complete    | 2026-12-07 |
| 2. API & MCP-Grundlage | 9/9 | Complete | 2026-12-08 |
| 3. Stammdaten & Inventar | 13/13 | Complete   | 2026-12-10 |
| 03.1 Übersetzungen pflegbar | 5/5 | Complete | 2026-12-10 |
| 4. Preise & Artikel | 0/TBD | Not started | - |
| 5. Reservierungen & Gäste | 0/TBD | Not started | - |
| 6. Gruppen-Zimmerbelegung | 0/TBD | Not started | - |
| 7. Verpflegung | 0/TBD | Not started | - |
| 8. Kalender & Tagesübersicht | 0/TBD | Not started | - |
| 9. Front Office | 0/TBD | Not started | - |
| 10. Abrechnung | 0/TBD | Not started | - |
| 11. Housekeeping, Reports & Rechte | 0/TBD | Not started | - |

Später (Milestone v2+): Kontingente, Stornoregeln, MinLOS, E-Rechnung, DATEV-Export, Channel-Manager, Buchungsmaschine, Payment, TSE.

### Phase 12: KI-Assistent im Frontend

**Goal:** Angemeldete Benutzer bedienen das PMS im Frontend per Chat; der Assistent nutzt die MCP-Werkzeuge mit den Rechten des Benutzers.

**Vorgaben (Vorschlag 08.12.2026, in der Discuss-Phase bestätigen):** Anbieter austauschbar (Start: Qwen3.5-9B auf der PS4); je Seite nur passende Werkzeuge; jede Änderung vor Ausführung bestätigen.

**Vortest 08.12.2026:** 25 Werkzeuge (~3.000 Token), 10 deutsche Befehle, erster Werkzeugaufruf 10/10 richtig, 3–5 s (erster Aufruf 23 s). Wahrheitswerte kamen als Text ("True"). Nicht getestet: Mehrschritt-Abläufe, Ausführung, parallele Nutzer.
**Requirements**: TBD
**Depends on:** Phase 11
**Plans:** 0 plans

Plans:
- [ ] TBD (run /gsd-plan-phase 12 to break down)
