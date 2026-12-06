# Teil B – Bereich 03 Abrechnung (Kürzel BIL): Folio / Rechnungsaufbau

Status: Teildokument, wird später zusammengefügt. Gliederung ab (2). Quelle ausschließlich gelesener Code in `/home/pi/pms-legacy` (nichts ausgeführt, keine Zugangsdaten übernommen). Zeilenangaben `datei:zeile` beziehen sich auf die Kopie.

## Vorbemerkung: Modell in einem Absatz (Glossar)
- Eine Reservierung (`s_reser`, Key ORG/FIRM/IDENT) hat 1..n Rechnungen = Kopfsätze `s_jhead` (Key + `JNUMBER`) mit Positionen in `s_journal` (gleicher Key + `JNUMBER`). Bis zum Abrechnen ist die Rechnung "offen" (`JSTATE=''`) und im UI als "billingsGrid" (Tabelle `w_journal`, nur im Speicher) / "billingsTwoGrid" (Rechnungsliste) sichtbar.
- Kasse (`s_cash`, "cash") = Verkauf ohne Reservierung; die Rechnung hängt an einer Pseudo-Reservierung mit der POS-Nr als IDENT; beim Abrechnen wird die IDENT durch eine eindeutige "identCash" ersetzt.
- `CBill` (`models/mod_bill.php`) ist die Abrechnungs-/Storno-Engine für beide Fälle. Sie ist an die In-Memory-Reservierung (`CReservation`/`CResManager`), Sperren (`CLockHelper`/`c_lock`), Nummernzähler (`c_number`) und länderspezifische Fiskalmodule (`s_firm.SIGCREATE`) gekoppelt.
- Zeilen-Art `JTYPE`: leer = normale Position, `P` = Zahlung, `S` = Splitzeile (Steuer-/Paketaufteilung, steuerlich relevante Buchungszeile), `D` = Detailzeile (Original vor Aufteilung, wird nach Abrechnung gelöscht). `JBUILDER`: `1` = von Zahlungsbuchung erzeugt, `2` = automatisch erzeugte Steuer-/Zuschlagszeile (Net-Tax), `6` = Österreich Start/Monat/Schluss, bei Splitzeilen die Rekursionstiefe.
- `JSTATE` am Kopf und an den Zeilen: `''` offen, `'2'` abgerechnet (gültige Rechnung), `'3'` Storno-/Gegenbeleg (negativer neuer Beleg), `'9'` stornierte Originalrechnung.
- Rechnungsnummer = `JPOSNO` (Kasse/POS, char 3) + `JINVNO` (numerisch pro POS-Zähler); Journalschlüssel `JOURNAL`/`JOURNALNO`/`JOURNALPNO` = globale Buchungsjournalnummer (Teil Buchhaltung/A).
- `FACTURA` (3 Zeichen, aus c_code `receipt`, CONTROL Pos. 23-25): Pos.1 = Formular-Zählerkreis (1-6; leer = Standardzähler), Pos.2 = Typzeichen Rechnung, Pos.3 = Typzeichen Gutschrift. Steuert, aus welchem Zähler die Nummer kommt (siehe F-BIL-108).
- `s_firm.SIGCREATE` = Fiskalland: 1 Portugal (SHA1-Signaturkette), 2 Österreich (RKSV), 3 Tschechien (EET), 4 Italien (Fiskaldrucker), 5 Polen, 6 Deutschland (TSE), 7 Ungarn, 8 Spanien (TicketBAI/Verifactu). leer = kein Fiskalmodul.

# (2) Funktionskatalog

Rollen/Rechte gelten global: Bedienerrechte aus `UserModel::getUserData()` (`U_VOID` N = darf nicht stornieren, `U_ACCESS`, `U_PAY` Zahlungsart-Stufe). Steuerung der Masken über `ASSD`-Labels/`c_check`-Prüfregeln (Fehlertexte kommen aus c_label/c_check, nicht aus dem Code).

## 2.1 Rechnung abrechnen (Kernfluss)

### F-BIL-100 Abrechnungs-Dispatcher `CBill::bill`
- Zweck: Einstiegspunkt Abrechnen/Stornieren einer Rechnung (Reservierung oder Kasse).
- Ablauf: `JSTATE` leer -> `billInvoice`; `JSTATE='2'` -> `cashCancellation` (Kasse) bzw. `reserCancellation` (Reservierung); sonst Meldung msgbox41 "bereits storniert".
- Felder: Reservierung, `JNUMBER`, POS, `cash`-Flag, `automatic`-Flag (nicht per UI), `voidInfo` (Stornogrund), `displayedAmounts`, `dialog`-Id (Sperr-Eigner).
- Regeln: Rückgabe immer Array: `success`/`MSGBOX`/`errors`/`asyncCardTransactionKey`. Konstruktor liest Firmenzeile, `jdayno`-Default (Tagesabschluss-Minuten), Gledger-Datum (Sperrdatum, `c_number gledger`), initialisiert Kartendienst, Gutscheindienst, bei `SIGCREATE=6` die TSE.
- Quelle: models/mod_bill.php:159, 347.

### F-BIL-101 Vorprüfung `preBillChecks` / Action `billCheck`
- Zweck: Schnelle Checks vor Dialog.
- Regeln: (a) Gutscheine validieren (`VoucherCombinationChecks`, `voucherService->validate`); (b) Kasse+Storno: keine weiteren Checks; (c) Rechnung ohne Betrag: wenn `JSTATE` leer und alle `JPAMOUNT1-4=0`, `AMOUNT=0`, alle w_journal-Beträge 0 und nicht (Österreich und JMATCH in start/schluss/monat) -> msgbox952 "Rechnung ohne Betrag"; (d) Österreich: Start-/Monats-/Schlussbeleg ohne Positionen -> leere Position mit Artikel aus c_code `austria/article` anlegen (JBUILDER 6); (e) Storno einer Rechnung mit `TRANSACT='35'` -> msgbox411.
- Quelle: models/mod_bill.php:237; controllers/BillingController.php (billCheckAction).

### F-BIL-102 Stornogrund nötig? `needsVoidInfo` / Action `needsVoidInfo`
- Regeln: Voidreason-Default `voidreason` (Storno einer Rechnung, AMOUNT>0) bzw. `voidr2` (neue Gutschrift, AMOUNT<0): 0 = nie, 1 = nur bei FACTURA-Typ 1, 2 = Typ 1 oder (Typ 2 und Voidreason 2), >=3 immer; 4 = Italien: nicht fragen wenn FACTURA gefüllt (nur Fiskaldrucker-Bons). Ergebnis: Dialog "voidInfo" (`voidreason`, `voidmethod`, `posd`, `jinvno` der Originalrechnung) -> in `VOIDREASON/VOIDMETHOD/JVPOSNO/JVINVNO` am Kopf.
- Sonderfall: Bei Gutschrift (neuer negativer Beleg) wird der Grund nie abgefragt, obwohl `voidr2` existiert (Testdoku: "looks wrong", `AMOUNT>0` only).
- Quelle: models/mod_bill.php:311; BillingController.

### F-BIL-103 Bestätigungsdialog `getOptionalConfirmationMessageBoxCode`
- Zweck: Optionale Sicherheitsabfrage; Code `msgbox13` (abrechnen) bzw. `msgbox131` (stornieren), nur wenn c_label `FC/msgboxNN` existiert (konfigurierbar pro Kunde).
- Quelle: controllers/BillingController.php:~32.

### F-BIL-104 Feld-/Inhaltsprüfung `checkInvoiceFields` (Action `checkInvoiceFields`)
- Zweck: Validierung der Rechnung vor dem Abrechnen. Rückgabe Fehlerliste pro Feld.
- Regeln (Auswahl, vollständig soweit lesbar):
  - `fillFactura` vorab; "reine Zahlungsbuchung" = keine Positionszeilen (JTYPE leer).
  - Währung muss gültig sein (`currency`); bei Positionen zusätzlich `guestcode` und `nation2` Pflicht (Gastgruppe/Nationalität für Statistik).
  - `validate`..`validate5` (kundenindividuelle Reservierungsprüfungen) - bei automatischem Abrechnen nur wenn Positionen vorhanden.
  - Pro Position: Rabatt gültig (`jdiscount1`); Artikel muss existieren (`article1`); Artikel `DISABLE='Y'` nur erlaubt wenn `JBUILDER=2` (`article2`); an der Kasse keine Übernachtungsartikel/Anzahlungskonto/Saldo-Artikel (`article3`); Preis 0 bei `INP_PR<>'0'` -> `article4`; Rechte: `AR_ACCESS` ('*' alle, '-' nur negativ, '+' nur positiv) gegen `U_ACCESS<>'Y'` -> `article5`; fehlendes Leistungsdatum `JBEN_DATE` -> `article6` (Übernachtung 'N', sonst 'M').
  - Void-Kennzeichen: `AR_VOID` ('*', '-' bei negativ, '+' bei positiv) summiert `voidA` gegen `normalA`; `voidA>normalA` -> `VOID='F'` (voll), sonst `voidA<>0` -> `'P'` (teilweise) am Kopf.
  - Portugal (`SIGCREATE=1`): Rechnung darf nicht gleichzeitig Plus- und Minuspositionen enthalten (`articlept`); Web-Zahlungsartikel (`articlepay`, JTAX=0) nicht gemischt (`articlept2/3`).
  - Italien (4, FACTURA leer = Bon über Fiskaldrucker): Rabatt mit Restbetrag in Stückpreis verboten (`fiscaldis`: `JDISCOUNT<>0` und `AMOUNT*100 % JQUANTITY<>0`), IVA-Code muss in c_code `italy/ivaNNNN[+Konto]` existieren (`iva`), Gutschrift darf keine Pluspositionen haben (`italy1`), Zahlungsarten: Betrag<>0 braucht Zahlungsgruppe `ARGR3` mit '-' (`jpamount-t`), Vorzeichen je Rechnung/Gutschrift (`jpamount`, `jpamount-c`), Zahlung 4 (offen) nur bei Rechnung >0 erlaubt.
  - Polen (5): keine Nullzeile (`fiscalzero`), keine Rabatt-mit-Rest (`fiscaldis`), Vorzeichen Rechnung/Gutschrift (`fiscalsign`), MwSt-Code in c_code `poland/vatNNNNxx` (`vatpl`).
  - Zahlungsarten 1-4: Artikel muss existieren (`jptypeN`); `U_PAY` des Artikels darf Bedienerstufe nicht überschreiten (`jptypeN2`); `ACCOUNT_J='*reader'|'*reader2'|'*reader3'` = Kartenzahlung Terminal/Datatrans/Stripe -> Summen `amountreader/2/3`; `*auth` = Kartenautorisierung (nur auf reinen Zahlungsbuchungen, Zahlung 2 = Gegenbuchung -JPAMOUNT1); aus Artikel werden `account/artd1/vat` je Zahlung übernommen.
  - Offener Posten (JPAMOUNT4>0) braucht Fälligkeit `CREDITDUE` (`jptype41`); `jpamount4`/`jpamount41` Feldchecks je Vorzeichen von AMOUNT.
  - Österreich: bei ausgenommener Kasse (`at_exclude`) nur Anzahlung/offene Posten als Zahlung (msgbox413); Deutschland: bei von TSE ausgenommener Kasse keine Barzahlungen (msgbox413).
  - Mehr als eine Kartenart gleichzeitig verboten; Datatrans-Betrag exakt 0.01 verboten (virtuelle Karte); Terminalzahlung nur wenn Terminal für POS freigeschaltet.
  - Danach `checkAllCases` (F-BIL-123).
- Sonderfall: nutzt eine Mischung aus Fehlerformaten (assoziatives Array vs. MSGBOX); Mehrfachaufruf addiert Kartenbeträge doppelt (Testdoku).
- Quelle: models/mod_bill.php:2818.

