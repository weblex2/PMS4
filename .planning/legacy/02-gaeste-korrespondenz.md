# 02 – Gäste, Teilnehmer, Firmen/Kunden, Blacklist, Korrespondenz, Seminare (GST)

Stand: Teil 1 (Gäste, Merge, Blacklist, Kundenportal-Zugänge, Teilnehmer/Meldeschein). Weitere Teile werden abschnittsweise ergänzt (siehe Abschnitt "Fortschritt" am Ende).

## 1. Überblick

Das Alt-PMS führt einen **Gästestamm** (`s_guest`, Schlüssel ORG/FIRM/GUEST) pro "Gäste-Haus": jedes Haus (`s_firm`) verweist über `ORGC/FIRMC` auf das Haus, dessen Gästestamm es nutzt (geteilter Stamm über mehrere Häuser möglich). Dazu: Kontakte (Ansprechpartner via `GUESTMA`), Aufenthaltsstatistik (`s_guest_st`), gastbezogene Preise/Raten (`s_guest_p`), Blacklist (`s_blacklist`), Dublettenzusammenführung (Merge, `lib/guestMerge`), Gäste-Reports/Serienbrief-Selektion (`r_guest`), Teilnehmer je Reservierung inkl. Meldeschein-Daten (`s_reser_pa`, Maske `m_part`) mit Anbindungen (Web-Check-in "scanweb", Ausweis-Scanner, AVS, Feratel, Bayerwald-Media, WLCM-Pass). Technisch: Form-Controller-Framework (`CPMSAjaxController`), UI-Metadaten (Labels/Controls/Codes) liegen in der DB (`c_label`, `c_code`, `c_code_d`), Feldnamen UPPERCASE, char-Spalten mit Leerzeichen-Padding (GUEST = 10 Zeichen rechtsbündig mit Leerzeichen).

Beteiligte Dateien (Teil 1): `controllers/CGuestController.php`, `s_guest.php`, `r_guest.php`, `s_firm.php`, `r_firm.php`, `m_firm.php`, `s_customer.php`, `s_blacklist.php`, `w_black.php`, `w_merge.php`, `m_part.php`, `m_scandoc.php`, `w_documents.php`, `s_phone.php`, `controllers/helpers/BlacklistHelper.php`; `models/mod_guest*.php`, `mod_firm.php`, `mod_guestsmanager.php`, `mod_reservation_participant.php`; `models/mysql/mysql_s_guest*model.php`, `mysql_s_blacklistmodel.php`, `mysql_s_customermodel.php`; `lib/guestMerge/*` (inkl. `yha/`), `lib/participants/ParticipantRoomAssignmentAdjuster.php`; `docs/participants.md`, `docs/reservation-paths.md`; Schema `docker/pms-dev/sql/create_table_*.sql`.

## 2. Funktionskatalog

### Gästestamm (s_guest)

**F-GST-001 Gäste-Stammdatenmaske (Liste/Detail)** – Gäste anlegen, ändern, kopieren, löschen; 7 Seiten (Adresse, Konditionen, Kontakte/Kredit, Raten, weitere Felder, Historie). Rechte: SecLevel steuert "Einzelzeilenmodus" (`guestSgl1` mit Zielgast, `guestSgl2` ohne): wer höheren SecLevel als die Setting hat, sieht Gitter, sonst nur den einen Datensatz (Datenschutz-Schutz gegen Stöbern). Org/Firm umschaltbar; Gästehaus aus `s_firm.ORGC/FIRMC`. Quelle: `s_guest.php:21-75, 78-560`.

**F-GST-002 Gast anlegen mit Nummernvergabe** – Leere Gästenummer → automatische Nummer aus Nummernkreis `guest` (`c_number` je Haus oder `c_number_shared` bei Setting `sharedgnum=Y`), mit Lock (Retry 3×1 s, sonst Fehlermeldung mit Name des sperrenden Benutzers); Nummer = NNUMBER, danach += ANUMBER; Nummer wird erst nach erfolgreichem Insert hochgezählt, Lock danach freigegeben. Manuelle Nummer wird auf 10 Zeichen links mit Leerzeichen aufgefüllt. Prüfung auf Duplikat (ORG/FIRM/GUEST). Quelle: `s_guest.php:664-905`, `performCustomChecks 1601`.

**F-GST-003 Gast speichern/ändern** – Normalisierung: EMAIL lowercase+trim; MATCH1 (Matchcode) UPPERCASE, `ß`→`SS`; SOUND = MySQL `SOUNDEX(LASTNAME)` (nicht PHP-soundex, weil abweichend); GUESTMA rechtsbündig 10 Zeichen; `ZIP_CITY_C`/`LANGUAGE` bekommen Defaults (LANGUAGE → Setting `language`). Speichern in Transaktion; danach Raten (`s_guest_p`) speichern/löschen. CDATE = Änderungszeit, WDATE = Erstellzeit (Namen invertiert zur Konvention: WDATE=Anlage, CDATE=letzte Änderung, '0000-00-00' bei neu). Optionale benutzerdefinierte Validierung: `readCheck('modify')->VFUNCTION` wird per `eval` (SaferEval) ausgeführt. Hauskonfig `aamatch1` (PHP-Code per `eval`) berechnet MATCH1 automatisch. `EDITLOCK` ist nur Schutz vor versehentlichem Editieren (Code auskommentiert). Quelle: `s_guest.php:1112-1280`, `mysql_s_guestmodel.php:22-105`.

**F-GST-004 Gast löschen** – Verweigert, wenn der Gast in einer Reservierung als GUEST_R/GUEST_G/GUEST_I vorkommt (Meldung msgbox933 mit Reservierungsnr.). Sonst Delete; bei Hauskonfig `sharedGuests` wird ein Sync-Job (`CSyncJob`) für andere Häuser erzeugt. Kein Löschen von Kontakten/Statistik/Raten (Waisen). Quelle: `s_guest.php:1279-1360`.

**F-GST-005 Gästesuche (Dialog "guest_search")** – 20 Treffer/Seite; Modi: phonetisch (SOUNDEX bei Vorname >2 Zeichen sonst LIKE-Präfix), Matchcode (`MATCH1` Präfix), E-Mail (erzwungen wenn nur E-Mail eingegeben). Nur wenn `s_firm.SEARCHG != 'N'` und mindestens ein Kriterium gesetzt. Suche immer im Gästehaus (ORGC/FIRMC). Quelle: `s_guest.php:1641-1710`, `mysql_s_guestmodel.php:132-200`.

**F-GST-006 Gast-Picker / Paste** – Maske wird aus Reservierung/Rechnung/Positionseingabe als Picker geöffnet (`picker`, `pickervalue`, Modus view/edit); "Paste"-Button übernimmt Gast; findet Gast direkt, sonst Meldung notfound. Quelle: `s_guest.php:98-135`.

**F-GST-007 Anrede-Generator** – Aus Anredecode (`c_code_d` FIELD=salutation, ABBR steuert Namensteil): F=Vorname, B=Vor+Nachname, BC=Kontakt (NAME3) oder Vor+Nachname, F1/F2=Kontakt voll/Vorname, LO=Nachname, LC=Kontakt-Nachname, sonst letztes Wort von NAME2/NAME3; Namen werden vor das erste Komma der Anrede eingefügt (sonst angehängt). SALUT1 (Kurzanrede) aus Code, wenn NAME3 leer. Wird bei SALUTATION ≤3 Zeichen (= nur Code) beim Speichern automatisch aufgelöst. **Doppelt implementiert** (Controller + Model, Kommentar "Future Changes must be done twice"). Quelle: `s_guest.php:1737-1793`, `mysql_s_guestmodel.php:107-160`.

**F-GST-008 Kontakte (Ansprechpartner)** – Gast mit `GUESTMA`=Hauptgast ist Kontakt; Kontakt-Dropdown ("assigned contacts") listet Kontakte nach NAME2 mit Telefon. Validierung: GUESTMA muss existierenden Gast referenzieren (Check `guestma1`); bei gesetztem GUESTMA gilt Formularprofil `s_contact` (andere Pflichtfelder). Zusatztabelle `s_guest_a` (SUBORG/SUBFIRM/SUBGUEST, FIX_GMA) für Zuordnung im geteilten Stamm. Quelle: `s_guest.php:1587-1640, 1710-1737`.

**F-GST-009 Aufenthaltshistorie** – Reiter zeigt `s_guest_st` (Jahr, Monat, Typ, Reservierung, An-/Abreise, Anzahl, Umsatz TOTAL/BVALUE, Regcode, Verpflegung, Zimmer, Info) sowie aktive Buchungen (`active_bookings_grid`). Zähler STAYS/LAST_STAY/SDAYS/FIRST_INQ werden vom System geführt (Quelle der Fortschreibung: andere Bereiche). Quelle: `s_guest.php:1362-1526`.

**F-GST-010 Gastraten (s_guest_p)** – je Gast Preisdatum (PRICEDATE) × Rate-Code (RATECODE) × Artikel mit Preisrabatt JDISCOUNT und 13 Tagesrabatten JDIS1-7, JDISA-F (Wochentage/Sondertage), Gästeklasse GUESTPR. Aktionen: Rate neu/kopieren/löschen, Änderung per AJAX, Artikelpool je Rate-Code (`getArticlesPerRate`), Pool-/Undo-Verwaltung in Session (`CGuestsManager`: createRate, copyRate, changeRate, forDeletion, resUndo, clearPool). Flag `ratePlan` unterscheidet Preis- vs. Ratenplan. Quelle: `CGuestController.php`, `mod_guestsmanager.php`.

**F-GST-011 Gästenummer kopieren/Vorschlag** – Beim Kopieren: nächste freie Nummer im selben Nummernblock (ANUMBER ≥10, numerisch): `ceil((GUEST+inc)/inc)*inc` als Obergrenze, nächste freie = höchste vorhandene+1 solange < Obergrenze. Lookup `getGuestNumber` per Nummer oder E-Mail (Integration Kiosk/Web). Quelle: `s_guest.php:1854-1935`.

