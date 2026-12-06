# 01 – Reservierungen, Belegung, Kalender, Zimmer & Zimmerverteilung (RES)

Analyse des Alt-PMS (nur gelesen, nichts ausgeführt). Quelle: `/home/pi/pms-legacy`. Stand: 06.12.2026.
Arbeitsstand: Datei wird abschnittsweise ergänzt (siehe Abschnitt "Nicht im Detail analysiert" am Ende).

## 1. Überblick

Der Bereich ist das Herz des Alt-PMS. Eine **Reservierung** (`s_reser`) besteht aus 1..n **Pfaden** (`s_reser_p`, "Teilreservierungen" mit eigener Anreise/Abreise/Personenzahl), je Pfad Zimmerbuchungen (`s_reser_rb`), Tagessätzen der Belegung (`s_reser_d`, je Nacht), Verpflegung (`s_reser_bo`), Aktivitäten (`s_reser_a`), Konferenzraum-Belegung (`s_reser_cr`), Teilnehmern (`s_reser_pa`), Terminen (`s_dates`) und Events (`s_reser_event`). Die **Verfügbarkeit** wird nicht aus Reservierungen "on the fly" berechnet, sondern aus der Tagestabelle `s_reser_d` (inkl. **Kontingente/Allotments**, die dort als Zeilen mit `QUOTA='0'` stehen). Die **Zimmerverteilung** erfolgt (a) manuell im Zimmergitter / per Drag&Drop im Belegungsplan, (b) automatisch durch die Engine `CRoomres` (Vorlagen `s_roompa`), (c) optimiert durch einen OR-Tools-Solver (Python-Flask-Service) inkl. Reparatur, Schlafsaal-Bettvergabe und nächtlichem Lauf.

Besonderheit: Fast alles ist **konfigurationsgetrieben** über generische Tabellen `c_code` / `c_label` / `c_check` (Reservierungstypen `regcode`, Zimmertypen `rtype`, Gästecodes, Menüs, Validierungen als PHP-Ausdrücke) und über Firmenschalter (`s_firm`, `c_genera`). Die Oberfläche ist ein serverseitiger Formular-Zustand (Reservierungsobjekt im Session-Pool `CResManager`, Setter pro Feld) – kein sauberes Domänenmodell.

### Beteiligte Dateien
- Controller: `controllers/s_reser.php` (4061 Z.), `CCalendarController.php` (5653 Z.), `a_calendar.php`/`a_dayview.php` (Tab-Wrapper, praktisch identisch), `a_dates.php` (Fristenliste), `a_rooms.php`, `reservations.php`, `s_reser_event.php`, `s_quota.php`, `s_room.php`, `s_croom.php`, `s_closed.php`, `s_days.php`, `s_dates.php`, `s_inquiry.php`, `m_quickres.php`, `m_room.php`, `m_rstatus.php`, `m_optimize.php`, `RoomAllocationController.php`, `w_move.php`, `w_rbresy.php` (Einmal-Migration), `roommatik.php` (Kiosk-API), `s_move.php` (Journalbuchung, gehört fachlich zur Abrechnung).
- Modelle: `models/mod_reservation.php` (10 800 Z., Setter-Modell), `mod_f_rb.php` (Cf_rb: Regelwerk Pfade/Termine/Status/Abrechnung, 9 900 Z.), `mod_roomres.php` (CRoomres: Auto-Zimmerverteilung, ~6 800 Z.), `mod_rooms.php` (CRooms: Zimmergitter in der Reservierung, Verschieben), `mod_calendar.php` (CCalendar: Belegungsplan-Gitter), `mod_f_freebeds.php` (Cf_freebeds: freie Betten/Zimmer je Typ), `mod_f_quota.php` (Cf_quota), `mod_quotasmanager.php`, `mod_resmanager.php`, `mod_reservation_type.php`, `mod_reservation_core_data/path/participant/event.php`, `mod_room_booking.php`, `mod_room.php`, `mod_rtype.php`, `mod_housekeeping.php` (nur gestreift, Bereich Housekeeping).
- Lib: `lib/roomAllocation/*` (Szenario-Lader, Solver-Client, Dorm-Bettvergabe, Nightly-Run), `lib/schedule/*` (Events/Programm-Berichte), `lib/kiosk/*` (Roommatik).
- Solver: `docker/or-tools-flask/` (Python/OR-Tools CP-SAT, Flask).
- Tabellen: `s_reser`, `s_reser_p`, `s_reser_rb`, `s_reser_d`, `s_reser_bo`, `s_reser_a`, `s_reser_cr`, `s_reser_pa`, `s_reser_pr`, `s_reser_event`, `s_reserlog`, `s_dates`, `s_room`, `s_croom(_p/_s)`, `s_roompa`, `s_closed`, `s_days`, `s_rstatus`, `s_inquiry`, `s_quota`, `s_quota_d`, `s_unit`, `w_quickres` (Temp), `c_code`(regcode, rtype, st_conf, cxl, guestcode …), `c_label`, `c_check`.
- Doku im Alt-Repo: `docs/reservation-paths.md`, `room-allocation.md`, `dorm-bed-assignment*.md`, `quota-allotments.md`, `docs/test-coverage/*.md` (enthalten ausführliche Listen "Behaviour that looks wrong" je Klasse – Quelle für Abschnitt 5).

## 2. Funktionskatalog

Rollen/Rechte: im Alt-PMS gibt es Benutzerrechte `RIGHTS01…` (z. B. `rights01` steuert Bearbeitbarkeit im Belegungsplan), `NODRAGDROP` je Benutzer, Menürechte pro Formular, Sicherheitsstufen (Level 99 = Admin/Migration). Setting `reseredit` steuert, ob aus Listen/Kalender direkt Reservierungen editiert werden dürfen. Konkrete Matrix wird hier nicht jedes Mal wiederholt; "Rez." = normaler Benutzer mit Menürecht.

### 2.1 Reservierung (s_reser)

**F-RES-001 Reservierungsliste/Browse** – Zweck: alle Reservierungen der Firma blättern, sortieren (`REG` Standard, `order`), nach Reservierungstyp-Gruppe filtern (`option` = erstes Zeichen des `regcode`), zusätzlich `browsefilter` (Base64 "FELD|WERT"). Seitengröße 120 (1280 bei Filter). Grid-Spalten: regcode, billed, reg, match1, arrival, departure, guest_r, guest_g, count, path, st_rbbed, st_rbrtype, match2/3, name2/3, zip_city, guestcode, user, cdate, wdate. Quelle: `s_reser.php:46`, `goToReservationAction:1245` (Suche je Feld: 10=REG, 20=MATCH1, 30=ARRIVAL, 40=DEPARTURE, 50=GUEST_R, 60=GUEST_G, 70=MATCH2, 80=MATCH3, 'ident').

**F-RES-002 Neue Reservierung anlegen** – `addAction:1335`, `startReservationAction:1763`, `addReservationAction:1894`. Neue `IDENT` (char 17) und `REG` (10, aus Nummernkreis `c_number`), Reservierungsobjekt im Modus `add` im Session-Pool. Pflicht laut Skript-Doku: Anreise, Abreise, Gast. Kopieren: `copyReservation:3390` (auch firmenübergreifend `newOrg/newFirm`).

**F-RES-003 Reservierung bearbeiten/speichern** – Ablauf `saveAction:1477`: (1) Objekt aus Pool im Modus edit; (2) `syncDiningRoomActivities`; (3) `CAssdbuttons::checkAll()` (Validierungsregeln aus `c_check`, Fehler blockieren, Warnungen erscheinen mit Anzeigedauer aus Setting `warning`); (4) `performCustomChecks` (Feld-Prüfungen `c_check`) und `performStrictCheck` (Übernachtungen/Anreisen der Reservierung müssen mit den Rechnungspositionen übereinstimmen, wenn `ASSDPOS_ST='0'` und `STORE='Y'` und `ST_INVOICE='Y'`); (5) "Pickup"-Abgleich (`s_pickup`, Tagesabschluss-Differenz) vor/nach dem Speichern (`writePickup … 'U'`); (6) Transaktion, schreibt ALLE Tabellen neu: `s_reser`, `s_reser_p`, `s_reser_pr`, `s_reser_d`, `s_reser_a`, `s_reser_rb`, `s_reser_bo`, `s_jhead`, `s_journal`, `s_dates`, `s_reser_cr`, optional Events; (7) nach Commit `write_guest_st` (Gästestatistik), Pool leeren, `reserLog` (Änderungsprotokoll `s_reserlog` mit PREVIOUS/CURRENT als JSON). Memo bekommt Zeitstempel/Benutzer, wenn das Memofeld gesperrt ist (`memoTimestamp`). Langzeitgäste (Org `LHA`) bekommen 180 s Zeitlimit. Wichtige Besonderheit: Änderungen leben bis zum Speichern nur im Session-Objekt; Verwerfen = `clearObjectAction`/`resUndo`.

**F-RES-004 Reservierung löschen** – `deleteAction:1951`: Recht über Button `cmddelete` (Label disabled = nicht erlaubt, Meldung msgbox05). Löscht HART alle Kindzeilen (rb, d, p, pa, pr, bo, cr, a, dates, events) sowie OFFENE Rechnungsköpfe/-posten (`deleteOpenPerReservation`) und Gästestatistik (`s_guest_st`); schreibt Pickup 'D'. Es gibt kein Soft-Delete; Stornierung ist ein Reservierungstyp (siehe F-RES-010).

**F-RES-005 Schnellansicht / Peek / Reservierung als JSON** – `peekReservationAction:1639`, `fastViewAction:3135`, `res2JsonAction:3689`, `getPathGridAction:3871`, `getParticipantsNumberAction:3900`.

**F-RES-006 Sperre (Locking)** – `c_lock`, `LockHelper`: Bearbeiten, Split/Merge, Check-in, Memo, Preisänderung, Event-Bestellung prüfen `isReservationLocked`; Meldung "msgbox02" mit Benutzername des Sperrenden. Kiosk sperrt über `/lock`-Endpunkte.

**F-RES-007 Pfade (Teilreservierungen)** – siehe `docs/reservation-paths.md`. Reservierung = 1..n Pfade mit `POSITION`/`COUNT`. `Cf_rb::arrdep` (`mod_f_rb.php:266`): Reservierungs-Anreise = min(Pfad-Anreise), Abreise = max(Abreise), `NIGHTS` = Datumsdifferenz; `arrivals` = Summe der Pfadgrößen; **Path-Only-Split** (`isPathOnlySplit`): alle Pfade gleiche Personenzahl UND Summe der Pfadnächte = Reservierungsnächte (nur Summe verglichen, Überlappung+Lücke fällt durch). Bei Path-Only-Split: Teilnehmer gehören zu Pfad 1; Gästezahl zur Anmeldung = Gruppengröße (größter Pfad); Abrechnung pro Aufenthalt einmal (Nächte-Artikel, Erster-Tag-Artikel, Inklusivprogramme, Pro-Aufenthalt-Preise `BILLIT` 20–22, 80–82 nur auf Pfad 1). Pfad-Operationen: Pfad hinzufügen/kopieren (`addPathsDgridRow`), löschen (`delPathsDgridRow`), **Split am Datum** (`splitReservation(date,pos)` / `splitReservationAction:2580`, per Rechtsklick im Belegungsplan) und **Merge** (`mergeReservation`, `mergeReservationAction:2634`), **Aufenthalt verlängern** um 1–5 Tage (`extendStayAction:2687`, Menü `popup021_1..5`, setzt `NIGHTS + extend` am Pfad).

**F-RES-008 Gästezahl und Gästekategorien (Gruppen)** – je Pfad `NUMBER` und Kategorien `N1..N6` (Bedeutung: B1/B2 Teilnehmer m/w, B3/B4 Leiter m/w, B5 Busfahrer, B6 Zusatz; Zuordnung Kategorie→Geschlecht über Code `sex`), Kinderkategorien `CHILDREN1..9` (Beschriftung aus `s_firm.CHILDC1..7`; `CHILDREN8/9` = **Freiplätze Leiter**, siehe F-RES-009), `SPLIT` ('O' = ungeteilt, 'X' = nach Kategorien aufgeteilt), `D12/D34/D56` (Paarbildung Teilnehmer+Leiter), `PRIVATE`, `MIX` (Mischbelegung erlaubt), `BEDS`/`BFILL` (Betten gesamt/Füllbetten), `SPAREBEDS`, `NUMBERBOOK` (ursprüngliche Zahl; wird bis `s_firm.ORIGINAL` Tage vor Anreise mitgeführt: `if heute <= Anreise − ORIGINAL oder NUMBERBOOK==0 then NUMBERBOOK=NUMBER`). Prüfregel `checkpath`: Zahl Kinder ≤ NUMBER ("childlogic"); Betten − Füllbetten = Personen (bei ungeteilt) bzw. B<i>=N<i> (bei geteilt), außer Haustyp 'Z' oder `OVERBOOK`.

**F-RES-009 Freiplätze (Freeleaders)** – `Cf_rb::freeleaders/freeleadersp` (`mod_f_rb.php:1477/1580`): je Reservierungstyp (`c_code regcodef`/`regcodefp`) PHP-Ausdruck (per `eval` mit `SaferEval`), der `CHILDREN8` und `CHILDREN9` (Anzahl Freiplätze) aus der Gästezahl berechnet (z. B. 1 Freiplatz je 20 Gäste). Ausdruck kann per `#feldname` auf eine `c_check`-Funktion verweisen. Veraltetes Format: Codes `<regcode> 1`/`<regcode> 2`.