### F-BIL-105 Abrechnen `billInvoice` (Hauptablauf)
- Ablauf: 1. billingsGrid neu füllen. 2. Betragsprüfung gegen angezeigte Summen (F-BIL-106). 3. `prepareReservationAndCheckForErrors` (= checkInvoiceFields, bei Reservierung zusätzlich `CAssdbuttons::checkAll` Reservierungsbuttons-Prüfungen; `fillFactura` ein zweites Mal). 4. Reservierungssperre prüfen (nur nicht-Kasse, F-BIL-107). 5. Rechnungsnummer ziehen und `c_number` sperren (F-BIL-108). 6. Fiskalgerät lebendig? (nur bei Kartenzahlung oder Gutscheinen: TSE `isTseAlive`, IT/PL Fiskaldrucker `isAlive`; bei `JINVNO>=50000000` kein Gerät nötig). 7. Italien Gutschrift: Originalbeleg (voidInfo posd/jinvno) muss existieren und Fiskaldrucker-Beleg sein (Datum<=2025, TRANSACT<=10, nicht "Fattura"). 8. Gutscheine verarbeiten (F-BIL-125). 9. Kartenzahlung: Transaktion starten; Ergebnis sofort oder asynchron (Zustand wird als `PreservedBilling` in der Session abgelegt, Rückgabe `asyncCardTransactionKey`). 10. sonst `completeInvoice`.
- Fehlerpfade: Sperren werden freigegeben, `resUndo` verwirft In-Memory-Änderungen.
- Quelle: models/mod_bill.php:364.

### F-BIL-106 Betragsänderungs-Schutz `assertAmountsHaveNotChanged`
- Regel: Beträge, die der Nutzer im Dialog sah (Total, Zahlung 1-4, in Cent über `toCentAmount`), müssen exakt zum aktuellen Kopf passen, sonst msgbox14. `null` = keine Prüfung (Automatik).
- Quelle: models/mod_bill.php:637; BillingController::billAction (liest `displayedTotal`, `displayedAmount1-4`).

### F-BIL-107 Reservierungssperre `assertReservationLock`
- Regel: Es muss eine Sperre auf `s_reser` (ORG, FIRM, IDENT) durch denselben Dialog gehalten werden (DIALOGID-Vergleich, nicht User/Session!), sonst msgbox02.
- Quelle: models/mod_bill.php:650.

### F-BIL-108 Rechnungsnummernvergabe `PosIncreaseNumberCounter` (Nutzung der c_number-Zähler)
- Zweck: Rechnungsnummer (`JINVNO`) und POS-Tagesnummer (`JDAYNO`) erzeugen. (Implementierung der Nummernkreis-Helfer: Teil A; hier die Nutzung.)
- Zähler: `c_number` FIELD `pos-<POS>` (wird bei Fehlen mit `ANUMBER=date('Ymd').'01'` angelegt). Spalten: `NNUMBER` Standard, `NNUMBER2` Zahlungsbelege, `NNUMBER3/4` Formularkreis 1 Rechnung/Gutschrift, `NNUMBER5/6` Kreis 2 Rechnung/Gutschrift, `SIGNATURE3-6` Kettenwerte der Signatur, `ANUMBER` = POS-Tag.
- Regeln:
  - Sperre auf Zähler (`c_number`, nicht wiederholt, `getLock(..., true)`).
  - Ist `ANUMBER` Pos.12 = 'C' (Kasse geschlossen): nur wenn Genera-Einstellung `aopenpos` = 'Y' wird automatisch wieder geöffnet: gleicher Tag wenn POS-Datum >= (heute - jdayno Minuten), dann Sequenz +1 (4-stellig `str_pad`), sonst neuer Tag `YYYYMMDD01`; sonst `status=false`, `posOpen=false` -> Meldung msgbox29 "Kasse geschlossen" (sonst msgbox15 Fehler).
  - Reine Zahlungsbuchung (Firma `INVNO_ST='Y'`, `AMOUNT=0`, mind. eine `JPAMOUNT<>0`): `NNUMBER2+1`, `JINVNO = NNUMBER2 + 50.000.000` (Bereich >=50 Mio = nicht-fiskalischer Zahlungsbeleg).
  - sonst nach `FACTURA` Pos.1: '1' -> Rechnung (`AMOUNT>=0` und nicht Storno, oder `AMOUNT<0` und Storno) `NNUMBER3+1`, sonst Gutschrift `NNUMBER4+1`; '2' analog `NNUMBER5/6`; '3'-'6' -> je ein Zähler (`NNUMBER3..6`) ohne Rechnung/Gutschrift-Trennung; sonst `NNUMBER+1`.
  - Portugal (`SIGCREATE=1`): Signaturkette `message = Datum;Datum;Typzeichen POS/Nr;Betrag in Cent;vorherige Signatur`, `signature = SHA1-Signatur`, gespeichert in `SIGNATURE3..6` je Kreis. Das Original-Zählerrecord wird erst im Abschluss-Transaktionsblock mit `modRec` geschrieben.
  - `JDAYNO = ANUMBER` (POS-Tag + Sequenz).
- Sonderfälle/Risiken: Zähler-Sperre wird bei späteren Fehlern nicht zurückgedreht; Zähler-`JINVNO` ist DECIMAL (Float in PHP); fehlender Ziffernwechsel nach Sequenz 99 (Testdoku).
- Quelle: models/mod_bill.php:2605, 2627.

### F-BIL-109 Kassentag / POS offen-geschlossen
- Siehe F-BIL-108 (`aopenpos`); `checkAllCases` prüft bei `jdayno>0` (Tagesabschluss-Minuten): POS-Tag älter als `jdaynoDate + 1 Tag + N Minuten` oder POS-Tag <= `gledger` -> Fehler `jdayno` (Kassentag muss neu eröffnet werden).
- Quelle: models/mod_bill.php:2439.

### F-BIL-110 Rechnungsform / FACTURA `fillFactura`
- Regel: `FACTURA` leeren; außer bei (AMOUNT=0 und eine Zahlung<>0) aus c_code `receipt/<s_reser.RECEIPT>` CONTROL Pos. 23-25 (3 Zeichen) setzen. Welche Rechnungsvorlage/Report gedruckt wird, steht in CONTROL Pos. 1-20 (Report-Name) und Pos. 33 (`Z` = ZUGFeRD).
- Quelle: models/mod_bill.php:692.

### F-BIL-111 Abschluss `completeInvoice`
- Ablauf in fester Reihenfolge (Fehler in einem Schritt -> `ok=false`, Gutscheine werden zurückgebucht, Fehlermeldung des Schritts):
  1. Kartenfehler -> abbrechen. 2. `updateBilledJheadRecord` (Stempel, F-BIL-112). 3. Fiskal-Signaturen je Land (F-BIL-126..133). 4. Journalnummer `journalno`/`journalpno` (F-BIL-155). 5. Bei Kasse `identCash = POS . JOURNAL(2) . JOURNALPNO(12 linksbündig aufgefüllt)`. Kartentransaktion in `s_cc` protokollieren. 6. `updateBilledJournalRecords` + `createSplitRecords` (F-BIL-113/114), `D`-Zeilen der Rechnung löschen. 7. `invoiceTotal` auf `s_journal` (Summen, Steuer, EROUND; F-BIL-135). 8. Bei Reservierung `processOldPaymentRecords` (F-BIL-116). 9. `createPaymentRecords` (F-BIL-115). 10. Fälligkeitsdatum: `duedate = CREDITDUE`, nicht in der Vergangenheit (`max(CREDITDUE, heute lokal)`). 11. Reservierung: ist Anreisetag = heute und `AMOUNT<>0` und Einstellung `noautoch<>'Y'` -> `CHECKIO=1` (automatischer Check-in). 12. `children()` (Folgebuchungen, z.B. Kaution erzeugt neue Rechnung; Auswahl zurück auf eigene Rechnung). 13. DB-Transaktion: `c_number` (Zählerrecord der POS und Journal) schreiben, Reservierungstabellen `s_reser`, `s_reser_p`, `s_dates`, `s_jhead`, `s_journal`, `s_reser_rb` aktualisieren (bei Kasse: Pseudo-Rechnung unter alter IDENT löschen, neue IDENT schreiben, nur die abgerechnete Rechnung); Gutschein-Transaktionen bekommen Journalschlüssel/Rechnungsnr. Fehler: Rollback + Alarm-Mail. 14. Historie `reserLog`. 15. Sperren freigeben; Kassenlade öffnen (`CSettings::openDrawer`). 16. Erfolgsantwort mit Kopfsatz (`getBasicSuccessfulBillingResponse`: bei Kasse `lastTransaction = POS/JINVNO(8) Währung Betrag`).
- Risiko: Fiskalsignatur und Kartenbuchung laufen vor dem Commit; schlägt der DB-Block fehl, sind externe Effekte bereits passiert (Karte: nicht storniert; Fiskal: Signatur verbraucht). Nur Gutscheine werden kompensiert.
- Quelle: models/mod_bill.php:984-1425.

### F-BIL-112 Kopf stempeln `updateBilledJheadRecord`
- Setzt am Kopf: `JINVNO`, `MESSAGE/SIGNATURE` (Fiskal), `JSTATE='2'`, `JPOSNO`, `ROOM` (6 Zeichen), `REG`, `JINV_DATE = gmdate (UTC)`, `JADDRESS2` (Adressblock des Rechnungsempfängers, siehe unten), `VOID`, `GUEST` (Rechnungsempfänger), `RUSER04/05`, `USER02` (vom Gast `GUEST_R`), `BOARDTYPE`, `USER`, `CDATE`, `TRANSACT` ('10' Kasse, '05' Reservierung), `JDAYNO`, bei voidInfo `VOIDREASON/VOIDMETHOD/JVPOSNO/JVINVNO`.
- Rechnungsempfänger: bei Einstellung `guestiflex='Y'` und Kopf-`GUEST` gesetzt dieser Gast, sonst `s_reser.GUEST_I`. Adresse: Zeilen aus NAME1-3, STREET, ZIP_CITY, COUNTRY; bei `EDITLOCK='X'` (eingefrorene Adresse) zusätzlich `MATCH1` voran.
- Quelle: models/mod_bill.php:3355, 705.

### F-BIL-113 Positionen finalisieren `updateBilledJournalRecords`
- Regel: Für jede noch nicht gebuchte Position (`JTYPE` leer, `JOURNAL` leer) werden gestempelt: REG, JOURNAL/JOURNALNO/JOURNALPNO, JPOSNO, JINVNO, JDAYNO, JSTATE, JINV_DATE, USER, CDATE. Leistungs-/Buchungsdatum: `JREAL_DATE = JBEN_DATE`, wenn `JBEN_DATE <= gledger` (Zeitraum bereits abgeschlossen) und `JBEN_DATE` wird auf `gledger+1 Tag` verschoben (Buchung in offene Periode, "Rückdatierung verboten"); liegt `JBEN_DATE > gledger`: `JREAL_DATE='0000-00-00'`. `JBEN_DATE` leer bleibt leer.
- Paket-/Arrangementaufteilung: Hat der Artikel Aufteilungsregeln (`AR01` gefüllt), wird `Cf_rb::invoiceSplit` mit Menge, Preis, Rabatt (nur wenn Firma `SPLITDISC='Y'`) aufgerufen; es entstehen Splitzeilen (`JTYPE='S'`) je Bestandteil mit eigener MwSt (F-BIL-138). `MAINROW` = `PKEY` der Hauptposition oder laufender Positionszähler, sonst 0.
- Positionen vom Typ `S` ohne `JOURNAL` werden zu `D` (Detail, später gelöscht).
- Setzt `isBooking=false` (Rechnung enthält Leistungen, relevant für Anzahlungslogik F-BIL-118).
- Sonderfall: Kasse/Nicht-Kasse sind fast identischer duplizierter Code; Zeitzonenfehler beim "Tag nach gledger" (`gmdate(strtotime(...))`).
- Quelle: models/mod_bill.php:3420.

### F-BIL-114 Steuer-/Perioden-Splitzeilen `createSplitRecords`
- Zweck: Aufteilungen (aus `Cf_rb::$split`) zu Buchhaltungszeilen (`JTYPE='S'`) verdichten.
- Gruppierungsschlüssel je nach `s_firm.SPLITPER`: leer (Standard, nicht Deutschland-TSE) = Jahr von `JBEN_DATE`; `M` = Monat; `Y` oder `SIGCREATE=6` (Deutschland) = "Tag/sichtbare Zeile" (MAINROW+JBEN_DATE+JREAL_DATE); sonst keine Periodentrennung. Schlüssel zusätzlich: RECURSION, ARORG, NO, ARTICLE, JSUBTYPE, EPRICEA, PRICEA, JDISCOUNT, ARTD1, ACCOUNT_J, JSWITCHCD. Summiert werden `EAMOUNT`, `ETAXA`, `JQUANTITY`, `AMOUNT`.
- Jede Gruppe wird als neue/aktualisierte `S`-Zeile mit allen Buchungsfeldern (inkl. `JBTEXT=ARORG`, `JSUBTYPE`, `JTAX`, `OVERNIGHTS`, `JSWITCHCD`) geschrieben.
- Quelle: models/mod_bill.php:3221.