**F-GST-012 Blacklist-Prüfung beim Gastanlegen** – siehe F-GST-020; Warnung (kein Block) beim Anlegen. Quelle: `s_guest.php:1824-1853`.

**F-GST-013 Gäste-Felder (Auswahl)** – NAME1-3 (Firma/Name/Kontakt), LASTNAME/FIRSTNAME, Adresse (STREET, ZIP, CITY, STATE, NATION1=Land, NATION2=Staatsangehörigkeit, COUNTRY), ZIP_CITY(_C) (kombinierte Ortsanzeige), SALUTATION/SALUT1/LANGUAGE, PHONE/PHONE2/FAX/EMAIL, MATCH1/MATCH2 (Matchcode, Zusatzcode z. B. Ausweisnr.), GUESTCODE (Gästegruppe), NOTE (Markierung; `:-)` = bevorzugter Datensatz beim Merge), RES_LOCK (Reservierungssperre), ADR_LOCK (Adresssperre = kein Mailing), USER01-14 (frei), BIRTH, MEMO/HISTORY, ABC, CATCLASS, DDEBITING (Lastschrift), BANK/BANKCODE/ACCOUNT/ACCOUNTN, **CCNUMBER/CCEXPIRE/CCNAME/CCTYPE (Kreditkarte im Klartext)**, Stornobedingungen TERMCH/TERMPINAD1-3/TPINAD1-3D/TERMD, CRMID (externes CRM), SOUND, DELETE, EDITLOCK, SDAYS. Quelle: Schema `create_table_s_guest.sql`.

### Dubletten / Merge

**F-GST-020 Merge-Dialog (w_merge) einzeln** – Zwei Gästenummern (zu löschender "merged", Ziel "target") im Gästehaus; Modus `merge` (Ziel übernimmt, merged wird gelöscht) oder `contact` (merged wird Kontakt des Ziels). Ergebnis: Meldung + Protokoll (Tabelle merge_log, genau 1 Datensatz, Inhalt `FILE`). Zeitlimit: 7200 s, für Org YHA unbegrenzt. Quelle: `w_merge.php:98-245`.

**F-GST-021 Merge-Ablauf (ProductionGuestMergeService)** – (1) Locks auf Ziel- und Quellgast (Dialog GUEST_MERGE), sonst Abbruch/Skip. (2) Validierung: nicht gleicher Gast; beide existieren; "Hauptgast/Kontakt"-Konflikte (OneMainGuest, DifferentMainGuests, NotAMainGuest bei Modus contact wenn Ziel selbst Kontakt). (3) Alle Reservierungen aller Häuser, die den Quellgast referenzieren, sperren (Lock je Reservierung) und umhängen: GUEST_R, GUEST_RCO, GUEST_G, GUEST_GCO, GUEST_I; im Modus contact wird der Quellgast als RCO/GCO gesetzt, falls leer; ebenso `s_jhead` (Journal), `s_auto_entry` (Auto-Buchungen), `s_reser_d` (Tagesdaten). Ist eine Reservierung gesperrt → übersprungen, **und dann wird der Gast nicht gelöscht** (Merge teilweise, Wiederholung nötig). (4) Gastseite in Transaktion (Gäste-DB): STAYS addieren, LAST_STAY=max, Kontakte des Quellgasts umhängen, `s_guest_st` umbuchen; Modus merge: leere Felder des Ziels aus Quelle füllen (`Guest::mergeWith`: NAME3, EMAIL, PHONE, MATCH2, FAX, STREET, CITY, ZIP, ZIP_CITY, STATE, NATION1/2, BIRTH, GUESTCODE; Sonderfeld USER09 nur für Org SOK/580), MEMO anhängen (Zeilenumbruch), Quelle löschen, Gastraten der Quelle in allen Häusern löschen; Modus contact: Namensfelder normalisieren (NAME3→NAME2/LASTNAME, FIRSTNAME leer), GUESTMA=Ziel. Parameter `shouldMergeGuestData=false` für YHA (Daten nicht mergen). Ausführliches Log (DetailedGuestMergeLogger). Quelle: `lib/guestMerge/ProductionGuestMergeService.php`.

**F-GST-022 Bulk-Merge per Tabellenkalkulation** – Upload XLSX; Spalten GROUP_INDEX, KEEP_GUEST (Markierung 'x'), ORG, FIRM, GUEST Pflicht; Zeilen gruppiert nach GROUP_INDEX; Zielgast = erste Zeile mit KEEP-Markierung (sonst erste Zeile), übrige werden gemerged; leere/ungültige Gruppenzeilen ignoriert. Ergebnisse: "n Merges ok" bzw. "k übersprungen wegen gesperrter Reservierungen". Quelle: `w_merge.php:178-245`, `GuestMergeSpreadsheetParser.php`.

**F-GST-023 Merge-Kandidaten-Report (r_guest Typen 81-89)** – Gruppiert Gäste eines einzelnen Hauses nach frei konfigurierbaren Feldern (c_code `reportjoin`, CONTROL = Feldliste `;`-getrennt, case-insensitive, nur nicht-leeres erstes Feld, HAVING count>1, nur ADR_LOCK≠Y plus Filter). Sortierung innerhalb Gruppe: NOTE=':-)' zuerst, dann jüngste Änderung. Ausgabe als Tabelle/XLS im Merge-Upload-Format (Spalte KEEP_GUEST 'x' bei erster Zeile) mit Leerzeile zwischen Gruppen. Nur ein einzelnes Haus erlaubt (sonst Fehler). Quelle: `MergeCandidatesFinder.php`, `r_guest.php:1044-1070`.

**F-GST-024 Automatischer YHA-Merge (Cron)** – Cron (`CronMiscController`) holt per HTTP-API einer externen Stelle (YHA) offene Merge-Aufträge (Quell-/Zielsatz-ID → `ProductionYhaGuestIdResolver`), führt Merge aus (ohne Datenübernahme), meldet Ergebnis/Fehler (gesperrter Gast, nicht gefunden) zurück; max. N Merges je Lauf; Konfiguration c_code `yhamerge` (Base-URL;ApiKey;Max). Eigene Log-Dateien `yha_guest_merge_debug/error`. Kundenspezifisch (YHA) – im Neubau nur als optionales Plug-in. Quelle: `lib/guestMerge/yha/*`, `CronMiscController.php:1618-1640`.

**F-GST-025 Cron: Merge-Kandidatenliste** – `CronMiscController.php:1468` nutzt `MergeCandidatesFinder` (Details im Abschnitt Cron, Teil 2 prüfen).

### Blacklist

**F-GST-030 Blacklist-Pflege (s_blacklist)** – Eintrag BLACKIDENT (21 Zeichen, manuell vergeben, eindeutig) mit drei Suchbegriffen SEARCH1/2 (20) und SEARCH3 (40), alle UPPERCASE gespeichert, BLACKINFO (Freitext; Teil vor `##` wird angezeigt), DESCRIPT, DELETE=Y (logisch inaktiv). Add/Copy/Save/Delete, Suche, Paging. Quelle: `s_blacklist.php`.

**F-GST-031 Blacklist-Prüfung (Matching-Regel)** – Schlüssel = Konkatenation `trim(NAME1) trim(NAME2) trim(NAME3) trim(CITY) trim(EMAIL) trim(STREET) trim(ZIP) trim(MATCH2)`; Treffer, wenn der Schlüssel **alle drei** Muster enthält (`key LIKE %SEARCH1% AND LIKE %SEARCH2% AND LIKE %SEARCH3%`) und DELETE≠Y. Leere SEARCHn matchen immer (leeres Muster = Wildcard) – ein Eintrag mit nur SEARCH1 trifft jeden Schlüssel mit diesem Wort (Fehlalarm-Risiko, z. B. Nachname). Kollation general_ci (case-insens.). Aufrufer: Gast anlegen (Warnung), Reservierung, Quick-Reservierung, Web-Buchung (`m_internet`), API, Kiosk-Check-in (`KioskCheckInBlockReason`, blockiert dort). Helper cached letzten Schlüssel (liefert beim identischen zweiten Aufruf `false`!). Quelle: `BlacklistHelper.php`, `mysql_s_blacklistmodel.php:80-100`.

**F-GST-032 Blacklist/Gäste-Austausch (w_black)** – Zeitraumfilter (cdate–cdate_t, Hauszeitzone → UTC) lädt Blacklist-Einträge und/oder Gäste (nach CDATE) in Session-Arbeitstabellen (`w_blacklist`/`w_sguest`, Array-Modelle), die über dieselben Masken (`custom=1`) bearbeitet werden; Download als JSON, Upload JSON, "Import" schreibt zurück: erst alle Datensätze löschen, dann alle mit DELETE≠Y neu einfügen. SecLevel ≥30 für Laden. Zweck: Abgleich/Offline-Austausch zwischen Häusern/Installationen. Quelle: `w_black.php`.

### Firmen / Häuser / Kunden

**F-GST-040 Häuserstamm (s_firm)** – Hausdaten (ORG/FIRM, HOUSETYPE, Adressen ADDR1-4, Ansprechpartner, Bank, Kontenzuordnungen ACCOUNT_*, Check-in/out-Zeiten, Storno-/Anzahlungsregeln CANCELD*/CANCELP*/TERMPINAD*, Währung, Zeitzone, Kinderklassen CHILDC1-7, Kurtaxe-Artikel LTAX*, SEARCHG, FUSERxx-Freifelder, TEXT1-5, ORGC/FIRMC = Gästehaus, Nachbarhotels NBNAME/NBZIP…). SecLevel: Zugriff ≥20, Anlegen/Löschen ≥80; Benutzer <30 dürfen ORGC/FIRMC, Konten, ASSDPOS_ST, BILLMARK, INVNO_ST, SPLITDISC/SPLITPER nicht ändern (werden aus Altdatensatz übernommen). Validierung: Zeitzone muss gültiger PHP-Bezeichner sein; Hostel-Bettcode gegen Haustyp; Duplikat ORG/FIRM; Löschen ohne Abhängigkeitsprüfung. **Eigentlich Bereich Stammdaten/Haus (anderer Agent)** – hier nur gästebezogene Felder (ORGC/FIRMC, SEARCHG, MATCHDEF, MATCH2ST, Storno-/Termin-Defaults pro Gast TERM*). Quelle: `s_firm.php`, Schema `create_table_s_firm.sql`.

