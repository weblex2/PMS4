# Teildokument C – Kasse / Schichtabschluss (Bereich 03 Abrechnung, Kürzel BIL, F-BIL-200..299)

Quellen: `/home/pi/pms-legacy` (nur gelesen). Abkürzungen: `ctl` = controllers/, `v` = views/.
Wichtig vorab: `s_eod` ist **kein Nachtabschluss (Night Audit)**, sondern das **Schichtende/-beginn einer Kasse (POS)** mit Kassensturz, Differenzbuchung und Z-Bericht. Ein Hotel-Tagesabschluss (Datumswechsel, Logis-Auto-Buchung) liegt woanders (nicht in diesen Dateien).

## 1. Überblick (Teilbereich)

Kasse (`s_cash`) = Verkaufsdialog (Bon-Raster mit Artikel-Buttons, Zahlarten, Beleg abschließen, optional "aufs Zimmer buchen"). Der Beleg wird nicht hier, sondern in `CBill` (models/mod_bill.php, `cash=true`) bzw. `BillingService` (JS) fakturiert; die Kasse hält nur einen Pseudo-Reservierungsdatensatz `s_cash` je Kassen-Ident. Schichtsteuerung (`s_eod`, `s_count`, `a_jpos`, `s_move`) läuft über Zählerdatensätze in `c_number` (`pos-<pos>`, `journalno`, `znum-<pos>`, `gledger`, `tse-<pos>`) und schreibt Journalköpfe `s_jhead` mit TRANSACT-Codes (20 Zählung, 24/25 Kassendifferenz Beginn/Ende, 30 Kasseneröffnung, 40 Schublade). Stammdaten der Zählstückelung: `s_countca`.