### F-BIL-115 Zahlungszeilen erzeugen `createPaymentRecords` / `addPaymentRecord`
- Regel: Für jede Zahlungsart 1-4 mit Betrag<>0 eine Zeile `JTYPE='P'`, `JBUILDER=1`, Artikel = Zahlungsart, `ACCOUNT_J` aus Artikel, `AMOUNT=JPAMOUNTn`, `EAMOUNT = exchange(Betrag, Rechnungswährung -> Hauswährung)`.
- Steuer in Zahlungszeile nur bei Anzahlungskonto (`ACCOUNT_P`) mit `VAT`-Code: `JTAX` per `getJtax(Rechnungsdatum)`, `ETAXA = round(brutto / (100+JTAX) * JTAX, 2)` (Anzahlung enthält Umsatzsteuer).
- Buchungsdatum Zahlung (`getPaymentBenDate`): ohne Tagesabschluss-Minuten Rechnungsdatum lokal; sonst `max(Datum aus JDAYNO, gledger+1 Tag)`.
- Rundungsdifferenz: Summe der `EAMOUNT` der Zahlungszeilen weicht von `Kopf.EAMOUNT` ab -> Differenz (`round(EAMOUNT_Kopf - Summe, 2)`) in `EROUND` der letzten Zahlungszeile.
- Konto `ACCOUNT_C` (offener Posten, Zahlung 4): `s_reser.CREDITOPEN += Betrag(Hauswährung)`, `CREDITC` (Währung) setzen; wenn `CREDITOPEN>0`, `CREDITDUEL='X'` (Fälligkeit automatisch berechnen) und `CREDITDUE <= heute`: Zahlungsziel aus Gast (`TERMCH='X'` -> Gast `TERMD`) oder Firma `TERMD`. `TERMD` kann eine **PHP-Formel** sein (`eval('return ...')`, nur wenn nicht numerisch) -> Tage; `>=0`: Abreise + TERMD Tage, `<0`: heute + |TERMD| Tage. Danach `f_rb->dates('20')`.
- Anzahlungskonto `ACCOUNT_P` (nur bei `isBooking`): `PINAD -= Betrag` (Anzahlung wird verbraucht), `PINADC` = Währung.
- Sonderfall: `eval` auf Datenbankinhalt (Sicherheitsrisiko).
- Quelle: models/mod_bill.php:2249, 2756, 2211.

### F-BIL-116 Alte Zahlungen/Anzahlungen umbuchen `processOldPaymentRecords`
- Regel (nur Reservierung): Zeilen der Rechnung mit `JTYPE<>'P'`, die auf Anzahlungskonto (`ACCOUNT_P`) gebucht sind, werden zu Zahlungszeilen (`JTYPE='P'`) mit negierten `EAMOUNT/EPRICEA/ETAXA/EROUND`; ist ihr `AMOUNT` gleich Rechnungsbetrag (Kautionsbuchung), `PINAD += Betrag` (Anzahlung erfasst). Weitere Zeilen: Gästekonto-Artikel (Default `gledger`) und Zahlungsartikel aus Default `articlepay` werden ebenfalls zu `P` und negiert.
- Quelle: models/mod_bill.php:3543.

### F-BIL-117 Anzahlung (Prepayment) im Rechnungsfluss
- Siehe F-BIL-115/116: `PINAD`/`PINADC` am `s_reser` sind Saldo der Anzahlung; Anzahlungszahlung auf Rechnung ohne Leistungen erhöht ihn, Abrechnung mit Anzahlungs-Zahlung senkt ihn; Storno kehrt um (F-BIL-122). Artikel-Typ `PTYPE '9'` (Anzahlung, siehe testdoku: "payment to the prepayment account becomes the reservation's prepayment unless its article has PTYPE '9'"). Zusammenführung mit Service siehe F-BIL-143.

### F-BIL-118 Automatische Zahlungsvorschläge beim Rechnungsaufbau
- `Cf_rb::invoicePtype` setzt Standard-Zahlungsart: aus Garantie (`c_code guarantee`, CONTROL Pos. 22-29) für `JPTYPE1`, Artikel mit `PTYPE='0'` als `JPTYPE1`, Artikel auf `ACCOUNT_P` als `JPTYPE2` (nicht an der Kasse), an der Kasse Default aus c_code `ptype '<POS> 0'`.
- Quelle: models/mod_f_rb.php:8381 (Zeile aus Grep ca. 8300+).

## 2.2 Stornierung / Gutschrift (GoBD-orientiert: nie löschen, immer Gegenbeleg)

### F-BIL-120 Storno einer Reservierungsrechnung `reserCancellation` / `completeReserCancellation`
- Rechte: `U_VOID<>'N'`; Reservierungssperre (gleicher Dialog); `reserCancellationChecks`.
- Ablauf: Nummer ziehen (`PosIncreaseNumberCounter(true)`: Storno zieht Nummer aus dem Gutschriftkreis); alte Kartentransaktion (`s_cc` per Journalschlüssel) -> `voidOrRefundOldTransaction`; Gutschein-Gegenbuchungen; Fiskal-Storno je Land (`fiscalVoid`); neue `JNUMBER = s_reser.JNUMBER+1`; Original (Kopf + Zeilen) bekommt `JSTATE='9'`, `JVPOSNO/JVINVNO/JVINV_DATE` = Storno-Beleg; neuer Beleg (Kopf) mit `JSTATE='3'`, `JMATCH='*<jnumber>'`, **alle Beträge negiert**: `AMOUNT, EAMOUNT, JPAMOUNT1-4, JGROSS1-4, ETAXA1-4`; neue Zeilen = Kopien der `w_journal`-Zeilen (nicht der Zahlungen) mit negierten `AMOUNT, EAMOUNT, EROUND, ETAXA, JQUANTITY, ARRIVALS`; Buchungsdatum: `JBEN_DATE <= gledger` -> `JREAL_DATE=JBEN_DATE` und `JBEN_DATE=gledger+1`; Zahlungszeilen: `JBEN_DATE` per `getPaymentBenDate` falls nicht Anzahlungs-/Kreditkonto.
- Nebenwirkungen: `CREDITOPEN -= Betrag` für offene Posten; bei Anzahlungszeilen `PINAD` gegenläufig (Leistungsrechnung: `PINAD += `; Kaution (JSUBTYPE) `PINAD -=`...); Historie `reserLog`; `CAssdbuttons::writePickup(…, 'U', regcodeold)` (Abholdaten/Schnittstelle aktualisieren).
- Sonderfall: ist `w_journal` leer (Bug-Fallback) werden alle Zeilen kopiert und in `logs/void.log` protokolliert.
- Quelle: models/mod_bill.php:1428, 1506, 2479, 2530.

### F-BIL-121 Storno einer Kassenrechnung `cashCancellation` / `completeCashCancellation`
- Prüfungen (`cashCancellationChecks`): `TRANSACT` muss '10' sein; bei gesetztem `SIGCREATE` nur Länder 2, 6, 8 erlaubt (sonst msgbox41); Feldprüfung `valvoidt`; Rechnungswährung = Hauswährung (msgbox38); `U_VOID`; Kopf-Sperre auf `s_jhead` (nicht Reservierung).
- Ablauf: Nummer (Storno), Karte/Gutscheine/Fiskal wie F-BIL-120, dann in einer DB-Transaktion: Originalkopf `JSTATE='9'` (+`JVPOSNO/JVINVNO/JVINV_DATE`), Zeilen des Originals `JSTATE='9'`, **neuer Kopf** mit `JNUMBER = -JNUMBER` (bei < -999 +1000), `JSTATE='3'`, `JMATCH='*<jnumber>/<Original-JMATCH>'`, alle Beträge negiert, `MESSAGE/SIGNATURE/DOCNUM/SUPPLI` aus Fiskal, `CDATE='0000-00-00'`; neue Zeilen negiert; Zähler `c_number` (POS und Journal) fortschreiben.
- Quelle: models/mod_bill.php:1695, 1801, 2013, 2106-2250.

### F-BIL-122 Storno-Datumslogik / Gegenbuchung
- `getCancellationRealDateAndBenDate`: `benDate = JBEN_DATE`(leer/0000 -> `JINV_DATE`) der Originalzeile; `<= gledger` -> `realDate=benDate`, `benDate = gledger+1`; sonst `realDate = Original-JREAL_DATE`; Zahlungszeilen (nicht Anzahlungs-/Kreditkonto): `benDate = getPaymentBenDate`. Damit ist ein Storno im geschlossenen Zeitraum immer eine Buchung der offenen Periode.

### F-BIL-123 Storno-Prüfungen `reserCancellationChecks`, `checkAllCases`, `checkPosForVoidIfFiscal`
- `reserCancellationChecks`: Felder `valvoid`..`valvoid4` gegen Reservierung, `checkAllCases('void')`, `checkPosForVoidIfFiscal`.
- `checkAllCases`: Tagesabschluss (F-BIL-109), Österreich (Konfiguration vollständig, `austriaChecksAll`), Italien (`italyChecksAll`: Storno nur für Fiskaldrucker-Belege mit `DOCNUM` und `SUPPLI`).
- `checkPosForVoidIfFiscal`: Österreich/Deutschland - Beleg einer von RKSV bzw. TSE ausgenommenen Kasse darf nur von einer ebenfalls ausgenommenen Kasse storniert werden (und umgekehrt).
- Quelle: models/mod_bill.php:2380, 2394, 2439.

## 2.3 Zahlung / Karte / Gutschein

### F-BIL-124 Kartenzahlung (Terminal, Datatrans, Stripe), asynchron
- Zahlungsartikel mit `ACCOUNT_J='*reader'` (Terminal), `'*reader2'` (Datatrans), `'*reader3'` (Stripe). Es darf nur eine Art je Rechnung vorkommen.
- Ablauf: Transaktion über `CardTransactionService` starten (`forTerminalPayment`, `forDatatransBilling`, `forStripeBilling`, Buchungsdaten `CardAccountingData::fromReservation`: Referenz `<Firma>/<Reg>/<POS>-<Rechnungsnr>`); hat die Transaktion kein Ergebnis (Terminal wartet auf Kunden) -> `PreservedBilling` (Kopfstände von `account1-4`, `artd11-14`, `vat1-4`, `amountreader*`, Signaturfelder, Nummern, Kassentag, Zählerrecord, Gutscheinrecords) in `CardTransactionStore` (Session), Antwort `asyncCardTransactionKey`; Client ruft `continueAfterCardTransaction` (Controller-Action) -> `CBill::restore` rekonstruiert die Engine und setzt fort.
- Nach Erfolg: `setCreditCardAccount(institution, 'ccinst'|'ccinst2'|'ccinst3')`: Konto/Bezeichnung aus c_code (Institut oder `*NONE`; CONTROL Pos. 1-8 = Konto) ersetzen den `*reader`-Platzhalter in den Zahlungen; Datatrans-Token wird als `PINADI` an der Reservierung hinterlegt (Folgebelastung).
- Kartenabbruch durch Nutzer: leere Antwort (kein Fehlerdialog); Fehler: Meldung mit Kartenfehlertext.
- Storno: `voidOrRefundOldTransaction` der Ursprungstransaktion (Rückbuchung/Refund).
- Quelle: models/mod_bill.php:657-690, 732-752, 771-888, 3809; controllers/BillingController.php (continueAfterCardTransactionAction).