**F-GST-041 Hausliste (r_firm)** – Benannte Hausgruppen (LISTIDENT, LISTFIRMS) für Reports über mehrere Häuser; reines CRUD. Quelle: `r_firm.php`.

**F-GST-042 Hausauswahl (m_firm)** – Dialog Haus je Org wählen (Spalten Haus, Beschreibung, Ort (ADDR4), Adresse (ADDR3), Sortierbegriff aus `dordsearch`-Code); Einschränkung durch `LIMITFIRM` am Benutzer; Suche mit führendem Wildcard (`%wert`). Quelle: `m_firm.php`.

**F-GST-043 Kunden-/Agenturportal-Zugänge (s_customer)** – Zugangskonten (LOGINNAME, LOGINPW bcrypt, ACTIVE, EMAIL) zur Buchungsschnittstelle (`controllers/api.php` nutzt Modell), verknüpft mit Gästen (GUEST_R Buchender, GUEST_G Aufenthalts-, GUEST_I Rechnungsgast, plus Kontakte _RCO/_GCO) und Buchungsregeln: ALLOTMENT, GUESTCODEB, SEARCHTYPE, RTYPESONLY, ROOMSONLY, PAY, SEEPRICES, GUESTENTRY, EXTRAS, REGCODE/REGCODEV, GUARANTEE, CXL, TEMPLATE, PRIVATE, BOARDTYPE, ARRIVALMIN/DEPARTMAX (Buchungsfenster), ARRIVALDEF, NIGHTSDEF, BOOKDATES (erlaubte Daten als Text), RUSER01-07. Passwort nur gesetzt wenn Feld gefüllt (Änderung); Pflicht beim Anlegen. Liegt in der **geteilten DB** (`CMySQLShared`). Quelle: `s_customer.php`, `mysql_s_customermodel.php`.

### Teilnehmer / Meldeschein (s_reser_pa, m_part)

**F-GST-050 Teilnehmermaske** – Pro Reservierung: Hauptgast (NO=1, Kopffelder) + Teilnehmer NO≥2 (Gitter). Felder: JPURPOSE (Reisezweck), DOCTYPE/DOCNUM/DOCISSU/DOCEXP (Ausweis), LASTNAME/LASTNAME2/FIRSTNAME, STRNUM/STREET/ZIP/ZIP2/CITY, NATION1 (Land), NATION2 (Staatsang.), GENDER, BIRTH, BIRTHPLACE, VPLATE/VNATION (Kfz), CHILDREN, NUMBER, ROOM, ARRIVAL/DEPARTURE (je Person), PCHECKIO, PUSER01-05 (frei/Kategorie), RELPERS/KINSHIP/SNUMBER (Spanien), EMAIL, DIET/DIET2 (Ernährung), CONSENT (Einwilligung), COMMENT, POSITION (Pfad, 0=nicht zugeordnet). Schlüssel (ORG,FIRM,IDENT,NO), PKEY als stabile ID. Anzahl-Anpassung: Zeilen = NUMBER − CHILDREN − 1; Leerzeilen am Ende werden abgeschnitten/aufgefüllt; Hinweisboxen msgbox21/22/07 bei Abweichung zur Reservierung. Kinderzahl aus `s_reser_p.CHILDRENx` gemäß c_code `scandoc` (Kinderklassen-Liste). Quelle: `m_part.php:44-560`, `docs/participants.md`.

**F-GST-051 Vorbelegung Hauptgast aus Gästestamm** – Wenn noch kein NO=1: Zip/City/Nation/Birth/Email/Vor-/Nachname aus `s_guest`; NAME3 (Kontakt) → Vorname = alles vor letztem Leerzeichen, Nachname = Rest; STREET wird in Straße + Hausnummer getrennt (letztes Wort, wenn mit Ziffer beginnt); NATION2 sonst aus Journalkopf; DOCNUM=MATCH2 wenn Option `match2`. Quelle: `m_part.php:403-455`.

**F-GST-052 Speichern der Teilnehmer** – Validierung gegen Label-Metadaten (ausgeblendete Felder ignoriert; für Teilnehmer Felder mit Breite 1 ignoriert), Pflichtfeldprüfungen aus `ch->checkData`; Option `allowblank=Y`: komplett leere Teilnehmerzeilen überspringen; Spanien-Sonderregeln (NATION2=ES → ZIP2 & SNUMBER Pflicht; Minderjährige (<18 zum Anreisetag) → KINSHIP & RELPERS Pflicht); `isAdult` = Anreise ≥ Geburtstag+18 J (kein Geburtsdatum = erwachsen). Hauptgast + je Teilnehmer `replaceParticipantData` (kein umschließender Transaktionsrahmen). Option c_code `m_part/delpart=Y`: restliche Zeilen mit NO > letzte gelöscht. Option `match2`: schreibt DOCNUM zurück in `s_guest.MATCH2`. Option Feratel `puserauto`: PUSER01 aus Alter per Mapping `pumap` ("von-bis:code;…") wenn leer. Option Default `checkiopa`: setzt Check-in-Status aller Pfade ohne CHECKIO. Pfad (POSITION) immer ≥0, siehe docs/participants.md (Pfad-Only-Split → alles Pfad 1). Quelle: `m_part.php:800-1012`.

**F-GST-053 Teilnehmerlisten-Import/-Export Excel** – Export (`exportParticipants`): Alle Teilnehmer der Reservierung als XLSX mit Blättern Daten, "ASSD-Data" (Loader), versteckt "Länderliste" (Lookups/Validierung), konfigurierbare Hervorhebung Hauptgast-/Teilnehmerspalten (c_code `exportpart/main|part`), Datumsformat nach Benutzerformat. Import: Datei hochladen (`upload`) → Header=Zeile 1 (UPPERCASE Spaltennamen = Feldnamen), Formeln werden berechnet, Excel-Seriendatum → `Y-m-d 00:00:00` für BIRTH/ARRIVAL/DEPARTURE/DOCEXP/DOCISSU/PUSER03, leere Zeilen entfallen; Ergebnis JSON zur Übernahme ins Formular (kein direkter DB-Import). Quelle: `m_part.php:1188-1520, 1555-1610`.

**F-GST-054 Web-Check-in-Import ("scanweb import")** – Holt vom externen Registrierungsdienst (Chilkat-HTTP, Basic-Auth, JSON, 5 s Timeout, 3 Versuche) Hauptgast + Teilnehmer + optional PDF-Meldeschein für die Reservierung; Konfiguration c_code `scanweb/import` (URL,User,Passwort,…,Haus). Abgleich org/firm/ident der Antwort; Daten durch dieselbe Validierung; `replaceParticipantData` je Person; PDF als Data-URI in `s_auto` (IDENTTYPE RG, OLETYPE RE) einmalig je Reservierung. Auto-Import beim ersten Öffnen, wenn Option `scanweb/import[3]=Y`. Gegenstück `saveWeb`: sendet nach jedem Speichern Reservierung+Pfade+Gäste an `scanweb/send`; `scanweb/open` öffnet die Web-Maske mit Parametern; `setTablet`: weist Check-in-Tablet (c_code scanweb/<tabletId>) per HTTP-Aufruf der Reservierung zu (expiryseconds). Quelle: `m_part.php:1013-1148, 1635-1950`.

**F-GST-055 Ausweis-Scanner (m_scandoc)** – Verbindet per TCP-Socket zum konfigurierten Scanner (c_code `scandoc`: Hersteller, Adresse, Port, Timeout, Kinderklassen, match2…), liest XML, prüft Antwort (Reg-Nr passt, gültig), hängt Scandaten als Text an Reservierung (`s_auto`, RG) und überträgt Felder (je nach IDTYPE, Mapping `scanmap/nation1|nation2`) in Hauptgast (NO=1) oder Teilnehmer NO. Statuscodes 03/05/09, Fehler 01,04,06,07,08,12,13,18,19. Quelle: `m_scandoc.php`.

**F-GST-056 Meldeschein-Exporte** – (a) **AVS** (SOAP `bucheMeldeschein`, Typ G/S je nach Gruppenschwelle `avs/groupmin`, Konfig `avs/firm|objectid|gemeindeid|url`, Storno möglich, Meldescheinnr. in RUSER10), (b) **Bayerwald Media** (REST PUT /meldeschein, Konfig `bm/config` = Betriebsnr;URL;User;Passwort, Anrede-Mapping aus Codes PUSER01), (c) **Feratel** (XML, auch Voranmeldung mit GUID im Reservierungsmemo + Storno, Konfig `feratel/*`: betriebnr, companyCode, oestat, baseUrl, country, staticMapping, debuglog, prereg, puserauto, pumap; Import von PMS-String, VT-Block-Zuordnung), (d) **WLCM-Pass/Gästekarte** (REST POST /booking, Bearer-Token, Rückgabe cardNumber → ins Reservierungsmemo angehängt). Alle sperren die Reservierung (Lock s_reser) während des Versands; Logs unter `logs/meldeschein.log`, `logs/wlcmpass.log`. `getMunicipio`: spanische PLZ → Gemeinde aus `s_zip`. Quelle: `m_part.php:1954-3195`.

**F-GST-057 Anpassung Zimmerzuordnung der Teilnehmer** – Bei Änderung der Raumbuchungen werden Teilnehmer-ROOM-Zuordnungen auf neue Zimmer gemappt (`ParticipantRoomAssignmentAdjuster`: Mapping alter→neuer Raum nach bester Kandidatenzimmernummer, früheres Zimmer zuerst). Quelle: `lib/participants/ParticipantRoomAssignmentAdjuster.php`.