Beteiligte Dateien: ctl/s_cash.php (1442 Z.), ctl/s_eod.php (1557), ctl/s_count.php (411), ctl/s_countca.php (269), ctl/posCookie.php (65), ctl/CAbstractPMSController.php (getPos), v/s_cash/view.phtml (2310 Z., JS), v/s_eod/list.phtml, v/s_count/view.phtml, v/s_countca/*, v/posCookie/*, models/mod_assd.php (getCashButtons, calculateTotalAmount, refreshPosd_stat, getAccountingReportName), models/mysql/mysql_s_jheadmodel.php (calcSEoodCashbeg/-Fields), mysql_s_eodmodel.php, mysql_s_cashmodel.php, mysql_s_journalmodel.php (lastCountedCash), lib/lib_settings.php (openDrawer), lib/fiscal/* (TSE etc.), ctl/helpers/ReservationsHelper.php (updateCashTable/Jhead/Journal), ergänzend ctl/s_move.php, ctl/a_jpos.php. Menü: conf/production/menu/PosAccounting.ini (menu010 Kasse, 020 Schichtbeginn/-ende, 030 Einlage/Entnahme, 032 Geld zählen, 035 Transaktionen, 060 Buchhaltung, 070 Kreditkarten).

## 2. Funktionskatalog

Rechte-Hinweis (gilt für alle): Zugriff nur über Menü-`level = 2`; `s_eod` hat `checkSecurityLevel()` auskommentiert (s_eod.php:37), `s_cash` hat keinen Rechtecheck, `s_countca` Stufe 20 (s_countca.php:19). Rechte aus Benutzerdaten: `RESERCASH` ('O' blendet Zimmerbuchung aus, 'X' zeigt sie), `SECLEVEL` (>= '80' = Button-Layout per Drag&Drop, **String-Vergleich**), `U_ACCESS`, `U_PAY`, `U_POSSAFE`, `R_FIRM` ('X' sperrt Org/Firm-Wechsel), `POS`.

### F-BIL-200 Kasse öffnen / Bon-Dialog aufbauen
Zweck: Kassenfenster für die POS des Arbeitsplatzes starten. Ablauf: `viewAction` ermittelt POS (F-BIL-244), liest GET `ident` (Default = POS), `newInstance`, `quickCall`, `dialogid`. Beim ersten Aufruf (nicht newInstance und quickCall) wird die Kassen-Ident gesperrt (`LockHelper::getLock([org,firm,ident], dialogid)`); schlägt das fehl, Meldung msgbox021 (Kasse in Benutzung). Sonst Heartbeat-Update des Locks. Danach `initReser` lädt/erzeugt `s_cash`-Datensatz über `CResManager::getReservation(org,firm,ident,'cash')`; Ankunft/Abreise = jetzt (UTC); ohne `s_jhead` wird Rechnung 0 + leere Zweitgrid-Zeile angelegt, sonst Grids gefüllt. Aufgebaute Controls: Textfelder (pos, billsearch, duedate, docnum, discount, p_bill/p_addr/p_pay/p_book, jinvno, resers), Buttons (cmdfirm/edit/save/exit, cmdjtext/2, cmdpv, cmdpr, i_jcmddel/add/hadd/hdel/hsp/hsp2, i_calc, i_reser, cmdbill), Combos (jauto, i_jnumber, reserf, receipt, currency, jptype1-3), billingsGrid (Spalten index, squantity, jben_date, room, jselect, jquantity, article, artd1, arrivals, pricea, jdiscount, amount) und billingsTwoGrid (jnumber, jmatch, amount, currency). Zahlarten-Combos jptype1-3 aus `s_article.getPaymentTypes` (ST_PAYMENT='Y', PTYPE nicht 4/5, `U_PAY <= Benutzer-U_PAY`, nicht DELETE/DISABLE, ACCOUNT_J != `s_firm.ACCOUNT_P` = Anzahlungskonto ausgeschlossen); jptype4/jpamount4 sind readonly (= automatisch berechneter Restbetrag/offen). Konfiguration über `c_check`-Defaults: `cmdstyle` ('free,<x>' / 'big|small,big|small'), `gridwidth` (Default 2,0,10; Altwert -> 2,2,8), `cmdprice` ('Y' hängt Preis an Buttontext). `postroom`-Code (CONTROL "ptype,article") bestimmt Zahlart+Artikel der Zimmerbuchung. Barcode-Konfig `BarcodeConfig::load`. Quelle: s_cash.php:87-339, 341-362; v/s_cash/view.phtml:86-125.

### F-BIL-201 Kassen-Instanz sperren (Default-Kasse / zusätzliche Instanz)
`lockDefaultCashRegisterAction`: Lock auf POS-Ident; Fehler -> msgbox021. `lockNewInstanceAction`: Ident = POS (3) + BENUTZERNAME (upper) + Ziffer 1..9; erste freie Instanz wird gelockt; ergibt neue Kassenfenster derselben POS pro Benutzer (max. 9). Ident ist char(17) in `s_cash.IDENT`. Quelle: s_cash.php:1191-1240; v:45-52.

### F-BIL-202 Artikel-Button-Raster laden / Seitenwechsel
Buttons stammen aus `c_code` (FIELD='cmdcash', POOL ''=global oder org+firm, nicht DELETE). Es gibt 80 Positionen: Codes 01-10, 21-30, 41-50, 81-90, 11-20, 31-40, 71-80, 91-100(letzter -> '60'), plus Set-Zeichen (2. Stelle von `article`, z. B. "*B"): Farbe je Set (0/A/K/a/k orange `#ffdab3`, 1/B/L grün, 2/C/M blau `#4da6ff`, 3/D/N aqua, 4/E/O rosa, 5/F/P rot `#ff8080`, 6/G/Q lila, 7/H/R hellblau, 8/I/S violett, 9/J/T gelb). Auswahl pro Slot: Code+POS-spezifisch vor Code allgemein; bei zwei Treffern gewinnt der mit Pool. CONTROL-Spalten (feste Positionen): 0-7 Artikel, 90-93 Menge (0 / >999 / <-999 -> 1), 95 'Y' = versteckt, 96-98 Breite, 99-101 Höhe, 102-105 left, 106-109 top, 110-117 Artikel 2, 118-125 Happy-Hour-Artikel, 126-133 Happy-Hour-Zeit (HHMMHHMM), 134-140 Wochentage-Maske (7 Zeichen '1'). Bild: `c_code.IMAGE` (data:image) -> sonst `c_icons`-Datei in `pub/images/icons` -> Fallback Datei. Bei `cmdprice='Y'` wird Preis aus `s_pricelist` (heute, Artikel nicht beginnend mit # * $) an Beschriftung gehängt. Höhe-Default: 60px für 1-12, 21-32, 41-50, 71,72, 81-92, sonst 45px. Sonderfall "YHA": Breite 64 und Höhe 32 = Standard (Position wird ignoriert). Quelle: s_cash.php:996-1189; mod_assd.php:2469 (Initialaufbau), 2886 (Slot-Auswahl).

### F-BIL-203 Button-Typen und Klickverhalten (JS)
Klick auf `cmdcash*`: Artikelcode-Präfix entscheidet: `*drawer` Schublade öffnen (F-BIL-231); `#...` springe zu Tisch-/Rechnungszeile (neue Zeile billingsTwoGrid mit jmatch); `*X` Button-Seitenwechsel (loadButtons); `$ZART` startet Abrechnung direkt mit Zahlart (jptype1 = Zeichen 2-7) und ruft `bill`; sonst Artikel (+optional Artikel 2, +optional Happy-Hour-Artikel) als Position hinzufügen, danach Speichern; Artikel mit `%` oder `#` (Prozentrabatt) lösen `refreshGridsTotals` aus. Happy Hour: aktiv wenn aktuelle Zeit (lokale Browserzeit) zwischen von/bis und Wochentag-Maske (Mo=0) '1' oder Maske leer; Rechts-Klick öffnet Button-Stammdatenmaske `c_code_b7`. Fokus springt ins Mengenfeld der letzten Zeile. Quelle: v/s_cash/view.phtml:320-546.

### F-BIL-204 Button-Layout per Drag&Drop (Admin)
`positionButtonAction`, `sizeButtonAction` schreiben left/top (Spalten 102/106) bzw. Breite/Höhe (96/99) in `c_code.CONTROL` (auf 160 Zeichen gepadded), USER, CDATE. JS nur sichtbar bei `SECLEVEL >= '80'`; Doppelklick auf Sizer setzt auf 0 zurück. Serverseitig **keine** Rechteprüfung. Quelle: s_cash.php:936-992; v:150-221.

### F-BIL-205 Button-Sektionen/Layoutstil
`getSections`: 'free' (absolute Position), 'big'/'small' (jeweils Sektion 1-12 und 13-20), sonst automatisch: Sektion klein wenn eine der zugehörigen Split-Buttons (2x/4x/8x, 30/50/90, 3x/7x/9x, 40/80/60) nicht `display:none`; Sonderfall 64x32 -> big. Quelle: s_cash.php:1246-1398.

### F-BIL-206 Positionsgrid / Zahlungserfassung auf dem Beleg
Zeilenfelder: Menge (squantity), Datum (jben_date), Zimmer, Auswahl, Artikel (Combo, Reihenfolge per `popup014` umstellbar), Beschreibung (artd1), arrivals, Einzelpreis (pricea, editierbar je Artikel-`INP_PR`), Rabatt-%, Betrag. Bis zu 4 Zahlarten je Beleg (`s_jhead.JPTYPE1-4/JPAMOUNT1-4`); 4 ist der automatisch ermittelte Restposten. Währung per Combo; Zusatz: Dokumentnummer (`DOCNUM`), Fälligkeit (`DUEDATE`), Adresse (`JADDRESS`), Text (`JTEXT`), Rechnungsrabatt-% (`discount`, Enter löst `s_reser/changeReserField` aus), Belegsuche (`billsearch`), Mini-Rechner. Änderungen laufen asynchron über `s_reser/changeReserField` (key/value, mode 'cash'). Rechnungsaufteilung: `i_jcmdhsp` verschiebt die markierte Position in eine andere Rechnung (`i_jnumber`), `i_jcmdhsp2` "alles bis heute auswählen"; beides `s_reser/splitInvoice` (keys `splitInvoice`/`splitInvoiceTillToday`). Rechnungen (jnumber) werden im Zweitgrid gelistet; Hinzufügen/Löschen `i_jcmdadd/del`, `i_jcmdhadd/hdel`. Quelle: v:127-148, 225-300, 631-743, 661.

### F-BIL-207 Kassenzustand speichern
`saveAction`: lädt Reservierungsobjekt (mode cash), zerlegt Köpfe ohne JSTATE per `Cf_rb::splitrecords` (Andreas Splitrecords), füllt billingsGrid, Transaktion: `updateCashTable` (DELETE+INSERT des s_cash-Datensatzes!), `updateJheadTable`, `updateJournalTable` (löscht/erzeugt bei jedem Save alle offenen Journalzeilen neu). Fehler -> Rollback, `resUndo` (Pool leeren), Meldung "Database Error Cash Register". Quelle: s_cash.php:364-427; ReservationsHelper.php:656.

### F-BIL-208 Positionen prüfen (validateFields) – nur für "aufs Zimmer buchen"
Prüft je Journalzeile (JTYPE leer): Artikel vorhanden (check `article1`), nicht gesperrt (`DISABLE='Y'` und JBUILDER != 2 -> `article2`), keine Logis-/Anzahlungs-/Saldoartikel an der Kasse (`OVERNIGHTS != 0` oder `ACCOUNT_J == ACCOUNT_P` oder `BALANCE` gesetzt -> `article3`), Preis 0 bei `INP_PR != '0'` (`article4`), Benutzerrecht `U_ACCESS != 'Y'` und `AR_ACCESS` ('*' immer, '-' bei negativ, '+' bei positiv) (`article5`), Leistungsdatum fehlt (`article6` 'N' bei OVERNIGHTS, sonst 'M'). Void-Betrag: `AR_VOID` '*' / '-' bei <0 / '+' bei >0 (nur berechnet, nie verwendet). Liefert zusätzlich msgbox29 "POS geschlossen" wenn `pos-<pos>` ANUMBER Stelle 12 = 'C' und `aopenpos != 'Y'` und die aktuelle Tageszahl (`jdayno` = ANUMBER). Beendet still, wenn Währungsprüfung fehlschlägt oder alles 0. Quelle: s_cash.php:450-579.

### F-BIL-209 Zustandsvergleich vor Verbuchen (saveCurrentState)
Vergleicht geposteten Beträge (amount, jpamount1-4) mit dem Serverzustand; bei Abweichung msgbox14 ("Beträge haben sich geändert"). Quelle: s_cash.php:581-601.

### F-BIL-210 Beleg abschließen (Bon fakturieren)
JS `bill`: wartet auf Formular-Refresh, `BillingService.startBilling(reservationKey, jnumber, cash=true, captureAmounts, pos)`, `billing.checkInvoiceFields()` (Fehler -> setErrors, Abbruch), `cashDialog.save()`, `billing.complete()`; bei Misserfolg Refresh. Auslöser: Button `cmdbill`, `$`-Button, Barcode = `billingBarcode`. Die Fakturierung selbst (JSTATE, JINVNO, TRANSACT '10' (Kasse; '05' = Reservierung), TSE-Signatur, Journal) liegt in `CBill` (mod_bill.php:3401 u. a.) – gehört zu anderen Teilen des Bereichs. Beleg-Text Button wechselt per `jstate`-Code (0 offen, 2 gebucht, 3, 9) und Tooltip. Quelle: v:837-885, 661; s_cash.php:250-260.

### F-BIL-211 Barcode-Scanner an der Kasse
Konfiguration Start-Taste+Modifier (`BarcodeConfig`), im Dialog `barcodeReceiver`; gescannter Code == `billingBarcode` -> Abschluss; sonst `articleService.resolveEanCode(org,firm,ean)` -> Artikel, Menge 1, hinzufügen + speichern. Quelle: v:779-835.

### F-BIL-212 Buchen aufs Zimmer – alle Artikel (storeReser)
Gast wird über Reservierungsauswahl `reserf` gewählt (F-BIL-214). Für jede w_journal-Zeile mit Menge != 0, Artikel gesetzt, JBUILDER != 2 (keine Steuerzeile) wird in der Ziel-Reservierung (mode 'edit') ein `s_reser_pr`-Eintrag angelegt: ITEMID=letzte+1, PRORDER=ITEMID, LOCKED='Y', BILLDATE=Leistungsdatum, BILLIT='42', BILLTIMES=Menge, PRICEA, PRICEC=Kassenwährung, INFO = "[#Zimmer ]<erste 3 Zeichen Kassen-Ident> <USER> <JDAYNO als JJJJ-MM-TT/SS>", JPOSNO, JDAYNO, CDATE 0000, WDATE jetzt. Kassen-Journalzeilen des Belegs werden entfernt, Beträge auf 0 gesetzt, Reservierung `BILLED='O'`; Transaktion über beide Datensätze, danach Reservierungs-Lock frei. Quelle: s_cash.php:671-803.

### F-BIL-213 Buchen aufs Zimmer – nur Gesamtzahlung (storeReserTotal / billRoom)
Zuvor wird der Beleg regulär mit Zahlart `roomPtype` (aus `c_code postroom`) abgeschlossen (JS `billRoom`); danach wird ein einzelner `s_reser_pr` mit Artikel `roomArticle` (postroom), Preis = Zahlbetrag jpamount1, BILLDATE = lokales Datum der Firma, INFO = "[#Zimmer ]<letzter Beleg erstes Wort z. B. 003/00070560>" angelegt (`mb_strstr` -> false wenn Leerzeichen fehlt). Ergebnis: Kassenzahlung wird als Forderung auf das Gästekonto gebucht (Gäste-Saldo). Quelle: s_cash.php:806-908; v:886-983.

### F-BIL-214 Gastsuche für Zimmerbuchung (fillReser)
Dropdown aller **eingecheckten** Reservierungen (`SUBSTRING(REGCODE,1,1)='2'` oder `ST_INVOICE='B'`, Abreise nach Registrierdatum der Firma, Anreise <= Registrierdatum, CHECKIO != '8', JAUTO != 'M'); Suche über MATCH1 (LIKE), REG (exakt), Gastnamen 1-3, Zimmer (6 Zeichen). Anzeige: Match, Reg, Ident, Zimmer, Ort, Name. Quelle: s_cash.php:429-447; mysql_s_cashmodel.php:26-56.

### F-BIL-215 Zahlart-Umleitung (tableRevert / rollbackRevert / releaseReservation)
Beim Zimmerbuchen wird `JPTYPE1` des Belegs geleert und Zimmer/Beschreibung an `JADDRESS` angehängt; Ziel-Reservierung wird gelockt (`s_reser`), sonst msgbox62; Ziel mit `JAUTO='M'` (Gruppen-Master) oder unbekannt -> msgbox63. `rollbackRevert` stellt JADDRESS/JPTYPE1 zurück (msgbox64). `releaseReservation` gibt den Lock der Ziel-Reservierung frei. Quelle: s_cash.php:603-668, 1404-1418; v:1060-1135.

### F-BIL-216 Prozentrabatt-Refresh (refreshGridsTotals)
Lädt Reservierung (org/firm/ident/mode), setzt Pfad `count`, liefert JSON aller Grids und Summen, damit Prozent-Rabatt-Artikel (`%`/`#`) ihren Betrag aus dem Beleg neu errechnen. Quelle: s_cash.php:1421-1440.

### F-BIL-217 Bon-Druck / Vorschau
`cmdpr` (Druck) / `cmdpv` (Vorschau) -> `CashDialog.reportPreview`; Receipt-Combo `receipt` (s_reser.RECEIPT; `disableUnavailableReports`); linke Maustaste druckt Gast-Unterschriftsbeleg, rechte überspringt. Berichtsname: `CAssd::getAccountingReportName(basis, pos)` wählt `a_reports.NAME` in Reihenfolge Basisname + Cookie-POS + Sprache > + Parameter-POS + Sprache > + Sprache > Basisname. Quelle: v:620-625, 1076-1090; mod_assd.php:2443.

### F-BIL-220 Schichtdialog "Beginn/Ende" öffnen (s_eod list)
Seite 1 zeigt POS (Combo `posd` mit Kasse + zugehörigem Safe, nur wählbar wenn `U_POSSAFE='Y'` und Safe != Kasse und `canUserSwitchPos`), Tagesnummer `jdayno` im Format JJJJ-MM-TT/SSSS aus `c_number pos-<pos>`.ANUMBER (Stellen 1-4,5-6,7-8,9-12), Org/Firm-Wechsel (gesperrt bei `R_FIRM='X'`). POS-Ermittlung: Cookie `POS` + User-POS, sonst Cookie, sonst blank+User-POS (c_code `pos`; erste 3 Zeichen CONTROL). Typ der Handlung (`typeProcess`): 'begin' wenn POS geschlossen (ANUMBER[11]='C'), 'end' wenn offen (`checkShiftProcessing`, JS). Dreiseitiger Ablauf: Seite 1 Kassenstatus, Seite 2 Zählgrid (`cashGrid`), Seite 3 Kassensturz-Ergebnis (cashbeg … cashminus, cashtext). `updateValuesAction` aktualisiert Defaults + Zählgrid für andere POS. Quelle: s_eod.php:40-255, 135-142; v/s_eod/list.phtml:44-60, 328-540.

### F-BIL-221 POS sperren für Schichtvorgang (lockCnumber)
Sperrt `c_number pos-<pos>` für den Dialog (kein Retry). Falls `c_code posd` CONTROL[120]='Y' (oder POS '015' und Flag != 'N') zusätzlich Lock `m_internet` (Internet-Buchungsabruf läuft -> Fehler). Antwort: success, msgbox02 (belegt, "nochmal versuchen") oder Fehler. Bei Firm `SIGCREATE='6'` (DE-TSE) prüft es `c_number tse-<pos>`.ANUMBER (Datum): < heute -> `tsebackup=true`. Quelle: s_eod.php:1338-1389.

### F-BIL-222 TSE-Backup (tseBackup)
Nur `SIGCREATE='6'`. Lokale TSE (Setting `tsecloud != 'Y'`): `FISCAL::storeTseInfo` + `FISCAL::export` (Backup in `s_tsebackup`), sonst Fehler "TSE Backup fehlgeschlagen". Cloud-TSE: nur bei `date('w')==1` (Montag, Kommentar sagt "first day of month") `w_tsecloud::closeOpenTransactionsAction(tseId)` (TSE-ID aus `c_code germany1` CONTROL Feld 2). Läuft vor Kasseneröffnung. Quelle: s_eod.php:1530-1556.

### F-BIL-223 Kasse eröffnen / neue Schicht beginnen (changePOSDayNumber)
Nur wenn POS geschlossen ('C'); sonst Fehler "POS already open!". Neue Tagesnummer: Schichtnr = Stellen 9-10 + 1; wenn ANUMBER-Datum >= lokales Datum: Datum + neue Schichtnr (2-stellig <10, sonst unformatiert), sonst heutiges Datum + '01'. TSE-Signatur (SIGCREATE='6') mit "Kasseneroeffnung"/"SonstigerVorgang". Locks: `journalno`, Z-Zähler (`znum-<pos>`). `newHead(30)`: Journalkopf TRANSACT 30 mit JINVNO = neuer POS-Belegzähler (`NNUMBER+1`, bei `INVNO_ST='Y'`: `NNUMBER2+1+50000000`), IDENT = POS(3)+Journal(2)+JOURNALPNO rechtsbündig 12, JDAYNO neu, JSTATE '2', JBLOCKNO 0; zugehörige Leerzeile in `s_journal` (JTYPE ' ', JBUILDER '1'). `s_eod`-Datensatz (Z-Nr = `znum.NNUMBER - 90000000 + 1`) wird angelegt/aktualisiert mit JINVNOS. Danach, falls `c_code posd` CONTROL[36..65] (Schubladen-Adresse) gefüllt: eigener Journalkopf TRANSACT 40 + TSE "OeffnenSchublade", Fehler dabei brechen nicht ab, anschließend physisches Öffnen (F-BIL-230). Antwort: neue `jdayno`. Eine Transaktion pro Teil (Zähler, POS, Z-Zähler, s_eod, Kopf, Zeile). Quelle: s_eod.php:1036-1283.

### F-BIL-224 Geld zählen / Zählprotokoll buchen (bookCountedCash, TRANSACT 20)
Eingabe: Zählgrid (Artikel=Stückelung, Menge, Preis, Währung, Betrag), `lastCount` (Wiederholung ohne Änderung -> **nicht erneut buchen**, nur Summen zurück), `posd`, `form` ('s_count' oder s_eod). Summe: `calculateTotalAmount` (Σ je Zeile AMOUNT, in Hauswährung umgerechnet über `exchange()`, gerundet auf Setting `roundd`). TSE-Signatur bei SIGCREATE='6': Vorgang "SonstigerVorgang", Daten `Geldzaehlung^<Summe>`. Nummern: POS-Belegzähler +1 (INVNO_ST-Regel wie oben), `journalno` gesperrt, NNUMBER2+1. Journalkopf: TRANSACT 20, JSTATE '2', AMOUNT/EAMOUNT = Summe, JDAYNO aus POS, CURRENCY = Hauswährung. Je Gridzeile mit numerischem Betrag eine `s_journal`-Zeile (JTYPE 'C', Artikel, Menge, Preis, Währung, ECURRENCY, **ohne** Leistungsdatum); leeres Zählgrid -> eine Zusammenfassungszeile (JBUILDER '1', JBEN_DATE lokal). Antwort in s_eod: Ergebnis von `calcFields` (F-BIL-226), in s_count: Reportname + Kopf/Zeilen für Beleg-Druck. Quelle: s_eod.php:257-463.

### F-BIL-225 Zählmaske "Geld zählen / Schublade" (s_count)
Eigenständiger Dialog (Menü 032): POS wie F-BIL-220, Zählgrid aus `s_countca` (gültig heute: `POS=''` oder = POS und `DFROM <= heute` und (`DTO='0000-00-00'` oder `heute <= DTO`)), Spalten editierbar gemäß INP_QU/DE/PR/CU/AM = 'Y' (sonst readonly), Total live (`totalSum`), Letzte Zählung wiederholen (`lastCounting`/`lastCountedCash`: Zeilen des jüngsten Kopfs TRANSACT 20 zur IDENT-Vorsilbe `<POS><Journal>`), Buttons Schublade (cmddrawer), Zählen/Löschen (recash/delcash), Buchen (cmdcash), Druck/Vorschau; Meldung msgbox32 bei Summe 0 (Bestätigung). Ruft `s_count/check` (POS sperren/öffnen), danach `s_eod/bookCountedCash` mit form='s_count'. Quelle: s_count.php:29-172, 174-219; v/s_count/view.phtml.

### F-BIL-226 Kassensturz-Berechnung (calcFields)
Formeln (Rundung `roundd`): `cashbeg` = `eamount` des letzten Zählkopfs (TRANSACT 20) desselben Journals und POS mit `jdayno < aktuelle jdayno` (Vorschicht-Zählung), sonst 0. Summen über alle Journalzeilen der aktuellen Schicht mit `ACCOUNT_J = s_firm.ACCOUNT_CA` (Kassenkonto) **oder** `JTYPE='P'`:
- Kassenkonto und TRANSACT 24/25 -> `cashdiffst += EAMOUNT` (Differenzen);
- sonst TRANSACT >= 15 (Buchhaltungsvorgang: Einlage/Entnahme 15-18 …) -> EAMOUNT >= 0: `cashcredit +=`, sonst `cashdebit -=` (positiv gehalten);
- sonst (<15: Verkauf 05/10, Korrektur 12) -> `cashsales +=`;
- `paycash += EAMOUNT` für Kassenkonto; `payall += EAMOUNT` für alle Zeilen.
`cashcalc = cashbeg + cashdiffst + cashcredit - cashdebit + cashsales`; `residue = cashcount - cashcalc`; `<0` -> `cashminus`, `>0` -> `cashplus`. TRANSACT ist `char(2)`, Vergleich `>= 15` ist numerisch-lose (Buchstaben kippen). Quelle: s_eod.php:465-533; mysql_s_jheadmodel.php:297-313.

### F-BIL-227 Kassendifferenz buchen + Schicht abschließen/beginnen (bookCashForShift)
Parameter `typeProcess` 'begin' | 'end'. Ablauf: TSE-Signatur bei SIGCREATE='6' (Daten `Beleg^0.00_0.00_0.00_0.00_<Diff>^<Diff>:Bar`, Vorgang "Kassenbeleg-V1"); lock `journalno`; bei 'end' zusätzlich Z-Zähler lock. Kopf via `newHead(25)` bei Ende, `newHead(24)` bei Beginn. Z-Nummer = `znum.NNUMBER - 90000000 + 1`; Kopf-`JBLOCKNO` = Z-Zähler vor Inkrement (also Z-1 + 90000000). Sicherheits-Check: Ende bei bereits 'C' -> Fehler "Wrong type of process". Beim Ende wird `pos-<pos>`.ANUMBER auf 11 Stellen gepadded + 'C' (Kasse geschlossen). Kopf: AMOUNT = EAMOUNT = `cashcount - cashcalc`, JTEXT = Textbericht (20 Zeichen Label + 15 rechtsbündig Betrag + Währung je Zeile: cashbeg, cashdiffst, cashcredit, cashdebit, cashsales, [Leerzeile], cashcalc, cashcount, [Leerzeile], cashplus oder cashminus, optional cashtext), SIGNATURE. Zwei Journalzeilen (Doppelbuchung): (1) Differenzkonto: `ACCOUNT_S` (Überschuss, Diff >= 0) oder `ACCOUNT_D` (Fehlbetrag) mit Gegenkonto `ACCOUNT_CA`, JTYPE ' '; (2) Kassenkonto `ACCOUNT_CA` Gegenkonto = Differenzkonto, JTYPE 'P'. Leistungsdatum (JBEN_DATE): Ist Setting `jdayno > 0` und POS-Tagesnummer vorhanden und `jdayno_date > gledger` (Hauptbuch-Sperrdatum `c_number gledger`) -> Datum der Schicht (ANUMBER[0..7]); sonst `gledger + 1 Tag`; wenn Sync aus: lokales Datum des Kopfs. Hat das Differenzkonto eine MwSt-Gruppe (`c_code account` CONTROL[78..79]): `JTAX` aus `Cf_rb::getJtax(jben_date, vat, org, firm)`, `ETAXA = round(brutto/(100+JTAX)*JTAX, 2)`, `VAT`. Bei Ende `s_eod` mit PAYALL = payall + Diff, PAYCASH = paycash + Diff, JINVNOE, JINV_DATE, CDATE; Z-Zähler +1. Einmal-Transaktion (journalno, pos, znum, s_eod, jhead, journal), Locks anschließend frei. Danach Fiskaldrucker-Z: Italien (`SIGCREATE='4'`, `c_code italy`: IP, Flag Z!='N' -> XML `printZReport` an `/cgi-bin/fpmate.cgi`), Polen (`SIGCREATE='5'`, `c_code poland` -> XML `ESR ... NFS="Z"`). UI: Warnung (msgbox33) wenn Differenz > +10 oder < -10 (hartcodierte Schwelle, Währungsunabhängig), sonst Bestätigung msgbox31. Bei Ende öffnet UI anschließend a_jpos (POS-Journal/Abschlussbericht). Antwort: `reportName` (`getAccountingReportName('s_eod', pos)`) + `reportData` -> Bericht `eodrep` (a_reports/reportData, Z-Bericht). Quelle: s_eod.php:621-967; v/s_eod/list.phtml:115-190.

### F-BIL-228 Z-Bericht-Datensatz (s_eod) und Z-Zähler
Tabelle `s_eod` (PK JOURNAL, JPOSNO, ZNUM): beim Beginn angelegt aus `c_code germany3` (Firmen-/Lizenznehmerdaten NAME, STREET, ZIP, CITY, COU, STNR, USTID, L_*; Werte beginnend mit "s_firm." werden aus der Firma gelesen), POS_SERIAL (`c_code germany1` erstes Feld), POS_VERSION (`c_genera version`); beim Ende ergänzt (JINVNO/JINVNOE, JOURNALNO/PNO, JINV_DATE, PAYALL, PAYCASH). Z-Zähler `c_number znum-<pos>` (Start NNUMBER 90000000, USER '*SYSPMS3'). Verwendung: DSFinV-K/GoBD-Export (`lib/fiscal/dsfinv_k.php`, nur Referenz, nicht im Detail), `a_jpos`. Quelle: s_eod.php:535-619.

### F-BIL-229 Schichtende kurz (a_jpos closePOS) – Abgrenzung
`a_jpos::closePOSAction` schließt die Schicht **ohne** Kassensturz: ANUMBER 'C', trägt der letzten POS-Zeile (JOURNALPNO DESC) die nächste Z-Nummer in JBLOCKNO ein; bei DE-TSE nur für POS aus `c_code germany/exclude` erlaubt und wird sofort wieder geöffnet. Nicht im Detail analysiert (anderer Controller). Quelle: a_jpos.php:143-.

### F-BIL-230 Schublade öffnen (openCashDrawer, TRANSACT 40)
Aus Schichtbeginn/Zählung/Kassen-Button `*drawer`. Voraussetzung: `c_code posd` CONTROL[36..65] nicht leer. TSE-Signatur "OeffnenSchublade". Lock `journalno`, `newHead(40)` + Leerzeile, Transaktion, dann `CSettings::openDrawer(org,firm,pos)`: Adresse `ip[:port]` (Default 9100) aus CONTROL[36..65], Befehl `return <CONTROL[66..111]>;` wird per **`eval()`** ausgeführt und per `fsockopen` an die IP geschrieben (nur gültige IP, Timeout 10 s). Parameter `autoreleaselock='Y'` gibt `pos-<pos>`-Lock frei (kommt aus `s_count/openCashDrawerDirectly`). Quelle: s_eod.php:1391-1528; lib_settings.php:607-640.

### F-BIL-231 Schublade direkt aus dem Menü (openCashDrawerDirectly)
Wie `s_count/check`, aber für die POS des Arbeitsplatzes, Lock-Dialog fest 2023; öffnet bei geschlossener POS nur wenn `aopenpos`='Y' (s. F-BIL-232), danach ruft JS `s_eod/openCashDrawer`. Quelle: s_count.php:321-409; v/s_cash/view.phtml:335-358.

### F-BIL-232 Zählung vorbereiten: POS prüfen/automatisch öffnen (s_count check)
Sperrt `pos-<pos>` (Retry-Variante), liest erneut; fehlt der Zähler, wird er mit `ANUMBER = heute(UTC)+'01'` angelegt. Ist die POS geschlossen ('C'): bei `aopenpos='Y'` automatisch öffnen: wenn ANUMBER-Datum >= (lokale Zeit minus `c_genera jdayno` Minuten) -> letzte vier Ziffern von Stelle 7-10 (Tag+Schicht) +1, sonst heutiges Datum + '01'; bei 'N' -> msgbox29 (POS geschlossen). Sonst msgbox15. Lock bleibt gehalten bis `bookCountedCash`. Quelle: s_count.php:221-311.

### F-BIL-233 Kassenstatus abfragen (getPosdStat / refreshPosd_stat)
Gibt Stelle 12 von `pos-<pos>`.ANUMBER zurück: 'C' = geschlossen, ' ' = offen/unbekannt. Quelle: s_count.php:313-318; mod_assd.php:2810.

### F-BIL-234 Summe der Zählung (totalSum)
POST `cashGrid` JSON -> Σ umgerechnet (s. F-BIL-224). In `s_eod` und `s_count` identisch (Duplikat). Quelle: s_eod.php:1329, s_count.php:212.

### F-BIL-235 Letzte Zählung wiederholen (lastCountedCash / lastCounting)
Zeilen des jüngsten Kopfs mit TRANSACT 20 und IDENT LIKE `<posd><journal>%` (ORDER BY WDATE DESC), PRICEA formatiert; Antwort `success` mit Zeilen (Keys klein). Quelle: s_eod.php:1285-1310; s_count.php:174-210; mysql_s_journalmodel.php:212-223.

### F-BIL-240 Zählstückelung Stammdaten – Liste/Grid/Suche (s_countca)
Ein Satz je Artikel (PK ARTICLE, **ohne Org/Firm** -> für alle Häuser gleich): POS ('' = alle), DFROM/DTO Gültigkeit, JQUANTITY (Default-Menge), ARTD1, PRICEA (Nennwert), CURRENCY, AMOUNT, INP_QU/DE/PR/CU/AM (Eingabe-Flags je Spalte). Liste mit Seiten à 500, Sortierung ARTICLE, Suche (`searchGrid`, `>=` Prinzip). Recht: Sicherheitsstufe >= 20. Quelle: s_countca.php:22-127.

### F-BIL-241 Zählstückelung anlegen / kopieren / ändern / löschen
`add`/`copy` (identisch): Prüfung Duplikat (ARTICLE), USER = Benutzer (upper), WDATE jetzt; `save`: USER, CDATE jetzt; Sicherheitsstufe < 30 darf INP_*-Flags nicht ändern (Werte werden aus dem Altsatz zurückgesetzt – nur in `save`, nicht in `add`/`copy`); `delete` nach ARTICLE. Quelle: s_countca.php:129-251.

### F-BIL-244 POS-Zuordnung (getPos) und POS-Cookie (posCookie)
`getPos(org,firm)`: aus Cookie `POS` (3 Zeichen, nur alphanumerisch, sonst 3 Blanks) + Benutzer-`POS` über `c_code pos` (drei Suchschlüssel: Cookie+' '+UserPOS, Cookie, 4 Blanks + UserPOS); Rückgabe erste 3 Zeichen CONTROL, sonst 3 Blanks. `posCookie::indexAction`: POST `pos` setzt Dauer-Cookie `POS` (bis 2147483647, Domain aus `HTTP_X_FORWARDED_HOST`) und lädt neu ("POS-Station geändert"). `encryptAction`: loggt aus und liefert URL `<Referer>?pos=<base64(pos)>` (Aktivierungslink für einen Arbeitsplatz; base64 ist keine Verschlüsselung). `assign`-View: Zuordnungsseite. Quelle: CAbstractPMSController.php:180-225; posCookie.php:20-64.

### F-BIL-250 Einlage / Entnahme zwischen Kassen und Safe (s_move) – Randbereich
(Menü 030, nur kurz erfasst; eigener Controller.) Vorgänge TRANSACT 15 (Kassenbeleg "Bar"), 16, 17 (nur Gegenkasse), 18 (nur Quellkasse): bucht pro Seite einen Journalkopf + Zeile (JTYPE 'M', ACCOUNT_J = ACCOUNT_CA), Betrag -amount auf POS-Soll-Seite, +amount auf Gegenseite, Doppelnummern aus beiden POS-Zählern, TSE-Signatur je POS (bei 15: `Beleg^…_<±Betrag>^<Betrag>:Bar`), automatische POS-Eröffnung wie F-BIL-232, Bestätigung msgbox31, Bericht `s_move`/`s_moveitems`. Fremdwährung: EAMOUNT per `exchange()`, aber `s_jhead.CURRENCY` bei 16-18 Hauswährung. Quelle: s_move.php:88-651.

### F-BIL-251 Gäste-Salden / Debitoren / Offene Posten – Abgrenzung
In diesen Controllern gibt es **keine** Debitoren-/OP-Verwaltung. Berührungspunkte: (a) "Aufs Zimmer buchen" (F-BIL-212/213) schreibt `s_reser_pr` = Forderung auf das Gästekonto (Folio) der Reservierung; (b) Zahlart 4/5 und `PINAD`-/`CREDIT*`-Felder in `s_cash`/`s_reser` (Anzahlung, Kredit) werden in der Kasse nicht bedient (Anzahlungskonto `ACCOUNT_P` wird aus der Zahlartenliste ausgeschlossen, Logisartikel an der Kasse gesperrt); (c) Konto-Rollen `s_firm.ACCOUNT_C` (Debitor/City-Ledger vermutet), `ACCOUNT_P` (Anzahlung), `ACCOUNT_CA` (Kasse), `ACCOUNT_S`/`ACCOUNT_D` (Kassenüberschuss/-fehlbetrag). OP-Mahnwesen (`a_dates`), Reservierungs-Folio und Buchhaltung (`s_acc`) siehe andere Teildokumente.

## 3. Daten

### Tabellen und Schlüsselspalten (Altname -> Bedeutung)
- **s_cash** (PK ORG, FIRM, IDENT char17): Pseudo-Reservierung je Kasse/Instanz; gleiche Spaltenstruktur wie `s_reser` (~100 Spalten, u. a. REG, GUEST_*, MATCH1/2, ARRIVAL/DEPARTURE, PINAD*, CREDIT*, JAUTO, JNUMBER, BILLED, RECEIPT, HISTORY, USER/CDATE/WDATE). Wird bei jedem Save per DELETE+INSERT ersetzt. IDENT = POS (3) + Journal-/Benutzerzusatz bei Zusatzinstanzen.
- **s_jhead** (PK ORG, FIRM, IDENT, JNUMBER): Belegkopf. Relevant: JPOSNO (POS char3), JINVNO (Belegnr., decimal 8), JDAYNO char(10) (Tages-/Schichtnummer), JOURNAL char2 + JOURNALNO + JOURNALPNO (Journalseite/Position), JSTATE ('' offen, '2' gebucht, 3, 9), TRANSACT char2 (Herkunft: 05 Reservierung, 10 Kasse, 12 Korrektur alt, 15-18 Einlage/Entnahme, 20 Zählung, 24/25 Kassendifferenz Beginn/Ende, 30 Kasseneröffnung, 40 Schublade), ATRANSACT (Buchungsart), JBLOCKNO (Z-Nummer des Schichtendes, Z-1 + 90000000), JPTYPE1-4/JPAMOUNT1-4/JPDETAILS1-4 (Zahlarten), AMOUNT/EAMOUNT (Betrag in Beleg-/Hauswährung), CURRENCY/ECURRENCY, JTAX1-4/JGROSS1-4/ETAXA1-4 (Steuerblöcke), VOID/JVINVNO/JVINV_DATE/JVPOSNO/VOIDREASON/VOIDMETHOD (Storno), SIGNATURE (TSE), JTEXT, DOCNUM, DUEDATE, DUEDAYS, AUTOPAY, OPENSTATUS/EOPENSTATUS, FACTURA, PKEY.
- **s_journal**: Buchungszeile (Schlüssel wie s_jhead + Zeilenzähler). Relevant: JTYPE (' ' Artikel/Leistung, 'P' Zahlung/Gegenbuchung, 'C' Zählung, 'M' Move), JBUILDER ('1' Zeile, '2' Steuerzeile), JBEN_DATE (Leistungsdatum), JREAL_DATE, ACCOUNT_J/ACCOUNT_C (Konto/Gegenkonto), VAT, JTAX, ETAXA, EAMOUNT, EROUND, ARTICLE/ARTD1/JQUANTITY/PRICEA/EPRICEA, JPOSNO, JDAYNO, JBTEXT.
- **s_eod** (PK JOURNAL, JPOSNO, ZNUM; **ohne ORG/FIRM im Schlüssel**): Z-Bericht-Kopf (siehe F-BIL-228); JINVNOS/JINVNOE Belegbereich der Schicht, PAYALL/PAYCASH Summen, Firmenadresse/StNr/USt-Id (NAME, STREET, ZIP, CITY, COU, STNR, USTID, L_*), POS_SERIAL/POS_VERSION, MISC mediumtext, EUSER1/2.
- **s_countca** (PK ARTICLE): Zählstückelung (siehe F-BIL-240).
- **c_number** (PK POOL, FORM, FIELD): Zähler-/Statustabelle. Genutzte FIELD-Werte: `pos-<pos>` (ANUMBER = Tagesnummer + Statusflag, NNUMBER = Belegzähler, NNUMBER2 = Nicht-Rechnungs-Zähler bei `INVNO_ST='Y'`), `journalno` (ANUMBER[0..1] Journalkürzel, NNUMBER Seite, NNUMBER2 laufende Position), `znum-<pos>` (NNUMBER ab 90000000), `gledger` (Hauptbuch-Sperrdatum JJJJMMTT in ANUMBER), `tse-<pos>` (Datum letztes TSE-Backup). SIGNATURE3-6 für Länder (AT).
- **s_firm**: SIGCREATE (Land/Fiskalmodus: '1' PT, '3' CZ, '4' IT, '5' PL, '6' DE-TSE, '7' HU; Spanien/Österreich weitere Werte, nicht abschließend geprüft), INVNO_ST ('Y' = eigene Nummerierung für sonstige Vorgänge ab 50000000), TIMEZONE, ACCOUNT_C, ACCOUNT_P, ACCOUNT_CA, ACCOUNT_S, ACCOUNT_D, ORGC/FIRMC.
- **s_article**: ST_PAYMENT ('Y' = ist Zahlart), PTYPE ('4','5' sind Sonderzahlarten, '9' Spezial), U_PAY (Mindest-Benutzerstufe), ACCOUNT_J, AR_VOID/AR_ACCESS ('*','-','+'), DISABLE, INP_PR ('0' kein Preis nötig, 'Y'/'X' Preis editierbar), OVERNIGHTS, BALANCE, STOCK/AR01.
- **c_code** (PK POOL, FORM, FIELD, CODE; CONTROL = positionsgebundener Text): FIELD `cmdcash` (Buttons, s. F-BIL-202), `pos` (Arbeitsplatz -> POS; CONTROL[0..2]), `posd` (POS-Details: CONTROL[0..2] zugeordneter Safe/Kasse, [36..65] Schublade ip[:port], [66..111] Schubladenbefehl (PHP-Ausdruck!), [120] Internet-Sperre 'Y'/'N'), `postroom` (CONTROL "ptype,article"), `account` ([34] Kontoart 'R' real, [35..42], [45], [78..79] MwSt-Gruppe), `germany1` (POS -> TSE: serial, cloud-id), `germany3` (Firmendaten Z-Bericht), `germany/exclude` (POS-Liste), `italy`/`poland` (Fiskaldrucker IP, Z-Flag), `jstate` (Statustexte).
- **c_check** (Defaults): `cmdstyle`, `cmdprice`, `gridwidth`, `jdayno` (>0 = Zahlungs-Leistungsdatum an Schichtdatum koppeln).
- **c_genera** (Settings): `aopenpos` (Y automatisch öffnen / N nicht), `jdayno` (Minuten Versatz Tagesgrenze), `roundd`, `currency`, `tsecloud`, `tsehosts`, `tseausfall`, `version`.
- **s_tse / s_tsebackup**: TSE-Stamm (SERIAL, SIGALG, TFORMAT, PUBLICKEY, CERT, PUK, CLOUDTSSID) und Backup-Blobs je (ORG, FIRM, JPOSNO, DATEFROM) (Zertifikate/PUK sind Geheimnisse, im Neubau verschlüsselt/außerhalb der DB).
- **c_lock** (LockHelper): Sperrtabelle mit Dialog-ID/Heartbeat; Retry bei c_number-Locks ca. 20 s.

### Status-/Code-Werte
- `pos-<pos>.ANUMBER` Aufbau: Stellen 1-8 Datum JJJJMMTT, 9-10 Schichtnummer (bei Auto-Wiederöffnung stattdessen "TT+SS als 4-stellige Zahl +1" ab Stelle 7), Stelle 11 Blank, **Stelle 12 = 'C'** geschlossen. Anzeige "JJJJ-MM-TT/SSSS".
- `JSTATE`: '' offen, '2' gebucht (alle Schichtbelege), 3, 9 (Storno/gesperrt; Texte aus c_code `jstate`).
- `TRANSACT`-Werte siehe oben; relationale Vergleiche (`>= 15`, `> 10`) auf char(2) sind fehleranfällig.
- IDENT-Regel Schichtbelege: `<POS3><Journal2><JOURNALPNO rechtsbündig 12>` (in s_move 11 bzw. 12 – uneinheitlich).
- Buttons `article`-Präfixe: `*`, `#`, `$`, `%`; Menge -999..999.

### Auffälligkeiten (Daten)
- Tabellen ohne Mandantenschlüssel: `s_countca`, `s_eod`, c_number-Zähler (POS-/Journalzähler gelten systemweit), `lastCountedCash` filtert nicht nach Firma.
- Flags/Quasi-Typen: Status im 12. Zeichen eines Textfelds; Konfiguration als feste Spalten in `c_code.CONTROL` (160 Zeichen); Datumsfelder mit `0000-00-00`; Zähler als decimal(20,6).
- `JDAYNO char(10)` zu kurz für 11-stellige Tagesnummer nach Schicht 99; `s_cash.IDENT char(17)`.
- Betrag Bar/EAMOUNT-Rundung: `round(...,2)` fest für ETAXA, sonst `roundd`.

## 4. Schnittstellen / Jobs

- **Kein Cron** für Kasse/Schichtabschluss. Der Abschluss ist rein manuell (Benutzer). Auto-Eröffnung nur durch `aopenpos='Y'` beim nächsten Verkauf/Zählen/Schublade (nicht in DE-TSE-Betrieb: `FISCAL::sign` verweigert dann). Externe Scheduler rufen `cronMisc/...` (siehe CLAUDE.md des Altsystems), aber keine Aktion für Schichtabschluss gefunden.
- **TSE Deutschland (SIGCREATE '6')**: Signatur für Eröffnung ("Kasseneroeffnung"), Zählung ("Geldzaehlung^<Summe>"), Schublade ("OeffnenSchublade"), Differenzbeleg ("Kassenbeleg-V1" `Beleg^0.00_0.00_0.00_0.00_<Diff>^<Diff>:Bar`), Warenbewegung (s_move); lokale TSE per TCP-Socket (Epson) oder TSE-Cloud (`TseCloud`, `w_tsecloud`); Backup/Export (`s_tsebackup`); Prüfungen: `tsehosts` (zulässiger Ausführungsrechner), `tseausfall`, `aopenpos` muss 'N', `INVNO_ST` darf nicht 'Y'.
- **Fiskaldrucker IT** (HTTP fpmate.cgi, XML `printZReport`), **PL** (XML `ESR ... NFS="Z"`).
- **Kassenschublade**: TCP-Socket Port 9100 mit Befehl aus `c_code posd`.
- **Berichte**: `a_reports/reportData` mit Feld `eodrep`/`cmdprint` (Z-Bericht), Reportnamen-Varianten s_eod/s_count/s_move(+items) je POS+Sprache.
- **Export**: DSFinV-K / GoBD: `lib/fiscal/dsfinv_k.php` (`start`, `GoBD`, `r_jpos01d`, `dsfinvk2`, `writeFile`, `zip`), ausgelöst über `w_tse` (nicht in dieser Teilanalyse im Detail). s_eod liefert dafür Z-Nummern, Firmendaten, Kassenseriennummer.
- **Internet-Buchungsabruf (`m_internet`)**: wird während Schichtvorgang an POS 015 (oder Flag) per Lock gestoppt.
- **Menü/Mehrhaus**: Org/Firm-Umschalter (`setOrgFirmChangable(true)`), Berechtigung `R_FIRM`.

## 5. Schwächen / Fehler im Altsystem

Sicherheit
1. SQL-Injection über `posd` (calcFields, formatCashGridData, lastCountedCash), `keyword/org/firm` (fillReser), `sField`/`order` (s_countca search/grid): Eingaben ungeprüft in SQL (s_eod.php:480-489; mysql_s_jheadmodel.php:299-310).
2. `CSettings::openDrawer` führt `eval()` auf einem in `c_code.CONTROL` gespeicherten PHP-Ausdruck aus (lib_settings.php:607-640) – Codeausführung über Stammdaten.
3. Keine/zu schwache Rechte: `s_eod` ohne Level-Check; `positionButton/sizeButton` ohne Check; `s_countca` add/copy umgehen das Flag-Schutz (<30); JS-Prüfung `$seclevel >= '80'` ist String-Vergleich.
4. Hartcodierte Schlüssel/Zugänge in Fiskal-/Cron-Code (TSE-Cloud-Masterkey laut Test-Doku, CRM-Client-Secret in `CronMiscController`; Werte bewusst nicht übernommen) – im Neubau über Konfiguration/Secrets.
5. `posCookie::encrypt`: base64-Link zur POS-Zuweisung ist kein Schutz; Cookie-Domain aus `HTTP_X_FORWARDED_HOST` (Header-Spoofing).

Fachliche/Datenfehler
6. Z-Bericht bei `INVNO_ST='Y'`: JINVNOS aus Bereich 50000000+, JINVNO/JINVNOE aus Rechnungszähler (gemischt); `JBLOCKNO` = Z-Zähler vor Inkrement statt Z-Nummer.
7. Zählzeilen ohne Leistungsdatum (JBEN_DATE 0000-00-00); Zählung nur bei Änderung gebucht (Vergleich der JSON-Strings `cashGrid == lastCount`).
8. Schichtnummer ab 99: 3-stellig -> `JDAYNO char(10)` überläuft; Auto-Wiederöffnung addiert 1 auf "Tag+Schicht" (Tag springt nach Schicht 99).
9. `lastCountedCash` ohne ORG/FIRM in Sub-Select; bei fehlendem Journalzähler falscher IDENT-Präfix.
10. Z-Zähler-Lock bleibt nach TSE-Fehler/fehlendem Journal stehen (nur bei Erfolg freigegeben); `a_jpos` schreibt bei fehlgeschlagenem Z-Lock trotzdem und lässt Transaktion offen.
11. Ergebnis von `modRec()/addJournal()` in `bookCountedCash`/`openCashDrawer` wird ignoriert; Commit auch nach Rollback (`revertJhead`, `s_count check`).
12. `sizeButtonAction`: `$height==33;` (Vergleich statt Zuweisung); Padding ohne Abschneiden verschiebt CONTROL-Felder.
13. `storeReserTotal`: INFO leer-verkürzt wenn kein Leerzeichen (`mb_strstr` false); `releaseReservation` meldet Erfolg auch ohne Lock; `lockDefaultCashRegister` verweigert vom eigenen Lock.
14. Differenz-Warnschwelle ±10 fest, nicht währungs-/hausabhängig; Währungsmix in Zählung nur bei Gesamtsumme umgerechnet.
15. Berechnung `cashbeg` aus letzter Zählung (TRANSACT 20) **vor** der Schicht – fehlt sie (neues Haus), startet Bestand 0; Entnahmen/Einlagen zwischen Zählung und Schichtbeginn gehen nicht ein.
16. Montags-Cloud-TSE-Aufräumen mit Kommentar "first day of month" (Widerspruch).
17. `getSections`: Undefined offset/variable bei `cmdstyle` ohne zweiten Teil; PHP-8-Risiken (leerer String in Arithmetik, `false['offset']`, dynamische Properties).
18. Totes/duplizierter Code: `totalSum` doppelt (s_eod/s_count), `check` und `openCashDrawerDirectly` fast identisch (Copy-Paste), Variablen `$voida/$normala`, `$journal`, `jdayno_date`, `lastJhead` ungenutzt.
19. Zustand im Server-Session-Pool (`CResManager`) statt in DB: Kassenbeleg-Entwurf geht bei Fehler ("resUndo") verloren; Save löscht und erzeugt alle offenen Journalzeilen neu; Mehrfachinstanzen/Locks fragil (Heartbeat-Fehler "dialogid 0").
20. Alle Locks mit 20-s-Retry-Schleifen, Fehlermeldungen als freier Text (deutsch/englisch gemischt, z. B. 'Record locked: c_number/journal!').

## 6. Empfehlung Neubau

Fachliche Zuschnitte (Laravel 13 / Filament 5 / Livewire 4, Haus-DB je Haus):
- **Entity `cash_registers`** (Kasse/POS: Nummer, Name, Haus, zugeordneter Safe/Kasse, Schublade-Konfig strukturiert (host, port, ESC/POS-Profil als Enum statt eval), TSE-Referenz, Fiskalprofil, Internet-Sperre). Ersetzt c_code `pos`, `posd`, `germany1`, `italy`, `poland`.
- **Entity `cash_shifts`** (Schicht: register_id, business_date, shift_no, opened_at/by, closed_at/by, status open|closed, z_number, opening_count_id, closing_count_id). Ersetzt das 12-Zeichen-ANUMBER und c_number `pos-`/`znum-`. Z-Nummer und Beleg-Nummernkreise über eigene `number_sequences` mit atomarem Inkrement (DB-Lock/`lockForUpdate`), nicht über Dialog-Locks.
- **Entity `cash_counts` + `cash_count_lines`** (Zählprotokoll, Stückelungen aus `cash_denominations` je Haus, mit Gültigkeit, POS, Eingabe-Flags).
- **Entity `cash_movements`** (Einlage/Entnahme/Differenz/Schublade; Typ als Enum statt TRANSACT 15-40) mit Doppelbuchung ins Journal.
- **Entity `z_reports`** (Snapshot der Kassensturz-Formel + Firmenstammdaten, unveränderlich, GoBD) statt `s_eod`.
- **Services/Actions**: `OpenShift`, `CloseShift` (Kassensturz → Differenzbuchung + Z-Bericht), `RecordCashCount`, `ComputeCashReconciliation` (die Formel aus F-BIL-226 als reine, getestete Funktion), `OpenCashDrawer` (Gerätetreiber-Interface), `PostCashDifference`, `PostToRoom` (Folio-Posting), `FiscalSigner`-Interface mit Adaptern (DE-TSE, IT, PL, später weitere).
- **Kassen-UI** als Livewire-Komponente (POS-Raster, Warenkorb, Zahlungsdialog); Buttons als Entity `pos_buttons` (Seite, Slot, Artikel, Artikel 2, Happy-Hour-Regel (Zeitfenster, Wochentage als Bitmaske/JSON), Farbe, Größe/Position) statt `CONTROL`-Spalten; Admin-Layout-Editor per Filament mit Policy.
- **Zahlarten** als eigene Entity (nicht `s_article` mit ST_PAYMENT/PTYPE); Konto-Rollen (Kasse, Überschuss, Fehlbetrag, Anzahlung, Debitor) in `accounting_settings`.
- Weglassen/zusammenfassen: `s_count` und `s_eod` Zählung zu einer Funktion; `s_cash` als Pseudo-Reservierung abschaffen (eigener Warenkorb `pos_sales` -> Rechnung); `check`/`openCashDrawerDirectly` zusammenführen; Auto-Eröffnung (`aopenpos`) nur wenn fiskalisch zulässig; Sicherheits-Schwellen (Differenz-Warnung) konfigurierbar.
- Rollen/Rechte: Rezeption bedient Kasse; Buchhaltung/Admin Z-Berichte, Stammdaten (Stückelung, Buttons); Differenz-Freigabe über Berechtigung.
- Zuordnung Roadmap (siehe /home/pi/pms/.planning/ROADMAP.md, 11 Phasen): Kasse/Schicht/Z-Bericht gehören zur Abrechnungs-/Kassenphase nach Rechnungen/Journal/Zahlungen; Fiskal (TSE) und DSFinV-K als eigener späterer Schritt (nur DE zunächst), IT/PL optional; Zimmerbuchung benötigt Folio/Reservierung (frühere Phase).

## 7. Offene Fragen an Alex

1. Welche Länder/Fiskalmodi sind im Neubau wirklich nötig (nur DE-TSE? IT/PL/PT/CZ/HU/ES/AT)? Ist TSE-Cloud oder lokale TSE im Einsatz?
2. Brauchen Hotels/Hostels überhaupt eine Bar-Kasse mit Artikel-Buttons und Schicht-Z-Bericht, oder reicht Bar-Zahlung auf Rechnung plus Tageskasse? Wer nutzt Zimmerbuchung (RESERCASH 'X')?
3. Gibt es einen echten Nachtabschluss (Night Audit) im Altsystem? Er liegt nicht in `s_eod`.
4. Soll die Kassendifferenz weiterhin auf Konten ACCOUNT_S/ACCOUNT_D mit MwSt gebucht werden, und gilt die ±10-Warnschwelle?
5. Safe/"POSD": Gibt es Unter-/Haupt-Kassen (Safe) und Einlage/Entnahme (s_move) im Neubau?
6. Sollen Happy-Hour-Preise, Artikel-2-Kopplung und Prozentrabatt-Artikel (`%`, `#`) erhalten bleiben?
7. Gäste-Salden/Debitoren: Wo führt der Neubau Offene Posten (Forderungen aus Zimmerbuchungen, Firmenrechnungen)? Altsystem: `a_dates`, `s_acc` (nicht in meinem Teil).
8. Mehrere Währungen an der Kasse? Zählung in Fremdwährung wird nur summiert.
9. Wie lange werden Schicht-/Z-Daten aufbewahrt (GoBD 10 Jahre; Kassensicherungsverordnung)?
10. Mehrere Kassen-Instanzen je Benutzer (bis 9): wirklich nötig oder nur Mehrbenutzer?
11. Berechtigungsstufen (`SECLEVEL`, `U_ACCESS`, `U_PAY`, `U_POSSAFE`, `R_FIRM`) -> welche Rollen (Admin, Rezeption, Housekeeping, Buchhaltung) sollen sie ersetzen?

## Nicht im Detail analysiert

- `models/mod_bill.php` (CBill: Fakturierung, TSE/Länder-Logik, Storno), `lib/accounting/*` (JournalEntryBuilder, InvoiceNumberHelper, JournalNumberHelper), `models/mod_f_rb.php` (`splitrecords`, `getJtax`), `CReservation`/`CResManager`/`ReservationsHelper` (Reservierungsobjekt mode 'cash'/'edit').
- `lib/fiscal/*` (FiscalDe, Tse, TseCloud, FiscalIt/Pl/At/Es/Hu/Cz/Be, dsfinv_k.php (2000+ Zeilen)), `controllers/w_tse.php`, `w_tsecloud.php`, `w_fiscales.php`.
- `controllers/a_jpos.php` (nur Anfang gelesen), `s_move.php` (bis auf Hauptlogik), `s_journal.php`, `s_acc.php`, `s_cc.php`, `a_accstock.php`, `a_dates.php`, `a_reports.php` (Berichtsrendering des Z-Berichts), Berichtsvorlagen (`a_reports.CODE`, `migrations/common/*s_eod_report_update`).
- `v/s_cash/view.phtml` Teile ohne Geschäftslogik (HTML-Layout ab ca. Z. 1300), `v/s_countca/*`, `v/posCookie/*` (nur Existenz).
- JS-Dialogbibliothek (`dlg.*`, `CashDialog`, `BillingService`, `billingsGrid`), `c_code_b7` (Button-Stammdatenmaske), `LockHelper`.
- Tests unter `tests/controllers/s_eod|s_cash|s_count|s_countca` (nur die Doku `docs/test-coverage/*.md` ausgewertet).