### F-BIL-125 Gutscheine (Voucher) beim Abrechnen/Storno
- Zahlungsarten 1-3 mit Gutscheinart: `JPDETAILS = "<Code>|<active|inactive>"`. Betrag>0 und aktiv = Einlösung (`VoucherPaymentIntent`), Betrag<0 und aktiv = Aufladung (`VoucherChargeIntent`), inaktiv = Aktivierung (`VoucherActivationIntent`, Betrag negiert). Kombinationsregeln `VoucherCombinationChecks`.
- Ergebnis wird in `VoucherTransactionRecord` (Repository, Reg, Gast, POS, JNUMBER) gespeichert; erst nach erfolgreicher Rechnung bekommen sie Journalschlüssel, Rechnungsnr, Tagesnr.
- Fehler beim Abrechnen: Gegenbuchungen (`getReversalIntents`), Fehlschlag der Rückbuchung -> Alarmmail + Log. Storno: Gegenintents aus dem Journalschlüssel der Altrechnung; schlägt eine Rückbuchung fehl: Storno trotzdem, wenn Kartenvorgang schon passiert oder >1 Intent, sonst abbrechen.
- Quelle: models/mod_bill.php:495-690.

## 2.4 Länderspezifische Fiskalisierung (SIGCREATE)

### F-BIL-126 Deutschland TSE (`SIGCREATE=6`)
- Pflicht, außer die Kasse steht in der TSE-Ausnahmeliste (`FISCAL::isPosExcluded`). Vor Kartenzahlung/Gutschein: `isTseAlive` (c_code `germany1/<POS>` CONTROL = TSE-Konfiguration, `settime`).
- Signatur: `TseReceiptData` aus Steuerbeträgen: je Spalte 1-4 `JGROSS/JTAX`: `JTAX=0` oder 99.99 = steuerfrei, `JTAX < mwstgrenze` (c_code `germany/mwstgrenze`, Default 14) = ermäßigt, sonst regulär; Barzahlungen (Zahlkonto = `ACCOUNT_CA`) und unbare Zahlungen aufgeführt; Vorgang "Kassenbeleg-V1"; Ergebnis (Semikolon-String, 8+ Segmente) in `SIGNATURE`.
- Storno: Originalsignatur zerlegen, `TseReceiptData::reconstructFrom(Segment 4)` negieren und neu signieren; Altbeleg ohne TSE-Daten nur zulässig wenn Genera-Schalter `tseausfall` gesetzt (Ausfallmodus) oder Testdatenbank ("Local Test Database").
- Besonderheit: Deutschland verwendet für Splitzeilen immer Tagesauflösung (F-BIL-114).
- Quelle: models/mod_bill.php:889-982, 1881.

### F-BIL-127 Österreich RKSV (`SIGCREATE=2`)
- Konfiguration aus c_code `austria`: `credentials` (User, Passwort, RKA, Seriennr.; Zugangsdaten stehen in der DB, nicht übernehmen), `url`, `aeskey`, `ust`, `article`, `exclude` (Kassen ohne RKSV).
- Kette: Zähler `pos-<POS>` mit `NNUMBER` (Belegnr), `SIGNATURE3` (Hash der vorigen JWS-Signatur; Start: Hash aus Firma+POS), `SIGNATURE4` (Umsatzzähler Cent, 15 Stellen), `SIGNATURE5` (AES-Schlüssel, vom Startbeleg initialisiert), `SIGNATURE6` (letzter Monat YYYYMM).
- Regeln `austriaChecksAll`: Startbeleg einmalig; Monatsbeleg nur im neuen Monat; vor Startbeleg/Monatsbeleg sind andere Belege gesperrt; Start/Monat/Schluss (`JMATCH` start/monat/schluss) mit Betrag 0 und nicht stornierbar; formularabhängige Nummernkreise (`FACTURA` Pos.1) nicht unterstützt; AES-Schlüssel muss existieren.
- Signatur: Umsatzzähler = alter Zähler + `AMOUNT*100` (Storno: `*-100`, AES-Teil "U1RP" = "STO"); Nachricht `_RKA_FirmaPOS_Nr_Datum[Steuerbeträge nach ust][aes]_Seriennr_vorherHash`; Monatsbeleg wird auf letzten Tag des Vormonats 23:59:59 lokal datiert.
- Quelle: models/mod_bill.php:3588-3808.

### F-BIL-128 Italien Fiskaldrucker (`SIGCREATE=4`)
- Nur für Bons (`FACTURA` leer und `JINVNO<50000000`): `FiscalIt::isAlive/sign/void`; Gutschrift braucht Original (POS + Nr) und `DOCNUM/SUPPLI` (Druckerbeleg- und Berichtsnummer) werden gespeichert. Rechnungen (FACTURA gefüllt) laufen ohne Drucker.
- Regeln siehe F-BIL-104 (IVA-Codes, Zahlungsgruppen). Quelle: models/mod_bill.php:419-470, 1100-1130, 1980+.

### F-BIL-129 Polen (`SIGCREATE=5`)
- `FiscalPl::isAlive/sign/void` (Fiskaldrucker/Online), für `JINVNO<50000000`; Gast-Daten aus `s_guest_i` oder `s_guest` übergeben; `DOCNUM/SUPPLI` zurück. Prüfungen F-BIL-104.

### F-BIL-130 Ungarn (`SIGCREATE=7`)
- `FiscalHu::huInvoice('invoice'|'void', ...)` - Online-Rechnung an szamlazz.hu (Endpoint im Code festverdrahtet laut Testdoku), `JINVNO<50000000`; Storno nur wenn `MESSAGE` am Original gefüllt.

### F-BIL-131 Tschechien EET (`SIGCREATE=3`)
- `FiscalCz::sign` (Zahlungskonten, Zählerrecord, Firma) / `void`; SOAP mit Zertifikat aus c_code `czech/cert`. Nicht bestätigte Verkäufe werden nächtlich per Cron `resendOpenEetSales` (`FiscalCz2Resender`) erneut gesendet (F-BIL-156).

### F-BIL-132 Spanien TicketBAI/Verifactu (`SIGCREATE=8`)
- `FISCALES::sign/void` mit Rechnungszeilen, Gast (VIES-Prüfung ausländischer Steuernummern), `JINVNO<50000000`; Storno auch für Kasse erlaubt (Länder 2, 6, 8).

### F-BIL-133 Portugal Signatur (`SIGCREATE=1`)
- SHA1-Kette je Zählerkreis (F-BIL-108); Gutschrift-Signatur mit `AMOUNT*-1` (Testdoku: Vorzeichen bei Storno inkonsistent).

## 2.5 Rechnungsaufbau, Splitten, Steuer, Rundung

### F-BIL-134 Rechnung teilen `CReservation::splitInvoice(source, target, compareDate, allowAll)`
- Zweck: Positionen der aktuellen Rechnung auf eine neue (oder bestehende) Rechnung verschieben (Splitten, "jcmdhsp2"; auch bis-heute-Split).
- Eingaben: je `w_journal`-Zeile `SQUANTITY` = zu verschiebende Menge.
- Regeln: Maximal `s_reser.JNUMBER<=9980` Rechnungen; `target<0` -> neue Rechnung (`s_reser.JNUMBER+1`, `JMATCH='*<n>'`, `GUESTCODE/NATION2` aus aktueller Rechnung oder Gast `GUEST_G`, Standardzahlungsart per `invoicePtype`); `target>0` -> in vorhandene Rechnung. `compareDate`: `SQUANTITY = JQUANTITY` für alle Zeilen mit `0000<JBEN_DATE<=compareDate` (Split "bis heute"); Org-spezifisch hart codiert für `ORG='LHA'` (nächster Freitag). `ok` nur wenn etwas verschoben werden soll und nicht alles (`all` nur mit `allowAll`). Menge wird geteilt (Quelle `JQUANTITY - SQUANTITY`, Ziel `SQUANTITY`), automatische Steuerzeilen (`JBUILDER=2`) werden nicht verschoben (werden neu berechnet), `ARRIVALS=0` bei Teilmenge, `PKEY=null`. Quellrechnung: `AMOUNT -= Summe`, `JPAMOUNT1 -= Summe`; bei "alles" alle Beträge 0. Anschließend `invoiceTotal` für beide Rechnungen. Währungswechsel Quelle->Ziel über Hauswährung (Code enthält Bug: `$newCurrency['PRICEA']` auf String).
- Quelle: models/mod_reservation.php:7648-7860; Controller `s_reser.php:3369 splitInvoiceAction`.

### F-BIL-135 Summenbildung & MwSt `Cf_rb::invoiceTotal(reservation, alias, force, jIndex)`
- Aliase: `w_journal` (Vorschau/Grid) oder `s_journal` (verbindlich). Läuft nur bei Modus<>view und `JSTATE` leer (oder `force`).
- Rundungs-Konfiguration `roundd` (c_genera, Nachkommastellen, typisch 2).
- Formeln:
  - Position: `AMOUNT = round(JQUANTITY * PRICEA * (1 - JDISCOUNT/100), roundd)` (Netto/Brutto: **PRICEA ist Bruttopreis inkl. MwSt**, es wird nur herausgerechnet).
  - `EPRICEA/EAMOUNT` = Umrechnung in Hauswährung (`CAssd::exchange` Rechnungswährung -> Hauswährung); `EROUND=0`.
  - `ETAXA = round(EAMOUNT / (100 + JTAX) * JTAX, 2, PHP_ROUND_HALF_DOWN)` je Zeile.
  - Kopfsumme: `AMOUNT_Kopf = round(Summe(AMOUNT je Zeile gerundet auf 2), roundd)`; `EAMOUNT_Kopf = exchange(Summe)`; `JPAMOUNT1 += round(neu - alter AMOUNT)` (Zahlung 1 folgt dem Betrag automatisch).
  - Steuersätze: bis zu 4 verschiedene `JTAX` je Rechnung, Spalten `JTAX1-4`, `JGROSS1-4` (Brutto je Satz), `ETAXA1-4` (Steuer je Satz, Hauswährung); Sortierung aufsteigend nach Satz; 99.99 = Platzhalter "frei". `ST_DISCOUNT='X'` am Kopf wenn irgendeine Zeile Rabatt hat.
  - Rundungsausgleich: `eround = Kopf.EAMOUNT - Summe(Zeilen EAMOUNT)` kommt in `EROUND` der ersten Zeile (w_journal) bzw. ersten Zeile der Rechnung (s_journal); danach je Satz `sum = round(Brutto_Satz(inkl. EROUND) / (100+Satz) * Satz, 2)`; Differenz zur Summe der Zeilen-`ETAXA` wird der ersten passenden Zeile dieses Satzes aufgeschlagen (`aw_tax[i][5]`). Ergebnis: Summe(ETAXA je Satz) = gerundete Steuer aus Satz-Brutto (Standard-MwSt-Rundung "pro Steuersatz"). Zeile 7970ff.
  - Gesamt `total_amount` zur Anzeige formatiert.
- Risiken: sehr lange, dupliziert (w_journal/s_journal fast identisch), Fließkomma, Array-Index-Hacks (Spalte 1-5), `PHP_ROUND_HALF_DOWN` nur bei ETAXA (Rundung nicht konsistent).
- Quelle: models/mod_f_rb.php:7399-8300.

### F-BIL-136 Zuschlagszeilen "Net-Tax" (Kurtaxe/City-Tax, Bettensteuer, Serviceprozent) `invoiceTotal` Abschnitt "20041015 Net tax"
- Zweck: Aus dem MwSt-Code (`c_code vat`, Feld `CONTROL` Pos. 11-76 = 66 Zeichen) werden automatisch **Folgeartikel in % vom Nettobetrag** erzeugt (JBUILDER=2). Das ist der Mechanismus für City-Tax/Übernachtungssteuer-Prozente, Service-Zuschlag, Fremdenverkehrsabgabe.
- Struktur von `netTax` (3 Slots à 20 Zeichen): Slot1 Pos 0-7 Artikelnummer, 10-14 Faktor/1000 (5 Stellen), 15 Vorzeichen ('-' = negativ), 40 Schalter "periodengenau" (gefüllt = Zuschlag je Leistungsdatum, leer = ein Datum 0000); Slot2 Pos 20-27 Artikel, 30-34 Faktor, 35 Vorzeichen; Slot3 Pos 50-57 Artikel, 60-64 Faktor, 65 Vorzeichen (Slot-Offsets im Code leicht uneinheitlich: Slot 1 und 3 ohne den 40er-Schalter).
- Formel je Position (JTYPE leer, gleiche Rechnung): `Basis = round(JQUANTITY * PRICEA * (1 - JDISCOUNT/100), roundd)`; `Zuschlag_Slot += round(Basis * (Faktor/1000) * (Vorzeichen=='-' ? -0.01 : 0.01), 5)`; Gruppierung nach (Zuschlagsartikel, Datum). Am Ende je Gruppe: Zeile `JBUILDER=2` anlegen/aktualisieren mit `JQUANTITY=1`, `PRICEA=AMOUNT=round(Summe,2)`, `ARTD1` aus Artikelbezeichnung (Sprache), `JTAX` des Zuschlagsartikels (`getJtax(JREAL_DATE|JBEN_DATE|heute)`), `ACCOUNT_J`, `JSUBTYPE` ('3' wenn Paketartikel `ST_INCL`+`AR01`, '2' wenn nicht Übernachtung, sonst '1'). Ist der Betrag 0, wird die Zeile gelöscht. Vorhandene automatische Zeilen ohne passende Basis bleiben bestehen (Löschfall "Originalartikel gelöscht", 08.01.2005).
- Der Mechanismus rechnet auf Basis **Brutto-PRICEA** (nicht Netto) - Fachfrage F-offen.
- Sonderfall `caller='s_eod'` (Tagesabschlussbuchung, laut Kommentar nicht mehr relevant).
- Quelle: models/mod_f_rb.php:7413-7625 (w_journal), 7770-8010 (s_journal).