### Gäste-Reports / Selektion (r_guest)

**F-GST-060 Gäste-Selektion/Report (r_guest)** – Gespeicherte Selektionen (Tabelle `r_guest`, REPIDENT, Von/Bis-Paare für ~40 Kriterien: Org/Firm, Land, PLZ, Gästecode, Note, Stays, Last_stay, ABC, Catclass, State, Geburtsdatum, USER01-10, REGCODE, An-/Abreise relativ (T=heute/W=Montag der Woche + Offset Tage), Nächte, Artikel, Buchungsdatum, freies `SQL`-Feld, Brief `LETTER`, Berichtstyp/Join/Sort, Ausgabedatei FILEOUT). Berichtstypen `REPORTJOIN`: 05/06/07 Gäste (mit/ohne Aufenthaltsstatistik, 07 gruppiert), 10-14 Reservierungen je Gästerolle (10 Buchender, 12 Aufenthaltsgast, 14 Rechnungsgast), 20/21/22/24 je Pfad, 40 Anfragen (`s_inquiry`), 50 Journal, 60 Artikel/Leistungen, 70/72/74 Pickup-Statistik (`s_pickup`, Monats-/Neukundenverdichtung), 81-89 Dubletten (F-GST-023), 99 Dummy. Optional Kontaktgast (LEFT JOIN `cont`) bei Default `contact=Y`. **Adresssperre ADR_LOCK='Y' schließt Gäste immer aus.** Ausgabe: Reportvorlage aus `a_reports` (FIELD=fileout, NAME=Typ, Sprache, Fallback leere Sprache) mit optionalem PHP-Code (`eval`) zur Nachbearbeitung; Designer-Modus je Benutzer (RDESIGNER P/V/Y); XLS-Export (Textfelder entfernt, nur mit Einzelhaus-Zwang bei 8x); Vorab-Zählung (`queryDataCount`, Fehler "Too many records"). Quelle: `r_guest.php`.

### Korrespondenz: Briefe, E-Mails, Textbausteine

**F-GST-070 Brief erzeugen aus Reservierung (m_letter)** – Dialog je Reservierung (ident, regcode, st_conf, Checkio-Status). Brief-Auswahl aus c_code `letter`; CONTROL-Pos.1: `N` = nicht anbieten, `R` = nur als Regcode-Brief (der im Regcode-CONTROL Pos.7-9 hinterlegte Brief), `C` = Bestätigungsbrief (nur wenn Regcode-CONTROL Pos.10 = `Y` "Bestätigung nötig" und Bestätigungsstatus `st_conf` nicht leer/`N`); Pos.2 = Kopienanzahl; Pos.4 = `Y` Rechnungsposten summieren (Brief 024); die zu verwendende Bestätigung kommt aus `st_conf`-Code Pos.4-6 oder Sonderfall `letterchio` (Regcode+st_conf+Checkio). Sprache = Dialogsprache, bei Mahnbriefen (`datetype`) Gastsprache (Gast gemäß `ST_LETT_CU`: 2 = Aufenthaltsgast G, sonst Buchender R). Betreff aus c_code `subject` (`m_letter<Code>`, Fallback Englisch) mit Platzhaltern. Aktionen: Drucken, Vorschau, E-Mail, Designer (je Benutzer `RDESIGNER` P/V/Y bei Setting `rdesigner=Y`). Vorlagen liegen in `a_reports` (CATEGORY=Brief, FIELD=letter, NAME, LANGUAGE; Fallback-Kette: gewählte Sprache → leer → Systemsprache → Englisch → irgendeine) als JSON-Reportvorlage (Stimulsoft-ähnlich) mit optionalem PHP-Datenbeschaffungscode (Spalte CODE, per `SaferEval`+`eval`). Fest codierte Datenfunktion `getLetter024` (Rechnung/Journal: offene Rechnung = erster `s_jhead` ohne JSTATE; Anzahlungstermine PINAD1D/2D "check" > Anfrage+4 Tage; Wochentag-Texte). Quelle: `m_letter.php:32-560`.

**F-GST-071 Briefvorlagen-Verwaltung** – Öffnen/Speichern/Kopieren/Löschen von Brief- und E-Mail-Vorlagen im Designer (`openLetter`, `saveLetter`, `delLetter`; analog `a_mails` für E-Mail-Vorlagen CATEGORY=E-Mail). Eindeutigkeit (NAME, LANGUAGE, CATEGORY); NAME wird UPPERCASE; Browse-Listen mit Sprach-Spalte, Sprache leer = "Default für jede Sprache". Quelle: `m_letter.php:672-805`, `a_mails.php:1133-1290`.

**F-GST-072 Brief per E-Mail senden** – `m_letter::sendMail`: Absender/To/Cc/Betreff/Anhang (HTML→PDF clientseitig)/Textblock; Textblock-Platzhalter `<textblock>` in Text- und HTML-Body; **Versand nur in Produktions- oder Testumgebung** (`CConfig::isProductionEnv/isTestEnv`), sonst stillschweigend nicht gesendet; bei Erfolg und Setting `letter_log=Y` wird Brief-Text als Eintrag in das Reservierungs-Memo geschrieben (`updateCReserMemoField`, auch Dateinamen der Anhänge). Absenderermittlung: Parameter `from` → Default `email` (`*sfirm` = Haus-E-Mail) → Config `.mail`/mail.ini; optionales Absender-Dropdown (`emaildd`: D=Default, L=Letter-spezifisch, U=Benutzer-E-Mail). Spezialfall Org SJH: Textblock + 2 Zeilenumbrüche. Quelle: `m_letter.php:210-380`.

**F-GST-073 E-Mail-Dialog Reservierung (a_mails)** – Zusammenstellung von E-Mails aus Vorlagen (`emailDataAction`: ermittelt Vorlagentext, Betreff, Empfänger, PDF-Anhang(Brief)/Rechnung, ZUGFeRD-Variante) und Versand (`sendMailAction`). Empfängerlogik: Gast je `ST_LETT_CU` (R/G/I) bzw. Kontakt; wenn Gast `EDITLOCK='X'` und Reservierungs-E-Mail vorhanden, wird diese bevorzugt; Org-Sonderlogik (A&O: Kontoinhaber ACCOUNTN). Betreffs für Quittung/Rechnung: `s_reser11<Typ>` bzw. `s_reser11` mit zusätzlichen Platzhaltern `<jinvno>`, `<inv_awo>` (= `<Haus-Kürzel>/<JJ>/<POSNO>/<RechnungsNr>`). Anhänge je Brief-/Sprach-/Gästegruppen-Konfiguration (`attachArray`), Zusatzbriefe anhängen (`add_more_letters`). ZUGFeRD: wenn `receipt`-Code Pos.33 = `Z`, wird aus dem PDF eine ZUGFeRD/XRechnung-PDF erzeugt (Abbruch mit Meldung bei Fehler). Aufruf auch per REST (`controller=api`, `confirmationData`/`emailDataApi`) für automatische Bestätigungen (Web-Buchung). Mail-Client-Optionen: Setting `mailClient` (Y = externes Mailprogramm per mailto, sonst Serverversand), `mailClient`-Code je Aufrufer. Zusätzlich Event-/Programm-Mails (Attractions): Itinerary, Directions, Summary, Voucher, Order, Supplier-Events (`lib/mail/actions/*`). Quelle: `a_mails.php`, `lib/mail/*`.

**F-GST-074 E-Mail-Vorlagenformat (MailData)** – Vorlagentext mit Abschnitten `#section:textblock|textmail|htmlmail|subject|from|to|cc|nopdf`; ohne Abschnitte = reiner Textbody. Vorlagentext kann aus `c_check` (VFUNCTION, Form a_mails, Name `INV<..>`/`evt_*`+Sprache) kommen, wenn `NOTES` mit `c_check` beginnt. Platzhalter `<name>` (im Betreff zusätzlich `#name`). Platzhaltergruppen (`MailSubstitutionHelper`): Benutzer (user, user_code, user_firstname/lastname, user_department), Haus (addr1-4, hostel_name/address/url/phone/email/fax, person1/2, firm, fuser01-12(+12n), city, firm_bank/-bankcode/-account, checkin_time, text1-5), konfigurierte `email/field1-5`, Gast (guest, salutation, lastname, firstname, name2, name3), Reservierung (number, arrival/departure(+_time), nights, match1/2, reg, reference `REG/MMJJ/FIRM (MATCH2)`, booking_ref_au, due_date, amount_due, total_paid, deposit_amount, deposit_due_date, creditopen, invoicedue, conf_date, credit_due_date, inquiry_date, expire, ruser01-10, bvalue, pinad1/2, inclusive), Pfad (arrival_p…, nights_p, beds, number_p, boardtype), Event (event_*), Lieferant (supplier_*), Gästecode (guestcode1-5 aus `email`-Code mit Fallback auf 1. Zeichen), Seminar (sem*-Felder inkl. semuser01-10-Beschreibungen). Quelle: `lib/mail/MailData.php`, `MailSubstitutionHelper.php`.

**F-GST-075 Mailversand-Infrastruktur** – `Notifications::sendMail` → `CMail` (Swift Mailer): Absender-Fallback aus mail.ini bzw. Datei `conf/<env>/.mail`; Option `strict`: festes Absender-Konto (`strictfrom`) + Reply-To; Plain+HTML-Mehrteilig; Anhänge als Data-URI (PDF/XLSX/GPX) oder Dateien; Rückgabe bool. SMTP-Transport: Benutzer/Passwort (TLS, **Zertifikatsprüfung abgeschaltet**) oder **Microsoft 365 OAuth2 (XOAUTH2)**: Client-Credentials-Grant gegen Entra ID (Scope `https://outlook.office365.com/.default`, Token ~1 h, Erneuerung 5 min vorher, pro Prozess gecacht), App-Berechtigung `SMTP.SendAsApp`, Service-Principal + Postfach-FullAccess in Exchange Online, Absender muss das Postfach sein (sonst `SendAsDenied`), Client-Secret läuft ≤24 Monate ab; Konfiguration in mail.ini (`smtp[host|port|auth|auth_mode|username|m365_tenant_id|m365_client_id|m365_client_secret]`). Fehlerdiagnose über `ReportingXOAuth2Authenticator` (Server-Antwort + Token-Claims ohne Token). Quelle: `controllers/helpers/Notifications.php`, `lib/mail/smtp/*`, `docs/mail-m365-oauth.md`.