**F-RES-010 Reservierungstyp (REGCODE) = Status/Optionen/Storno/Warteliste** – Zentrale Steuerung: `c_code regcode`, `CONTROL`-String positionsabhängig (`mod_reservation.php:2573 readRegcode`, `ReservationType`):
 - Pos 1 `Y` = **STORE**: belegt Kapazität (schreibt `s_reser_d`), sonst Reservierung ohne Belegung (Anfrage/Storno/Warteliste).
 - Pos 2 `Y` = **Kontingent/Allotment** (`QUOTA='0'`; invertiert: '0'=Quota, '1'=normale Reservierung).
 - Pos 3–4 `REGCODE_O` (Folge-/Vorgänger-Code, Verwendung unklar).
 - Pos 5 `Y` = BOARDSTORE (Verpflegungstabelle `s_reser_bo` führen).
 - Pos 9 `Y` = Bestätigung erforderlich (`ST_CONF='N'`, Frist `ST_CONFD` = heute + `s_firm.CONFD` Tage; Termin 05).
 - Pos 10/11 Anzahlung 1/2 erforderlich (`ST_PINAD1/2`), Pos 12 Storno-Fristen aktiv (`ST_CANCEL='Y'`), Pos 13 Option/Verfall (`ST_EXPIRE`: 'Y' = Verfall relativ zur Anreise, 'O' = relativ zum Anfragedatum), Pos 14 Zahlungsziel (`ST_CREDIT`), Pos 41 Warteliste (`ST_WAIT`, Termin 30), Pos 42 Rechnung (`ST_INVOICE`), Pos 44 Beleg (`RECEIPT`), Pos 49 `REDUCE_Q` (reduziert Kontingent; 'N' = nein, 'U' = Sonderfall "unbestätigt"), Pos 60 freier Eintrag.
 - Zeichen 1 des Codes = **Gruppe** (Filter in der Liste; im Optimierer: nur Typen, die mit '2' beginnen, sind automatisch verschiebbar; Kiosk akzeptiert nur '2…').
 - Farbe aus Gästecode/Status (`Cf_rb::color`, `COLG`/`COLR`-Schalter, Color-Code 98/99).
 - Buchungsdatum `BDATE` und Stornodatum `CANCELLED` werden bei Typwechsel gesetzt, wenn der Typ in den Codes `bdate`/`cancelled` (Liste von Typen in CONTROL) steht (`Cf_rb::bdate:338`).

**F-RES-011 Fristen/Termine einer Reservierung** – `s_dates` (DATETYPE 05 Bestätigung, 10/15/17 Anzahlung 1–3, 20 Zahlungsziel, 25 Verfall/Option, 30 Warteliste, 95 freier Firmentermin). `Cf_rb::dates:1216`; Berechnung `expire:1440`: ST_EXPIRE='Y' → EXPIRE = Anreise − `s_firm.EXPIRED` Tage, nicht vor Anfragedatum; 'O' → Anfragedatum + `EXPIRED2`; sonst leer. `cancel:821`: Storno-Frist `CANCELD` = Anreise − 7×`CANCELW` Tage (wenn Wochen gepflegt) sonst − `CANCELD` Tage; nie vor Anfragedatum; bis zu drei Staffelstufen `CANCELD1..3` mit Prozentsatz `CANCELP1..3` (Anreise − Tage, nach Anfragedatum begrenzt; kollabiert Stufen bei Überschneidung); manuelle Änderung setzt `CANCELL='X'` (gesperrt gegen Neuberechnung). Stornoregel pro Reservierung wählbar über `cxl`-Code (`CANCELW`). `datetypest` (Code) kann einzelne Termintypen komplett abschalten.

**F-RES-012 Fristenliste & Mahnungen (a_dates)** – `a_dates.php`: Liste der fälligen Termine mit offenem Betrag je Termin, Mahnstufen (`REMINDL`), Mahnbrief (Report-Server oder Vorlage, Ablage `s_auto`), Mahnung verschiebt Fälligkeit und Reservierungstermin (`saveReminderAction:845`), Rückgängig (`undoReminderAction:1094`), Update einzelner Spalten (`updateRecAction`), Gruppierung nach Termin/Kunde (`orderDataAction`). Zeigt auch Wartelisten-Termine (Typ 30) mit Nächten/Betten aus `Cf_freebeds`. Meta-Modus: alle Häuser (Datenbank je `FUSER12`). Rechnungsnahe Teile → Bereich Abrechnung.

**F-RES-013 Terminverwaltung der Firma (s_dates)** – Eigene Termine (Typ 95, IDENT leer), Liste/Neu/Ändern/Löschen. Quelle `s_dates.php`.

**F-RES-014 Anfragen/Katalogversand (s_inquiry)** – Tabelle `s_inquiry` (REG aus Zähler `c_number s_inquiry/reg`): Gast, Katalogcode `CATCODE`, Plan `CATPLAN`, Klasse `CATCLASS`, ABC, Mitarbeiter, Status `CATSTAT`, Wiedervorlage `CATREVIEW`, E-Mail, Mailtext `IN_MAIL`. Funktionen: Liste/Suche/Neu/Kopieren/Ändern/Löschen, "Gast-Info holen" (`bringGuestInfo:462`), "hat gebucht?" (`bringReser:495`, sucht Reservierungen des Gastes). Datenbank der Anfrage kann aus anderer Firma gelesen werden (GET `org/firm/db/source`). Hinweis: Anfragen sind NICHT dasselbe wie Reservierungen mit Typ "Anfrage"; `s_reser.INQUIRY` ist das Anfragedatum der Reservierung. Quelle `s_inquiry.php`.

**F-RES-015 Schnellreservierung (m_quickres)** – Dialog im Belegungsplan (Klick auf freie Zelle): `startQuickReservationAction:161` startet Reservierung im Pool (Zwischentabelle `w_quickres`: Gast, Gästecode, Typ, An/Abreise, Matchcode, Zahl, Nächte, Verpflegung, Nation, Zimmertyp, Geschlecht, Füllbetten, Pfadinfo, Inklusive, Kinder 1–7, Memo, Mix), `changeReserField` (REGCODE-Prüfung: Anreise heute nur bis 10:00 Serverzeit, Blacklist-Prüfung auf Gast, Gast-Existenz), `quickReservationAction:257` prüft und speichert direkt (`cmdcreasav`) oder öffnet Vollformular (`cmdcrea`); bucht gewähltes Zimmer über `CRooms::processQuickResRooms`; Pickup/Briefe. `setDefaultAction` (Standardwerte speichern) wirkt faktisch nicht. Kein Quickres wenn Property-Config `noQuickres`.

**F-RES-016 Gäste-Blacklist/Warnung bei Reservierung** – `setBlacklistError`, Prüfung beim Setzen von `guest_r/guest_g` (Blacklist-Helper; Whitelist-Flag am Gast überschreibt). Details im Gästebereich.

**F-RES-017 Reservierung per Gästecode vorbelegen** – Gästecode (`c_code guestcode`, CONTROL) liefert Vorgaben: Reservierungstyp (Pos 49–50), Garantie (Pos 106–113), Mahlzeitenplan (Pos 114–115), Farben (Pos 2–19), Rechnungsart; Benutzerkürzel `user01` → Reservierungstyp (`readRegcodeByUser01`). Matchcode (`MATCH1`) wird aus Gastname/Ort vorgeschlagen (`fillMatch1`).

**F-RES-018 Garantie/Zahlungsbedingungen/Anzahlungen am Kopf** – Felder `GUARANTEE`, `PINAD1-3(+D,C,L)`, `CREDITOPEN/CREDITDUE`, `AUTHAMOUNT/AUTHTOKEN` (Kreditkarten-Autorisierung), `VatInvoice`-Buttons (Anzahlungsrechnung). Berechnung Anzahlung `Cf_rb::pinad:3515`, `pinadCalculate:3575`, `creditdue:1139`. Fachlich Bereich Abrechnung; hier nur Schnittstelle.

**F-RES-019 Verpflegung am Pfad** – `BOARDTYPE`/`BOARDSTART`/`BOARD1..8`, tagesgenaue Tabelle `s_reser_bo` (Menge je Mahlzeit 1–6, Typ je Mahlzeit, Sperre `LOCK1`, Zeiten `TIME2..6`); `boardrecords`, `boardcreate`, `inclboard`. Bereich Verpflegung (Phase 7); hier nur Auslöser bei Datumsänderung (`setNights` ruft `boardrecords/boardcreate` wenn `BOARDSTORE='Y'`).

**F-RES-020 Inklusivleistungen/Pakete** – `INCLUSIVE` (8), `INCPRICE`, `INCDES`, `s_incl`; `inclnights`. Bereich Preise/Artikel.

**F-RES-021 Reservierungsprotokoll/Historie** – `s_reserlog` (je Tabelle PREVIOUS/CURRENT als JSON), `HISTORY` (Text am Kopf; `addHistory`), Archiv `s_reserlog_archive`.

**F-RES-022 Gästestatistik beim Speichern** – `Cf_rb::write_guest_st:5091` schreibt je Pfad `s_guest_st` (Aufenthaltsstatistik), beim Löschen entfernt.

**F-RES-023 Kopieren der Reservierung in andere Firma** – `copyReservation:3390` (Org/Firm-Wechsel, Neuvergabe IDENT/REG).

**F-RES-024 Zeitslot-Verfügbarkeit** – `getTimeDropdownAvailabilityAction:4004`: für Aktivitäts-/Esssaal-Slots werden Zeiten deaktiviert, wenn `ACTMAX − gebucht < gewünschte Personen` (Artikel aus CONTROL, 8 Zeichen).

**F-RES-025 Rückfragen vor dem Speichern** – `getQuestionsAction/processQuestionsAction`: konfigurierbare Ja/Nein-Fragen (`question1..8`/`response<n>` in `c_check`), die das Speichern abbrechen können.

### 2.2 Belegungsplan, Kalender und Tagesübersicht (CCalendarController, a_calendar / a_dayview)

`a_calendar` und `a_dayview` sind zwei praktisch identische Controller (Kopie mit anderem Formularnamen); die Tabs sind `c_label`-Zeilen (`page<n>`), jeder Tab ruft `CCalendarController::a_calendarNN()` und rendert `templates/calendar/a_calendarNN.phtml`. Welche Tabs ein Haus sieht, ist Konfiguration (`getCalendarTabsCount`). Tab 16 wird intern auf 06 gemappt.

**F-RES-030 Tab 01 Jahres-/Monatsübersicht** – 12 Monatsspalten × Tage, freie Betten je Tag (Wochenende markiert), optional je Kontingent-Partner (`guest_r`); Daten `readAnnualAction:1002` → `readAvailableBeds:1033` (aus `Cf_freebeds`). Standardnächte `i_nights`. Quelle `a_calendar01:90`.

**F-RES-031 Tab 02 Gästeliste** – Liste der Reservierungen/Gäste im Zeitraum, Modi (Combo `calendar`, Modus 'B'/'C' = Gäste vs. Kontingente), Offene-Rechnung-Markierung. `readGuestsListAction:1477`, `readGuestListData:1497`.

**F-RES-032 Tab 03/Bericht-Tabs** – einfache Control-Listen (03, 05-Rahmen); Tab 05 "Zimmer-Zeitraum" (`readRoomPeriodAction:3727`) zeigt Zimmer × Zeitraum als fertig gerendertes HTML-Gitter.

**F-RES-033 Tab 04 Verfügbarkeit nach Zimmertyp ("Types of rooms")** – Tabelle Zimmertypen × Nächte mit freien Zimmern/Betten, Kontingent-Zahlen und Preis-Zeile je Ratenplan (`addRatePlan:1855`, MinLead/MaxLead/MinStay/MaxStay/Closed-Flags, Preisauflösung `getRatePrice:1910`), Garantie-Felder (`addGuaranteeField:1774`), Gäste-Typ-Filter, Mehrhaus-Abfrage (je Firma `fillFirm:3916`, Datenbankwechsel via `FUSER12`), CSV-Export (`getCalendar04CsvData:3988`, `m_exportAction`, `getExportDataAction`), optional **KI-Anfrage** ("Ask AI", OpenAI/Gemini; nur wenn Code `dayview/enableai` exakt '1' und API-Key-Code gesetzt; `calendar04AskAiAction:4065`). Daten `readRoomTypesAction:1577`, `readTypesOfRoomsAction:3802`, `readTypesAction:3606`. Berechnung durch `Cf_freebeds` (siehe F-RES-070).