### F-BIL-137 Steuersatz nach Datum `Cf_rb::getJtax(date, vatCode, org, firm)`
- Regel: `c_code vat`: Hauptzeile Code=`VAT`-Kürzel (`CONTROL` Pos. 1-4 / 100 = Satz in %), Folgezeilen mit Code `<VAT(2)><JJJJMMTT>` = **ab Datum gültiger** neuer Satz (`DELETE='Y'` überspringen). Satz = letzte Zeile mit Datum <= Leistungsdatum. Setzt gleichzeitig `netTax` (F-BIL-136). Leistungsdatum für Satz: `JREAL_DATE`, sonst `JBEN_DATE`, sonst heute (Firmenzeitzone). Ergebnis 0 bei unbekanntem Code.
- Quelle: models/mod_f_rb.php:8304.

### F-BIL-138 Paket-/Arrangement-Aufteilung (`invoiceSplit`, `invoiceSplitTax`)
- Zweck: Ein Paketartikel (Übernachtung+Frühstück, Arrangement) wird beim Abrechnen in bis zu 10 Bestandteile mit eigener MwSt zerlegt (Spalten `AR01-AR10` Artikel, `Q01-Q10` Menge, `PR01-PR10` Preis, `DA01-DA10` Tagesmuster).
- `invoiceSplit` (verbindlich, beim Abrechnen): erzeugt Negativzeile des Originalpakets (Rekursion 1) und je Bestandteil eine Zeile; max. Rekursionstiefe 7. Preisregeln je Bestandteil: `PR=999999.xx` = **Rest** (`round(Gesamtpreis/Q - 0.005, 2)`), `999000.01-999099.99` = **Prozent** des Paketpreises (`round(Preis*(PR-999000)/100 - 0.005, 2)`), sonst fester Preis (Umrechnung `exchange`), sonst Preisliste zum Preisdatum; `Q=9999` = Personen im Zimmer (`OVERNIGHTS`), `Q=9000` = Zimmersplit (DJH Bayern, aus Zimmerbezeichnung). `ST_PAYMENT='A'` (Arrangement) nutzt exaktes Preisdatum je Tag (2026-Regel), sonst Anreise/JBEN_DATE. Quelle: models/mod_f_rb.php:4778ff.
- `invoiceSplitTax`: nur Anzeige/Druck - temporäre Aufteilung für die Rechnungsansicht ("Davon 7 % / 19 %", Felder `TAXSPLIT1-5`); gilt nur wenn Rechnung noch nicht abgerechnet (`JINVNO=0`) oder Artikel seit Rechnungsdatum nicht geändert. Aufteilung wird gerundet pro Bestandteil (`round(Q*Menge*Preis*(1-Rabatt/100), roundd)`), Rest geht auf den ursprünglichen Steuersatz.
- Quelle: models/mod_f_rb.php:8864-8990.

### F-BIL-139 Rechnungsgrid-Aufbau `fillBillingsGrid` / `fillBillingsTwoGrid`
- `fillBillingsGrid`: baut `w_journal` aus `s_journal` (`CJournal::getGridData`) und `refreshTotal`; `fillBillingsTwoGrid`: Liste aller Rechnungen mit Status, Beträgen, Zahlungsarten (UI-Tab "Rechnungen"). Pflicht vor jedem Abrechnen.
- Quelle: models/mod_reservation.php:7360, 7369. (Details der Positionseingabe/Preisermittlung gehören zu Reservierung/Preise, nicht hier.)

## 2.6 Sammelrechnung / Statements (`r_invoice`)

### F-BIL-140 Sammelabrechnung ("Statement") verwalten `r_invoice` (CRUD)
- Zweck: Maske, in der Rechnungen (abgerechnete `s_jhead`) mehrerer Reservierungen eines Rechnungsempfängers (Firma/Gast `GUEST_I`) zu einem **Sammelbeleg/Statement** zusammengefasst werden (Gruppen-/Firmenrechnung als Zusammenstellung, **keine eigene Rechnungsnummer**, keine neuen Buchungen). Die Zusammenstellung wird gespeichert und für Berichte `R_INVOICE*` (Migrationen `r_invoice_*`) gedruckt.
- Felder `r_invoice`: `STATNO` (char 8, fortlaufend: `MAX(STATNO+0)+1` über **alle** Orgs/Firmen = nicht mandantensicher), `DESCRIPT` (40), `GUEST_I` (10), Datumsfilter `ARR1/ARR2` (Anreise von/bis), `DEP1/DEP2` (Abreise von/bis), `STATLIST` (mediumtext: Zeilen "`<IDENT> <JNUMBER>`"), `USER`, `CDATE`, `WDATE`.
- Aktionen: `list` (Maske, Filter-Combos `datesel1/2` nur Werte 10 = "alle bis 9999-12-31" und 20 = "Vormonat"), `grid` (paginiert, Order `STATNO`, 500/Seite), `searchGrid` (Suche mit Sonderzeichen-Check), `add`, `copy` (= add), `save`, `delete`, Rechnungsgrid `igrid_grid` (lädt aus `STATLIST` oder per Gast-/Reg-Filter), `addByGuest`, `addByReg`.
- Ablauf Rechnungen hinzufügen: nach Gast (`GUEST_I`, Datumsfenster Anreise/Abreise) oder nach Registriernummer (`REG`, linksbündig auf 10 Zeichen aufgefüllt); bereits enthaltene (IDENT+JNUMBER) werden nicht doppelt aufgenommen; Sortierung nach POS dann `JINVNO`; Zeilen löschen/alle löschen im Client. Datumswerte `0000-00-00` -> NULL.
- Regeln: STATLIST wird nur aus der gesendeten Grid-Liste gebaut; Prüfung `checkData`; Speichern in Transaktion; Delete ohne Transaktion/ohne Fehlerprüfung.
- Rechte: nur über Maskenberechtigung `r_invoice`.
- Quelle: controllers/r_invoice.php:1-558; models/mysql/mysql_r_invoicemodel.php; views/r_invoice/list.phtml; docker/pms-dev/sql/create_table_r_invoice.sql.

## 2.7 Automatisches Abrechnen & Dienste (lib/billing)

### F-BIL-141 Auto-Abrechnung aller offenen Rechnungen `AutoBillingService::bill` (`CReservation::autoBill`)
- Zweck: API/Service, um alle offenen Rechnungen einer Reservierung ohne UI abzurechnen (z. B. Buchungsportal, Online-Zahlung).
- Regel: je Rechnung mit `JSTATE` leer und `AMOUNT>0` (nach `fillBillingsGrid`): ist `paymentType` angegeben -> `JPTYPE1 = paymentType`; sonst **offener Posten**: `JPAMOUNT1='0.00'` (als String!) und `CREDITDUEL='O'`, JPAMOUNT4 übernimmt den Betrag. Dann `CBill(automatic=true)->bill()`; Kartenzahlung asynchron wird mit Exception abgewiesen. Fehler: Reservierungsdaten werden aus Backup zurückgespielt, Fehler protokolliert, Ergebnisliste je Rechnung (`BillingResult`).
- `BillingResult`: `isSuccess`, `getErrorMessage` (MSGBOX-Text oder erster Feldfehlertext), `getJinvno/Jposno/JournalKey/Jhead/JNumber/ReservationKey`.
- Quelle: lib/billing/AutoBillingService.php; lib/billing/BillingResult.php; models/mod_reservation.php:10700.

### F-BIL-142 Vorab bezahlte Rechnung abrechnen `billPrepaid`
- Zweck: Reservierung ist per Anzahlung/Kaution bezahlt; Rechnung automatisch abrechnen und optional Teile auf eigene Rechnung trennen.
- Parameter: `splitArticles` (Artikelliste), `keepSplit` (true: diese Artikel bleiben, Rest wird abgespalten; false: diese Artikel werden abgespalten), `addEmptyInvoice`.
- Regeln: Spaltet auf Rechnung 1 (wenn offen) per `splitInvoice`; bei `keepSplit`: `JPAMOUNT1=AMOUNT`, `JPAMOUNT2=0` auf alter, `JPAMOUNT2` auf neuer Rechnung (Anzahlungsabzug wandert mit); Plausibilität `JPAMOUNT2 == AMOUNT` sonst Rollback der Daten. Abgerechnet werden nur Rechnungen mit `AMOUNT>0` und `JPAMOUNT1=0` und `JPAMOUNT4=0` (d. h. schon über Anzahlung gedeckt).
- Quelle: lib/billing/AutoBillingService.php:~30-130.

### F-BIL-143 Anzahlung/Vorauszahlung buchen `PrepaymentBookingService::book` (`CReservation::bookPrepayment`)
- Zweck: Eine (Kredit-)Karten-Vorauszahlung als eigene "Zahlungsrechnung" buchen und sofort abrechnen.
- Regel: neue `s_jhead` (`JNUMBER = s_reser.JNUMBER+1`, `JMATCH='*n'`, `AMOUNT=0`, `JPTYPE1=paymentType`, `JPAMOUNT1=+Betrag`, `JPTYPE2=depositPaymentType` (z. B. DEPOSIT), `JPAMOUNT2=-Betrag`); Währung und `GUESTCODE/NATION2` von letzter Rechnung (oder Gast `GUEST_G`); Voraussetzung: bereits eine Rechnung vorhanden. Dann `CBill(automatic)->bill()`, bei asynchroner Kartentransaktion sofortige Ausführung (nur Stripe oder Datatrans erlaubt; Stripe: gespeicherte Zahlungsoption: explizite Kartendaten, Datatrans-Token oder frühere "chargeable" Stripe-Transaktion; bevorzugt Karten-Setups `MODE_TERMINAL_CARD_SETUP`, sonst jüngste, `AutoBillingUtils::selectStripeTransactionForBilling`). Token/PaymentIntent-IDs werden vor Speichern geleert.
- Folge: Rechnungsnummer-Typ = Zahlungsbeleg (>=50 Mio wenn `INVNO_ST='Y'`).
- Quelle: lib/billing/PrepaymentBookingService.php; lib/billing/AutoBillingUtils.php; models/mod_reservation.php:10683.

### F-BIL-144 Zeitraum-Abrechnung `TimePeriodBillingService::billTimePeriod` (`CReservation::billTimePeriod`)
- Zweck: Leistungen eines Zeitfensters (z. B. Monat bei Langzeitgästen) auf neue Rechnung abspalten und per Stripe (gespeicherte Karte) abrechnen.
- Regeln: Reservierung im Edit-Modus sperren (fester Fake-Dialog `TIME_PERIOD_BILLING_SERVICE_DIALOG_ID`, 60 s); erste offene Rechnung mit `AMOUNT>0`; `w_journal`-Zeilen mit `fromDate <= JBEN_DATE < untilDate` (null = offen) verschieben (`splitInvoice(..., allowAll=true)`); neue Rechnung `JPTYPE1=stripePaymentType`, `TRANSACT='05'`; Reservierung wird vor dem Abrechnen in einer Transaktion gespeichert; Abrechnen mit Dialog-Id; Kartentransaktion Stripe über alte Transaktion (nur Stripe zulässig). Fehler: `billedAmount` als Detail, Daten-Backup zurück, Sperre frei.
- Quelle: lib/billing/TimePeriodBillingService.php; models/mod_reservation.php:10715.