**F-GST-076 Mailclient/Gast-Mail-Dialog (m_mail)** – "Antworten"-Dialog: zeigt eingegangene Mail der Reservierung (`s_reser.IN_MAIL`, Kartennummern per Regex `Card number:` maskiert bei Org SOK oder Default `vcchide=Y`), Empfänger aus Gast/Kontakt (R: je `ST_LETT_CU`, Kontakt hat Vorrang), Lieferant (S) oder Gast (G), Fallback Reservierungs-E-Mail; erzeugt mailto: mit URL-codiertem Body. Quelle: `m_mail.php`.

**F-GST-077 Eingehende Mails importieren (ImportMails, Cron `importEmails`)** – Pro IMAP-Konto (c_code `imap`: Host;Port;User;Passwort) und Ordner-Konfiguration (c_code `imapf`: Ordner, Anhänge speichern, `st_conf` setzen + Wert, Report automatisch senden + Bedingungsregeln `FELD|Op|Wert§…`, Mahnung schließen + Datumstyp, Reg mit Haus-Präfix, Suche der Reg-Nr. von links/rechts) werden Mails der letzten 24 h geladen; Reservierungsnummer = erste (bzw. letzte) Zahl mit ≥4 Ziffern im Betreff, auf 10 Zeichen aufgefüllt; Zuordnung zu `s_reser` (org/firm/reg); gefundene Mails samt Anhängen in `s_auto` (IDENTTYPE RG) gespeichert (Duplikatprüfung), Flag setzen (`st_conf`), Bearbeiter setzen, optional automatisch Report/PDF an konfigurierte Empfänger senden (`mailreport`-c_check mit PHP-`eval`), Mahnungen schließen. IMAP-Passwort wird beim ersten Lauf in c_code verschlüsselt (`#enc_`-Präfix). Protokoll `logs/importEmails.log`. RFC822Viewer rendert gespeicherte .eml als HTML (inkl. Datenschutz). Quelle: `controllers/helpers/ImportMails.php`, `RFC822Viewer.php`, `CronMiscController.php:1736`.

**F-GST-078 Autoemails (Tabelle autoemails)** – Tabelle (ORG,FIRM,IDENT,RUNDATE,EMAIL,TEMPLATE,STATUS) für geplante automatische Mails je Reservierung; im Code nur Modell + `mod_assd` referenziert (vermutlich Rest/teilweise Kundenfeature; Sendelogik nicht gefunden → offene Frage). Quelle: `mysql_autoemailsmodel.php`, Migration 20230214.

**F-GST-079 Textbausteine (s_text)** – Schlüsselbasierte Textbausteine (ORG,FIRM,TEXTKEY(10),DESCRIPT,TEXTMEMO) mit Picker (Paste in Reservierung/Brief); CRUD mit Suche. Quelle: `s_text.php`.

**F-GST-080 Interne Nachrichten (s_msg)** – Benutzer-zu-Benutzer-Nachrichten: Empfänger = einzelne Benutzer (Dropdown mit "online"-Symbol wenn `LASTCHECK` < 7 min (`ACTIVE_THRESHOLD`=420 s) und Ungelesen-Symbol) oder Sicherheitsstufen-Gruppe `*<SecLevel>` (alle Benutzer dieser Stufe); Optionen dringend (`MSGURGENT` X/O) und "nur aktive Empfänger"; Nachricht wird vorn in den Posteingang des Empfängers gestellt (Kopfzeilen Datum/Von/An + Text + alter Inhalt) und in 20 Spalten à 254 Zeichen (MSG01-20 → max. ~5 KB, älteres fällt weg) abgelegt; `MSGCOUNT`++, `LASTMSG`; Lesen setzt `LASTREAD`; Polling-Timer (`getMessageTimerData`, Intervall Setting `msgtimer`) liefert Dringend/Ungelesen/Zähler und Status-Änderungen der Benutzer (Tab 2); Vorlagen (`s_msgpa`: USERCODE '' = öffentlich, sonst privat; DESCRIPT, Empfänger, Text, dringend/aktiv) anlegen/löschen; "Alle löschen" leert eigenes Postfach. Systemseitig nutzbar (`sendMessageControl` aus Konfigurationszeile `Absender;Empfänger;Text;aktiv;dringend`). Quelle: `s_msg.php`, `mysql_s_msgmodel.php`.

### Suche, Fundsachen, Telefon, Dokumente

**F-GST-085 Reservierungs-Schnellsuche (m_search)** – Suchtypen nach erster Stelle des Regcodes (1. Zeichen = Reservierungsart) und zweiter Stelle der Suchart: `1` Zimmer-Präfix, `3` Freitext (MATCH1/MATCH2 LIKE, Ort, Name1-3, Straße, REG exakt, Zimmer exakt), `5` Matchcode-Präfix; Datum + Checkbox "mehr Tage" (aus: nur Anreise ≤ Datum und Abreise > Datum; an: alle ab Datum, sortiert nach Anreise). Ausgabe: Reg, Matchcode, Pfad (x/y), Check-in-Status, An-/Abreise, Nächte, Personen, Zimmer (MIN), Ort+Name, Farbe (BGR-Hex-Konvertierung). Gast-Join über Gästehaus. Orgs wählbar, +/- Tag-Buttons. Quelle: `m_search.php`, `mysql_s_resermodel.php:1249`.

**F-GST-086 Fundsachen (s_lostfind)** – Fundsache je Haus: IDENT (13 Zeichen zufällig, eindeutig geprüft), ROOM (Zimmer-Auswahl: nur gültige Zimmer, DTO>heute oder leer), REGDATE (Fundtag), DESC, IMAGE (Foto als Data-URI MEDIUMBLOB, Einfügen/Löschen), HKUSER (meldende Housekeeping-Kraft, sonst USER), COLLECTED (abgeholt) mit COLNAME (Pflicht wenn abgeholt) + COLDATE (Zeitstempel beim Abhaken). Hilfsliste "frühere Reservierungen": Reservierungen, die am Vortag des Fundtags (`s_reser_d.REGDATE`) im Zimmer waren (Gäste-Zuordnung zur Kontaktaufnahme). Anlage auch durch Housekeeping-Web/Tablet (`m_internet` erzeugt Einträge mit Housekeeper-ID+Zufall). Bild-Endpunkte `getImage` (JSON) und `showImage` (Binär, Standardbild als GIF). Quelle: `s_lostfind.php`, `mysql_s_lostfindmodel.php`, Migration 20260924/20261113.

**F-GST-087 Telefonanlagen-Daemon (s_phone)** – CLI-Daemon (kein Web-Controller trotz Ablage in controllers/): TCP-Server (Standard 0.0.0.0:5000, max 50 Clients), nimmt Meldungen der Telefonanlage an: `ROOM_STATUS <Zimmer> CLEAN|DIRTY|INSPECT` (→ `s_rstatus` upsert), `CHARGE <Zimmer> <Betrag> "<Text>"` (→ Tabelle `charges`, Betrag>0), `PING`→`PONG`; sendet im Sekundentakt offene `phone_commands` (PENDING→SENT): `ENABLE_PHONE <Zimmer>` bei Check-in / `DISABLE_PHONE <Zimmer>` bei Check-out. Keine Authentifizierung, Tabellen (`charges`, `phone_commands`, `s_rstatus`) nicht im übrigen Schema → vermutlich Prototyp. Quelle: `s_phone.php`.

**F-GST-088 Dokumenten-Massenimport (w_documents)** – Einmalwerkzeug: liest Tabelle `s_auto_new`, lädt Dateien aus festem Windows-Pfad, schreibt sie base64 in `s_auto` (IDENTTYPE RG). Läuft nur mit `?action=YES`, ohne Rechtecheck/Escape → Migrationsrest, nicht übernehmen. Quelle: `w_documents.php`.

### Cron / DSGVO (gästebezogen)

**F-GST-090 Dublettenbereinigung (Cron `deduplicateGuests`)** – Gruppiert Gäste eines Gästehauses nach identischer E-Mail (case-insens., nicht leer), Ziel = bevorzugt `NOTE=':-)'`, sonst jüngster Datensatz; alle übrigen werden per Merge (mit Datenübernahme) in das Ziel zusammengeführt; globaler Lock (2 h), Zeitlimit 115 min; Protokoll kompakt (nicht in DB). **Gefahr:** Gleiche E-Mail ≠ gleiche Person (Familien, Gruppenbucher, Agenturen). Quelle: `CronMiscController.php:1446`.

**F-GST-091 Anonymisierung Gäste nach 2 Jahren (Cron `LhaAnonymizeGuests`, kundenspezifisch LHA)** – Gäste, deren letzte Abreise (`s_guest_st`) >2 Jahre zurückliegt, werden auf Initiale+`*` anonymisiert (NAME1-3, LASTNAME, FIRSTNAME, STREET, ZIP, CITY, STATE, COUNTRY, ZIP_CITY, SALUTATION, SALUT1, PHONE, PHONE2, FAX, EMAIL, MATCH1/2), USER=`*DATAPROT`; anschließend Reservierungsfelder MATCH1/2, IN_MAIL, MEMO. Quelle: `CronMiscController.php:1649`.

**F-GST-092 Löschfristen Reservierungen (Cron `LhaDeleteOldReservations`)** – löscht nach 7 Jahren Abreise alle Reservierungsdaten (s_reser_a/bo/cr/d/p/pa/pr/rb, s_reserlog, s_dates, s_jhead/s_journal nur mit JSTATE='' = offene) und `s_reser`. Quelle: `CronMiscController.php:1710`.