**F-RES-034 Tab 06 Belegungsplan Zimmer × Tage (Kernansicht)** – `readCalendarAction:1089` + `CCalendar::getGridData:136` (`mod_calendar.php`). Eingaben: `arrival`, `nights`, Ordnung `modeO` (building/room/free/bed/day1), Anzeige `modeT` (A = alles, F = frei, R = Zimmer, B = Betten; teils lazy Bett-Aufklappen), Farbmodus `modeC` (A = Reservierungsfarbe, B = Geschlecht), `price` (Preise einblenden), `actualNights`, Filter (`m_bfc`, `filterCalendarAction:1260`), Filteroptionen je Typ/Gebäude/Etage. Funktionen im Plan:
  - Zeile je Zimmer (bei Schlafsälen je Bett `BEDKEY`, Bettnamen `BEDNAMES`), Spalte je Nacht; ganze Reservierungen als Balken über mehrere Nächte, Anreise-/Abreise-Tag-Typ (`getReservationDayType`).
  - Farben: Reservierungsfarbe (`COLOR`/`BGCOLOR`/`FGCOLOR`), Geschlechtsfarbe (`SHOWGENDER`, `genderColor`), Zimmertyp-Farbe (`rtcolor`), Housekeeping-Farbe (`CHousekeeping::getHousekeepingColors`), hervorgehobene Auswahl (`highbg/highfg`, Default RGB(43,42,40)/RGB(252,207,14)), dunkle Linien (`darklines`).
  - Sonderinfos: Tagestext des Hauses (`s_rstatus` RSTYPE 'H'), Feiertage/Sondertage (`s_days`), geschlossene Tage (`s_closed`: Zeile FREE='X'), Tooltips (`s_room.ROTEXT`), Raumsperrzeiten (`s_room.DFROM/DTO`: Zimmer nur innerhalb gültig), Wochentagsnamen (Code `weekday`).
  - Warnlisten oberhalb des Plans: (1) Reservierungen **ohne Zimmerzuweisung** (warning 3), (2) Reservierungen in **ungültigen Zimmern** (warning 1), (3) **Betten fehlen** (Zimmer mit '*' in DES_BED und BED+SPAREBED < BEDKEY; warning 2), (4) **Web-Zimmer fehlen** (warning 4, Internet-Quota).
  - Zusatzzeilen: Konferenzräume (`addCroomsInfo`, sofern nicht Schalter `nocroom=Y`), Aktivitäten (`addActivitiesInfo`, Schalter `noactiv`), Kontingent-Zeilen (`processQuotasRow`, `processQuotasExpandedRow`, `processInternetQuota`).
  - Kontextmenü je Reservierung (Rechtsklick; Menüpunkte als `c_label`-Menüs konfigurierbar): Reservierung öffnen (Y), Aufenthalt verlängern (E, 1–5 Tage), Aufenthalt (2), Farbe (3), Verpflegung (4), Termine (5), Memo (6), Zimmer (7), Konferenzräume (8), Rechnung (B), Schnellansicht (N), Check-in/-out (Ch), Umschalten (Sw), **Pfad teilen/Teilung neu** (P), Memo (M). Check-in-Menü: A=Eingecheckt(1), B=Ausgecheckt(8), D=(0), E=(*), C=zurücksetzen('').
  - **Drag&Drop** der Zimmerzuweisung (`switchRoomAction:3335`, Benutzerflag `NODRAGDROP` unterbindet; Dialog "msg3box87" mit drei Wahlmöglichkeiten bei Zimmerwechsel, "msg3box8" bei Zimmertypwechsel); Drop auf belegtes Bett → Bestätigungsdialog mit optionalem Tausch (wenn Belegung nicht eingecheckt). Batch-Modus `moves` (Liste oldRoom/newRoom/newBedKey) wird atomar über `CRooms::moveRooms` ausgeführt – benötigt für Optimierer-Tausch/Zyklen. Refused: FIX-Buchungen, eingecheckte Buchungen (unter `checkinext='Y'` je Zimmer; Meldung `msgbox281`, wenn Label fehlt wird Prüfung still übersprungen).
  - Schnellreservierung per Klick auf freie Zelle (F-RES-015), außer `noQuickres`.
  - Zimmer-Markierung "berührt" (`labelRoomAsTouchedAction:5386`: markiert Zimmer als "touched", wenn Gast eingecheckt war und das Zimmer wechselt → Housekeeping muss das erste Zimmer nachreinigen).
  - Bearbeitungsrechte: `RIGHTS01` (invertiert gelesen: `!validateCheckBox(RIGHTS01)`), Setting `reseredit`.

**F-RES-035 Tab 07 Konferenzräume ("Parking/Rooms")** – Raum × Tage mit Sitzordnung/Abschnitten (`page8` Abschnittsanzahl), Spalten room/seatn/actdate/section01..n/descript. `readCroomsAction:2835`, `fillCroomGrid` im Reservierungsmodell (Zeitslots `SLOTSTART/SLOTEND`, Hierarchie L1/L2, Teilräume `s_croom_s`, Sperren über `OWN01..64` = belegte Stundenslots, `CANCELCR`).

**F-RES-036 Tab 08 Anreiseliste / Tab 09 Abreiseliste / Tab 21 "House" (Inhouse-Liste)** – `readArrivalsAction:1311`, `readDeparturesAction:1391`, `readInhouseAction:5449`; Aufbau über `toADlist:2195` (eine Zeile je Pfad oder – "duplicated" – je Zimmer). Spalten u. a.: Zimmertyp, Garantie + Storno-Kürzel (`getCxlString`), Schlüssel (Karten), Quelle (RUSER2), Token/Autorisierungsbetrag, Saldo, Notizen 1/2 (mit Hintergrundfarbe), Matchcode2. Check-in/-out direkt in der Liste (`checkAction:2612`, `batchCheckOutAction:2628`): Statuscodes `CHECKIO`: ''=offen, '1'=eingecheckt, '8'=ausgecheckt, '0'/'*' Sondercodes; `updateCheckData:2662` schreibt `s_reser_p.CHECKIO` und – bei `checkinext='Y'` – je Zimmer `s_reser_rb.CHECKIO` (Pfad-CHECKIO = Min über Zimmer, wenn alle gleich; Mischzustand → leer); `adjusttime=Y`: bei erstem Check-in am Anreisetag wird Anreisezeit = jetzt, bei Check-out am Abreisetag Abreisezeit = jetzt (nicht für Benutzer `*CRON`); Reservierung gesperrt (auch durch den eigenen Benutzer!) → Abbruch; schreibt `HISTORY`+`s_reserlog`. **Batch-Check-out**: alle Abreisen von heute mit Status 1/0, die bezahlt (`bill` beginnt mit 'X') oder Code `nobill=Y` und deren Abreisezeit < jetzt, nachdem `CHECKOUTH:CHECKOUTM` der Firma überschritten ist, werden auf '8' gesetzt (Cron-ähnlich, über Schalter/Button). `readCheckinAndMergePerReservationAction:2569` (Merge pro Reservierung).

**F-RES-037 Tab 10 Verpflegungsübersicht** – Mahlzeiten je Tag (Spalten boardl1/2, type, quantity1..6, time2..6) mit Kontextmenü; Daten `readMealsAction:1556` → `CMeals` (Bereich Verpflegung).

**F-RES-038 Tab 11 Aktivitäten/Artikel-Auslastung** – Spalten argr1, artd1, pricea, actdate, fnights, abooked, actmin, actmax, internal; `readActivitiesAction:941`.

**F-RES-039 Tab 17 Housekeeping / Tab 18 Typen+Preise / Tab 19 Preise / Tab 20 Jahresplan / Tab 22 Zimmerverteilung-Optimierung / Tab "blocks"** – Tab 17 (`readHousekeepingAction:3048`, Eingabe `m_input/m_input2`): Reinigungsstatus je Zimmer; Tab 18/19: Zimmertypen+Preise bzw. Preise je Zimmer/Artikel (`readRoomPricesAction:2015`, `readRoomArticlePrices:4434`, `updatePriceAction:5018` – Preis ändern aus dem Kalender mit Sperrlogik); Tab 20 = Jahresübersicht mit `minnights`; Tab 22 = Optimierungsdialog (F-RES-082); `blocks` (`readBlocksAction:5350`) = Kontingentblöcke über `Cf_freebeds::getBlocks`.

**F-RES-040 Zimmerstatus und Hausstatus (`s_rstatus`, m_rstatus)** – Typen: `H` = Haus-Tagestext (je Tag, mit Anhängen 'append'), `G` = Zimmer-Geschlecht je Tag (`SEX` 1 m, 2 w, 3 gemischt, weitere gelten als gesperrt; Form `m_rstatus2`), `R` = Zimmerproblem (mit `PROBTYPE`, Text aus Code `probtype`, Bild `IMAGE`, `CLOSEDATE` beim Erledigen), `RS` = Problem erledigt/zurück, `S` = geprüft (checked), `C` = gereinigt (cleaned), `A` = Aktion (Text; leer = löschen), `B` = Notiz. Schreiben `saveRoomStatusAction:3105`; HK-Felder `HKUSER, NSTAY, NDEPART, RATING, HKTIME, HKTIMEFIN` (Reinigungsdauer/-bewertung). Gast-Zimmerstatus für Kiosk: `ROOM_STATUS_READY/DIRTY/PROBLEM`.

**F-RES-041 Memo aus dem Kalender / Zimmerinfo / Hervorhebung** – `memoAction:3496` (Memo an Reservierung mit Sperre), `getHighlightDetailsAction:5226` (Tooltip/Details bei Hover), `getOccupiedRoomsByGuestAction:4997` (Zimmer des Gastes hervorheben), `getImageAction/showImageAction` (Problembild aus `s_rstatus.IMAGE`).

**F-RES-042 Kalender-Sortierung der Reservierungen im Popup** – `reserSortByPopup008:3444` (A=alle, F=Familie?/Frei, R, B – Popup 008 "Items").

### 2.3 Stammdaten Zimmer und Verwandtes

**F-RES-050 Zimmer (s_room)** – Liste/Suche/Neu/Kopieren/Ändern/Löschen (`s_room.php`). Schlüssel `ROOM` char(9): Zeichen 1–6 = Basisnummer, 7–9 = **Gültigkeitsvariante** (ein Zimmer kann mehrere zeitlich getrennte Zeilen haben, `DFROM/DTO`; DTO '0000-00-00' = offen). Felder: `RTYPE` (1 Zeichen, Zimmertyp aus Code `rtype`), `RT` (Typ als Zahl 1–25, base-36-Position), `BED` (Betten, decimal(2)), `SPAREBED` (Zustellbetten, ab denen Überbuchung zählt), `BUILDING/FLOOR/CORRIDOR`, `SUPPLY`, `SANITARY` (Ausstattung), `DESCRIPT` (enthält "dorm" → Schlafsaal-Erkennung, Auto-Füllbetten aus), `CARD_ROOM` (Schlüsselkarten-Raumname, `*no` = keine Karten), `ARTICLE/ARTICLEN/ARTICLER/ARTICLEPR/ARTICLERT/ARTVIP` (Preisartikel normal/Reservierung/…/VIP), `BGCOLOR`, `BEDNAMES` (Bettbezeichnungen je Bett), `ROUSER`, `ROTEXT` (Tooltip/Notiz). Regeln: Duplikatprüfung; Löschen/Typwechsel verboten sobald irgendeine `s_reser_rb`-Zeile des Zimmers existiert (egal wie alt; Meldung msgbox05); Zimmer mit `BED=0` = "Parkplatz/Ressource" (Sonderfall in Gitter). Quelle `s_room.php:173–390`.

**F-RES-051 Zimmertypen (rtype)** – keine eigene Tabelle: `c_code` FIELD `rtype` (Code 1 Zeichen 1–9 A–P…, `DISABLE`, Beschreibung je Sprache), `CONTROL` Position 9 = 'B' bedeutet "Bettentyp" (Bett statt Zimmer wird gezählt), Position 85 steuert Auto-Füllbetten beim Setzen von `RTYPEUSED`. Pro Reservierungspfad werden bis zu 25 Typen gezählt (`RTR1..25` gewünscht, `RTB` gebucht, `RTEX` ausgetauscht/extern, `RTI` Alternativen, `NBRT` tatsächliche Gäste je Typ, `SPRT` Zustellbetten je Typ). Typen > 25 nicht unterstützt (Altlast: `rtex`-Schalter erweitert von 8/15 auf 25, `rtexweb` Slots 12→18). Modell `mod_rtype.php`.

**F-RES-052 Konferenzräume (s_croom)** – Stamm mit Reihenfolge (`CROOMORDER`), Hierarchie (`HIERARCHY`), Artikel/Preisliste (`ARTICLE`, Preisraster im selben Formular → schreibt `s_pricelist`!), `ALLOW/DENY` (Regeln), `HIDE`, Gebäude/Etage/Flur, Bestuhlungen (`s_croom_p`: `SEATPLAN` → `SEATN` Plätze), Teilräume für kombinierte Räume (`s_croom_s`). Quelle `s_croom.php`.

**F-RES-053 Schließzeiten (s_closed)** – Zeiträume `DFROM..DTO` (offen = 0000-00-00), `OPENCROOM` (Konferenzräume am ersten Tag buchbar). Wirkung: `Cf_freebeds::getClosedDates` setzt Verfügbarkeit in den Nächten auf 0; Kalender FREE='X'. Ende vor Start wird auf Start gesetzt. Quelle `s_closed.php`.

**F-RES-054 Sondertage (s_days)** – Tag/Zeitraum `DDAY..DDAYTO` mit 1-stelligem `DAYTYPE` (Preise/Kontingente schlagen diesen Typ nach, z. B. Feiertag/Messe) und Text. Quelle `s_days.php`.

**F-RES-055 Zimmersperre durch Gültigkeit** – "blocked nights" im Optimierer = Nächte außerhalb `DFROM/DTO` (Label "room not valid"); Kalender färbt ungültige Nächte; Reservierungen auf ungültigen Zimmern erscheinen in Warnung 1.

**F-RES-056 Zimmer-Ersatz/Zimmer-Info Anzeige (a_rooms, m_room)** – `a_rooms` (Zimmerübersicht room/number/total, Client lädt Daten), `m_room` (Dialog der Zimmerzuweisungs-Vorlage je Pfad; legt beim ersten Öffnen die leere Systemvorlage `#SYSTEM#_EMPTY` an – schreibender GET!).