### F-BIL-145 Gastronomie-Umsatz als offene Leistung `DiningChargeProcessor::addCharge`
- Zweck: Kassen-/Restaurantumsätze (Gastrofix, Vectron) als Position auf die Reservierung buchen (nicht abrechnen, "als offen" in `s_reser_pr`).
- Regel: neue Zeile in `s_reser_pr` (Preisliste/Leistungsplan): `ITEMID = PRORDER = letzte ITEMID+1`, `LOCKED='Y'`, `BILLDATE=Tag`, `BILLIT='42'`, `BILLTIMES=1`, `INFO=Verkaufsreferenz`, `PRICEA = Cent/100 (2 Nachkommastellen)`, `PRICEC=Währung`, `ARTICLE`, `ARTD1=Beschreibung`, `USER`, `WDATE`. Die eigentliche Rechnungsposition entsteht beim nächsten Aufbau des billingsGrid.
- Quelle: lib/invoice/DiningChargeProcessor.php; Aufrufer lib/gastrofix/GastrofixRequestHandler.php:166, lib/vectron/Vectron.php:421 (Hotapi/Gastronovi hat noch eigenen Code).

## 2.8 Gästekonto-Lauf / Cutoff (s_gledger)

### F-BIL-146 Gästekonto-Lauf `guestLedgerRunAction`
- Zweck: Bei Stichtagswechsel ("Cutoff", `c_number gledger` = Buchungssperre) alle noch nicht abgerechneten Leistungen bis zum neuen Stichtag auf das Gästekonto (Guest-Ledger, Default-Artikel `gledger`) umbuchen und je Reservierung abrechnen.
- Regeln: Betroffene Reservierungen = `s_journal`-Zeilen mit `JOURNAL=''`, `JTYPE=''`, `JBEN_DATE` in (alt, neu], deren `s_reser_d.REGDATE` im Intervall liegt; Sperre je Reservierung; je offene Rechnung: `splitInvoice(-1, cutoff, allowAll)` (alle Zeilen bis Stichtag auf neue Rechnung); je Leistungsdatum eine Gästekonto-Zeile (`addGuestLedgerRow`, Betrag je `JBEN_DATE`); Ursprungsrechnung wird mit Beträgen 0, `JPTYPE1-2` leer und `JMATCH = Stichtag` markiert; neue Rechnung wird mit `CBill->bill` abgerechnet; Abbruch beim ersten Fehler. Rückgabe: Gesamtzahl, Verarbeitete, Fehlercode/-Reg; Flag `autovoid` (Default `autovoid='Y'`) für Rückfrage nach Storno.
- Sperrvoraussetzung: Maskensperre `s_gledger`; ohne Zähler `gledger`: msgbox83.
- Quelle: controllers/s_gledger.php:119-415.

### F-BIL-147 Letzte Gästekonto-Rechnungen stornieren `voidLastInvoicesAction`
- Regel: alle Rechnungen mit `JSTATE='2'`, `WDATE >= jetzt - 24 h`, die eine Gästekonto-Position (`JARTICLE=gledger`) enthalten, werden je Reservierung (mit Sperre) automatisch storniert (`CBill(automatic=true)` im Modus Storno). Fehler je Rechnung nur geloggt.
- `updateCutoffDateAction`: schreibt den neuen Stichtag in `c_number gledger` (`ANUMBER=YYYYMMDD`).
- Quelle: controllers/s_gledger.php:245-300, 423.

## 2.9 Kassenverkauf per API

### F-BIL-148 Externer Kassenverkauf `api::recordPosSale`
- Zweck: Externe Kassen schicken Verkaufspositionen; PMS bucht und rechnet sie als Kassenbeleg (cash) sofort ab.
- Ablauf: Reservierungspool leeren; Pseudo-Reservierung der POS im Modus `cash` (Anreise/Abreise = jetzt lokal); je Zeile `addBillingsDgridRow(article, quantity, pos)` (mit optionalem Preis sonst Preisliste); `JPTYPE1` aus Request, optionale `JADDRESS`; `fillBillingsGrid/TwoGrid`; `CBill(cash=true)->bill`; Antwort Kopfdaten (`status=success`) oder Fehlertext.
- Quelle: controllers/api.php:~450-520 (recordPosSale). Anmerkung: Authentifizierung der Schnittstelle gehört zu Teil Schnittstellen.

## 2.10 Druck, Archiv, Versand

### F-BIL-149 Rechnungsdruck / PDF `a_reports` (Typ `receipt`)
- Rechnungsvorlage wird über c_code `receipt/<s_reser.RECEIPT>`: CONTROL Pos. 1-20 = Report-Name (z. B. `R_INVOICE05/07/11`), Pos. 23-25 `FACTURA`, Pos. 33 `Z` = ZUGFeRD. Reports liegen in `a_reports` (Stimulsoft-Designer-Vorlagen mit eingebettetem PHP-Code; Migrationen `r_invoice_reports_update*` pflegen sie), Sprache aus Gast (`LANGUAGE`).
- Datenaufbereitung: Rechnung wird aus `w_journal` ohne `P`/`S`-Zeilen mit `invoiceSplitTax` (Steueranteile je Satz) aufbereitet (Beispiel in `Billit::billitPrepareInvoiceData`).
- Rendering PDF über `ReportRenderer` (externer Report-Server): Action `iarchive`.
- Quelle: controllers/a_reports.php (iarchive ab 1190, renderInvoice 1307), lib/billing/Billit.php:430ff.

### F-BIL-150 Rechnungsarchiv `iarchive` (Cron/Job)
- Regel: Zähler `c_number iarchive` (`NNUMBER` = letzte archivierte `JOURNALPNO`, `NNUMBER2` Obergrenze): alle neu abgerechneten Rechnungen (`JOURNALPNO > NNUMBER`) werden mit dem hinterlegten Receipt-Report als PDF gerendert und in ein AWS-Archiv (`AwsInvoiceArchive`) geschrieben; Zähler fortgeschrieben. Konfiguration `archiveConfig` (c_code). Sprache aus Gast.
- Quelle: controllers/a_reports.php:1190-1330 (nicht im Detail gelesen).

### F-BIL-151 Rechnung per E-Mail `a_mails` (Caller `s_reser11`)
- Empfängerermittlung (Caller `s_reser11` = Rechnungs-Tab): Empfänger-Gast = `guest_g` wenn `ST_LETT_CU='2'` sonst `guest_r`; Reihenfolge: (1) Org-spezifisch (hart codiert `A&O`): Gastfeld `ACCOUNTN`; (2) `EDITLOCK='X'` und Reservierungs-`email` gefüllt -> diese; (3) E-Mail des Rechnungsgastes `guest_i`; wenn leer oder 'keine': Kontakt `guest_gco/guest_rco`; (4) E-Mail der Reservierung.
- Betreff-Platzhalter u. a. `jinvno`, `inv_awo` (Rechnungsnr aus gewählter Rechnung: übergebene `JNUMBER` oder gewählte Rechnung der Session); Mail-Vorlagen aus `a_reports` (FIELD, NAME, LANGUAGE, CATEGORY mit Rückfall Sprache -> leer -> beliebig); Standard-Anhänge `c_code letter2` je Bericht+Sprache(+Gastcode); Zusatzbriefe `c_code letterinv` (Schlüssel = letzte 2 Zeichen des Reportnamens) werden zusätzlich als PDF gerendert; Fälligkeitsplatzhalter `<invoicedue>` aus `canceld1` oder `creditdue`; Absenderadresse bei Rechnung abweichend (Code ab Zeile 883).
- Quelle: controllers/a_mails.php:55-330, 536-562, 690-744, 883, 911, 1017-1090 (nicht komplett gelesen).

### F-BIL-152 ZUGFeRD-Anhang
- Ist `receipt`-CONTROL Pos. 33 = `Z`, wird die PDF-Rechnung beim Mailversand mit `XRechnung::createZugferdFromPdfContent(pdf, ['IDENT','FIRM'])` in ein ZUGFeRD-PDF (eingebettetes XML) gewandelt; Fehler -> Meldung "ZUGFeRD" statt Versand. Einstellungen aus Migration `zugferd_settings`; XRechnung-Erzeugung selbst (CII/UBL, BT-Mapping `docs/xrechnung_bt_mapping.md`) gehört zu Teil A (lib/accounting/XRechnung.php).
- Quelle: controllers/a_mails.php:536-562, 911.

### F-BIL-153 E-Rechnung über Billit (Peppol/KSeF) `Billit`
- Konfiguration c_code `billitapi` (CONTROL: client id, secret, redirect, refresh token, send-to-peppol 0/1, Umgebung PROD/Sandbox; Zusatz `partyid` = Billit-Firma). Secrets stehen im Klartext in c_code (nicht übernehmen).
- Ablauf `billitInvoice(data, filter, network='Peppol', attachPdf)`: Konfig lesen -> OAuth2-Refresh (neues Refresh-Token wird zurückgeschrieben) -> optional Rechnungs-PDF (Receipt-Report, Base64) nach `ExpiryDate` einfügen -> `POST v1/orders` -> bei `send_to_peppol=1` `POST v1/orders/commands/send` (Transporttyp Peppol oder KSeF); Peppol wird für Kunden ohne USt-IdNr übersprungen (KSeF immer); Erfolg wird in `s_reser.MEMO` vermerkt. Fehler: Antwort `{error}` und `exit`. Reentranz-Schutz `$isRenderingPdfAttachment`.
- Datenaufbereitung `billitPrepareInvoiceData`: Typ Invoice/Income, `OrderNumber=JINVNO`, `OrderDate=JINV_DATE`, `ExpiryDate=+30 Tage`, Zeilen: Menge, `UnitPriceExcl = round(PRICEA/(1+JTAX/100), 4)` (Rabatt vergessen), `VATPercentage=JTAX`, Referenz Artikel. **Festwerte im Code**: BuyerReference, USt-IdNr des Kunden, Sprache/Land DE (Platzhalter, Testdaten).
- Nur über Testaktion in `an_helper` erreichbar (kein regulärer Aufrufer im Repository).
- Quelle: lib/billing/Billit.php; controllers/an_helper.php:3773.

### F-BIL-154 KSeF-API-Client `KsefApiClient` (lib/billing/ksfe.php)
- Polnisches E-Rechnungssystem: Sitzungen (`GET/DELETE /api/v2/auth/sessions`), Rechnung abrufen nach KSeF-Nr (XML), interaktive Session öffnen/schließen/Status/UPO, Rechnung verschlüsselt senden (SHA-256, AES-256-CBC). Unfertig: nutzt nicht initialisierte Property `$this->headers`, Session-Token-Funktion nicht implementiert. Kein Aufrufer.
- Quelle: lib/billing/ksfe.php.

## 2.11 Querschnitt

### F-BIL-155 Journalnummern `getAndLockJournalNumberRecord`
- `c_number FIELD 'journalno'`: `NNUMBER` = Journalblatt (Teil von `JOURNAL`/`JOURNALNO`), `NNUMBER2` = laufende Belegnummer im Journal (`JOURNALPNO`, +1 je Rechnung/Storno), `ANUMBER` = Journalkennung (`JOURNAL`, 2 Zeichen relevant). Sperre auf `c_number` (bis zu ~20 Versuche); fehlt Sperre -> Abrechnung scheitert. Wert wird erst bei Commit persistiert (zusammen mit POS-Zähler).
- Quelle: models/mod_bill.php:1364, 2097.