**F-GST-093 Anonymisierung per Konfiguration (Cron `aoMarkReserForAnonymisation` + `aoAnonimizeReg`, Kunde "AO")** – Markiert Reservierungen mit Abreise >2 Jahre `RUSER10='A'` (zu anonymisieren), setzt `N` (behalten) wenn offene Posten auf Konten 16015/16016/21000/46000/44000/44002 (Anwalt, Inkasso, Forderung, Guestledger, Anzahlungen), und wieder `A` wenn ausgeglichen; `aoAnonimizeReg` leert je konfigurierter Tabelle/Feldliste (c_code `kertos`: Tabellenname → Felder; MATCH1 auf 2 Zeichen gekürzt) in Batches von 1000 und setzt `RUSER10='D'`, USER=`*DATAPROT`. Quelle: `CronMiscController.php:1743-1990`.

**F-GST-094 Weitere Gäste-Cron/Sync** – CRM-Export (`sjhCrmUpload`, `sjhCrmUploadReservations`: Kundenexport an externes CRM, CRMID), Datensynchronisation PMS2/PMS3 (`download/uploadDataFromPMS2/3`, `uploadCustomerData`, `uploadCustomerStData`, `readCachedFiles*`, `readCachedGuestStFiles*`, `CSyncJob`/`GuestStatsJob`-Warteschlange für geteilte Gäste bei Hauskonfig `sharedGuests`) – Altlast des Mehrinstallations-Betriebs, im Neubau nicht relevant. Quelle: `CronMiscController.php:119-1070, 1069-1446`; `controllers/helpers/SyncJob.php`, `GuestStatsJob.php`.

### Seminare / Veranstaltungen / Programme

**F-GST-100 Seminarstamm (s_seminar)** – Seminar/Kurs je Haus (Bildungs-/Tagungshaus-Betrieb, stark kundenspezifisch, u. a. Statistik für Bildungsförderung NEBG). Kopf: IDENT (17 Zeichen, intern: Julian-Datum+ms+Zufall), SEMINARID (20, UPPERCASE, frei oder aus Nummernkreis `seminarid` = ANUMBER+NNUMBER), SEMGROUP, SEMCODE (Seminartyp, steuert Regcode-Mapping), SEMSTATUS, ARTICLE, SEMNAME1/2, SEMDESC01-05, SEMTEXT01-09, SEMUSER01-10 (frei), Kategorien SEMCAT1/2, SEMSTAFF/SEMORGA (Referent/Organisator als Gast-Nr.), LOCATION, BOARDTYPE/BOARDSTART, ARRIVAL/DEPARTURE + AENDTIME/DSTARTTIME, SEMDAYS, SEMMIN/SEMMAX, Zähler SEMNUMBER/SEMLECT/SEMWAITING/SEMFREE, Marketing-Flags (SEMWEB, FLYER, PRESS, INTERNET), SEMQUOTA, Farben, Bildungsfelder (EDUID1/2, SUBJECTID1/2, MINOV, STATINCL), Statistik PARTNUMT/U/W, CHILDT/U/W, FEMALET, PARTDAYT/U/W. 7 Tabs (Stammdaten, Details, Teilnehmer, Referent, Beschreibung, Text, Statistik). Regeln: SEMINARID und IDENT eindeutig je Haus; Anreise-Endzeit nicht vor Anreisezeit, Abreise-Startzeit nicht ab Abreisezeit (bei 00:00 ausgenommen). Ohne Kontingent (`SEMQUOTA` leer) und ohne Gast wird beim Anlegen automatisch ein **Pseudo-Gast** (Nummernkreis `guest`, ggf. `sharedgnum`, Lock `c_number`) mit Seminarname als Name/Match1 und SEMINARID als Match2 angelegt – dieser Gast ist der Rechnungs-/Buchungsanker der Seminarreservierungen. Löschen ohne Abhängigkeitsprüfung (Reservierungen mit MATCH3=SEMINARID bleiben verwaist). Filterspalten werden pro Benutzer gemerkt. Quelle: `s_seminar.php:626-985`, `mysql_s_seminar.php`.

**F-GST-101 Seminar-Teilnehmerzuordnung & Zähler** – Reservierungen gehören zum Seminar über `s_reser.MATCH3 = SEMINARID`. Die Rolle ergibt sich aus dem Regcode (`c_code regcode`, CONTROL Pos.71 = P Teilnehmer / L Referent / W Warteliste; Pos.72/73 = Y für Grid Teilnehmer bzw. Referent). `updateSeminarNumbers` (bei jedem Reservierungs-/Seminar-Speichern): SEMNUMBER = Σ NUMBER Teilnehmer-Regcodes, SEMLECT, SEMWAITING, SEMFREE = SEMMAX − SEMNUMBER (kann negativ werden), PARTNUMT = Teilnehmer+Referenten, PARTNUMU nur initial = Teilnehmer; Obergrenze 1000 Reservierungen je Seminar (hartes `LIMIT`). Grids "aktive Buchungen" je Reiter Teilnehmer/Referenten: Zeitraum, Rollen-Regcode-Beschreibung, STAYTYPE (Y/ /Y/ je nach GUEST_R/G/I = Seminar-Pseudogast), Alter bei Seminarbeginn aus Gast-BIRTH, Sortierung nach Alter mit leerem Geburtsdatum zuletzt. Quelle: `s_seminar.php:999-1112`, `mysql_s_seminar.php:211`.

**F-GST-102 Seminarstatistik "Berechnung" (calculateStatistics)** – Formeln: Gewicht PARTNUMW aus Code `eduid2` (CONTROL `…;Gewicht;Gewicht2;…`, Gewicht2 nur wenn MINOV = `X`), sonst manuell, sonst gespeichert; PARTNUMU: manuell >0, sonst gespeichert >0, sonst Summe der Teilnehmer-Reservierungen mit ≥1 Übernachtung; PARTDAYT = PARTNUMT × SEMDAYS × PARTNUMW; PARTDAYU = (PARTNUMU − CHILDU) × SEMDAYS; PARTDAYW = PARTDAYU × PARTNUMW; CHILDT/U/W und FEMALET manuell (sonst gespeichert). Förderstatistik-Spezialität eines Kunden. Quelle: `s_seminar.php:1298-1500`.

**F-GST-103 Seminar-Teilnehmerimport (Datei)** – Upload XLSX/CSV (CSV-Encoding-Erkennung; mehrsprachige Spaltenköpfe über `translateImportHeader`), Pflichtspalten FIRSTNAME, LASTNAME; erlaubt EMAIL, STREET, ZIP, CITY, NATION, PHONE, NUMBER (Default 1, positive Ganzzahl), TEMPLATE, ROOM, DIET, ARRIVAL, DEPARTURE (Datumsparser; leere Zeiten = Seminarzeitraum; Plausibilität gegen Seminarzeitraum), NOOVERNIGHT, LECTURER. Vorschau (`importPreview`) validiert alle Zeilen (Fehler zeilenweise, alles-oder-nichts), danach pro Zeile `dataImport`: Regcode aus Seminarcode-CONTROL-Segmenten (Teilnehmer; Referent `l`; ohne Übernachtung `n`, Referent ohne Übernachtung `m` mit eigener Verpflegungsart Segment 6/8), Gast-Dublettensuche (Vorname+Nachname **oder** E-Mail je nach Internet-Quellen-Code `is_reser` Pos.20), bestehende nicht stornierte Reservierung desselben Gasts im Seminar → Zeile übersprungen; DIET wird in konfiguriertes Gastfeld (`dietfield`) übernommen; danach wird die Reservierung **über die Web-Buchungsschnittstelle (m_internet, XML `<bookings>`)** erzeugt (Pmsid aus Code `pmsidp`/Seminarcode), inkl. Zimmerzuweisung wenn ROOM, Farben aus `semcolor`, Verpflegungsart/-start, Inklusivleistungen. Antwort pro Zeile XML success/message. Quelle: `s_seminar.php:1501-2010`.

**F-GST-104 Regcode-Umstellung bei Statuswechsel** – Seminar-Status (`semstatus`-Code, CONTROL = Mapping alt→neu Regcode) kann beim Speichern auf alle Reservierungen des Seminars angewandt werden (z. B. Warteliste → Teilnehmer bei "bestätigt"); Vorab-Abfrage `getRegcodeRemap` listet betroffene Regs und fragt per Messagebox; Anwendung über volle Reservierungskaskade (`ReservationsHelper`, inkl. Journal). Quelle: `s_seminar.php:2025-2190`.

**F-GST-105 Referenten/Mitarbeiter (getStaffData)** – liefert Gastdaten des Referenten/Organisators (SEMSTAFF/SEMORGA = Gästenummer) für das Formular; Referent = normaler Gast + Reservierung mit Referenten-Regcode. Es gibt keine eigene Referenten-Entität, kein Honorar. Quelle: `s_seminar.php:2012`.

**F-GST-110 Programmpunkte/Attraktionen (s_attract)** – Stammdaten für buchbare Zusatzprogramme: ATTRACT (8), DESCRIPT, DIRECTIONS (Anfahrt/Text), STARTTIME/ENDTIME, TRIPTIME (Fahrzeit min), SUPPLI (Lieferant), ARTICLE (Abrechnungsartikel), BOARDSLOT (Verpflegungsslot: Programm ersetzt Mahlzeit, "Board-Event"), GROUPSIZE/MAXGRPTIME/MAXPRSTIME/PAYGRP (Gruppengröße, max. Zeit je Gruppe/Person, Zahlende je Gruppe – Freiplatzregel), ORDER (Bestellung an Lieferant senden), VOUCHER (Gutschein drucken), Farben, DISABLE. Über Domänenklassen EventType/EventTypeRepository. Quelle: `s_attract.php`, Schema `s_attract`.