**F-RES-057 Einheiten/Gruppierungen (s_unit, s_unit_quota)** – Bündel von Zimmern ("Unit": `UNITID`, Name/Beschreibung 2-sprachig, `ROOMS`, Gästegrenzen `GMIN/GMAX/LMAX`, `TEMPLATE`, `ROOMIGNORE`) für Web-Buchung/Quote je Unit (`Cf_freebeds::calcunit:2059`). Im Detail nicht analysiert.

### 2.4 Zimmerzuweisung in der Reservierung (CRooms) und Auto-Verteilung (CRoomres)

**F-RES-060 Zimmergitter im Reservierungsdialog** – `CRooms::getGridData:79`, Aktionen `changeRoomRowAction`, `orderRoomsAction` (Ordnung building/room/free/own/bed; Session-merkt `roomOrder`), `setRoomsGridFilterAction`, `lockAllRoomsAction`. Grid-Zeilen je Zimmer mit Spalten BEDS ("ball"), BFILL, B1..B6, FIX, MIX, RTYPEUSED, MATCH1R (Gastnamen je Bett, kommagetrennt), VIP, INFO (Bettnummern), CHECKIO. Aktionen je Zelle: plus/minus/release (+/−/in/out), Klick = "voll buchen" (`setRoomBAll`), Füllbetten (`setRoomBfill`), je Kategorie (`setRoomBField`). Gitter nur gerechnet wenn Aufenthalt ≤ `s_firm.SHOWF_R` Nächte (sonst keine Geschlechts-/Belegungsprüfung! – Altlast). Gesamtfreiheit pro Zimmer/Nacht: `FREE = BED − Σ(BEDS+BFILL)`; Überbuchung wird nur gemeldet wenn `FREE + SPAREBED < 0` (`checkForOverbookedRooms`).

**F-RES-061 Automatische Füllbetten (Auto-BFill)** – `autoBFillPlus/Minus`: Sobald ein Zimmer nur von EINER Reservierung belegt ist und voll gebucht wird, werden restliche freie Betten als `BFILL` blockiert ("Privatisierung"), damit Zimmer entweder leer oder voll sind. Bedingungen: Gruppe ≠ 10, `BOOKED` leer, `DESCRIPT` ohne "dorm", Auslöser (Plus: BFILL>0 oder BEDS==1 oder Voll-Button; Minus: Zimmer war vor Dekrement voll). Abschaltbar per Hausconfig `automaticBedFiller` + Pfad `PRIVATE='O'`. Dies ist der Grund, warum Schlafsäle den Namen "dorm" tragen müssen.

**F-RES-062 Bettnummern (INFO) / Schlafsaalbuchung** – siehe Abschnitt 3 und `docs/dorm-bed-assignment.md`. Schlafsaalbuchung = `s_reser_rb.INFO` nicht leer bei Firma mit `RBINFO='Y'`. Kodierung: Betten 1–9 je 1 Zeichen, ab 10 `/NN`; Beispiel "137" = Betten 1,3,7. Eingabe verbatim im Grid (`rinfo`), `CRooms::setInfo` ergänzt nur fehlende Bettnummern (niedrigste freie, nicht in `INFOOTHERS`) wenn Anzahl ≠ BEDS+BFILL; keine Kollisionsprüfung (kein DB-Constraint). INFO wird geleert, wenn die Buchung das ganze Zimmer belegt.

**F-RES-063 Zimmer verschieben (CRooms::moveRoom/moveRooms)** – Einzel- oder Batch-Verschiebung, übernimmt BEDS/BFILL/B1..6/SEX/MIX/MATCH1R/CHECKIO/INFO; Bettschlüssel `newBedKey`: '999' = INFO behalten, 0 = ab Bett 1 nummerieren (nur wenn BEDS+BFILL < BED), N = ab Bett N; Rückgabe-Fehler: Reservierung gesperrt, Gästezahl geändert, Zimmer nicht gefunden, bereits eingecheckt, FIX. `rtChange` ∈ {no, keep, …} (Zimmertypwechsel-Verhalten). **Massenverschiebung `w_move`** (`w_move.php`): alle Buchungen eines Zimmers für Reservierungen mit Anreise in einem Zeitraum in ein anderes Zimmer; Option `omit_fix='X'`; Bericht `moveReport`; Fehler wird nur für die LETZTE Buchung gemeldet; Antwort danach doppeltes JSON (Bug).

**F-RES-064 Auto-Zimmerverteilung (CRoomres) – Vorlagen `s_roompa`** – Engine "f_roomres" aus PMS2 (Foxpro-Portierung). Aufrufe: `m_room`-Dialog "Neu" (`cmd_new`, Modi 1–9), "Ändern" (`allocateCmdChange`, nicht für `*rtype`), Löschen (`cmd_del`), API-Reservierung (`api.php createReservation`), Channel-Import (`setWebRoomAllocation`), Batch (`w_update`). Vorlage (`s_roompa`): `DO1..6` (Kategorie i verteilen), `PREFROOM/1..6` (Zimmerlisten, 6-stellige Basisnummern, zeilenweise; Steuercodes `*STOP`, `*OPT`, `*ORD`, Geschlechtscodes `*M/*H` Männer, `*F/*W/*D` Frauen, `*B/*MIX` gemischt, `*Y` Männer+gemischt, `*X` Frauen+gemischt, mit Typ-Suffix z. B. `*B4`), `PREFRTYPE/1..6` (Typen-Listen, `*ORD`, `*STOP`), `PR/PR1..6` ("getrennt buchen": 'X' = 1 Gast je Zimmer, Ziffer N = max N), `FILL` (Reste blockieren), `FILLB/F/C` (komplette freie Zimmer von Gebäude/Etage/Flur blockieren), `BUILDING/FLOOR/CORRIDOR` (Filter), `MODE` ('' normal; 1–3 alle in einem Gebäude/+Etage/+Flur; 4–6 wie 1–3 mit Kandidatenbereichen in Listenreihenfolge; 7–9 Männer/Frauen getrennte Bereiche), `RTYPE` (RTYPEUSED-Preisabbildung: 1 Zeichen, `#`+je Kategorie, oder je Belegung). Vorlagenauflösung (`templateCheck`): explizit → Gästecode-Standard (`guestcode` CONTROL Pos 60–79, bzw. 80–99 bei `PRIVATE='X'`) → `#SYSTEM#_EMPTY`. Dialogeinstellungen werden als `#SYSTEM#<IDENT>_<POSITION>` automatisch gespeichert (`autoSave`) – wichtig für den Optimierer. Algorithmus: siehe `docs/dorm-bed-assignment.md` §5.3 (Pseudo-Code): Szenario 1 benannte Zimmer (Paare d12/d34/d56 = Doppel/Dreier/Vierer-Einheiten in kleinstes passendes leeres Zimmer, Rest Füllbetten; Einzelne je Listeneintrag, eigene Kontingentzimmer zuerst), Szenario 2 nach Typen, Fallback "überall" (außer `*STOP`), anschließend Bereichs-Fill; Erfolg wenn alle Gäste verteilt. Split-Verteilung (Kategorien getrennt) Kaskade G-Paare, G-m, G-w, L-Paare, L-m, L-w, B-Paare, B-m, B-w (G=Teilnehmer, L=Leiter, B=Busfahrer). `bookGroup` begrenzt buchbare Betten auf `min(FREE, IF)` (IF = Betten, die in ALLEN Nächten frei sind); "Exklusivmiete" überbucht via FILLB+SPAREBED. `optimize_rooms` (`*OPT`): minimiert Füllbetten (perfekte Passung → gierig groß→klein mit Look-ahead → N+1 → kleinstes Restzimmer). Zimmer-Basisfilter: nicht FIX, nicht fremdes Kontingent (`Q_OTHER`), eigenes Kontingent (`Q_OWN`) zuerst.

**F-RES-065 Geschlechtertrennung (Alt-Regelwerk)** – siehe Abschnitt 3 (9-Code-Zustandsautomat je Zimmer/Nacht, Kategorie→Geschlecht aus Code `sex`, Erzwingung nur über Sterncodes der Vorlage, manuell nie hart blockiert, Speicherprüfung `overbook6` konfigurierbar).

**F-RES-066 Pfad-/Zimmertyp-Bedarf (RTR/RTB/RTEX)** – `roomstatus` (`mod_f_rb.php:4401`): Status `ST_RBBED` und `ST_RBRTYPE` je Pfad: ''=keine Zimmer, 1=teilweise, 2=voll gebucht (nach Bett: BEDS==BEDSBOOKED und Bi==Ri je Kategorie; nach Typ: RTB+RTEX ≥ RTR für alle Typen), 'U' = ungeprüft/Kontingent-unbestätigt (`REDUCE_Q='U'`). Anzeige in der Reservierungsliste (Spalten st_rbbed/st_rbrtype) – "Zimmer fehlen"-Ampel.

**F-RES-067 Zimmer-Reorganisation `ST_REORG`** und `w_move` – Kennzeichen "neu organisieren" an Reservierung (Verwendung im Detail nicht verfolgt).

### 2.5 Verfügbarkeit (Cf_freebeds) und Tagesbelegung (`s_reser_d`)

**F-RES-070 Verfügbarkeitsberechnung** – `Cf_freebeds` (`mod_f_freebeds.php`): Eingaben Datum/Nächte/Org/Firm/eigene Reservierung(Ident+Position, wird ausgeschlossen)/Gast (Kontingentpartner)/Betten/Typen/`quota`/`reduce_q`. Schritte: (1) `getAvailableBeds`: Zimmer je Typ (`RT`) × Nacht; Total je Typ = Anzahl Zimmer (`TYPE`) – bei Bettentypen (rtype CONTROL Pos 9 = 'B') Anzahl Betten (`COUNT`); Zimmer, die in einer Nacht nicht gültig sind (`DFROM/DTO`), reduzieren um ihre Betten (Haustyp 'Z' = Hotel: um 1); (2) `getClosedDates`: Schließzeiten setzen alle Typen auf 0; (3) `getUsedBeds`/`getUsedBedsRT` ziehen die belegten Betten aus `s_reser_d` ab. **Kontingentlogik je Nacht und Partner (GUEST_R)**: je Partner `nbq` (Betten von Quota-Zeilen `QUOTA='0'`), `nbg` (Betten normaler Reservierungen mit `REDUCE_Q != 'N'`), `nbn` (Reservierungen mit `REDUCE_Q='N'` = nehmen nicht vom Kontingent); verbraucht von der freien Gesamtkapazität wird `nbn + max(nbq, nbg)`: also eigenes Kontingent wird zuerst von den eigenen Reservierungen aufgebraucht, nur der Überschuss reduziert die allgemeine Verfügbarkeit; Restkontingent = `max(0, nbq − nbg)`. **Freigabe (Release)**: Zeilen mit `QUOTA=0` und (`QDAYS≠0` oder `QHOURS≠0`) werden ignoriert, sobald `REGDATE − QDAYS` < heute oder (= heute und `QHOURS` ≤ aktuelle Uhrzeit) – dann fällt das Kontingent in die allgemeine Verfügbarkeit zurück. Haus im Kontingent-Modus (`s_firm.QUOTA_ST='Y'`): freie Betten = nur Restkontingent (`nbq − nbg − nbn`), allgemeine Kapazität wird nicht gezählt. Web-Kontingent: `s_firm.QUOTA_NO` = Partnernummer des Web-Kontingents (Modus 'I'). `calculateNew` liefert Tabelle je Nacht (frei, Quota, Gästeliste für Kalender-Tab 02), `calcrtype/calcrtypeex/calcDetailEx` je Zimmertyp (bis 25 Typen, 999 Nächte), `calcQuota/calcQuotaRtype`, `getBlocks` (Gästecode-Blöcke `guestcodeb`: Kontingente je Gästecode-Gruppe mit MinNights/Release), `calcunit` (je Unit). Reservierungsdialog zeigt Verfügbarkeit je Typ/Nacht (Stay-Grid `fillStayGrid`, nur bis `SHOWF_RT` Nächte).

**F-RES-071 Tagesbelegung `s_reser_d` schreiben** – `Cf_rb::resdcreate` (`mod_f_rb.php:4215`): je Pfad und Nacht (ARRIVAL … ARRIVAL+NIGHTS−1) eine Zeile mit NUMBER, NUMBERBOOK, BEDS (= BEDS − SPAREBEDS), N1..6/B1..6, RT1..25 = `max(max(RTR−RTEX,0), RTB) − SPRT`, QUOTA/REDUCE_Q/REGCODE/GUEST_R/REG/MATCH1/QDAYS/QHOURS. Nur wenn `s_reser.STORE='Y'`, sonst werden die Zeilen der Position gelöscht. **Wochentagssperre `DOWLOCK`** (Bitmaske Mo=1…So=64; 7 Checkboxen dow1–7): bei Kontingent-Reservierungen werden gesperrte Wochentage ausgelassen. Nacht-Zeilen werden nach Löschen/Neuaufbau neu geschrieben ("Update-Zweig" ist toter Code, weil Datumsformate nie matchen).

**F-RES-072 Parallele Pfade, Überschneidung** – Gruppierung für Optimierer: `OverlappingPathGroups` (Pfade einer Reservierung mit überlappenden Aufenthalten bilden Gruppe; aneinanderstoßende = Zimmerwechsel = getrennt). Gruppen-ID: Reservierungsschlüssel + Pfadpositionen (z. B. `ORG|FIRM|IDENT|1-2`).

### 2.6 Kontingente / Allotments (QUOTA, invertiert) – Controller `s_quota`

Siehe `docs/quota-allotments.md` (ausführlich, hier konsolidiert).