### F-BIL-156 Fehlerbehandlung, Meldungen, Alarme, Cron
- Meldungen: `msgbox02` Reservierung gesperrt, `msgbox14` Betrag geändert, `msgbox15` allgemeiner Fehler, `msgbox29` Kasse zu, `msgbox38` Fremdwährung Kassenstorno, `msgbox41` bereits storniert/nicht erlaubt, `msgbox411` TRANSACT 35, `msgbox413` Kasse ohne Fiskal nur Anzahlung, `msgbox952` ohne Betrag, `msgbox960` kein Stornorecht.
- Fehlerantworten sind uneinheitlich (`MSGBOX`, `errors`, `fieldErrors`, `['']`).
- Alarm: `ProductionAlertMailService::sendMailToAlexSteinhoff` bei DB-Rollback, Commit-Fehler, fehlgeschlagener Gutschein-Rückbuchung (Empfänger fest codiert im Service).
- Logs: `logs/void.log`, `logs/locknotexist.log` (Rechnungsnummer-Sperre fehlte), `logs/signerror.log`, `logs/fiscal-failed.txt`, `logs/billit.log` (enthält Tokens), `logs/eet-resend.log`.
- Cron `CronMiscController::reportJournalIncompletenessAction`: prüft `checkSumsCompleteness` (r_jour01-Logik, Journalsummen) und mailt Bericht an festen Empfänger; `resendOpenEetSalesAction` (nächtlich, extern geplant, ohne Parameter): Wiederversand unbestätigter EET-Verkäufe aller Firmen mit `SIGCREATE=3`.
- Quelle: models/mod_bill.php:1775-1800, 2048-2096; controllers/CronMiscController.php:55, 1600.

### F-BIL-157 UI-Controller `BillingController` (Actions)
- `getOptionalConfirmationMessageBoxCode`, `checkInvoiceFields`, `billCheck`, `needsVoidInfo`, `bill`, `continueAfterCardTransaction`. `initController` verlangt `form` (POST), setzt Org/Firma wechselbar. `bill` speichert gewählte `JNUMBER` in der Session unter `ORG-FIRM-IDENT` (Quickfix, damit die Auswahl nach dem Abrechnen nicht springt); unerwartete Throwables werden als MSGBOX-JSON zurückgegeben. `loadReservation`: Modus `cash` oder `edit`; bei Kassenstorno wird der Reservierungspool geleert, um den echten `JSTATE` zu sehen.
- Quelle: controllers/BillingController.php.

### F-BIL-158 Rechnungsaufbau Hilfsfunktionen (kleine Funktionen)
- `getAddress2` (F-BIL-112), `getCardAmount` (Cent + 3-stellige Währung aus `CURRENCY`), `getVoucherTransactionReferenceNumber` (`Firma/Reg(int)/POS-Rechnungsnr`; Kasse: Reg 0), `getJournalRows/getJournalRowsAll` (nur Positionen bzw. alle Zeilen der Rechnung), `preserve/restore/restoreFields` (Serialisierung des Abrechnungszustands), `getOrg/getFirm/getIdent`, `getTseErrorMessageBoxResponse`, `getVoucherErrorMessageBoxResponse` (Label-Code-Mapping), `sendAlertMail`, `logUnnoticedVoucherReversalFailure`, `readPosCNumberRecord`, `checkInvoiceNumberLockAndLogIfMissing` (nur Diagnose).
- Quelle: models/mod_bill.php (verteilt).

# (3) Daten

## Tabellen / Spalten (Altname -> Bedeutung)
**s_jhead** (Rechnungskopf; Key ORG, FIRM, IDENT, JNUMBER): `JNUMBER` Rechnungsindex in der Reservierung (Kasse: negativ bei Storno), `JMATCH` Matchcode/Bezeichnung ('*n' bei Neuanlage/Storno, 'start/monat/schluss' Österreich, Datum bei Gästekonto-Lauf), `JSTATE` (s. o.), `JINVNO`, `JPOSNO`, `JDAYNO` (POS-Tag+Seq), `JINV_DATE` (UTC), `JOURNAL/JOURNALNO/JOURNALPNO`, `AMOUNT/EAMOUNT` (Rechnungs-/Hauswährung, brutto), `CURRENCY/ECURRENCY`, `JPTYPE1-4` + `JPAMOUNT1-4` + `JPDETAILS1-3` (Zahlungsart Artikelcode / Betrag / Detail z. B. Gutschein), `JGROSS1-4/JTAX1-4/ETAXA1-4` (Steuerspalten), `JVPOSNO/JVINVNO/JVINV_DATE` (Verweis Original bzw. Storno), `VOIDREASON/VOIDMETHOD`, `VOID` (F/P/blank), `FACTURA` (Formularkreis), `MESSAGE/SIGNATURE` (Fiskal), `DOCNUM/SUPPLI` (IT/PL Drucker), `TRANSACT` ('05' Reservierung, '10' Kasse, '35' Sonderstatus), `GUEST` (Rechnungsempfänger), `GUESTCODE/NATION2` (Statistik), `ROOM`, `REG`, `JADDRESS/JADDRESS2`, `BOARDTYPE`, `ST_DISCOUNT`, `RUSER04/05`, `USER02`, `USER`, `CDATE` (Abrechnungszeit; '0000-00-00' bei Storno-Beleg), `WDATE`.
**s_journal** (Positionen): `JTYPE` ('', P, S, D), `JBUILDER`, `JSUBTYPE` ('1' Übernachtung, '2' sonstige Leistung, '3' Paket), `ARTICLE/ARTD1`, `JQUANTITY`, `PRICEA/AMOUNT` (Brutto, Rechnungswährung), `EPRICEA/EAMOUNT/ETAXA/EROUND` (Hauswährung), `JDISCOUNT`, `JTAX`, `VAT`, `ACCOUNT_J` (Erlöskonto/Zahlkonto), `JBEN_DATE` (Buchungs-/Periodendatum), `JREAL_DATE` (tatsächliches Leistungsdatum bei Rückdatierung), `JSWITCHCD`, `JBTEXT`, `ARRIVALS`, `OVERNIGHTS`, `MAINROW/ROOM/POSITION`, `PKEY`, `JRECNO`, plus Stempel wie Kopf.
**s_reser** (rechnungsrelevant): `JNUMBER` (letzte vergebene Rechnungsnr), `RECEIPT` (Rechnungsform), `PINAD/PINADC/PINADI` (Anzahlungssaldo, Währung, Token), `CREDITOPEN/CREDITC/CREDITDUE/CREDITDUEL` (offene Posten, Fälligkeit, Auto-Flag 'X'/'O'), `CHECKIO`, `GUEST_I/GUEST_R/GUEST_G/GUEST_RCO/GUEST_GCO` (Rechnungs-/Reservierungs-/Gruppengast), `ST_LETT_CU`, `MEMO`.
**s_firm**: `SIGCREATE`, `SPLITPER`, `SPLITDISC`, `INVNO_ST`, `ACCOUNT_P` (Anzahlung), `ACCOUNT_C` (offener Posten), `ACCOUNT_CA` (bar), `TERMD`, `TIMEZONE`, `ORGC/FIRMC` (Gastdatenbank-Firma).
**s_article** (Zahlungs-/Leistungsartikel): `ACCOUNT_J`, `VAT`, `PTYPE` (0 Standardzahlart, 5 offener Posten, 9 Anzahlung), `INP_PR`, `AR_ACCESS`, `AR_VOID`, `DISABLE`, `OVERNIGHTS`, `BALANCE`, `ST_INCL`, `ST_PAYMENT`, `AR01-10/Q01-10/PR01-10/DA01-10` (Paketzerlegung), `ARGR2/ARGR3`, `U_PAY`.
**c_number**: Zähler `pos-<POS>`, `journalno`, `gledger`, `iarchive` (Spalten NNUMBER, NNUMBER2..6, ANUMBER, SIGNATURE3..6, POOL/FORM/FIELD). **c_code**: `receipt`, `vat`, `austria`, `germany`/`germany1`, `italy`, `poland`, `czech`, `billitapi`, `letter2`, `letterinv`, `guarantee`, `ptype`, `ccinst*`. **c_genera**: `roundd`, `currency`, `aopenpos`, `jdayno`, `tseausfall`, `gledger`-Default, `articlepay`, `voidreason`, `voidr2`, `autovoid`. **s_cc** (Kartentransaktionen), Voucher-Transaktionstabelle (Repository), **r_invoice** (s. F-BIL-140), `s_reser_pr` (Leistungsplan/Preisliste je Reservierung), `s_reser_rb`, `s_dates`.

## Status-/Code-Werte
JSTATE: ''/2/3/9. TRANSACT: 05, 10, 35 (Bedeutung 35 ungeklärt). VOID: F/P/' '. FACTURA-Pos.1: 1..6. SIGCREATE 1..8. JTYPE ''/P/S/D. JSUBTYPE 1/2/3. JINVNO >= 50.000.000 = Zahlungsbeleg ohne Fiskalpflicht. `CREDITDUEL` 'X' Fälligkeit automatisch, 'O' offen/Auto-Billing. Gutschein-Detail `<code>|active`. Art. `*reader`, `*reader2`, `*reader3`, `*auth` als `ACCOUNT_J`-Platzhalter. Preis-Codes 999999.xx (Rest) und 999000.01-999099.99 (Prozent). Q=9999/9000 Spezialmengen.

## Auffälligkeiten
- Beträge in `s_jhead/s_journal` als DECIMAL, aber Rechnungslogik rechnet mit PHP-Floats und `==`-Vergleichen auf ''/0 (PHP-8-Risiko: `'' == 0` false).
- Datumsfelder `'0000-00-00'` statt NULL; viele char-Felder mit Blank-Padding (`JMATCH`, `ARTICLE`, `JPOSNO` char 3).
- Kopf trägt feste 4 Zahlungsspalten und 4 Steuerspalten (Obergrenzen!); Steuersatz 99.99 als "leer"-Sentinel.
- Zahlung und Leistung teilen sich `s_journal` (JTYPE), Zeilen-Stempel werden redundant in jede Zeile kopiert (JOURNAL, JINVNO, JPOSNO, JINV_DATE ...).
- `EAMOUNT` (Hauswährung) ist Quelle für Steuer, `AMOUNT` (Belegwährung) für Anzeige; Fremdwährungsrechnung hat Rundungsrest in `EROUND`.
- Mehrere Zeitbezüge: `JINV_DATE` UTC, `JBEN_DATE` lokales Datum, Sperrdatum `gledger` ohne Zeitzone.
- Fiskal-Zähler (`SIGNATURE3-6`) in `c_number` missbraucht.

# (4) Schnittstellen / Jobs
- Kartenzahlung: Terminal (lokal), Datatrans, Stripe (`CardTransactionService`, `s_cc`), asynchroner Rücksprung über Session-Store.
- Gutscheine: `VoucherService` (externe Gutscheinsysteme).
- Fiskal: DE TSE (Cloud-TSE oder lokale TSE per TCP), AT RKSV-Signaturdienst (HTTP, Chilkat), IT/PL Fiskaldrucker, HU szamlazz.hu, CZ EET (SOAP), ES TicketBAI/Verifactu, PT lokal SHA1.
- E-Rechnung: ZUGFeRD (lokal, `XRechnung`), Billit/Peppol (REST, OAuth2), KSeF (unfertig).
- Report-Server (`ReportRenderer`) für PDF; AWS-Rechnungsarchiv (`iarchive`).
- Kassen-/Gastro-Anbindung: `api::recordPosSale`, Gastrofix, Vectron, Hotapi (Gastronovi) -> `DiningChargeProcessor`.
- Cron/Jobs: `reportJournalIncompleteness` (Journalsummen), `resendOpenEetSales` (nächtlich extern), `iarchive` (Archivlauf), kein interner Cron für Auto-Billing (`rq_autobill` in api ist leere Hülle; `autoBill/billPrepaid/bookPrepayment/billTimePeriod` haben im Repository keinen internen Aufrufer - vermutlich von externem Code/Portal über andere Wege).
- Interne Mails: Rechnungsversand (`a_mails`), Alarm-Mails bei Abrechnungsfehlern.