**F-GST-111 Programmpakete (s_attrpack, s_attrpack_event, m_attrpack, m_attr_sel)** – Paket (PACK, ARTICLE, MAXNUM Auswahlgrenze, Farben) enthält Events (ATTRACT, DAYINDEX Tag-Offset, Start/Ende/Fahrzeit-Überschreibung). `m_attrpack`/`m_attr_sel`: Dialoge in der Reservierung zum Zuordnen eines Pakets/einzelner Programme. Speichern ersetzt alle Events des Pakets (`deserializeEvents`). Quelle: `s_attrpack.php`, `s_attrpack_event.php`, `mod_event_package.php`, `mod_package_event.php`.

**F-GST-112 Programme je Reservierung (s_reser_event)** – Reservierungs-Event (ID, IDENT, POSITION=Pfad, PACK, ATTRACT, TITLE, DESCRIPTION, REGDATE, Zeiten, TRIPTIME, NUMBERAT Personen, LOCKED, ORDERID/VOUCHERID + OLD_*): `mod_reservation_event` mit Regeln `canOrderBeSent` (Typ ORDER + Lieferant), `canVoucherBePrinted`, `isBoardEvent`, `isOneTimeEvent`. Ausgabe über Mail-Actions (Itinerary, Directions, Summary, Voucher, Order, Supplier-Events) siehe F-GST-073. Quelle: `mod_reservation_event.php`, `lib/mail/actions/*`.

**F-GST-115 Mail-Hilfsmodelle** – `Gender` (Konstanten male/female, nur für Anreden/Statistik). Quelle: `models/Gender.php`.

## 3. Daten (Teil 1: Gäste, Teilnehmer, Firmen)

| Tabelle | Schlüssel | Bedeutung / Auffälligkeiten |
|---|---|---|
| `s_guest` | ORG,FIRM,GUEST | Gästestamm; char-Spalten ohne Trim, Kollation utf8mb3_bin (case-sensitiv!), Datumswerte `0000-00-00` als "leer"; `DELETE` char(1) ist **kein** Löschen sondern Kennzeichen; Kreditkartennummer Klartext |
| `s_guest_a` | ORG,FIRM,GUEST | Zusatz-Zuordnung (SUB*) für geteilte Stämme/Kontakte |
| `s_guest_st` | ORGC,FIRMC,IDENT,POSITION,TYPE | Aufenthalts-/Umsatzstatistik je Gast (Gast-Key ORG/FIRM/GUEST ist **nicht** im PK) |
| `s_guest_p` | ORG,FIRM,GUEST,ORGC,FIRMC,ARTICLE,PRICEDATE | gastspezifische Preise/Rabatte |
| `s_blacklist` | BLACKIDENT | SEARCH1/2 mit `utf8mb3_general_ci`, Rest `_bin` |
| `s_customer` | LOGINNAME | geteilte DB; bcrypt-Passwort |
| `s_firm` | ORG,FIRM | Haus; ORGC/FIRMC = Gästehaus |
| `r_firm`, `r_guest` | LISTIDENT / REPIDENT | Hauslisten / gespeicherte Gäste-Selektionen |
| `s_reser_pa` | ORG,FIRM,IDENT,NO (+PKEY) | Teilnehmer; NO wird beim Speichern neu nummeriert |
| `merge_log` | – | genau ein Datensatz, überschrieben |
| `w_sguest`, `w_blacklist` | – | Session-Arbeitstabellen (Array-Modelle) |
| `s_auto` | ORG,FIRM,IDENTTYPE,IDENT1,POSITION | Dokumente/Anhänge **als Data-URI (base64) in der DB** |

Codes/Konfiguration in `c_code`(Gruppen): `scandoc`, `scanweb`, `avs`, `bm`, `feratel`, `wlcm`, `exportpart`, `m_part`, `yhamerge`, `reportjoin`, `scanmap`, `in_gnorf`. Zahlreiche Integrationszugänge liegen dort (Klartext, DB).

### Daten (Teil 2: Korrespondenz, Seminare, Sonstiges)

| Tabelle | Schlüssel | Bemerkung |
|---|---|---|
| `a_reports` | NAME, LANGUAGE, CATEGORY (+FIELD) | Brief-/E-Mail-/Report-Vorlagen; REPORT = Designer-JSON, CODE = **PHP, wird per eval ausgeführt**, NOTES |
| `a_mails`-Daten | – | liegen in `a_reports` (CATEGORY E-Mail); Textteile in Abschnittssyntax `#section:` |
| `autoemails` | ORG,FIRM,IDENT,RUNDATE | geplante Mails, Sendelogik nicht auffindbar |
| `s_msg` | USERCODE | Posteingang: MSG01-20 (je 254 Zeichen), MSGCOUNT, LASTMSG, LASTREAD, LASTCHECK, MSGURGENT |
| `s_msgpa` | USERCODE ('' = öffentlich), ID | Nachrichtenvorlagen |
| `s_text` | ORG,FIRM,TEXTKEY | Textbausteine |
| `s_lostfind` | ORG,FIRM,IDENT(13) | ROOM, REGDATE, DESC, IMAGE (MEDIUMBLOB Data-URI), HKUSER, COLLECTED, COLNAME, COLDATE |
| `s_seminar` | ORG,FIRM,IDENT(17); SEMINARID eindeutig | ~80 Spalten (s. F-GST-100) |
| `s_attract`, `s_attrpack`, `s_attrpack_event`, `s_reser_event` | s. F-GST-110..112 | Programm-Modul |
| `charges`, `phone_commands`, `s_rstatus` | – | vom Telefon-Daemon verwendet, außerhalb des Schemas |
| `s_auto_new` | – | Migrationsquelle (w_documents) |
| `s_auto` | – | auch E-Mails (.eml) und Anhänge aus dem IMAP-Import |

Auffälligkeiten: SEMINARID-Zuordnung über `s_reser.MATCH3` (Missbrauch eines Freitextfelds als Fremdschlüssel); Seminar-Pseudogast als Rechnungsanker; Rollen im Regcode-CONTROL-String als Positionsbytes (70-72) codiert; SEMFREE kann negativ sein; CODE-Spalten mit PHP.

## 4. Schnittstellen / Jobs

| Schnittstelle | Richtung | Format / Transport | Hinweis |
|---|---|---|---|
| SMTP (Swift Mailer) / M365 OAuth2 | aus | SMTP, XOAUTH2 | Konfiguration in mail.ini bzw. `.mail`; TLS-Prüfung aus |
| IMAP-Import (`importEmails`, Cron) | ein | IMAP/SSL, Konten in c_code `imap`/`imapf` | Passwort im c_code mit festem Schlüssel (reversibel) "verschlüsselt" |
| Cron `deduplicateGuests` | intern | – | Merge nach gleicher E-Mail |
| Cron `yhaGuestMerge` | aus | externe API (YHA), ApiKey in c_code `yhamerge` | kundenspezifisch |
| Cron Anonymisierung/Löschung (LHA, AO) | intern | SQL | Fristen 2 bzw. 7 Jahre, hartkodiert bzw. c_code `kertos` |
| Cron CRM-Export, PMS2/3-Sync | aus/ein | HTTP/Datei | Altlast |
| scanweb Web-Check-in | ein | HTTP (Chilkat), PDF-Meldeschein als Data-URI | s. Teil 1 |
| Ausweisscanner | ein | TCP-Socket, XML | `m_scandoc` |
| AVS, Bayerwald Media, Feratel, WLCM | aus | SOAP/REST/XML | Zugangsdaten in c_code bzw. im Code |
| Telefonanlage | ein/aus | TCP-Daemon (Port konfig.) | ohne Auth |
| Seminar-Import | ein | XLSX/CSV → interne XML-Buchungsschnittstelle | |
| Teilnehmer-Excel | ein/aus | XLSX | m_part |
| REST `api` (Kundenportal) | ein | JSON, Login `s_customer` | Bestätigungsdaten/E-Mail-Daten per API |
| ZUGFeRD/XRechnung-PDF | aus | PDF/A + XML | in Mailversand eingebettet |

## 5. Schwächen / Fehler im Altsystem