**F-RES-080a Kontingent-Konzept** – Ein Kontingent (Allotment) ist eine Kapazitätszusage an einen Partner (Reiseveranstalter) ohne Gästenamen. Es wird in dieselbe Tagestabelle wie Reservierungen konvertiert (`s_reser_d` mit `QUOTA='0'`, **invertiert**: '0' = Kontingent, '1' = Reservierung; abgeleitet vom Reservierungstyp-Flag CONTROL Pos 3; `'I'` nur transient im Freebeds-Modus "Web-Kontingent"). Domäne nur '0'/'1' (Alex bestätigte 20.07.2026; leere Strings nur in >10 Jahre alten Zeilen).

**F-RES-080 Kontingentvertrag (s_quota, Kopf)** – Liste/Neu/Kopieren/Ändern/Löschen (`s_quota.php`), Kennung `IDENT` (generiert, Präfix 'Q'), `REG` (Kontingentnummer, nur bei `c_check reg2` auf Eindeutigkeit geprüft), Zeitraum ARRIVAL/DEPARTURE/NIGHTS, Partner `GUEST_R` (+ `GUESTCODE` abgeleitet, `MATCH1`), Reservierungsart `REGCODE`, `STORE='Y'` (in `s_reser_d` materialisieren; sonst belegt es keine Kapazität und `children()` löscht die Zeilen), `FREEBEDS`, Freigaberegel `QDAYS/QHOURS` (nach `REGDATE−QDAYS` wird `QUOTA_i` auf 0 gesetzt und die Restmenge fällt zurück; gilt für alle Slots außer Slot 10 – ohne Begründung), Anzeige `DESCRIPT/COLOR/BGCOLOR/FGCOLOR`. Hilfsaktionen: `regcodeAction` (Typ-Standardwerte), `guestAction` (Partner-Vorbelegung/Farben), `colorAction`, `changePriceAction/getPricePerDay`.

**F-RES-081 Kontingent-Tage und Umrechnung** – `s_quota_d`: je Tag `QUOTA_0..17` (Einheiten je Slot), plus Float-Parameter `FLOAT<i>` (% der freien Kapazität; 0 = fest), `FLOATMIN` (≥10 Untergrenze; 1–9 Rundungsschritt `floor(q/min)*min`), `FLOATMAX` (Obergrenze), `FLOATREST` (Reserve, zugleich Startwert eines 2. Durchlaufs mit negativen Ergebnissen = Überbuchung), `LEAD<i>` (Tage vor Anreise ab denen der Float aktiv ist; 0 = immer). Slot i hat `QNAM_i` (leer = unbenutzt), `QNBO_i` (`*` oder `/`) + `QNB_i` (Betten je Einheit → `BEDS`), `QRTO_i` + `QRT_i` + `QRTYPE_i` (Zimmer je Einheit → `RT<n>`). Beispiel 10 Einheiten × 2 Betten = BEDS 20. Ergebnis auf 3 Nachkommastellen gerundet, max 9999,999, min 0 (oder −9999 bei erlaubter Überbuchung). 12 Slots (18 mit Setting `rtexweb`). `Cf_quota::quotaToReser`, `children()` (Speichern → je Nacht `s_reser_d` anlegen/aktualisieren), `updateAllFloats/computeQuotasPerDay` (~370 Zeilen; berechnet Floats = verfügbar × FLOAT/100 mit Min/Max/Reserve, Rückkopplungsschleife `needReduce`: reduziert Slots bis stabil, weil die geschriebene Quote selbst die Verfügbarkeit ändert; 5× `quotaToReser`), ausgelöst vom Quota-Dialog (`floatAction`) und dem Internet-Kanal-Cron. Kanal-Import (`m_internet`) verringert `QUOTA_i` und berechnet `s_reser_d` neu. Dialog-Zustand pro Fenster im Session-Pool `CQuotasManager` (`dlg`); Speichern schreibt alle Tage, außer die Maske wurde über `checkIfNewSelect` registriert (dann nur seit Öffnen unveränderte Tage übersprungen); Kapazitätsanzeige im Grid `quota_d_grid` mit optionaler Freebeds-Berechnung (`calcFreebeds`), `changeButton` (Wochentagsmuster/Mengenänderung in Spalten setzen).

**F-RES-082a Kontingent im Kalender** – `processQuotasRow/ExpandedRow/processInternetQuota` in `CCalendar` (Kontingentzeilen ohne Gast; Zimmer, die von Kontingent belegt sind, `Q_OWN`/`Q_OTHER` im Zimmergitter: eigenes Kontingent bevorzugt, fremdes gesperrt; bei Verfall `QDAYS/QHOURS`).

**F-RES-082b Kontingent-Optimierer (m_optimize)** – Dialog "Kontingente nach Regel optimieren" (Code `rule`): ruft nichts mehr auf (Optimierungsaufruf auskommentiert), in keinem Menü – tot.

**F-RES-082c Kontingent-Zuordnung bei Reservierung** – Reservierungstyp-Flag Pos 49 `REDUCE_Q` ('N' nimmt nicht vom Kontingent; 'U' = unverbindlich/Sonderstatus, zeigt ST_RB* 'U'); `readRegcode` stempelt `QUOTA='0'` (als INT 0 statt String '0' – Inkonsistenz) bei Typ-Flag Kontingent.

### 2.7 Optimierung der Zimmerverteilung (OR-Tools) – `RoomAllocationController`, `lib/roomAllocation`, `docker/or-tools-flask`

Architektur: Browser (React-Dialog in Tab 22, `javascript/src/roomAllocation/`) ↔ PHP-Controller ↔ Python-Solver (Flask in Docker, CP-SAT). PHP lädt das Szenario aus der DB (`RoomAllocationScenarioLoader`), serialisiert über `SolverPayloadBuilder`, fragt Job-Status per Polling alle 2,5 s (zustandslos). Details: `docs/room-allocation.md`, `docs/plans/*`.

**F-RES-090 Szenario laden** (`loadScenarioAction:67`) – Firmenschlüssel + Zeitraum (Default: ein Jahr um heute); liefert Zimmer (mit `blockedNights`, `forcedGenders`, `spareBedCount`), Bedarfe ("Demands" = Pfad-Zimmerbuchungen), aktuelle Zuweisung, Bewertung (Score oder Problemliste), Sperrgründe, Zimmerlisten-Vorlagen. Optional `optimizedAssignments` zur autoritativen Neubewertung nach Lauf.

**F-RES-091 Bewertung/Probleme (Assessment)** – entweder Score oder Problemliste (exklusiv). Problemtypen: `missing_assignment`; `incompatible_unit` (Gründe `blocked_period`, `outside_assignment_template`, `too_small`, `too_big`, `unknown_room`); `incompatible_company` (Gründe `overlapping_stays`, `gender_mismatch`, `over_capacity`). Score = Σ Demand-zu-Zimmer-Score (Vorlagenscore je Nacht − Füllbettstrafe, nur innere Nächte; erste/letzte Fensternacht = Kontext), Nachbarschaftsbonus (Ende und Anfang am selben Tag im selben Zimmer; Schlafsaal-Variante = 2×`adjacencyBonus`+1 nur bei kompatibler Gesellschaft), Raum-Nacht-Score (`dormRoomNightPenalty` je Nacht mit Schlafsaalnutzung, einmal pro Nacht), Gruppenscore (`extraFloorPenalty` über Demands mit gleicher `groupId`), Basis-Score (fixierte Demands). Alles Scoring lebt im Python-Solver (`solver/scoring/`).

**F-RES-092 Reparatur (`repairAllocationAction:129`, `/scenarios/repair`)** – Ein Aufruf behebt EIN Problem (Python, ohne CP-SAT); wiederholtes Klicken ("Repair"-Button wird zu "Optimize", sobald keine Probleme bleiben). Zug nur akzeptiert, wenn Vetos verschwinden und keine neuen entstehen (`try_move`). Nicht verschiebbar: gesperrte oder außerhalb der Auswahl liegende Demands. Für nicht behebbare Probleme liefert er `notRepaired`-Begründungen (gesperrt / außerhalb der Selektion / kein freies passendes Zimmer / nur durch Mehrfachzug lösbar). Schreibt nichts; Übernahme über "Apply".

**F-RES-093 Optimieren (`startOptimizationAction:154`, `/jobs`)** – Eingaben: Firma, Zeitraum, optional `roomIds` (Teilauswahl), aktuelle `assignments`, Timeout, `optimizeDorms`. Solver verweigert (HTTP 400), solange Probleme bestehen. Pipeline: `RoomAllocationProblem.from_json` → Normalisierung auf Unit-Scores → ModelBuilder CP-SAT mit Ausschluss-Cliquen (Demands, die nicht in dasselbe Zimmer dürfen) und Symmetriebrechung (äquivalente Demands) → SolutionCallback meldet Zwischenlösungen → `minimize_moves` setzt Verschiebungen ohne Scoregewinn zurück (Referenz = die gesendeten Assignments). Fortschrittslog (Zeitstempel je Verbesserung), Poll `pollOptimizationAction:226`, Abbruch `cancelOptimizationAction:261`. Wire-Strenge: unbekannte Payload-Schlüssel → 400.

**F-RES-094 Schlafsaal-Optimierung (`optimizeDorms`)** – statt CP-SAT `DormOptimizer`: gierig in zwei Phasen (Einzelzüge mit größtem Gewinn bis keiner mehr gewinnt; dann erstes Zugpaar, dessen Kombination gewinnt), Zeitlimit; Ziel: Schlafsaal-Demands in weniger Räumen bündeln (`dormRoomNightPenalty`). CP-SAT fixiert Schlafsaal-Demands.

**F-RES-095 Schlafsaal-Betten neu vergeben (`assignDormBedsAction:192`, `DormBedAssigner`)** – nach Übernahme von Zimmerzügen: ändert nur kollidierende Bettnummern der späteren Anreise, jeweils niedrigstes durchgehend freies Bett; Aufenthalte, die vor dem Zeitraum anreisten, eingecheckt sind oder ausgegebene Schlüsselkarten haben, behalten ihre Betten; Kollisionen unter ihnen, nicht passende Aufenthalte und fremd gehaltene Reservierungen werden als Konflikt gemeldet und bleiben stehen. Auch als Button im Dialog/Problemdialog.

**F-RES-096 Sperrgründe (Locked demands)** – `fixed` (s_reser_rb.FIX), `checkedIn`, `outsideOptimizationPeriod`, `reservationType` (Reg-Code beginnt nicht mit '2'), `lockedRegCode` (Konfig-Liste), `rtypeUnattributed` (Pfad per Zimmertyp `*rtype` verteilt, Vorlage nicht rekonstruierbar), `mixedGuestCategories`, `spareBedsUsed` (Überlauf im Rahmen der Zustellbetten), `dormRoomOverCapacity`, `dormFillBeds`, `lockedViaDormFillBeds`. Eingecheckte Buchungen haben nie Probleme.

**F-RES-097 Zuweisungsvorlagen / Zimmerkompatibilität** – Solver kennt keine Zimmertypen: PHP entfaltet Zimmertyp-Kompatibilitätsmatrix (Konfig `roomTypeCompatibility`, Score je Typ-Paar, Eigentyp implizit 0) und die Zimmerlisten der `s_roompa`-Vorlage in "Assignment Templates" (`id → {name, roomScores}`): ohne Liste Typ-Template `room-compatibility-<typ>`; Präferenzliste (ohne `*STOP`) hebt gelistete Zimmer um `preferredRoomBonus`; bindende Liste (`*STOP` nach mind. einem Eintrag) = explizites Template mit exakt den gelisteten Zimmern; Schlafsaal-Demand unter bindender Liste mit Geschlechtscode wird wie Präferenz behandelt. `*rtype`-Pfade (je Zimmertyp eigene Engine-Läufe): alle Buchungen gelockt (bis die platzierende Vorlage gespeichert wird). Seeding der Matrix: `proposeRoomTypeCompatibilityAction:288` (Sicherheitslevel 99, nicht im Menü).

**F-RES-098 Schlafsaal-Nachfrage/Geschlecht im Solver** – Demand-Gender ∈ {male, female, mixed, unknown, none}; abgeleitet aus Gästezahl je Kategorie B1..B6 und Code `sex` (nie aus `s_reser_rb.SEX`); `unknown` bei fehlender Aufschlüsselung, Kategorie ohne Geschlecht (Busfahrer) oder wenn Summen ≠ Betten; `mixedGenderAccepted` = `s_reser_rb.MIX` (immer wahr für mixed/unknown). Regel (`DormDemandCompatibility`): zwei Schlafsaal-Demands kompatibel, wenn gleiches bestimmtes Geschlecht oder beide Mischbelegung akzeptieren; Einwand trifft die Seite, die Mischung ablehnt (strenger als Alt-Engine). Privatbuchung duldet nie Gesellschaft (`ExclusiveRoomComponent`); `DormCapacityComponent` (Betten > Kapazität). Erzwungenes Zimmergeschlecht je Nacht (`s_rstatus G`) wird geladen, aber noch von keiner Regel gelesen. Fill-Beds-Demand: Buchung mit weniger Gästen+Füllbetten als Zimmer bekommt 2 Demands (eigene + `fill-<id>`, gesperrt).

**F-RES-099 Zustellbetten und `maxFillBeds`** – Überlauf bis `SPAREBED` nur im ursprünglichen Zimmer legal (kein `too_small`), nie als Planziel; `maxFillBeds` lässt keine Verschiebung in Zimmer mit mehr leeren Betten zu (außer Ursprungszimmer).

