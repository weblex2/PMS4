# Teildokument A – Bereich 03 Abrechnung / Buchhaltung (Kürzel BIL)

Status: Teil 1 (Abschnitt 2a: Buchungsmaske s_acc + Journal/POS/Gledger) geschrieben; weitere Abschnitte folgen unten.
Quellen: nur gelesen, nichts ausgeführt. Keine Kundendaten/Zugangsdaten übernommen.
Konvention Quelle: `datei:zeile` relativ zu `/home/pi/pms-legacy`. "CONTROL[n]" = 0-basierter Offset im festbreiten c_code.CONTROL-String.

## 1. Überblick

Die Buchhaltung des Alt-PMS ist ein Doppel-Journal auf den Tabellen `s_jhead` (Kopf je Beleg) und `s_journal` (Positionen) plus Kontenplan und Buchungsarten, die als Codes in `c_code` (FIELD `account`, `atransact`) mit festbreiten CONTROL-Strings liegen. Es gibt drei Wege, Journalzeilen zu erzeugen: (a) die manuelle Buchungsmaske `s_acc` (Buchungsart + Konto1/Konto2 + Betrag, optional *SPLIT), (b) die Rechnungs-/Kassenlogik (CBill, außerhalb dieses Bereichs), (c) die neuere, saubere Bibliothek `lib/accounting/*` (Zahlungen/Anzahlungen). Darauf setzen Journalabschluss (a_journal: neue Journalnummer + Saldovortrag), Schichtende (a_jpos), Gästekonto-Cutoff (s_gledger), Konten-Saldoübersicht (a_accstock), der DATEV-Export (EXTF-CSV + optional DATEV-API/Rückimport) und die E-Rechnung (XRechnung/ZUGFeRD) auf.

Beteiligte Dateien:
- Controller: `controllers/s_acc.php` (2523 Z.), `s_journal.php` (809), `a_journal.php` (611), `a_jpos.php` (284), `s_gledger.php` (439), `a_accstock.php` (123); `controllers/m_auto.php` ist KEINE Buchungsautomatik (siehe F-BIL-086).
- Models: `models/mod_journal.php` (CJournal, Rechnungspositions-Grid in Reservierung/Kasse), `models/mod_auto_entry.php` (AutoEntry = Dokumentanlage), `models/mod_assd.php` (readNumber, exchange, getAccstockData, readAccount), `models/mod_f_rb.php:8304` (getJtax).
- Lib: `lib/accounting/*` (Account, AccountLoader, FirmAccountingSettings, InvoiceNumberHelper, JournalNumberHelper, JournalEntry/-Builder/-Writer, JournalHead, JournalRecord, PrepaymentProcessor, TransactionType/-Loader, VatRateProvider, AccountingServiceProvider, XRechnung), `lib/export/datev/{datevExport,DatevAPI}.php`.
- Weitere Export-Varianten (gleiche Logik dupliziert): `lib/export/{sap,infoma,helios}/*` (nur grob), `lib/export/fairmas` (nicht Buchhaltung).
- Views: `views/{s_acc,s_journal,a_journal,a_jpos,s_gledger,a_accstock}` (Layout-/Masken-HTML, nicht im Detail gelesen).
- Doku: `docs/xrechnung_bt_mapping.md`, `datevFulda.txt` (alte Vorgängerversion des DATEV-Exports als Klasse `datev`, nicht mehr aktiv).
- Tabellen: `s_jhead`, `s_journal`, `s_accpa` (Buchungsvorlagen), `s_dta` (Zahlungsträger-Vormerkung, nur halb implementiert), `c_number` (Nummernkreise), `c_code`/`c_code_d` (Konten, Buchungsarten, Journalmonate, accexport-Konfig), `t_accountingexportlog` (DATEV-API-Log, Migration 20260127).

## 2. Funktionskatalog

Gemeinsame Rollen/Rechte-Hinweise: Die Controller erben `CPMSAjaxController`; Rechte kommen über Maskenzugriff (Menü/Form-Berechtigung, nicht in diesen Dateien) und einzelne User-Flags: `U_VOID` (Storno erlaubt), `U_POSSAFE` (Tresor/POS wechseln, a_jpos), `canUserSwitchPos()`. Eine eigene Rollenprüfung innerhalb der Aktionen fehlt fast überall (siehe Abschnitt 5).

### 2a. Manuelle Buchungsmaske (s_acc)

**F-BIL-001 Buchungsmaske öffnen (s_acc view)**
- Zweck: Buchhalter erfasst Buchungen (Einnahmen, Ausgaben, Umbuchungen, Anzahlungen, Forderungen) zwischen zwei Konten.
- Rechte: Maskenberechtigung `s_acc`; Org/Firm wechselbar (`setOrgFirmChangable(true)`), `checkRFirmEnabled()`.
- Felder Seite 1: jben_date, jinvno (Bezug auf offenen Beleg), amount, creditdeb (anzeigend), jrefno, reg, suppli, pinad, pinad1, creditopen, jbtext, duedays, autopay, project, article, currency, posd, atransact, account1, account2, pattern, lastposd/lastamount/lastaccount1/2/lastreg/lastjbtext (letzte Buchung als Anzeige). Seite 2 (Split): amount1..9, total1..9, account11..19, vat01..09, gross (1=brutto,2=netto), discount, total, open. Seite 3: Offene-Posten-Grid (praktisch ungenutzt, `@todo not used`). Seite 4: Grid Forderungen/Anzahlungen.
- MwSt-Auswahl: Combobox `vat`, Satz = CONTROL[0..4]/100 (nur Anzeige).
- Quelle: controllers/s_acc.php:48-188.

**F-BIL-002 Haus/Firma wechseln**
- `changeOrgFirmAction` ruft `swapDatabase(org, firm, true)` (Mehrmandanten-DB-Wechsel pro Haus). Quelle: s_acc.php:36-46. Gleiches Muster in a_journal:114, a_accstock:gridAction.

**F-BIL-003 POS/Tresor-Auswahl (refreshPosD)**
- Ermittelt das Buchungs-POS: Benutzer-POS; `posd`-Code CONTROL[0..3] ist der zugeordnete Tresor/"safe". Ist Default `posacc`='Y' stehen POS und Tresor zur Wahl, sonst nur der Tresor (und `pos` wird auf Tresor gesetzt). Wechsel nur wenn mehr als eine Option und `canUserSwitchPos()`. Liefert zugleich die gefilterte Buchungsart-Liste.
- Quelle: s_acc.php:379-428.

**F-BIL-004 Buchungsart-Dropdown je POS (refreshAtransact)**
- Zeigt nur Buchungsarten, die nicht `DISABLE`/`DELETE`=Y sind und deren POS-Einschränkung (CONTROL[56..59], 3 Zeichen) leer ist oder Präfix des POS ist. Quelle: s_acc.php:430-468.

**F-BIL-005 Buchungsart-Steuerung (atransactAction) – Feldfreigabe per CONTROL**
- Zweck: Beim Wählen der Buchungsart werden Felder freigeschaltet und Vorbelegungen gesetzt. Kern der Konfigurierbarkeit des Alt-Systems.
- Layout atransact.CONTROL (Offset: Bedeutung):
  - [0] Y = Buchungsdatum (jben_date) editierbar (sonst leer; wenn leer vorgegeben -> lokales Datum der Firma, TIMEZONE)
  - [1] Y = jinvno (Bezugsbeleg) editierbar
  - [2] Y = Konto1 editierbar
  - [3] C = Betrag + "Count"-Button (Zählhilfe) ; Y = Betrag editierbar
  - [4] Y = Währung editierbar (sonst Hauswährung c_genera.currency)
  - [5] Y = Konto2 editierbar
  - [7] Y/A/D = Reg-Feld editierbar; A = Seite 4 zeigt Forderungen (Accounts receivable), D = Seite 4 zeigt Anzahlungen (Deposits)
  - [8] Y = jbtext editierbar
  - [20] Soll/Haben-Kennzeichen der Buchungsart: C = Credit, D = Debit
  - [30..37] Default Konto1 (8 Zeichen); [40..47] Default Konto2
  - [50] OPENSTATUS, der dem neuen Beleg gesetzt wird (z. B. O = offen)
  - [51] BLOCKNO-Flag: Y = jblockno = eigene Rechnungsnummer, sonst = eingegebene jinvno (Bezug)
  - [52] Y = MwSt-Berechnung (MwSt-Feld sichtbar)
  - [53] Y = Lieferant (suppli) editierbar
  - [54] Y = Projekt editierbar
  - [55] Y/P/C = Artikel editierbar
  - [56..58] POS-Einschränkung
  - [59] Zähler-Nr 3..6 = eigener Rechnungsnummernkreis (NNUMBER3..6) statt Standardzähler
- Zusatz: zeigt bei Konto = Anzahlungskonto (`s_firm.ACCOUNT_P`) `pinad` (Anzahlung) bzw. bei Forderungskonto (`ACCOUNT_C`) `creditopen` der Reservierung (`PINAD`/`PINADC`, `CREDITOPEN`/`CREDITC`).
- Konto-Flag opentrans: account.CONTROL[62]='Y' (offener-Posten-Konto).
- Sonderfälle: TODO-Kommentare für fehlende Fälle (z. B. corg="SOK"); Auto-Complete-Listen seit 17/05/2024.
- Quelle: s_acc.php:493-734.