1. **Code-Ausführung aus der DB**: `eval()` für `a_reports.CODE`, `c_check.VFUNCTION`, Config `aamatch1`, `mailreport`; freies SQL-Feld in r_guest. Wer Schreibrecht auf diese Tabellen hat, hat Server-Codeausführung.
2. **SQL-Injection-Muster** durch String-Konkatenation (m_search, s_lostfind, m_part Export/Feratel/WLCM, r_guest-Filter, MergeCandidatesFinder, w_black, ImportMails `getIdentFromSubject`, CronMisc Anonymisierung).
3. **Geheimnisse im Klartext/Code**: Integrationszugänge in `c_code`, fest einprogrammierte Basic-Auth in AVS, **fester AES-Schlüssel und feste IV im Quelltext** für IMAP-Passwörter (Verschlüsselung nur Fassade), M365-Client-Secret in mail.ini.
4. **Unsicherer Dateiupload** in m_part (ungeprüft in öffentliches Verzeichnis); Bild-/Dokument-MIME aus gespeicherter Data-URI an Browser (XSS/Sniffing); Dateien als base64 in der DB (`s_auto`, `s_lostfind.IMAGE`, E-Mails mit Anhängen) → DB-Aufblähung.
5. **TLS-Prüfung abgeschaltet** (SMTP, Bayerwald); Swift Mailer ist End-of-Life.
6. **DSGVO**: Kreditkartennummer/Ablauf/Name und Bankdaten im Klartext in `s_guest`; Diät-Daten (Gesundheit) ohne Kennzeichnung; Ausweisscans in `s_auto` ohne Löschfrist; Anonymisierung/Löschung nur als kundenspezifische Crons mit hartkodierten Fristen (2/7 Jahre) und teils unvollständig (Anonymisierung der Reservierungen vergleicht `ident = firmc`, offensichtlicher Fehler; kein Löschen von Kontakten, Raten, Statistik, `s_auto`, Mails); kein Auskunfts-/Exportweg, keine Einwilligungsverwaltung außer Flag `ADR_LOCK`/`CONSENT`; `s_guest` delete lässt Kontakte/Stats/Raten verwaist; Merge-Protokoll nur 1 Datensatz.
7. **Dubletten/Merge**: Cron-Dedup nur nach E-Mail (falsche Zusammenführungen bei Gruppenbuchern/Agenturen); Teil-Merges bei gesperrten Reservierungen hinterlassen Zwischenzustand; Salutation-Generator doppelt implementiert; Merge-Kandidaten-Finder per SQL-Konkatenation.
8. **Blacklist**: leere Suchfelder wirken als Wildcard (Falschtreffer), Treffer = Substring-Vergleich, Helfer liefert beim 2. gleichen Aufruf `false` (Cache-Bug), nur Warnung, Blockierung nur im Kiosk; w_black-Update ohne Rechteprüfung.
9. **Platzhalter-Substitution** ist 3-4-fach implementiert (m_letter, a_mails, MailSubstitutionHelper, MailData) mit abweichendem Verhalten; Bug `guestcode4` liest `guestcode5`-Schlüssel; Mails werden außerhalb Produktion/Test stillschweigend nicht versendet (kein Fehler, kein Log).
10. **IMAP-Import**: Reg-Nr. aus Betreff geraten (erste/letzte Zahl ≥4 Ziffern), nur Mails der letzten 24 h – Ausfall eines Tages = Mails verloren; SQL aus Betreff.
11. **Seminar**: Zuordnung über Freitext MATCH3; hartes Limit 1000 Reservierungen; Löschen ohne Referenzprüfung; Rollen in Positions-Strings; Import über interne Web-Buchungs-XML (fragil); kundenspezifische Förderstatistik im Standardcode; Pseudogast je Seminar verschmutzt Gästestamm und Statistiken.
12. **m_part**: kein Gesamt-Transaktionsrahmen, NO-Renummerierung beim Speichern, riesige Controller (3195 Zeilen), landesspezifische Sonderregeln (Spanien) im Kern.
13. **Org-spezifischer Code** (YHA, SOK, SJH, A&O, LHA, AO, NEBG) im generischen Quelltext; `w_documents` mit festem Windows-Pfad; `s_phone` Prototyp ohne Auth; `s_customer` in gemeinsamer DB.
14. **s_msg**: Nachricht passt in 20×254 Zeichen, ältere werden abgeschnitten; Polling statt Push; "online" nur über LASTCHECK-Heuristik.

## 6. Empfehlung Neubau

**Entities (Haus-DB, `database/migrations/house`)**
- `guests` (Name, Anrede, Adresse, Land, Sprache, Geburtsdatum, Kontakt, Notiz, `marketing_consent_at`, `anonymized_at`; **keine** Karten-/Bankdaten), `guest_contacts`, `guest_documents` (Ausweis: Typ, Nummer, Ablauf; Scan als Datei in privatem Storage, Löschfrist), `guest_merges` (Audit je Merge: Quelle, Ziel, Umhängungen JSON, Benutzer, Zeit), `blacklist_entries` (mehrere Kriterien, **alle gefüllten Kriterien müssen passen**, Grund, Gültig-bis, Stufe warnen/blockieren), `companies` (Firmen/Kunden; Gäste firmenweit oder je Haus per Haus-Einstellung), `participants` (Reservierung, Position, Gast optional, Meldeschein-Pflichtfelder je Land, Allergie/Diät als eigenes sensibles Feld → Phase 7), `participant_imports` (Datei, Zeilen, Fehler).
- Korrespondenz: `message_templates` (Typ brief/mail, Sprache, Betreff, Body als **Blade/Markdown mit fest definierter Platzhalterliste**, kein PHP), `mail_logs` (Empfänger, Betreff, Status, Fehler, Bezug Reservierung/Rechnung, Anhänge als Dateiverweis), `correspondence_entries` (statt Memo-Text), `text_snippets`, `internal_messages`.
- Sonstiges: `lost_found_items` (Foto als Datei), `seminars`/`events` nur falls Alex Bedarf bestätigt (siehe Fragen), sonst Gruppenbuchung (Phase 6).

**Actions/Services**
- `MergeGuestsAction` (transaktional, alles-oder-nichts, Sperren per DB-Lock, Protokoll), `FindDuplicateGuests` (Vorschlagsliste, Name+Geburtsdatum+Adresse/E-Mail, nie automatisch), `CheckBlacklistAction`, `AnonymizeGuestAction` + geplanter Job mit konfigurierbaren Fristen (Gast, Meldeschein, Ausweis, Mails), `ExportGuestDataAction` (Auskunft Art. 15), `ImportParticipantsAction` (Excel/CSV, Vorschau + Validierung, kein Umweg über interne Web-API).
- Mail: Laravel `Mailable` + Mailer über **Microsoft Graph oder SMTP-XOAUTH2** (Entra-App, Secret in `.env`), Queue (database), Retry, Logging; Platzhalter über ein einziges `PlaceholderResolver`-Service mit Whitelist. PDF (Brief/Rechnung) über einen PDF-Renderer (Phase 10), ZUGFeRD optional.
- IMAP-Eingang nur wenn gewünscht; dann via Message-ID/UID-Checkpoint statt "letzte 24 h", Zuordnung über Referenz-Token im Betreff/Header.

**Weglassen / zusammenführen**
- Weglassen: s_phone, w_documents, s_customer-DB (durch Sanctum/Portal ersetzen), CRM-/PMS2/3-Sync, Kreditkartenspeicherung (Zahlungsdienstleister-Token statt PAN), Pseudogast je Seminar, eval-Codespalten, Feratel/AVS/Bayerwald/WLCM/YHA/scanweb zunächst (Fragen), Nachrichtenslots (eine Zeile pro Nachricht).
- Zusammenführen: Briefe + Mails + Textbausteine in ein Vorlagenmodul; r_guest-Selektionen + Gäste-Suche in Filament-Filter/Saved Views; s_firm/r_firm/m_firm in `companies`.

**Zuordnung zu den Phasen (ROADMAP)**
- Phase 5: Gästestamm, Dubletten/Merge, Blacklist, Firmen, Schnellsuche, Korrespondenzprotokoll.
- Phase 6: Teilnehmerlisten-Import, Gruppen-Teilnehmer.
- Phase 7: Diät/Allergie je Teilnehmer.
- Phase 9: Meldeschein, Ausweisdaten, Check-in-Mails, Fundsachen-Erfassung an der Rezeption.
- Phase 10: Rechnungs-/Bestätigungsmails mit PDF/ZUGFeRD, Mahnbriefe.
- Phase 11: DSGVO (Anonymisierung, Auskunft, Löschfristen), Fundsachen-Liste, Gästereports, Rechte für Blacklist/Merge.
- Phase 2: Mail-Infrastruktur und API für Bestätigungen.
- Später/optional: Seminare/Programme, interne Nachrichten, Behördenmeldungen.

## 7. Offene Fragen an Alex

1. Welche Integrationen sind im Neubau nötig: AVS, Feratel, Bayerwald Media, WLCM, YHA-Merge, scanweb (Web-Check-in), Ausweisscanner? Welche Länder-Meldepflichten (Spanien, Deutschland)?
2. Kreditkarten/Bankdaten: weiter speichern oder nur Zahlungsdienstleister-Token / SEPA-Mandat?
3. Werden Seminare/Programmpakete (Attraktionen) weiter gebraucht oder reicht Gruppenbuchung? Förderstatistik (NEBG) relevant?
4. Mailversand: Microsoft 365 (Graph oder SMTP-OAuth) bleibt? Welches Absenderpostfach pro Haus? Brauchen wir IMAP-Eingang und `autoemails` (automatische Mails nach Zeitplan)?
5. Gäste je Haus oder firmenweit (Mehrhaus-Gästestamm)? Soll Merge über Häuser hinweg möglich sein?
6. Aufbewahrungs-/Löschfristen: 2 Jahre Anonymisierung, 7 Jahre Löschung wie LHA/AO oder anders? Offene Posten verhindern Anonymisierung (wie AO)?
7. Blacklist: Warnung oder Sperre? Wer darf sie pflegen? Rechtsgrundlage/Frist?
8. Wird s_phone (Telefonanlage) und die interne Nachrichtenfunktion gebraucht?
9. Briefvorlagen: Bestandsvorlagen übernehmen (Designer-JSON) oder neu in Blade/Markdown?
10. Fundsachen: Housekeeping-Tablet-Erfassung im MVP?

## Nicht im Detail analysiert

- `controllers/m_part.php`: Feratel-XML-/AVS-/Bayerwald-/WLCM-Details nur überflogen.
- `lib/mail/actions/*` (Itinerary/Voucher/Order/Supplier-Mails), `CMail::send` (framework/lib/lib_mail.php), `RFC822Viewer.php`, `controllers/helpers/attachments/`.
- `a_mails.php`: Event-Mail-Datenaktionen und ZUGFeRD-Zweig nur grob.
- `s_seminar.php`: Listen-/Filterlogik (`listAction`, `gridAction`, `getUnderCriteria`), Import-Hilfsfunktionen (Header-Übersetzung, Datumsparser), `applyRegcodeChange`.
- `s_attract.php`, `s_attrpack*.php`, `mod_event_type`, `mod_package_event`, `mod_reservation_event`: nur Struktur.
- `controllers/api.php` (Kundenlogin), `GuestStatsJob`, `SyncJob`, CronMisc-Sync-/CRM-Teile (Zeilen 119-1446), `sjhCrm*`.
- `lib/guestMerge` Logger/Repository-Provider, `yha/*` Details.
- `templates/`, `views/`, `custom/*.json` (Label-Dateien), `mod_supplier.php`, `mod_guest_p`, `mod_guest_st`.
- SQL-Dumps/Datendateien bewusst nicht ausgewertet (Regel).