**F-RES-100 Nächtlicher Lauf** – `cronMisc/runNightlyRoomAllocationOptimization` (externer Scheduler, parameterlos, globaler Named-Lock) führt die in `room_alloc`-Konfig gelisteten `nightlyRuns` nacheinander aus (`repair`: bis keine Probleme/kein Fortschritt/Zeit; `private`, `dorm`: Optimierung mit Timeout; `from/to` Tage ab lokalem Datum, `rooms`-Filter buildings/floors/roomTypes; mehrere `periods` × `roomFilters` kombinierbar), wendet Züge pro Pfad an (`RoomMoveApplier`, `RT_CHANGE_KEEP`), vergibt Schlafsaalbetten nach, schreibt Digest in `logs/room-allocation-nightly.log`, Mail an `nightlyReportRecipients`, Betreff "attention needed" bei Nicht-Erfolg. Stays nur innerhalb des Laufzeitraums beweglich (aneinanderstoßende Perioden verschieben nie über die Grenze; Überlappung nötig).

**F-RES-101 Konfiguration (`RoomAllocationConfig`)** – pro Firma JSON: `solverUrl`, Scoring (`fillBedPenalty`, `adjacencyBonus`, `roomTypeCompatibility`, `floorPenalty`, `preferredRoomBonus`, `maxFillBeds`, `dormRoomNightPenalty`), `lockedRegCodes`, `fakeSolver` (Test), `nightlyRuns`, `nightlyReportRecipients`; fehlerhafte Typen → Gesamtablehnung.

### 2.8 Kiosk (Roommatik) – Selbst-Check-in-API (`roommatik.php`, `lib/kiosk`)

REST unter `/roommatik` (Router Bramus), Authentifizierung per Header API-Key + Kiosk-ID gegen Code `kiosk`/`kioskpos`/`kioskpay` (Zugangsdaten gehören in die Konfiguration, NICHT in den Neubau-Code). Benutzer `*KIOSK`.
**F-RES-110** `GET /dateTime`; **F-RES-111** `GET /reservations?bookingCode&arrivalDate&guestLastName` (Suche); **F-RES-112** `GET /reservations/{id}` (Details inkl. Zimmerstatus; Id = Reservierung+Pfadposition); **F-RES-113** `POST /reservations/{id}/guests` und `DELETE …/guests/{n}` (Teilnehmer/Meldeschein-Daten, `s_reser_pa`); **F-RES-114** `POST …/guestDocuments` (Ausweisdokumente); **F-RES-115** `PUT/DELETE …/rooms/{room}/checkIn` (setzt `s_reser_rb.CHECKIO='1'`, berechnet Pfad-CHECKIO als Minimum, optional Anreisezeit=jetzt (`adjusttime`), erzeugt pro Bett eine bereits ausgegebene Schlüsselkarte `s_card` mit 40 Zonen, wenn `createKeys`; Raum muss "READY" sein (DIRTY/PROBLEM nur mit `allowDirtyRoom/allowProblemRoom`); Einzelraum-Check-in nur wenn `checkinext='Y'`); **F-RES-116** `POST …/payments` (Zahlung gegen Offset-Konto je Zahlungsart); **F-RES-117** `PUT/DELETE …/lock` (Reservierungssperre).
Sperrgründe Check-in (`ProductionKioskCheckInValidator`): `tooEarly` (Hausdatum < Anreise), `moreThanOnePath` (außer `allowMultiplePaths`), `multipleOpenInvoices` (außer erlaubt), `doNotRentList` (Blacklist, es sei denn Whitelist-Flag am Gast), `unsupportedReservationType` (Reg-Code beginnt nicht mit '2').

### 2.9 Veranstaltungs-/Programm-Events (`s_reser_event`, `lib/schedule`)

**F-RES-120** Events je Pfad (`s_reser_event`: Paket `PACK`, Attraktion `ATTRACT`, Titel, Datum, Start/Ende, Fahrzeit `TRIPTIME`, Personen `NUMBERAT`, `LOCKED`, Bestell-/Gutschein-IDs `ORDERID/VOUCHERID`): lesen je Pfad/Zeitraum, setzen (JSON per `php://input`, Validator `ReservationEventValidator`), Druckansichten (Programmplan der Reservierung `reservationSchedulePrintViewAction:187`, Event-Kalender `eventCalendarPrintViewAction:219`), **Bestellung bei Lieferanten** (`orderEventsInTimePeriodAction:255`, Bericht `OrderEventsReportData`, `EventVoucherReportData`, `EventDirectionsReportData`, `ScheduleItineraryReportData`). Bei Änderung der Anreise werden Events um dieselbe Tagesdifferenz verschoben; bei Änderung der Nächte außerhalb liegende Events entfernt (`setArrival/setNights`). Sperre über `CLockHelper::assertReservationLock` (vergleicht Benutzer/Sitzung nicht – Lücke).

### 2.10 Einmal-Migration und Sonstiges

**F-RES-130 `w_rbresy`** – Einmal-Migration aus Fremdprogramm "resy" (Level 99; Kunden-hartkodiert; `mode=DEL` truncatet ohne Rückfrage alle Firmen) – für den Neubau irrelevant, nur als Importquelle-Beispiel.
**F-RES-131 `s_move`** – Buchung von Journalposten (Rechnung/Zahlung) – gehört zu Abrechnung (Bereich 03?), hier nur erwähnt.
**F-RES-132 `reservations.php`** – einfacher Einstieg `viewAction` + `getIdentAction` (liefert Ident zu REG); wohl für Verlinkungen/Reports.

## 3. Daten

### 3.1 Tabellen (Altname → Bedeutung); alle Schlüssel beginnen mit `ORG char(3)` + `FIRM char(3)` (Mandant/Haus), Texte `utf8mb3_bin`

| Tabelle | Schlüssel | Inhalt / wichtige Spalten |
|---|---|---|
| `s_reser` | ORG,FIRM,IDENT(17) | Kopf. `REG`(10, sichtbare Nr.), `QUOTA`, `REDUCE_Q`, `STORE`, `REGCODE`(2)=Reservierungstyp, `REGCODE_O`, `GUEST_R` (Hauptgast/Kunde, 10 Zeichen rechtsbündig), `GUEST_G` (Gruppenleiter/Kontakt), `GUEST_I` (Rechnungsempfänger), `*_RCO/_GCO` (Kontakte), `MATCH1/2/3`, `ARRIVAL/DEPARTURE` (datetime, aus Pfaden aggregiert), `NIGHTS`, `ALT_ARRIVE/ALT_DEPART`, `INQUIRY` (Anfragedatum), `SPLIT`, `NUMBER`, `N1..N6`, `COLOR/FGCOLOR/BGCOLOR`, Status `ST_CONF(+D)`, `ST_PINAD1/2`, `ST_CANCEL`, `ST_EXPIRE`, `ST_CREDIT`, `ST_WAIT`, `ST_INVOICE`, `ST_TEXT/ST_LETT_CR/ST_LETT_CU/ST_AGREEM` (Brief-/Vertragsstatus), `ST_RBRTYPE/ST_RBBED/ST_REORG`, Fristen `CANCELD/W/L, CANCELD1-3, CANCELP1-3, EXPIRE/EXPIREL, CREDITDUE/L`, Anzahlungen `PINAD1-3(+D,C,L)`, `CREDITOPEN`, `MEMO`, `TEXT`, `HISTORY`, `IN_MAIL` (Mailverlauf), `BOARDINFO/BOARDSTORE`, `INCLUSIVE/INCPRICE/INCDES`, `RUSER01..10, 21..25` (freie Zusatzfelder), `COUNT` (Anzahl Pfade), `OVERBOOK`, `BDATE` (Buchungsdatum), `CANCELLED` (Stornodatum), `GUARANTEE`, `GUESTCODEP`, `TYPE42..49`, `AUTHAMOUNT/AUTHID/AUTHTOKEN`, `RESERPAY`, `JAUTO/JNUMBER/BILLED` (Rechnung), `SEATPLAN`. |
| `s_reser_p` | …,IDENT,POSITION | Pfad. `COUNT`, `CHECKIN/CHECKIO`, `ARRIVAL/DEPARTURE/NIGHTS`, `NUMBER/NUMBERBOOK`, `BEDS/BEDSBOOKED/BFILL/SPAREBEDS`, `SPLIT`, `N1..6/B1..6/R1..6` (Soll/gebucht/in Zimmer je Kategorie), `D12/D34/D56(+R)` (Paare/Einheiten), `BOARDTYPE/BOARDSTART/BOARD1..8/BOARDINFO`, `PATHINFO`, `RTR/RTB/RTEX/RTI/NBRT/SPRT 1..25`, `DOWLOCK` (Wochentagssperre Bitmaske), `INT_ARR/INT_DEP` (interne An-/Abreise), `CHILDREN1..9`, `QDAYS/QHOURS`, `RT_NAME` (Vorlagenname bzw. `*rtype`), `PRIVATE`, `MIX`, `INCL`, `ST_RBRTYPE/ST_RBBED`. |
| `s_reser_rb` | …,POSITION,ROOM | Zimmerbuchung (kein Datum! gilt für alle Nächte des Pfades). `RTYPEUSED` (Abrechnungstyp), `BEDS/BFILL/B1..6`, `SEX` (1 m,2 w,3 gemischt/unklar), `INFO` (Bettnummern), `CHECKIO`, `MATCH1R` (Gastnamen je Bett), `FIX`, `MIX`, `VIP`. Sekundärschlüssel (ORG,FIRM,ROOM). |
| `s_reser_d` | …,POSITION,REGDATE | Tagesbelegung (Basis der Verfügbarkeit). `QUOTA`, `REDUCE_Q`, `REGCODE`, `REGSTAT`, `NUMBER/NUMBERBOOK`, `BEDS decimal(8,3)`, `N/B 1..6`, `RT1..25`, `QDAYS/QHOURS`, `GUEST_R`, `REG`, `MATCH1`. |
| `s_reser_bo` | PKEY | Verpflegung je Tag/Mahlzeit (Bereich Verpflegung). |
| `s_reser_a` | …,IDENT,REGDATE,ARTICLE | Aktivitäten je Tag (`NUMBER`, `PACKNUM`). |
| `s_reser_cr` | …,IDENT,PERIOD1,PERIOD2,CROOM | Konferenzraumbelegung, `OWN01..64` Slotbelegung, `SLOTSTART/END`, `SEATPLAN`, `CRPERSONS`, `CANCELCR`, `HIERARCHY`. |
| `s_reser_pa` | …,IDENT,NO | Teilnehmer/Meldeschein-Daten je Pfad (Name, Adresse, Nation, Geburt, Dokument, Diät, Zimmer, `PCHECKIO`, Einwilligung `CONSENT`) – Bereich Gäste/Front Office. |
| `s_reser_pr` | ITEMID | reservierungsindividuelle Preise (Bereich Preise). |
| `s_reser_event` | ID auto | Events/Programmpunkte je Pfad. |
| `s_reserlog`, `s_reserlog_archive` | PKEY | Änderungsprotokoll (TABLE, TRANTYPE, PREVIOUS/CURRENT longtext, DEPARTYYMM für Archivierung). |
| `s_dates` | …,IDENT,DATETYPE,TERMDATE,PKEY | Fristen/Termine (Typen 05,10,15,17,20,25,30,95), `CLOSED` ('O' offen/'X' erledigt), `TERMINFO`, Mahnstufe. |
| `s_room` | ORG,FIRM,ROOM(9) | Zimmer inkl. Gültigkeitsvarianten (s. F-RES-050). |
| `s_croom`, `s_croom_p`, `s_croom_s` | CROOM(20) | Konferenzräume, Bestuhlung, Teilräume. |
| `s_roompa` | DESCRIPT(30) | Zimmerzuweisungs-Vorlagen (s. F-RES-064). |
| `s_closed` | DFROM | Schließzeiten. |
| `s_days` | DDAY | Sondertage. |
| `s_rstatus` | RSTYPE,ROOM,REGDATE | Haus-/Zimmerstatus (s. F-RES-040). |
| `s_inquiry` | REG | Katalog-/Informationsanfragen. |
| `s_quota`, `s_quota_d` | IDENT / IDENT+REGDATE | Kontingentvertrag/-tage (s. 2.6). Tote Spaltenfamilien: `AR<i>`, `BED<i>`, `ENSUITE<i>`, `RTYPEHW<i>` (0..11), `QROOMS<i>` (0..8) – nie referenziert. |
| `s_unit`, `s_unit_quota` | UNITID | Zimmerbündel für Web/Kontingent. |
| `w_quickres` (u. a. `w_quota`, `w_roombed`, `w_croom…`) | – | Arbeits-/Temp-Tabellen (Dialogzustand, CREATE TEMPORARY). |
| `c_code`/`c_code_d`/`c_label`/`c_check`/`c_genera`/`s_firm` | – | Konfiguration (Codes, Beschriftungen, Validierungsregeln, Systemeinstellungen, Firmenschalter). |