**F-BIL-006 Konto1-/Konto2-Auswahllisten (fillAccount1/2)**
- Konto1-Liste: Konten, die nicht gelöscht/deaktiviert sind und deren account.CONTROL[0..33] das Buchungsart-Kürzel (erste 2 Zeichen) enthält ("Konto erlaubt für Buchungsart"). Ist Feld gesperrt, nur das Default-Konto. Sortierung: Default Konto-Nummer (ksort) oder bei c_genera `ac_order`=2 natürlich, case-insensitive, Konten mit `*` zuerst.
- Konto2-Liste: Konten mit account.CONTROL[33]='Y' (in Gegenkonto-Liste) oder deren CONTROL[63..77] (15 Zeichen, Liste von Buchungsarten) die Buchungsart enthält. (Ein früherer Frühausstieg wurde bewusst entfernt, Ticket #8197.)
- Quelle: s_acc.php:2331-2439.

**F-BIL-007 Kontosaldo-Anzeige im Dialog (getAccountAmount/getCreditOrDebit)**
- Zeigt je Konto den aktuellen Saldo im laufenden Journal inkl. der Wirkung der gerade erfassten Buchung. Saldo = readAccount(journal, journalno, Konto) (+ Gegenkonto CONTROL[35..42] "Kontopartner", falls gesetzt). Neuer Betrag wird per `exchange()` in Hauswährung umgerechnet. Vorzeichenlogik: creditdeb='D': Konto1 `+`, Konto2 `-`; sonst umgekehrt. Realkonten (CONTROL[34]='R') werden immer als D angezeigt; sonst negativer Saldo wird als C mit Betrag |x| gezeigt.
- Quelle: s_acc.php:736-955 (862-955), AJAX `getAccountAmountAction`.

**F-BIL-008 Konto-Defaults bei Kontowahl (getAccountAmountAction)**
- Konto1: MwSt-Vorbelegung = account.CONTROL[78..79]; MwSt-Feld gesperrt wenn CONTROL[80]='N'.
- Konto2: jrefno editierbar wenn CONTROL[46]='Y'; duedays/autopay editierbar wenn CONTROL[81]='Y'.
- Quelle: s_acc.php:736-789.

**F-BIL-009 Split-Zeile: MwSt-Default (getAccountSplit)**
- Pro Split-Zeile (account11..19) gleiche MwSt-Default-/Sperrlogik wie Konto1. Quelle: s_acc.php:791-815.

**F-BIL-010 Offener-Posten-Betrag (getOpenAmount)**
- Zu einer Beleg-/Blocknummer (jinvno -> `s_jhead.JBLOCKNO`) im POS: nur wenn `OPENSTATUS`='O' und `JSTATE`='2' (abgerechnet). Credit (C) nur wenn `JPAMOUNT1`<0 -> Betrag = -JPAMOUNT1; Debit (D) nur wenn `JPAMOUNT1`>0. Währung des Belegs, sonst '*NO'/0.00.
- Quelle: s_acc.php:818-849.

**F-BIL-011 Buchungsvorlagen anzeigen (getPatterns)**
- Liste der `s_accpa` je Org/Firm als JBTEXT + Betrag. Quelle: s_acc.php:470-491.

**F-BIL-012 Vorlage laden (setDataAction)**
- Lädt s_accpa-Zeile (alle Felder außer JBEN_DATE). Ist jrefno bereits gefüllt, wird JREFNO der Vorlage nicht überschrieben. Bei nicht gefundener Vorlage wird `echo false` ausgegeben und danach trotzdem weiterverarbeitet (Bug). Quelle: s_acc.php:957-979.

**F-BIL-013 Vorlage speichern (patternAction)**
- Pflicht: jbtext (msgbox53). Dublette (Org,Firm,JBTEXT) -> Rückfrage msgbox54 (Überschreiben läuft über modPattern). Entfernt Anzeigefelder (pattern, posd, popup014, total1..9, open, total, hideZero, pinad, pinad1, creditopen, d_currency). Insert in Transaktion. Quelle: s_acc.php:981-1030.

**F-BIL-014 Vorlage ändern (modPattern)** – Update per Schlüssel (ORG,FIRM,JBTEXT). Quelle: s_acc.php:1032-1071.
**F-BIL-015 Vorlage löschen (deletePattern)** – Delete per Schlüssel. Quelle: s_acc.php:1073-1102.
- Vorlagen-Felder (s_accpa): ATRANSACT, JBEN_DATE, JINVNO, ACCOUNT1/2, AMOUNT, CURRENCY, CREDITDEB, JREFNO, REG, IDENT, JBTEXT, ARTICLE, PROJECT, SUPPLI, VAT, AUTOPAY, DUEDAYS, GROSS, AMOUNT1..9, ACCOUNT11..19, VAT01..09, DISCOUNT, JPOSNO. Primärschlüssel (ORG,FIRM,JBTEXT) – Vorlage ist pro Haus, nicht pro Benutzer.

**F-BIL-016 Seite 4: Forderungen/Anzahlungen (page4Grid)**
- Modus `A` (Forderungen): alle Reservierungen mit `CREDITOPEN` != '' (optional Gast = customer, linksbündig mit Leerzeichen auf 10 aufgefüllt); Spalten: Fälligkeit (CREDITDUE), Gastname (NAME1, sonst NAME2), Abreise, offener Betrag (CREDITOPEN), Match1-3, Reg.
- Modus `D` (Anzahlungen offen, "Deposits detailed"): Reservierungen mit Anreise >= heute-5 Tage, REGCODE-Stelle 1 = '2' (echte Reservierung), und PINAD1+PINAD2+PINAD3 > PINAD. Es werden bis zu drei Raten einzeln ausgewiesen (#1,#2,#3, Fälligkeit PINAD1D/2D/3D): Rate1 offen = PINAD1-PINAD (wenn PINAD1>PINAD); Rate2 offen = (PINAD1+PINAD2-PINAD) - max(PINAD1-PINAD,0); Rate3 = (Summe-PINAD) - max(Rate2-Anteil,0). (Formel Z. 289-317.)
- Sortierung per `order` (GUEST_I, NAME2, MATCH1, MATCH2, REG2, DEPARTURE, EAMOUNT; Standard Fälligkeit, dann Gast) via array_multisort.
- Quelle: s_acc.php:210-377, 2449-2522.

**F-BIL-017 Seite 3 Offene-Posten-Grid (page3Grid_grid)** – leere Hülle `@todo not used`. Quelle: s_acc.php:193-208. Im Neubau streichen.

**F-BIL-018 Reg-Validierung (validateReg)**
- Reg-Eingabe: führendes `#` oder Länge >= 10 = Suche nach MATCH2 (Referenz), sonst nach REG (linksbündig mit Leerzeichen auf 10 aufgefüllt). Treffer: setzt jbtext = MATCH1 (+ MATCH2-Text), liefert pinad, pinad1 (= PINAD1+2+3), creditopen, ident. Kein Treffer: Reg normalisiert, jbtext geleert. Quelle: s_acc.php:2211-2269.

**F-BIL-019 Lieferanten-Validierung (validateSuppli)**
- Lieferant (SUPPLI, 8 Zeichen, erst mit Leerzeichen-Padding, dann ohne) -> jbtext=NAME1, autopay, duedays (0 -> leer), jbtext1. Quelle: s_acc.php:2275-2322.

**F-BIL-020 Buchung auslösen mit Bestätigung (bookAction)**
- Ohne Haus (`firm` leer) -> leeres JSON. Bestätigungsdialog msgbox31 vor jeder Buchung, außer Default `bookall`='Y' und `noConf` (Bestätigung nur für die erste Buchung bei "alle buchen"). Dann `check()`. Quelle: s_acc.php:1108-1143.

**F-BIL-021 Prüfungen vor dem Buchen (check)**
- posd gültig; je nach aktivem Feld (cStatus): atransact gültig; jben_date gültig UND muss **nach** dem Gästekonto-Cutoff (`c_number` field 'gledger', ANUMBER=YYYYMMDD) liegen (sonst jben_date2-Fehler); jinvno: bei !=0 muss Beleg (JOURNAL=aktuelles Journal, JPOSNO=posd, JBLOCKNO=jinvno) OPENSTATUS='O' und JSTATE='2' haben und das Vorzeichen JPAMOUNT1 zur Buchungsart passen (C verlangt JPAMOUNT1<=0, D >=0);
- Konto1: gültig und die Buchungsart (erste 2 Zeichen) in account.CONTROL[0..32]; Betrag numerisch; Währung; MwSt Pflicht wenn atransact.CONTROL[52]='Y' und Konto1.CONTROL[80]!='N' und Konto1 != '*SPLIT';
- Konto2: gültig; wenn aktiv: CONTROL[33]='Y' oder Buchungsart in CONTROL[63..77];
- jrefno; Reg (muss existieren und `s_reser.JNUMBER` < 9980, oder reine Zahl 1..2999 ohne Reservierung); Lieferant existiert; Projekt; Artikel: (bei atransact.CONTROL[55] gesetzt) darf kein Zahlartikel sein (ST_PAYMENT != Y), nicht disabled und muss `ST_INCL`=Y haben; Zahlartikel-Check "ptype": ST_PAYMENT=Y, nicht disabled, ACCOUNT_J == Firma.ACCOUNT_CA (Barkonto) und PTYPE != 4;
- jbtext, duedays; autopay=Y erfordert Lieferant mit (BANKCODE+ACCOUNT) oder (IBAN+NAME1) (autopay2). 
- Danach `checkSplit`, dann bei Reservierungsbezug `logic()`, dann `book()`.
- Quelle: s_acc.php:1150-1447.

**F-BIL-022 Split-Prüfung (checkSplit)**
- Bei Konto1='*SPLIT': je Zeile 1..9: Konto muss Buchungsart erlauben; Betrag (total_i) numerisch; ohne Konto muss Betrag fehlen (amount_im); Summe `total` muss gleich `amount` sein. Quelle: s_acc.php:1454-1493.

**F-BIL-023 Plausibilitäts-Rückfragen Anzahlung/Forderung (logic/logicAction)**
- Bei Reg-Bezug und Konto = Anzahlungskonto/Forderungskonto:
  - Fall 1 (Anzahlung eingezahlt, Konto1=ACCOUNT_P & C, oder Konto2=ACCOUNT_P & D) und `CREDITOPEN`!=0 -> msgbox34 ("Forderung offen?").
  - Fall 2 (Forderung bezahlt: ACCOUNT_C) und `CREDITOPEN`==0 -> msgbox35.
  - Fall 3 (Anzahlung zurück, ACCOUNT_P & D bzw. C) und `PINAD`==0 -> msgbox36.
  - REGCODE-Stelle 1 != '2' (keine Reservierung) -> msgbox55 mit Regcode-Text.
  - Nutzer bricht ab -> false.
- Auffälligkeit: Operator-Präzedenz bei `A && B || C && D && $confirmation == false` -> Bestätigungsflag wirkt nur auf den zweiten Zweig (Bug, Z. 1520/1529/1540).
- Quelle: s_acc.php:1503-1593.

**F-BIL-024 Buchen – Nummernvergabe & Sperren (book, Teil 1)**
- Journalzähler `c_number` field 'journalno' (ANUMBER[0..1]=Journal-Kürzel, NNUMBER=Journalnummer, NNUMBER2=laufende Journal-Positionsnummer `JOURNALPNO`): Sperre per `LockHelper` (getLock), neu lesen, NNUMBER2 += 1.
- POS-Zähler `pos-<pos>`: ANUMBER = YYYYMMDD + 2-stellige Schichtnummer (Pos 8-9) + Status-Zeichen an Pos 11 ('C' = Schicht geschlossen). Existiert der Zähler nicht, wird er mit gmdate('Ymd').'01' neu angelegt. Bei 'C': automatische Öffnung nur wenn Setting `aopenpos` (Default Y): ist Datum >= heute - jdayno*60 s -> Schichtnummer +1 (ANUMBER[6..9]); sonst neuer Tag mit `01`. Bei aopenpos!=Y -> Fehler "POS geschlossen" (msgbox29).
- Sperre auf `s_reser` (Reservierung) wenn Reg bekannt, sonst Fehler msgbox271 mit Benutzername des Sperrers.
- Quelle: s_acc.php:1601-1735.

**F-BIL-025 Belegnummer bestimmen (book, Teil 2)**
- `counter`=atransact.CONTROL[59]: '3'..'6' -> eigener Zähler NNUMBER3..6; sonst wenn `s_firm.INVNO_ST`='Y' -> NNUMBER2 + 50 000 000 (eigener Kreis für Buchungsbelege, Offset 50 Mio.); sonst NNUMBER (normale Rechnungsnummer des POS). jdayno1 = POS-ANUMBER.
- Hinweis: Dieselbe Logik ist dreimal implementiert (s_acc.php:1655-1695, s_journal.php:489-541, InvoiceNumberHelper.php:55-80, a_journal.php:462-470) mit leicht abweichenden Bedingungen.

**F-BIL-026 Reservierungsstände Forderung/Anzahlung fortschreiben (book, Teil 3)**
- Reservierung wird per `CReservation` im Edit-Modus geladen, `JNUMBER`+1 (neue Belegzeile je Reservierung).
- Zahlartikel: aus `s_article` (ACCOUNT_J in {Konto1,Konto2}, ST_PAYMENT=Y, PTYPE!=9): jptype1 (Zahlart des Gegenkontos; wenn Gegenkonto = Barkonto `ACCOUNT_CA` bevorzugt PTYPE=0 "Bar"), jptype2 (Zahlart von Konto1).
- Offene Forderung (`ACCOUNT_C`): CREDITOPEN += exchange(-amount) bzw. -= je Credit/Debit, Währung CREDITC beim ersten Mal = Buchungswährung.
- Anzahlung (`ACCOUNT_P`): PINAD ±= exchange(-amount) in PINADC.
- Vorzeichen: Konto1=C/Konto2=D oder umgekehrt; siehe 4 Zweige Z. 1763-1810.
- Quelle: s_acc.php:1733-1813.

**F-BIL-027 Belegkopf erzeugen (book, Teil 4: s_jhead)**
- Neue Reservierung ohne Reg: Dummy-IDENT = pos + journal + JOURNALPNO(12, links mit Leerzeichen) ; JNUMBER=1.
- Kopf: JSTATE='2' (abgerechnet), TRANSACT='35' (Buchung), JINV_DATE=jetzt UTC, JPTYPE1/2, JPAMOUNT1 = amount * (C? +1 : -1), JPAMOUNT2 = Gegenbetrag, AMOUNT=0, EAMOUNT=0, ECURRENCY=Hauswährung, JMATCH=Beschreibung der Buchungsart, JADDRESS2=jbtext, REG, GUEST (=GUEST_I der Reservierung), ATRANSACT, OPENSTATUS (CONTROL[50]), JBLOCKNO (CONTROL[51]=='Y' ? eigene Belegnr : eingegebene jinvno), SUPPLI, ARTICLE, PROJECT, DUEDAYS, AUTOPAY, JOURNAL/JOURNALNO/JOURNALPNO/JPOSNO/JDAYNO/JINVNO.
- Quelle: s_acc.php:1815-1863.

**F-BIL-028 Journalzeilen erzeugen (addJournal)**
- Zeile Konto1 (bei Konto1='*SPLIT': je Split-Zeile account11..19 mit Betrag total1..9), Zeile Konto2 (Gegenbuchung).
- JTYPE: 'P' wenn Konto ein Realkonto ist (account.CONTROL[34] nicht leer, z. B. 'R'), sonst ''. Faktor `mult`: Konto1: -1 wenn (C & P) oder (D & !P), sonst +1; Konto2 umgekehrt. AMOUNT = amount*mult; EAMOUNT = exchange(amount, Belegwährung -> Hauswährung)*mult.
- MwSt (nur wenn atransact.CONTROL[52]='Y', nur Konto1/Split): Satz `getJtax(jben_date oder Rechnungsdatum, vat)`; ETAXA = brutto/(100+JTAX)*JTAX (brutto = EAMOUNT*mult); bei Split mit `gross`=2 (netto): ETAXA = (total_i - amount_i)*mult.
- Felder: JBUILDER='1' (Quelle "System"), ACCOUNT_J (Zeilenkonto), ACCOUNT_C (Gegenkonto), ARTD1 = Kontobezeichnung, JBTEXT, JREFNO, VAT, JTAX, EOPEN (nur Konto2-Zeile und Konto2-Flag opentrans='Y': = EAMOUNT*mult, sonst 0 -> offener Posten), JBEN_DATE.
- Autopay: Konto2, opentrans=Y, Lieferant gefunden, Betrag>0 -> JREFNO = autopay-Wert (Kennzeichen für Zahlungslauf).
- Quelle: s_acc.php:2030-2158.

**F-BIL-029 Offenen Beleg ausgleichen (book, Teil 5)**
- Wurde ein Bezugsbeleg (jinvno != 0) angegeben und ist OPENSTATUS='O'/JSTATE='2': OPENSTATUS wird auf ' ' gesetzt (Beleg ausgeglichen), CDATE=jetzt. Quelle: s_acc.php:1914-1926. Es gibt keine Teilausgleiche (Betrag wird nicht gegen offenen Rest geprüft, nur Vorzeichen).

**F-BIL-030 Persistenz & Rückmeldung (book, Teil 6)**
- Transaktion (begin): `updateReserTable`, `updateJheadTable`, `updateJournalTable`, Zähler modRec (journalno, pos), danach commit. Bei Exception: rollback, aber `commit()` wird trotzdem danach aufgerufen und `$ok` bleibt ggf. true-Pfad inkonsistent (Z. 1899-1907).
- Antwort: neue Felder für "letzte Buchung" (lastposd = POS/Belegnr 8-stellig, lastamount, lastaccount1/2, lastreg, lastjbtext), Formular zurückgesetzt, `reportName` = `getAccountingReportName('s_acc', pos)` (Report-Variante `s_acc<POS><Lang>` / `s_acc<Lang>`), `reportData` (User, WDATE, JPOSNO, JINVNO, Reg, JDAYNO, JREFNO, JMATCH, JBTEXT + Zeilen mit AMOUNT!=0 des neuen Belegs). Locks werden freigegeben. Mit `$echo=false` (API-Aufruf) wird JSON zurückgegeben und `lastError` gesetzt.
- Quelle: s_acc.php:1876-2019, mod_assd.php:2443-2457.

**F-BIL-031 Zahlungsträger-Vormerkung createDta (s_dta)** – nicht verwendet (`@todo Not used`); würde bei Lieferant und Betrag >= 0 eine Zeile in s_dta (SEPA/DTA-Vormerkung: Fälligkeit = jben_date + duedays, IBAN/BIC/Konto, Verwendungszweck JBTEXT1..2) anlegen; DB-Teil nur als TODO. Quelle: s_acc.php:2160-2205. Der Neubau braucht SEPA-Zahlungslauf nur bei Bedarf (Alex fragen).

### 2b. Konten und Buchungsarten (Stammdaten, kein eigener Controller sichtbar)

**F-BIL-032 Kontenplan (c_code FIELD='account')**
- Anlage/Pflege liegt in allgemeiner Code-Pflege (nicht in diesen Dateien). Layout account.CONTROL:
  - [0..32] Liste der erlaubten Buchungsart-Kürzel (je 2 Zeichen, ohne Trenner; Prüfung per strpos)
  - [33] Y = in Gegenkonto-Liste
  - [34] Kontotyp: 'R' = Realkonto (Kasse/Bank/Forderung/Anzahlung; Zahlungsseite), leer = Sachkonto (Nominal)
  - [35..42] Kontopartner (z. B. Sammel-/Saldovortragskonto, bei Realkonten Pflicht für Saldovortrag)
  - [45] 'N' = nicht drucken/exportieren (z. B. Saldovortrag), sonst anzeigen
  - [46] Y = jrefno editierbar
  - [47..54] Skontokonto/Rabattkonto (für DATEV-Rabattrückführung)
  - [55..60] DATEV-Summengruppe `acgr` (E, A, ED, AD, EA, S, VF, *NO)
  - [62] Y = offener-Posten-Konto (opentrans)
  - [63..77] Liste Buchungsarten für Gegenkonto
  - [78..79] MwSt-Default; [80] N = MwSt gesperrt; [81] Y = Fälligkeit/Autopay freigegeben
  - [82..89] Export-Kontonummer (Mapping auf Fibu-Konto mit Platzhaltern *KS, *K, *L)
- Spezielle Konten: `*SPLIT` (Aufteilungsbuchung), `99999   ` (Saldovortrag-Gegenkonto), firmenspezifisch in `s_firm`: `ACCOUNT_P` (Anzahlung), `ACCOUNT_C` (Forderung/Kredit), `ACCOUNT_CA` (Bar); `FirmAccountingSettings` kapselt Credit/Prepayment/Cash-Konto.
- Quelle: Auswertung von s_acc.php (Offsets), a_accstock/mod_assd.php:2748, datevExport.php:248-683, AccountLoader.php:20-46.

**F-BIL-033 Buchungsarten (c_code FIELD='atransact')** – Layout siehe F-BIL-005. In der neuen Lib: `TransactionTypeLoader` liest CONTROL[20] (C/D), [30..37] Hauptkonto, [40..47] Gegenkonto, [52] MwSt-Flag; Default-Konto `*ACCOUNT` wenn leer; optional Zahlungsanbieter (c_code `payprov`, CONTROL[0..7]) überschreibt Gegenkonto. Quelle: lib/accounting/TransactionTypeLoader.php:20-60.

### 2c. Journal-Auswertung, Storno, Abschluss

**F-BIL-034 Konten-Saldoübersicht (a_accstock list/grid)**
- Zweck: Salden aller Realkonten (R, nicht 'N' in [45], mit Kontopartner [35..42]) im aktuellen Journal. Spalten account, descript, currency, amount1 (= amount2+amount3), amount2 (Saldo Konto), amount3 (Saldo Kontopartner). Schreibgeschützt. Org/Firm wechselbar. Quelle: a_accstock.php:40-123, mod_assd.php:2748-2780.
- Bug: bei fehlendem `journalno`-Zähler sind `$journal`/`$journalno` undefiniert (Z. 106-111).

**F-BIL-035 Saldo eines Kontos (readAccount)**
- Summe `s_journal.AMOUNT-Währungsbetrag` (readAccountTotalCurrency, gruppiert nach ECURRENCY/JTYPE) je Konto und Journal/Journalnummer; JTYPE 'P' = +1, sonst -1; Fremdwährung per `exchange()` in Zielwährung. Quelle: mod_assd.php:2786-2807.

**F-BIL-036 Währungsumrechnung (exchange/exchangeDouble)**
- Kurs aus Code-Tabelle `exchange` (Operator D/M, Rate, Rundung). `mod_assd::exchange`: Operator 'D' -> amount/rate, sonst *rate, gerundet auf `round` (Default 2); HUF immer auf 0 Stellen; fehlender Kurs -> unveränderter Betrag (kein Fehler!). `mod_baseassd::exchange` ist eine zweite Implementierung (Gegenrichtung-Kurs, Dezimalpunkt-Ersetzung mit vertauschten str_replace-Argumenten). `exchangeDouble` konvertiert über eine Basiswährung. Quelle: mod_assd.php:2189-2216, mod_baseassd.php:1221-1296.

**F-BIL-037 Journal-Beleg-Liste (s_journal list/grid)**
- Seitenweise (240) Liste aller `s_jhead` des aktuellen Journals und POS, wechselbar wenn `canUserSwitchPos()`; Spalten POS, Rechnungsnr, Transact, Betrag (sonst Hälfte der Summe |JPAMOUNT1..4| mit Vorzeichen von JPAMOUNT1), Währung, Rechnungsdatum, Tagesnr, Journal, Journalnr, Journal-Pos-Nr, Reg, Beschreibung, Buchungsart, User, Org/Firm; JBLOCKNO/JVINVNO 0 -> leer; Adresse erste Zeile; Transact-Code durch Text ersetzt (TRANSACT_CODE behält Code). Rückwärts-Paging (`direction`=backwards).
- Buttons: Suche (csearch, csearch3), Storno (cmd3; deaktiviert wenn `U_VOID`='N').
- Quelle: s_journal.php:32-298.

**F-BIL-038 Journalsuche (journalSearch)** – Suche nach Spalte/Wert(en) im Journal, springt auf Seite/Zeile (Modell `S_JheadModel::journalSearch`; Details nicht gelesen). Quelle: s_journal.php:300-325.

**F-BIL-039 Positionen eines Belegs (journalGrid_Grid)** – `s_journal`-Zeilen eines (ORG,FIRM,IDENT,JNUMBER); JTYPES = JTYPE+JSUBTYPE; MwSt-Spalte = `VAT` + Satz; leere Nullen ausgeblendet; fehlende ARTD1 aus Kontobezeichnung. Quelle: s_journal.php:327-366.

**F-BIL-040 Storno-Vorprüfung (voidInvoiceMessages)**
- Berechtigung `U_VOID`!='N'. Sperre auf s_jhead. Ablehnungsgründe (je ein Meldungscode): Beleg nicht JSTATE='2' (msgbox41); TRANSACT nicht in {05,10,35,17,18} (msgbox39 – 05 = Reservierungsrechnung, 10 = Kasse, 35 = Buchung, 17/18 = weitere); ECURRENCY != Hauswährung (msgbox38); Ausgleichsbuchung (TRANSACT 35, JBLOCKNO==JINVNO, OPENSTATUS leer; msgbox42); TRANSACT 05 (msgbox40; Reservierungsrechnungen werden hier nicht storniert). Sonst Bestätigung msgbox131. Quelle: s_journal.php:749-808.

**F-BIL-041 Storno ausführen (voidInvoice)**
- Nur für Buchungsbelege ("cash register void is done via standard void routines"). Kommentar des Originals: "LACKS MySQL transaction and try/catch error handling".
- Ablauf: (1) Tagesabschluss-Prüfung: bei Default `jdayno`>0 (Schicht läuft nach Mitternacht weiter): ist heute > Schichttag + 1 Tag + jdayno-Minuten oder Schichttag <= Cutoff-Datum -> Fehler `jdayno` (erst Schichtende). (2) Optionale externe Validierung `valvoidt`. (3) Bei Nicht-Kassen-Transaktionen und aktivem Gästekonto-Cutoff: Positionen mit JBEN_DATE <= Cutoff -> Fehler jben_date2. (4) Reservierung sperren, `JNUMBER`+1 für Storno-Beleg; ohne Reservierung: JNUMBER = -JNUMBER (Absolutwert < 1000 wird +1000 korrigiert). (5) Neue Belegnummer wie F-BIL-025 (zusätzliche Bedingung für INVNO_ST: AMOUNT=0 und (irgendein JPAMOUNT != 0 oder TRANSACT > 10)). (6) Neue Journalposition. (7) Original: JSTATE='9' (storniert), JVPOSNO/JVINVNO/JVINV_DATE = Verweis auf Stornobeleg, alle Positionen EOPEN='0', JSTATE='9'. Wenn Original ein Saldobeleg war (JBLOCKNO>0, TRANSACT 35, JBLOCKNO != JINVNO) -> ursprünglicher Beleg wird wieder OPENSTATUS='O'. (8) Neuer Stornobeleg: Kopie mit JSTATE='3', alle Beträge/Brutto/ETAXA/JPAMOUNT x (-1), JMATCH='*'+JNUMBER+'/'+altes JMATCH, JVPOSNO/JVINVNO/JVINV_DATE = Verweis auf Original. (9) Positionen kopiert mit negativen AMOUNT/EAMOUNT/EROUND/ETAXA/JQUANTITY/ARRIVALS; für Kasse (TRANSACT 05/10) Neuberechnung von JBEN_DATE/JREAL_DATE relativ zum Gästekonto-Cutoff. (10) Forderung: für Realkonto-Zeilen auf ACCOUNT_C: CREDITOPEN -= Betrag; Anzahlung (nur wenn nur P/S-Zeilen, "booking") PINAD -= Betrag. (11) Kassenschublade öffnen (`openDrawer`).
- Statuswerte: Original 9 = storniert, Storno-Beleg 3 (Storno), aktiv 2, offen ''.
- Auffälligkeit: Die neue Lib `JournalHead` definiert dieselben Zustände anders (3 = STATE_CANCELLATION, 4 = STATE_CANCELLED) -> Statuscode-Konflikt (9 vs. 4). 
- Quelle: s_journal.php:368-747; lib/accounting/JournalHead.php:5-8.

**F-BIL-042 Journal-Abschlussmaske (a_journal view/refreshPos)**
- Zeigt je POS (nur POS mit gleichem Journal): Tagesnummer (YYYY-MM-DD/Schicht), Status (Code `posstatus`; für als "ausgenommen" konfigurierte deutsche POS (c_code `germany/exclude2`) wird " OK" angehängt), und ob ein nicht geschlossenes POS (Status != 'C' und nicht ausgenommen) existiert -> `openstatus` 'X'. Journalnummern-Dropdown "<Nr> | <Zeitraum-Text>" (aus Code `journal`). Berichtsliste `jreport` (nur verfügbare Reports; Typ CONTROL[10]).
- Quelle: a_journal.php:41-197, 582-610.

**F-BIL-043 Journalabschluss prüfen (checkJournal)**
- Gewählte Journalnummer muss die aktuelle sein (sonst msgbox17); Journal muss mindestens eine Position haben (msgbox18); kein offenes POS (msgbox43 – fiskalisch: alle POS müssen geschlossen sein); dann Bestätigung msgbox16. Quelle: a_journal.php:199-237.

**F-BIL-044 Neue Journalnummer anlegen = Monatsabschluss (newJournal)**
- Sperrt Zähler `journalno` und optional alle ausgewählten POS-Zähler (poslist); NNUMBER (Journalnummer) += 1; Journal-Positionsnummer NNUMBER2 läuft weiter (nicht zurückgesetzt!). Danach `nameOldMonth` und `balanceForward` (F-BIL-045/046). Scheitert Saldovortrag -> msgbox44, sonst allgemein msgbox19. Hinweis: Journalnummer-Erhöhung wird mit modRec vor dem Saldovortrag geschrieben (keine gemeinsame Transaktion; Fehler beim Saldovortrag lässt die erhöhte Nummer stehen).
- Quelle: a_journal.php:239-297.

**F-BIL-045 Journalmonat benennen (nameOldMonth)**
- Nur wenn `c_genera.oldmonth`='Y'. Legt `c_code` FIELD 'journal', CODE = Journal-Kürzel(2) + Journalnummer(8 rechtsbündig), CONTROL = MMYY + Zähler(2) an. Monat = laufender Monat, außer vor dem 11. -> Vormonat (heute minus 12 Tage). Lücken von genau einem Monat werden aufgefüllt (alter Monat +35 Tage). Zähler: gleicher Monat -> +1, sonst '01'. USER='*SYS'. Wird im DATEV-Export für den Abgrenzungsmonat (journalMonth) verwendet. Auffälligkeiten: Variablen `newmonth/newyear` vs. `newMonth/newYear` (nur ein Teil initialisiert); Array-Key 'CONTROl' (Tippfehler im Schlüsselnamen) -> CONTROL evtl. nicht geschrieben. Quelle: a_journal.php:299-357.

**F-BIL-046 Saldovortrag (balanceForward)**
- Erzeugt zum Journalwechsel einen Buchungsbeleg `TRANSACT='36'` (Saldovortrag) im Tresor-POS: je Realkonto (getAccstockData) eine Zeile JTYPE 'P' mit Betrag `amount1` (Saldo Konto + Partner), ACCOUNT_J = Kontopartner (CONTROL[35..42], Pflicht, sonst Abbruch), ACCOUNT_C = `99999   ` ; plus eine Gegenzeile auf `99999` mit -Summe, ACCOUNT_C='*SPLIT'. Beleg: JNUMBER=1, IDENT=pos+journal+JOURNALPNO, JSTATE '2', Betrag 0. Beleg- und Tagesnummer aus POS-Zähler (inkl. Auto-Öffnen, INVNO_ST). Alles in einer Transaktion (addJournal + insertDataSet + Zähler). Voraussetzung: posd-Code des Benutzer-POS hat Tresor (CONTROL[0..3]) – sonst false.
- Fehlerbehandlung: Bei Exception wird rollback, dann trotzdem `commit()` aufgerufen; `$updatePosData`/`$nnumber1` können undefiniert sein.
- Quelle: a_journal.php:359-580.

**F-BIL-047 Journal-Berichte drucken (jreport)** – Auswahl über `readListForPrintingReportAll`, Druck/Vorschau im Berichtssystem (nicht hier). Quelle: a_journal.php:55-95; ebenso a_jpos (`jreportp`), s_gledger (`jreportg`).

**F-BIL-048 Schichtende-Maske (a_jpos view)**
- POS-Auswahl (zugeordnetes POS zuerst; Wechsel nur mit `U_POSSAFE`='Y'), Anzeige Tagesnummer und Status, Berichtsliste `jreportp`. Quelle: a_jpos.php:27-90.

**F-BIL-049 Schichtstatus aktualisieren (updateValues)**
- Tagesnr = ANUMBER[0..3]-[4..5]-[6..7]/[8..9]; Status = ANUMBER[11] (leer -> ' '). Fiskalregel Deutschland: nur wenn `s_firm.SIGCREATE`='6': Button "kleines Schichtende" (cmdjpos) nur für POS aus c_code `germany/exclude` sichtbar ("N"=zulässig), sonst verboten ("Y"); ohne SIGCREATE 6: "U". Quelle: a_jpos.php:92-141.

**F-BIL-050 Schichtende ausführen (closePOS)**
- Bei SIGCREATE=6 nur für POS in `germany/exclude` (diese werden sofort wieder geöffnet), sonst Abbruch ohne Meldung.
- POS-Zähler sperren; bereits 'C' -> msgbox21. ANUMBER auf 11 Zeichen rechts auffüllen + 'C'.
- Letzte `s_jhead` des POS im aktuellen Journal (ORDER BY JOURNALPNO DESC): gehört sie zum aktuellen Tag (JDAYNO ist Präfix von ANUMBER) und hat noch kein JBLOCKNO -> neue Z-Nummer: Zähler `znum-<pos>` (Start 90 000 000, USER '*SYSPMS3'), +1 -> JBLOCKNO der letzten Beleg-Zeile = Z-Nummer des Schichtendes.
- Wiederöffnung (deutsche Nicht-Fiskal-POS): Schichtnummer +1 bzw. neuer Tag '01' (wie Auto-Öffnen).
- Transaktion: Zähler schreiben, Z-Zähler (add/mod), jhead updateJournal. Existiert gar kein Beleg im Tag -> Fehler msgbox19 ("keine Transaktion"); der Schichtstatus bleibt dann unverändert.
- Auffälligkeiten: Bei Exception wird rollback ausgeführt und `$ok=false`, aber der Lock auf Z-Zähler (`getLock` ohne Fehlerbehandlung) kann fehlschlagen und `$ok=false` setzen ohne Rollback.
- Quelle: a_jpos.php:143-282.

### 2d. Gästekonto (Guest Ledger)

**F-BIL-051 Gästekonto-Maske (s_gledger view)**
- Zeigt alten Cutoff (`c_number` field 'gledger', ANUMBER=YYYYMMDD), neuen Cutoff (Default `cutoffnew`), Berichtsliste `jreportg`. Maske ist exklusiv gesperrt (Sperre `s_gledger`); ist sie gesperrt oder kein Cutoff vorhanden -> msgbox83. Quelle: s_gledger.php:51-111.

**F-BIL-052 Gästekonto-Lauf (guestLedgerRun)**
- Zweck: Alle bis zum neuen Cutoff erbrachten, aber noch nicht abgerechneten Leistungen (Aufenthalte, die über den Monats-/Stichtag hinausgehen) werden auf ein Gästekonto-Artikel (Default `gledger`) umgebucht, damit die Umsätze in der Periode bleiben, die Rechnung aber später gestellt wird.
- Auswahl: Reservierungen mit offenen Journalzeilen (JOURNAL='' und JTYPE='' = unabgerechnete Leistung) deren JBEN_DATE im Fenster (cutoffold, cutoffnew] liegt und deren Registrierungsdatum (`s_reser_d.REGDATE`) ebenfalls im Fenster liegt; sortiert nach Abreise.
- Je Reservierung: Reservierungssperre; je offene Rechnung (`JSTATE`=''): `splitInvoice(jnumber, -1, cutoff, true)` teilt die Leistungen bis Cutoff ab; je Datum (JBEN_DATE <= cutoff) wird eine Gästekonto-Zeile (JBUILDER '6', JQUANTITY -1, PRICEA=Summe, AMOUNT=-Summe, Artikel=Gästekonto-Artikel) in die neue Rechnung gebucht; Kopf auf 0 gesetzt (Beträge/Zahlarten leer, JMATCH=Datum); dann `CBill->bill()`. Bei einem Fehler Abbruch der gesamten Schleife, Datenrücksicherung der betroffenen Reservierung (Backup), vorherige Reservierungen bleiben abgerechnet.
- Fehlt Artikel -> Exception ("No guest ledger article defined") (ungefangen).
- Rückgabe: total, count, Fehlercode (msgbox80 gesperrt / msgbox82 Abrechnung nicht möglich), Reg des Fehlers, `autovoid`-Default.
- Quelle: s_gledger.php:119-203, 296-421.

**F-BIL-053 Letzte Gästekonto-Rechnungen stornieren (voidLastInvoices)**
- Alle Belege der letzten 24 Stunden (WDATE >= NOW-24h, JSTATE='2') mit Gästekonto-Artikel: je Reservierung sperren, `CBill(...)->bill(null,null,dialog)` im Storno-Modus. Fehler nur geloggt. Quelle: s_gledger.php:217-287.

**F-BIL-054 Cutoff-Datum setzen (updateCutoffDate)**
- Schreibt neues Datum in `c_number.ANUMBER` (YYYYMMDD). Keine Plausibilitätsprüfung (Rückdatierung/Zukunft möglich, kein Rechtecheck, kein Audit außer generischem Trigger). Der Cutoff schützt später Buchungen: jben_date <= Cutoff verboten (F-BIL-021, F-BIL-041). Quelle: s_gledger.php:423-437.

### 2e. Neue Buchungsbibliothek (lib/accounting)

**F-BIL-055 Zahlung/Anzahlung buchen (PrepaymentProcessor)**
- Wird u. a. aus Zahlungs-/Online-Zahlungspfaden benutzt (Aufrufer außerhalb des Bereichs). Reservierung muss vom Aufrufer gesperrt sein. Baut Journaleintrag (JournalEntryBuilder), schreibt ihn (JournalWriter) und aktualisiert in derselben Transaktion `ReservationCoreData`: JNUMBER+1; Forderung (`OpenCredit`): wenn Konto/Gegenkonto = Firma.CreditAccount -> openCreditCents += factor*Betrag (factor: C=-1/D=+1, Vorzeichenumkehr wenn Forderungskonto das Gegenkonto ist); Anzahlung (`PaymentInAdvance`): analog mit PrepaymentAccount (Vorzeichen umgekehrt gegenüber Forderung). Beträge in Cent (int) + Währung. Quelle: lib/accounting/PrepaymentProcessor.php:35-107.

**F-BIL-056 Journaleintrag bauen (JournalEntryBuilder::buildPaymentEntry)**
- Kopf (JournalHead): State '2' (BILLED), OriginCode '35' (ACCOUNTING), Betrag 0, Zahlart1 = Standardzahlart des Gegenkontos, Betrag1 = amount*(C?-1:+1)*(-1), Zahlart2 = Standardzahlart des Hauptkontos, Betrag2 = amount*(C?-1:+1); TransactionType-Code; Kurzname = Buchungsart-Bezeichnung; Rechnungsdatum = Uhrzeit UTC; Beleg-Datum = lokales Datum der Firma-Zeitzone.
- Zwei Records: Haupt- und Gegenzeile. Vorzeichen-Faktoren: creditdeb C -> (+1, -1), D -> (-1, +1); je Realkonto (Typ 'R') Faktor *-1. Record-Typ 'P' (Zahlung Realkonto) bei Realkonto, sonst '' (Artikel). MwSt nur wenn Buchungsart MwSt-Flag: Satz via VatRateProvider (Konto-MwSt-Code), VAT-Betrag = round(brutto/(100+Satz)*Satz, 2). Origin '1' (System), Text = Match1 der Reservierung.
- Konstanten: RECORD_TYPE '' Artikel, 'C' Zahlung, 'M' interne Umbuchung, 'P' Zahlung Realkonto, 'S' Split; ORIGIN '0' Internet, '1' System, '2' System-MwSt-als-Artikel, '6' Benutzer; ORIGIN_CODE '05' Reservierung, '10' Kasse, '30' Kasse-Öffnung, '35' Buchhaltung.
- Quelle: lib/accounting/JournalEntryBuilder.php:30-196, JournalHead.php:5-62, JournalRecord.php:1-40.

**F-BIL-057 Journaleintrag schreiben (JournalWriter)**
- Reihenfolge: Reservierung laden und Callback anwenden; **erst Rechnungsnummer-Sperre, dann Journalnummer-Sperre** (feste Reihenfolge gegen Deadlock); Kopf bekommt JournalKey (Journal, Journalnr, Journalposnr), Rechnungsnr, Tagesnr (JDAYNO); DB-Transaktion: Reservierung updaten, beide Zähler speichern, Eintrag speichern; commit/rollback; Sperren im `finally` freigeben. Quelle: lib/accounting/JournalWriter.php:30-92.

**F-BIL-058 Rechnungsnummer vergeben (InvoiceNumberHelper)**
- Zähler `c_number` field `pos-<pos>`; fehlt er, Neuanlage (ANUMBER heute+`01`). Sperre über NumberLockKey(POOL,FORM,FIELD), nach Sperre erneutes Lesen. Auto-Öffnen des geschlossenen POS (ANUMBER[11]='C'): wie F-BIL-024 mit lokalem Datum der Firma. `INVNO_ST`='Y' -> NNUMBER2+50 000 000, sonst NNUMBER+1. Speichern (addRec bei Neuanlage, sonst modRec). Fehler: RuntimeException "Could not lock invoice number entry". Quelle: lib/accounting/InvoiceNumberHelper.php:46-100.

**F-BIL-059 Journalnummer vergeben (JournalNumberHelper)**
- Zähler 'journalno': NNUMBER2 += 1 unter Sperre; JournalKey = (ANUMBER[0..1], NNUMBER, NNUMBER2); fehlender Zähler -> RuntimeException. Quelle: lib/accounting/JournalNumberHelper.php:17-80.

**F-BIL-060 Konto/Buchungsart laden (AccountLoader, TransactionTypeLoader)**
- AccountLoader: Kontotyp CONTROL[34] (leer -> Nominal ' '), MwSt-Code CONTROL[78..79]; bei Realkonto Standard-Zahlart: Artikel (ST_PAYMENT=Y, PTYPE<>9) mit ACCOUNT_J=Konto oder PTYPE=0 – Bar-Konto bevorzugt PTYPE 0 ("cash has priority"). SQL wird per String-Konkatenation gebaut (siehe Schwächen). Quelle: lib/accounting/AccountLoader.php:20-65.

**F-BIL-061 MwSt-Satz zeitabhängig (VatRateProvider / getJtax)**
- c_code-Liste `vat` (je Haus): Basissatz CONTROL[0..3]/100; Folgezeilen mit CODE = MwSt-Code(2) + Gültig-ab-Datum (YYYYMMDD) überschreiben ab Datum (chronologisch sortiert, letzter Eintrag <= Datum gewinnt); `DELETE`=Y übersprungen; Nettosteuer-Text CONTROL[10..75] (`netTax`, für Steuer-Sonderausweis). Kein Treffer -> 0. Quelle: models/mod_f_rb.php:8304-8344; lib/accounting/ProductionVatRateProvider.php (Adapter, statische Abhängigkeit).

### 2f. Rechnungspositions-Grid (mod_journal / CJournal)

**F-BIL-062 Positionsgrid füllen (CJournal::getGridData/processJournalGrid)**
- Aus `s_journal` der gewählten Rechnung (JNUMBER) werden Positionen mit leerem JTYPE (Artikel) oder JSUBTYPE+JTYPE='P' ins Arbeitsgrid `w_journal` kopiert (Menge SQUANTITY = JQUANTITY, Datum = JREAL_DATE falls gesetzt sonst JBEN_DATE, Sortierung SORDER 1 = mit Datum, 2 = ohne). Für nicht abgerechnete Rechnungen wird der Preis neu ermittelt (`invoiceGetPrice`) wenn Artikel keine Preiseingabe erlaubt (INP_PR nicht Y/X) oder Preis 0, und die Beschreibung auf den Artikeltext zurückgesetzt wenn Eingabe nicht erlaubt. Sortierung: JNUMBER, Datum, Artikel, Raum; Zeilen ohne Datum ans Ende (außer Kasse). Quelle: mod_journal.php:50-216 (Z. 130-200 teilweise gelesen).

**F-BIL-063 Position hinzufügen (CJournal::addRecord)**
- Neue Zeile `JBUILDER`='6' (Benutzer), JDISCOUNT 0, Datum: aktueller Tag der Firma (Zeitzone) – oder bei `jdayno`>0 der Schichttag des POS –, aber nicht vor Anreise (sonst Anreisedatum); Kasse mit jdayno<0: heute + jdayno Minuten ("Leistungsdatum nach Mitternacht"); Markierung JSELECT = Firma.BILLMARK wenn Anreise erreicht; Menge default 1; Artikel optional (-> changeArticle). Quelle: mod_journal.php:231-325.

**F-BIL-064 Artikel ändern (CJournal::changeArticle)**
- Setzt aus Artikelstamm: Preis (`invoiceGetPrice`), Text (`getartd`), Übernachtungen (pax-Raum -> Zahl, oder PAXINROOM bei `roomjourna`='Y' und JBUILDER 1, sonst Artikel.OVERNIGHTS), ACCOUNT_J (Erlöskonto), JREFNO = ARGR2 (Artikelgruppe 2), VAT, JTAX (zeitabhängig nach Leistungsdatum, heute wenn leer), JSUBTYPE: ST_INCL+AR01 gesetzt = '3' (Inklusivleistung), OVERNIGHTS=0 = '2' (Zusatzleistung), sonst '1' (Übernachtung); ARRIVALS=0 wenn OVERNIGHTS=0; AMOUNT = round(Menge * Preis * (1-Rabatt/100), `roundd`). Unbekannter Artikel: Felder leeren. Quelle: mod_journal.php:349-443.

**F-BIL-065 Menge ändern (CJournal::changeJQuantity)** – JQUANTITY=val; SQUANTITY (zu berechnende Menge) wird nie größer als JQUANTITY (positiv) bzw. nie "negativer" (negativ); AMOUNT = round(SQUANTITY*Preis*(1-Rabatt/100)). Quelle: mod_journal.php:445-499.

**F-BIL-066 Leistungsdatum ändern (CJournal::changeJbenDate)** – setzt JBEN_DATE (leer -> 0000-00-00); bei Artikel ohne feste Preiseingabe wird bei Datumswechsel Steuer und Preis neu berechnet (nur offene, nicht-view Rechnung). Quelle: mod_journal.php:587-625.

**F-BIL-067 Spaltenfärbung/Editierbarkeit (processColumnsColouring)** – Blau (#0000FF) = editierbar, Dunkelblau (#000080) = gesperrt (view-Modus oder Rechnung bereits abgerechnet `JSTATE`!=''). Regeln: Spalte 1 immer; 2/5/6 bei JAUTO='M' oder JBUILDER>5 (außer JBUILDER 2); 3 ebenso; 7 (Text) wenn Artikel INP_DE='Y'; 8 (Nächte) wenn Artikel OVERNIGHTS!=0; 9 (Preis) wenn INP_PR in (Y,' ') und JBUILDER != 2 und (JAUTO M oder JBUILDER > Default-jbuilder); 10 (Rabatt) wenn INP_DI > 'R'. Quelle: mod_journal.php:501-585.

### 2g. DATEV-Export (lib/export/datev/datevExport.php)

Aufruf: `datevExport::export($createFiles, $createZip, $ch, &$filter, &$message, &$link, &$debtors)` – wird von Reports/Export-Oberflächen (außerhalb dieses Bereichs, Aufrufer nicht gefunden; Tests: `tests/lib/export/datev/*`) angestoßen und liefert die Buchungszeilen zurück; mit `$createFiles` werden CSV-Dateien geschrieben. Gesteuert durch c_code FORM `accexport` (siehe Abschnitt 3.5). Weitere Fibu-Exporte (SAP, Infoma, Helios) kopieren diese Logik wörtlich (Kommentare in den Dateien).

**F-BIL-068 Exportzeitraum bestimmen (automatische Periode)**
- Filter `JOURNALPNO`..`JOURNALPNO2` = Bereich von Journal-Positionsnummern (nicht Datum!). Ist JOURNALPNO=0 -> automatisch: Zähler `journalno` (aktuelles Journal, höchste Positionsnummer) und Zähler `accexport` (letzter Export: NNUMBER..NNUMBER2 = bereits exportierte Spanne, ANUMBER = Datum des letzten Laufs).
  - Kein `accexport`-Zähler: Start = erste Position des aktuellen Journals, Ende = letzte; Zähler wird angelegt (CDATE=WDATE=jetzt).
  - Heute schon exportiert (ANUMBER=heute): Wiederholung derselben Spanne (idempotent).
  - Sonst neue Spanne: keine neuen Buchungen (`latest <= letztes NNUMBER2`) -> Dummy-Bereich 7..1 (leer); Frequenz (c_code `accexport/frequenz`): '' = ab letzter+1 bis jetzt; 'J' = komplettes **Vorjournal** (Journalnummer-1, min/max JOURNALPNO); sonst Uhrzeit (z. B. "02") = bis zum letzten Beleg vor `<heute lokal> <Uhrzeit>:00` (UTC umgerechnet). Nicht gefunden -> Spanne 99999999.
  - Zähler wird erst nach erfolgreichem Lauf geschrieben (`automaticPeriod`), und zwar am Ende der Funktion; bricht der Lauf davor ab, bleibt der Zähler unverändert.
- Protokoll: `logs/datevexport.log` (Datei-Log mit Firma und Spanne).
- Quelle: datevExport.php:11-103. (Altversion `datevFulda.txt` hat dieselbe Idee mit fehlerhaftem Insert-SQL.)

**F-BIL-069 Datenselektion/Aggregation (SQL)**
- Beleg-Arten: `TRANSACT IN ('05','10','12','24','25','35')` (Reservierungsrechnung, Kasse, 12/24/25 weitere Belegarten, Buchung 35); Saldovortrag (36) und Typ M (interne Umbuchung) und C (Zahlung-Kopfzeile) ausgeschlossen; nur Zeilen mit `EAMOUNT+EROUND != 0`.
- Summen je Gruppe (xmonth=POS+Rechnungsnr(8)+Abgrenzungsdatum, xtype P/Leer, Konto, Artikel, MwSt-Satz, MwSt-Code, Rabatt): Credit/Debit getrennt für Leistungen (JTYPE != P) und Zahlungen (JTYPE = P), `JSWITCHCD`='X' vertauscht Soll/Haben (Umkehrung). Beträge aus `EAMOUNT+EROUND` (Hauswährung, Rundungsdifferenz). Steuer analog aus `ETAXA`.
- Abgrenzungsdatum (`abgrenzung`): Default `DATE_FORMAT(jinv_date,'%Y%m%d')` = Rechnungsdatum; per c_code `accexport/abgrenzung` überschreibbar (beliebiger SQL-Ausdruck!); UTC->Europe/Berlin per CONVERT_TZ hartkodiert. Zusätzlicher Filter `accexport/sqlfilter` (freies SQL) und Buchungstext-Ausdruck `jbtextsql` ebenfalls als Roh-SQL aus c_code (Injection nur durch Admin, aber riskant).
- Quelle: datevExport.php:105-213.

**F-BIL-070 Kostenstelle ermitteln**
- Kaskade über Code `accexportk` (Beschreibung als Wert): FIX -> "POS+Konto" -> "A<Artikel>" -> "POS" -> "    <Konto>" -> Default. `*empty` = bewusst leer. KOST1 = Kostenstelle, KOST2 = optional `J<Journalnr>` (wenn `kost2journal`='Y'). Quelle: datevExport.php:222-241, 147-152, 1000ff.

**F-BIL-071 Konten-Eigenschaften, Skonto/Rabatt-Rückführung**
- Je Zeile: Summengruppe `acgr` = account.CONTROL[55..60]; Konten mit CONTROL[45]='N' oder acgr='*NO' werden **ausgelassen** (z. B. Saldovortrag, Forderungs-/Anzahlungskonto bei Bedarf); Kontotyp CONTROL[34]; Rabattkonto CONTROL[47..54], hilfsweise aus Code `vat2` (CODE = MwSt-Code + Satz*100+100000) CONTROL[8..15]; MwSt-Konto CONTROL[0..7] (nur Altlast, '*TAX' Platzhalter).
- Rabattrückführung: bei JDISCOUNT != 0 und Rabattkonto: Betrag wird auf Listenpreis hochgerechnet `x / ((100-rabatt)/100)` und die Differenz auf einer separaten Zeile (Rabattkonto, vertauschte Credit/Debit) ausgewiesen; existierende Gruppe wird summiert.
- Quelle: datevExport.php:243-345.

**F-BIL-072 Gruppierung/Verdichtung (r_jour0 / r_jour1)**
- Code `accexport/detail` = Liste Transact-Codes mit voller Einzelbuchung (r_jour0, Gruppenschlüssel Rechnung+Konto+Satz+MwSt+Kostenstelle, Monatsgranularität); Buchungs-Transacts 35/24/25: Split-Zeilen (Gegenkonto *SPLIT) und die zweite Zeile einer Zwei-Zeilen-Buchung werden übersprungen.
- Alle übrigen verdichtet (r_jour1) je `summierung` (c_code, 1. Zeichen): 'M' Monat, 'T' Tag, sonst je Journalnummer (Buchungsdatum = Monatsende des Journalmonats aus Code `journal`). Summengruppe acgr: E/leer = Erlöse summiert; A = Aufwand summiert; ED/AD = Detail je Beleg; EA = Erlöse je Artikel (Text "Art.Nr. x"); S = Summe Zahlungen (S1 Buchhaltung / S2 Kasse je nach Gegenkonto); VF = Vorauszahlung/Forderung im Detail. Buchungstext bei summierten Gruppen = `jbtextsum` (Default 'ASSD'), max. 30 Zeichen.
- Debitor-Flags `forderung`/`anzahlung` je Beleg: SQL prüft ob der Beleg Konto `ACCOUNT_C` bzw. `ACCOUNT_P` berührt.
- Sortierung: Monat, Gruppe, Beleg, Gegenkonto, Typ, Konto.
- Quelle: datevExport.php:347-561.

**F-BIL-073 Gegenkonto/Debitor bestimmen**
- Debitor-Modus (`accexport/debitor`, 1.-2. Zeichen): 'Y' = immer Debitor; 'A' = nur für Anzahlungsbelege; 'F' = nur für echte Forderungen; 'FA' = beides. Voraussetzung: Beleg hat Gast (`s_jhead.GUEST`) und das Gegenkonto fehlt/ist Summenzeile/ist ausgeblendetes Forderungs- oder Anzahlungskonto.
- Gast gefunden: Debitornummer = Wert des Gastfeldes `debitorfeld` (c_code, z. B. USERxx). Leer -> neue Debitornummer aus zentralem Zähler `debtor` (`c_number` shared, `readNumberShared`, +1), im Gast gespeichert (USER='*DEBTOR'). Zwei Sperren (Gast, Zähler); bei Sperrfehler -> Abbruch mit Meldung (Zähler ggf. schon teilweise vergeben).
- Gast nicht im Stamm / Modus passt nicht -> Standard-Verrechnungskonto `offset`.
- Sonst normales Mapping des Gegenkontos.
- Quelle: datevExport.php:563-671.

**F-BIL-074 Kontenmapping auf Fibu**
- Konto/Gegenkonto -> account.CONTROL[82..89] (Export-Kontonummer) mit Platzhaltern: `*KS` = Firmencode (3 Zeichen), `*K` = Firmencode Zeichen 2-3, `*L` = Firmencode Zeichen 1-2; davor `prefix` (c_code). Ohne Mapping Originalkonto + Prefix. Original-Konten zusätzlich in `account_j_org/account_c_org` (Analyse). Quelle: datevExport.php:601-685.

**F-BIL-075 Buchungsstapel-CSV schreiben (EXTF)**
- Eine Datei je Abgrenzungsmonat: `EXTF_Buchungen_<firma>_<von>_<bis>_<YYYYMM>.csv` unter `public/pub/images/icons/datev/` (öffentlich erreichbarer Pfad!, alte `EXTF*`-Dateien werden beim Start gelöscht); Header-Zeile 1: `EXTF;700;21;"Buchungsstapel";10;<Zeitstempel+ms>;;"SV";"ASSD-PMS";"";<Berater>;<Mandant>;<WJ-Beginn>;<Kontenlänge>;<von>;<bis>;"ASSD <firma>_<von>_<bis>"...`; Zeile 2: Spaltenüberschriften (Format Version 10, 120 Felder). Berater/Mandant/Sachkontenlänge aus c_code `accexport/datev` ("berater,mandant,länge"), **Fallback-Defaults fest im Code** (Beraternummer eines Kunden!, Mandant 1, Länge 6).
- Datenzeile: Umsatz (`number_format(...,2,',','')`), S/H-Kennzeichen (Haben wenn Credit-Summe > Debit-Summe, Betrag = |Differenz|, sonst Soll), Konto, Gegenkonto, Belegdatum (DDMM), Belegfeld 1, Belegfeld 2, Buchungstext (60), Beleglink, KOST1, KOST2, Generalumkehr (Feld 117). Zeilen mit Betrag 0 entfallen. Kein BU-Schlüssel (USt wird bewusst nicht exportiert; Fibu rechnet Steuer über Konto).
- Belegdatum: liegt xmonth = Monat des Rechnungsdatums -> Rechnungsdatum; Rechnungsdatum nach Periode -> `maxdate`; davor -> `mindate`.
- Belegfeld 1 (`accexport/beleg1`): 'invno' = POS/Nr; 'firminvno' = Firma/POS/Nr; 'yearinvno' = Jahr/POS/Nr; Default = Reg, sonst POS/Nr; POS '000' = Sammelbuchung ohne Nummer. Belegfeld 2 (`beleg2`): 'reg', 'due' (DDMMYY), 'iarchive' (Org+Firma-POS-Nr(8)), 'beleg1', 'invno'. Beleglink (`beleglink`='Y'): Dateiname `<Org><Firma>-<POS>-<Nr8>.pdf` (Verknüpfung zum Belegbild).
- Generalumkehr = '1' wenn Beleg JSTATE 2/3 und Verweisbeleg (JVPOSNO) gesetzt (Storno/Minusrechnung), sonst '0'.
- Buchungstext aus Gast (`jbtextguest`: lastname / lastnamereg / lastnameinv).
- Zeichenkodierung: UTF-8; ANSI-Konvertierung ist auskommentiert (DATEV erwartet Windows-1252!).
- Quelle: datevExport.php:687-704, 790-946.

**F-BIL-076 Debitoren-Stammdaten-CSV (EXTF Debitoren/Kreditoren)**
- `EXTF_Debitoren_<firma>_<von>_<bis>.csv`, Header Kategorie 16, Version 5, Datenzeile je neu/benutzten Debitor mit festen Platzhalter-Spalten (254 Felder); Person (Vorname vorhanden: Adressattyp 1) vs. Unternehmen (Adressattyp 2): Name (30), Vorname, Anrede, Straße (36, Anführungszeichen -> '-'), PLZ, Ort, Telefon, E-Mail (60), Fax, Zusatzname. Kontonummer = Debitorennummer. Quelle: datevExport.php:714-785.

**F-BIL-077 ZIP-Paket**
- Optional `$createZip`: alle `EXTF*`-Dateien nach `datev.zip` (Chilkat-Bibliothek, kommerziell), Link = `$_SERVER['HTTP_ORIGIN'] + /pub/images/icons/datev/datev.zip`. Quelle: datevExport.php:947-962.

**F-BIL-078 DATEV-API-Übertragung (DatevAPI)**
- OAuth2 (PKCE) gegen DATEV (sandbox/live), Zugangsdaten und Refresh-Token in c_code `datev` (`api`, `refresh`, `apiactive`, `clientid`); Scopes: Belege, DXSO-Jobs, Mandanten, EXTF-Import. Dienste: Belegbilder (`uploadDocument`, `uploadStapledDocuments`, `uploadDocumentWithGuid`), EXTF-Dateien (`uploadExtfFile` -> `/extf-files/import`, `getExtfJobs`), DXSO-Jobs (createDxsoJob/addFiles/finalize/status/protocol), Mandanten-Listen. Refresh-Token wird bei jedem Start rotiert und in c_code zurückgeschrieben; Widerruf wird nur geloggt. Protokoll in Tabelle `t_accountingexportlog` (upname, upid, upstatus, uptext). Autorisierungs-Callbackseite in `controllers/api.php` (`datevApiAuth`, `datev`; speichert Status in Dateien im Webroot).
- Quelle: lib/export/datev/DatevAPI.php:1-682, controllers/api.php:204-430, migrations/20260127000001.

**F-BIL-079 DATEV-Rückimport offener Posten (export.php::datevReimportAction)**
- Zweck: Zahlungsrückmeldungen der Steuerkanzlei/Fibu (XML `OPPAYMENT`: INVOICENO, AMOUNT, DATE, ACCOUNT, DESC) aus einem Austauschordner (c_code `datev/reimport_loc`) werden als Zahlungsbuchungen ins PMS gebucht und schließen Forderungen.
- Ablauf: nur Dateien mit mtime > c_code `datev_imp/last_DT`; je Org kundenspezifisches Parsing der Rechnungsnummer (drei org-spezifische Zweige); temporäre Tabelle `w_xml`; Zuordnung zu Beleg/Reservierung über SQL; Buchung über `new s_acc()->book($data, $cStatus, false)` (API-Modus) mit Buchungsart aus Konfiguration; zwei Folgebuchungen (Zahlung + ggf. Überzahlung); Fehler-Mails an `datev/errmail`; Log `logs/datevReimport.log` bzw. `logs/<firma>_datev_import.log`; Zeitstempelzähler `last_DT` wird fortgeschrieben.
- Hinweis: dies ist stark kundenspezifisch (Org-Codes hartkodiert); nur grob gelesen (Zeilen 2741-3365, Schwerpunkt 2741-2990). Quelle: controllers/export.php:2716-3365.

### 2h. E-Rechnung (lib/accounting/XRechnung.php)

**F-BIL-080 CII-XML erzeugen (createCIIInvoice)**
- Voraussetzung: Rechnung abgerechnet (`JINV_DATE` != Nulldatum) sonst Exception.
- Datenquellen: Reservierung, aktuell gewählter Rechnungskopf, Positionen (nur JQUANTITY != 0 und JTYPE nicht P/S), Gast als Rechnungsempfänger (`s_reser.GUEST_I`), Firma als Verkäufer, Anzahlungen (`s_journal` JTYPE 'P', Artikel nicht KREDIT/DUE, Konto != Forderungskonto).
- BT-Zuordnung: siehe `docs/xrechnung_bt_mapping.md` (BT-1 JINVNO, BT-2 JINV_DATE, BT-3 380, BT-5 EUR **hartkodiert**, BT-10 Leitweg-ID = Gastfeld USER13 sonst "NICHT-ANGEGEBEN", BT-13 Reg, BT-11 MATCH2, BT-23 Peppol-Prozess, BT-27 Verkäufername = Firmenfeld ADDR2, BT-31 USt-Id aus c_code germany3/l_ustid, BT-34 E-Mail, BT-35..40 Adresse (PLZ = erste 5 Zeichen ADDR4, Stadt = ADDR4 (ganze Zeile!), Land DE hartkodiert), BT-41..43 Kontakt, BT-44 Käufername = NAME2, BT-46 Gastnummer, BT-48 Käufer-USt-Id (USER14; Länderpräfix wird ergänzt), BT-49 E-Mail, BT-50..55 Adresse (Land DE hartkodiert), BT-81 30 (Überweisung), BT-84 IBAN = Firmenfeld ACCOUNT, BT-86 BIC = BANKCODE, BT-9 Fälligkeit = Rechnungsdatum (Default), BT-72 Leistungsdatum = Rechnungsdatum, BT-120 Befreiungsgrund Default "Steuerfrei gemäß § 4 Nr. 18 UStG" (Beherbergung/Jugendherberge – kundenspezifisch!).
- Je Firma überschreibbar: c_code FIELD `zugferd`, CODE = `btNN`, CONTROL = PHP-Ausdruck (über `SaferEval` geprüft, danach `eval`; bei Fehler Rohtext als Wert); leer = Default greift.
- Pflichtfelder: c_check `zugferd` VFUNCTION = Liste "`$variable|Label`," -> variable Variablen; fehlende -> Exception "Fehlende Pflichtfelder für XRechnung: ...".
- Positionen: je Journalzeile eine Rechnungszeile, bei `TAXSPLIT1..5` (festbreit: Zeichen 1-6 Satz, ab Zeichen 10 Brutto) bis zu 5 Zeilen je Satz (Plausibilität |Summe-Betrag| <= 0,10 sonst Rückfall auf 1 Zeile). Netto je Zeile = round(brutto/(1+Satz/100), 2); Einzelpreis = round(netto/Menge, 4); negative Einzelpreise werden in Betrag + Menge gedreht (abs). Einheit `XPP`.
- USt-Kategorie: Satz > 0 -> 'S'; Satz 0 und VAT-Code 'B' -> 'O' (nicht steuerbar), sonst 'E' (befreit). 'O' darf nicht mit anderen Kategorien gemischt werden (BR-O-11/12 -> Exception "separate Rechnung"); bei 'O' entfallen Verkäufer-/Käufer-USt-Id und Satz.
- Summen: LineTotal = Σ Nettozeilen; TaxBasis = LineTotal; Steuer je (Satz|Kategorie) = round(Netto*Satz/100, 2); Grand = TaxBasis + Steuer; `RoundingAmount` = round(ΣJGROSS1..4 (Sätze != 99.99) – Grand, 2) (nur wenn != 0); `DuePayable` = Grand + Rounding – Anzahlungen (TotalPrepaidAmount bei vorhandenen).
- Datumsformat 102 (YYYYMMDD) durch `toEn16931Date` (kein strtotime wegen 2-stelliger Jahre).
- Vorlage: `lib/fiscal/reports/einvoice_template.xml` (in der Kopie nicht vorhanden); XML-Bibliothek Chilkat (CkXml, kommerziell).
- Datei: `<outputDir>/<ident>_CII_xinvoice_<Ymd>.xml` (Webroot-Pfad!).
- Quelle: XRechnung.php:184-677, 1489-1572.

**F-BIL-081 Visuelle Rechnung als PDF (createInvoicePDF)** – rendert Report `R_INVOICE01` (Stimulsoft-Pipeline über `a_reports` per Reflection, bewusst nicht den firmenspezifisch gewählten Belegtyp wegen Rekursion), Sprache hart auf 'E' gesetzt (überschreibt Filter!). Speichert `<ident>_invoice.pdf`. Quelle: XRechnung.php:65-139.

**F-BIL-082 ZUGFeRD/Factur-X-PDF bauen (createZugferdPDF)** – XML als Anhang `factur-x.xml` per handgeschriebener PDF-Byte-Operation (Trailer/xref von Hand, 5 neue Objekte: EmbeddedFile, Filespec, AF, Names, neuer Catalog). Annahme klassisches xref ohne Streams; bei Fehlen der Original-xref Platzhalter-Offsets 0 (formal ungültig); kein XMP/PDF-A-3-Metadatenblock, daher nur "PDF/A-3-ähnlich" (Validatoren wie veraPDF/Mustang würden vermutlich nicht grün). Quelle: XRechnung.php:780-940 (Anfang gelesen).

**F-BIL-083 ZUGFeRD-Einstiegspunkte** – `createZugferdInvoice` (PDF selbst rendern + XML + merge, Dateiname mit Zeitstempel `Ymdhis`) und `createZugferdFromPdfContent` (vom Browser geliefertes PDF; Temp-Datei, danach löschen). Quelle: XRechnung.php:689-770.

**F-BIL-084 Versand per E-Mail als ZUGFeRD (a_mails)** – Belegtyp `receipt` mit c_code CONTROL[32]='Z' (Migration 20260421 legt `receipt/Z` "XRechnung / ZUGFeRD" mit CONTROL "r_invoice01 ...Z" an) -> beim Mailversand wird der PDF-Anhang durch das ZUGFeRD-PDF ersetzt; Fehler (z. B. fehlende Pflichtfelder) werden dem Benutzer als Meldungsbox gezeigt. Quelle: controllers/a_mails.php:535-565, migrations/20260421400001_zugferd_settings.php.

**F-BIL-085 UBL-2.1-Variante (createUBLInvoice)** – parallele Implementierung der Datenaufbereitung für Peppol/UBL; vom Autor als "Not tested yet" markiert, kein Aufrufer; Dispatcher `getXML('CII'|'UBL')`. Quelle: XRechnung.php:945-1487. Im Neubau nicht übernehmen, sondern bibliotheksgestützt neu (siehe 6).

**F-BIL-086 Hinweis m_auto / AutoEntry (keine Buchungsautomatik)** – `controllers/m_auto.php` + `mod_auto_entry.php` verwalten Dokumentanhänge je Reservierung/Gast (`s_auto`: OLETYPE, OLENAME, OLEPATH, optional S3-Bucket) – fachlich Bereich Dokumente/Gäste, nicht Abrechnung. Hier nur verzeichnet. Quelle: m_auto.php:1-443, mod_auto_entry.php:1-48.

**F-BIL-087 Test-/Hilfsskripte E-Rechnung (nur Funktionshinweis)** – `test_xrechnung.php` ruft `an_helper::xrechnungBay` (eine frühere, kundenspezifische XRechnung-Fassung in `controllers/an_helper.php:441ff`), `test_xrechnung_validate.php` validiert gegen eine lokale XML-Datei, `test_zugferd_filter.php` ruft eine nicht mehr vorhandene Methode `createZugferdInvoiceFromFilter`. Nicht ausgeführt. Die Controller-Aktionen `an_helper::zugferdAction/zfAction/createInvoicePDFAction` enthalten fest verdrahtete Test-Filter und rufen ebenfalls die nicht existente Methode.

## 3. Daten

### 3.1 s_jhead (Belegkopf; Schlüssel ORG,FIRM,IDENT,JNUMBER)
- IDENT char(17) = Reservierungsschlüssel; bei reinen Buchungen/Kasse = POS(3)+Journal(2)+JOURNALPNO(12 rechtsbündig). JNUMBER decimal(4) = laufende Rechnung je Reservierung (Stornos ohne Reservierung negativ).
- JPOSNO = Kasse/POS; JINVNO decimal(8) Rechnungsnummer (50 000 000+ = eigener Buchungsbeleg-Kreis); JDAYNO char(10) = Tagesnummer (YYYYMMDD + 2-stellige Schicht); JBLOCKNO = Bezug (offener Beleg) bzw. Z-Nummer (Schichtende).
- TRANSACT char(2): 05 Reservierungsrechnung, 10 Kasse, 12/24/25 weitere Belegarten (Export), 17/18 (stornierbar), 35 Buchung, 36 Saldovortrag. ATRANSACT char(2) = Buchungsart (c_code atransact).
- JSTATE: '' offen, '2' abgerechnet, '3' Storno-Gegenbeleg, '9' storniert (Original). In der neuen Lib zusätzlich '4' (STATE_CANCELLED) -> Konflikt.
- OPENSTATUS: 'O' offen, ' ' ausgeglichen. EOPENSTATUS (Hauswährung offen).
- Beträge: AMOUNT/EAMOUNT (E = Hauswährung) ; JPTYPE1..4 + JPAMOUNT1..4 + JPDETAILS1..4 = Zahlarten-Aufteilung (bis 4 Zahlarten, Reihenfolge 1=Hauptzahlart, 2=Gegenseite, 4 = Rückgeld "ZURÜCK" laut Test); JTAX1..4, JGROSS1..4, ETAXA1..4 = Steuer-/Brutto-Sätze (99.99 = Platzhalter/nicht benutzt); ST_DISCOUNT.
- Storno: VOID (char1), JVINVNO/JVINV_DATE/JVPOSNO = Verweis auf Gegenbeleg, VOIDREASON, VOIDMETHOD.
- Weitere: JMATCH char(9) = Kurzbezeichnung (bei Buchungen Buchungsart-Text; bei Storno '*'+Nr+'/'+Alt), JADDRESS/JADDRESS2 (mediumtext, Adresse; bei Buchungen JADDRESS2 = jbtext), GUEST (Rechnungsempfänger), GUESTCODE, NATION2, SUPPLI, PROJECT, ARTICLE, ROOM, DUEDAYS, DUEDATE, AUTOPAY, DOCNUM, FACTURA, BOARDTYPE, MESSAGE/SIGNATURE (Fiskalsignatur), USER, USER02, RUSER04/05, CDATE/WDATE, PKEY.
- JOURNAL char(2)/JOURNALNO decimal(8)/JOURNALPNO decimal(12) = Journalzuordnung (Abrechnungsperiode / laufende Nummer).
- Indizes: PK(ORG,FIRM,IDENT,JNUMBER); LKEY, JDAYNO, JBLOCKNO, JOURNAL(JOURNAL,JOURNALNO), WDATE, POSD, JINV_DATE, JINVNO, JOURNALPNO, GUEST. Zeichensatz utf8mb3_bin (case-sensitiv), char-Felder mit Leerzeichen-Padding (Reg 10 Zeichen rechtsbündig mit Leerzeichen!).
- Quelle: docker/pms-dev/sql/create_table_s_jhead.sql; Migrationen 20190827, 20190909, 20211216.

### 3.2 s_journal (Position/Buchungszeile; PKEY AUTO_INCREMENT, kein echter Primärschlüssel)
- ORG,FIRM,IDENT,JNUMBER (Beleg), REG, JTYPE ('' Artikel, 'P' Zahlung/Realkonto, 'S' Split, 'C' Zahlung (alt), 'M' Umbuchung), JSUBTYPE ('1' Übernachtung, '2' Zusatzleistung, '3' Inklusiv), JSWITCHCD ('X' = Soll/Haben vertauscht), JBEN_DATE (Leistungsdatum; 0000-00-00 = noch nicht erbracht/Gästekonto), JREAL_DATE (tatsächliches Buchungsdatum), ROOM, JSELECT (Markierung für Teilabrechnung), JOURNAL/JOURNALNO/JOURNALPNO, JPOSNO, JINVNO, JDAYNO, JQUANTITY decimal(7), ARTICLE, ARTD1 (Text 50), PRICEA, AMOUNT (Belegwährung), CURRENCY, JDISCOUNT %, EPRICEA/EAMOUNT/ECURRENCY (Hauswährung), EROUND (Rundungsdifferenz), ETAXA (Steuerbetrag Hauswährung), JTAX (Satz), VAT char(2) (MwSt-Code), ARRIVALS/OVERNIGHTS/PAXINROOM (Statistik), JBUILDER ('0' Internet, '1' System/Auto, '2' System-MwSt-als-Artikel, '6' Benutzer), JSTATE, JINV_DATE, ACCOUNT_J (Konto/Erlös), ACCOUNT_C (Gegenkonto), JBTEXT char(30) (Buchungstext), JREFNO char(8) (Referenz/Autopay), EOPEN (offener Betrag, Hauswährung), MAINROW, POSITION, USER, CDATE, WDATE.
- Indizes: IDENT, JPOSNO, JOURNAL(JOURNAL,JOURNALNO,JOURNALPNO,JTYPE,JBEN_DATE,JBUILDER), JDAYNO, ACCOUNT(ACCOUNT_J,JOURNAL,JOURNALNO — Migration 20231027 geändert), REG, EOPEN, jben_date (20200602), jinv_date (20200718), MAINROW, ISOPEN.
- Vorzeichen: Realkonto-Zeilen (JTYPE P) haben das Gegenvorzeichen zur Sachkonto-Zeile, so dass Σ(P) – Σ(nicht P) = 0 je Beleg (Saldo über readAccount: P=+1, sonst -1).
- Quelle: create_table_s_journal.sql.

### 3.3 s_accpa (Buchungsvorlagen) und s_dta
- Siehe F-BIL-015 / F-BIL-031; s_dta = (ORG,FIRM,JREFNO,JBEN_DATE,PKEY): DISABLE, JOURNAL, JPOSNO, JINVNO, AMOUNT, CURRENCY, JBTEXT1..4 (27 Z.), SUPPLI, ACCOUNTN, BANKCODE, ACCOUNT, BIC, IBAN, JINV_DATE – SEPA-/DTA-Zahlungsvormerkung, praktisch unbenutzt.

### 3.4 c_number (Nummernkreise)
- PK (POOL, FORM, FIELD); NNUMBER decimal(20,6), ANUMBER char(20), NNUMBER2..6 decimal(12), SIGNATURE3..6 char(172) (Fiskalsignatur je Zähler), DELETE, USER, WDATE, CDATE. `readNumber(field)`: Suchreihenfolge Pool+Form -> Pool -> Form -> global (4 Lesezugriffe).
- Zähler-Fields: `journalno` (ANUMBER[0..1]=Journal, NNUMBER=Journalnr, NNUMBER2=Journal-Positionsnr); `pos-<pos>` (NNUMBER = Rechnungsnr, NNUMBER2 = Buchungs-Rechnungsnr (+50 Mio), NNUMBER3..6 = Sonderkreise, ANUMBER = Tagesnr/Schicht + Status 'C'); `znum-<pos>` (Z-Nummern ab 90 000 000); `gledger` (ANUMBER = Cutoff-Datum); `accexport` (Exportspanne); `debtor` (zentral, shared: Debitorennummern); `datev` (Altname im alten Export).

### 3.5 c_code (Konfiguration) – relevante FIELD-Werte
- `account` (Kontenplan, CONTROL siehe F-BIL-032), `atransact` (Buchungsarten, F-BIL-005), `vat` (Basis-/Datumsstaffel MwSt, F-BIL-061), `vat2` (Skonto/Rabattkonto nach Satz), `exchange` (Kurse: CODE = Quell- + Zielwährung (je 3-4 Zeichen), CONTROL: Operator(1) Rate(13) Rundung(1)), `journal` (Journalnummer -> Monat, F-BIL-045), `posd` (POS, CONTROL[0..2] Tresor), `posstatus`, `germany/exclude` + `exclude2` (POS-Listen fiskalische Ausnahme), `germany3/l_ustid` (USt-Id der Firma), `payprov` (Zahlungsanbieter -> Gegenkonto), `zugferd` (BT-Overrides), `receipt` (Belegtypen; CONTROL[32]='Z' = ZUGFeRD), `creditdeb` (Anzeigetexte C/D), `datev`/`datev_imp` (API, Rückimport), `accexport` und `accexportk` (Exportkonfiguration).
- accexport-Schlüssel: `frequenz`, `abgrenzung`, `sqlfilter`, `jbtextsql`, `jbtextsum`, `jbtextguest`, `beleg1`, `beleg2`, `beleglink`, `kost2journal`, `debitor`, `debitorfeld`, `detail`, `summierung`, `prefix`, `offset`, `datev` (Berater,Mandant,Länge).
- c_code.CODE char(15), CONTROL char(200) – festbreite, positionsbasierte Konfiguration ohne Schema (Offsets s. o.); Beschreibung in c_code_d (je Sprache).

### 3.6 Firma (s_firm) – buchhaltungsrelevante Felder
ORG/FIRM, ORGC/FIRMC (zentrale Gast-Firma), TIMEZONE, INVNO_ST ('Y' = Buchungsbelege eigener Rechnungsnummernkreis +50 Mio), ACCOUNT_P (Anzahlungskonto), ACCOUNT_C (Forderungs-/Kreditkonto), ACCOUNT_CA (Barkonto), SIGCREATE ('6' = Deutschland-Fiskal, Schichtende-Regeln), BILLMARK, Adress-/Bankfelder ADDR2..4, EMAIL, PHONE, FAX, BANK, BANKCODE (=BIC!), ACCOUNT (=IBAN!). Reservierung (`s_reser`): PINAD/PINAD1..3/PINAD1D..3D/PINADC (Anzahlung gesamt/Raten/Fälligkeit/Währung), CREDITOPEN/CREDITC/CREDITDUE (offene Forderung), REGCODE (Stelle 1: '2' = Reservierung), JNUMBER (Zähler für Rechnungen; >= 9980 reserviert).

### 3.7 Auffälligkeiten (Daten)
- Beträge als DECIMAL(13,2) (Cent-genau), Währungsumrechnung mit gerundeten Zwischenwerten; Steuer wird in Hauswährung (ETAXA) je Zeile mitgeführt, nicht nur im Kopf.
- Invertierte/ungewöhnliche Flags: `JSWITCHCD`='X' = Vorzeichenumkehr; account CONTROL[45]='N' = "nicht drucken" (negativ formuliert); `DISABLE`/`DELETE` als Zeichen; Realkonto-Typ als 'R', Sachkonto als Leerzeichen; Vorzeichen hängt vom Kontotyp ab (Realkonto-Faktor -1).
- Mehrere Bedeutungen derselben Spalte: `JBLOCKNO` (Bezug eines Ausgleichsbelegs oder Z-Nummer), `JINVNO` >= 50 000 000 (eigener Kreis), `JMATCH` (Kurzbezeichnung/Storno-Verweis), `ANUMBER` (Datum+Schicht+Status 'C' an Position 12).
- Datumswerte '0000-00-00' als "leer" (MariaDB-strict-Problem im Neubau), Reg als 10-stellig linksbündig mit Leerzeichen, GUEST_I ebenfalls (CHAR-Vergleiche mit Padding).
- `s_journal` hat keinen Primärschlüssel (nur UNIQUE PKEY), Beleg-Positionen ohne Foreign Key; Mandant als (ORG,FIRM)-Spaltenpaar zusätzlich zur Haus-DB.

## 4. Schnittstellen / Jobs

| Schnittstelle | Richtung | Format/Weg | Quelle |
|---|---|---|---|
| DATEV Buchungsstapel | Export | EXTF-CSV (Format 700/21 V10) je Monat, `;`, Dezimalkomma, UTF-8 | datevExport.php |
| DATEV Debitoren | Export | EXTF-CSV (700/16 V5) | datevExport.php:714ff |
| DATEV Paket | Export | datev.zip mit allen EXTF* (Chilkat) | datevExport.php:947 |
| DATEV Connect (API) | Export | OAuth2/PKCE, EXTF-Import, Belegbilder, DXSO-Jobs; Log `t_accountingexportlog` | DatevAPI.php, api.php |
| DATEV Rückimport | Import | XML (OPPAYMENT) aus Ordner -> Zahlungsbuchungen | export.php:2741 |
| SAP/Infoma/Helios | Export | Varianten desselben Exports | lib/export/{sap,infoma,helios} (nicht analysiert) |
| XRechnung (CII) | Export | CII-XML (XRechnung 3.0/EN 16931, Peppol-Prozess) | XRechnung.php |
| ZUGFeRD | Export | PDF mit eingebettetem factur-x.xml (manueller Bytebau) | XRechnung.php:780 |
| UBL | Export | ungenutzt | XRechnung.php:945 |
| Berichte | Ausgabe | Stimulsoft-Reports `s_acc*`, `jreport`, `jreportp`, `jreportg`, R_INVOICE01 | a_reports |
- Cron/Scheduler: Der DATEV-Export (Frequenz, Zeitspanne) und Rückimport sind für externe Scheduler gedacht, die Controller-Actions direkt aufrufen (CLAUDE.md des Altsystems: cron.ini größtenteils unbenutzt); konkrete Jobdefinition nicht im Code. Schichtende, Journalabschluss und Gästekonto-Lauf sind manuell.
- Protokolle: logs/datevexport.log, logs/datevReimport.log, logs/<firma>_datev_import.log, logs/datev_api.log.

## 5. Schwächen / Fehler im Altsystem

1. **Keine Unveränderbarkeit (GoBD)**: Journalzeilen werden bei Storno **verändert** (Original JSTATE '9', EOPEN=0; `s_jhead.JVINVNO` etc.), Zeilen sind updatebar, kein Hash/Kettung; DATEV `accexport`-Zähler überschreibbar; Cutoff-Datum frei änderbar ohne Prüfung (F-BIL-054).
2. **Storno ohne Transaktion/Fehlerbehandlung** (Kommentar im Code) – teilweiser Storno bei Abbruch; Zähler werden in `s_acc::book`, `voidInvoice`, `balanceForward`, `closePOS` vor Transaktionsbeginn bzw. mit `commit()` auch nach `rollback()` geschrieben (Muster `try{}catch{rollback} commit()`), dadurch inkonsistente Zählerstände (Lücken in Belegnummern, GoBD-relevant).
3. **Dreifach duplizierte Nummernlogik** (s_acc, s_journal, a_journal, InvoiceNumberHelper) mit verschiedenen Bedingungen (INVNO_ST), Sperren über Tabellen-/Dialog-Locks mit "read again"-Muster; Fehlersuche schwierig.
4. **Positionsbasierte CONTROL-Strings** (Offsets 0..89 im c_code): nicht typisiert, nicht validiert, jede Funktion kennt Offsets (Magic Numbers), Erweiterungen kollidieren (z. B. Offsets 47-54 nur als Kommentar bekannt). Doppelte Bedeutung (Offset 55-57 gleichzeitig `acgr` und `*NO`).
5. **Bugs/Auffälligkeiten**: Operator-Präzedenz in `logic()` (F-BIL-023); `setDataAction` ohne return bei "nicht gefunden"; `nameOldMonth` Schlüssel `CONTROl` und uneinheitliche Variablennamen; `a_accstock::gridAction` mit undefinierten Variablen; `mod_baseassd::exchange` mit vertauschten `str_replace`-Argumenten; fehlender Kurs liefert stillschweigend unveränderten Betrag; `bookAction`/`check` – `$code` in check kann undefiniert sein (`$code['CONTROL']` nach Konto-Prüfung); Forderung/Anzahlung können durch parallele Bearbeitung der Reservierung driften (Lock nur während book).
6. **SQL-Injection-Risiken**: String-Konkatenation in `AccountLoader::loadPaymentType`, `s_acc::book` (ACCOUNT_J-Kriterien aus POST-Daten, Z. 1740), `readDepositRecords`, `readGuestRecords`, `getKeysOfReservationsAffectedByNewCuttoff` (Datumswerte), XRechnung `$qr` (Z. 251); DATEV-Export führt in c_code gespeicherte SQL-Fragmente aus (`sqlfilter`, `abgrenzung`, `jbtextsql`) und `eval`t PHP aus c_code (`zugferd`-Overrides; Schutz nur durch SaferEval).
7. **Sicherheit/Geheimnisse**: DATEV-Zugangsdaten und Refresh-Token im Klartext in c_code; OAuth-State inkl. Client-Secret in Dateien im Webroot (`datev_oauth.json`, `datev_token.json`); Windows-Pfade und Beispiel-Zugangsdaten in Testskripten; Exportdateien (EXTF, XML, ZIP) liegen im öffentlich erreichbaren Pfad `public/pub/images/icons/...`, werden bei Start gelöscht, Namen vorhersagbar; Rechtsprüfung (Rollen) fehlt in fast allen AJAX-Aktionen (nur `U_VOID`, `U_POSSAFE`); `an_helper`-Aktionen mit festen Test-Filtern aus dem Produktivcode erreichbar.
8. **DATEV-Export kundenspezifisch**: Beraternummer-Default hartkodiert, Zeitzone Europe/Berlin hartkodiert, kein BU-Schlüssel (Steuer nicht exportiert), UTF-8 statt Windows-1252, nur Format-Version 10 (Buchungen) / 5 (Debitoren) -> DATEV-Formatprüfung nicht gesichert; Dubletten-Verhalten (gleiche Spanne am gleichen Tag erneut) liefert dieselben Dateien, aber Debitorennummernvergabe wird nicht zurückgerollt.
9. **E-Rechnung**: BT-5 (EUR), Länder (DE), Verkäufer-Stadt (ganze ADDR4-Zeile), Befreiungsgrund (§ 4 Nr. 18 UStG), Verkäufer-Name = Hausname (keine Rechtsform/Handelsregister, BT-30), Einheit "XPP"; Rechnungs-PDF-Sprache hart 'E'; XML-Vorlage fehlt in der Kopie; Chilkat-Abhängigkeit (kommerziell); Handgebautes PDF (kein PDF/A-3-Konformitätsnachweis, XMP fehlt); `createZugferdInvoiceFromFilter` existiert nicht (tote Aufrufer); Dateien im Webroot; Leitweg-ID aus freiem Gastfeld `USER13`; UBL-Variante ungetestet und duplizierter Code (~550 Zeilen).
10. **Mehrfachimplementierung** der Exporte (DATEV/SAP/Infoma/Helios = Copy&Paste, ~1000 Zeilen je Export).
11. **Währungslogik**: Hauswährung global (`c_genera.currency`), Beträge in Belegwährung + Hauswährung doppelt gespeichert; keine historischen Kurse je Beleg außer EAMOUNT; Rundungsdifferenz EROUND separat.
12. **Datenmodell**: Doppeltes Statusmodell (JSTATE alt vs. JournalHead-Konstanten neu: '3' und '4' vs. '9'), 'TRANSACT'-Codes als Magic Strings, JTYPE-Buchstaben ohne Enum, ORG/FIRM-Paar statt Mandantentrennung.

## 6. Empfehlung Neubau

Zuschnitt (Laravel 13, Haus-DB `pms_house_<id>`, GoBD):
1. **Entities** (Haus-DB): `accounts` (Konto: number, name, type ENUM real|nominal, is_cash/prepayment/receivable-Rolle statt Offsets, default_vat_code_id, export_account_number, export_group ENUM, include_in_export bool, open_item bool, settlement_account_id), `booking_types` (Buchungsart: code, label, direction ENUM debit|credit, default_main_account_id, default_offset_account_id, allowed_main_accounts (Pivot), allowed_offset_accounts (Pivot), field_flags JSON oder Spalten (date_editable, ref_editable, supplier_required, article_mode …), pos_restriction, counter_sequence_id, open_status), `vat_codes` + `vat_rates` (valid_from, rate, category S|E|O|Z, exemption_reason), `currencies` + `exchange_rates` (valid_from, rate, rounding), `number_sequences` (Rechnungsnummer je Kasse/Typ, Journalnummer, Z-Nummer; mit Row-Lock, gap-less, Jahres-/Perioden-Reset), `journal_periods` (statt journalno/c_code 'journal': Perioden mit Status offen/geschlossen), `ledger_entries` (Kopf `entries`/Positionen `entry_lines`: Betrag in Cent + Währung + Haus-Cent, VAT-Betrag, Konto, Gegenkonto, Leistungsdatum, Buchungsdatum, source ENUM, immutable), `invoices` (Rechnung als eigener Aggregat, hier nur Verknüpfung), `reservation_balances` (Anzahlung/Forderung als **abgeleitete** Salden aus Journal statt Spalten in s_reser), `booking_templates` (s_accpa -> pro Benutzer/Haus), `cash_shifts` (statt pos-ANUMBER: Kasse, Schichtnr, Datum, Status offen/zu, Z-Nummer), `guest_ledger_cutoffs` + `guest_ledger_runs`.
2. **GoBD-Prinzipien**: append-only Journal (keine Updates/Deletes; Korrektur nur als Gegenbuchung/Stornobeleg mit Verweis, Original behält Status 'storniert' nur als **abgeleitete** Sicht); Periodenschluss sperrt Buchungen mit Datum <= Cutoff zentral (ein Service, nicht in jeder Maske); Hash-Kette je Beleg optional; vollständiges Audit-Log (10 Jahre).
3. **Services/Actions**: `PostLedgerEntry` (einzige Schreibstelle fürs Journal, Transaktion + Nummernvergabe + Saldo-Update), `ReverseLedgerEntry` (Storno), `CloseCashShift`, `ClosePeriod`/`CarryBalanceForward`, `RunGuestLedgerCutoff`, `ResolveVat` (zeitabhängig), `ConvertCurrency`, `NumberSequenceService` (DB-Sperre, Wiederholbarkeit), `AccountBalanceQuery`, `OpenItemService` (Teilausgleiche möglich), `Export\DatevExporter` (Strategie), `EInvoice\EInvoiceBuilder`.
4. **DATEV**: Neuimplementierung als konfigurierbare Pipeline mit eigener Konfigurationstabelle (statt c_code accexport), BU-Schlüssel-Option, Windows-1252, aktuelle Formatversion, Export-Protokoll/-Historie mit Prüfsummen und "bereits exportiert"-Markierung je Buchungszeile (statt Zähler mit Positionsbereich), Dry-Run/Vorschau; API-Zugang (OAuth) mit verschlüsseltem Secret-Store. Ob eine DATEV-Connect-Integration (Phase später) nötig ist, mit Alex klären. SAP/Infoma/Helios nur bei konkretem Kunden bedarf als weitere Exporter.
5. **E-Rechnung**: Bibliothek nutzen (z. B. horstoeko/zugferd bzw. easybill/zugferd-php, das PDF/A-3 + XMP erzeugt) statt Byte-Surgery; Rechnungsmodell (Verkäufer, Käufer inkl. Leitweg-ID als Feld am Kunden, USt-Kategorien, Zahlungsbedingungen) sauber im Datenmodell, BT-Mapping als Code (Mapper-Klasse) statt eval-Overrides; Validierung gegen KoSIT-Validator in CI. Nur CII (XRechnung 3.x/Factur-X) zunächst, UBL nur bei Peppol-Bedarf.
6. **Weglassen/Zusammenfassen**: Seite 3 Offene-Posten-Grid, `createDta`, `m_auto` (Dokumente -> eigener Bereich), UBL-Duplikat, doppelte `exchange`-Implementierung, Test-Aktionen in an_helper, alte Datei datevFulda.txt, c_code-String-Konfiguration insgesamt.
7. **Roadmap-Zuordnung** (11 Phasen, ROADMAP.md): Konten/Buchungsarten/Steuersätze/Nummernkreise/Journalmodell -> Phase mit Rechnungs-/Folio-Fundament (Phase 1 liefert laut CLAUDE.md "Rechnungen unveränderlich"); Kasse/Schichten/Z-Nummer + Fiskal -> eigene Kassenphase; Buchungsmaske, Vorlagen, Monatsabschluss, Gästekonto -> Buchhaltungs-/Finanzphase (Rolle Buchhaltung); DATEV + E-Rechnung -> Export-/Compliance-Phase. Genaue Phasennummern beim Zusammenführen aus ROADMAP.md übernehmen (hier nicht gelesen).
8. **Rechte**: Rollen Admin/Rezeption/Housekeeping/Buchhaltung -> Buchung/Storno/Periodenabschluss/Export nur Buchhaltung+Admin, Policy je Aktion (statt Maskenzugriff), Storno-Recht separat, Cutoff-Änderung nur Admin mit Audit.

## 7. Offene Fragen an Alex

1. Wird die **manuelle Buchungsmaske** (s_acc: Konto/Gegenkonto frei buchen, Split, Vorlagen, Lieferanten/Autopay) im Neubau gebraucht, oder reicht ein kleiner Kern (Anzahlung/Zahlung/Forderung/Ausgleich)? Lieferanten-Buchungen/Zahlungsträger (s_dta) – ja/nein?
2. Welche **Kunden/Häuser** brauchen DATEV (Berater/Mandant, Format, Frequenz, Debitoren-Modus)? Reicht Dateiexport oder wird die DATEV-Connect-API (Upload, Belegbilder) gebraucht? Rückimport offener Posten (OPPAYMENT-XML) – wird das noch genutzt?
3. Brauchen wir SAP-, Infoma- und Helios-Export weiter (Kunden)?
4. **Kontenplan**: Gibt es einen Standardkontenrahmen (SKR03/SKR04) oder bleibt der Plan je Haus frei? Wie werden Forderungs-/Anzahlungs-/Barkonto bestimmt (Firma-Felder ACCOUNT_C/P/CA)?
5. **Umsatzsteuer**: Welche Sätze/Kategorien sind nötig (19/7 %, befreit, nicht steuerbar, Auslandsgäste; City-Tax als durchlaufender Posten)? Der Befreiungsgrund § 4 Nr. 18 UStG im E-Rechnungs-Default – gilt generell?
6. **Journal-/Monatsabschluss**: Soll es Journalnummern/-perioden (Monat) weiter geben (a_journal, Saldovortrag Typ 36, Journalmonat-Namen), und wie genau soll der Gästekonto-Cutoff (Periodenabgrenzung) fachlich laufen?
7. **Kassen/Schichten**: Gelten fiskalische Sonderregeln (SIGCREATE 6, `germany/exclude`, Z-Nummern ab 90 000 000) im Neubau (TSE-Anbindung), oder ist die Kasse außerhalb des MVP?
8. **Beleg-Nummernkreise**: Pro Kasse/Haus/Jahr? Eigener Kreis für Buchungsbelege (+50 000 000) und Sonderzähler 3-6 – welche realen Anwendungsfälle?
9. **Storno**: Storno nur als Gegenbeleg (GoBD)? Darf eine bereits an DATEV exportierte Buchung noch storniert werden (Sperre nach Export)?
10. **E-Rechnung**: Pflicht ab wann/für welche Kunden (B2B, Behörden mit Leitweg-ID)? Format XRechnung CII ausreichend, ZUGFeRD-Profil (EN16931 vs. XRechnung)? Wer pflegt Leitweg-ID/Käufer-USt-Id (heute freie Gastfelder USER13/USER14)?
11. **Währungen**: Mehrwährungsbetrieb nötig (Ungarn-Kurse, HUF-Rundung im Altcode) oder nur EUR?
12. Soll die Anzahlungs-/Forderungs-Abstimmung (s_reser.PINAD/CREDITOPEN, Mahnwesen/Fälligkeit) im Neubau neu entworfen werden (abgeleitete Salden)?

## Nicht im Detail analysiert

- Views (HTML/JS) der Masken: `views/s_acc`, `views/s_journal`, `views/a_journal`, `views/a_jpos`, `views/s_gledger`, `views/a_accstock`; zugehörige JS (`javascript/src/...`, z. B. cashDialog/reservationDialog erwähnen DATEV).
- `lib/export/{sap,infoma,helios}/*` und `lib/export/fairmas` (nur Hinweise im Kopfkommentar gelesen).
- `controllers/export.php` außer DATEV-Rückimport (Zeilen 2716-3365 nur überflogen, Schwerpunkt 2741-2990); `controllers/api.php` DATEV-Callback nur überflogen.
- `models/mysql/mysql_s_jheadmodel.php`, `mysql_s_journalmodel.php`, `mysql_s_accpamodel.php` (Methoden wie `journalSearch`, `getPageRows`, `readAccountTotalCurrency`, `updateStatus`, `insertDataSet`).
- `models/mod_f_rb.php` (Preisfindung `invoiceGetPrice`, `invoiceSplitTax`, `getVatCodeList`), `CBill`/`BillingResult` (Rechnungserstellung, Gästekonto-Abrechnung: Bereich Rechnung/Kasse), `ReservationsHelper` (updateJheadTable/updateJournalTable), `LockHelper`.
- `lib/accounting/XRechnung.php` Zeilen 800-940 (PDF-Bytebau, Rest) und 945-1487 (UBL) nur überflogen.
- `lib/fiscal/*` (TSE/DSFinV-K, Fiskalisierung je Land), `controllers/s_eod.php` (Tagesabschluss), `controllers/s_cash.php`, `controllers/an_helper.php` (xrechnungBay-Altfassung 441ff, Testaktionen).
- Tests unter `tests/lib/export/*`, `tests/controllers/a_jpos/*`, `tests/lib/accounting/*` (nur als Funktionshinweis; nicht gelesen).
- Migrationen: nur die genannten Indizes/Tabellen; Schema-Datei `staging/db/alter.sql` nicht gelesen (Struktur aus `docker/pms-dev/sql/*.sql`).