# (5) Schwächen / Fehler im Altsystem
1. **Fachlogik im Gott-Objekt**: `CBill` 3865 Zeilen mit Fiskal-Länderzweigen, Kartenlogik, Gutscheinen, Zählern, Stempeln; stark an In-Memory-Reservierung und Session gekoppelt (`resUndo`, `PreservedBilling` in Session).
2. **Nicht atomar**: Externe Effekte (Kartenbuchung, TSE/RKSV-Signatur, Fiskaldrucker, Gutschein) vor dem DB-Commit; Zählerlocks, Rollback nur für Gutscheine; Nummern können "verbrannt" werden; POS-Zählerrecord wird bei späterem Fehler nicht zurückgesetzt (Testdoku).
3. **Nummernvergabe über Sperre + c_number-Read-Modify-Write** (Dialog-Lock, kein DB-Sequenz/Unique-Constraint); Lock zählt als "eigen", wenn DIALOGID passt (egal User); STATNO-Generator in `r_invoice` ohne Mandantenfilter (`MAX(STATNO+0)`).
4. **Rundung**: Mischung `round()`-Modi (`HALF_DOWN` nur bei ETAXA), Float-Vergleiche, Ausgleichslogik mit Spaltenindizes 1-5, `w_journal`/`s_journal` doppelt implementiert; Net-Tax rechnet auf Brutto-PRICEA; Obergrenze 4 Steuersätze, 4 Zahlungen.
5. **Sicherheit**: `eval()` auf DB-Feld `TERMD`; SQL per String-Konkatenation (Billit MEMO-Update, Italien-Originalsuche `voidInfo['posd']` ungeprüft in SQL, `getKeysOfReservationsAffectedByNewCuttoff` mit Eingaben); Klartext-Secrets in `c_code` und in `logs/billit.log` (Bearer, Client-Secret); Alarm-Mail-Empfänger und Support-Mails fest im Code; hartcodierte Org-Sonderfälle (`A&O`, `LHA`, `DJH`, Kunden-Kürzel in Cron); Fiskal-Master-Key laut Testdoku im Code.
6. **Fehlerformat uneinheitlich** (MSGBOX / errors / fieldErrors / leeres Array bei Kartenabbruch); Texte nur über c_label-IDs; mehrere Notices bei fehlender Konfiguration (c_check-Zeile fehlt -> undefined index).
7. **GoBD/Storno-Lücken**: Storno kopiert `TRANSACT` vom Original, setzt JMATCH/JVINVNO teils unterschiedlich zwischen Reservierung und Kasse; Gutschrift (neuer negativer Beleg) kann ohne Pflichtgrund erzeugt werden (`voidr2` greift nicht); Zeitzonenfehler bei "Tag nach gledger" ändert Buchungsperiode; Rückdatierung wird still auf gledger+1 verschoben.
8. **Datumsverhalten**: `gmdate(strtotime(...))`, UTC `JINV_DATE` vs. lokale Tage; POS-Tag mit `date()` statt Firmenzeitzone; Sequenzüberlauf nach 99 beim Wiedereröffnen.
9. **Duplikation**: Kasse/Reservierung nahezu identische Pfade; Storno-Preflight dreimal kopiert (reser, cash, Fiskal-Checks); Fiskal-Zweige in `completeInvoice` und `fiscalVoid` je Land kopiert; Dining-Charge-Code doppelt (Hotapi vs. Gastrofix).
10. **Billit/KSeF**: Testdaten-Festwerte (BuyerReference, USt-IdNr, Sprache/Land), kein Timeout, nur HTTP 200 als Erfolg, `exit` in Bibliothekscode, fehlende Rabatt im Nettopreis; KSeF-Client unfertig; nur Testaktion ruft Billit.
11. **`autoBill`-Familie ohne sichtbaren Aufrufer**; `rq_autobill` leer.
12. **Dead code**: `'***'`-Fallbacks, Duplicate-Zweige (`if ($this->cash)` im Nicht-Kasse-Zweig), `invoiceWriteToPr` deprecated, `processOldPaymentRecords` Gästekonto-Zweig (`empty($articleg)`-Bedingung unlogisch).
13. **Statement (`r_invoice`)**: kein Bezug zu Rechnungsnummer/Beleg; Delete ohne Transaktion; Datumsfilter nur zwei Kombiwerte (10/20); Verknüpfung nur über Textliste `STATLIST` (kein FK).

# (6) Empfehlung Neubau
**Entities**: `Invoice` (Kopf, unveränderlich nach Finalisierung, Status draft/finalized/cancelled-by/credit-note), `InvoiceLine` (Typ: service|payment|tax_line|package_component, mit Netto/Steuer/Brutto in Minor Units), `InvoiceTaxLine` (n Steuersätze statt 4 Spalten), `InvoicePayment` (n Zahlungen, nicht 4 Spalten; Methode, Betrag, Referenz), `InvoiceNumberSequence` (pro Serie: Jahr/POS/Typ; DB-Sequenz oder Zeilensperre), `CreditNote` als eigener Beleg mit Verweis auf Original (statt Spiegel-Zeilen mit negierten Vorzeichen), `FiscalSignature` (pro Beleg, Land, Rohdaten), `Statement` (Sammelbeleg mit Verweisen `statement_invoice`), `VatRate` (Satz + gültig_ab + Land), `SurchargeRule` (City-Tax/Service: Basis, Prozent, Vorzeichen, Artikel, Periodenmodus), `PackageComponent` (Zerlegung), `PrepaymentLedger`, `ReceivableLedger` (offene Posten), `ExternalPaymentTransaction`.
**Services/Actions** (je eine Klasse): `BuildInvoiceDraft` (Folio aus Leistungen), `SplitInvoice`, `ApplySurcharges`, `ComputeTaxes` (Rundung deterministisch: pro Position oder pro Satz, einmalig festlegen, BCMath/Integer-Cent), `ValidateInvoice` (Regelkatalog statt Länder-ifs), `FinalizeInvoice` (Transaktion: Nummer vergeben -> Fiskalsignatur über `FiscalDriver`-Interface -> Persistenz -> Domain Events; Karten-/Gutscheinvorgänge als Saga mit Kompensation / "authorize then capture"), `CancelInvoice` (erzeugt Gutschrift, nie Update des Originals außer Statusverweis), `AutoBill`, `BillPrepaid`, `BookPrepayment`, `BillTimePeriod`, `PostDiningCharge`, `RunGuestLedgerCutoff`, `RenderInvoicePdf`, `SendInvoiceMail`, `ExportEInvoice` (ZUGFeRD/XRechnung/Peppol als Adapter).
**Fiskaltreiber**: Interface + Implementierungen DE-TSE, AT-RKSV, IT, PL, HU, CZ, ES, PT; pro Kunde aktivierbar; Priorität laut Kundenland (Fachfrage).
**Weglassen/Zusammenfassen**: Kasse/Reservierung zu einem Pfad mit `source`; `w_journal`/`s_journal`-Doppelung; Net-Tax-Mechanismus als `SurchargeRule`; `rq_autobill`-Hülle; KSeF-Altcode (neu auf Basis der aktuellen KSeF-API); Billit-Festwerte; `eval` für Zahlungsziel (stattdessen strukturierte Regeln: "Abreise + N Tage"/"heute + N Tage"/Monatsende).
**Roadmap-Zuordnung** (11 Phasen siehe `/home/pi/pms/.planning/ROADMAP.md`; genaue Nummern beim Zusammenführen abgleichen): Kern Folio/Rechnung/Zahlung/Storno/Steuer = Billing-Phase; Fiskaltreiber und E-Rechnung = eigene Compliance-Phase (nach Kern, länderweise nach Bedarf); Kartenzahlung/Gutscheine = Payment-Integrationen; Auto-Billing/Prepayment/Zeitraum/Dining = Automatisierung nach Kern; Gästekonto-Lauf = Tagesabschluss/Night-Audit-Phase; Mailversand/PDF/Archiv = Dokumente-Phase; `r_invoice` = Sammelrechnung im Billing (als echte Entity).

# (7) Offene Fragen an Alex
1. Welche Länder/Fiskalverfahren sind aktuell **produktiv** im Einsatz (DE-TSE, AT, IT, PL, HU, CZ, ES, PT)? Muss der Neubau alle liefern oder phasenweise nur DE (+AT/CH)?
2. Ist **PRICEA brutto** bindend (MwSt herausrechnen) oder soll der Neubau Netto-Preise/Zuschläge unterstützen? Net-Tax-Zuschläge (City-Tax): auf Brutto oder Netto der Basis gerechnet? Welche Kunden nutzen sie (Prozent/je Nacht pauschal)?
3. Rundungsregel verbindlich: pro Zeile, pro Steuersatz (aktuell Ausgleich auf erster Zeile je Satz) oder pro Beleg? Mehr als 4 Steuersätze/Zahlungen je Rechnung nötig?
4. **Sammelrechnung/Statement**: Ist `r_invoice` wirklich nur eine Druckzusammenstellung (ohne eigene Nummer, ohne Zahlung)? Brauchen Gruppen-/Firmenrechnungen eine echte Sammelrechnung mit eigener Nummer und Zahlungszuordnung? Wo wird sie gedruckt (Report-Namen `R_INVOICE*`)?
3b. Was bedeutet `TRANSACT='35'` (Storno verboten)?
5. Soll eine Gutschrift ein eigener Belegtyp mit Pflicht-Stornogrund sein (GoBD)? Darf eine Rechnung teilgutgeschrieben werden (aktuell nur Voll-Storno plus Neuerstellung)?
6. `FACTURA`-Formularkreise (1-6) und `INVNO_ST` (Zahlungsbelege ab 50 Mio): beibehalten, oder pro Serie (Rechnung, Gutschrift, Zahlungsbeleg, Kasse) neu ordnen? Wie sollen Altnummern/Jahreswechsel abgebildet werden (kein Jahresreset im Altcode)?
7. Wird `autoBill`, `billPrepaid`, `bookPrepayment`, `billTimePeriod` von einem externen System (Buchungsportal, Stripe-Webhook, Langzeit-Mieter) aufgerufen? Welchem Prozess gehören diese Funktionen?
8. Gästekonto-Lauf / Cutoff: ist das der Nachtabschluss? Soll der Neubau stattdessen einen echten Night-Audit mit Stichtagsperre bekommen? Bedeutung `autovoid`?
9. Billit/Peppol: produktiv oder Experiment? XRechnung/ZUGFeRD: für welche Kunden Pflicht (öffentliche Auftraggeber, Leitweg-ID)? KSeF-Anbindung gewünscht?
10. Welche Kunden-Sonderlogik (`A&O` Debitorennummer/ACCOUNTN, `LHA` nächster Freitag, DJH Zimmersplit `Q=9000`, SJH Gutscheinreferenz) soll in den Neubau, und wie konfigurierbar?
11. Zahlungsziel `TERMD` als PHP-Formel: welche Formeln existieren real? (Lässt sich durch Regeln ersetzen.)
12. Kartenzahlung bei Rechnung mit mehreren Zahlungsarten (Karte + bar) - erlaubt; mehrere Karten verboten: bleibt das so?
13. DATEV/Debitoren: Gast-Debitornummer (USER09, `setGuestDebitorNr` im Cron) gehört zu Buchhaltung - Übergabepunkt zu Teil A klären (Rechnungsabschluss -> Buchungssätze).

# Nicht im Detail analysiert
- `controllers/a_reports.php` (Archivlauf `iarchive`, Report-Konfiguration, Zeilen 1190-1330 nur angelesen), Report-Vorlagen `R_INVOICE*` (in Migrationen/`custom/*.json`, Stimulsoft-Code), Migrationen `r_invoice_*`, `custom/assd20240803_standard_reports_letters.json`.
- `controllers/a_mails.php` (nur Rechnungsteile gelesen; Anhangsrendering, Versand, OAuth-Absender), `m_letter.php`.
- `models/mod_reservation.php` (Positionseingabe `addBillingsDgridRow`, `setPricea`, `children()`, `refreshTotal`, `CJournal`), `models/mod_f_rb.php` (Preisermittlung, `invoiceSplitPrice/Eprice`, Rest von `invoiceSplit` ab Zeile 4900), `Cf_rb::dates`.
- Fiskalmodule `FISCAL`, `FiscalIt`, `FiscalPl`, `FiscalHu`, `FiscalCz`, `FiscalCz2`, `FISCALES`, `TseCloud`, `CChilkat` (nur Aufrufstellen).
- `CardTransactionService`, `VoucherService`, `CardTransactionStore`, `s_cc`-Modell.
- `lib/accounting/*` (XRechnung, InvoiceNumberHelper: Teil A), `s_eod.php`, `a_journal.php`, `mod_journal.php`.
- `controllers/api.php` (recordPosSale nur Ablauf, Authentifizierung nicht geprüft), `an_helper.php` Billit-Testaktion, `an_helper` weitere Rechnungsfunktionen.
- `lib/gastrofix/*`, `lib/vectron/*`, `lib/hotapi/*` (nur Aufrufstellen von `DiningChargeProcessor`).
- Tests `tests/models/mod_bill/*`, `tests/controllers/r_invoice/*` (nur über die Doku `docs/test-coverage/cbill.md`, `billit.md` ausgewertet).