### 3.2 Status-/Code-Werte
- `QUOTA`: '0' = Kontingent, '1' = Reservierung (**invertiert**), 'I' = nur transient. Im Code teils als INT 0 geschrieben.
- `REDUCE_Q`: 'N' = reduziert Kontingent nicht; 'U' = unbestätigt (setzt ST_RB* auf 'U'); sonst reduziert; Typ-Flag Pos 49.
- `STORE`: 'Y' belegt Kapazität (`s_reser_d`).
- `ST_CONF`: 'N' offen, 'Y'/'Z' bestätigt, '' keine Bestätigung nötig. `ST_CANCEL`, `ST_EXPIRE` ('Y' Anreise-relativ / 'O' Anfrage-relativ), `CANCELL/EXPIREL/CREDITDUEL`: 'X' = manuell gesetzt (nicht neu berechnen).
- `CHECKIO` (Pfad und Zimmer): '' offen, '1' eingecheckt, '8' ausgecheckt, '0' und '*' Sonderzustände (bedeutung im Menü konfigurierbar `popup017_*`; `*` taucht auch als Stop-Sentinel bei Mahnungen auf).
- `ST_RBBED/ST_RBRTYPE`: ''/1/2/'U' (s. F-RES-066).
- `SPLIT`: 'O' ungeteilt, 'X' nach Kategorien; `PRIVATE`: 'X' privat, 'O' = Opt-out Auto-Füllbetten; `MIX`: 'X' Mischung erlaubt, 'O' nicht.
- Zimmer-Gender-Zustandscodes im Speicher (nie persistiert): 1 m, 2 w, 3 gemischt, 4 offen, 5/6 Kandidat gemischt, 7 Tagesweise Konflikt, 8/9 nur gemischt-m/w zubuchbar.
- `s_rstatus.RSTYPE`: H,G,R,RS,S,C,A,B (s. F-RES-040). `SEX` decimal(1).
- Reservierungstyp-Gruppen: Erstes Zeichen von `REGCODE` = Gruppe; '2…' = zimmerzuweisbare/verbindliche Typen (Optimierer, Kiosk).
- `DATETYPE` s. F-RES-011. `HOUSETYPE2` Pos 4: 'Z' = Hotel/Zimmervermietung (Zimmer als Einheit), 'K' = Betten/Hostel (Pfade `NBRT` pflegen), 'Z' Pos3 = Zimmer vs. Betten Zählweise.

### 3.3 Beziehungen
Reservierung 1—n Pfad (POSITION 1..COUNT) 1—n Zimmerbuchung (ROOM) und 1—n Tageszeile (REGDATE) je Pfad; Zimmerbuchung n—1 `s_room` (nur Basisnummer, Varianten über Datum); `s_reser.GUEST_R` → `s_guest` (ggf. firmenübergreifend über `ORGC/FIRMC`, "Gästefirma"); Kontingent → Partner `GUEST_R` + Tageszeilen in `s_reser_d` mit eigener `IDENT` (Q…) und `POSITION 1`; Zimmerliste/Vorlage `s_roompa.DESCRIPT` ← `s_reser_p.RT_NAME`.

### 3.4 Auffälligkeiten
- Namenscodierte Spalten statt Relationen: `RTR1..25`, `RTB1..25`, `RTEX1..25`, `RTI1..25`, `NBRT1..25`, `SPRT1..25`, `RT1..25` (s_reser_d), `QUOTA_0..17` mit `QNAM_i/QNB_i/QRT_i…`, `N1..6/B1..6/R1..6`, `OWN01..64`, `BOARD1..8`, `RUSER01..25`, `PINAD1..3` – im Neubau normalisieren (Zeilen statt Spaltenfamilien).
- `s_reser_rb` ohne Datum: Zimmerwechsel nur über neuen Pfad.
- `s_room.ROOM` char(9) mit Varianten-Suffix; `s_room.RT` wird redundant zu `RTYPE` geführt (Base-36). `s_room.FILL` tot.
- `NUMBER` in `s_reser` = Summe der Pfade (nicht Gruppengröße: 3+2 Gäste → 4?), `NIGHTS` aus Min/Max; `ARRIVAL/DEPARTURE` sind datetime, an vielen Stellen `0000-00-00` als Nullwert.
- Währungs-/Mengenspalten teils `decimal(8,3)` für Zimmerzählungen; `BEDS` decimal(8,3) (Bruchteile durch Kontingentfaktor "/").
- `INFO`-Bettenkodierung `/NN` ab 10; Parser uneinheitlich (NTAK-Export nur bis 9).
- Mehrere identische Ableitungen von `SEX` in drei Klassen.
- Zeitzonen: Anzeige-Datum über `s_firm.TIMEZONE`; manche Stellen nutzen UTC (`gmdate`).

## 4. Schnittstellen / Jobs des Bereichs

- **Optimierer-Solver**: HTTP-JSON-API des Flask-Dienstes (`/jobs` POST/GET/DELETE, `/scenarios/score`, `/scenarios/repair`); Docker-Image, Deployment-Skripte (EC2/Lambda/intern); URL per Firmenkonfig `room_alloc.solverUrl`. Für den Neubau: separater Dienst oder interne Implementierung entscheiden (Frage 7).
- **Cron** `cronMisc/runNightlyRoomAllocationOptimization` (extern geplanter HTTP-Aufruf), Log-Datei, Mail-Digest.
- **Internet-/Channel-Kontingente**: `m_internet` (XML-Download "ASSD Middleware"), reduziert `QUOTA_i`, Float-Neuberechnung; legt Reservierungen an (`createReservation`/`modifyReservation`, Zimmerzuteilung per Vorlage oder explizit mit `roomallocation` 'Y'/'D', `roomfix`).
- **JSON-API** `controllers/api.php` (`createReservation`, Raw-Modify via `changeField`) – Bereich API; nutzt dieselbe Zimmer-Engine (Überbuchungs-Retry).
- **Kiosk-REST** (Roommatik), s. 2.8; Konfig aus `c_code` `kiosk`, `kioskpos`, `kioskpay`.
- **Schlüsselkarten** (`s_card`, Lock-Systeme, WCI) und **NTAK-Export** (ungarische Meldung je Bett) lesen `s_reser_rb.INFO`/Zimmer – Bettnummern sind externe Identifikatoren.
- **FIAS/PhoneAPI** bei `setCheckio` (Setting `phoneapi='Y'`): Check-in/-out-Nachricht an Telefonanlage (`FiasGateway::send`, statisch).
- **KI-Anfrage** im Verfügbarkeitstab (OpenAI/Gemini, API-Key aus Code `aiapi/chatgpt`; im Quelltext standen Schlüssel – nicht übernehmen, siehe Abschnitt 5).
- **Exporte**: CSV der Verfügbarkeit (Tab 04), Druckansichten Programmplan/Event-Kalender, Berichte `OrderEvents/EventVoucher/EventDirections/ScheduleItinerary`, `a_reports` (Code als eval-PHP).
- **Pickup/`s_pickup`** (Nachbuchungen/Abgleich für Tagesabschluss/Fibu) bei Speichern/Löschen.
- **Gästesync / CRM / Anonymisierung / Löschjobs** in `CronMiscController` (`LhaDeleteOldReservations`, `aoMarkReserForAnonymisation`…) – DSGVO-Bereich, nicht hier analysiert.

## 5. Schwächen / Fehler im Altsystem (aus Code und den "looks wrong"-Listen des Altrepos)

**Sicherheit**
1. `eval()` auf Konfigurationsstrings (Freiplatz-Formeln `regcodef`, `c_check`-Funktionen, `a_reports.CODE`) – teils mit `SaferEval`-Filter.
2. SQL-Injection-Muster: `searchGrid` (`sField` unescaped) in s_closed, s_days, s_quota, s_dates, s_inquiry, s_croom; `order`-Parameter in ORDER BY; `s_croom` DELETE mit Raumname in Hochkommas; `w_move`-Report-SQL; Kalender-Zimmerstatus (Raum/Tag unescaped); `a_dates` (`type`, `order`).
3. `s_dates` save/delete ohne Mandanten-/Typprüfung (jeder Termin jeder Firma änderbar); `getOccupiedRoomsByGuestAction` ohne Org/Firm; `a_dates.updateRec` schreibt beliebige Spalte.
4. `CronController` lässt jeden Aufrufer als Level-99-Benutzer zu; `w_rbresy mode=DEL` truncatet alle Firmen; `m_optimize` hinter keinem Menü, aber jedem Angemeldeten aufrufbar; `proposeRoomTypeCompatibility` nur über Level-Prüfung.
5. API-Schlüssel (Google/OpenAI) und CRM-Client-Secret im Quelltext/in der Historie; Zugangsdaten sogar in Markdown-Anleitungen. Im Neubau: ausschließlich Secrets/Env.
6. `updatePriceAction`: beliebiges `confirmed` umgeht Sperre; `CLockHelper::assertReservationLock` vergleicht Benutzer/Sitzung bei gleichem Dialog-ID nicht.
7. `m_room` (GET) schreibt (legt Systemvorlage an); Kalender `labelRoomAsTouched` etc. schreibend ohne CSRF-Konzept sichtbar.

**Fachliche/Datenfehler**
8. Hartes Löschen von Reservierungen inkl. Journal/Statistik (kein Storno-Nachweis, GoBD-kritisch); `delete` zählt Position nach dem Löschen (immer −1).
9. Verfügbarkeit hängt am Zusammenspiel Tagestabelle ↔ Zimmerbuchung: `Cf_freebeds` zählt Zimmer von Typ vs. Betten uneinheitlich ("Andreas: this is wrong, breaks mixed setup"), Release-Vergleich `QHOURS` (Zahl) gegen `date('H:i')` (String) falsch ('5' ≤ '14:30' nie wahr); `calculateNew` vergleicht mit Array; `calcQuota` liest `QUOTA_ST` nicht; `getBlocks` baut CAssd aus nie gesetzten Properties; Rückkopplung Kontingent↔Verfügbarkeit in `computeQuotasPerDay` (370 Zeilen, kaum getestet; nutzt noch 15 statt 25 Typen; `checkAll()` tot; tote Spaltenfamilien).
10. Kalender: ein Zimmer zeigt pro Nacht nur eine Reservierung (zweite ändert nur Geschlecht), Doppelbelegung nur visuell; `getUsedBedsForPeriod` ignoriert Release/REDUCE_Q; Kontingent in unbekanntem Zimmer füllt Zeile 0; ein Haus-geschlossen-Tag setzt alle Zimmer auf 'X'; Betten ≥ 10 inkonsistent (`/9` vs `/10`, vertauschte `strpos`-Argumente).
11. Bettnummern: keine serverseitige Kollisionsprüfung (manuell, Verschieben, Kanal-Import, Drag&Drop); Zimmer-Verschieben vergibt keine kollisionsfreien Betten; Schlüsselkarten werden nie neu ausgegeben/widerrufen; w_move übergibt Anzahl als Bettschlüssel.
12. Geschlechtertrennung: nur beratende Prüfung (`overbook6` konfigurierbar), nur für Aufenthalte ≤ `SHOWF_R` Nächte, Alt-Engine setzt ungerade/gerade Kategorie = m/w fest (ignoriert Konfiguration), `rtypeFilter` wird im Lauf nie zurückgesetzt; Zimmer-Geschlecht `s_rstatus 'G'` wird im Kalender mit RSTYPE 'H' gelesen (Overlay wirkt nie); drei duplizierte SEX-Ableitungen (Bug: Füll-only-Zeile = SEX 1).
13. `CRoomres`: Komparator-String-Konkatenation in `sortByKey`/`strcmp` (PHP-8-Sortierung ändert Reihenfolge), `allocateCmdChange` persistiert `s_firm.ST_ALLROOM='X'` dauerhaft, `setSpecial` prüft RTR1 25-mal, `aChange` kann fremd belegte Zimmer buchen, Paare + `*STOP` schlagen fehl, fehlende Vorlage → Boolean-Zugriff, `buildRoomArray` schneidet 6 Zeichen ("\r\n"-abhängig).
14. `Cf_rb::resdcreate` verwirft/erzeugt Tageszeilen jedes Mal neu (Update-Zweig toter Code); `arrdep` setzt Reservierungs-`NIGHTS` aus Min/Max; Path-Only-Split vergleicht nur die Nächtesumme; `setCount` überschreibt Reservierungs-An/Abreise mit denen des aktuellen Pfads; `splitReservation/mergeReservation` schreiben WDATE/CDATE im Format `Y-md-d`; Kopf `NUMBER`-Aggregation falsch bei ungleichen Pfaden.
15. Check-in: `updateCheckData` verweigert auch den eigenen Lock; Sentinel-Fälle ('0', '*') werden in Listen unterschiedlich behandelt (`empty('0')`); Batch-Check-out von Abreisen nur wenn bezahlt oder `nobill`; Zimmerberührung/Zimmerwechsel nach Check-in prüft nur wenn Label `msgbox281` existiert (sonst still ohne Prüfung).
16. Stammdaten: Zimmer kann nach der ersten Buchung nie gelöscht/typgeändert werden (kein Datumsbezug); Duplikatprüfung gegen die Session-Firma statt Formularfirma; add/save ignorieren Fehler des Modells und melden Erfolg (s_room, s_croom, s_inquiry, s_dates verliert Termin nach Delete+fehlgeschlagenem Insert); `s_closed`/`s_days` Sortierung ohne Tiebreaker durch kaputtes `processOrder` (`strpos(..., 'DFROM' === false)`); Datum nicht durchsuchbar; Anfragen zählen/positionieren über alle Firmen, Zähler wird vor Prüfung verbraucht, Redirect auf falsch geschriebenen Controller `s_inqury`.
17. Zeitzonen: `m_rstatus` zählt Tage in 86400-s-Schritten (DST-Fehler); `a_dates` `REMINDD` in UTC; Schnellreservierung "heute nur bis 10:00 Serverzeit".
18. Doppelte Controller `a_calendar`/`a_dayview` (Kopie), Tab-Nummerierung versteckt falschen Tab, `a_calendar16` nie erreichbar; tote Methoden (`getAvailability`, `mixGenders`, `getAvailableBedForPeriod`, `m_optimize.startAction`, `makeGemeniRequest`, …).
19. UI-Zustand/Locking: gesamter Reservierungszustand in Session (CResManager) → Mehr-Tab-/Mehrbenutzer-Konflikte, "Please try to restart/relogin"-Fehler; Setter-Modell ohne Typen (`'NaN'`/`''` in Zahlenfeldern gespeichert).
20. Mehr als 25 Zimmertypen/ Typ 10+ als klein geschriebene Base-36-Buchstaben im Stay-Grid; Typ 'D' zählt ohne `rtex` in RTB13.
21. Schlafsaal-Optimierung: Bettnummern unveränderlich pro Pfad; Solver lehnt Optimierung ab, solange Probleme bestehen (zweistufiger Bedienablauf); Solver ignoriert erzwungene Zimmergeschlechter noch.
22. Mandantenfähigkeit nur über `ORG/FIRM`-Spalten in jeder Tabelle, teils manuell und inkonsistent in WHERE-Klauseln.

## 6. Empfehlung Neubau (Laravel 13 / Filament 5 / Livewire 4, DB je Haus)

**Entities (Haus-DB, `units` einheitlich für Zimmer/Betten)**
- `reservations` (Kopf: Nummer, Typ/Status, Kunde, Kontakt, Fristen als eigene Tabelle), `reservation_stays` (Pfad: von/bis, Pax, Kategorien-JSON/Tabelle, Verpflegung), `stay_unit_assignments` (Zimmer/Bett je Pfad mit Datumsbereich statt "ohne Datum"), `stay_guest_counts` (Pax je Kategorie als Zeilen, nicht N1..N6), `reservation_deadlines` (Typ: Bestätigung, Anzahlung, Option, Zahlungsziel, Warteliste), `reservation_history` (Audit; es gibt bereits Audit-Konzept in Phase 1).
- `reservation_statuses` statt positionscodierter `c_code`-CONTROL-Strings: Felder `blocks_capacity`, `is_allotment`, `requires_confirmation`, `deposit_required`, `cancellation_rules`, `option_rules`, `is_waitlist`, `counts_against_allotment`, `group`, `color`. Storno = Statuswechsel + `cancelled_at`, **nie Löschen** (GoBD, Audit).
- `unit_types`, `units` (Zimmer/Betten mit `valid_from/valid_to` als Gültigkeit statt Suffix-Varianten, Kapazität, Zustellbetten, Gebäude/Etage/Flur, Ausstattung, `is_dorm` explizit statt "dorm" im Namen), `blocked_periods` (s_closed + Zimmersperren + Problemmeldungen), `special_days`.
- `availability_days` (je Einheitstyp/Tag: Kapazität, belegt, Kontingent) als abgeleitete/verifizierbare Tabelle oder berechnete View; **Überbuchungssperre** transaktional (Phase 5).
- `allotments` (Kopf), `allotment_days` (Zeilen je Tag und Slot mit Einheitstyp und Menge), `allotment_rules` (Release-Frist Tage/Stunde, Float-Regeln) – keine 18 Spaltenfamilien, kein invertiertes Flag.
- `room_allocation_templates` (+ Items mit Zimmerlisten, Geschlechtsregel, bindend/Präferenz, Vorlage je Kategorie), `room_type_compatibility`.
- `unit_gender_overrides` je Nacht, `room_status_events` (Problem, gereinigt, geprüft, Aktion) für Housekeeping (Phase 11).
- `events/programme` (nur falls im Zielumfang), `inquiries`.

**Actions/Services (Fachlogik in `app/Actions/…`, von Filament/REST/MCP gemeinsam genutzt, D-R14)**
`CreateReservation`, `UpdateReservationStay`, `SplitStay`/`MergeStays`/`ExtendStay`, `ChangeReservationStatus`, `CancelReservation` (mit Fristen/Gebühren), `CheckAvailability`, `AssignUnit`/`MoveAssignment` (atomar, Konfliktprüfung), `AssignDormBeds`, `AutoAllocateStay` (regelbasiert), `ReserveAllotment`/`ReleaseAllotment`, `ComputeDeadlines` (Bestätigung/Anzahlung/Option/Storno).

**Weglassen/zusammenfassen**
- Weglassen: 12-/18-Slot-Quota-Spalten, `RUSER*`, `TYPE42..49`, `m_optimize`, `a_calendar16`, doppelte Controller, `resy`-Migration, `w_move` als eigenes Formular (→ Bulk-Aktion im Belegungsplan), `ST_REORG`, tote Spalten, KI-Tab (später optional), Kiosk (v2+).
- Zusammenfassen: 22 Kalender-Tabs → wenige Filament-Seiten: Belegungsplan (Zimmer×Tage, Drag&Drop), Tagesübersicht (An-/Abreisen/Inhouse), Verfügbarkeit nach Typ, Jahresübersicht; Verpflegungs-/Aktivitäts-/Konferenz-Tabs gehören zu Phase 7.
- Geschlechtertrennung/Schlafsaal als **harte, testbare Regeln** (konfigurierbar je Haus) statt beratender Warnung; ein einziger Geschlechtsableiter.
- Freiplatz-Formeln als strukturierte Regel (z. B. "1 je N Gäste", Max, Kategorie) statt eval.

**Zuordnung zu den Roadmap-Phasen**
- Phase 3 Stammdaten & Inventar: Zimmertypen, Zimmer/Betten (`units`), Sperren (`s_closed`, Zimmergültigkeit), Sondertage, Konferenzräume.
- Phase 5 Reservierungen & Gäste: Reservierung/Stay/Status/Fristen/Storno-Regeln (Storno ggf. v2: "Stornoregeln später"), Verfügbarkeit ohne Überbuchung, Bettzuweisung, Gruppen + Rooming-List, Check-in-Status (Grundstufe).
- Phase 6 Gruppen-Zimmerbelegung: Vorlagen, Auto-Verteilung, Geschlechter-/Schlafsaalregeln, Reparatur/Optimierung (Solver-Entscheidung: zunächst regelbasiert + einfacher Lokalsuch-Algorithmus in PHP; CP-SAT als optionale Erweiterung wegen 2-GB-Constraints und fehlender Python-Pflicht).
- Phase 8 Kalender & Tagesübersicht: Belegungsplan, An-/Abreiselisten, Tagesübersicht, Jahresansicht, Zimmerstatus-Anzeige.
- Phase 9 Front Office: Check-in/-out, Zimmerstatus (bereit/schmutzig), Meldeschein-Teilnehmer (`s_reser_pa`).
- Phase 11 Housekeeping: Zimmerstatus-Ereignisse (R/S/C/A/B).
- v2+: Kontingente/Allotments (Float, Channel), MinLOS/Rate-Plan-Matrix (Tab 04), Kiosk, KI, Events/Programm, Channel-Manager.

## 7. Offene Fragen an Alex

1. **Reservierungstypen**: Welche `regcode`-Werte nutzt ihr real (Bedeutung der Zeichenpositionen kenne ich nur aus dem Code)? Reicht ein Statusmodell Anfrage → Option → Fest → Storno/Warteliste, und was bedeutet "Typ beginnt mit 2" bei euch (zuweisbar/verbindlich)?
2. **Kontingente**: Im MVP laut Roadmap v2+. Braucht ihr (Jugendherbergen) überhaupt Allotments, oder reichen "Optionen mit Verfallsdatum"? Wichtig: Release-Regeln, Float-Kontingente, Web-Kontingent (`QUOTA_NO`)?
3. **Gruppen/Schulklassen**: Welche Gästekategorien (Teilnehmer m/w, Leiter m/w, Busfahrer, Sonstige) und welche Freiplatz-Regeln (1 je 20?) gelten? Paar-/Einheitenlogik (`D12/D34/D56`: Doppel-/Dreier-/Vierer-Einheiten) – noch benötigt?
4. **Geschlechtertrennung**: Soll sie im Neubau hart erzwungen werden (Blockade) oder weiterhin nur warnen? Was gilt für Leiter/Busfahrer in Schülerzimmern, und für "gemischt erlaubt"?
5. **Schlafsäle**: Bettnummern wirklich nötig (Schlüsselkarten, NTAK-Export, Kiosk)? Ist `RBINFO='Y'` bei euch aktiv? Wie bei Zimmerwechsel mitten im Aufenthalt?
6. **Zimmerwechsel im Aufenthalt**: Pfad-Split (Gruppe wechselt Zimmer) bleibt Kernfunktion? "Path-Only-Split" als eigenes Konzept erhalten?
7. **Optimierer**: Wird der OR-Tools-Solver produktiv und nachts genutzt? Ist ein externer Python-Dienst im Neubau akzeptabel, oder soll die Verteilung rein in PHP laufen (RAM-Limit ~2 GB, keine Docker-Pflicht)?
8. **Stornoregeln/Anzahlungen**: gehören Fristen (CANCELD1..3 mit Prozent) in die Reservierungs- oder die Abrechnungsphase? Wirklich 3 Staffelstufen?
9. **Löschen**: Reservierungen sollen im Neubau nicht mehr gelöscht, sondern storniert/archiviert werden – einverstanden (GoBD, Audit)?
10. **Kalender-Tabs**: Welche der 22 Tabs benutzt ihr tatsächlich (Tab 04 Verfügbarkeit/Preise, 06 Plan, 08/09 An-/Abreise, 07 Konferenz, 10 Verpflegung, 11 Aktivitäten)? Preise im Kalender ändern (Tab 18/19) nötig?
11. **Hotel vs. Hostel**: `HOUSETYPE2` 'Z' (Zimmer) vs 'K' (Betten): Wird derselbe Bestand teilweise nach Zimmern, teilweise nach Betten verkauft (gemischter Betrieb)?
12. **Mehrhaus**: Meta-Funktionen "alle Häuser" (a_dates, Tab 04) und Gästefirma (`ORGC/FIRMC`) – im Neubau (Gäste firmenweit optional) gewünscht?
13. **Kiosk/Roommatik, Schlüsselkarten, FIAS/Telefonanlage, NTAK**: im Zielumfang oder ausdrücklich später?
14. **Check-in-Sonderzustände** `CHECKIO` '0' und '*': wofür werden sie benutzt (No-Show? Vorab-Check-in?)? `checkinext` (Check-in je Zimmer) im Neubau Standard?
15. **Zimmer-Gültigkeitsvarianten** (Suffix 7–9): wofür nutzt ihr sie (Renovierung, Umbau, Zusammenlegung)? Reicht `valid_from/to` + Sperrzeiträume?
16. **Warteliste und Anfragen**: Warteliste = Reservierungstyp mit Termin 30; Katalog-Anfragen (`s_inquiry`) nur Marketing/CRM? Beide in MVP?
17. **Wochentags-Sperre (`DOWLOCK`)** und Sondertage (`DAYTYPE`): noch relevant?

## 8. Nicht im Detail analysiert (Dateien/Themen)

- `models/mod_reservation.php` (~10 800 Z.): nur Setter-Struktur, Regcode-/Datums-/Pfad-/Split-/Merge-Logik gelesen; Abrechnungs-, Journal-, Prepayment-, Inclusive-, Konferenzraum- (`fillCroomGrid`, `setCroomGrid`), Aktivitäten- (`fillActivitiesGrid`, Esssaal-Sync) und Termin-Setter (`setPinad*`, `setCredit*`) nicht im Detail.
- `models/mod_f_rb.php` Abrechnungsteile (`invoice*`, `touristTax`, Preise) – Bereich Abrechnung/Preise.
- `models/mod_roomres.php` (Engine) nur über Doku (`docs/dorm-bed-assignment.md` §5), Code nicht Zeile für Zeile; `models/mod_rooms.php` ebenso; `mod_calendar.php` (Farben, Bettaufklappung) nur über Doku.
- `models/mod_f_freebeds.php`: `calcrtypeex`, `calcDetailEx`, `getBlocks`, `calcQuotaRtype`, `calcunit` nicht gelesen.
- `models/mod_f_quota.php::computeQuotasPerDay` (370 Z.) nur über Doku `docs/quota-allotments.md`; `mod_quotasmanager.php` nur Signaturen.
- `controllers/s_reser.php`: Abschnitte Rechnung/Journal (`changeJournalRow`, `splitInvoice`, `VatInvoice`, `refreshArticle`, `readPrice`), Gäste-Daten (`getGuestData`, `m_guest`), `reservationTerms`, Gruppen-/Preis-Grid-Aktionen, `copyReservation` nur grob.
- `controllers/CCalendarController.php`: `readReser` (4645–4942, Zimmerplan-Gitter), `readRoomPeriod`, `readTypesOfRooms/readTypes/fillFirm`, `addRatePlan/getRatePrice`, `readCroomsAction`, `readHousekeepingAction`, `readInhouse`, `toADlist` nur oberflächlich.
- `lib/roomAllocation/*` (PHP-Seite) und `docker/or-tools-flask/solver/*` (Python): nur über `docs/room-allocation.md`, `docs/plans/*` (nicht gelesen: `nightly-room-allocation.md`, `room-type-lists.md`, `assignment-templates-step-1.md`).
- `lib/schedule/*`, `s_reser_event.php` Details; `s_unit/s_unit_quota`; `a_rooms` View/JS; JavaScript (`javascript/src/roomAllocation`, `public/pub/javascript/custom.js`), Views/Templates (`templates/calendar/*.phtml`, `views/`).
- `controllers/m_internet.php`, `api.php`, `w_update`, `cronMisc` (Kanal-/API-Pfade nur erwähnt).
- `docs/php-8-migration/*`, `docs/test-coverage/open-findings.md` (42 KB, nicht ausgewertet).
- `lang/`, `c_label`/`c_check`-Inhalte (Konfigurationsdaten liegen nicht im Code-Repo).
