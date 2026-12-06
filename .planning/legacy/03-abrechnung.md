# 03 – Abrechnung, Rechnung, Kasse, Zahlungen, Fiskal (zusammengeführt aus 5 Teilanalysen)

Teile: A Buchhaltung · B Rechnung · C Kasse · D Zahlungen · E Fiskal. Jeder Teil folgt der Gliederung aus _AGENT-BRIEF.md.


---

## Teildokument A – Bereich 03 Abrechnung / Buchhaltung (Kürzel BIL)

Status: Teil 1 (Abschnitt 2a: Buchungsmaske s_acc + Journal/POS/Gledger) geschrieben; weitere Abschnitte folgen unten.
Quellen: nur gelesen, nichts ausgeführt. Keine Kundendaten/Zugangsdaten übernommen.
Konvention Quelle: `datei:zeile` relativ zu `/home/pi/pms-legacy`. "CONTROL[n]" = 0-basierter Offset im festbreiten c_code.CONTROL-String.

### 1. Überblick

Die Buchhaltung des Alt-PMS ist ein Doppel-Journal auf den Tabellen `s_jhead` (Kopf je Beleg) und `s_journal` (Positionen) plus Kontenplan und Buchungsarten, die als Codes in `c_code` (FIELD `account`, `atransact`) mit festbreiten CONTROL-Strings liegen. Es gibt drei Wege, Journalzeilen zu erzeugen: (a) die manuelle Buchungsmaske `s_acc` (Buchungsart + Konto1/Konto2 + Betrag, optional *SPLIT), (b) die Rechnungs-/Kassenlogik (CBill, außerhalb dieses Bereichs), (c) die neuere, saubere Bibliothek `lib/accounting/*` (Zahlungen/Anzahlungen). Darauf setzen Journalabschluss (a_journal: neue Journalnummer + Saldovortrag), Schichtende (a_jpos), Gästekonto-Cutoff (s_gledger), Konten-Saldoübersicht (a_accstock), der DATEV-Export (EXTF-CSV + optional DATEV-API/Rückimport) und die E-Rechnung (XRechnung/ZUGFeRD) auf.

Beteiligte Dateien:
- Controller: `controllers/s_acc.php` (2523 Z.), `s_journal.php` (809), `a_journal.php` (611), `a_jpos.php` (284), `s_gledger.php` (439), `a_accstock.php` (123); `controllers/m_auto.php` ist KEINE Buchungsautomatik (siehe F-BIL-086).
- Models: `models/mod_journal.php` (CJournal, Rechnungspositions-Grid in Reservierung/Kasse), `models/mod_auto_entry.php` (AutoEntry = Dokumentanlage), `models/mod_assd.php` (readNumber, exchange, getAccstockData, readAccount), `models/mod_f_rb.php:8304` (getJtax).
- Lib: `lib/accounting/*` (Account, AccountLoader, FirmAccountingSettings, InvoiceNumberHelper, JournalNumberHelper, JournalEntry/-Builder/-Writer, JournalHead, JournalRecord, PrepaymentProcessor, TransactionType/-Loader, VatRateProvider, AccountingServiceProvider, XRechnung), `lib/export/datev/{datevExport,DatevAPI}.php`.
- Weitere Export-Varianten (gleiche Logik dupliziert): `lib/export/{sap,infoma,helios}/*` (nur grob), `lib/export/fairmas` (nicht Buchhaltung).
- Views: `views/{s_acc,s_journal,a_journal,a_jpos,s_gledger,a_accstock}` (Layout-/Masken-HTML, nicht im Detail gelesen).
- Doku: `docs/xrechnung_bt_mapping.md`, `datevFulda.txt` (alte Vorgängerversion des DATEV-Exports als Klasse `datev`, nicht mehr aktiv).
- Tabellen: `s_jhead`, `s_journal`, `s_accpa` (Buchungsvorlagen), `s_dta` (Zahlungsträger-Vormerkung, nur halb implementiert), `c_number` (Nummernkreise), `c_code`/`c_code_d` (Konten, Buchungsarten, Journalmonate, accexport-Konfig), `t_accountingexportlog` (DATEV-API-Log, Migration 20260127).

### 2. Funktionskatalog

Gemeinsame Rollen/Rechte-Hinweise: Die Controller erben `CPMSAjaxController`; Rechte kommen über Maskenzugriff (Menü/Form-Berechtigung, nicht in diesen Dateien) und einzelne User-Flags: `U_VOID` (Storno erlaubt), `U_POSSAFE` (Tresor/POS wechseln, a_jpos), `canUserSwitchPos()`. Eine eigene Rollenprüfung innerhalb der Aktionen fehlt fast überall (siehe Abschnitt 5).

#### 2a. Manuelle Buchungsmaske (s_acc)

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

#### 2b. Konten und Buchungsarten (Stammdaten, kein eigener Controller sichtbar)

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

#### 2c. Journal-Auswertung, Storno, Abschluss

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

#### 2d. Gästekonto (Guest Ledger)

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

#### 2e. Neue Buchungsbibliothek (lib/accounting)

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

#### 2f. Rechnungspositions-Grid (mod_journal / CJournal)

**F-BIL-062 Positionsgrid füllen (CJournal::getGridData/processJournalGrid)**
- Aus `s_journal` der gewählten Rechnung (JNUMBER) werden Positionen mit leerem JTYPE (Artikel) oder JSUBTYPE+JTYPE='P' ins Arbeitsgrid `w_journal` kopiert (Menge SQUANTITY = JQUANTITY, Datum = JREAL_DATE falls gesetzt sonst JBEN_DATE, Sortierung SORDER 1 = mit Datum, 2 = ohne). Für nicht abgerechnete Rechnungen wird der Preis neu ermittelt (`invoiceGetPrice`) wenn Artikel keine Preiseingabe erlaubt (INP_PR nicht Y/X) oder Preis 0, und die Beschreibung auf den Artikeltext zurückgesetzt wenn Eingabe nicht erlaubt. Sortierung: JNUMBER, Datum, Artikel, Raum; Zeilen ohne Datum ans Ende (außer Kasse). Quelle: mod_journal.php:50-216 (Z. 130-200 teilweise gelesen).

**F-BIL-063 Position hinzufügen (CJournal::addRecord)**
- Neue Zeile `JBUILDER`='6' (Benutzer), JDISCOUNT 0, Datum: aktueller Tag der Firma (Zeitzone) – oder bei `jdayno`>0 der Schichttag des POS –, aber nicht vor Anreise (sonst Anreisedatum); Kasse mit jdayno<0: heute + jdayno Minuten ("Leistungsdatum nach Mitternacht"); Markierung JSELECT = Firma.BILLMARK wenn Anreise erreicht; Menge default 1; Artikel optional (-> changeArticle). Quelle: mod_journal.php:231-325.

**F-BIL-064 Artikel ändern (CJournal::changeArticle)**
- Setzt aus Artikelstamm: Preis (`invoiceGetPrice`), Text (`getartd`), Übernachtungen (pax-Raum -> Zahl, oder PAXINROOM bei `roomjourna`='Y' und JBUILDER 1, sonst Artikel.OVERNIGHTS), ACCOUNT_J (Erlöskonto), JREFNO = ARGR2 (Artikelgruppe 2), VAT, JTAX (zeitabhängig nach Leistungsdatum, heute wenn leer), JSUBTYPE: ST_INCL+AR01 gesetzt = '3' (Inklusivleistung), OVERNIGHTS=0 = '2' (Zusatzleistung), sonst '1' (Übernachtung); ARRIVALS=0 wenn OVERNIGHTS=0; AMOUNT = round(Menge * Preis * (1-Rabatt/100), `roundd`). Unbekannter Artikel: Felder leeren. Quelle: mod_journal.php:349-443.

**F-BIL-065 Menge ändern (CJournal::changeJQuantity)** – JQUANTITY=val; SQUANTITY (zu berechnende Menge) wird nie größer als JQUANTITY (positiv) bzw. nie "negativer" (negativ); AMOUNT = round(SQUANTITY*Preis*(1-Rabatt/100)). Quelle: mod_journal.php:445-499.

**F-BIL-066 Leistungsdatum ändern (CJournal::changeJbenDate)** – setzt JBEN_DATE (leer -> 0000-00-00); bei Artikel ohne feste Preiseingabe wird bei Datumswechsel Steuer und Preis neu berechnet (nur offene, nicht-view Rechnung). Quelle: mod_journal.php:587-625.

**F-BIL-067 Spaltenfärbung/Editierbarkeit (processColumnsColouring)** – Blau (#0000FF) = editierbar, Dunkelblau (#000080) = gesperrt (view-Modus oder Rechnung bereits abgerechnet `JSTATE`!=''). Regeln: Spalte 1 immer; 2/5/6 bei JAUTO='M' oder JBUILDER>5 (außer JBUILDER 2); 3 ebenso; 7 (Text) wenn Artikel INP_DE='Y'; 8 (Nächte) wenn Artikel OVERNIGHTS!=0; 9 (Preis) wenn INP_PR in (Y,' ') und JBUILDER != 2 und (JAUTO M oder JBUILDER > Default-jbuilder); 10 (Rabatt) wenn INP_DI > 'R'. Quelle: mod_journal.php:501-585.

#### 2g. DATEV-Export (lib/export/datev/datevExport.php)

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

#### 2h. E-Rechnung (lib/accounting/XRechnung.php)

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

### 3. Daten

#### 3.1 s_jhead (Belegkopf; Schlüssel ORG,FIRM,IDENT,JNUMBER)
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

#### 3.2 s_journal (Position/Buchungszeile; PKEY AUTO_INCREMENT, kein echter Primärschlüssel)
- ORG,FIRM,IDENT,JNUMBER (Beleg), REG, JTYPE ('' Artikel, 'P' Zahlung/Realkonto, 'S' Split, 'C' Zahlung (alt), 'M' Umbuchung), JSUBTYPE ('1' Übernachtung, '2' Zusatzleistung, '3' Inklusiv), JSWITCHCD ('X' = Soll/Haben vertauscht), JBEN_DATE (Leistungsdatum; 0000-00-00 = noch nicht erbracht/Gästekonto), JREAL_DATE (tatsächliches Buchungsdatum), ROOM, JSELECT (Markierung für Teilabrechnung), JOURNAL/JOURNALNO/JOURNALPNO, JPOSNO, JINVNO, JDAYNO, JQUANTITY decimal(7), ARTICLE, ARTD1 (Text 50), PRICEA, AMOUNT (Belegwährung), CURRENCY, JDISCOUNT %, EPRICEA/EAMOUNT/ECURRENCY (Hauswährung), EROUND (Rundungsdifferenz), ETAXA (Steuerbetrag Hauswährung), JTAX (Satz), VAT char(2) (MwSt-Code), ARRIVALS/OVERNIGHTS/PAXINROOM (Statistik), JBUILDER ('0' Internet, '1' System/Auto, '2' System-MwSt-als-Artikel, '6' Benutzer), JSTATE, JINV_DATE, ACCOUNT_J (Konto/Erlös), ACCOUNT_C (Gegenkonto), JBTEXT char(30) (Buchungstext), JREFNO char(8) (Referenz/Autopay), EOPEN (offener Betrag, Hauswährung), MAINROW, POSITION, USER, CDATE, WDATE.
- Indizes: IDENT, JPOSNO, JOURNAL(JOURNAL,JOURNALNO,JOURNALPNO,JTYPE,JBEN_DATE,JBUILDER), JDAYNO, ACCOUNT(ACCOUNT_J,JOURNAL,JOURNALNO — Migration 20231027 geändert), REG, EOPEN, jben_date (20200602), jinv_date (20200718), MAINROW, ISOPEN.
- Vorzeichen: Realkonto-Zeilen (JTYPE P) haben das Gegenvorzeichen zur Sachkonto-Zeile, so dass Σ(P) – Σ(nicht P) = 0 je Beleg (Saldo über readAccount: P=+1, sonst -1).
- Quelle: create_table_s_journal.sql.

#### 3.3 s_accpa (Buchungsvorlagen) und s_dta
- Siehe F-BIL-015 / F-BIL-031; s_dta = (ORG,FIRM,JREFNO,JBEN_DATE,PKEY): DISABLE, JOURNAL, JPOSNO, JINVNO, AMOUNT, CURRENCY, JBTEXT1..4 (27 Z.), SUPPLI, ACCOUNTN, BANKCODE, ACCOUNT, BIC, IBAN, JINV_DATE – SEPA-/DTA-Zahlungsvormerkung, praktisch unbenutzt.

#### 3.4 c_number (Nummernkreise)
- PK (POOL, FORM, FIELD); NNUMBER decimal(20,6), ANUMBER char(20), NNUMBER2..6 decimal(12), SIGNATURE3..6 char(172) (Fiskalsignatur je Zähler), DELETE, USER, WDATE, CDATE. `readNumber(field)`: Suchreihenfolge Pool+Form -> Pool -> Form -> global (4 Lesezugriffe).
- Zähler-Fields: `journalno` (ANUMBER[0..1]=Journal, NNUMBER=Journalnr, NNUMBER2=Journal-Positionsnr); `pos-<pos>` (NNUMBER = Rechnungsnr, NNUMBER2 = Buchungs-Rechnungsnr (+50 Mio), NNUMBER3..6 = Sonderkreise, ANUMBER = Tagesnr/Schicht + Status 'C'); `znum-<pos>` (Z-Nummern ab 90 000 000); `gledger` (ANUMBER = Cutoff-Datum); `accexport` (Exportspanne); `debtor` (zentral, shared: Debitorennummern); `datev` (Altname im alten Export).

#### 3.5 c_code (Konfiguration) – relevante FIELD-Werte
- `account` (Kontenplan, CONTROL siehe F-BIL-032), `atransact` (Buchungsarten, F-BIL-005), `vat` (Basis-/Datumsstaffel MwSt, F-BIL-061), `vat2` (Skonto/Rabattkonto nach Satz), `exchange` (Kurse: CODE = Quell- + Zielwährung (je 3-4 Zeichen), CONTROL: Operator(1) Rate(13) Rundung(1)), `journal` (Journalnummer -> Monat, F-BIL-045), `posd` (POS, CONTROL[0..2] Tresor), `posstatus`, `germany/exclude` + `exclude2` (POS-Listen fiskalische Ausnahme), `germany3/l_ustid` (USt-Id der Firma), `payprov` (Zahlungsanbieter -> Gegenkonto), `zugferd` (BT-Overrides), `receipt` (Belegtypen; CONTROL[32]='Z' = ZUGFeRD), `creditdeb` (Anzeigetexte C/D), `datev`/`datev_imp` (API, Rückimport), `accexport` und `accexportk` (Exportkonfiguration).
- accexport-Schlüssel: `frequenz`, `abgrenzung`, `sqlfilter`, `jbtextsql`, `jbtextsum`, `jbtextguest`, `beleg1`, `beleg2`, `beleglink`, `kost2journal`, `debitor`, `debitorfeld`, `detail`, `summierung`, `prefix`, `offset`, `datev` (Berater,Mandant,Länge).
- c_code.CODE char(15), CONTROL char(200) – festbreite, positionsbasierte Konfiguration ohne Schema (Offsets s. o.); Beschreibung in c_code_d (je Sprache).

#### 3.6 Firma (s_firm) – buchhaltungsrelevante Felder
ORG/FIRM, ORGC/FIRMC (zentrale Gast-Firma), TIMEZONE, INVNO_ST ('Y' = Buchungsbelege eigener Rechnungsnummernkreis +50 Mio), ACCOUNT_P (Anzahlungskonto), ACCOUNT_C (Forderungs-/Kreditkonto), ACCOUNT_CA (Barkonto), SIGCREATE ('6' = Deutschland-Fiskal, Schichtende-Regeln), BILLMARK, Adress-/Bankfelder ADDR2..4, EMAIL, PHONE, FAX, BANK, BANKCODE (=BIC!), ACCOUNT (=IBAN!). Reservierung (`s_reser`): PINAD/PINAD1..3/PINAD1D..3D/PINADC (Anzahlung gesamt/Raten/Fälligkeit/Währung), CREDITOPEN/CREDITC/CREDITDUE (offene Forderung), REGCODE (Stelle 1: '2' = Reservierung), JNUMBER (Zähler für Rechnungen; >= 9980 reserviert).

#### 3.7 Auffälligkeiten (Daten)
- Beträge als DECIMAL(13,2) (Cent-genau), Währungsumrechnung mit gerundeten Zwischenwerten; Steuer wird in Hauswährung (ETAXA) je Zeile mitgeführt, nicht nur im Kopf.
- Invertierte/ungewöhnliche Flags: `JSWITCHCD`='X' = Vorzeichenumkehr; account CONTROL[45]='N' = "nicht drucken" (negativ formuliert); `DISABLE`/`DELETE` als Zeichen; Realkonto-Typ als 'R', Sachkonto als Leerzeichen; Vorzeichen hängt vom Kontotyp ab (Realkonto-Faktor -1).
- Mehrere Bedeutungen derselben Spalte: `JBLOCKNO` (Bezug eines Ausgleichsbelegs oder Z-Nummer), `JINVNO` >= 50 000 000 (eigener Kreis), `JMATCH` (Kurzbezeichnung/Storno-Verweis), `ANUMBER` (Datum+Schicht+Status 'C' an Position 12).
- Datumswerte '0000-00-00' als "leer" (MariaDB-strict-Problem im Neubau), Reg als 10-stellig linksbündig mit Leerzeichen, GUEST_I ebenfalls (CHAR-Vergleiche mit Padding).
- `s_journal` hat keinen Primärschlüssel (nur UNIQUE PKEY), Beleg-Positionen ohne Foreign Key; Mandant als (ORG,FIRM)-Spaltenpaar zusätzlich zur Haus-DB.

### 4. Schnittstellen / Jobs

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

### 5. Schwächen / Fehler im Altsystem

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

### 6. Empfehlung Neubau

Zuschnitt (Laravel 13, Haus-DB `pms_house_<id>`, GoBD):
1. **Entities** (Haus-DB): `accounts` (Konto: number, name, type ENUM real|nominal, is_cash/prepayment/receivable-Rolle statt Offsets, default_vat_code_id, export_account_number, export_group ENUM, include_in_export bool, open_item bool, settlement_account_id), `booking_types` (Buchungsart: code, label, direction ENUM debit|credit, default_main_account_id, default_offset_account_id, allowed_main_accounts (Pivot), allowed_offset_accounts (Pivot), field_flags JSON oder Spalten (date_editable, ref_editable, supplier_required, article_mode …), pos_restriction, counter_sequence_id, open_status), `vat_codes` + `vat_rates` (valid_from, rate, category S|E|O|Z, exemption_reason), `currencies` + `exchange_rates` (valid_from, rate, rounding), `number_sequences` (Rechnungsnummer je Kasse/Typ, Journalnummer, Z-Nummer; mit Row-Lock, gap-less, Jahres-/Perioden-Reset), `journal_periods` (statt journalno/c_code 'journal': Perioden mit Status offen/geschlossen), `ledger_entries` (Kopf `entries`/Positionen `entry_lines`: Betrag in Cent + Währung + Haus-Cent, VAT-Betrag, Konto, Gegenkonto, Leistungsdatum, Buchungsdatum, source ENUM, immutable), `invoices` (Rechnung als eigener Aggregat, hier nur Verknüpfung), `reservation_balances` (Anzahlung/Forderung als **abgeleitete** Salden aus Journal statt Spalten in s_reser), `booking_templates` (s_accpa -> pro Benutzer/Haus), `cash_shifts` (statt pos-ANUMBER: Kasse, Schichtnr, Datum, Status offen/zu, Z-Nummer), `guest_ledger_cutoffs` + `guest_ledger_runs`.
2. **GoBD-Prinzipien**: append-only Journal (keine Updates/Deletes; Korrektur nur als Gegenbuchung/Stornobeleg mit Verweis, Original behält Status 'storniert' nur als **abgeleitete** Sicht); Periodenschluss sperrt Buchungen mit Datum <= Cutoff zentral (ein Service, nicht in jeder Maske); Hash-Kette je Beleg optional; vollständiges Audit-Log (10 Jahre).
3. **Services/Actions**: `PostLedgerEntry` (einzige Schreibstelle fürs Journal, Transaktion + Nummernvergabe + Saldo-Update), `ReverseLedgerEntry` (Storno), `CloseCashShift`, `ClosePeriod`/`CarryBalanceForward`, `RunGuestLedgerCutoff`, `ResolveVat` (zeitabhängig), `ConvertCurrency`, `NumberSequenceService` (DB-Sperre, Wiederholbarkeit), `AccountBalanceQuery`, `OpenItemService` (Teilausgleiche möglich), `Export\DatevExporter` (Strategie), `EInvoice\EInvoiceBuilder`.
4. **DATEV**: Neuimplementierung als konfigurierbare Pipeline mit eigener Konfigurationstabelle (statt c_code accexport), BU-Schlüssel-Option, Windows-1252, aktuelle Formatversion, Export-Protokoll/-Historie mit Prüfsummen und "bereits exportiert"-Markierung je Buchungszeile (statt Zähler mit Positionsbereich), Dry-Run/Vorschau; API-Zugang (OAuth) mit verschlüsseltem Secret-Store. Ob eine DATEV-Connect-Integration (Phase später) nötig ist, mit Alex klären. SAP/Infoma/Helios nur bei konkretem Kunden bedarf als weitere Exporter.
5. **E-Rechnung**: Bibliothek nutzen (z. B. horstoeko/zugferd bzw. easybill/zugferd-php, das PDF/A-3 + XMP erzeugt) statt Byte-Surgery; Rechnungsmodell (Verkäufer, Käufer inkl. Leitweg-ID als Feld am Kunden, USt-Kategorien, Zahlungsbedingungen) sauber im Datenmodell, BT-Mapping als Code (Mapper-Klasse) statt eval-Overrides; Validierung gegen KoSIT-Validator in CI. Nur CII (XRechnung 3.x/Factur-X) zunächst, UBL nur bei Peppol-Bedarf.
6. **Weglassen/Zusammenfassen**: Seite 3 Offene-Posten-Grid, `createDta`, `m_auto` (Dokumente -> eigener Bereich), UBL-Duplikat, doppelte `exchange`-Implementierung, Test-Aktionen in an_helper, alte Datei datevFulda.txt, c_code-String-Konfiguration insgesamt.
7. **Roadmap-Zuordnung** (11 Phasen, ROADMAP.md): Konten/Buchungsarten/Steuersätze/Nummernkreise/Journalmodell -> Phase mit Rechnungs-/Folio-Fundament (Phase 1 liefert laut CLAUDE.md "Rechnungen unveränderlich"); Kasse/Schichten/Z-Nummer + Fiskal -> eigene Kassenphase; Buchungsmaske, Vorlagen, Monatsabschluss, Gästekonto -> Buchhaltungs-/Finanzphase (Rolle Buchhaltung); DATEV + E-Rechnung -> Export-/Compliance-Phase. Genaue Phasennummern beim Zusammenführen aus ROADMAP.md übernehmen (hier nicht gelesen).
8. **Rechte**: Rollen Admin/Rezeption/Housekeeping/Buchhaltung -> Buchung/Storno/Periodenabschluss/Export nur Buchhaltung+Admin, Policy je Aktion (statt Maskenzugriff), Storno-Recht separat, Cutoff-Änderung nur Admin mit Audit.

### 7. Offene Fragen an Alex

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

### Nicht im Detail analysiert

- Views (HTML/JS) der Masken: `views/s_acc`, `views/s_journal`, `views/a_journal`, `views/a_jpos`, `views/s_gledger`, `views/a_accstock`; zugehörige JS (`javascript/src/...`, z. B. cashDialog/reservationDialog erwähnen DATEV).
- `lib/export/{sap,infoma,helios}/*` und `lib/export/fairmas` (nur Hinweise im Kopfkommentar gelesen).
- `controllers/export.php` außer DATEV-Rückimport (Zeilen 2716-3365 nur überflogen, Schwerpunkt 2741-2990); `controllers/api.php` DATEV-Callback nur überflogen.
- `models/mysql/mysql_s_jheadmodel.php`, `mysql_s_journalmodel.php`, `mysql_s_accpamodel.php` (Methoden wie `journalSearch`, `getPageRows`, `readAccountTotalCurrency`, `updateStatus`, `insertDataSet`).
- `models/mod_f_rb.php` (Preisfindung `invoiceGetPrice`, `invoiceSplitTax`, `getVatCodeList`), `CBill`/`BillingResult` (Rechnungserstellung, Gästekonto-Abrechnung: Bereich Rechnung/Kasse), `ReservationsHelper` (updateJheadTable/updateJournalTable), `LockHelper`.
- `lib/accounting/XRechnung.php` Zeilen 800-940 (PDF-Bytebau, Rest) und 945-1487 (UBL) nur überflogen.
- `lib/fiscal/*` (TSE/DSFinV-K, Fiskalisierung je Land), `controllers/s_eod.php` (Tagesabschluss), `controllers/s_cash.php`, `controllers/an_helper.php` (xrechnungBay-Altfassung 441ff, Testaktionen).
- Tests unter `tests/lib/export/*`, `tests/controllers/a_jpos/*`, `tests/lib/accounting/*` (nur als Funktionshinweis; nicht gelesen).
- Migrationen: nur die genannten Indizes/Tabellen; Schema-Datei `staging/db/alter.sql` nicht gelesen (Struktur aus `docker/pms-dev/sql/*.sql`).

---

## Teil B – Bereich 03 Abrechnung (Kürzel BIL): Folio / Rechnungsaufbau

Status: Teildokument, wird später zusammengefügt. Gliederung ab (2). Quelle ausschließlich gelesener Code in `/home/pi/pms-legacy` (nichts ausgeführt, keine Zugangsdaten übernommen). Zeilenangaben `datei:zeile` beziehen sich auf die Kopie.

### Vorbemerkung: Modell in einem Absatz (Glossar)
- Eine Reservierung (`s_reser`, Key ORG/FIRM/IDENT) hat 1..n Rechnungen = Kopfsätze `s_jhead` (Key + `JNUMBER`) mit Positionen in `s_journal` (gleicher Key + `JNUMBER`). Bis zum Abrechnen ist die Rechnung "offen" (`JSTATE=''`) und im UI als "billingsGrid" (Tabelle `w_journal`, nur im Speicher) / "billingsTwoGrid" (Rechnungsliste) sichtbar.
- Kasse (`s_cash`, "cash") = Verkauf ohne Reservierung; die Rechnung hängt an einer Pseudo-Reservierung mit der POS-Nr als IDENT; beim Abrechnen wird die IDENT durch eine eindeutige "identCash" ersetzt.
- `CBill` (`models/mod_bill.php`) ist die Abrechnungs-/Storno-Engine für beide Fälle. Sie ist an die In-Memory-Reservierung (`CReservation`/`CResManager`), Sperren (`CLockHelper`/`c_lock`), Nummernzähler (`c_number`) und länderspezifische Fiskalmodule (`s_firm.SIGCREATE`) gekoppelt.
- Zeilen-Art `JTYPE`: leer = normale Position, `P` = Zahlung, `S` = Splitzeile (Steuer-/Paketaufteilung, steuerlich relevante Buchungszeile), `D` = Detailzeile (Original vor Aufteilung, wird nach Abrechnung gelöscht). `JBUILDER`: `1` = von Zahlungsbuchung erzeugt, `2` = automatisch erzeugte Steuer-/Zuschlagszeile (Net-Tax), `6` = Österreich Start/Monat/Schluss, bei Splitzeilen die Rekursionstiefe.
- `JSTATE` am Kopf und an den Zeilen: `''` offen, `'2'` abgerechnet (gültige Rechnung), `'3'` Storno-/Gegenbeleg (negativer neuer Beleg), `'9'` stornierte Originalrechnung.
- Rechnungsnummer = `JPOSNO` (Kasse/POS, char 3) + `JINVNO` (numerisch pro POS-Zähler); Journalschlüssel `JOURNAL`/`JOURNALNO`/`JOURNALPNO` = globale Buchungsjournalnummer (Teil Buchhaltung/A).
- `FACTURA` (3 Zeichen, aus c_code `receipt`, CONTROL Pos. 23-25): Pos.1 = Formular-Zählerkreis (1-6; leer = Standardzähler), Pos.2 = Typzeichen Rechnung, Pos.3 = Typzeichen Gutschrift. Steuert, aus welchem Zähler die Nummer kommt (siehe F-BIL-108).
- `s_firm.SIGCREATE` = Fiskalland: 1 Portugal (SHA1-Signaturkette), 2 Österreich (RKSV), 3 Tschechien (EET), 4 Italien (Fiskaldrucker), 5 Polen, 6 Deutschland (TSE), 7 Ungarn, 8 Spanien (TicketBAI/Verifactu). leer = kein Fiskalmodul.

## (2) Funktionskatalog

Rollen/Rechte gelten global: Bedienerrechte aus `UserModel::getUserData()` (`U_VOID` N = darf nicht stornieren, `U_ACCESS`, `U_PAY` Zahlungsart-Stufe). Steuerung der Masken über `ASSD`-Labels/`c_check`-Prüfregeln (Fehlertexte kommen aus c_label/c_check, nicht aus dem Code).

### 2.1 Rechnung abrechnen (Kernfluss)

#### F-BIL-100 Abrechnungs-Dispatcher `CBill::bill`
- Zweck: Einstiegspunkt Abrechnen/Stornieren einer Rechnung (Reservierung oder Kasse).
- Ablauf: `JSTATE` leer -> `billInvoice`; `JSTATE='2'` -> `cashCancellation` (Kasse) bzw. `reserCancellation` (Reservierung); sonst Meldung msgbox41 "bereits storniert".
- Felder: Reservierung, `JNUMBER`, POS, `cash`-Flag, `automatic`-Flag (nicht per UI), `voidInfo` (Stornogrund), `displayedAmounts`, `dialog`-Id (Sperr-Eigner).
- Regeln: Rückgabe immer Array: `success`/`MSGBOX`/`errors`/`asyncCardTransactionKey`. Konstruktor liest Firmenzeile, `jdayno`-Default (Tagesabschluss-Minuten), Gledger-Datum (Sperrdatum, `c_number gledger`), initialisiert Kartendienst, Gutscheindienst, bei `SIGCREATE=6` die TSE.
- Quelle: models/mod_bill.php:159, 347.

#### F-BIL-101 Vorprüfung `preBillChecks` / Action `billCheck`
- Zweck: Schnelle Checks vor Dialog.
- Regeln: (a) Gutscheine validieren (`VoucherCombinationChecks`, `voucherService->validate`); (b) Kasse+Storno: keine weiteren Checks; (c) Rechnung ohne Betrag: wenn `JSTATE` leer und alle `JPAMOUNT1-4=0`, `AMOUNT=0`, alle w_journal-Beträge 0 und nicht (Österreich und JMATCH in start/schluss/monat) -> msgbox952 "Rechnung ohne Betrag"; (d) Österreich: Start-/Monats-/Schlussbeleg ohne Positionen -> leere Position mit Artikel aus c_code `austria/article` anlegen (JBUILDER 6); (e) Storno einer Rechnung mit `TRANSACT='35'` -> msgbox411.
- Quelle: models/mod_bill.php:237; controllers/BillingController.php (billCheckAction).

#### F-BIL-102 Stornogrund nötig? `needsVoidInfo` / Action `needsVoidInfo`
- Regeln: Voidreason-Default `voidreason` (Storno einer Rechnung, AMOUNT>0) bzw. `voidr2` (neue Gutschrift, AMOUNT<0): 0 = nie, 1 = nur bei FACTURA-Typ 1, 2 = Typ 1 oder (Typ 2 und Voidreason 2), >=3 immer; 4 = Italien: nicht fragen wenn FACTURA gefüllt (nur Fiskaldrucker-Bons). Ergebnis: Dialog "voidInfo" (`voidreason`, `voidmethod`, `posd`, `jinvno` der Originalrechnung) -> in `VOIDREASON/VOIDMETHOD/JVPOSNO/JVINVNO` am Kopf.
- Sonderfall: Bei Gutschrift (neuer negativer Beleg) wird der Grund nie abgefragt, obwohl `voidr2` existiert (Testdoku: "looks wrong", `AMOUNT>0` only).
- Quelle: models/mod_bill.php:311; BillingController.

#### F-BIL-103 Bestätigungsdialog `getOptionalConfirmationMessageBoxCode`
- Zweck: Optionale Sicherheitsabfrage; Code `msgbox13` (abrechnen) bzw. `msgbox131` (stornieren), nur wenn c_label `FC/msgboxNN` existiert (konfigurierbar pro Kunde).
- Quelle: controllers/BillingController.php:~32.

#### F-BIL-104 Feld-/Inhaltsprüfung `checkInvoiceFields` (Action `checkInvoiceFields`)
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

#### F-BIL-105 Abrechnen `billInvoice` (Hauptablauf)
- Ablauf: 1. billingsGrid neu füllen. 2. Betragsprüfung gegen angezeigte Summen (F-BIL-106). 3. `prepareReservationAndCheckForErrors` (= checkInvoiceFields, bei Reservierung zusätzlich `CAssdbuttons::checkAll` Reservierungsbuttons-Prüfungen; `fillFactura` ein zweites Mal). 4. Reservierungssperre prüfen (nur nicht-Kasse, F-BIL-107). 5. Rechnungsnummer ziehen und `c_number` sperren (F-BIL-108). 6. Fiskalgerät lebendig? (nur bei Kartenzahlung oder Gutscheinen: TSE `isTseAlive`, IT/PL Fiskaldrucker `isAlive`; bei `JINVNO>=50000000` kein Gerät nötig). 7. Italien Gutschrift: Originalbeleg (voidInfo posd/jinvno) muss existieren und Fiskaldrucker-Beleg sein (Datum<=2025, TRANSACT<=10, nicht "Fattura"). 8. Gutscheine verarbeiten (F-BIL-125). 9. Kartenzahlung: Transaktion starten; Ergebnis sofort oder asynchron (Zustand wird als `PreservedBilling` in der Session abgelegt, Rückgabe `asyncCardTransactionKey`). 10. sonst `completeInvoice`.
- Fehlerpfade: Sperren werden freigegeben, `resUndo` verwirft In-Memory-Änderungen.
- Quelle: models/mod_bill.php:364.

#### F-BIL-106 Betragsänderungs-Schutz `assertAmountsHaveNotChanged`
- Regel: Beträge, die der Nutzer im Dialog sah (Total, Zahlung 1-4, in Cent über `toCentAmount`), müssen exakt zum aktuellen Kopf passen, sonst msgbox14. `null` = keine Prüfung (Automatik).
- Quelle: models/mod_bill.php:637; BillingController::billAction (liest `displayedTotal`, `displayedAmount1-4`).

#### F-BIL-107 Reservierungssperre `assertReservationLock`
- Regel: Es muss eine Sperre auf `s_reser` (ORG, FIRM, IDENT) durch denselben Dialog gehalten werden (DIALOGID-Vergleich, nicht User/Session!), sonst msgbox02.
- Quelle: models/mod_bill.php:650.

#### F-BIL-108 Rechnungsnummernvergabe `PosIncreaseNumberCounter` (Nutzung der c_number-Zähler)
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

#### F-BIL-109 Kassentag / POS offen-geschlossen
- Siehe F-BIL-108 (`aopenpos`); `checkAllCases` prüft bei `jdayno>0` (Tagesabschluss-Minuten): POS-Tag älter als `jdaynoDate + 1 Tag + N Minuten` oder POS-Tag <= `gledger` -> Fehler `jdayno` (Kassentag muss neu eröffnet werden).
- Quelle: models/mod_bill.php:2439.

#### F-BIL-110 Rechnungsform / FACTURA `fillFactura`
- Regel: `FACTURA` leeren; außer bei (AMOUNT=0 und eine Zahlung<>0) aus c_code `receipt/<s_reser.RECEIPT>` CONTROL Pos. 23-25 (3 Zeichen) setzen. Welche Rechnungsvorlage/Report gedruckt wird, steht in CONTROL Pos. 1-20 (Report-Name) und Pos. 33 (`Z` = ZUGFeRD).
- Quelle: models/mod_bill.php:692.

#### F-BIL-111 Abschluss `completeInvoice`
- Ablauf in fester Reihenfolge (Fehler in einem Schritt -> `ok=false`, Gutscheine werden zurückgebucht, Fehlermeldung des Schritts):
  1. Kartenfehler -> abbrechen. 2. `updateBilledJheadRecord` (Stempel, F-BIL-112). 3. Fiskal-Signaturen je Land (F-BIL-126..133). 4. Journalnummer `journalno`/`journalpno` (F-BIL-155). 5. Bei Kasse `identCash = POS . JOURNAL(2) . JOURNALPNO(12 linksbündig aufgefüllt)`. Kartentransaktion in `s_cc` protokollieren. 6. `updateBilledJournalRecords` + `createSplitRecords` (F-BIL-113/114), `D`-Zeilen der Rechnung löschen. 7. `invoiceTotal` auf `s_journal` (Summen, Steuer, EROUND; F-BIL-135). 8. Bei Reservierung `processOldPaymentRecords` (F-BIL-116). 9. `createPaymentRecords` (F-BIL-115). 10. Fälligkeitsdatum: `duedate = CREDITDUE`, nicht in der Vergangenheit (`max(CREDITDUE, heute lokal)`). 11. Reservierung: ist Anreisetag = heute und `AMOUNT<>0` und Einstellung `noautoch<>'Y'` -> `CHECKIO=1` (automatischer Check-in). 12. `children()` (Folgebuchungen, z.B. Kaution erzeugt neue Rechnung; Auswahl zurück auf eigene Rechnung). 13. DB-Transaktion: `c_number` (Zählerrecord der POS und Journal) schreiben, Reservierungstabellen `s_reser`, `s_reser_p`, `s_dates`, `s_jhead`, `s_journal`, `s_reser_rb` aktualisieren (bei Kasse: Pseudo-Rechnung unter alter IDENT löschen, neue IDENT schreiben, nur die abgerechnete Rechnung); Gutschein-Transaktionen bekommen Journalschlüssel/Rechnungsnr. Fehler: Rollback + Alarm-Mail. 14. Historie `reserLog`. 15. Sperren freigeben; Kassenlade öffnen (`CSettings::openDrawer`). 16. Erfolgsantwort mit Kopfsatz (`getBasicSuccessfulBillingResponse`: bei Kasse `lastTransaction = POS/JINVNO(8) Währung Betrag`).
- Risiko: Fiskalsignatur und Kartenbuchung laufen vor dem Commit; schlägt der DB-Block fehl, sind externe Effekte bereits passiert (Karte: nicht storniert; Fiskal: Signatur verbraucht). Nur Gutscheine werden kompensiert.
- Quelle: models/mod_bill.php:984-1425.

#### F-BIL-112 Kopf stempeln `updateBilledJheadRecord`
- Setzt am Kopf: `JINVNO`, `MESSAGE/SIGNATURE` (Fiskal), `JSTATE='2'`, `JPOSNO`, `ROOM` (6 Zeichen), `REG`, `JINV_DATE = gmdate (UTC)`, `JADDRESS2` (Adressblock des Rechnungsempfängers, siehe unten), `VOID`, `GUEST` (Rechnungsempfänger), `RUSER04/05`, `USER02` (vom Gast `GUEST_R`), `BOARDTYPE`, `USER`, `CDATE`, `TRANSACT` ('10' Kasse, '05' Reservierung), `JDAYNO`, bei voidInfo `VOIDREASON/VOIDMETHOD/JVPOSNO/JVINVNO`.
- Rechnungsempfänger: bei Einstellung `guestiflex='Y'` und Kopf-`GUEST` gesetzt dieser Gast, sonst `s_reser.GUEST_I`. Adresse: Zeilen aus NAME1-3, STREET, ZIP_CITY, COUNTRY; bei `EDITLOCK='X'` (eingefrorene Adresse) zusätzlich `MATCH1` voran.
- Quelle: models/mod_bill.php:3355, 705.

#### F-BIL-113 Positionen finalisieren `updateBilledJournalRecords`
- Regel: Für jede noch nicht gebuchte Position (`JTYPE` leer, `JOURNAL` leer) werden gestempelt: REG, JOURNAL/JOURNALNO/JOURNALPNO, JPOSNO, JINVNO, JDAYNO, JSTATE, JINV_DATE, USER, CDATE. Leistungs-/Buchungsdatum: `JREAL_DATE = JBEN_DATE`, wenn `JBEN_DATE <= gledger` (Zeitraum bereits abgeschlossen) und `JBEN_DATE` wird auf `gledger+1 Tag` verschoben (Buchung in offene Periode, "Rückdatierung verboten"); liegt `JBEN_DATE > gledger`: `JREAL_DATE='0000-00-00'`. `JBEN_DATE` leer bleibt leer.
- Paket-/Arrangementaufteilung: Hat der Artikel Aufteilungsregeln (`AR01` gefüllt), wird `Cf_rb::invoiceSplit` mit Menge, Preis, Rabatt (nur wenn Firma `SPLITDISC='Y'`) aufgerufen; es entstehen Splitzeilen (`JTYPE='S'`) je Bestandteil mit eigener MwSt (F-BIL-138). `MAINROW` = `PKEY` der Hauptposition oder laufender Positionszähler, sonst 0.
- Positionen vom Typ `S` ohne `JOURNAL` werden zu `D` (Detail, später gelöscht).
- Setzt `isBooking=false` (Rechnung enthält Leistungen, relevant für Anzahlungslogik F-BIL-118).
- Sonderfall: Kasse/Nicht-Kasse sind fast identischer duplizierter Code; Zeitzonenfehler beim "Tag nach gledger" (`gmdate(strtotime(...))`).
- Quelle: models/mod_bill.php:3420.

#### F-BIL-114 Steuer-/Perioden-Splitzeilen `createSplitRecords`
- Zweck: Aufteilungen (aus `Cf_rb::$split`) zu Buchhaltungszeilen (`JTYPE='S'`) verdichten.
- Gruppierungsschlüssel je nach `s_firm.SPLITPER`: leer (Standard, nicht Deutschland-TSE) = Jahr von `JBEN_DATE`; `M` = Monat; `Y` oder `SIGCREATE=6` (Deutschland) = "Tag/sichtbare Zeile" (MAINROW+JBEN_DATE+JREAL_DATE); sonst keine Periodentrennung. Schlüssel zusätzlich: RECURSION, ARORG, NO, ARTICLE, JSUBTYPE, EPRICEA, PRICEA, JDISCOUNT, ARTD1, ACCOUNT_J, JSWITCHCD. Summiert werden `EAMOUNT`, `ETAXA`, `JQUANTITY`, `AMOUNT`.
- Jede Gruppe wird als neue/aktualisierte `S`-Zeile mit allen Buchungsfeldern (inkl. `JBTEXT=ARORG`, `JSUBTYPE`, `JTAX`, `OVERNIGHTS`, `JSWITCHCD`) geschrieben.
- Quelle: models/mod_bill.php:3221.

#### F-BIL-115 Zahlungszeilen erzeugen `createPaymentRecords` / `addPaymentRecord`
- Regel: Für jede Zahlungsart 1-4 mit Betrag<>0 eine Zeile `JTYPE='P'`, `JBUILDER=1`, Artikel = Zahlungsart, `ACCOUNT_J` aus Artikel, `AMOUNT=JPAMOUNTn`, `EAMOUNT = exchange(Betrag, Rechnungswährung -> Hauswährung)`.
- Steuer in Zahlungszeile nur bei Anzahlungskonto (`ACCOUNT_P`) mit `VAT`-Code: `JTAX` per `getJtax(Rechnungsdatum)`, `ETAXA = round(brutto / (100+JTAX) * JTAX, 2)` (Anzahlung enthält Umsatzsteuer).
- Buchungsdatum Zahlung (`getPaymentBenDate`): ohne Tagesabschluss-Minuten Rechnungsdatum lokal; sonst `max(Datum aus JDAYNO, gledger+1 Tag)`.
- Rundungsdifferenz: Summe der `EAMOUNT` der Zahlungszeilen weicht von `Kopf.EAMOUNT` ab -> Differenz (`round(EAMOUNT_Kopf - Summe, 2)`) in `EROUND` der letzten Zahlungszeile.
- Konto `ACCOUNT_C` (offener Posten, Zahlung 4): `s_reser.CREDITOPEN += Betrag(Hauswährung)`, `CREDITC` (Währung) setzen; wenn `CREDITOPEN>0`, `CREDITDUEL='X'` (Fälligkeit automatisch berechnen) und `CREDITDUE <= heute`: Zahlungsziel aus Gast (`TERMCH='X'` -> Gast `TERMD`) oder Firma `TERMD`. `TERMD` kann eine **PHP-Formel** sein (`eval('return ...')`, nur wenn nicht numerisch) -> Tage; `>=0`: Abreise + TERMD Tage, `<0`: heute + |TERMD| Tage. Danach `f_rb->dates('20')`.
- Anzahlungskonto `ACCOUNT_P` (nur bei `isBooking`): `PINAD -= Betrag` (Anzahlung wird verbraucht), `PINADC` = Währung.
- Sonderfall: `eval` auf Datenbankinhalt (Sicherheitsrisiko).
- Quelle: models/mod_bill.php:2249, 2756, 2211.

#### F-BIL-116 Alte Zahlungen/Anzahlungen umbuchen `processOldPaymentRecords`
- Regel (nur Reservierung): Zeilen der Rechnung mit `JTYPE<>'P'`, die auf Anzahlungskonto (`ACCOUNT_P`) gebucht sind, werden zu Zahlungszeilen (`JTYPE='P'`) mit negierten `EAMOUNT/EPRICEA/ETAXA/EROUND`; ist ihr `AMOUNT` gleich Rechnungsbetrag (Kautionsbuchung), `PINAD += Betrag` (Anzahlung erfasst). Weitere Zeilen: Gästekonto-Artikel (Default `gledger`) und Zahlungsartikel aus Default `articlepay` werden ebenfalls zu `P` und negiert.
- Quelle: models/mod_bill.php:3543.

#### F-BIL-117 Anzahlung (Prepayment) im Rechnungsfluss
- Siehe F-BIL-115/116: `PINAD`/`PINADC` am `s_reser` sind Saldo der Anzahlung; Anzahlungszahlung auf Rechnung ohne Leistungen erhöht ihn, Abrechnung mit Anzahlungs-Zahlung senkt ihn; Storno kehrt um (F-BIL-122). Artikel-Typ `PTYPE '9'` (Anzahlung, siehe testdoku: "payment to the prepayment account becomes the reservation's prepayment unless its article has PTYPE '9'"). Zusammenführung mit Service siehe F-BIL-143.

#### F-BIL-118 Automatische Zahlungsvorschläge beim Rechnungsaufbau
- `Cf_rb::invoicePtype` setzt Standard-Zahlungsart: aus Garantie (`c_code guarantee`, CONTROL Pos. 22-29) für `JPTYPE1`, Artikel mit `PTYPE='0'` als `JPTYPE1`, Artikel auf `ACCOUNT_P` als `JPTYPE2` (nicht an der Kasse), an der Kasse Default aus c_code `ptype '<POS> 0'`.
- Quelle: models/mod_f_rb.php:8381 (Zeile aus Grep ca. 8300+).

### 2.2 Stornierung / Gutschrift (GoBD-orientiert: nie löschen, immer Gegenbeleg)

#### F-BIL-120 Storno einer Reservierungsrechnung `reserCancellation` / `completeReserCancellation`
- Rechte: `U_VOID<>'N'`; Reservierungssperre (gleicher Dialog); `reserCancellationChecks`.
- Ablauf: Nummer ziehen (`PosIncreaseNumberCounter(true)`: Storno zieht Nummer aus dem Gutschriftkreis); alte Kartentransaktion (`s_cc` per Journalschlüssel) -> `voidOrRefundOldTransaction`; Gutschein-Gegenbuchungen; Fiskal-Storno je Land (`fiscalVoid`); neue `JNUMBER = s_reser.JNUMBER+1`; Original (Kopf + Zeilen) bekommt `JSTATE='9'`, `JVPOSNO/JVINVNO/JVINV_DATE` = Storno-Beleg; neuer Beleg (Kopf) mit `JSTATE='3'`, `JMATCH='*<jnumber>'`, **alle Beträge negiert**: `AMOUNT, EAMOUNT, JPAMOUNT1-4, JGROSS1-4, ETAXA1-4`; neue Zeilen = Kopien der `w_journal`-Zeilen (nicht der Zahlungen) mit negierten `AMOUNT, EAMOUNT, EROUND, ETAXA, JQUANTITY, ARRIVALS`; Buchungsdatum: `JBEN_DATE <= gledger` -> `JREAL_DATE=JBEN_DATE` und `JBEN_DATE=gledger+1`; Zahlungszeilen: `JBEN_DATE` per `getPaymentBenDate` falls nicht Anzahlungs-/Kreditkonto.
- Nebenwirkungen: `CREDITOPEN -= Betrag` für offene Posten; bei Anzahlungszeilen `PINAD` gegenläufig (Leistungsrechnung: `PINAD += `; Kaution (JSUBTYPE) `PINAD -=`...); Historie `reserLog`; `CAssdbuttons::writePickup(…, 'U', regcodeold)` (Abholdaten/Schnittstelle aktualisieren).
- Sonderfall: ist `w_journal` leer (Bug-Fallback) werden alle Zeilen kopiert und in `logs/void.log` protokolliert.
- Quelle: models/mod_bill.php:1428, 1506, 2479, 2530.

#### F-BIL-121 Storno einer Kassenrechnung `cashCancellation` / `completeCashCancellation`
- Prüfungen (`cashCancellationChecks`): `TRANSACT` muss '10' sein; bei gesetztem `SIGCREATE` nur Länder 2, 6, 8 erlaubt (sonst msgbox41); Feldprüfung `valvoidt`; Rechnungswährung = Hauswährung (msgbox38); `U_VOID`; Kopf-Sperre auf `s_jhead` (nicht Reservierung).
- Ablauf: Nummer (Storno), Karte/Gutscheine/Fiskal wie F-BIL-120, dann in einer DB-Transaktion: Originalkopf `JSTATE='9'` (+`JVPOSNO/JVINVNO/JVINV_DATE`), Zeilen des Originals `JSTATE='9'`, **neuer Kopf** mit `JNUMBER = -JNUMBER` (bei < -999 +1000), `JSTATE='3'`, `JMATCH='*<jnumber>/<Original-JMATCH>'`, alle Beträge negiert, `MESSAGE/SIGNATURE/DOCNUM/SUPPLI` aus Fiskal, `CDATE='0000-00-00'`; neue Zeilen negiert; Zähler `c_number` (POS und Journal) fortschreiben.
- Quelle: models/mod_bill.php:1695, 1801, 2013, 2106-2250.

#### F-BIL-122 Storno-Datumslogik / Gegenbuchung
- `getCancellationRealDateAndBenDate`: `benDate = JBEN_DATE`(leer/0000 -> `JINV_DATE`) der Originalzeile; `<= gledger` -> `realDate=benDate`, `benDate = gledger+1`; sonst `realDate = Original-JREAL_DATE`; Zahlungszeilen (nicht Anzahlungs-/Kreditkonto): `benDate = getPaymentBenDate`. Damit ist ein Storno im geschlossenen Zeitraum immer eine Buchung der offenen Periode.

#### F-BIL-123 Storno-Prüfungen `reserCancellationChecks`, `checkAllCases`, `checkPosForVoidIfFiscal`
- `reserCancellationChecks`: Felder `valvoid`..`valvoid4` gegen Reservierung, `checkAllCases('void')`, `checkPosForVoidIfFiscal`.
- `checkAllCases`: Tagesabschluss (F-BIL-109), Österreich (Konfiguration vollständig, `austriaChecksAll`), Italien (`italyChecksAll`: Storno nur für Fiskaldrucker-Belege mit `DOCNUM` und `SUPPLI`).
- `checkPosForVoidIfFiscal`: Österreich/Deutschland - Beleg einer von RKSV bzw. TSE ausgenommenen Kasse darf nur von einer ebenfalls ausgenommenen Kasse storniert werden (und umgekehrt).
- Quelle: models/mod_bill.php:2380, 2394, 2439.

### 2.3 Zahlung / Karte / Gutschein

#### F-BIL-124 Kartenzahlung (Terminal, Datatrans, Stripe), asynchron
- Zahlungsartikel mit `ACCOUNT_J='*reader'` (Terminal), `'*reader2'` (Datatrans), `'*reader3'` (Stripe). Es darf nur eine Art je Rechnung vorkommen.
- Ablauf: Transaktion über `CardTransactionService` starten (`forTerminalPayment`, `forDatatransBilling`, `forStripeBilling`, Buchungsdaten `CardAccountingData::fromReservation`: Referenz `<Firma>/<Reg>/<POS>-<Rechnungsnr>`); hat die Transaktion kein Ergebnis (Terminal wartet auf Kunden) -> `PreservedBilling` (Kopfstände von `account1-4`, `artd11-14`, `vat1-4`, `amountreader*`, Signaturfelder, Nummern, Kassentag, Zählerrecord, Gutscheinrecords) in `CardTransactionStore` (Session), Antwort `asyncCardTransactionKey`; Client ruft `continueAfterCardTransaction` (Controller-Action) -> `CBill::restore` rekonstruiert die Engine und setzt fort.
- Nach Erfolg: `setCreditCardAccount(institution, 'ccinst'|'ccinst2'|'ccinst3')`: Konto/Bezeichnung aus c_code (Institut oder `*NONE`; CONTROL Pos. 1-8 = Konto) ersetzen den `*reader`-Platzhalter in den Zahlungen; Datatrans-Token wird als `PINADI` an der Reservierung hinterlegt (Folgebelastung).
- Kartenabbruch durch Nutzer: leere Antwort (kein Fehlerdialog); Fehler: Meldung mit Kartenfehlertext.
- Storno: `voidOrRefundOldTransaction` der Ursprungstransaktion (Rückbuchung/Refund).
- Quelle: models/mod_bill.php:657-690, 732-752, 771-888, 3809; controllers/BillingController.php (continueAfterCardTransactionAction).

#### F-BIL-125 Gutscheine (Voucher) beim Abrechnen/Storno
- Zahlungsarten 1-3 mit Gutscheinart: `JPDETAILS = "<Code>|<active|inactive>"`. Betrag>0 und aktiv = Einlösung (`VoucherPaymentIntent`), Betrag<0 und aktiv = Aufladung (`VoucherChargeIntent`), inaktiv = Aktivierung (`VoucherActivationIntent`, Betrag negiert). Kombinationsregeln `VoucherCombinationChecks`.
- Ergebnis wird in `VoucherTransactionRecord` (Repository, Reg, Gast, POS, JNUMBER) gespeichert; erst nach erfolgreicher Rechnung bekommen sie Journalschlüssel, Rechnungsnr, Tagesnr.
- Fehler beim Abrechnen: Gegenbuchungen (`getReversalIntents`), Fehlschlag der Rückbuchung -> Alarmmail + Log. Storno: Gegenintents aus dem Journalschlüssel der Altrechnung; schlägt eine Rückbuchung fehl: Storno trotzdem, wenn Kartenvorgang schon passiert oder >1 Intent, sonst abbrechen.
- Quelle: models/mod_bill.php:495-690.

### 2.4 Länderspezifische Fiskalisierung (SIGCREATE)

#### F-BIL-126 Deutschland TSE (`SIGCREATE=6`)
- Pflicht, außer die Kasse steht in der TSE-Ausnahmeliste (`FISCAL::isPosExcluded`). Vor Kartenzahlung/Gutschein: `isTseAlive` (c_code `germany1/<POS>` CONTROL = TSE-Konfiguration, `settime`).
- Signatur: `TseReceiptData` aus Steuerbeträgen: je Spalte 1-4 `JGROSS/JTAX`: `JTAX=0` oder 99.99 = steuerfrei, `JTAX < mwstgrenze` (c_code `germany/mwstgrenze`, Default 14) = ermäßigt, sonst regulär; Barzahlungen (Zahlkonto = `ACCOUNT_CA`) und unbare Zahlungen aufgeführt; Vorgang "Kassenbeleg-V1"; Ergebnis (Semikolon-String, 8+ Segmente) in `SIGNATURE`.
- Storno: Originalsignatur zerlegen, `TseReceiptData::reconstructFrom(Segment 4)` negieren und neu signieren; Altbeleg ohne TSE-Daten nur zulässig wenn Genera-Schalter `tseausfall` gesetzt (Ausfallmodus) oder Testdatenbank ("Local Test Database").
- Besonderheit: Deutschland verwendet für Splitzeilen immer Tagesauflösung (F-BIL-114).
- Quelle: models/mod_bill.php:889-982, 1881.

#### F-BIL-127 Österreich RKSV (`SIGCREATE=2`)
- Konfiguration aus c_code `austria`: `credentials` (User, Passwort, RKA, Seriennr.; Zugangsdaten stehen in der DB, nicht übernehmen), `url`, `aeskey`, `ust`, `article`, `exclude` (Kassen ohne RKSV).
- Kette: Zähler `pos-<POS>` mit `NNUMBER` (Belegnr), `SIGNATURE3` (Hash der vorigen JWS-Signatur; Start: Hash aus Firma+POS), `SIGNATURE4` (Umsatzzähler Cent, 15 Stellen), `SIGNATURE5` (AES-Schlüssel, vom Startbeleg initialisiert), `SIGNATURE6` (letzter Monat YYYYMM).
- Regeln `austriaChecksAll`: Startbeleg einmalig; Monatsbeleg nur im neuen Monat; vor Startbeleg/Monatsbeleg sind andere Belege gesperrt; Start/Monat/Schluss (`JMATCH` start/monat/schluss) mit Betrag 0 und nicht stornierbar; formularabhängige Nummernkreise (`FACTURA` Pos.1) nicht unterstützt; AES-Schlüssel muss existieren.
- Signatur: Umsatzzähler = alter Zähler + `AMOUNT*100` (Storno: `*-100`, AES-Teil "U1RP" = "STO"); Nachricht `_RKA_FirmaPOS_Nr_Datum[Steuerbeträge nach ust][aes]_Seriennr_vorherHash`; Monatsbeleg wird auf letzten Tag des Vormonats 23:59:59 lokal datiert.
- Quelle: models/mod_bill.php:3588-3808.

#### F-BIL-128 Italien Fiskaldrucker (`SIGCREATE=4`)
- Nur für Bons (`FACTURA` leer und `JINVNO<50000000`): `FiscalIt::isAlive/sign/void`; Gutschrift braucht Original (POS + Nr) und `DOCNUM/SUPPLI` (Druckerbeleg- und Berichtsnummer) werden gespeichert. Rechnungen (FACTURA gefüllt) laufen ohne Drucker.
- Regeln siehe F-BIL-104 (IVA-Codes, Zahlungsgruppen). Quelle: models/mod_bill.php:419-470, 1100-1130, 1980+.

#### F-BIL-129 Polen (`SIGCREATE=5`)
- `FiscalPl::isAlive/sign/void` (Fiskaldrucker/Online), für `JINVNO<50000000`; Gast-Daten aus `s_guest_i` oder `s_guest` übergeben; `DOCNUM/SUPPLI` zurück. Prüfungen F-BIL-104.

#### F-BIL-130 Ungarn (`SIGCREATE=7`)
- `FiscalHu::huInvoice('invoice'|'void', ...)` - Online-Rechnung an szamlazz.hu (Endpoint im Code festverdrahtet laut Testdoku), `JINVNO<50000000`; Storno nur wenn `MESSAGE` am Original gefüllt.

#### F-BIL-131 Tschechien EET (`SIGCREATE=3`)
- `FiscalCz::sign` (Zahlungskonten, Zählerrecord, Firma) / `void`; SOAP mit Zertifikat aus c_code `czech/cert`. Nicht bestätigte Verkäufe werden nächtlich per Cron `resendOpenEetSales` (`FiscalCz2Resender`) erneut gesendet (F-BIL-156).

#### F-BIL-132 Spanien TicketBAI/Verifactu (`SIGCREATE=8`)
- `FISCALES::sign/void` mit Rechnungszeilen, Gast (VIES-Prüfung ausländischer Steuernummern), `JINVNO<50000000`; Storno auch für Kasse erlaubt (Länder 2, 6, 8).

#### F-BIL-133 Portugal Signatur (`SIGCREATE=1`)
- SHA1-Kette je Zählerkreis (F-BIL-108); Gutschrift-Signatur mit `AMOUNT*-1` (Testdoku: Vorzeichen bei Storno inkonsistent).

### 2.5 Rechnungsaufbau, Splitten, Steuer, Rundung

#### F-BIL-134 Rechnung teilen `CReservation::splitInvoice(source, target, compareDate, allowAll)`
- Zweck: Positionen der aktuellen Rechnung auf eine neue (oder bestehende) Rechnung verschieben (Splitten, "jcmdhsp2"; auch bis-heute-Split).
- Eingaben: je `w_journal`-Zeile `SQUANTITY` = zu verschiebende Menge.
- Regeln: Maximal `s_reser.JNUMBER<=9980` Rechnungen; `target<0` -> neue Rechnung (`s_reser.JNUMBER+1`, `JMATCH='*<n>'`, `GUESTCODE/NATION2` aus aktueller Rechnung oder Gast `GUEST_G`, Standardzahlungsart per `invoicePtype`); `target>0` -> in vorhandene Rechnung. `compareDate`: `SQUANTITY = JQUANTITY` für alle Zeilen mit `0000<JBEN_DATE<=compareDate` (Split "bis heute"); Org-spezifisch hart codiert für `ORG='LHA'` (nächster Freitag). `ok` nur wenn etwas verschoben werden soll und nicht alles (`all` nur mit `allowAll`). Menge wird geteilt (Quelle `JQUANTITY - SQUANTITY`, Ziel `SQUANTITY`), automatische Steuerzeilen (`JBUILDER=2`) werden nicht verschoben (werden neu berechnet), `ARRIVALS=0` bei Teilmenge, `PKEY=null`. Quellrechnung: `AMOUNT -= Summe`, `JPAMOUNT1 -= Summe`; bei "alles" alle Beträge 0. Anschließend `invoiceTotal` für beide Rechnungen. Währungswechsel Quelle->Ziel über Hauswährung (Code enthält Bug: `$newCurrency['PRICEA']` auf String).
- Quelle: models/mod_reservation.php:7648-7860; Controller `s_reser.php:3369 splitInvoiceAction`.

#### F-BIL-135 Summenbildung & MwSt `Cf_rb::invoiceTotal(reservation, alias, force, jIndex)`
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

#### F-BIL-136 Zuschlagszeilen "Net-Tax" (Kurtaxe/City-Tax, Bettensteuer, Serviceprozent) `invoiceTotal` Abschnitt "20041015 Net tax"
- Zweck: Aus dem MwSt-Code (`c_code vat`, Feld `CONTROL` Pos. 11-76 = 66 Zeichen) werden automatisch **Folgeartikel in % vom Nettobetrag** erzeugt (JBUILDER=2). Das ist der Mechanismus für City-Tax/Übernachtungssteuer-Prozente, Service-Zuschlag, Fremdenverkehrsabgabe.
- Struktur von `netTax` (3 Slots à 20 Zeichen): Slot1 Pos 0-7 Artikelnummer, 10-14 Faktor/1000 (5 Stellen), 15 Vorzeichen ('-' = negativ), 40 Schalter "periodengenau" (gefüllt = Zuschlag je Leistungsdatum, leer = ein Datum 0000); Slot2 Pos 20-27 Artikel, 30-34 Faktor, 35 Vorzeichen; Slot3 Pos 50-57 Artikel, 60-64 Faktor, 65 Vorzeichen (Slot-Offsets im Code leicht uneinheitlich: Slot 1 und 3 ohne den 40er-Schalter).
- Formel je Position (JTYPE leer, gleiche Rechnung): `Basis = round(JQUANTITY * PRICEA * (1 - JDISCOUNT/100), roundd)`; `Zuschlag_Slot += round(Basis * (Faktor/1000) * (Vorzeichen=='-' ? -0.01 : 0.01), 5)`; Gruppierung nach (Zuschlagsartikel, Datum). Am Ende je Gruppe: Zeile `JBUILDER=2` anlegen/aktualisieren mit `JQUANTITY=1`, `PRICEA=AMOUNT=round(Summe,2)`, `ARTD1` aus Artikelbezeichnung (Sprache), `JTAX` des Zuschlagsartikels (`getJtax(JREAL_DATE|JBEN_DATE|heute)`), `ACCOUNT_J`, `JSUBTYPE` ('3' wenn Paketartikel `ST_INCL`+`AR01`, '2' wenn nicht Übernachtung, sonst '1'). Ist der Betrag 0, wird die Zeile gelöscht. Vorhandene automatische Zeilen ohne passende Basis bleiben bestehen (Löschfall "Originalartikel gelöscht", 08.01.2005).
- Der Mechanismus rechnet auf Basis **Brutto-PRICEA** (nicht Netto) - Fachfrage F-offen.
- Sonderfall `caller='s_eod'` (Tagesabschlussbuchung, laut Kommentar nicht mehr relevant).
- Quelle: models/mod_f_rb.php:7413-7625 (w_journal), 7770-8010 (s_journal).

#### F-BIL-137 Steuersatz nach Datum `Cf_rb::getJtax(date, vatCode, org, firm)`
- Regel: `c_code vat`: Hauptzeile Code=`VAT`-Kürzel (`CONTROL` Pos. 1-4 / 100 = Satz in %), Folgezeilen mit Code `<VAT(2)><JJJJMMTT>` = **ab Datum gültiger** neuer Satz (`DELETE='Y'` überspringen). Satz = letzte Zeile mit Datum <= Leistungsdatum. Setzt gleichzeitig `netTax` (F-BIL-136). Leistungsdatum für Satz: `JREAL_DATE`, sonst `JBEN_DATE`, sonst heute (Firmenzeitzone). Ergebnis 0 bei unbekanntem Code.
- Quelle: models/mod_f_rb.php:8304.

#### F-BIL-138 Paket-/Arrangement-Aufteilung (`invoiceSplit`, `invoiceSplitTax`)
- Zweck: Ein Paketartikel (Übernachtung+Frühstück, Arrangement) wird beim Abrechnen in bis zu 10 Bestandteile mit eigener MwSt zerlegt (Spalten `AR01-AR10` Artikel, `Q01-Q10` Menge, `PR01-PR10` Preis, `DA01-DA10` Tagesmuster).
- `invoiceSplit` (verbindlich, beim Abrechnen): erzeugt Negativzeile des Originalpakets (Rekursion 1) und je Bestandteil eine Zeile; max. Rekursionstiefe 7. Preisregeln je Bestandteil: `PR=999999.xx` = **Rest** (`round(Gesamtpreis/Q - 0.005, 2)`), `999000.01-999099.99` = **Prozent** des Paketpreises (`round(Preis*(PR-999000)/100 - 0.005, 2)`), sonst fester Preis (Umrechnung `exchange`), sonst Preisliste zum Preisdatum; `Q=9999` = Personen im Zimmer (`OVERNIGHTS`), `Q=9000` = Zimmersplit (DJH Bayern, aus Zimmerbezeichnung). `ST_PAYMENT='A'` (Arrangement) nutzt exaktes Preisdatum je Tag (2026-Regel), sonst Anreise/JBEN_DATE. Quelle: models/mod_f_rb.php:4778ff.
- `invoiceSplitTax`: nur Anzeige/Druck - temporäre Aufteilung für die Rechnungsansicht ("Davon 7 % / 19 %", Felder `TAXSPLIT1-5`); gilt nur wenn Rechnung noch nicht abgerechnet (`JINVNO=0`) oder Artikel seit Rechnungsdatum nicht geändert. Aufteilung wird gerundet pro Bestandteil (`round(Q*Menge*Preis*(1-Rabatt/100), roundd)`), Rest geht auf den ursprünglichen Steuersatz.
- Quelle: models/mod_f_rb.php:8864-8990.

#### F-BIL-139 Rechnungsgrid-Aufbau `fillBillingsGrid` / `fillBillingsTwoGrid`
- `fillBillingsGrid`: baut `w_journal` aus `s_journal` (`CJournal::getGridData`) und `refreshTotal`; `fillBillingsTwoGrid`: Liste aller Rechnungen mit Status, Beträgen, Zahlungsarten (UI-Tab "Rechnungen"). Pflicht vor jedem Abrechnen.
- Quelle: models/mod_reservation.php:7360, 7369. (Details der Positionseingabe/Preisermittlung gehören zu Reservierung/Preise, nicht hier.)

### 2.6 Sammelrechnung / Statements (`r_invoice`)

#### F-BIL-140 Sammelabrechnung ("Statement") verwalten `r_invoice` (CRUD)
- Zweck: Maske, in der Rechnungen (abgerechnete `s_jhead`) mehrerer Reservierungen eines Rechnungsempfängers (Firma/Gast `GUEST_I`) zu einem **Sammelbeleg/Statement** zusammengefasst werden (Gruppen-/Firmenrechnung als Zusammenstellung, **keine eigene Rechnungsnummer**, keine neuen Buchungen). Die Zusammenstellung wird gespeichert und für Berichte `R_INVOICE*` (Migrationen `r_invoice_*`) gedruckt.
- Felder `r_invoice`: `STATNO` (char 8, fortlaufend: `MAX(STATNO+0)+1` über **alle** Orgs/Firmen = nicht mandantensicher), `DESCRIPT` (40), `GUEST_I` (10), Datumsfilter `ARR1/ARR2` (Anreise von/bis), `DEP1/DEP2` (Abreise von/bis), `STATLIST` (mediumtext: Zeilen "`<IDENT> <JNUMBER>`"), `USER`, `CDATE`, `WDATE`.
- Aktionen: `list` (Maske, Filter-Combos `datesel1/2` nur Werte 10 = "alle bis 9999-12-31" und 20 = "Vormonat"), `grid` (paginiert, Order `STATNO`, 500/Seite), `searchGrid` (Suche mit Sonderzeichen-Check), `add`, `copy` (= add), `save`, `delete`, Rechnungsgrid `igrid_grid` (lädt aus `STATLIST` oder per Gast-/Reg-Filter), `addByGuest`, `addByReg`.
- Ablauf Rechnungen hinzufügen: nach Gast (`GUEST_I`, Datumsfenster Anreise/Abreise) oder nach Registriernummer (`REG`, linksbündig auf 10 Zeichen aufgefüllt); bereits enthaltene (IDENT+JNUMBER) werden nicht doppelt aufgenommen; Sortierung nach POS dann `JINVNO`; Zeilen löschen/alle löschen im Client. Datumswerte `0000-00-00` -> NULL.
- Regeln: STATLIST wird nur aus der gesendeten Grid-Liste gebaut; Prüfung `checkData`; Speichern in Transaktion; Delete ohne Transaktion/ohne Fehlerprüfung.
- Rechte: nur über Maskenberechtigung `r_invoice`.
- Quelle: controllers/r_invoice.php:1-558; models/mysql/mysql_r_invoicemodel.php; views/r_invoice/list.phtml; docker/pms-dev/sql/create_table_r_invoice.sql.

### 2.7 Automatisches Abrechnen & Dienste (lib/billing)

#### F-BIL-141 Auto-Abrechnung aller offenen Rechnungen `AutoBillingService::bill` (`CReservation::autoBill`)
- Zweck: API/Service, um alle offenen Rechnungen einer Reservierung ohne UI abzurechnen (z. B. Buchungsportal, Online-Zahlung).
- Regel: je Rechnung mit `JSTATE` leer und `AMOUNT>0` (nach `fillBillingsGrid`): ist `paymentType` angegeben -> `JPTYPE1 = paymentType`; sonst **offener Posten**: `JPAMOUNT1='0.00'` (als String!) und `CREDITDUEL='O'`, JPAMOUNT4 übernimmt den Betrag. Dann `CBill(automatic=true)->bill()`; Kartenzahlung asynchron wird mit Exception abgewiesen. Fehler: Reservierungsdaten werden aus Backup zurückgespielt, Fehler protokolliert, Ergebnisliste je Rechnung (`BillingResult`).
- `BillingResult`: `isSuccess`, `getErrorMessage` (MSGBOX-Text oder erster Feldfehlertext), `getJinvno/Jposno/JournalKey/Jhead/JNumber/ReservationKey`.
- Quelle: lib/billing/AutoBillingService.php; lib/billing/BillingResult.php; models/mod_reservation.php:10700.

#### F-BIL-142 Vorab bezahlte Rechnung abrechnen `billPrepaid`
- Zweck: Reservierung ist per Anzahlung/Kaution bezahlt; Rechnung automatisch abrechnen und optional Teile auf eigene Rechnung trennen.
- Parameter: `splitArticles` (Artikelliste), `keepSplit` (true: diese Artikel bleiben, Rest wird abgespalten; false: diese Artikel werden abgespalten), `addEmptyInvoice`.
- Regeln: Spaltet auf Rechnung 1 (wenn offen) per `splitInvoice`; bei `keepSplit`: `JPAMOUNT1=AMOUNT`, `JPAMOUNT2=0` auf alter, `JPAMOUNT2` auf neuer Rechnung (Anzahlungsabzug wandert mit); Plausibilität `JPAMOUNT2 == AMOUNT` sonst Rollback der Daten. Abgerechnet werden nur Rechnungen mit `AMOUNT>0` und `JPAMOUNT1=0` und `JPAMOUNT4=0` (d. h. schon über Anzahlung gedeckt).
- Quelle: lib/billing/AutoBillingService.php:~30-130.

#### F-BIL-143 Anzahlung/Vorauszahlung buchen `PrepaymentBookingService::book` (`CReservation::bookPrepayment`)
- Zweck: Eine (Kredit-)Karten-Vorauszahlung als eigene "Zahlungsrechnung" buchen und sofort abrechnen.
- Regel: neue `s_jhead` (`JNUMBER = s_reser.JNUMBER+1`, `JMATCH='*n'`, `AMOUNT=0`, `JPTYPE1=paymentType`, `JPAMOUNT1=+Betrag`, `JPTYPE2=depositPaymentType` (z. B. DEPOSIT), `JPAMOUNT2=-Betrag`); Währung und `GUESTCODE/NATION2` von letzter Rechnung (oder Gast `GUEST_G`); Voraussetzung: bereits eine Rechnung vorhanden. Dann `CBill(automatic)->bill()`, bei asynchroner Kartentransaktion sofortige Ausführung (nur Stripe oder Datatrans erlaubt; Stripe: gespeicherte Zahlungsoption: explizite Kartendaten, Datatrans-Token oder frühere "chargeable" Stripe-Transaktion; bevorzugt Karten-Setups `MODE_TERMINAL_CARD_SETUP`, sonst jüngste, `AutoBillingUtils::selectStripeTransactionForBilling`). Token/PaymentIntent-IDs werden vor Speichern geleert.
- Folge: Rechnungsnummer-Typ = Zahlungsbeleg (>=50 Mio wenn `INVNO_ST='Y'`).
- Quelle: lib/billing/PrepaymentBookingService.php; lib/billing/AutoBillingUtils.php; models/mod_reservation.php:10683.

#### F-BIL-144 Zeitraum-Abrechnung `TimePeriodBillingService::billTimePeriod` (`CReservation::billTimePeriod`)
- Zweck: Leistungen eines Zeitfensters (z. B. Monat bei Langzeitgästen) auf neue Rechnung abspalten und per Stripe (gespeicherte Karte) abrechnen.
- Regeln: Reservierung im Edit-Modus sperren (fester Fake-Dialog `TIME_PERIOD_BILLING_SERVICE_DIALOG_ID`, 60 s); erste offene Rechnung mit `AMOUNT>0`; `w_journal`-Zeilen mit `fromDate <= JBEN_DATE < untilDate` (null = offen) verschieben (`splitInvoice(..., allowAll=true)`); neue Rechnung `JPTYPE1=stripePaymentType`, `TRANSACT='05'`; Reservierung wird vor dem Abrechnen in einer Transaktion gespeichert; Abrechnen mit Dialog-Id; Kartentransaktion Stripe über alte Transaktion (nur Stripe zulässig). Fehler: `billedAmount` als Detail, Daten-Backup zurück, Sperre frei.
- Quelle: lib/billing/TimePeriodBillingService.php; models/mod_reservation.php:10715.

#### F-BIL-145 Gastronomie-Umsatz als offene Leistung `DiningChargeProcessor::addCharge`
- Zweck: Kassen-/Restaurantumsätze (Gastrofix, Vectron) als Position auf die Reservierung buchen (nicht abrechnen, "als offen" in `s_reser_pr`).
- Regel: neue Zeile in `s_reser_pr` (Preisliste/Leistungsplan): `ITEMID = PRORDER = letzte ITEMID+1`, `LOCKED='Y'`, `BILLDATE=Tag`, `BILLIT='42'`, `BILLTIMES=1`, `INFO=Verkaufsreferenz`, `PRICEA = Cent/100 (2 Nachkommastellen)`, `PRICEC=Währung`, `ARTICLE`, `ARTD1=Beschreibung`, `USER`, `WDATE`. Die eigentliche Rechnungsposition entsteht beim nächsten Aufbau des billingsGrid.
- Quelle: lib/invoice/DiningChargeProcessor.php; Aufrufer lib/gastrofix/GastrofixRequestHandler.php:166, lib/vectron/Vectron.php:421 (Hotapi/Gastronovi hat noch eigenen Code).

### 2.8 Gästekonto-Lauf / Cutoff (s_gledger)

#### F-BIL-146 Gästekonto-Lauf `guestLedgerRunAction`
- Zweck: Bei Stichtagswechsel ("Cutoff", `c_number gledger` = Buchungssperre) alle noch nicht abgerechneten Leistungen bis zum neuen Stichtag auf das Gästekonto (Guest-Ledger, Default-Artikel `gledger`) umbuchen und je Reservierung abrechnen.
- Regeln: Betroffene Reservierungen = `s_journal`-Zeilen mit `JOURNAL=''`, `JTYPE=''`, `JBEN_DATE` in (alt, neu], deren `s_reser_d.REGDATE` im Intervall liegt; Sperre je Reservierung; je offene Rechnung: `splitInvoice(-1, cutoff, allowAll)` (alle Zeilen bis Stichtag auf neue Rechnung); je Leistungsdatum eine Gästekonto-Zeile (`addGuestLedgerRow`, Betrag je `JBEN_DATE`); Ursprungsrechnung wird mit Beträgen 0, `JPTYPE1-2` leer und `JMATCH = Stichtag` markiert; neue Rechnung wird mit `CBill->bill` abgerechnet; Abbruch beim ersten Fehler. Rückgabe: Gesamtzahl, Verarbeitete, Fehlercode/-Reg; Flag `autovoid` (Default `autovoid='Y'`) für Rückfrage nach Storno.
- Sperrvoraussetzung: Maskensperre `s_gledger`; ohne Zähler `gledger`: msgbox83.
- Quelle: controllers/s_gledger.php:119-415.

#### F-BIL-147 Letzte Gästekonto-Rechnungen stornieren `voidLastInvoicesAction`
- Regel: alle Rechnungen mit `JSTATE='2'`, `WDATE >= jetzt - 24 h`, die eine Gästekonto-Position (`JARTICLE=gledger`) enthalten, werden je Reservierung (mit Sperre) automatisch storniert (`CBill(automatic=true)` im Modus Storno). Fehler je Rechnung nur geloggt.
- `updateCutoffDateAction`: schreibt den neuen Stichtag in `c_number gledger` (`ANUMBER=YYYYMMDD`).
- Quelle: controllers/s_gledger.php:245-300, 423.

### 2.9 Kassenverkauf per API

#### F-BIL-148 Externer Kassenverkauf `api::recordPosSale`
- Zweck: Externe Kassen schicken Verkaufspositionen; PMS bucht und rechnet sie als Kassenbeleg (cash) sofort ab.
- Ablauf: Reservierungspool leeren; Pseudo-Reservierung der POS im Modus `cash` (Anreise/Abreise = jetzt lokal); je Zeile `addBillingsDgridRow(article, quantity, pos)` (mit optionalem Preis sonst Preisliste); `JPTYPE1` aus Request, optionale `JADDRESS`; `fillBillingsGrid/TwoGrid`; `CBill(cash=true)->bill`; Antwort Kopfdaten (`status=success`) oder Fehlertext.
- Quelle: controllers/api.php:~450-520 (recordPosSale). Anmerkung: Authentifizierung der Schnittstelle gehört zu Teil Schnittstellen.

### 2.10 Druck, Archiv, Versand

#### F-BIL-149 Rechnungsdruck / PDF `a_reports` (Typ `receipt`)
- Rechnungsvorlage wird über c_code `receipt/<s_reser.RECEIPT>`: CONTROL Pos. 1-20 = Report-Name (z. B. `R_INVOICE05/07/11`), Pos. 23-25 `FACTURA`, Pos. 33 `Z` = ZUGFeRD. Reports liegen in `a_reports` (Stimulsoft-Designer-Vorlagen mit eingebettetem PHP-Code; Migrationen `r_invoice_reports_update*` pflegen sie), Sprache aus Gast (`LANGUAGE`).
- Datenaufbereitung: Rechnung wird aus `w_journal` ohne `P`/`S`-Zeilen mit `invoiceSplitTax` (Steueranteile je Satz) aufbereitet (Beispiel in `Billit::billitPrepareInvoiceData`).
- Rendering PDF über `ReportRenderer` (externer Report-Server): Action `iarchive`.
- Quelle: controllers/a_reports.php (iarchive ab 1190, renderInvoice 1307), lib/billing/Billit.php:430ff.

#### F-BIL-150 Rechnungsarchiv `iarchive` (Cron/Job)
- Regel: Zähler `c_number iarchive` (`NNUMBER` = letzte archivierte `JOURNALPNO`, `NNUMBER2` Obergrenze): alle neu abgerechneten Rechnungen (`JOURNALPNO > NNUMBER`) werden mit dem hinterlegten Receipt-Report als PDF gerendert und in ein AWS-Archiv (`AwsInvoiceArchive`) geschrieben; Zähler fortgeschrieben. Konfiguration `archiveConfig` (c_code). Sprache aus Gast.
- Quelle: controllers/a_reports.php:1190-1330 (nicht im Detail gelesen).

#### F-BIL-151 Rechnung per E-Mail `a_mails` (Caller `s_reser11`)
- Empfängerermittlung (Caller `s_reser11` = Rechnungs-Tab): Empfänger-Gast = `guest_g` wenn `ST_LETT_CU='2'` sonst `guest_r`; Reihenfolge: (1) Org-spezifisch (hart codiert `A&O`): Gastfeld `ACCOUNTN`; (2) `EDITLOCK='X'` und Reservierungs-`email` gefüllt -> diese; (3) E-Mail des Rechnungsgastes `guest_i`; wenn leer oder 'keine': Kontakt `guest_gco/guest_rco`; (4) E-Mail der Reservierung.
- Betreff-Platzhalter u. a. `jinvno`, `inv_awo` (Rechnungsnr aus gewählter Rechnung: übergebene `JNUMBER` oder gewählte Rechnung der Session); Mail-Vorlagen aus `a_reports` (FIELD, NAME, LANGUAGE, CATEGORY mit Rückfall Sprache -> leer -> beliebig); Standard-Anhänge `c_code letter2` je Bericht+Sprache(+Gastcode); Zusatzbriefe `c_code letterinv` (Schlüssel = letzte 2 Zeichen des Reportnamens) werden zusätzlich als PDF gerendert; Fälligkeitsplatzhalter `<invoicedue>` aus `canceld1` oder `creditdue`; Absenderadresse bei Rechnung abweichend (Code ab Zeile 883).
- Quelle: controllers/a_mails.php:55-330, 536-562, 690-744, 883, 911, 1017-1090 (nicht komplett gelesen).

#### F-BIL-152 ZUGFeRD-Anhang
- Ist `receipt`-CONTROL Pos. 33 = `Z`, wird die PDF-Rechnung beim Mailversand mit `XRechnung::createZugferdFromPdfContent(pdf, ['IDENT','FIRM'])` in ein ZUGFeRD-PDF (eingebettetes XML) gewandelt; Fehler -> Meldung "ZUGFeRD" statt Versand. Einstellungen aus Migration `zugferd_settings`; XRechnung-Erzeugung selbst (CII/UBL, BT-Mapping `docs/xrechnung_bt_mapping.md`) gehört zu Teil A (lib/accounting/XRechnung.php).
- Quelle: controllers/a_mails.php:536-562, 911.

#### F-BIL-153 E-Rechnung über Billit (Peppol/KSeF) `Billit`
- Konfiguration c_code `billitapi` (CONTROL: client id, secret, redirect, refresh token, send-to-peppol 0/1, Umgebung PROD/Sandbox; Zusatz `partyid` = Billit-Firma). Secrets stehen im Klartext in c_code (nicht übernehmen).
- Ablauf `billitInvoice(data, filter, network='Peppol', attachPdf)`: Konfig lesen -> OAuth2-Refresh (neues Refresh-Token wird zurückgeschrieben) -> optional Rechnungs-PDF (Receipt-Report, Base64) nach `ExpiryDate` einfügen -> `POST v1/orders` -> bei `send_to_peppol=1` `POST v1/orders/commands/send` (Transporttyp Peppol oder KSeF); Peppol wird für Kunden ohne USt-IdNr übersprungen (KSeF immer); Erfolg wird in `s_reser.MEMO` vermerkt. Fehler: Antwort `{error}` und `exit`. Reentranz-Schutz `$isRenderingPdfAttachment`.
- Datenaufbereitung `billitPrepareInvoiceData`: Typ Invoice/Income, `OrderNumber=JINVNO`, `OrderDate=JINV_DATE`, `ExpiryDate=+30 Tage`, Zeilen: Menge, `UnitPriceExcl = round(PRICEA/(1+JTAX/100), 4)` (Rabatt vergessen), `VATPercentage=JTAX`, Referenz Artikel. **Festwerte im Code**: BuyerReference, USt-IdNr des Kunden, Sprache/Land DE (Platzhalter, Testdaten).
- Nur über Testaktion in `an_helper` erreichbar (kein regulärer Aufrufer im Repository).
- Quelle: lib/billing/Billit.php; controllers/an_helper.php:3773.

#### F-BIL-154 KSeF-API-Client `KsefApiClient` (lib/billing/ksfe.php)
- Polnisches E-Rechnungssystem: Sitzungen (`GET/DELETE /api/v2/auth/sessions`), Rechnung abrufen nach KSeF-Nr (XML), interaktive Session öffnen/schließen/Status/UPO, Rechnung verschlüsselt senden (SHA-256, AES-256-CBC). Unfertig: nutzt nicht initialisierte Property `$this->headers`, Session-Token-Funktion nicht implementiert. Kein Aufrufer.
- Quelle: lib/billing/ksfe.php.

### 2.11 Querschnitt

#### F-BIL-155 Journalnummern `getAndLockJournalNumberRecord`
- `c_number FIELD 'journalno'`: `NNUMBER` = Journalblatt (Teil von `JOURNAL`/`JOURNALNO`), `NNUMBER2` = laufende Belegnummer im Journal (`JOURNALPNO`, +1 je Rechnung/Storno), `ANUMBER` = Journalkennung (`JOURNAL`, 2 Zeichen relevant). Sperre auf `c_number` (bis zu ~20 Versuche); fehlt Sperre -> Abrechnung scheitert. Wert wird erst bei Commit persistiert (zusammen mit POS-Zähler).
- Quelle: models/mod_bill.php:1364, 2097.

#### F-BIL-156 Fehlerbehandlung, Meldungen, Alarme, Cron
- Meldungen: `msgbox02` Reservierung gesperrt, `msgbox14` Betrag geändert, `msgbox15` allgemeiner Fehler, `msgbox29` Kasse zu, `msgbox38` Fremdwährung Kassenstorno, `msgbox41` bereits storniert/nicht erlaubt, `msgbox411` TRANSACT 35, `msgbox413` Kasse ohne Fiskal nur Anzahlung, `msgbox952` ohne Betrag, `msgbox960` kein Stornorecht.
- Fehlerantworten sind uneinheitlich (`MSGBOX`, `errors`, `fieldErrors`, `['']`).
- Alarm: `ProductionAlertMailService::sendMailToAlexSteinhoff` bei DB-Rollback, Commit-Fehler, fehlgeschlagener Gutschein-Rückbuchung (Empfänger fest codiert im Service).
- Logs: `logs/void.log`, `logs/locknotexist.log` (Rechnungsnummer-Sperre fehlte), `logs/signerror.log`, `logs/fiscal-failed.txt`, `logs/billit.log` (enthält Tokens), `logs/eet-resend.log`.
- Cron `CronMiscController::reportJournalIncompletenessAction`: prüft `checkSumsCompleteness` (r_jour01-Logik, Journalsummen) und mailt Bericht an festen Empfänger; `resendOpenEetSalesAction` (nächtlich, extern geplant, ohne Parameter): Wiederversand unbestätigter EET-Verkäufe aller Firmen mit `SIGCREATE=3`.
- Quelle: models/mod_bill.php:1775-1800, 2048-2096; controllers/CronMiscController.php:55, 1600.

#### F-BIL-157 UI-Controller `BillingController` (Actions)
- `getOptionalConfirmationMessageBoxCode`, `checkInvoiceFields`, `billCheck`, `needsVoidInfo`, `bill`, `continueAfterCardTransaction`. `initController` verlangt `form` (POST), setzt Org/Firma wechselbar. `bill` speichert gewählte `JNUMBER` in der Session unter `ORG-FIRM-IDENT` (Quickfix, damit die Auswahl nach dem Abrechnen nicht springt); unerwartete Throwables werden als MSGBOX-JSON zurückgegeben. `loadReservation`: Modus `cash` oder `edit`; bei Kassenstorno wird der Reservierungspool geleert, um den echten `JSTATE` zu sehen.
- Quelle: controllers/BillingController.php.

#### F-BIL-158 Rechnungsaufbau Hilfsfunktionen (kleine Funktionen)
- `getAddress2` (F-BIL-112), `getCardAmount` (Cent + 3-stellige Währung aus `CURRENCY`), `getVoucherTransactionReferenceNumber` (`Firma/Reg(int)/POS-Rechnungsnr`; Kasse: Reg 0), `getJournalRows/getJournalRowsAll` (nur Positionen bzw. alle Zeilen der Rechnung), `preserve/restore/restoreFields` (Serialisierung des Abrechnungszustands), `getOrg/getFirm/getIdent`, `getTseErrorMessageBoxResponse`, `getVoucherErrorMessageBoxResponse` (Label-Code-Mapping), `sendAlertMail`, `logUnnoticedVoucherReversalFailure`, `readPosCNumberRecord`, `checkInvoiceNumberLockAndLogIfMissing` (nur Diagnose).
- Quelle: models/mod_bill.php (verteilt).

## (3) Daten

### Tabellen / Spalten (Altname -> Bedeutung)
**s_jhead** (Rechnungskopf; Key ORG, FIRM, IDENT, JNUMBER): `JNUMBER` Rechnungsindex in der Reservierung (Kasse: negativ bei Storno), `JMATCH` Matchcode/Bezeichnung ('*n' bei Neuanlage/Storno, 'start/monat/schluss' Österreich, Datum bei Gästekonto-Lauf), `JSTATE` (s. o.), `JINVNO`, `JPOSNO`, `JDAYNO` (POS-Tag+Seq), `JINV_DATE` (UTC), `JOURNAL/JOURNALNO/JOURNALPNO`, `AMOUNT/EAMOUNT` (Rechnungs-/Hauswährung, brutto), `CURRENCY/ECURRENCY`, `JPTYPE1-4` + `JPAMOUNT1-4` + `JPDETAILS1-3` (Zahlungsart Artikelcode / Betrag / Detail z. B. Gutschein), `JGROSS1-4/JTAX1-4/ETAXA1-4` (Steuerspalten), `JVPOSNO/JVINVNO/JVINV_DATE` (Verweis Original bzw. Storno), `VOIDREASON/VOIDMETHOD`, `VOID` (F/P/blank), `FACTURA` (Formularkreis), `MESSAGE/SIGNATURE` (Fiskal), `DOCNUM/SUPPLI` (IT/PL Drucker), `TRANSACT` ('05' Reservierung, '10' Kasse, '35' Sonderstatus), `GUEST` (Rechnungsempfänger), `GUESTCODE/NATION2` (Statistik), `ROOM`, `REG`, `JADDRESS/JADDRESS2`, `BOARDTYPE`, `ST_DISCOUNT`, `RUSER04/05`, `USER02`, `USER`, `CDATE` (Abrechnungszeit; '0000-00-00' bei Storno-Beleg), `WDATE`.
**s_journal** (Positionen): `JTYPE` ('', P, S, D), `JBUILDER`, `JSUBTYPE` ('1' Übernachtung, '2' sonstige Leistung, '3' Paket), `ARTICLE/ARTD1`, `JQUANTITY`, `PRICEA/AMOUNT` (Brutto, Rechnungswährung), `EPRICEA/EAMOUNT/ETAXA/EROUND` (Hauswährung), `JDISCOUNT`, `JTAX`, `VAT`, `ACCOUNT_J` (Erlöskonto/Zahlkonto), `JBEN_DATE` (Buchungs-/Periodendatum), `JREAL_DATE` (tatsächliches Leistungsdatum bei Rückdatierung), `JSWITCHCD`, `JBTEXT`, `ARRIVALS`, `OVERNIGHTS`, `MAINROW/ROOM/POSITION`, `PKEY`, `JRECNO`, plus Stempel wie Kopf.
**s_reser** (rechnungsrelevant): `JNUMBER` (letzte vergebene Rechnungsnr), `RECEIPT` (Rechnungsform), `PINAD/PINADC/PINADI` (Anzahlungssaldo, Währung, Token), `CREDITOPEN/CREDITC/CREDITDUE/CREDITDUEL` (offene Posten, Fälligkeit, Auto-Flag 'X'/'O'), `CHECKIO`, `GUEST_I/GUEST_R/GUEST_G/GUEST_RCO/GUEST_GCO` (Rechnungs-/Reservierungs-/Gruppengast), `ST_LETT_CU`, `MEMO`.
**s_firm**: `SIGCREATE`, `SPLITPER`, `SPLITDISC`, `INVNO_ST`, `ACCOUNT_P` (Anzahlung), `ACCOUNT_C` (offener Posten), `ACCOUNT_CA` (bar), `TERMD`, `TIMEZONE`, `ORGC/FIRMC` (Gastdatenbank-Firma).
**s_article** (Zahlungs-/Leistungsartikel): `ACCOUNT_J`, `VAT`, `PTYPE` (0 Standardzahlart, 5 offener Posten, 9 Anzahlung), `INP_PR`, `AR_ACCESS`, `AR_VOID`, `DISABLE`, `OVERNIGHTS`, `BALANCE`, `ST_INCL`, `ST_PAYMENT`, `AR01-10/Q01-10/PR01-10/DA01-10` (Paketzerlegung), `ARGR2/ARGR3`, `U_PAY`.
**c_number**: Zähler `pos-<POS>`, `journalno`, `gledger`, `iarchive` (Spalten NNUMBER, NNUMBER2..6, ANUMBER, SIGNATURE3..6, POOL/FORM/FIELD). **c_code**: `receipt`, `vat`, `austria`, `germany`/`germany1`, `italy`, `poland`, `czech`, `billitapi`, `letter2`, `letterinv`, `guarantee`, `ptype`, `ccinst*`. **c_genera**: `roundd`, `currency`, `aopenpos`, `jdayno`, `tseausfall`, `gledger`-Default, `articlepay`, `voidreason`, `voidr2`, `autovoid`. **s_cc** (Kartentransaktionen), Voucher-Transaktionstabelle (Repository), **r_invoice** (s. F-BIL-140), `s_reser_pr` (Leistungsplan/Preisliste je Reservierung), `s_reser_rb`, `s_dates`.

### Status-/Code-Werte
JSTATE: ''/2/3/9. TRANSACT: 05, 10, 35 (Bedeutung 35 ungeklärt). VOID: F/P/' '. FACTURA-Pos.1: 1..6. SIGCREATE 1..8. JTYPE ''/P/S/D. JSUBTYPE 1/2/3. JINVNO >= 50.000.000 = Zahlungsbeleg ohne Fiskalpflicht. `CREDITDUEL` 'X' Fälligkeit automatisch, 'O' offen/Auto-Billing. Gutschein-Detail `<code>|active`. Art. `*reader`, `*reader2`, `*reader3`, `*auth` als `ACCOUNT_J`-Platzhalter. Preis-Codes 999999.xx (Rest) und 999000.01-999099.99 (Prozent). Q=9999/9000 Spezialmengen.

### Auffälligkeiten
- Beträge in `s_jhead/s_journal` als DECIMAL, aber Rechnungslogik rechnet mit PHP-Floats und `==`-Vergleichen auf ''/0 (PHP-8-Risiko: `'' == 0` false).
- Datumsfelder `'0000-00-00'` statt NULL; viele char-Felder mit Blank-Padding (`JMATCH`, `ARTICLE`, `JPOSNO` char 3).
- Kopf trägt feste 4 Zahlungsspalten und 4 Steuerspalten (Obergrenzen!); Steuersatz 99.99 als "leer"-Sentinel.
- Zahlung und Leistung teilen sich `s_journal` (JTYPE), Zeilen-Stempel werden redundant in jede Zeile kopiert (JOURNAL, JINVNO, JPOSNO, JINV_DATE ...).
- `EAMOUNT` (Hauswährung) ist Quelle für Steuer, `AMOUNT` (Belegwährung) für Anzeige; Fremdwährungsrechnung hat Rundungsrest in `EROUND`.
- Mehrere Zeitbezüge: `JINV_DATE` UTC, `JBEN_DATE` lokales Datum, Sperrdatum `gledger` ohne Zeitzone.
- Fiskal-Zähler (`SIGNATURE3-6`) in `c_number` missbraucht.

## (4) Schnittstellen / Jobs
- Kartenzahlung: Terminal (lokal), Datatrans, Stripe (`CardTransactionService`, `s_cc`), asynchroner Rücksprung über Session-Store.
- Gutscheine: `VoucherService` (externe Gutscheinsysteme).
- Fiskal: DE TSE (Cloud-TSE oder lokale TSE per TCP), AT RKSV-Signaturdienst (HTTP, Chilkat), IT/PL Fiskaldrucker, HU szamlazz.hu, CZ EET (SOAP), ES TicketBAI/Verifactu, PT lokal SHA1.
- E-Rechnung: ZUGFeRD (lokal, `XRechnung`), Billit/Peppol (REST, OAuth2), KSeF (unfertig).
- Report-Server (`ReportRenderer`) für PDF; AWS-Rechnungsarchiv (`iarchive`).
- Kassen-/Gastro-Anbindung: `api::recordPosSale`, Gastrofix, Vectron, Hotapi (Gastronovi) -> `DiningChargeProcessor`.
- Cron/Jobs: `reportJournalIncompleteness` (Journalsummen), `resendOpenEetSales` (nächtlich extern), `iarchive` (Archivlauf), kein interner Cron für Auto-Billing (`rq_autobill` in api ist leere Hülle; `autoBill/billPrepaid/bookPrepayment/billTimePeriod` haben im Repository keinen internen Aufrufer - vermutlich von externem Code/Portal über andere Wege).
- Interne Mails: Rechnungsversand (`a_mails`), Alarm-Mails bei Abrechnungsfehlern.

## (5) Schwächen / Fehler im Altsystem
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

## (6) Empfehlung Neubau
**Entities**: `Invoice` (Kopf, unveränderlich nach Finalisierung, Status draft/finalized/cancelled-by/credit-note), `InvoiceLine` (Typ: service|payment|tax_line|package_component, mit Netto/Steuer/Brutto in Minor Units), `InvoiceTaxLine` (n Steuersätze statt 4 Spalten), `InvoicePayment` (n Zahlungen, nicht 4 Spalten; Methode, Betrag, Referenz), `InvoiceNumberSequence` (pro Serie: Jahr/POS/Typ; DB-Sequenz oder Zeilensperre), `CreditNote` als eigener Beleg mit Verweis auf Original (statt Spiegel-Zeilen mit negierten Vorzeichen), `FiscalSignature` (pro Beleg, Land, Rohdaten), `Statement` (Sammelbeleg mit Verweisen `statement_invoice`), `VatRate` (Satz + gültig_ab + Land), `SurchargeRule` (City-Tax/Service: Basis, Prozent, Vorzeichen, Artikel, Periodenmodus), `PackageComponent` (Zerlegung), `PrepaymentLedger`, `ReceivableLedger` (offene Posten), `ExternalPaymentTransaction`.
**Services/Actions** (je eine Klasse): `BuildInvoiceDraft` (Folio aus Leistungen), `SplitInvoice`, `ApplySurcharges`, `ComputeTaxes` (Rundung deterministisch: pro Position oder pro Satz, einmalig festlegen, BCMath/Integer-Cent), `ValidateInvoice` (Regelkatalog statt Länder-ifs), `FinalizeInvoice` (Transaktion: Nummer vergeben -> Fiskalsignatur über `FiscalDriver`-Interface -> Persistenz -> Domain Events; Karten-/Gutscheinvorgänge als Saga mit Kompensation / "authorize then capture"), `CancelInvoice` (erzeugt Gutschrift, nie Update des Originals außer Statusverweis), `AutoBill`, `BillPrepaid`, `BookPrepayment`, `BillTimePeriod`, `PostDiningCharge`, `RunGuestLedgerCutoff`, `RenderInvoicePdf`, `SendInvoiceMail`, `ExportEInvoice` (ZUGFeRD/XRechnung/Peppol als Adapter).
**Fiskaltreiber**: Interface + Implementierungen DE-TSE, AT-RKSV, IT, PL, HU, CZ, ES, PT; pro Kunde aktivierbar; Priorität laut Kundenland (Fachfrage).
**Weglassen/Zusammenfassen**: Kasse/Reservierung zu einem Pfad mit `source`; `w_journal`/`s_journal`-Doppelung; Net-Tax-Mechanismus als `SurchargeRule`; `rq_autobill`-Hülle; KSeF-Altcode (neu auf Basis der aktuellen KSeF-API); Billit-Festwerte; `eval` für Zahlungsziel (stattdessen strukturierte Regeln: "Abreise + N Tage"/"heute + N Tage"/Monatsende).
**Roadmap-Zuordnung** (11 Phasen siehe `/home/pi/pms/.planning/ROADMAP.md`; genaue Nummern beim Zusammenführen abgleichen): Kern Folio/Rechnung/Zahlung/Storno/Steuer = Billing-Phase; Fiskaltreiber und E-Rechnung = eigene Compliance-Phase (nach Kern, länderweise nach Bedarf); Kartenzahlung/Gutscheine = Payment-Integrationen; Auto-Billing/Prepayment/Zeitraum/Dining = Automatisierung nach Kern; Gästekonto-Lauf = Tagesabschluss/Night-Audit-Phase; Mailversand/PDF/Archiv = Dokumente-Phase; `r_invoice` = Sammelrechnung im Billing (als echte Entity).

## (7) Offene Fragen an Alex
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

## Nicht im Detail analysiert
- `controllers/a_reports.php` (Archivlauf `iarchive`, Report-Konfiguration, Zeilen 1190-1330 nur angelesen), Report-Vorlagen `R_INVOICE*` (in Migrationen/`custom/*.json`, Stimulsoft-Code), Migrationen `r_invoice_*`, `custom/assd20240803_standard_reports_letters.json`.
- `controllers/a_mails.php` (nur Rechnungsteile gelesen; Anhangsrendering, Versand, OAuth-Absender), `m_letter.php`.
- `models/mod_reservation.php` (Positionseingabe `addBillingsDgridRow`, `setPricea`, `children()`, `refreshTotal`, `CJournal`), `models/mod_f_rb.php` (Preisermittlung, `invoiceSplitPrice/Eprice`, Rest von `invoiceSplit` ab Zeile 4900), `Cf_rb::dates`.
- Fiskalmodule `FISCAL`, `FiscalIt`, `FiscalPl`, `FiscalHu`, `FiscalCz`, `FiscalCz2`, `FISCALES`, `TseCloud`, `CChilkat` (nur Aufrufstellen).
- `CardTransactionService`, `VoucherService`, `CardTransactionStore`, `s_cc`-Modell.
- `lib/accounting/*` (XRechnung, InvoiceNumberHelper: Teil A), `s_eod.php`, `a_journal.php`, `mod_journal.php`.
- `controllers/api.php` (recordPosSale nur Ablauf, Authentifizierung nicht geprüft), `an_helper.php` Billit-Testaktion, `an_helper` weitere Rechnungsfunktionen.
- `lib/gastrofix/*`, `lib/vectron/*`, `lib/hotapi/*` (nur Aufrufstellen von `DiningChargeProcessor`).
- Tests `tests/models/mod_bill/*`, `tests/controllers/r_invoice/*` (nur über die Doku `docs/test-coverage/cbill.md`, `billit.md` ausgewertet).

---

## Teildokument C – Kasse / Schichtabschluss (Bereich 03 Abrechnung, Kürzel BIL, F-BIL-200..299)

Quellen: `/home/pi/pms-legacy` (nur gelesen). Abkürzungen: `ctl` = controllers/, `v` = views/.
Wichtig vorab: `s_eod` ist **kein Nachtabschluss (Night Audit)**, sondern das **Schichtende/-beginn einer Kasse (POS)** mit Kassensturz, Differenzbuchung und Z-Bericht. Ein Hotel-Tagesabschluss (Datumswechsel, Logis-Auto-Buchung) liegt woanders (nicht in diesen Dateien).

### 1. Überblick (Teilbereich)

Kasse (`s_cash`) = Verkaufsdialog (Bon-Raster mit Artikel-Buttons, Zahlarten, Beleg abschließen, optional "aufs Zimmer buchen"). Der Beleg wird nicht hier, sondern in `CBill` (models/mod_bill.php, `cash=true`) bzw. `BillingService` (JS) fakturiert; die Kasse hält nur einen Pseudo-Reservierungsdatensatz `s_cash` je Kassen-Ident. Schichtsteuerung (`s_eod`, `s_count`, `a_jpos`, `s_move`) läuft über Zählerdatensätze in `c_number` (`pos-<pos>`, `journalno`, `znum-<pos>`, `gledger`, `tse-<pos>`) und schreibt Journalköpfe `s_jhead` mit TRANSACT-Codes (20 Zählung, 24/25 Kassendifferenz Beginn/Ende, 30 Kasseneröffnung, 40 Schublade). Stammdaten der Zählstückelung: `s_countca`.

Beteiligte Dateien: ctl/s_cash.php (1442 Z.), ctl/s_eod.php (1557), ctl/s_count.php (411), ctl/s_countca.php (269), ctl/posCookie.php (65), ctl/CAbstractPMSController.php (getPos), v/s_cash/view.phtml (2310 Z., JS), v/s_eod/list.phtml, v/s_count/view.phtml, v/s_countca/*, v/posCookie/*, models/mod_assd.php (getCashButtons, calculateTotalAmount, refreshPosd_stat, getAccountingReportName), models/mysql/mysql_s_jheadmodel.php (calcSEoodCashbeg/-Fields), mysql_s_eodmodel.php, mysql_s_cashmodel.php, mysql_s_journalmodel.php (lastCountedCash), lib/lib_settings.php (openDrawer), lib/fiscal/* (TSE etc.), ctl/helpers/ReservationsHelper.php (updateCashTable/Jhead/Journal), ergänzend ctl/s_move.php, ctl/a_jpos.php. Menü: conf/production/menu/PosAccounting.ini (menu010 Kasse, 020 Schichtbeginn/-ende, 030 Einlage/Entnahme, 032 Geld zählen, 035 Transaktionen, 060 Buchhaltung, 070 Kreditkarten).

### 2. Funktionskatalog

Rechte-Hinweis (gilt für alle): Zugriff nur über Menü-`level = 2`; `s_eod` hat `checkSecurityLevel()` auskommentiert (s_eod.php:37), `s_cash` hat keinen Rechtecheck, `s_countca` Stufe 20 (s_countca.php:19). Rechte aus Benutzerdaten: `RESERCASH` ('O' blendet Zimmerbuchung aus, 'X' zeigt sie), `SECLEVEL` (>= '80' = Button-Layout per Drag&Drop, **String-Vergleich**), `U_ACCESS`, `U_PAY`, `U_POSSAFE`, `R_FIRM` ('X' sperrt Org/Firm-Wechsel), `POS`.

#### F-BIL-200 Kasse öffnen / Bon-Dialog aufbauen
Zweck: Kassenfenster für die POS des Arbeitsplatzes starten. Ablauf: `viewAction` ermittelt POS (F-BIL-244), liest GET `ident` (Default = POS), `newInstance`, `quickCall`, `dialogid`. Beim ersten Aufruf (nicht newInstance und quickCall) wird die Kassen-Ident gesperrt (`LockHelper::getLock([org,firm,ident], dialogid)`); schlägt das fehl, Meldung msgbox021 (Kasse in Benutzung). Sonst Heartbeat-Update des Locks. Danach `initReser` lädt/erzeugt `s_cash`-Datensatz über `CResManager::getReservation(org,firm,ident,'cash')`; Ankunft/Abreise = jetzt (UTC); ohne `s_jhead` wird Rechnung 0 + leere Zweitgrid-Zeile angelegt, sonst Grids gefüllt. Aufgebaute Controls: Textfelder (pos, billsearch, duedate, docnum, discount, p_bill/p_addr/p_pay/p_book, jinvno, resers), Buttons (cmdfirm/edit/save/exit, cmdjtext/2, cmdpv, cmdpr, i_jcmddel/add/hadd/hdel/hsp/hsp2, i_calc, i_reser, cmdbill), Combos (jauto, i_jnumber, reserf, receipt, currency, jptype1-3), billingsGrid (Spalten index, squantity, jben_date, room, jselect, jquantity, article, artd1, arrivals, pricea, jdiscount, amount) und billingsTwoGrid (jnumber, jmatch, amount, currency). Zahlarten-Combos jptype1-3 aus `s_article.getPaymentTypes` (ST_PAYMENT='Y', PTYPE nicht 4/5, `U_PAY <= Benutzer-U_PAY`, nicht DELETE/DISABLE, ACCOUNT_J != `s_firm.ACCOUNT_P` = Anzahlungskonto ausgeschlossen); jptype4/jpamount4 sind readonly (= automatisch berechneter Restbetrag/offen). Konfiguration über `c_check`-Defaults: `cmdstyle` ('free,<x>' / 'big|small,big|small'), `gridwidth` (Default 2,0,10; Altwert -> 2,2,8), `cmdprice` ('Y' hängt Preis an Buttontext). `postroom`-Code (CONTROL "ptype,article") bestimmt Zahlart+Artikel der Zimmerbuchung. Barcode-Konfig `BarcodeConfig::load`. Quelle: s_cash.php:87-339, 341-362; v/s_cash/view.phtml:86-125.

#### F-BIL-201 Kassen-Instanz sperren (Default-Kasse / zusätzliche Instanz)
`lockDefaultCashRegisterAction`: Lock auf POS-Ident; Fehler -> msgbox021. `lockNewInstanceAction`: Ident = POS (3) + BENUTZERNAME (upper) + Ziffer 1..9; erste freie Instanz wird gelockt; ergibt neue Kassenfenster derselben POS pro Benutzer (max. 9). Ident ist char(17) in `s_cash.IDENT`. Quelle: s_cash.php:1191-1240; v:45-52.

#### F-BIL-202 Artikel-Button-Raster laden / Seitenwechsel
Buttons stammen aus `c_code` (FIELD='cmdcash', POOL ''=global oder org+firm, nicht DELETE). Es gibt 80 Positionen: Codes 01-10, 21-30, 41-50, 81-90, 11-20, 31-40, 71-80, 91-100(letzter -> '60'), plus Set-Zeichen (2. Stelle von `article`, z. B. "*B"): Farbe je Set (0/A/K/a/k orange `#ffdab3`, 1/B/L grün, 2/C/M blau `#4da6ff`, 3/D/N aqua, 4/E/O rosa, 5/F/P rot `#ff8080`, 6/G/Q lila, 7/H/R hellblau, 8/I/S violett, 9/J/T gelb). Auswahl pro Slot: Code+POS-spezifisch vor Code allgemein; bei zwei Treffern gewinnt der mit Pool. CONTROL-Spalten (feste Positionen): 0-7 Artikel, 90-93 Menge (0 / >999 / <-999 -> 1), 95 'Y' = versteckt, 96-98 Breite, 99-101 Höhe, 102-105 left, 106-109 top, 110-117 Artikel 2, 118-125 Happy-Hour-Artikel, 126-133 Happy-Hour-Zeit (HHMMHHMM), 134-140 Wochentage-Maske (7 Zeichen '1'). Bild: `c_code.IMAGE` (data:image) -> sonst `c_icons`-Datei in `pub/images/icons` -> Fallback Datei. Bei `cmdprice='Y'` wird Preis aus `s_pricelist` (heute, Artikel nicht beginnend mit # * $) an Beschriftung gehängt. Höhe-Default: 60px für 1-12, 21-32, 41-50, 71,72, 81-92, sonst 45px. Sonderfall "YHA": Breite 64 und Höhe 32 = Standard (Position wird ignoriert). Quelle: s_cash.php:996-1189; mod_assd.php:2469 (Initialaufbau), 2886 (Slot-Auswahl).

#### F-BIL-203 Button-Typen und Klickverhalten (JS)
Klick auf `cmdcash*`: Artikelcode-Präfix entscheidet: `*drawer` Schublade öffnen (F-BIL-231); `#...` springe zu Tisch-/Rechnungszeile (neue Zeile billingsTwoGrid mit jmatch); `*X` Button-Seitenwechsel (loadButtons); `$ZART` startet Abrechnung direkt mit Zahlart (jptype1 = Zeichen 2-7) und ruft `bill`; sonst Artikel (+optional Artikel 2, +optional Happy-Hour-Artikel) als Position hinzufügen, danach Speichern; Artikel mit `%` oder `#` (Prozentrabatt) lösen `refreshGridsTotals` aus. Happy Hour: aktiv wenn aktuelle Zeit (lokale Browserzeit) zwischen von/bis und Wochentag-Maske (Mo=0) '1' oder Maske leer; Rechts-Klick öffnet Button-Stammdatenmaske `c_code_b7`. Fokus springt ins Mengenfeld der letzten Zeile. Quelle: v/s_cash/view.phtml:320-546.

#### F-BIL-204 Button-Layout per Drag&Drop (Admin)
`positionButtonAction`, `sizeButtonAction` schreiben left/top (Spalten 102/106) bzw. Breite/Höhe (96/99) in `c_code.CONTROL` (auf 160 Zeichen gepadded), USER, CDATE. JS nur sichtbar bei `SECLEVEL >= '80'`; Doppelklick auf Sizer setzt auf 0 zurück. Serverseitig **keine** Rechteprüfung. Quelle: s_cash.php:936-992; v:150-221.

#### F-BIL-205 Button-Sektionen/Layoutstil
`getSections`: 'free' (absolute Position), 'big'/'small' (jeweils Sektion 1-12 und 13-20), sonst automatisch: Sektion klein wenn eine der zugehörigen Split-Buttons (2x/4x/8x, 30/50/90, 3x/7x/9x, 40/80/60) nicht `display:none`; Sonderfall 64x32 -> big. Quelle: s_cash.php:1246-1398.

#### F-BIL-206 Positionsgrid / Zahlungserfassung auf dem Beleg
Zeilenfelder: Menge (squantity), Datum (jben_date), Zimmer, Auswahl, Artikel (Combo, Reihenfolge per `popup014` umstellbar), Beschreibung (artd1), arrivals, Einzelpreis (pricea, editierbar je Artikel-`INP_PR`), Rabatt-%, Betrag. Bis zu 4 Zahlarten je Beleg (`s_jhead.JPTYPE1-4/JPAMOUNT1-4`); 4 ist der automatisch ermittelte Restposten. Währung per Combo; Zusatz: Dokumentnummer (`DOCNUM`), Fälligkeit (`DUEDATE`), Adresse (`JADDRESS`), Text (`JTEXT`), Rechnungsrabatt-% (`discount`, Enter löst `s_reser/changeReserField` aus), Belegsuche (`billsearch`), Mini-Rechner. Änderungen laufen asynchron über `s_reser/changeReserField` (key/value, mode 'cash'). Rechnungsaufteilung: `i_jcmdhsp` verschiebt die markierte Position in eine andere Rechnung (`i_jnumber`), `i_jcmdhsp2` "alles bis heute auswählen"; beides `s_reser/splitInvoice` (keys `splitInvoice`/`splitInvoiceTillToday`). Rechnungen (jnumber) werden im Zweitgrid gelistet; Hinzufügen/Löschen `i_jcmdadd/del`, `i_jcmdhadd/hdel`. Quelle: v:127-148, 225-300, 631-743, 661.

#### F-BIL-207 Kassenzustand speichern
`saveAction`: lädt Reservierungsobjekt (mode cash), zerlegt Köpfe ohne JSTATE per `Cf_rb::splitrecords` (Andreas Splitrecords), füllt billingsGrid, Transaktion: `updateCashTable` (DELETE+INSERT des s_cash-Datensatzes!), `updateJheadTable`, `updateJournalTable` (löscht/erzeugt bei jedem Save alle offenen Journalzeilen neu). Fehler -> Rollback, `resUndo` (Pool leeren), Meldung "Database Error Cash Register". Quelle: s_cash.php:364-427; ReservationsHelper.php:656.

#### F-BIL-208 Positionen prüfen (validateFields) – nur für "aufs Zimmer buchen"
Prüft je Journalzeile (JTYPE leer): Artikel vorhanden (check `article1`), nicht gesperrt (`DISABLE='Y'` und JBUILDER != 2 -> `article2`), keine Logis-/Anzahlungs-/Saldoartikel an der Kasse (`OVERNIGHTS != 0` oder `ACCOUNT_J == ACCOUNT_P` oder `BALANCE` gesetzt -> `article3`), Preis 0 bei `INP_PR != '0'` (`article4`), Benutzerrecht `U_ACCESS != 'Y'` und `AR_ACCESS` ('*' immer, '-' bei negativ, '+' bei positiv) (`article5`), Leistungsdatum fehlt (`article6` 'N' bei OVERNIGHTS, sonst 'M'). Void-Betrag: `AR_VOID` '*' / '-' bei <0 / '+' bei >0 (nur berechnet, nie verwendet). Liefert zusätzlich msgbox29 "POS geschlossen" wenn `pos-<pos>` ANUMBER Stelle 12 = 'C' und `aopenpos != 'Y'` und die aktuelle Tageszahl (`jdayno` = ANUMBER). Beendet still, wenn Währungsprüfung fehlschlägt oder alles 0. Quelle: s_cash.php:450-579.

#### F-BIL-209 Zustandsvergleich vor Verbuchen (saveCurrentState)
Vergleicht geposteten Beträge (amount, jpamount1-4) mit dem Serverzustand; bei Abweichung msgbox14 ("Beträge haben sich geändert"). Quelle: s_cash.php:581-601.

#### F-BIL-210 Beleg abschließen (Bon fakturieren)
JS `bill`: wartet auf Formular-Refresh, `BillingService.startBilling(reservationKey, jnumber, cash=true, captureAmounts, pos)`, `billing.checkInvoiceFields()` (Fehler -> setErrors, Abbruch), `cashDialog.save()`, `billing.complete()`; bei Misserfolg Refresh. Auslöser: Button `cmdbill`, `$`-Button, Barcode = `billingBarcode`. Die Fakturierung selbst (JSTATE, JINVNO, TRANSACT '10' (Kasse; '05' = Reservierung), TSE-Signatur, Journal) liegt in `CBill` (mod_bill.php:3401 u. a.) – gehört zu anderen Teilen des Bereichs. Beleg-Text Button wechselt per `jstate`-Code (0 offen, 2 gebucht, 3, 9) und Tooltip. Quelle: v:837-885, 661; s_cash.php:250-260.

#### F-BIL-211 Barcode-Scanner an der Kasse
Konfiguration Start-Taste+Modifier (`BarcodeConfig`), im Dialog `barcodeReceiver`; gescannter Code == `billingBarcode` -> Abschluss; sonst `articleService.resolveEanCode(org,firm,ean)` -> Artikel, Menge 1, hinzufügen + speichern. Quelle: v:779-835.

#### F-BIL-212 Buchen aufs Zimmer – alle Artikel (storeReser)
Gast wird über Reservierungsauswahl `reserf` gewählt (F-BIL-214). Für jede w_journal-Zeile mit Menge != 0, Artikel gesetzt, JBUILDER != 2 (keine Steuerzeile) wird in der Ziel-Reservierung (mode 'edit') ein `s_reser_pr`-Eintrag angelegt: ITEMID=letzte+1, PRORDER=ITEMID, LOCKED='Y', BILLDATE=Leistungsdatum, BILLIT='42', BILLTIMES=Menge, PRICEA, PRICEC=Kassenwährung, INFO = "[#Zimmer ]<erste 3 Zeichen Kassen-Ident> <USER> <JDAYNO als JJJJ-MM-TT/SS>", JPOSNO, JDAYNO, CDATE 0000, WDATE jetzt. Kassen-Journalzeilen des Belegs werden entfernt, Beträge auf 0 gesetzt, Reservierung `BILLED='O'`; Transaktion über beide Datensätze, danach Reservierungs-Lock frei. Quelle: s_cash.php:671-803.

#### F-BIL-213 Buchen aufs Zimmer – nur Gesamtzahlung (storeReserTotal / billRoom)
Zuvor wird der Beleg regulär mit Zahlart `roomPtype` (aus `c_code postroom`) abgeschlossen (JS `billRoom`); danach wird ein einzelner `s_reser_pr` mit Artikel `roomArticle` (postroom), Preis = Zahlbetrag jpamount1, BILLDATE = lokales Datum der Firma, INFO = "[#Zimmer ]<letzter Beleg erstes Wort z. B. 003/00070560>" angelegt (`mb_strstr` -> false wenn Leerzeichen fehlt). Ergebnis: Kassenzahlung wird als Forderung auf das Gästekonto gebucht (Gäste-Saldo). Quelle: s_cash.php:806-908; v:886-983.

#### F-BIL-214 Gastsuche für Zimmerbuchung (fillReser)
Dropdown aller **eingecheckten** Reservierungen (`SUBSTRING(REGCODE,1,1)='2'` oder `ST_INVOICE='B'`, Abreise nach Registrierdatum der Firma, Anreise <= Registrierdatum, CHECKIO != '8', JAUTO != 'M'); Suche über MATCH1 (LIKE), REG (exakt), Gastnamen 1-3, Zimmer (6 Zeichen). Anzeige: Match, Reg, Ident, Zimmer, Ort, Name. Quelle: s_cash.php:429-447; mysql_s_cashmodel.php:26-56.

#### F-BIL-215 Zahlart-Umleitung (tableRevert / rollbackRevert / releaseReservation)
Beim Zimmerbuchen wird `JPTYPE1` des Belegs geleert und Zimmer/Beschreibung an `JADDRESS` angehängt; Ziel-Reservierung wird gelockt (`s_reser`), sonst msgbox62; Ziel mit `JAUTO='M'` (Gruppen-Master) oder unbekannt -> msgbox63. `rollbackRevert` stellt JADDRESS/JPTYPE1 zurück (msgbox64). `releaseReservation` gibt den Lock der Ziel-Reservierung frei. Quelle: s_cash.php:603-668, 1404-1418; v:1060-1135.

#### F-BIL-216 Prozentrabatt-Refresh (refreshGridsTotals)
Lädt Reservierung (org/firm/ident/mode), setzt Pfad `count`, liefert JSON aller Grids und Summen, damit Prozent-Rabatt-Artikel (`%`/`#`) ihren Betrag aus dem Beleg neu errechnen. Quelle: s_cash.php:1421-1440.

#### F-BIL-217 Bon-Druck / Vorschau
`cmdpr` (Druck) / `cmdpv` (Vorschau) -> `CashDialog.reportPreview`; Receipt-Combo `receipt` (s_reser.RECEIPT; `disableUnavailableReports`); linke Maustaste druckt Gast-Unterschriftsbeleg, rechte überspringt. Berichtsname: `CAssd::getAccountingReportName(basis, pos)` wählt `a_reports.NAME` in Reihenfolge Basisname + Cookie-POS + Sprache > + Parameter-POS + Sprache > + Sprache > Basisname. Quelle: v:620-625, 1076-1090; mod_assd.php:2443.

#### F-BIL-220 Schichtdialog "Beginn/Ende" öffnen (s_eod list)
Seite 1 zeigt POS (Combo `posd` mit Kasse + zugehörigem Safe, nur wählbar wenn `U_POSSAFE='Y'` und Safe != Kasse und `canUserSwitchPos`), Tagesnummer `jdayno` im Format JJJJ-MM-TT/SSSS aus `c_number pos-<pos>`.ANUMBER (Stellen 1-4,5-6,7-8,9-12), Org/Firm-Wechsel (gesperrt bei `R_FIRM='X'`). POS-Ermittlung: Cookie `POS` + User-POS, sonst Cookie, sonst blank+User-POS (c_code `pos`; erste 3 Zeichen CONTROL). Typ der Handlung (`typeProcess`): 'begin' wenn POS geschlossen (ANUMBER[11]='C'), 'end' wenn offen (`checkShiftProcessing`, JS). Dreiseitiger Ablauf: Seite 1 Kassenstatus, Seite 2 Zählgrid (`cashGrid`), Seite 3 Kassensturz-Ergebnis (cashbeg … cashminus, cashtext). `updateValuesAction` aktualisiert Defaults + Zählgrid für andere POS. Quelle: s_eod.php:40-255, 135-142; v/s_eod/list.phtml:44-60, 328-540.

#### F-BIL-221 POS sperren für Schichtvorgang (lockCnumber)
Sperrt `c_number pos-<pos>` für den Dialog (kein Retry). Falls `c_code posd` CONTROL[120]='Y' (oder POS '015' und Flag != 'N') zusätzlich Lock `m_internet` (Internet-Buchungsabruf läuft -> Fehler). Antwort: success, msgbox02 (belegt, "nochmal versuchen") oder Fehler. Bei Firm `SIGCREATE='6'` (DE-TSE) prüft es `c_number tse-<pos>`.ANUMBER (Datum): < heute -> `tsebackup=true`. Quelle: s_eod.php:1338-1389.

#### F-BIL-222 TSE-Backup (tseBackup)
Nur `SIGCREATE='6'`. Lokale TSE (Setting `tsecloud != 'Y'`): `FISCAL::storeTseInfo` + `FISCAL::export` (Backup in `s_tsebackup`), sonst Fehler "TSE Backup fehlgeschlagen". Cloud-TSE: nur bei `date('w')==1` (Montag, Kommentar sagt "first day of month") `w_tsecloud::closeOpenTransactionsAction(tseId)` (TSE-ID aus `c_code germany1` CONTROL Feld 2). Läuft vor Kasseneröffnung. Quelle: s_eod.php:1530-1556.

#### F-BIL-223 Kasse eröffnen / neue Schicht beginnen (changePOSDayNumber)
Nur wenn POS geschlossen ('C'); sonst Fehler "POS already open!". Neue Tagesnummer: Schichtnr = Stellen 9-10 + 1; wenn ANUMBER-Datum >= lokales Datum: Datum + neue Schichtnr (2-stellig <10, sonst unformatiert), sonst heutiges Datum + '01'. TSE-Signatur (SIGCREATE='6') mit "Kasseneroeffnung"/"SonstigerVorgang". Locks: `journalno`, Z-Zähler (`znum-<pos>`). `newHead(30)`: Journalkopf TRANSACT 30 mit JINVNO = neuer POS-Belegzähler (`NNUMBER+1`, bei `INVNO_ST='Y'`: `NNUMBER2+1+50000000`), IDENT = POS(3)+Journal(2)+JOURNALPNO rechtsbündig 12, JDAYNO neu, JSTATE '2', JBLOCKNO 0; zugehörige Leerzeile in `s_journal` (JTYPE ' ', JBUILDER '1'). `s_eod`-Datensatz (Z-Nr = `znum.NNUMBER - 90000000 + 1`) wird angelegt/aktualisiert mit JINVNOS. Danach, falls `c_code posd` CONTROL[36..65] (Schubladen-Adresse) gefüllt: eigener Journalkopf TRANSACT 40 + TSE "OeffnenSchublade", Fehler dabei brechen nicht ab, anschließend physisches Öffnen (F-BIL-230). Antwort: neue `jdayno`. Eine Transaktion pro Teil (Zähler, POS, Z-Zähler, s_eod, Kopf, Zeile). Quelle: s_eod.php:1036-1283.

#### F-BIL-224 Geld zählen / Zählprotokoll buchen (bookCountedCash, TRANSACT 20)
Eingabe: Zählgrid (Artikel=Stückelung, Menge, Preis, Währung, Betrag), `lastCount` (Wiederholung ohne Änderung -> **nicht erneut buchen**, nur Summen zurück), `posd`, `form` ('s_count' oder s_eod). Summe: `calculateTotalAmount` (Σ je Zeile AMOUNT, in Hauswährung umgerechnet über `exchange()`, gerundet auf Setting `roundd`). TSE-Signatur bei SIGCREATE='6': Vorgang "SonstigerVorgang", Daten `Geldzaehlung^<Summe>`. Nummern: POS-Belegzähler +1 (INVNO_ST-Regel wie oben), `journalno` gesperrt, NNUMBER2+1. Journalkopf: TRANSACT 20, JSTATE '2', AMOUNT/EAMOUNT = Summe, JDAYNO aus POS, CURRENCY = Hauswährung. Je Gridzeile mit numerischem Betrag eine `s_journal`-Zeile (JTYPE 'C', Artikel, Menge, Preis, Währung, ECURRENCY, **ohne** Leistungsdatum); leeres Zählgrid -> eine Zusammenfassungszeile (JBUILDER '1', JBEN_DATE lokal). Antwort in s_eod: Ergebnis von `calcFields` (F-BIL-226), in s_count: Reportname + Kopf/Zeilen für Beleg-Druck. Quelle: s_eod.php:257-463.

#### F-BIL-225 Zählmaske "Geld zählen / Schublade" (s_count)
Eigenständiger Dialog (Menü 032): POS wie F-BIL-220, Zählgrid aus `s_countca` (gültig heute: `POS=''` oder = POS und `DFROM <= heute` und (`DTO='0000-00-00'` oder `heute <= DTO`)), Spalten editierbar gemäß INP_QU/DE/PR/CU/AM = 'Y' (sonst readonly), Total live (`totalSum`), Letzte Zählung wiederholen (`lastCounting`/`lastCountedCash`: Zeilen des jüngsten Kopfs TRANSACT 20 zur IDENT-Vorsilbe `<POS><Journal>`), Buttons Schublade (cmddrawer), Zählen/Löschen (recash/delcash), Buchen (cmdcash), Druck/Vorschau; Meldung msgbox32 bei Summe 0 (Bestätigung). Ruft `s_count/check` (POS sperren/öffnen), danach `s_eod/bookCountedCash` mit form='s_count'. Quelle: s_count.php:29-172, 174-219; v/s_count/view.phtml.

#### F-BIL-226 Kassensturz-Berechnung (calcFields)
Formeln (Rundung `roundd`): `cashbeg` = `eamount` des letzten Zählkopfs (TRANSACT 20) desselben Journals und POS mit `jdayno < aktuelle jdayno` (Vorschicht-Zählung), sonst 0. Summen über alle Journalzeilen der aktuellen Schicht mit `ACCOUNT_J = s_firm.ACCOUNT_CA` (Kassenkonto) **oder** `JTYPE='P'`:
- Kassenkonto und TRANSACT 24/25 -> `cashdiffst += EAMOUNT` (Differenzen);
- sonst TRANSACT >= 15 (Buchhaltungsvorgang: Einlage/Entnahme 15-18 …) -> EAMOUNT >= 0: `cashcredit +=`, sonst `cashdebit -=` (positiv gehalten);
- sonst (<15: Verkauf 05/10, Korrektur 12) -> `cashsales +=`;
- `paycash += EAMOUNT` für Kassenkonto; `payall += EAMOUNT` für alle Zeilen.
`cashcalc = cashbeg + cashdiffst + cashcredit - cashdebit + cashsales`; `residue = cashcount - cashcalc`; `<0` -> `cashminus`, `>0` -> `cashplus`. TRANSACT ist `char(2)`, Vergleich `>= 15` ist numerisch-lose (Buchstaben kippen). Quelle: s_eod.php:465-533; mysql_s_jheadmodel.php:297-313.

#### F-BIL-227 Kassendifferenz buchen + Schicht abschließen/beginnen (bookCashForShift)
Parameter `typeProcess` 'begin' | 'end'. Ablauf: TSE-Signatur bei SIGCREATE='6' (Daten `Beleg^0.00_0.00_0.00_0.00_<Diff>^<Diff>:Bar`, Vorgang "Kassenbeleg-V1"); lock `journalno`; bei 'end' zusätzlich Z-Zähler lock. Kopf via `newHead(25)` bei Ende, `newHead(24)` bei Beginn. Z-Nummer = `znum.NNUMBER - 90000000 + 1`; Kopf-`JBLOCKNO` = Z-Zähler vor Inkrement (also Z-1 + 90000000). Sicherheits-Check: Ende bei bereits 'C' -> Fehler "Wrong type of process". Beim Ende wird `pos-<pos>`.ANUMBER auf 11 Stellen gepadded + 'C' (Kasse geschlossen). Kopf: AMOUNT = EAMOUNT = `cashcount - cashcalc`, JTEXT = Textbericht (20 Zeichen Label + 15 rechtsbündig Betrag + Währung je Zeile: cashbeg, cashdiffst, cashcredit, cashdebit, cashsales, [Leerzeile], cashcalc, cashcount, [Leerzeile], cashplus oder cashminus, optional cashtext), SIGNATURE. Zwei Journalzeilen (Doppelbuchung): (1) Differenzkonto: `ACCOUNT_S` (Überschuss, Diff >= 0) oder `ACCOUNT_D` (Fehlbetrag) mit Gegenkonto `ACCOUNT_CA`, JTYPE ' '; (2) Kassenkonto `ACCOUNT_CA` Gegenkonto = Differenzkonto, JTYPE 'P'. Leistungsdatum (JBEN_DATE): Ist Setting `jdayno > 0` und POS-Tagesnummer vorhanden und `jdayno_date > gledger` (Hauptbuch-Sperrdatum `c_number gledger`) -> Datum der Schicht (ANUMBER[0..7]); sonst `gledger + 1 Tag`; wenn Sync aus: lokales Datum des Kopfs. Hat das Differenzkonto eine MwSt-Gruppe (`c_code account` CONTROL[78..79]): `JTAX` aus `Cf_rb::getJtax(jben_date, vat, org, firm)`, `ETAXA = round(brutto/(100+JTAX)*JTAX, 2)`, `VAT`. Bei Ende `s_eod` mit PAYALL = payall + Diff, PAYCASH = paycash + Diff, JINVNOE, JINV_DATE, CDATE; Z-Zähler +1. Einmal-Transaktion (journalno, pos, znum, s_eod, jhead, journal), Locks anschließend frei. Danach Fiskaldrucker-Z: Italien (`SIGCREATE='4'`, `c_code italy`: IP, Flag Z!='N' -> XML `printZReport` an `/cgi-bin/fpmate.cgi`), Polen (`SIGCREATE='5'`, `c_code poland` -> XML `ESR ... NFS="Z"`). UI: Warnung (msgbox33) wenn Differenz > +10 oder < -10 (hartcodierte Schwelle, Währungsunabhängig), sonst Bestätigung msgbox31. Bei Ende öffnet UI anschließend a_jpos (POS-Journal/Abschlussbericht). Antwort: `reportName` (`getAccountingReportName('s_eod', pos)`) + `reportData` -> Bericht `eodrep` (a_reports/reportData, Z-Bericht). Quelle: s_eod.php:621-967; v/s_eod/list.phtml:115-190.

#### F-BIL-228 Z-Bericht-Datensatz (s_eod) und Z-Zähler
Tabelle `s_eod` (PK JOURNAL, JPOSNO, ZNUM): beim Beginn angelegt aus `c_code germany3` (Firmen-/Lizenznehmerdaten NAME, STREET, ZIP, CITY, COU, STNR, USTID, L_*; Werte beginnend mit "s_firm." werden aus der Firma gelesen), POS_SERIAL (`c_code germany1` erstes Feld), POS_VERSION (`c_genera version`); beim Ende ergänzt (JINVNO/JINVNOE, JOURNALNO/PNO, JINV_DATE, PAYALL, PAYCASH). Z-Zähler `c_number znum-<pos>` (Start NNUMBER 90000000, USER '*SYSPMS3'). Verwendung: DSFinV-K/GoBD-Export (`lib/fiscal/dsfinv_k.php`, nur Referenz, nicht im Detail), `a_jpos`. Quelle: s_eod.php:535-619.

#### F-BIL-229 Schichtende kurz (a_jpos closePOS) – Abgrenzung
`a_jpos::closePOSAction` schließt die Schicht **ohne** Kassensturz: ANUMBER 'C', trägt der letzten POS-Zeile (JOURNALPNO DESC) die nächste Z-Nummer in JBLOCKNO ein; bei DE-TSE nur für POS aus `c_code germany/exclude` erlaubt und wird sofort wieder geöffnet. Nicht im Detail analysiert (anderer Controller). Quelle: a_jpos.php:143-.

#### F-BIL-230 Schublade öffnen (openCashDrawer, TRANSACT 40)
Aus Schichtbeginn/Zählung/Kassen-Button `*drawer`. Voraussetzung: `c_code posd` CONTROL[36..65] nicht leer. TSE-Signatur "OeffnenSchublade". Lock `journalno`, `newHead(40)` + Leerzeile, Transaktion, dann `CSettings::openDrawer(org,firm,pos)`: Adresse `ip[:port]` (Default 9100) aus CONTROL[36..65], Befehl `return <CONTROL[66..111]>;` wird per **`eval()`** ausgeführt und per `fsockopen` an die IP geschrieben (nur gültige IP, Timeout 10 s). Parameter `autoreleaselock='Y'` gibt `pos-<pos>`-Lock frei (kommt aus `s_count/openCashDrawerDirectly`). Quelle: s_eod.php:1391-1528; lib_settings.php:607-640.

#### F-BIL-231 Schublade direkt aus dem Menü (openCashDrawerDirectly)
Wie `s_count/check`, aber für die POS des Arbeitsplatzes, Lock-Dialog fest 2023; öffnet bei geschlossener POS nur wenn `aopenpos`='Y' (s. F-BIL-232), danach ruft JS `s_eod/openCashDrawer`. Quelle: s_count.php:321-409; v/s_cash/view.phtml:335-358.

#### F-BIL-232 Zählung vorbereiten: POS prüfen/automatisch öffnen (s_count check)
Sperrt `pos-<pos>` (Retry-Variante), liest erneut; fehlt der Zähler, wird er mit `ANUMBER = heute(UTC)+'01'` angelegt. Ist die POS geschlossen ('C'): bei `aopenpos='Y'` automatisch öffnen: wenn ANUMBER-Datum >= (lokale Zeit minus `c_genera jdayno` Minuten) -> letzte vier Ziffern von Stelle 7-10 (Tag+Schicht) +1, sonst heutiges Datum + '01'; bei 'N' -> msgbox29 (POS geschlossen). Sonst msgbox15. Lock bleibt gehalten bis `bookCountedCash`. Quelle: s_count.php:221-311.

#### F-BIL-233 Kassenstatus abfragen (getPosdStat / refreshPosd_stat)
Gibt Stelle 12 von `pos-<pos>`.ANUMBER zurück: 'C' = geschlossen, ' ' = offen/unbekannt. Quelle: s_count.php:313-318; mod_assd.php:2810.

#### F-BIL-234 Summe der Zählung (totalSum)
POST `cashGrid` JSON -> Σ umgerechnet (s. F-BIL-224). In `s_eod` und `s_count` identisch (Duplikat). Quelle: s_eod.php:1329, s_count.php:212.

#### F-BIL-235 Letzte Zählung wiederholen (lastCountedCash / lastCounting)
Zeilen des jüngsten Kopfs mit TRANSACT 20 und IDENT LIKE `<posd><journal>%` (ORDER BY WDATE DESC), PRICEA formatiert; Antwort `success` mit Zeilen (Keys klein). Quelle: s_eod.php:1285-1310; s_count.php:174-210; mysql_s_journalmodel.php:212-223.

#### F-BIL-240 Zählstückelung Stammdaten – Liste/Grid/Suche (s_countca)
Ein Satz je Artikel (PK ARTICLE, **ohne Org/Firm** -> für alle Häuser gleich): POS ('' = alle), DFROM/DTO Gültigkeit, JQUANTITY (Default-Menge), ARTD1, PRICEA (Nennwert), CURRENCY, AMOUNT, INP_QU/DE/PR/CU/AM (Eingabe-Flags je Spalte). Liste mit Seiten à 500, Sortierung ARTICLE, Suche (`searchGrid`, `>=` Prinzip). Recht: Sicherheitsstufe >= 20. Quelle: s_countca.php:22-127.

#### F-BIL-241 Zählstückelung anlegen / kopieren / ändern / löschen
`add`/`copy` (identisch): Prüfung Duplikat (ARTICLE), USER = Benutzer (upper), WDATE jetzt; `save`: USER, CDATE jetzt; Sicherheitsstufe < 30 darf INP_*-Flags nicht ändern (Werte werden aus dem Altsatz zurückgesetzt – nur in `save`, nicht in `add`/`copy`); `delete` nach ARTICLE. Quelle: s_countca.php:129-251.

#### F-BIL-244 POS-Zuordnung (getPos) und POS-Cookie (posCookie)
`getPos(org,firm)`: aus Cookie `POS` (3 Zeichen, nur alphanumerisch, sonst 3 Blanks) + Benutzer-`POS` über `c_code pos` (drei Suchschlüssel: Cookie+' '+UserPOS, Cookie, 4 Blanks + UserPOS); Rückgabe erste 3 Zeichen CONTROL, sonst 3 Blanks. `posCookie::indexAction`: POST `pos` setzt Dauer-Cookie `POS` (bis 2147483647, Domain aus `HTTP_X_FORWARDED_HOST`) und lädt neu ("POS-Station geändert"). `encryptAction`: loggt aus und liefert URL `<Referer>?pos=<base64(pos)>` (Aktivierungslink für einen Arbeitsplatz; base64 ist keine Verschlüsselung). `assign`-View: Zuordnungsseite. Quelle: CAbstractPMSController.php:180-225; posCookie.php:20-64.

#### F-BIL-250 Einlage / Entnahme zwischen Kassen und Safe (s_move) – Randbereich
(Menü 030, nur kurz erfasst; eigener Controller.) Vorgänge TRANSACT 15 (Kassenbeleg "Bar"), 16, 17 (nur Gegenkasse), 18 (nur Quellkasse): bucht pro Seite einen Journalkopf + Zeile (JTYPE 'M', ACCOUNT_J = ACCOUNT_CA), Betrag -amount auf POS-Soll-Seite, +amount auf Gegenseite, Doppelnummern aus beiden POS-Zählern, TSE-Signatur je POS (bei 15: `Beleg^…_<±Betrag>^<Betrag>:Bar`), automatische POS-Eröffnung wie F-BIL-232, Bestätigung msgbox31, Bericht `s_move`/`s_moveitems`. Fremdwährung: EAMOUNT per `exchange()`, aber `s_jhead.CURRENCY` bei 16-18 Hauswährung. Quelle: s_move.php:88-651.

#### F-BIL-251 Gäste-Salden / Debitoren / Offene Posten – Abgrenzung
In diesen Controllern gibt es **keine** Debitoren-/OP-Verwaltung. Berührungspunkte: (a) "Aufs Zimmer buchen" (F-BIL-212/213) schreibt `s_reser_pr` = Forderung auf das Gästekonto (Folio) der Reservierung; (b) Zahlart 4/5 und `PINAD`-/`CREDIT*`-Felder in `s_cash`/`s_reser` (Anzahlung, Kredit) werden in der Kasse nicht bedient (Anzahlungskonto `ACCOUNT_P` wird aus der Zahlartenliste ausgeschlossen, Logisartikel an der Kasse gesperrt); (c) Konto-Rollen `s_firm.ACCOUNT_C` (Debitor/City-Ledger vermutet), `ACCOUNT_P` (Anzahlung), `ACCOUNT_CA` (Kasse), `ACCOUNT_S`/`ACCOUNT_D` (Kassenüberschuss/-fehlbetrag). OP-Mahnwesen (`a_dates`), Reservierungs-Folio und Buchhaltung (`s_acc`) siehe andere Teildokumente.

### 3. Daten

#### Tabellen und Schlüsselspalten (Altname -> Bedeutung)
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

#### Status-/Code-Werte
- `pos-<pos>.ANUMBER` Aufbau: Stellen 1-8 Datum JJJJMMTT, 9-10 Schichtnummer (bei Auto-Wiederöffnung stattdessen "TT+SS als 4-stellige Zahl +1" ab Stelle 7), Stelle 11 Blank, **Stelle 12 = 'C'** geschlossen. Anzeige "JJJJ-MM-TT/SSSS".
- `JSTATE`: '' offen, '2' gebucht (alle Schichtbelege), 3, 9 (Storno/gesperrt; Texte aus c_code `jstate`).
- `TRANSACT`-Werte siehe oben; relationale Vergleiche (`>= 15`, `> 10`) auf char(2) sind fehleranfällig.
- IDENT-Regel Schichtbelege: `<POS3><Journal2><JOURNALPNO rechtsbündig 12>` (in s_move 11 bzw. 12 – uneinheitlich).
- Buttons `article`-Präfixe: `*`, `#`, `$`, `%`; Menge -999..999.

#### Auffälligkeiten (Daten)
- Tabellen ohne Mandantenschlüssel: `s_countca`, `s_eod`, c_number-Zähler (POS-/Journalzähler gelten systemweit), `lastCountedCash` filtert nicht nach Firma.
- Flags/Quasi-Typen: Status im 12. Zeichen eines Textfelds; Konfiguration als feste Spalten in `c_code.CONTROL` (160 Zeichen); Datumsfelder mit `0000-00-00`; Zähler als decimal(20,6).
- `JDAYNO char(10)` zu kurz für 11-stellige Tagesnummer nach Schicht 99; `s_cash.IDENT char(17)`.
- Betrag Bar/EAMOUNT-Rundung: `round(...,2)` fest für ETAXA, sonst `roundd`.

### 4. Schnittstellen / Jobs

- **Kein Cron** für Kasse/Schichtabschluss. Der Abschluss ist rein manuell (Benutzer). Auto-Eröffnung nur durch `aopenpos='Y'` beim nächsten Verkauf/Zählen/Schublade (nicht in DE-TSE-Betrieb: `FISCAL::sign` verweigert dann). Externe Scheduler rufen `cronMisc/...` (siehe CLAUDE.md des Altsystems), aber keine Aktion für Schichtabschluss gefunden.
- **TSE Deutschland (SIGCREATE '6')**: Signatur für Eröffnung ("Kasseneroeffnung"), Zählung ("Geldzaehlung^<Summe>"), Schublade ("OeffnenSchublade"), Differenzbeleg ("Kassenbeleg-V1" `Beleg^0.00_0.00_0.00_0.00_<Diff>^<Diff>:Bar`), Warenbewegung (s_move); lokale TSE per TCP-Socket (Epson) oder TSE-Cloud (`TseCloud`, `w_tsecloud`); Backup/Export (`s_tsebackup`); Prüfungen: `tsehosts` (zulässiger Ausführungsrechner), `tseausfall`, `aopenpos` muss 'N', `INVNO_ST` darf nicht 'Y'.
- **Fiskaldrucker IT** (HTTP fpmate.cgi, XML `printZReport`), **PL** (XML `ESR ... NFS="Z"`).
- **Kassenschublade**: TCP-Socket Port 9100 mit Befehl aus `c_code posd`.
- **Berichte**: `a_reports/reportData` mit Feld `eodrep`/`cmdprint` (Z-Bericht), Reportnamen-Varianten s_eod/s_count/s_move(+items) je POS+Sprache.
- **Export**: DSFinV-K / GoBD: `lib/fiscal/dsfinv_k.php` (`start`, `GoBD`, `r_jpos01d`, `dsfinvk2`, `writeFile`, `zip`), ausgelöst über `w_tse` (nicht in dieser Teilanalyse im Detail). s_eod liefert dafür Z-Nummern, Firmendaten, Kassenseriennummer.
- **Internet-Buchungsabruf (`m_internet`)**: wird während Schichtvorgang an POS 015 (oder Flag) per Lock gestoppt.
- **Menü/Mehrhaus**: Org/Firm-Umschalter (`setOrgFirmChangable(true)`), Berechtigung `R_FIRM`.

### 5. Schwächen / Fehler im Altsystem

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

### 6. Empfehlung Neubau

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

### 7. Offene Fragen an Alex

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

### Nicht im Detail analysiert

- `models/mod_bill.php` (CBill: Fakturierung, TSE/Länder-Logik, Storno), `lib/accounting/*` (JournalEntryBuilder, InvoiceNumberHelper, JournalNumberHelper), `models/mod_f_rb.php` (`splitrecords`, `getJtax`), `CReservation`/`CResManager`/`ReservationsHelper` (Reservierungsobjekt mode 'cash'/'edit').
- `lib/fiscal/*` (FiscalDe, Tse, TseCloud, FiscalIt/Pl/At/Es/Hu/Cz/Be, dsfinv_k.php (2000+ Zeilen)), `controllers/w_tse.php`, `w_tsecloud.php`, `w_fiscales.php`.
- `controllers/a_jpos.php` (nur Anfang gelesen), `s_move.php` (bis auf Hauptlogik), `s_journal.php`, `s_acc.php`, `s_cc.php`, `a_accstock.php`, `a_dates.php`, `a_reports.php` (Berichtsrendering des Z-Berichts), Berichtsvorlagen (`a_reports.CODE`, `migrations/common/*s_eod_report_update`).
- `v/s_cash/view.phtml` Teile ohne Geschäftslogik (HTML-Layout ab ca. Z. 1300), `v/s_countca/*`, `v/posCookie/*` (nur Existenz).
- JS-Dialogbibliothek (`dlg.*`, `CashDialog`, `BillingService`, `billingsGrid`), `c_code_b7` (Button-Stammdatenmaske), `LockHelper`.
- Tests unter `tests/controllers/s_eod|s_cash|s_count|s_countca` (nur die Doku `docs/test-coverage/*.md` ausgewertet).

---

## Teil D – Zahlungen / Karten / Gutscheine (Bereich 03 Abrechnung, Kürzel BIL, IDs F-BIL-300..399)

> Teildokument, wird später zusammengeführt. Nur Lesen/Analysieren des Alt-Codes in `/home/pi/pms-legacy` (Pfade unten relativ dazu). Keine Kundendaten, keine Zugangsdaten.
> Stand: wird abschnittsweise ergänzt (Abschnitt 2 zuerst).

### 0. Klärung: was ist "card"?

Im Altsystem gibt es **drei verschiedene Dinge namens "card"**, die nicht verwechselt werden dürfen:

| Name | Bedeutung | Dateien | Gehört zu |
|---|---|---|---|
| `s_cc` / "credit card" | **Kartenzahlungen (Kreditkarte/Debit)**: Transaktionsjournal + Terminal-/Online-Anbindungen | `controllers/s_cc.php`, `models/mysql/mysql_s_ccmodel.php`, `lib/payment/*`, `CardTransactionController.php` | dieser Teil |
| `s_card` | **Zimmer-/Schlüsselkarten für Türschlosssysteme** (Assa Abloy, Dormakaba, EVVA, Vingcard, Vostio, Omnitec, Hotek, Dialock, GoKi, Messerschmitt, Timelox) – KEINE Zahlung, KEINE Gästekarte, KEIN Guthaben | `controllers/s_card.php` (4266 Z.), `views/s_card/list.phtml`, `models/mysql/mysql_s_cardmodel.php` | Bereich Zimmer/Schlosssysteme, hier nur Kurzkatalog (siehe 2.F) |
| `mod_f_card` / `lib/vectron` (VGPMS) | **Gastro-Kassenanbindung**: Vectron "VGPMS" (Vectron Guest PMS Protocol): Zimmerbelastung, Gästesuche, Rabatt/Guthabenabfrage aus der Kasse | `models/mod_f_card.php`, `lib/vectron/*` | dieser Teil (POS-Anbindung) |

Weitere Zahlungsbausteine: `PayToken`/`m_paylink` (Zahlungslink), `m_payopt` (Zahlungsoption wählen), `m_ccweb4t` (Datatrans-Token), `m_stripe_card` (Stripe-Karteneingabe), `VoucherController` + `lib/payment/voucher` (Gutscheine über Provider e-guma / "info only"), `lib/gastrofix` (Gastro-POS "Rechnung aufs Zimmer").

**Zentrales Architekturmuster**: Die Zahlart wird NICHT als eigene Tabelle modelliert, sondern über **Artikel** (`s_article`) mit Feld `ACCOUNT_J` = Sondermarker: `*reader` (physisches Kartenterminal), `*reader2` (Datatrans online/Token), `*reader3` (Stripe), `*auth` (Kartenautorisierung/Pre-Auth-Marker). Die Rechnung (`s_jhead`) hat 4 Zahlungsslots `JPTYPE1..4 / JPAMOUNT1..4` (Slot 4 = offener Posten/Kredit), `JPDETAILS1..3` (bei Gutschein: `<code>|active|...`). Die Rechnungslogik steht in `models/mod_bill.php` (3865 Z.; Gesamtbereich Abrechnung, hier nur Karten-/Gutscheinteile analysiert).

### 2. Funktionskatalog

#### 2.A Kartenzahlung bei der Rechnungsstellung

**F-BIL-300 Kartenzahlart erkennen und Betrag je Schnittstelle summieren**
- Zweck: Beim Abrechnen entscheidet das System anhand der gewählten Zahlart-Artikel, über welche Kartenschnittstelle bezahlt wird.
- Rollen/Rechte: jeder Benutzer mit Abrechnungsrecht; Zahlartberechtigung `s_article.U_PAY > user.U_PAY` => Fehler "Type of Payment not authorized" (`jptype<i>2`).
- Ablauf: Für jeden Slot i=1..4: Artikel lesen; `ACCOUNT_J` trim == `*reader` -> `amountreader += JPAMOUNTi`; `*reader2` -> `amountreader2`; `*reader3` -> `amountreader3`; `*auth` -> `amountauth = JPAMOUNT1`. Danach `isTerminalPayment = amountreader != 0`, `isDatatransPayment = amountreader2 != 0`, `isStripePayment = amountreader3 != 0`.
- Regeln: (a) **mehr als eine Kartenart in einer Rechnung verboten** (`getNumberOfCardPaymentTypes() > 1` -> Feldfehler `jptypecc2`). (b) Datatrans-Betrag genau 0,01 verboten ("virtual 1 cent payment forbidden", Feldfehler `jptypecc2`). (c) Terminal-Zahlung nur wenn für den POS konfiguriert (F-BIL-301) sonst Fehler `jptypecc`. (d) Mit `*auth`: wenn Rechnungsbetrag != 0 oder Artikelzeilen != 0 -> Fehler `jptypecc3`; sonst wird Slot2 = -Slot1 (Typ von Slot1) und Slot3/4 = 0 gesetzt (reine Autorisierung = Zahlung+Gegenbuchung, netto 0).
- Quelle: `models/mod_bill.php:3085-3105, 3150-3162, 3195-3212, 732-751`.

**F-BIL-301 Terminal je POS freischalten**
- Zweck: Kartenterminal darf nur an POS mit konfiguriertem Port+Kennwort genutzt werden.
- Regel: aus Code `posd` das Feld `CONTROL` (Festbreite): `substr(112,1)` = Terminal-Port (1..9), `substr(114,6)` = Terminal-Kennwort; aktiv wenn Port 1..9 und Kennwort nicht leer.
- Quelle: `lib/payment/CardTransactionConfig.php:isTerminalEnabled`.

**F-BIL-302 Kartentransaktion starten (Terminal/Datatrans/Stripe) und asynchron abwickeln**
- Zweck: Rechnung wird erst fertig gebucht, wenn die Kartenzahlung erfolgreich war; Bezahlung läuft im Browser asynchron (Polling).
- Ablauf: `billInvoice` -> Beträge prüfen (F-BIL-303) -> Rechnungsnummer-Zähler sperren (`PosIncreaseNumberCounter`, c_number-Lock) -> ggf. Gutscheine abbuchen (F-BIL-330) -> `initPaymentCardTransaction`: Terminal => `CardTransaction::forTerminalPayment(amountreader)`, Datatrans => `forDatatransBilling(amountreader2)` (negativ = Refund-Modus), sonst Stripe => `forStripeBilling(amountreader3)`; `CardTransactionService::initTransaction` startet das Terminal (siehe F-BIL-313); hat die Transaktion sofort ein Ergebnis (Fehler beim Start) -> `continueAfterCardTransaction`, sonst wird die Rechnung **eingefroren** (`preserve()` -> `PreservedBilling`, Felder inkl. amountreader/2/3/auth, Konten) und im `CardTransactionStore` (Session-Cache) abgelegt; Antwort `asyncCardTransactionKey`. Browser pollt `CardTransactionController::getAction` bis Ergebnis; danach `restore` + `continueAfterCardTransaction`.
- Nach Erfolg: Kreditinstitut-Konto bestimmen (F-BIL-304); bei Datatrans-Zahlung mit neu erzeugtem Token (nicht bei Kassenbuchung `cash`) wird Token+Ablauf im Reservierungsfeld `PINADI` gespeichert (F-BIL-318); Rechnung fertigstellen (`completeInvoice`), s_cc-Zeile schreiben (F-BIL-310).
- Vorher bei DE (SIGCREATE=6) / IT (4) / PL (5): TSE bzw. Fiskaldrucker muss erreichbar sein, sonst Abbruch (nur wenn Karten- oder Gutscheinzahlung).
- Quelle: `models/mod_bill.php:364-490, 673-690, 771-830, 865-887, 984-1355`; `controllers/CardTransactionController.php:84-95`.

**F-BIL-303 Betragsprüfung gegen Anzeige ("displayedAmounts")**
- Zweck: Verhindert, dass zwischen Anzeige und Buchung geänderte Beträge unbemerkt abgerechnet werden.
- Regel: Gesamt und amount1..4 in Cent aus Dialog == Cent aus `s_jhead` (`toCentAmount`); sonst `msgbox14`.
- Quelle: `models/mod_bill.php:637-648`.

**F-BIL-304 Kartenaussteller/Institut -> Buchungskonto**
- Zweck: Das Buchungskonto der Zahlung hängt vom Kartenaussteller (VISA, MC, ...) ab.
- Regel: Codeliste je Schnittstelle: Terminal `ccinst`, Datatrans `ccinst2`, Stripe `ccinst3`; `CONTROL[0..8]` = Konto, Beschreibung = `artd1`; Fallback-Code `*NONE`. Ersetzt in Slots 1-4 jene Konten, die noch `*reader/*reader2/*reader3` sind.
- Quelle: `models/mod_bill.php:3809-3847`.

**F-BIL-305 Zahlungszeilen im Journal erzeugen**
- Zweck: Aus den 4 Zahlungsslots werden Buchungszeilen (`s_journal`, JTYPE 'P').
- Regeln: pro Slot `addPaymentRecord`; Fremdwährungs-Rundungsdifferenz (Summe EAMOUNT der Zahlungen != `s_jhead.EAMOUNT`) wird in `EROUND` der letzten Zahlungszeile korrigiert (`round(jhead.EAMOUNT - sum, 2)`), nur wenn JTYPE='P' und gleiche JNUMBER.
- Quelle: `models/mod_bill.php:2756-2790, 2249-2380`.

**F-BIL-306 Anzahlung (Payment in advance) verrechnen**
- Zweck: Vorab geleistete Zahlungen (Artikel mit Konto `firm.ACCOUNT_P`) werden bei der Endabrechnung als Zahlung gegengebucht und der Anzahlungssaldo der Reservierung geführt.
- Regeln: Journalzeile mit `ACCOUNT_J == firm.ACCOUNT_P` und JTYPE != 'P' wird auf JTYPE 'P' gedreht, EAMOUNT/EPRICEA/ETAXA/EROUND mit -1 multipliziert; wenn `journal.AMOUNT == jhead.AMOUNT` wird `s_reser.PINAD += exchange(journal.AMOUNT, jhead.CURRENCY -> Hauswährung, PINADC)`; `PINADC` (Währung der Anzahlung) wird bei erstem Mal auf Rechnungswährung gesetzt. Außerdem "Gästeledger"-Artikel (`gledger`) und Artikel aus Liste `articlepay` werden analog zu Zahlungen gedreht.
- Salden: `s_reser.PINAD/PINADC` (Anzahlung), `CREDITOPEN/CREDITC` (offener Kredit; "Slot 4"). Slot 4 > 0 verlangt Fälligkeitsdatum `CREDITDUE` (sonst Fehler `jptype41`); bei AMOUNT>0 darf `JPAMOUNT4` nicht zu groß sein (Feldprüfung `jpamount4`/`jpamount41`).
- Quelle: `models/mod_bill.php:3543-3586, 3170-3190`.

**F-BIL-307 Rechnung mit Betrag 0 / Fehlermeldungen vor der Abrechnung (preBillChecks)**
- Regeln: Rechnung ohne Betrag und ohne Zahlung wird abgelehnt (`msgbox952`), außer AT-Sonderbelege (Start-/Monats-/Schlussbeleg, SIGCREATE=2 + JMATCH in `jmatch`-Liste -> leere Zeile mit Artikel `at_article`); Storno einer bereits stornierten Rechnung mit TRANSACT=35 -> `msgbox411`; bei Barstorno kein weiterer Check.
- Quelle: `models/mod_bill.php:237-306`.

**F-BIL-308 Storno einer Rechnung mit Kartenzahlung (Void/Refund)**
- Zweck: Beim Stornieren (Reservierung oder Kasse) wird die ursprüngliche Kartenzahlung automatisch storniert/erstattet.
- Rollen: Benutzer mit `U_VOID != 'N'`.
- Ablauf: alte s_cc-Zeile per JournalKey suchen (`getBillingTransactionByJournalKey`, nur Zeilen mit `JINVNO` gesetzt) -> `CardTransactionService::voidOrRefundOldTransaction`: Terminal-Modus => Terminal-Void (F-BIL-315); Datatrans-Modus => `cancel` (Void), bei Fehlschlag und Ursprungsmodus != Refund => `credit` (Refund), sonst Fehler; Stripe => `refund`. Stripe-Refund-Transaktionen können nicht nochmal storniert werden. Terminal-Void läuft asynchron wie F-BIL-302.
- Gutscheine: nach der Karte `handleVoucherCancellations` (F-BIL-333). Wenn Kartenstorno erfolgt ist, aber Gutscheinstorno scheitert, wird weitergebucht und nur ein Alarm-Log/Mail erzeugt (`logUnnoticedVoucherReversalFailure`).
- Quelle: `models/mod_bill.php:1428-1700, 1775-1800, 521-552`; `lib/payment/CardTransactionService.php:voidOrRefundOldTransaction`.

#### 2.B Kartentransaktionen (CardTransactionController, Browser-API)

(Alle Aktionen: Form-Parameter `form` Pflicht; Transaktion wird über Session-Cache-Key `transactionKey` gefunden; Haus-DB wird per `swapDatabase` auf die Haus-Reservierung umgestellt; Fehler -> JSON `error` MsgBox mit Header aus Label `msg11`.)

**F-BIL-310 Kartentransaktion speichern (s_cc)**
- Zweck: Jede erfolgreiche Kartentransaktion wird im Kartenjournal (`s_cc`) protokolliert.
- Felder: ORG/FIRM/IDENT, JNUMBER, GUEST, JOURNAL/JOURNALNO/JOURNALPNO, JINVNO, JPOSNO, JDAYNO, `CCINST` (Institut), `CCVCX` ('' Terminal, '2' Datatrans, '3' Stripe), `AMOUNT` (Cent/100), CURRENCY, `CCTRANSR` (Transaktionsart), `CCTERM` (Terminal-ID oder letzte 8 Stellen der REG), REG, `CCDETAIL1` (`cardNo;MM/YY;bankAccount;bankCode;transactionId;paymentMethodCode;`), `CCDETAIL2` (Rohantwort Provider / Stripe-IDs `account_id=..&customer_id=..&paymentIntent_id=..`), `CARDLAST4`, `CCAID` (Acquirer-Autorisierungscode), `CCTIME/CCDATE` (Terminal: vom Terminal, sonst UTC `His`/`md`), USER (upper), CDATE/WDATE (UTC), `NOREUSE` ('Y').
- Regel CCTRANSR: Terminal Setup = `Stor`, sonst Belegnummer 4-stellig links mit 0 aufgefüllt; Stripe: Refund `Rfnd`, External `Web`, sonst `Sale`; Datatrans: Token-Erzeugung `Tokn`, Token-Prüfung `TkCh`, Void `Void`, Refund `Rfnd`, External `Web`, Zahlung `Sale` (wenn Token mit erzeugt) sonst `A->S` (Authorize+Settle).
- Rückumwandlung (`convertToTransactionResult`): Modus aus CCVCX+CCTRANSR (Terminal: negativer Betrag = Void). Provider-Rohantwort wird je nach Format geparst (OPI/CCredit/Stripe/Datatrans JSON/XML/Redirect).
- Quelle: `models/mysql/mysql_s_ccmodel.php:97-246, 283-415`.

**F-BIL-311 Datatrans-Zahlung per Redirect (Karteneingabe bei Datatrans)**
- Zweck: Zahlung online über Datatrans-Bezahlseite (Lightbox/iframe).
- Ablauf: `getAction` liefert JSON mit `paymentUrl` (`getRedirectModeUrl`), `datatransLightbox`, `hasCardOnFile`, `mustAskToUseCardOnFile`. Datatrans ruft `datatransRedirectAction` (POST, `pmsTransactionKey`) -> `handleDatatransRedirectResponse`: Erfolg => CardTransactionSuccess; Fehler => Error (bei "Referral"-Transaktion mit TransactionId zusätzlich `cancel`); sonst UserCancel. `asyncCancelAction` fängt Abbruch außerhalb des iframes ab.
- Referenznummer (`refno`): regulär `<FIRM>/<REG>/<POS upper>-<Rechnungsnr>`; Token-Erzeugung `<FIRM>/Reg-<REG>tk`; Token-Prüfung `...ck`. `refno2` = Hausname in Gästesprache (Code `cc_conf4r2`, Fallback 'E').
- Quelle: `controllers/CardTransactionController.php:142-211, 294-329`; `lib/payment/CardAccountingData.php`.

**F-BIL-312 Zahlung mit gespeicherter Karte (Datatrans-Token / Card on File)**
- Zweck: Zahlung ohne Karteneingabe mit dem in der Reservierung hinterlegten Token.
- Ablauf: `payWithCardOnFileAction` -> `payWithDatatransTokenOrCardData`: `authorize(refno, refno2, amount, token)` -> bei Erfolg `settle`; scheitert settle: `cancel` der Autorisierung, Fehlertext `msg05` (Cancel ok) oder `msg06` (Cancel fehlgeschlagen, mit TransactionId zur manuellen Klärung); Auth-Fehler `msg12`.
- Quelle: `CardTransactionController.php:214-234`; `CardTransactionService.php:payWithDatatransTokenOrCardData`.

**F-BIL-313 Kartenterminal-Zahlung starten (Provider-Dispatch)**
- Zweck: Zahlung am physischen Terminal; genau ein Provider je Haus aktiv.
- Dispatch-Reihenfolge (`initTransaction`): Payone > Adyen > Stripe Terminal (wenn aktiviert) > CCredit > OPI > EasyZVT (Fallback; ohne Konfiguration: Fehler "easyzvt settings are missing"). Payone/Adyen/Stripe liefern eine Referenz (Request-ID / PaymentIntent), die in der Transaktion gehalten wird; CCredit/OPI/EasyZVT über lokale Node-Bridge (kein Referenzobjekt, "eine Transaktion zur Zeit").
- Fehlercodes `CardTerminalException`: Verbindung fehlgeschlagen (`msg13`), Terminal belegt (`msg14`), generisch (`msg15`).
- Quelle: `CardTransactionService.php:initTransaction`.

**F-BIL-314 Terminal-Antwort abfragen (Polling) und Abschluss**
- Ablauf: `getAction` ruft bei Terminal-Transaktion ohne Ergebnis `completeIfTerminalHasResponded`: provider-spezifisches `checkForResponse`. Verbindungsfehler -> kein Abbruch (Client pollt weiter bis Timeout); andere Fehler -> `msg17`+`msg18` ("Billing aborted, but card transaction might have been completed.").
- Regeln: (a) **EasyZVT**: Betrag der Antwort muss gleich `abs(Transaktionsbetrag)` sein, sonst Alarm-Mail an Entwickler und Abbruch ("unexpected amount") – wegen Fall, dass Antwort zu anderer Transaktion gehörte. (b) **OPI**: Antwort "abgebrochen aber autorisiert" (`wasCardAuthorisedDespiteError`) -> automatische Reversal-Anforderung mit STAN der abgebrochenen Transaktion (`reverseAuthorisationFromAbortedResponse`), Bediener bekommt Text `msg17`+`msg20`, bei Fehler `msg21`. (c) Fehlerantwort -> `msg16` mit Fehlerinfo.
- Quelle: `CardTransactionService.php:completeIfTerminalHasResponded, reverseAbortedButAuthorisedOpiPayment, assertEasyZvtResponseAmountMatches`.

**F-BIL-315 Terminal-Void/Erstattung**
- Dispatch wie F-BIL-313: Payone `reversePayment(details)`, Adyen `reversePayment(transactionId)`, Stripe Terminal `refundStripeTransaction`, CCredit `submitVoidRequest(transactionId, amount, cardNo, expiry, institution, terminalId)`, OPI `submitVoidRequest(transactionId, amount, terminalId, literalTimestamp)`, EasyZVT `submitVoidRequest(receiptNo|transactionId, amount)`. Void-Transaktion hat Betrag = -Originalbetrag; Karteninfo (Nr., Ablauf, Institut) wird aus Originaltransaktion übernommen.
- Quelle: `CardTransactionService.php:startTerminalVoidTransaction, refundPayoneTransaction, refundAdyenTransaction`.

**F-BIL-316 Transaktion abbrechen**
- `cancelAction`: Stripe-Terminal => `cancelTerminalTransaction(reference)` (Reader abbrechen); andere Terminals: kein aktives Abbrechen (nur Hinweis, `mayBeCancelled` nur bei Stripe Terminal); Datatrans/Stripe-Web: Ergebnis = UserCancel.
- Quelle: `CardTransactionController.php:164-196`; `CardTransactionService.php:mayTransactionBeCancelled, tryTerminalCancel`.

**F-BIL-317 Refund über Altransaktion (Datatrans)**
- `refundViaOldTransactionAction`: sucht die Original-s_cc-Zeile per JournalKey (POST) und ruft `credit(refno, -amount, oldTransactionId)`; Fehler "refund not possible with this amount" (`looksLikeRefundNotPossibleWithAmount`) -> `msg19`. Nur Datatrans.
- Quelle: `CardTransactionController.php:237-256`; `CardTransactionService.php:refund`.

**F-BIL-318 Kartentoken erzeugen / speichern ("Card on File")**
- Zweck: Karte des Gastes einmalig hinterlegen (z. B. Garantiekarte), später für Folgebelastungen (Nachbelastung, No-Show).
- Datatrans: `initTokenCreationTransactionAction` (Modus TOKEN_CREATION, Betrag 0) -> Redirect -> `proceedAfterDatatransCompletion` schreibt s_cc-Zeile (`Tokn`, ohne Journal) und liefert `tokenInPinadiFormat`; Token wird in `s_reser.PINADI` abgelegt (Format: "<Token> <MMYY>" – Ende mit 4 Ziffern, geprüft über `looksLikeValidPinadiTokenInfo`/Regex `/.* \d{4}$/`, wirkt auch als Anzeige).
- Stripe Terminal: `initStripeCardSetupAction` (SetupIntent am Reader, Modus TERMINAL_CARD_SETUP, `Stor`) + `saveTransactionAction` (s_cc-Zeile ohne Journal).
- Quelle: `CardTransactionController.php:98-111, 198-211, 381-407`; `CardTransactionService.php`.

**F-BIL-319 Token-Prüfung (Gültigkeit der hinterlegten Karte)**
- `checkTokenAction`: Datatrans `checkToken` (Betrag 0, refno `..ck`) bei der hinterlegten Karte; bei Erfolg s_cc-Zeile `TkCh`; Maske `m_ccweb4t` zeigt "Zuletzt geprüft am ..." (letzte erfolgreiche TkCh-Zeile mit gleichem Token), Prüfen-Button deaktiviert wenn kein gültiges Token in PINADI; Button "Erzeugen" für neues Token.
- Quelle: `CardTransactionController.php:114-139`; `controllers/m_ccweb4t.php`.

**F-BIL-320 Zahlungsoption wählen (m_payopt)**
- Zweck: Dialog bei Stripe-/Datatrans-Zahlung: gespeicherte Karte nutzen oder neue Karte eingeben.
- Regeln: Bar-Reservierung (`isCash`) -> keine Optionen. Betrag > 0 (Belastung): angeboten werden "chargeable" Stripe-Transaktionen der Reservierung (SetupIntent oder PaymentIntent mit Intent-Id, nicht `NOREUSE`), **eine je Karte** (Schlüssel `cardNo + Ablauf`, jüngste gewinnt), plus Datatrans-Token aus PINADI. Betrag <= 0 (Rückzahlung): erstattungsfähige Stripe-Zahlungen (Terminal-Payment bei Institut STRIPE, Stripe Payment/External). Neue Karte nur erlaubt, außer Org `YHA` wo nur Benutzer mit Namen-Präfix `CC` neue Karten eingeben dürfen (hartcodierte Sonderregel).
- Quelle: `controllers/m_payopt.php:472-574`; `mysql_s_ccmodel.php:getChargeableStripeTransactions, getRefundableStripeTransactions`.

**F-BIL-321 Stripe: Karte neu eingeben / Stripe-Zahlung abschließen**
- `m_stripe_card`: Maske mit Stripe-Public-Key des Default-Accounts, optionale Adressprüfung (`isAddressVerificationEnabled` -> Felder PLZ/Straße). Karteneingabe über Stripe.js im Browser (PAN verlässt den Browser nicht Richtung PMS -> PaymentMethod-ID).
- `completeStripeTransactionAction`: `paymentOptionType` = `old-transaction` (Param: alte Transaktions-ID) | `datatrans-token` (Param: Token+Ablauf: Migration von Datatrans-Karten zu Stripe) | `card-entry` (Param: neue PaymentMethod-ID) -> `StripeTransactionService::completeStripeTransaction(amount, referenceNumber, option)`.
- Quelle: `controllers/m_stripe_card.php`; `CardTransactionController.php:259-292`.

**F-BIL-322 Karte "nicht wiederverwenden" markieren**
- `markNoReuseAction`: setzt `s_cc.NOREUSE='Y'` für alle Zeilen der Reservierung mit gleichem Institut + letzten 4 Ziffern + Ablauf (z. B. Gast widerruft Karte). Wirkt auf `isChargeableStripeTransaction`.
- Quelle: `mysql_s_ccmodel.php:423-444`; `CardTransactionController.php:410-415`.

**F-BIL-323 Kreditkarten-Transaktionsliste (Maske s_cc)**
- Zweck: Suche/Journal aller Kartentransaktionen eines Hauses (Abstimmung mit Acquirer).
- Rollen: Maskenrecht `s_cc`; Haus wechselbar (`setOrgFirmChangable`).
- Eingaben/Suchfelder: pos, issuer (Liste distinct `CCINST`), amount, invno (JINVNO), interface (TERMINAL/DATATRANS/STRIPE = CCVCX ''/2/3), last-4-digits, reg, type (`A->S, Rfnd, Sale, Stor, TkCh, Tokn, Web, Void`), date, Freitext `*`.
- Regeln: Datum wird lokale Tageszeit -> UTC-Intervall `[00:00, +1 Tag)` gegen `WDATE`; Freitext matcht je Mustertyp (kurz <=3 Zeichen => POS; Zahl => JINVNO/CCTERM/REG/Betrag `.00`; 4 Ziffern => CARDLAST4; `YYYY-MM-DD` => Datum; Dezimal mit Komma/Punkt => Betrag; Schnittstellenname); Ergebnis `ORDER BY PKEY DESC LIMIT n`. Spalten: pos, jinvno, cccardno, amount, ccsavedate (Labels `s_cc`).
- Quelle: `controllers/s_cc.php:38-155`; `mysql_s_ccmodel.php:498-650`.

**F-BIL-324 Erstattungsfähige Datatrans-Transaktion auswählen (m_cc_select)**
- Dialog "Transaktion auswählen" (Form `m_ccweb4`): zeigt Datatrans-Zahlungen der Reservierung, deren Rechnung `s_jhead.jstate='2'` hat (JSTATE '2' = fertig abgerechnete Rechnung; leer = offen; in `mod_bill` ist `isVoid()` = JSTATE==2, d. h. nur abgerechnete Rechnungen können storniert werden), `JINVNO` gesetzt und `AMOUNT>0` zur Auswahl für Rückerstattung auf alte Karte (F-BIL-317); Meldungen `msg03`/`msg10`.
- Quelle: `controllers/m_cc_select.php`; `mysql_s_ccmodel.php:446-466`.

**F-BIL-325 Zahlungslink (Paylink) erzeugen**
- Zweck: Anzahlung/Zahlung per Link an den Gast (Mail), Bezahlung auf externer WCI-Zahlungsseite.
- Rollen: Maskenrecht `m_paylink`; auch aus Mailvorlage (`a_mails.php:790`).
- Eingaben: E-Mail (Default Gast-E-Mail), Beschreibung, Betrag, Währung, Ablauf in Tagen (`payexpiry`, Default aus Einstellung).
- Regeln: Betrag in Cent = `round(amount*100)`; Währung Default = Systemwährung; Ablauf = lokales Heute 00:00 + 1 Tag + n Tage (Haus-Zeitzone) als Unix-Timestamp, 0 = unbegrenzt; E-Mail nur wenn > 5 Zeichen, sonst Gast-E-Mail. Token = AES-128-CTR (zufälliger IV, Base64URL) über `org|firm|house|ident|regnr|amount|currency|desc|language|name|mail|expiry|WCIEXT` ; "house" = `s_internet.IN_HOUSE` (IS_RESER=1) – ohne Internet-Zeile kein Link. Link: `https://<IN_SERVER ohne "mail">/wci/pay/<token>` oder abweichende Domain aus Default `paytok_url`.
- Quelle: `controllers/m_paylink.php`; `lib/paytoken.php:60-129`; `lib/cryptor.php`.

**F-BIL-326 Eingang Online-Zahlungen (Import aus Webbuchung/Paylink)**
- Zweck: Zahlungen, die über die Online-Buchung/Paylink eingegangen sind, werden bei Datenimport als Anzahlung verbucht und ins Kartenjournal geschrieben.
- Ablauf (`m_internet::createPayment`/`createExtraPayments`): Währung der Zahlung muss auf die ersten 3 Zeichen der Hauswährung passen, sonst nicht importiert (Log); Konten aus Code `atransact` (`CONTROL`: Byte 20 = Soll/Haben 'C', 30-38 = Konto J, 40-48 = Konto C, 52 = USt-Rechnung 'Y'); flexibles Gegenkonto aus Code `payprov` des Providers; Zahlartikel nach Konto (Bar: `PTYPE=0`); erzeugt Rechnung `s_jhead` mit JSTATE '2', TRANSACT '35', zwei Gegenbuchungszeilen; passt `PINAD` an (siehe F-BIL-306) und `CREDITOPEN`; je Online-Provider s_cc-Zeile: Datatrans (`addRecFromCRS`: CCVCX '2', CCTRANSR 'Web', `CCDETAIL2` = `merchantId=..&uppTransactionId=..` ohne Aufbereitung) oder Stripe (`addRecFromStripe`: CCVCX '3', 'Web', `xxxxxxxxxxxx`+last4). Reservierung nicht gefunden -> Fehler 184 + Nachricht `in_msg PF`; Reservierung gesperrt -> 185 `PL`, Retry beim nächsten Lauf. Nicht gebuchte Zahlung -> Warnung/Log.
- Quelle: `controllers/m_internet.php:4622-4800, 5158-5600`; `mysql_s_ccmodel.php:24-86`. (Tiefenanalyse des Imports gehört in den Bereich Online-Buchung.)

#### 2.C Gutscheine (Geschenk-/Wertgutscheine, Provider e-guma)

Hinweis: "Voucher" meint hier **Wertgutscheine als Zahlungsmittel** (externer Provider e-guma, CH). Nicht zu verwechseln mit dem "Event-Voucher" (Leistungsgutschein für Lieferanten/Veranstaltungen: `EventVoucherMailDataAction`, `lib/schedule/EventVoucherReportData.php`, nicht analysiert, gehört zu Events/Mail).

**F-BIL-330 Gutschein-Zahlarten konfigurieren / Aktivierung**
- Zweck: Welche Zahlart-Artikel sind Gutscheinzahlungen und bei welchem Provider.
- Regeln: Feature nur wenn Systemeinstellung `voucher == 'Y'`. **e-guma**: Code-Gruppe `e_guma`, Codes `ptype1..3` mit Festformat `CONTROL = "<Zahlart-Artikelname>;<API-Key>;<Währung>[;all_products=true]"` (unvollständige Zeilen werden ignoriert); Produktcodes `prod*` mit `CONTROL = "<product_id>;<Zahlart1>,<Zahlart2>,..."` (erlaubte Zahlarten) und Anzeigename in der Beschreibung. Ohne `all_products=true` sind nur Produkte erlaubt, die der Zahlart zugeordnet sind (`voucherTypeIdRestrictions`). **info_only**: Code-Gruppe `vouch_info`, `ptypeN` -> nur Anzeige, keine Provider-Buchung. Endpunkte `getConfigAction` (Zahlart -> Provider `e_guma|info_only`, plus veraltetes `paymentTypeNames`, "entfernen nach 2025-08-01"), `getEGumaConfigAction` (Zahlart + Produktrestriktionen).
- Quelle: `controllers/VoucherController.php:14-51`; `lib/payment/voucher/eGuma/EGumaConfig.php`; `infoOnly/InfoOnlyVoucherConfig.php`. Beachte: **API-Schlüssel liegt im Klartext in der Codetabelle** (`CONTROL`).

**F-BIL-331 Gutschein abfragen (Info/Restwert)**
- Zweck: Beim Erfassen der Zahlung Code eingeben, Restwert/Status anzeigen.
- Eingaben: `voucherCode`, `paymentType`. Code wird normalisiert: Großbuchstaben, Bindestriche entfernt, in 4er-Blöcke mit `-` getrennt (`EGumaUtils::formatCode`).
- Ablauf: `GET /vouchers/{code}/info.json` (Name, Beschreibung, `valid_until`) -> `balance.json` (`is_redeemable`, `balance_in_cents`, `total_amount_in_cents`, `product_id`, `currency`, `message`) -> `charge_status.json` (aufladbar) -> `deactivate_status.json` (deaktivierbar). Bei "nicht vorhanden" -> Fallback `depot_vouchers/{code}/activate_status.json`: kann ein inaktiver Gutscheincode aktiviert werden (`canBeActivated`; `freeAmount` => freier Betrag, sonst `activationAmountInCents`)?
- Regeln: Währung des Gutscheins muss der konfigurierten Provider-Währung entsprechen, sonst harter Fehler. Antwort JSON: voucherCode/Name/TypeId/TypeName(lokal)/balanceInCents/currency/isRedeemable(+Message)/isChargeable(+Message)/canBeActivated/activationAmountInCents/expirationDate/success. Fehlertexte lokalisiert über Label-Codes `msgbox02..11` der Form `s_voucher`.
- Quelle: `VoucherController.php:54-95`; `ProductionEGumaService.php:getVoucherInfo...`; `ProductionEGumaApi.php`.

**F-BIL-332 Gutschein einlösen / aufladen / aktivieren bei Rechnungsstellung**
- Zweck: Zahlart "Gutschein" in der Rechnung bucht beim Provider ab (Einlösung), lädt auf (Verkauf eines Gutscheins) oder aktiviert (Verkauf eines Depot-Gutscheins).
- Ableitung der "Intents" aus den Zahlungsslots 1-3 (`JPTYPEn`, `JPDETAILSn` = `<code>|active|...`; Slot 4 nie): nur wenn `JPTYPEn` eine Gutschein-Zahlart ist. `JPAMOUNT > 0` und aktiv => **Payment (Einlösung)**; `<= 0` und aktiv => **Charge (Aufladung)** mit `-Betrag`; nicht "active" => **Activation** mit `-Betrag`. Referenznummer `<FIRM>/<REG als Integer>/<POS>-<Rechnungsnr>` (bei Barbuchung REG=0 auf Wunsch SJH).
- Prüfungen vor Buchung (`validate`, auch in `preBillChecks`): Betrag != 0; Einlösung: nicht negativ, Gutschein einlösbar, Währung gleich, Restwert >= Betrag; Aufladung: nicht negativ, aufladbar, Währung gleich; Aktivierung: nicht negativ, aktivierbar, Währung gleich, bei festem Aktivierungsbetrag exakt dieser Betrag. Kombinationsregeln (`VoucherCombinationChecks`): Einlösung und Aufladung/Aktivierung in **derselben** Rechnung verboten (`REDEEM_AND_CHARGE`), derselbe Gutscheincode doppelt verboten (`DUPLICATE_CODE`).
- Ablauf Provider: Einlösung `POST redeem.json {amount_in_cents, reference_number}` -> `redeem_token` + neuer Saldo; Aufladung `charge.json {amount_in_cents, reference}` -> `charge_token`; Aktivierung `depot_vouchers/{code}/activate.json`; bei **Gutschein mit freiem Betrag** zweistufig: erst Aktivierung mit 0, dann `charge` mit dem Betrag (weil sonst der Bonus-Prozentsatz nicht angerechnet wird). Rückgabe mehrerer Ergebnisse; nur das letzte darf Fehler sein.
- Reihenfolge in der Abrechnung: Gutscheine vor Karte; scheitert ein Gutschein -> keine Kartenzahlung, Rechnung nicht gebucht, bereits erfolgte Gutscheinbuchungen werden rückgängig gemacht (F-BIL-333).
- Protokoll: Tabelle `s_voucher` (F-BIL-334). Buchhaltungsnummern (Journal/Rechnungsnr/Tag) werden erst bei erfolgreicher Rechnung nachgetragen (`setAccountingNumbers`), da vorher nicht bekannt.
- Quelle: `models/mod_bill.php:579-620, 457-476`; `VoucherService.php:validate/process`; `VoucherCombinationChecks.php`; `ProductionEGumaService.php:process*`.

**F-BIL-333 Gutscheinbuchung rückgängig machen (Storno / Fehler)**
- Zweck: Bei Rechnungsstorno oder Abbruch werden Gutscheinbuchungen umgekehrt.
- Regeln: Reversal-Intent je erfolgreicher Buchung (`getReversalIntents`) in **umgekehrter Reihenfolge**: Einlösung -> `cancel_redemption` (redeem_token + Betrag), Aufladung -> `cancel_charge` (charge_token), Aktivierung -> `deactivate`. Ausnahme: leere Aktivierung (Betrag 0), zu der eine passende Aufladung existiert (freier Betrag, 2-stufig), wird NICHT deaktiviert (nach Aufladung nicht mehr möglich) – nur die Aufladung wird storniert. Stornos von Stornos sind verboten (RuntimeException). Bei Storno einer Rechnung werden die Reversal-Intents aus den gespeicherten `s_voucher`-Zeilen der alten Rechnung (JournalKey) berechnet. Fehler beim Reversal: war eine Karte schon erstattet oder mehrere Reversals => weitermachen und nur loggen/Alarm (`logUnnoticedVoucherReversalFailure`); sonst Storno scheitert.
- Quelle: `VoucherService.php:getReversalIntents, containsMatchingCharge`; `VoucherTransactionResult.php:getReversalIntent`; `mod_bill.php:521-552, 1276-1300`.

**F-BIL-334 Gutschein-Transaktionsprotokoll (s_voucher) und Berichtshilfen**
- Tabelle `s_voucher`: PKEY, ORG/FIRM/IDENT, REG, GUEST, JNUMBER, JOURNAL/JOURNALNO/JOURNALPNO, JPOSNO, JINVNO, JDAYNO, `JPTYPE` (Zahlart), `TRANSACTION_TYPE` (`PAY`, `PAY_CANCEL`, `CHARGE`, `CHARGE_CANCEL`, `ACTIVATE`, `DEACTIVATE`), `VOUCHER_CODE` (Klartext!), AMOUNT/OLD_BALANCE/NEW_BALANCE (decimal 13,2 = Cent/100), CURRENCY, `TRANSACTION_ID` (redeem-/charge-token), `REVERSED_TRANSACTION_ID`, `REFERENCE_NO` (NOT NULL), `ERROR_CODE` (<=25 Zeichen laut Migration, Kommentar sagt 30), `ERROR_MESSAGE`, `DETAILS`, USER, CDATE (0000-00-00 = nie geändert), WDATE (UTC). Auch Fehlversuche werden gespeichert.
- Report-Helfer: `getOldAndNewBalances(JournalKey)` (Voucher-Code, alter/neuer Saldo je Beleg, für Rechnungsdruck), `obfuscateCode` (alle Buchstaben/Ziffern außer den letzten 4 -> `X`, Trennzeichen bleiben).
- Quelle: `models/repositories/VoucherTransactionRepository.php`; `migrations/20241015000000_create_voucher_table_updated3.php`; `VoucherReportHelper.php`; SAP-Export nutzt voucher (`lib/export/sap/sapExport00537.php`, nicht analysiert).

**F-BIL-335 Fehlercodes Gutschein** (`VoucherError`): API_ERROR, NO_SUCH_VOUCHER, NOT_REDEEMABLE, NOT_CHARGEABLE, CANNOT_BE_ACTIVATED, CANNOT_BE_DEACTIVATED, INSUFFICIENT_BALANCE, INCOMPATIBLE_CURRENCY, NEGATIVE_REDEMPTION/CHARGE/ACTIVATION_AMOUNT, INVALID_ACTIVATION_AMOUNT, REDEEM_AND_CHARGE, DUPLICATE_CODE, ZERO_AMOUNT, EXCEPTION. HTTP 400 mit Text "Der Gutschein ist nicht vorhanden." / "The voucher was not found." / "Der Betrag ist zu hoch." / Muster "The voucher with the code '...' was not found." werden **am Fehlertext** erkannt (fragil, Textvergleich auf deutsch/englisch).
- Quelle: `VoucherError.php`; `ProductionEGumaApi.php:handleEGumaApiError`.

#### 2.D Provider-Anbindungen (Kartenschnittstellen)

Konfiguration aller Provider liegt **nicht in .env/Config, sondern in der Codetabelle (`c_code`, Feld `CONTROL`, Festformat mit `,` oder `;` getrennt, je Arbeitsplatz über `physicalClientNo` mit Fallback auf Haus)**. Auswahl der Schnittstelle erfolgt durch "ist konfiguriert" (nicht durch einen Schalter): Reihenfolge siehe F-BIL-313. Provider mit Node-Bridge: Ein lokaler Node-Dienst (`http://<host>:<port>/run|response`) spricht das Terminal; PMS pollt per HTTP.

**F-BIL-340 Datatrans (online, Redirect/Lightbox, Token, Auth/Settle/Cancel/Credit/Validate)**
- Konfig (Codes im Formular `m_ccweb4`): `cc_conf4` = `AuthXmlEndpoint,ProcessorXmlEndpoint,mustAskToUseToken(Y),['lightbox']`; `cc_conf4w` = `RedirectBaseUrl,MerchantId,Sign,LocalTcpPort[,MerchantPassword]`; `cc_conf4h` = HMAC-Key (hex); `cc_conf4j` = JSON-API-Basis-URL (falls gesetzt -> JSON-API, sonst alte **XML-API** `DatatransXmlApi`); `cc_conf4p` = Proxy-URL, die als Rücksprung-URL dient (Rückgabe per GET statt POST).
- JSON-API (Basic-Auth merchantId:password): `POST /v1/transactions/authorize` (Karte als Alias+Ablauf oder **PLAIN Kartennummer**), `/{id}/settle`, `/{id}/cancel`, `/{id}/credit`, `/v1/transactions` (Init, `autoSettle: true`, Redirect-URLs), `/v1/transactions/validate` (Token-Prüfung).
- Redirect-Modus: URL mit `merchantId, amount(cents), currency, refno, refno2, pmsTransactionKey, sign, successUrl/errorUrl/cancelUrl, uppWebResponseMethod, useAlias=yes, uppReturnMaskedCC=yes, language, form`; Aliasmodus (`uppAliasOnly=yes`, ohne `reqtype=CAA`) für Token-Erzeugung. Signatur: ohne HMAC feste `sign`; mit HMAC `HMAC-SHA256(merchantId + "uppAliasOnly" + currency + refno)` bzw. `HMAC-SHA256("noAlias" + merchantId + amountCents + currency + refno)` mit `hex2bin(hmac)`.
- Rücksprung-URL: `<http|https>://<Host>/CardTransactionController/datatransRedirect` (https wenn SSL oder Host enthält `assd.com`/`yha`; Host aus `HTTP_X_FORWARDED_HOST`/`HTTP_HOST`).
- Kartenmarken-Mapping `pmethod -> Institut`: AMX->AMEX, ELV->DEBIT, DIN->DINERS, JCB->JCB, ECA->MASTER, VIS->VISA, sonst `*NONE`.
- Token = "Alias" (32 Zeichen = neu; andere Länge = **Legacy-Token** `isLegacyToken`); Rohantwort des Redirect wird als URL-codierter POST-String in `s_cc.CCDETAIL2` gespeichert (enthält `aliasCC`, `maskedCC`, `expiry`, `uppTransactionId`, `acqAuthorizationCode`, ...).
- Quelle: `lib/payment/datatrans/*`.

**F-BIL-341 Stripe (Online-Karte, Karte-im-Datei, Terminal "card_present")**
- Konfig: Codes `stripedflt` (Default-Account-ID), `stripepkey`/`stripeskey` (Public/Secret Key je Account; Schlüssel = letzte 15 Zeichen der Account-ID), `stripecfg` = `key=value,...` (`addressVerification`, `terminalEnabled`, `motoNewCard`(Default true), `motoDatatrans`(Default true)), `pci_proxy` = URL;ApiKey;MerchantId (Datatrans PCI-Proxy). Terminal-ID via `getTerminalId()` (Konfig).
- Flüsse: (a) **Neue Karte** (PaymentMethod-ID aus Stripe.js): neuen Customer, PaymentIntent confirm=true, `setup_future_usage: off_session`, optional `moto: true`; (b) **Wiederholte Belastung alter Karte**: aus altem Intent -> Payment-Method+Customer, neuer PaymentIntent `off_session: true, confirm: true`; (c) **Migration Datatrans-Token -> Stripe**: Token wird über den Datatrans PCI-Proxy gegen Stripe-Token (`/v1/tokens`) getauscht, Customer mit `source`, PaymentIntent (MOTO); (d) **Terminal**: PaymentIntent `payment_method_types: [card_present]` am Reader, Polling `checkIfTerminalPaymentIsComplete`, Abbrechen (`cancelTerminalTransaction` + Intent cancel); Karte hinterlegen = SetupIntent am Reader; (e) **explizite Kartendaten** (`makePayment` mit `CardData`: Nummer/Ablauf/CVC -> `tokens->create` -> `charges->create`) – im UI nicht erreichbar (kein `new CardData` außerhalb Tests), toter Pfad; (f) Refund `refundPayment(account, paymentIntent|charge, amount)`.
- Stripe-API-Version fest `2022-11-15` (veraltet); Währung `translateCurrency`; Referenz im `description`.
- Quelle: `lib/payment/stripe/*`.

**F-BIL-342 Adyen Terminal API (Cloud, async)**: Konfig `adyen_key` (API-Key), `adyen_url` (Basis-URL), `adyen_pos` = `PointOfSaleId;TerminalId` (je Arbeitsplatz mit Fallback). `startPayment` (nur positiv; Request-ID 10 Zeichen aus eindeutigem Alphabet), `checkForResponse` via `TransactionStatus` (InProgress -> weiter pollen; NotFound/Cancel/Failure -> Fehler; Rejection "Is terminal connected?"), Reversal `MerchantCancel` mit `TransactionID|TimeStamp` aus `transactionId`. Unerwartete Statusantworten lösen **Alarm-Mails an einen Entwickler** aus (Empfänger im Code hartkodiert). Betrag als float (cents/100). Quelle: `lib/payment/adyen/*`.

**F-BIL-343 PAYONE Cloud Connector ("Gustaffo", async)**: Konfig `payone` = `baseUrl;customer;serviceProvider;emvTerminal;hotelID;hotelIDType;apiKey` (führendes `#` deaktiviert), `payone_pw` = API-Secret (separat), `payone_trm` je Arbeitsplatz überschreibt Terminal. Endpunkte `POST /<customer>/initpay` (Betrag in Cent als String, `resNo` = Referenz) -> `requestID`; `GET /paystatus?requestid&serviceProvider` (state 0 läuft, 1 ok, 2 Fehler); `POST /reversal` (transactionID, amount, authorizationCode). Header `X-Gustaffo-API-Key/Secret`; konstanter Benutzer `pms`. Kommentar im Code: Annahme "initpay = EMV-Terminalzahlung" ist **nicht mit dem Anbieter bestätigt**. Negativbeträge nicht unterstützt (Erstattung nur über Reversal einer alten Zahlung). Quelle: `lib/payment/payone/*`.

**F-BIL-344 OPI (Oracle Payment Interface) über Node-Bridge**: Konfig `secpos2` = `terminalIp;terminalPort;deviceRequestServerPort;registerNo;timeoutSeconds;simulation(Y);logging(Y);deactivated(Y);nodeHost;nodePort`. `POST run` `requestType` `CardPayment`/`PaymentRefund` (negativ)/`PaymentReversal` (mit `transactionNo` = STAN, terminalId, literalTimestampValue); `GET response?registerNo` (404 = noch nichts). 503 = Terminal belegt. Mapping Kartenkreislauf (`germandebitelv/olv/poz/maestro/girocard/...` -> `EC`; mastercard/eurocard -> MASTER; amex; visa/visaelektron; diners; jcb; vpay) sonst `*NONE`. Sonderlogik "aborted but authorised" (F-BIL-314). Quelle: `lib/payment/opi/*`.

**F-BIL-345 EasyZVT (ZVT-Protokoll, Node-Bridge)**: Konfig `easyzvt` = `bridgeHost,bridgePort,terminalIp,terminalPort,kasseNr,licence`; Aufruf `POST run` mit `Funktion` 0 = Zahlung, 3 = Storno (`StornoBetrag`, `StornoBelegNr`), 4 = Gutschrift (negativer Betrag), `Dialog=3`, `COM=LAN`; `GET response?KasseNr`. Institut aus ZVT-Kartentyp-ID: 5 EC, 6 MASTER, 8 AMEX, 9 DEBIT, 10 VISA, 12 DINERS, 14 JCB, 30 GK(Geldkarte), 46 MAESTR, sonst erste 6 Zeichen des Namens. Liefert auch Bankkontonummer/BLZ (ELV). Quelle: `lib/payment/easyZvt/*`.

**F-BIL-346 CCredit (Node-Bridge, "cCredit")**: Konfig `ccredit` = `host;port;apiUser;posId;cCreditUrl`, Passwort aus `ccreditpw`. `POST run` `requestType` `payment` (Betrag vorzeichenbehaftet gesendet; Erstattung über Void) / `reversal` (transactionNumber, cardNo, expiry `YYMM`, terminalId, applicationLabel). Institut = erste 6 Zeichen des `applicationLabel` in Großbuchstaben. Quelle: `lib/payment/ccredit/*`.

**F-BIL-347 Einheitliches Ergebnismodell**: `CardTransactionDetails` (transactionId, cardNo (maskiert), amount, receiptNo, rawResponse, externalPaymentMethodCode, institution, acquirerAuthorizationCode, token, tokenCreated, cardExpiry, terminalId, date/time, bankAccountNo/Code, stripeTransactionDetails); `CardTransactionResult` = Success(mode, details) | Error(message) | UserCancel; `CardAmount` (int Cent + Währung, `negate/absolute`), `CardExpiry` (MM + 2-stelliges Jahr, Parser für `MMYY`, `MM/YY`), `CardTransactionStore` (Session-Objekt `CCachedObject`: laufende Transaktionen unter fortlaufender Nummer `1,2,3...`), Modi: Datatrans 1-6 (Payment, TokenCreation, TokenCheck, Void, Refund, External), Terminal 10-12 (Payment, Void, CardSetup), Stripe 20-22 (Payment, Refund, External). Modus-Bereiche bestimmen die Schnittstelle (`<10` Datatrans, `10-19` Terminal, `20-29` Stripe).
- Quelle: `lib/payment/CardTransaction*.php`, `CardAmount.php`, `CardExpiry.php`.

**F-BIL-348 Betriebs-/Fehlertexte aus Labeltabelle**: Alle Fehlertexte kommen aus Labels der Maske `m_ccweb4` (Sektion FC, `msg03..msg21`; Fallbacktexte englisch im Code); Zahlungsreferenz2 aus Code `cc_conf4r2` (mehrsprachig). Quelle: `CardTransactionConfig.php`.

#### 2.E Gastro-/Kassen-POS-Anbindungen (Zimmerbelastung)

Gemeinsames Muster (alle drei): Das Restaurant-/Kassensystem findet den eingecheckten Gast (Zimmer/Name) und **bucht den Verzehr als offenen Posten (`s_reser_pr`) auf die Reservierung**; die Reservierung wird als "offen abzurechnen" markiert (`setBilled('O')`); der Posten wird mit `LOCKED='Y'`, `BILLIT='42'`, `BILLTIMES=1`, `BILLDATE` = Verkaufsdatum, `INFO` = Belegreferenz, `PRICEA/PRICEC` = Betrag/Währung, `ARTICLE` = konfigurierter Sammelartikel, `ARTD1` = Text angelegt (Klasse `DiningChargeProcessor`, `lib/invoice/DiningChargeProcessor.php`: ITEMID = letzte ITEMID+1; Betrag `number_format(cents/100, 2)`). Die Reservierung wird dabei kurz gesperrt (Dialog-ID je Anbindung: Gastrofix `CLockHelper::GASTROFIX_DIALOG_ID`, Vectron 700, Hotapi `HOTAPI_SALE_COLLECTOR_DIALOG_ID`) und über `updateReserTable/updateReserPrTable` gespeichert. Der Posten wird dann im normalen Abrechnungsablauf (F-BIL-302 ff.) auf die Gastrechnung genommen. Systembenutzer: `*GASTROFIX`, `*VECTRON`.

**F-BIL-350 Gastrofix "InvoiceToRoom" (Rechnung aufs Zimmer buchen)**
- Zweck: Gastro-Kasse Gastrofix schiebt Restaurantrechnung auf Zimmer.
- Schnittstelle: HTTP-POST XML an `api.php` (Action `gastrofix`) im Format `<method name="..."><authentication clientkey="..."/>...`. Methoden: `GetVersion` (liefert `version number=2.14`, `server product=ASSD`), `RoomsGetList` (veraltet, leere OK-Antwort), `RoomsLookupList`, `InvoiceToRoom`. Fehler: `<response status="failed"><err code="103.10" msg=.../></response>` (immer Code `103.10`, außer Formatfehler/unbekannte Methode: leer).
- Authentifizierung: `clientkey` muss gleich `c_code pmsgf/clientKey` sein (einfacher `!==`-Vergleich); Artikel für Buchung = `c_code pmsgf/article`.
- InvoiceToRoom: `resid` (= `s_reser.REG`), `invoice.invoicenumber`, `invoice.datetime`, `invoice.currency`, `invoice.total` (Cent = round(total*100)). Reservierung per REG suchen (sonst Fehler "Reservation not found"); Sperre (sonst "being edited by another user"); Referenz `INFO = "<Rechnungsnr> / <datetime>"`; Buchungsdatum = lokales Datum des Hauses (nicht Rechnungsdatum). **Keine Dublettenprüfung** (anders als Vectron).
- RoomsLookupList (Gästesuche an der Kasse): Parameter `status` (Default nur eingecheckt `CHECKIO='1'`), `field` (`FULL`|ROOM|PHONE|ADDRESS|NAME|EMAIL) und `pattern`; Vergleich **exakt gleich, case-insensitiv, getrimmt** (keine Teilsuche); `FULL` = ROOM/PHONE/STREET/NAME/EMAIL; Antwort `<rooms><room guestname id name resid/>`; Datenquelle `s_cash::getCheckinsForGastrofix(org, firm, regdate)`.
- Protokoll: jede Anfrage + Antwort + Dauer in Tabelle `pmsgf_log` (WDATE, RQTYPE, INI, REQUEST, RESPONSE, SEC).
- Quelle: `lib/gastrofix/*`; `controllers/api.php:153-160, 2586`.

**F-BIL-351 Vectron VGPMS (Hotel-Finanzweg der Vectron-Kasse)**
- Zweck: Vectron-Kasse (Protokoll VGPMS 1.2, JSON über TCP) sucht Hotelgäste, bucht auf Zimmer, storniert Belege.
- Architektur: TCP<->HTTP-Brückendienst (`external/vectron/vectronserver.cjs`, nicht im Repo-Auszug) ruft `api.php` Action `vectron` je Nachricht; Header `X-Api-Key` muss einem Code `vectronkey` entsprechen (401 sonst), `X-Vgpms-Connection-Id` = Session; Zustand (`VgpmsMessageProcessor` inkl. Handler) wird 300 s (`VECTRON_SESSION_TTL`) in `CCache` gehalten.
- Nachrichten (`ClassName`): `Information` (InfoType: 1 Zimmernummer, 2 Mitgliedsnummer, 3 Kartendaten, 4 AccountID; fehlender InfoType = kein Hotelfinanzweg), `RequestReply` (Gastwahl bei mehreren Gästen im Zimmer), `Details`/`PartialPayment` (Zahlungsdetails: TransNo, UID, ECRName, OperatorNo, GcNo(Tisch), AccountID, PLUs, Voucher, Departments, Medias, Tip, DiscTotal, Total), `InvVoid` (Beleg-Storno), `AccessLevelCheck`; `LoadCard`/`BalanceCheck` sind auf Wunsch **deaktiviert** (Code vorhanden, `case` auskommentiert). Antworten `Confirm`/`Request`/`Information confirm` mit `ErrorCode/ErrorText`, `DetailsNeeded`, `Discounts`.
- Gastsuche: nur Zimmernummer (`s_reser_rb.ROOM` + `s_reser_p.CHECKIO='1'`, GROUP BY REG) und AccountID (= `s_reser.REG`); **Mitglieds-/Kartensuche liefert immer "nicht gefunden"** (PMS kennt kein Kundenbindungs-/Guthabenmedium); Kreditlimit gibt es nicht (`limitReached=false`).
- Buchen: Artikel/Währung aus `c_code vectron/article`, `vectron/currency` (Default EUR); Artikel muss im Artikelstamm existieren, sonst Fehler 1 "nicht konfiguriert" (pro Buchung neu gelesen). Betrag = `details.total` (Summe, keine PLU-Einzelbuchung!). Referenz `INFO = trim(ECRName + ' #' + TransNo)` auf 40 Zeichen, `ARTD1 = ECRName` auf 30 Zeichen. **Idempotenz**: gleicher `*VECTRON`-Posten mit gleicher INFO und gleichem Vorzeichen existiert bereits -> nicht erneut buchen (TCP-Retry). **Storno** (`InvVoid`) = betragsgleicher Gegenposten (negativ, Präfix "Storno ", gleiche TransNo -> Vorzeichen unterscheidet), Originalposten nicht auffindbar gespeichert. Fehlercodes: 1 fachlich, 999 intern. Log `logs/vectron.log`. Fehlt `accountId` -> OK ohne Buchung.
- Quelle: `lib/vectron/*`; `controllers/api.php:593-650`.

**F-BIL-352 Gastronovi/Hotapi: Check-in-Sync + Umsatzübernahme**
- Zweck: Gastro-System Gastronovi (REST "Hotapi", `https://hotapi.io/api/v1`, API-Key aus `c_code hotapi_api`) bekommt die aktuellen Check-ins (Zimmer + Name) und liefert abgeschlossene Verkäufe zurück, die auf Zimmer gebucht werden.
- Aufruf: Cron-Controller `GastronoviSyncController` (`cronUserLogin`): `syncCheckinsAction` (Check-ins via `s_cash::getCurrentCheckins`, Zimmer `substr(room,0,6)`, Referenz = ReservationKey + Zimmer), `collectSalesAction` (`HotapiSalesCollector::collectFreshSales`).
- Umsatz: je Verkauf je Zahlung: Reservierungssperre (alle beteiligten, sonst später erneut), Dublettenprüfung über `JDAYNO='G'+saleId` (max. 10 Zeichen, sonst letzte 9 Stellen), alles in **einer DB-Transaktion**, danach `confirmSale`; Verkauf ohne Hotelbezug -> `skipSale`. Posten wie Muster oben; `INFO = sale.number`, Artikel = Zuordnung Kostenstelle -> Artikelnummer (`HotapiArticleNoProvider`), `ARTD1 = "Gastronovi <Zimmer>"`, Datum = `closedAt`. (Neue Variante `DiningChargeProcessor` wird erst bei nächster Änderung übernommen -> Duplikat im Code.)
- Quelle: `controllers/GastronoviSyncController.php`; `lib/hotapi/*` (nur `HotapiSalesCollector`/`HotapiConfig` analysiert).

#### 2.F Zimmer-/Schlüsselkarten (`s_card`) – Kurzkatalog (gehört fachlich zu Zimmer/Schlosssysteme)

Maske `s_card` (`controllers/s_card.php`, 4266 Z.; `Cf_card` in `models/mod_f_card.php`; Tabelle `s_card` via `mysql_s_cardmodel.php`): Verwaltung und Ausgabe von **Türkarten** für Zimmer/Betten (v. a. Hostel-/Gruppenbetrieb, Betten-Karten). Keine Zahlungsfunktion.

**F-BIL-360 Kartenkonfiguration je POS** (`Cf_card::getCardConf`): Codes `card_conf` (Komma-Liste: 0 Kartensystem, 1 Maschine/IP, 2 Encoder-Adresse, 3 Karten je `B`ett oder `R`aum, 4 Remote-Port, 5 User-Timeout (Zeit zum Einführen der Karte)), `card_clsid` (Klassen-/Programm-ID), `card_conf2` (Zusatzdaten), Freischaltung `card_enabl` (`Y`, `I`, sonst `N`), POS-spezifisch mit Fallback leer. Quelle: `models/mod_f_card.php`.
**F-BIL-361 Kartenliste/Grid/Markieren/Zählen/Löschen offener Karten** (`listAction`, `gridAction`, `markAllAction`, `markAction`, `countCardsAction`, `deleteOpenCardsAction`, `getRoomsAction`): `s_card.php:62-531`.
**F-BIL-362 Karten anlegen/kopieren/ändern/löschen, Kartenerzeugung für Reservierung** (`addAction`, `copyAction`, `saveAction`, `deleteAction`, `generateCards($onlyNewOnes, $ident, $wciRoom, $wciBed)`, `insertCard/updateCard/deleteCard`, `idCounter`): erzeugt Karten je Zimmer oder Bett der Reservierung (Gäste-Geschlecht `calculateSexes`, Abreise `checkDeparture`, Fehlercodes 100-125: keine Verbindung, Encoder-Timeout, Zimmer nicht gefunden, ungültige Zeichen/Abreise/Nummer, Antwort unbekannt, Encoder nicht bereit). Quelle `s_card.php:531-1020`; `wciCard()` 4098 für Online-Check-in-Karten.
**F-BIL-363 Karte vorbereiten (`loadCardAction`: Warnung bei bereits ausgegebener Karte (Code `card_warn`=Y), Sperre Karten für künftige Anreise außer Einstellung `cardfuture=Y` oder Hotelkonfig `cardsForFutureDates` (Hoteltag-Offset Default 18000 s), Display-Text `msgbox51/511` "INSERT CARD") und ausgeben (`issueCardAction`: setzt ISSUED, Zonenstring, Zimmer aus `s_room.CARD_ROOM` oder erste 6 Zeichen, Dispatch dynamisch `issueCard<System>`/`poll<System>`)**: Treiber je Schlosssystem (jeweils `init*`, `issueCard*`, `poll*`): Assa Abloy (auch `pollReadAssaabloy`/`readCardAssaabloy` für Karte lesen), Dormakaba (v1+v2), EVVA (v1+v2, `readCardEVVA`), Dialock, Hotek, GoKi (`goKiGenerate/goKiGet`), Messerschmitt (REST mit Token), Timelox, Vingcard, Vostio (Cloud-API, Token + Access-Profile + Status-Polling), Omnitec (Lock-ID/Raumliste, Token, Zeitzone `dbDateToISOStringUTC` Europe/Berlin), "ASSD"-eigene Schnittstelle (`initAssd/issueCardAssd`). Anbindung über React-Socket/Encoder-Server oder HTTP-Cloud-APIs je Hersteller. Quelle `s_card.php:1021-3960`.
**F-BIL-364 Protokollierung Kartenausgabe** (`userLogCardIssuedAction`, `s_card.php:4246`) und Hilfen (`zoneStr`, `str2hexstr`, `getRoomBedCount`, `generateError`).
- Tiefe Analyse der Herstellertreiber **nicht erfolgt** (siehe Abschnitt "Nicht im Detail analysiert"); Zuordnung Neubau: eigene Domäne "Schlosssysteme/Zimmerkarten" (Roadmap prüfen), nicht Abrechnung.

### 3. Daten

#### 3.1 Tabellen
| Tabelle / Feld | Bedeutung | Auffälligkeiten |
|---|---|---|
| `s_cc` | Kartenjournal (jede erfolgreiche Karten-/Token-Transaktion). PKEY, ORG/FIRM/IDENT, JNUMBER, GUEST, JOURNAL/JOURNALNO/JOURNALPNO (Schlüssel der Rechnung `s_jhead`), JINVNO, JPOSNO, JDAYNO, `CCINST` (Institut-Kürzel: VISA, MASTER, AMEX, DINERS, JCB, EC, DEBIT, VPAY, GK, MAESTR, STRIPE, `*NONE`), `CCVCX` (Schnittstelle: ''=Terminal, '2'=Datatrans, '3'=Stripe), `AMOUNT` decimal, CURRENCY, `CCTRANSR` (Transaktionsart, bei Terminal die Belegnummer!), `CCTERM`, REG, `CCDETAIL1` (semikolongetrennt), `CCDETAIL2` (Rohantwort), `CARDLAST4`, `CCAID`, `CCTIME` (hhmmss), `CCDATE` (mmdd), `NOREUSE`, USER, CDATE, WDATE (UTC) | Spalte `CCTRANSR` doppelt belegt (Typkürzel ODER Belegnummer); Datums-/Zeitfelder als Strings ohne Jahr; Verknüpfung zur Rechnung nur über JournalKey; Token-/Check-Zeilen haben kein Journal (`JINVNO` leer) – Unterscheidung "Abrechnungstransaktion" ausschließlich über `JINVNO <> ''`; Index `ident`, `jinvno`, `CARDLAST4`; alte Zeilen aus PMS2 mit anderen Rohformaten (`OK\r\n`-Präfix wurde per Migration bereinigt); Spalten `CCDETAIL1/2` werden bei Pseudonymisierung (Testkopien) geleert |
| `s_voucher` | Gutscheintransaktionen (F-BIL-334) | `ERROR_CODE` varchar(25) vs. Konstante "max 30" im Code; `VOUCHER_CODE` Klartext; `CDATE` Default `0000-00-00` |
| `s_jhead` (Zahlungsteil) | `JPTYPE1..4` (Zahlart-Artikel), `JPAMOUNT1..4`, `JPDETAILS1..3` (Gutschein `code|active|...`), `AMOUNT`, `EAMOUNT` (Hauswährung), `CURRENCY`, `JSTATE` (leer offen, 2 abgerechnet), `TRANSACT` (35 = Zahlungsbeleg Online-Anzahlung/Gegenbuchung), `JMATCH` | Zahlart ist **Artikel**; Slots fest 4, davon 4 = offener Posten |
| `s_journal` | Buchungszeilen; Zahlung = `JTYPE='P'`, `ACCOUNT_J`, `ACCOUNT_C`, `EROUND` (Rundung) | Kontenlogik über Festbreiten-Codeeinträge |
| `s_reser` | `PINAD` (Anzahlung), `PINADC` (Währung), **`PINADI` (Datatrans-Token + Ablauf als Text "<token> MMYY")**, `CREDITOPEN/CREDITC/CREDITDUE`, `REG` | Token in einem Freitextfeld der Reservierung (kein PCI-Datenfeld, aber Karte "on file"); `PINADI` auch Steuer-Flag für UI |
| `s_reser_pr` | Offene Posten (aus Gastro-Anbindungen: `LOCKED=Y`, `BILLIT=42`, `INFO` Belegref (char 40), `ARTD1` (char 30), `JDAYNO` (G+saleId)) | Dublettenerkennung über Freitextfelder `INFO`/`JDAYNO` |
| `pmsgf_log` | Gastrofix-Requestlog (WDATE, RQTYPE, INI, REQUEST, RESPONSE, SEC) | Request/Response im Klartext (enthält clientkey in REQUEST) |
| `s_card` | Türkarten (COUNTER, ORG/FIRM/IDENT, ROOM, BED, ARRIVAL, DEPARTURE, ZONE*, ISSUED ...) | nur Kurzanalyse |
| `s_article` | Zahlart-Artikel: `ACCOUNT_J` (`*reader`, `*reader2`, `*reader3`, `*auth`, sonst Kontonr.), `PTYPE` (0 = Bar), `U_PAY` (Mindest-Benutzerstufe), `ARGR3` (IT-Zahlartkennung), `VAT` | magische Strings in Kontenfeld |
| `s_internet` | `IN_HOUSE`, `IN_SERVER`, `IS_RESER`, `IN_COUNT` für Paylink/Webbuchung | |

#### 3.2 Codetabelle (`c_code`, Felder zur Zahlungskonfiguration, alles Festformat in `CONTROL`)
`posd` (POS-Daten: Byte 112 Terminal-Port, 114-119 Kennwort), `ccinst/ccinst2/ccinst3` (Institut -> Konto, `*NONE`), `cc_conf4`, `cc_conf4w`, `cc_conf4h`, `cc_conf4j`, `cc_conf4p`, `cc_conf4r2` (Datatrans), `stripedflt`, `stripepkey`, `stripeskey`, `stripecfg`, `pci_proxy` (Stripe), `adyen_key/adyen_url/adyen_pos`, `payone/payone_pw/payone_trm`, `secpos2` (OPI), `easyzvt`, `ccredit/ccreditpw`, `e_guma` (`ptype1..3`, `prod*`), `vouch_info`, `atransact` (Konten/Soll-Haben/USt für Zahlungsbuchung), `payprov` (Zahlungsprovider -> Gegenkonto), `is_reser` (Online-Zahlung: CONTROL-Positionen 1-2 atransact, 3 paid-Flag, 4-5 atransact bei Storno, 16-17 Regcode), `account` (Konto-Stamm: Byte 34 Zahlungskonto-Flag 'P', 78-79 USt), `in_msg` (PF/PL: Meldungen), `pmsgf` (`clientKey`, `article`), `vectron` (`article`, `currency`), `vectronkey` (API-Keys der Brücke), `hotapi_api`, `card_*`. Einstellungen (`CSettings`): `voucher` (Y/N), `currency`, `cardfuture`, `paytok_url` (Default). Labels: `m_ccweb4` msg03-21, `s_voucher` msgbox02-11, `s_cc`-Spaltenlabels.

#### 3.3 Status-/Code-Werte
- `CardTransaction` Modi: 1-6 Datatrans, 10-12 Terminal, 20-22 Stripe (siehe F-BIL-347); `CCTRANSR`: `Sale`, `A->S`, `Tokn`, `TkCh`, `Void`, `Rfnd`, `Web`, `Stor`, Belegnummer.
- Voucher `TRANSACTION_TYPE`: `PAY`, `PAY_CANCEL`, `CHARGE`, `CHARGE_CANCEL`, `ACTIVATE`, `DEACTIVATE`.
- Vectron `ErrorCode`: 0 ok, 1 fachlich, 999 intern. Gastrofix `status` ok/failed, `err code 103.10`.
- Rechnungsflags: `JSTATE` ''/2/(3?), `setBilled('O')`, `BILLIT=42` (= Gastro-Importposten).

### 4. Schnittstellen / Jobs

| Schnittstelle | Richtung | Protokoll | Auth | Datei |
|---|---|---|---|---|
| Datatrans | PMS->Provider + Browser-Redirect zurück | HTTPS JSON (Basic) / XML (alt) / Redirect-Formular mit HMAC-SHA256-Signatur | Merchant-ID+Passwort, HMAC | `lib/payment/datatrans/*` |
| Stripe | PMS->Stripe SDK; Stripe.js im Browser; Terminal-Reader | Stripe PHP SDK (API 2022-11-15) | Secret Key je Account | `lib/payment/stripe/*` |
| Datatrans PCI-Proxy | PMS->Proxy->Stripe | HTTPS Form + Header `pci-proxy-api-key` | API-Key + Merchant-ID | `StripeApi::createTokenViaPciProxy` |
| Adyen Terminal API | PMS->Adyen Cloud | HTTPS JSON (async + TransactionStatus) | API-Key | `lib/payment/adyen/*` |
| PAYONE Cloud Connector | PMS->Gustaffo | HTTPS JSON | API-Key + Secret (Header) | `lib/payment/payone/*` |
| OPI / EasyZVT / CCredit | PMS->lokaler Node-Dienst->Terminal | HTTP (unverschlüsselt, LAN), Query-/Form-Parameter | OPI/EasyZVT: keine; CCredit: apiUser/apiPassword in Query | `lib/payment/opi|easyZvt|ccredit/*` |
| e-guma | PMS->`https://api.e-guma.ch/v1` | HTTPS REST JSON, **API-Key als Query-Parameter** | API-Key je Zahlart | `lib/payment/voucher/eGuma/*` |
| Gastrofix | Kasse->PMS | HTTP-POST XML (`api.php` Action gastrofix) | clientkey | `lib/gastrofix/*` |
| Vectron VGPMS | Kasse->TCP-Brücke->PMS | JSON über HTTP (`api.php` Action vectron), Brücke `external/vectron` | `X-Api-Key` (Code `vectronkey`) | `lib/vectron/*` |
| Gastronovi/Hotapi | PMS->`https://hotapi.io/api/v1` (Cron) | REST JSON | API-Key (`hotapi_api`) | `GastronoviSyncController`, `lib/hotapi/*` |
| Zahlungslink (WCI) | Gast-Browser -> externe WCI-Zahlungsseite (nicht im Repo); Rückfluss als Online-Zahlung per Import | HTTPS, verschlüsseltes Token | AES-128-CTR-Token | `lib/paytoken.php`, `controllers/m_internet.php` |
| Alarm-Mails | PMS->Mail an Entwickler | `ProductionAlertMailService` (`sendMailToAndreas`, `sendMailToAlexSteinhoff`) | - | `CardTransactionService`, `AdyenTerminalApi` |
Cron/Jobs: Gastronovi-Sync (`syncCheckinsAction`, `collectSalesAction` – Takt im Repo nicht ersichtlich), Online-Zahlungsimport läuft mit dem Webbuchungsimport (`m_internet`). Logs: `logs/datatrans-*.log`, `stripe_*`, `adyen_*`, `payone_*`, `e_guma_*`, `opi-debug-<org><firm>.log`, `easyzvt-debug-*`, `vectron.log`, `risauto.log`.

### 5. Schwächen / Fehler im Altsystem

**Sicherheit / PCI**
1. **Zugangsdaten im Klartext in der Datenbank** (`c_code.CONTROL`): Stripe Secret Keys, Datatrans Passwort/HMAC/Sign, Adyen/PAYONE/CCredit/OPI-Parameter, e-guma-API-Keys, Gastrofix `clientKey`, Vectron-API-Keys, Hotapi-Key. Zugriff über Codepflege-Masken (Rechte unklar). Neubau: Secrets in verschlüsseltem Store/ENV, nie in Nutzdaten-Tabellen/Logs/Exports.
2. **Hartcodierter Schlüssel** für den Paylink-Token (`lib/cryptor.php`, AES-128-CTR ohne MAC/Authentifizierung, Passwort-String im Quelltext, SHA-256 als KDF). CTR ohne Integritätsschutz -> Token manipulierbar (Bitflips ändern z. B. Betrag/Währung im Klartext-Feldformat `|`-getrennt); die Prüfung "13 Felder + WCIEXT" ist schwach. Neubau: signierte (HMAC) oder besser serverseitig gespeicherte Zufallstoken (Betrag/Ablauf in DB, Token nur ID), Einmalverwendung, Ablaufprüfung serverseitig (aktuell steht `expiry` nur im Token).
3. **Datatrans-Redirect-Callback ohne Verifikation**: `datatransRedirectAction` vertraut POST-Parameter `status=success` (kein Abgleich der Signatur/kein Status-Request zum Provider). Wer mit gültiger Sitzung den Callback selbst aufruft, kann eine Zahlung als erfolgreich markieren. Neubau: serverseitige Statusabfrage/Webhook mit Signaturprüfung vor Verbuchung.
4. **API-Schlüssel im URL-Query (e-guma) und im Debug-Log**: `ProductionEGumaRequestService::getUrl` hängt `?apikey=` an, loggt aber die komplette URL ("GET request: $url") -> Schlüssel in Logdateien. Ebenso loggt `PayoneApi` Request-Body, `DatatransJsonApi` loggt Requests inkl. Kartendaten falls PLAIN (nicht verwendet), `EasyZvtApi` loggt Parameter inkl. Lizenz.
5. **Kartennummern/Token im Klartext persistiert**: `s_cc.CCDETAIL2` enthält die komplette Provider-Rohantwort (Datatrans `aliasCC` = wiederverwendbares Zahlungstoken, `maskedCC`, `expiry`); `PINADI` enthält Token + Ablauf (Card-on-file ohne Zustimmungs-/Zweckbindungsfeld, ohne Löschkonzept). Kartennummer maskiert, aber `CardData`/`createToken` im Code erlaubt Übergabe von PAN+CVC (toter Pfad, im Neubau nicht übernehmen, PCI SAQ-D vermeiden). `s_voucher.VOUCHER_CODE` Klartext (Geldwert-Code).
6. **SQL-Injection**: `getRecordsForReservation`, `getRefundableDatatransTransactions`, `getIssuersForHouse` bauen SQL per String-Konkatenation aus ReservationKey/FirmKey (stammen aus POST/GET: `org`, `firm`, `ident`); `Vectron::findCheckedInReservationsByRoom` konkateniert `roomNo` aus der Kassennachricht; `m_internet` Artikelabfrage per String. Neubau: nur parametrisierte Queries/Eloquent.
7. Kassenschnittstellen: Gastrofix `clientkey`-Vergleich nicht konstantzeitig und im `pmsgf_log` im Klartext protokolliert; keine Mandantenbindung des Keys (Hausauswahl über URL/Parameter).
8. Rücksprung-URL aus `HTTP_HOST`/`HTTP_X_FORWARDED_HOST` gebaut (Host-Header-Injection -> Redirect-/Callback-URL manipulierbar); Sonderregel nach Domain-Teilstring (`assd.com`, `yha`).
9. Hartcodierte Sonderregeln für Mandanten (`org == 'YHA'` + Benutzername-Präfix `CC` darf neue Karte erfassen; `A&O`/`SOK` Zählerlogik in m_internet; Alarmmail-Empfänger fest im Code).
10. Node-Bridges (OPI/EasyZVT/CCredit) per unverschlüsseltem HTTP; CCredit sendet `apiPassword` im Query-String.

**Fachliche/technische Fehler und Altlasten**
11. **Mehrstufige Bezahlung ohne echte Transaktionsklammer**: Gutschein -> Karte -> Rechnung sind getrennte externe Aktionen mit "Best Effort"-Rückabwicklung; Fehler beim Reversal werden nur geloggt (`logUnnoticedVoucherReversalFailure`). Kartenzahlung erfolgreich + Rechnungsspeicherung fehlgeschlagen kann Geld ohne Beleg hinterlassen. Neubau: Zahlungs-Intents/Outbox, Idempotenzschlüssel, Abgleichjob mit dem Acquirer.
12. Laufende Kartentransaktionen leben nur in einem Session-Cache (`CardTransactionStore`, Zähler 1,2,3..., geht bei Session-Verlust/Wechsel des Webservers verloren, Kollision bei mehreren Tabs im selben Session-Objekt).
13. Zahlart-Logik über **Magic Strings im Artikelkonto** (`*reader`, `*reader2`, `*reader3`, `*auth`) und Festbreiten-Positionen in `CONTROL` (z. B. posd Byte 112/114, atransact Byte 20/30/40/52, is_reser Byte 1-6/16). Nicht dokumentiert, nicht validierbar.
14. **Nur eine Kartenart je Rechnung**, max. 3 Gutscheinzahlungen (Slots 1-3), Slot 4 ist Kredit; Teilzahlungen mit mehreren Karten unmöglich.
15. Transaktionsart in `CCTRANSR` doppelt genutzt (Typ oder Belegnr.), `CCDETAIL1` semikolongetrennt ohne Maskierung (Feldwerte mit `;` brechen das Format), Datum/Zeit in zwei Strings ohne Jahr (`CCDATE` mmdd).
16. Suche in `s_cc` per Datum vergleicht `WDATE` (UTC) – Kommentar im Code: "since the date is compared with datetimes in UTC, it is rarely useful" (Freitextdatum falsch um Zeitzone).
17. Dublettenschutz uneinheitlich: Vectron (INFO + Vorzeichen), Hotapi (JDAYNO), **Gastrofix keiner** -> doppelte Anfrage = doppelte Belastung des Zimmers.
18. Vectron: PLU-/Departmentdetails werden verworfen (nur `Total`), Trinkgeld/Rabatte/Voucher/Medias nicht gebucht; Storno ohne Bezug zum Originalposten (nur Gegenposten); `RoomsLookupList` Gastrofix nur Exaktsuche.
19. Fehlermeldungstext-Erkennung bei e-guma über deutsche/englische Fließtexte (fragil bei API-Änderung).
20. Provider-Wahl implizit über "konfiguriert" (Reihenfolge Payone > Adyen > Stripe-Terminal > CCredit > OPI > EasyZVT); Fehlkonfiguration (zwei Provider) schaltet unbemerkt um. Kommentar im Code: "confusing and hard to maintain, should not be used anymore".
21. PAYONE: Kommentar "ASSUMPTION to confirm" (Terminalmodus nie vom Anbieter bestätigt); Adyen/Payone ohne Negativbetrag-Unterstützung (Erstattung nur als Reversal).
22. Stripe-API-Version `2022-11-15` fix, Legacy-`charges->create`/`source`-Token, Customer wird pro Zahlung neu erzeugt (Customer-Müll bei Stripe).
23. Debug-/Altcode: `CardData` (PAN/CVC) ungenutzt; Legacy-`stripeIntentId`-Feld "nach Übergang entfernen"; `paymentTypeNames` im Voucher-Config-Endpoint "entfernen nach 2025-08-01"; `RoomsGetList` Gastrofix tot; `LoadCard/BalanceCheck` (Vectron) deaktiviert; Datatrans XML-API neben JSON-API; Legacy-Token (`isLegacyToken`, Länge != 32).
24. Zeitzonen/Zeit: Paylink-Ablauf basiert auf lokalem Datum + 1 Tag + n; `CCDATE`/`CCTIME` UTC für Web, Terminalzeit (lokal?) für Terminal gemischt.
25. Alarm-Mail-Empfänger Personen im Code hartkodiert (`sendMailToAndreas`, `sendMailToAlexSteinhoff`).

### 6. Empfehlung Neubau

**Fachliche Zuschnitte (Laravel 13 / Filament 5 / Livewire 4)**
- **Payment-Domain** (Bounded Context): `PaymentMethod` (Zahlart, ersetzt Magic-String-Artikel; Eigenschaft `channel`: cash | card_terminal | card_online | voucher | credit/open_item | bank), `PaymentIntent`/`PaymentTransaction` (eine Zeile je externem Vorgang: Status `pending|authorized|captured|failed|cancelled|reversed`, Betrag integer cents + ISO-Währung, `provider`, `provider_reference`, Idempotenzschlüssel, Beziehung zur Rechnung/Reservierung), `PaymentRefund`, `StoredPaymentMethod` (Card-on-file: nur Provider-Token + Brand + last4 + Ablauf + Einwilligung/Zweck/`revoked_at`; ersetzt `PINADI`/`NOREUSE`), `PaymentLink` (Zahlungslink: ID + Betrag + Ablauf + Status + Einmalverwendung), `Voucher`/`VoucherTransaction` (e-guma als Provider, Interne Gutscheine optional), `PosCharge` (Gastro-Posten).
- **Provider-Adapter** hinter einem Interface `PaymentGateway`/`TerminalGateway` (authorize/capture/cancel/refund/status/poll) – Treiber: Stripe (Online + Terminal), Datatrans (nur falls Bestandskarten/Token migriert werden müssen), Adyen, PAYONE; OPI/EasyZVT/CCredit nur auf ausdrücklichen Bedarf (je Kundenhaus klären, Roadmap: eigene Phase/Out-of-Scope). Einheitlicher Ergebnisobjekt-Typ (entspricht `CardTransactionDetails`), Auswahl **explizit per Konfiguration je Haus/Arbeitsplatz** (nicht per Reihenfolge).
- **Asynchrone Kartenzahlung** per Laravel-Jobs/Polling (Livewire `wire:poll`) bzw. Webhooks statt Session-Cache; Zustand in DB; Abbruch/Timeout/Abgleich-Job ("Reconciliation": offene `pending` Transaktionen beim Acquirer nachfragen).
- **Gutschein-Service** mit Intent-Modell (Payment/Charge/Activation + Cancel-Intents) und deterministischer Rückabwicklung (Reihenfolge, Spezialfall freier Betrag) übernehmen – dieses Teil-Design ist sauber; Rückabwicklung in Queue mit Retry statt "nur loggen".
- **POS-Anbindungen** als eine Schnittstelle `PosChargeIngestion` (Gastrofix, Vectron, Gastronovi): Eingang authentifiziert (pro Haus Token, gehasht gespeichert), Idempotenz über (Quelle, externe Beleg-ID), Posten als Folio-Position (nicht Freitext-INFO), vollständiges Request-Log; Gästesuche (`RoomsLookupList`/Vectron Information) als Query-Service. Vectron: PLU/Department-Details und Storno-Referenz speichern, falls Kunde sie braucht.
- **Zahlungsjournal** (statt `s_cc`): Filament-Resource mit denselben Suchfeldern (POS, Aussteller, Betrag, Rechnungsnr, Schnittstelle, last4, Reg, Typ, Datum) – Datum in Hauszeitzone.
- **Secrets**: nur ENV/verschlüsselter Settings-Store (`encrypted` Cast), pro Haus; keine Weitergabe in Logs; Log-Redaction.
- **Zahlungs-Slots**: statt 4 feste Spalten `payments`-Tabelle (n Zahlungen je Rechnung, Summenprüfung `sum(payments) == total`), mehrere Karten/Gutscheine erlauben; "offener Posten" als eigener Zahlungstyp (`credit`) mit Fälligkeitsdatum; Anzahlung als `Deposit` (Betrag, Währung, Quelle, verrechnet auf Rechnung) statt `PINAD`-Summenfeld.
- **Auth-Zwischenbuchung (`*auth`)**: als echte Pre-Authorization (Auth + später Capture/Release) abbilden; bisher nur Zahlung + Gegenbuchung.
- **Webhook/Callback-Sicherheit**: Signaturprüfung, serverseitige Statusabfrage, Hostname aus Config (nicht Request).

**Was weglassen/zusammenfassen**: PAN/CVC-Pfad (`CardData`), XML-API Datatrans, Legacy-Token-Sonderfälle (nur falls Altkarten migriert werden), `LoadCard/BalanceCheck`, `RoomsGetList`, YHA-Sonderregel (als Berechtigung "Karte neu erfassen" abbilden), hartcodierte Mail-Empfänger (konfigurierbare Alert-Empfänger), `Cryptor` (ersetzen), Schlüsselkarten (`s_card`) aus diesem Bereich herauslösen.

**Roadmap-Zuordnung** (ROADMAP.md hat 11 Phasen; Zuordnung bitte beim Zusammenführen prüfen): Zahlungsdomäne + Rechnungsstellung/Folio -> Phase Abrechnung; Online-/Paylink-Zahlung -> Phase Online-Buchung/WCI; POS-Ingestion -> Schnittstellen-Phase; Gutscheine -> Abrechnung (Folgephase); Türkarten -> Zimmer/Betrieb-Phase (eigene Integrationsphase).

### 7. Offene Fragen an Alex

1. Welche Zahlungsprovider sind in Produktion tatsächlich aktiv (Datatrans, Stripe online/Terminal, Adyen, PAYONE, OPI, EasyZVT, CCredit)? Welche Häuser nutzen welche? (Ziel: Neubau-Treiber auf Aktive beschränken.)
2. Werden Datatrans-Token (`PINADI`) noch aktiv für Folgebelastungen genutzt oder nur noch zur Migration nach Stripe? Wie viele Bestandskarten mit Token sind aktiv (Migration der Aliase nötig)?
3. Wie lange dürfen Kartentoken/Rohantworten aufbewahrt werden (DSGVO/PCI), gibt es ein Löschkonzept? Einwilligung des Gastes für Card-on-file/No-Show dokumentiert?
4. Brauchen wir mehrere Kartenzahlungen oder Karte+Gutschein in einer Rechnung (heute: eine Kartenart, bis zu 3 Gutscheine)? Teilzahlungen (Split) mit mehreren Karten?
5. Ist die Vor-Autorisierung (`*auth`) noch in Gebrauch (heute Zahlung + Gegenbuchung)? Sollen echte Pre-Auth/Capture-Flows (Hotel-Kaution) kommen?
6. Gutscheine: Nur e-guma (CH) oder auch interne Gutscheine/Geschenkkarten? Welche Häuser nutzen `info_only`? Müssen Ablaufdatum/Restwert im Beleg erscheinen (heute `VoucherReportHelper`)?
7. Zahlungslink: Wo läuft die WCI-Zahlungsseite (`/wci/pay/<token>`)? Gehört sie zum Neubau-Scope? Soll der Link mehrfach nutzbar sein, Teilbeträge, Erinnerung/Storno?
8. Vectron: Wird LoadCard/BalanceCheck (Gästekonto/Guthabenkarte) gewünscht ("auf Wunsch deaktiviert")? Sollen PLU-Details auf der Rechnung erscheinen? Wie viele Häuser nutzen Vectron/Gastrofix/Gastronovi?
9. Gastrofix: Ist doppelte Zustellung je vorgekommen (keine Dublettenprüfung)? Gibt es eine Rechnungsstorno-Funktion der Kasse, die das PMS bedienen muss?
10. Fiskal/TSE: Wie sind Kartenzahlung und TSE-/Fiskalprozess zu verzahnen (heute Prüfung "TSE alive" vor Kartenzahlung für DE/IT/PL)? Ist AT/DE/IT/PL im Neubau-Scope (Teile liegen in mod_bill, nicht in diesem Teil analysiert)?
11. Terminal-Belegnummer `CCTRANSR` und `CCTERM` werden für Abstimmung benutzt: Welche Auswertungen/Exporte (Kreditkartenabstimmung, SAP-Export 00537) hängen an `s_cc`/`s_voucher`-Spalten?
12. YHA-Sonderregel (nur Benutzer mit Präfix `CC` dürfen neue Karte erfassen): weiterhin gültig? Weitere hausspezifische Regeln?
13. Währungen: Welche Fremdwährungszahlungen gibt es real (Rundungsregel `EROUND`, `PINADC`)? Provider-Währung muss exakt Hauswährung sein (Prüfung 3 Zeichen) – reicht das?
14. Stripe: Mehrere Accounts je Haus (`stripepkey/stripeskey` je Account-ID) oder immer Default-Account? MOTO-Einstellungen (`motoNewCard`, `motoDatatrans`) rechtlich geklärt?
15. Türkarten (`s_card`) und Gäste-Check-in-Karten: welche Schlosssysteme sind aktiv, wer analysiert diesen Bereich (hier nur Kurzkatalog)?

### Nicht im Detail analysiert

- `controllers/s_card.php` (4266 Z.): nur Funktionsliste, `loadCardAction`/`issueCardAction`-Anfang und Konfiguration gelesen; **alle Herstellertreiber** (Assa Abloy, Dormakaba/2, EVVA/2, Vingcard, Vostio, Omnitec, Hotek, Dialock, GoKi, Messerschmitt, Timelox, ASSD) und `generateCards`, `wciCard`, `views/s_card/list.phtml`, `models/mysql/mysql_s_cardmodel.php`, JS der Maske.
- `lib/payment/datatrans/DatatransXmlApi.php`, `DatatransXmlResponse`, `DatatransJsonResponse`, `DatatransExternalPaymentSuccessResponse` (Parsing der Rohantworten), `lib/payment/opi/OpiResponse.php` (XML-Parsing Detail), `easyZvt/EasyZvtResponse`, `ccredit/CCreditResponse`, `payone/PayoneResponse`, `stripe/StripeApi.php` Zeilen 184-583 (Terminal-Polling Details), `AdyenTerminalApiRequestService`.
- `models/mod_bill.php` (3865 Z.): nur Karten-/Gutschein-/Anzahlungsteile; Rechnungslogik allgemein (TSE, AT/IT/PL-Fiskal, Splits, Kassenstorno-Details `cashCancellation`, `createSplitRecords`) gehört in den Bereich Rechnung/Fiskal.
- `controllers/m_internet.php` (Online-Buchungsimport) nur Zahlungsteile (`createPayment`, `prepaymentChecks`, `preCancelationChecks`, `createExtraPayments` Anfang).
- `lib/hotapi/*` außer `HotapiSalesCollector`/`HotapiConfig`; `Hotapi.php`, `HotapiSaleApiMapper`, `HotapiCheckinSyncer`.
- `external/vectron/vectronserver.cjs` (Brückendienst) – nicht im Code-Export.
- `lib/vectron/VgpmsDiscount`, `VgpmsHandlerInterface`, `AbstractVgpmsHandler`, `VgpmsInformationMessage` Details; `LoadCard/BalanceCheck/AccessLevelCheck`-Handler.
- `a_mails.php:790` (Paylink in Mailvorlage), `lib/mail/actions/EventVoucherMailDataAction.php`, `lib/schedule/EventVoucherReportData.php` (Event-Voucher, anderes Thema), `lib/export/sap/sapExport00537.php` (nutzt Voucher/Karten), Abrechnungsberichte/Kreditkartenreports (`r_invoice`, `a_reports`), Tests unter `tests/**` (nur als Hinweis gelesen: umfangreiche Testsuiten für s_cc, voucher, paytoken, gastrofix, m_ccweb4t vorhanden).
- `roommatik.php`, `a_pmsr.php` (Selbst-Check-in-Automat) – Zahlungsbezug nicht geprüft (Auftrag: nur falls Zahlung).

---

## Teil E – Fiskalisierung / TSE (Bereich 03 Abrechnung, Kürzel BIL, IDs F-BIL-400 … 499)

Teildokument, wird später zusammengefügt. Quelle: `/home/pi/pms-legacy` (nur gelesen, nichts ausgeführt). Keine Zugangsdaten/Schlüssel/Kundendaten übernommen; hart codierte Geheimnisse im Altcode werden nur als Befund (Abschnitt 5) benannt, nie zitiert.

### 1. Überblick (Teil E)

Das Alt-PMS kennt pro Haus (`s_firm.SIGCREATE`) genau **einen** Fiskalmodus: `2`=Österreich (RKSV, A-Trust-Signatur), `3`=Tschechien (EET), `4`=Italien (Fiskaldrucker), `5`=Polen (Fiskaldrucker), `6`=Deutschland (KassenSichV/TSE, Hardware-TSE Epson/Swissbit **oder** fiskaly-Cloud-TSE), `7`=Ungarn (Online-Rechnung), `8`=Spanien (TicketBAI/Veri*factu über fiskaly). Belgien (`FiscalBe`, efsta/ESR) ist nur als Testaktion vorhanden und nicht in `mod_bill` verdrahtet. Die Hooks sitzen in `models/mod_bill.php` (Rechnung/Storno), `controllers/s_eod.php` (Kasseneröffnung/-abschluss/Geldzählung/Schublade/Tages-Backup), `controllers/s_move.php` (Geldtransfer/Warenbewegung). Der DSFinV-K-Export (`lib/fiscal/dsfinv_k.php`) und GoBD/GDPdU-Exporte erzeugen die Prüferdaten.

Beteiligte Dateien: `controllers/w_fiscales.php` (Spanien/fiskaly-SIGN-ES Verwaltung, 796 Z.), `controllers/w_tse.php` (Hardware-TSE Admin, 518 Z.), `controllers/w_tsecloud.php` (fiskaly Cloud-TSE Admin, 784 Z.), `views/w_fiscales/view.phtml`, `views/w_tse/view.phtml` + `fiskaly.phtml`, `views/w_tsecloud/view.phtml`, `lib/fiscal/{Tse,TseCloud,TseReceiptData,FiscalDe,dsfinv_k,FiscalAt,FiscalBE,FiscalCz,FiscalCz2,FiscalCz2Resender,EetHttpClient,FiscalEs,fiscalEsOld,FiscalHu,FiscalIt,FiscalPl,ReservationHistoryLineParser,test}.php`, `lib/fiscal/reports/` (GDPdU-DTDs), `lib/fiscal/cert/` (nur Zertifikatsdateien Typen: Autonomo/Empresa/Representante/Dispositivo je .p12/.pem-Variante + `_pin`-Dateien sowie CA-Baum – baskische TicketBAI-Zertifikatstypen; Inhalt nicht gelesen/nicht übernommen), `models/mod_chilkat.php` (Österreich-Krypto/Signatur), `models/mysql/mysql_w_dsfinvkmodel.php`, `controllers/maintain.php`+`views/maintain/austria.phtml` (A-Trust-Service-Konsole), `layouts/pms.phtml` (TSE-Ausfall-Banner), `controllers/a_jpos.php`.

Konfigurationsspeicher: **keine eigenen Tabellen**, sondern die generische Code-Tabelle `c_code` (FIELD/CODE/CONTROL, CONTROL = Komma-getrennte Liste, Positionsbedeutung implizit!), `c_number` (Zähler/State je POS) und `c_genera` (globale Settings). Eigene Tabellen nur `s_tse` und `s_tsebackup`.

### 2. Funktionskatalog

Rollen-Hinweis: `w_tse`/`w_tsecloud` → `checkSecurityLevel(20)`, `w_fiscales` → `checkSecurityLevel(99)` (nur Supervisor/ASSD-Support). Signieren selbst läuft im Kontext des jeweiligen Kassenbenutzers (kein Extra-Recht).

#### 2.1 Deutschland – Signierung im laufenden Betrieb

**F-BIL-400 TSE-Signatur eines Vorgangs (zentrale Funktion `FISCAL::sign`)**
- Zweck: Jeder steuerrelevante Kassenvorgang wird vor Abschluss von einer TSE signiert; Signatur wird am Beleg (`s_jhead.SIGNATURE`) gespeichert und ausgedruckt.
- Rollen: Kassenbenutzer (implizit bei Buchen).
- Ablauf: (1) Vorbedingungen prüfen (siehe F-BIL-407); (2) Konfig der Kasse aus `c_code(germany1, <POS>)` laden: `CONTROL` = `clientId/Seriennr, ip|tseId, port|clientUuid, ssl, deviceId, vendortype`; (3) Ausfallmodus (F-BIL-406) → ohne Signatur erfolgreich zurück; (4) Setting `tsecloud=Y` → Cloud-Pfad (F-BIL-417), sonst Hardware-Pfad (F-BIL-408..410); (5) Rückgabe `[success, signatureString]`.
- Signatur-String Hardware-TSE (Semikolon-getrennt, 12 Segmente): `V0;clientId;processType;processData;transactionNumber;signatureCounter;startLogTime;logTime;signatureAlgorithm;unixTime;signature;publicKey`. Cloud-TSE speichert stattdessen den von fiskaly gelieferten `qr_code_data`-String.
- Regeln: Hardware-Pfad Fehlerbehandlung: bei `TSE1_ERROR_NO_TIME_SET` → `UpdateTimeForFirst` und Start neu; bei `…NEEDS_SELF_TEST(_PASSED)` → `SelfTest` und neu; max. 5 Schleifendurchläufe. Nach Erfolg/Fehler immer `LogoutUser`. Fehlertexte nach `logs/signerror.log`.
- Quelle: lib/fiscal/FiscalDe.php:303-516, models/mod_bill.php:965-969.

**F-BIL-401 Prozessdaten „Kassenbeleg-V1“ für Rechnungen (`TseReceiptData`)**
- Zweck: Kompakter Bon-Inhalt, der in die TSE geschrieben wird (DSFinV-K „Beleg“).
- Format: `Beleg^<19%>_<7%>_<0>_<0>_<0%>^<Betrag>:Bar_<Betrag>:Unbar` – 5 Brutto-Steuersatz-Slots (Allg.=19 %, Erm.=7 %, Slot 3 und 4 (10,7 % / 5,5 % Durchschnittssatz) **immer 0.00**, Slot 5 = 0 %), Zahlarten-Teil nur wenn ≠ 0 (`Bar` / `Unbar`). Beträge in Cent intern (`toCentAmount`), Ausgabe `.` als Dezimalzeichen. `negate()` für Storno, `reconstructFrom()` parst gespeicherten String zurück.
- Zuordnung Steuersatz (Brutto je Rechnungskopf `JGROSS1..4` mit `JTAX1..4`): `tax==0` oder `99.99` → Slot 0 %; `tax < mwstgrenze` → ermäßigt; sonst Normalsatz. `mwstgrenze` = `c_code(germany, mwstgrenze)` Default **14** (also alles <14 % gilt als „ermäßigt“, d. h. 7 % und 5 % und 5,5 % landen im selben Slot).
- Zahlart: Betrag ≠ 0 und Konto == `s_firm.ACCOUNT_CA` → Bar, jedes andere Konto → Unbar (4 Zahlungsarten `JPAMOUNT1..4`/`account1..4`).
- Sonderfälle: Typ „Beleg“ konstant; Anteile mit Betrag 0 entfallen.
- Quelle: lib/fiscal/TseReceiptData.php:1-97, models/mod_bill.php:889-935.

**F-BIL-402 Signatur beim Rechnungs-Abschluss / -Storno**
- Rechnung: `completeInvoice` signiert nach `updateBilledJheadRecord`, speichert Signatur über `reservation->setSignature` am `s_jhead`-Eintrag; Fehler → Meldungsbox „Fehlertext … TSE Verbindung (VPN, Drucker) prüfen. Lokale TSE ggf. ein-/ausstecken.“ und Abbruch der Buchung.
- Storno (`getTseSignatureForVoid`): liest `SIGNATURE` der Originalrechnung; hat sie < 8 Segmente (Altbeleg oder in TSE-Ausfall erzeugt) und kein TSE-Ausfall aktiv → Storno **verboten** („Storno nicht möglich Altbeleg oder Beleg von TSE-Ausfall.“); Sonderwert „Local Test Database“ wird durchgelassen. Sonst Prozessdaten des Originals (Segment 4) rekonstruieren, **negieren**, erneut als Kassenbeleg-V1 signieren. Bei aktivem TSE-Ausfall ohne Originaldaten: leere Prozessdaten.
- Storno nur aus Kasse, die denselben Ausschluss-Status hat wie die Originalkasse (`checkPosForVoidIfFiscal`: `posExcludedFromGermanTse` muss gleich `isPosExcluded(JPOSNO)` sein).
- Quelle: models/mod_bill.php:1013-1022 (Billing), :1900-1905 (Void), :943-960, :2385-2420, :2081-2086.

**F-BIL-403 Vorab-Verfügbarkeitsprüfung vor Kartenzahlung/Gutschein (`isTseAlive`/`settime`)**
- Zweck: Verhindert, dass eine Kartenzahlung erfolgt, die danach nicht signiert werden kann.
- Ablauf: vor Kartenzahlung/Voucher (Billing, Storno, Journal-Storno an vier Stellen) → `settime`: Cloud-TSE gilt immer als „alive“; bei gesetztem `tseausfall` ebenso; sonst LoginUser (ggf. SelfTest) → `UpdateTimeForFirst` (Zeit synchronisieren) → LogoutUser. Misserfolg → Dialog-Locks (`c_number`, `s_reser`, `s_jhead`) freigeben, Fehlerbox.
- Quelle: models/mod_bill.php:396-399, 1458-1462, 1724-1729, 954-958; lib/fiscal/FiscalDe.php:77-145.

**F-BIL-404 Nicht-Beleg-Vorgänge als „SonstigerVorgang“**
- Zweck: Kassenvorgänge ohne Rechnung müssen ebenfalls in die TSE (DSFinV-K Vorgangstypen).
- Fälle (ProcessType/ProcessData): Kasseneröffnung (`SonstigerVorgang`/`Kasseneroeffnung`, beim Schichtbeginn/Neueröffnung), Öffnen Schublade (`SonstigerVorgang`/`OeffnenSchublade`, wenn für die POS ein Schubladen-Gerät in `c_code(posd).CONTROL` Pos. 37–66 gesetzt ist; legt eigenen Journalkopf Typ 40 an), Geldzählung (`SonstigerVorgang`/`Geldzaehlung^<Summe>`), Warenbewegung/Geldtransfer (`SonstigerVorgang`/`Warenbewegung`), Kassendifferenz beim Abschluss (`Kassenbeleg-V1` mit `Beleg^0.00_0.00_0.00_0.00_<diff>^<diff>:Bar`, bei diff=0 `Beleg^0.00_…_0.00` ohne Zahlart), Transact 15 (Entnahme/Einlage zwischen Kassen) als Kassenbeleg-V1 mit negativem Betrag auf POSD und positivem auf POSC (zwei Signaturen).
- Regeln: Signaturfehler bricht die jeweilige Aktion ab (Fehlermeldung `error`), Signatur wird im jeweiligen `s_jhead.SIGNATURE` gespeichert. Für die Kleine Schichtabrechnung (Button „cmdjpos“) in DE nur für ausgeschlossene POS erlaubt (sonst unsichtbar bzw. `closePOS` bricht still ab; bei ausgeschlossener POS Neueröffnung sofort).
- Quelle: controllers/s_eod.php:285-291, 665-672, 1068-1073, 1195-1210, 1423-1430, 1220ff; controllers/s_move.php:528-556; controllers/a_jpos.php:120-128, 155-165.

**F-BIL-405 Kassen-Ausschlussliste (POS ohne TSE)**
- Zweck: Einzelne POS (z. B. Backoffice, Testkassen) bleiben ohne TSE.
- Setting: `c_code(germany, exclude)`, CONTROL = Leerzeichen-getrennte POS-Nummern. `isPosExcluded` in `FISCAL` und `TseCloud` (identisch dupliziert). Wirkt: kein sign (liefert leeren String/true), `mod_bill.isTseSignatureRequired()` = `SIGCREATE==6 && !excluded`, Storno-Konsistenzcheck, Schichtende-Button.
- Quelle: lib/fiscal/FiscalDe.php:147-150, lib/fiscal/TseCloud.php:40-44, models/mod_bill.php:889-891.

**F-BIL-406 TSE-Ausfall-Modus (`c_genera.tseausfall`)**
- Zweck: Notbetrieb bei Defekt: Beleg wird ohne Signatur erstellt, Ausfall-Text wird als „Signatur“ gedruckt/gespeichert.
- Ablauf: Supervisor setzt Freitext in Setting `tseausfall`; `sign()` gibt dann den Text als Signatur und `true` zurück; `settime()` überspringt Prüfung; Layout blendet bei `SIGCREATE==6` und gesetztem Wert und `sigcreate==6` Banner/Hinweis ein (Client-JS). Abfrage per Controller `c_genera` (liefert getrimmten Wert).
- Regel: Belege aus Ausfallzeit sind später nicht stornierbar (F-BIL-402) – eine Ausnahme gilt während laufendem Ausfall.
- Quelle: lib/fiscal/FiscalDe.php:340-345, layouts/pms.phtml:292,306, controllers/c_genera.php:349.

**F-BIL-407 Vorbedingungen für DE-Signatur**
- (a) Setting `tsehosts` (Ausführungsrechner) muss gesetzt sein, sonst Fehler „Der PMS-Ausführungsrechner muss im Menü Einstellungen Supervisor konfiguriert sein (tsehosts)!“; Host-Check gegen `HTTP_HOST` soll Backup-Systeme sperren (**Bug**: Klammerfehler, siehe 5); (b) `aopenpos` (automatische Kasseneröffnung) muss `N` sein; (c) `s_firm.INVNO_ST` (abweichende Nummerierung sonstiger Vorgänge, interne Kasse) darf nicht `Y` sein; (d) formularabhängige Rechnungsnummern (`FACTURA`) in DE nicht erlaubt (nur als auskommentierter Check); (e) Cloud: Länge Cloud-TSE-ID und Client-ID je 36 Zeichen (UUID); (f) Lokale Test-DB (DB-Host 127.0.0.1) mit Live-Masterkey → Signatur wird übersprungen („Local Test Database“).
- Quelle: lib/fiscal/FiscalDe.php:303-370.

#### 2.2 Deutschland – Hardware-TSE (Epson/Swissbit „TSE1“ über TCP, Chilkat-Socket)

**F-BIL-408 Geräteprotokoll (`TSE::send/sendjson`)**
- XML-Hülle über TCP (Chilkat `CkSocket`): `open_device` → `device_data` (`operate`, Timeout, `requestdata`=JSON) → `close_device`, Nullbyte-Terminator. Antwort-XML `data/success`, `data/resultdata`; Antwort kann zlib+base64 komprimiert sein (Erkennung: kein `{` in den ersten 15 Zeichen). JSON-Request-Schema: `storage{type:TSE,vendor}`, `function`, `input`, `compress`. Erfolg = `result == EXECUTION_OK`. Timeouts Standard 5 s, bei Admin-/Export-Funktionen 120 s. Fehler „TSE nicht angeschlossen (DEVICE_NOT_OPEN)“.
- Kassenkonfig je POS (`germany1`): clientId, IP, Port, SSL(0/1), deviceId, vendortype (`TSE1`…).
- Quelle: lib/fiscal/Tse.php:53-222.

**F-BIL-409 Authentifizierung (Host/User/Admin, Challenge-Response)**
- Funktionen: `AuthenticateHost`/`DeauthenticateHost` (Challenge + SHA-256 mit Host-Geheimnis → base64), `LoginUser`/`LogoutUser` (Zeit-Admin `AuthenticateUserForTimeAdmin` mit festem PIN je Client), `LoginAdmin`/`LoginAdminEpson`/`AuthenticateUserForAdmin`/`LogoutAdmin` (Administrator mit festem PIN; Epson variiert Challenge-Suffix). **PINs/PUK/Host-Geheimnis sind im PHP-Code fest verdrahtet** (siehe 5).
- Quelle: lib/fiscal/Tse.php:225-326, 764-960, 965-1017.

**F-BIL-410 Transaktion (Start/Update/Finish)**
- `StartTransaction` (liefert logTime, serialNumber, transactionNumber), `UpdateTransaction`, `FinishTransaction` (processData base64, processType). Im Betrieb nur Start→Finish; Update ungenutzt. Ergebnis: signatureCounter, logTime, signature.
- Quelle: lib/fiscal/Tse.php:1365-1461.

**F-BIL-411 TSE-Einrichtung & Wartung (Admin-Maske `w_tse`)**
- Maske mit Kassenauswahl (`germany1`-Combobox), Verbindungstest, Buttons je Aktion; Antwort zeigt Request/Response/Debug JSON. Aktionen (Controller `w_tse`): ConnectTest (nur TCP-Connect), GetLogMessageCertificate, GetStorageInfo (Seriennr., Public Key, Signaturalgorithmus), SetUp (Initialisierung PUK/PINs), SetUpForPrinter, Get/SetTimeOutInterval (Admin/Export/User), SetAssdKey (`RegisterSecretKey`), LoginUser/-Admin(Epson)/Logout, Authenticate/DeauthenticateHost, Lock/Unlock TSE, GetRegisteredClientList/ShowRegisteredCashbox, RegisterClient/DeregisterClient (mit Kassen-Seriennr. `assdSerialno`), SelfTest, UpdateTime/UpdateTimeForFirst/…Admin, GetStartedTransactionList, GetLastTransactionResponse, Exporte (siehe F-BIL-412), `signAction`/`testExportAction`/`setTimeTestAction`/`storeTseInfoAction` (Testaktionen mit Platzhalterdaten), `dskfinAction` (DSFinV-K-Testlauf mit festen Filterwerten, „to be deleted“).
- Rechte: Level 20. Parameter `cashbox` kommt aus POST, Konfig wird per `explode(',')` aus `CONTROL` gelesen.
- Quelle: controllers/w_tse.php:1-518, lib/fiscal/Tse.php:328-1601.

**F-BIL-412 Hardware-TSE-Export (TAR-Archiv, Filter)**
- `ExportArchive` (Gesamtexport; cancelt zuvor offene Exports und setzt Zeit), `ExportFilteredByPeriodOfTime`, `…ByTransactionNumber`, `…ByTransactionNumberInterval`, `GetExportData` (Chunk-Loop mit zip_deflate, bis `EXPORT_COMPLETE`; Ergebnis → Datei in `public/pub/images/icons/` und ZIP, oder in Speicher/DB), `CancelExport`, `FinalizeExport` (deleteData=false), `ExportBackupToFile` (aus DB).
- Quelle: lib/fiscal/Tse.php:328-613, 1333-1363.

**F-BIL-413 TSE-Stammdaten speichern (`storeTseInfo`)**
- Beim ersten Mal je Kasse: `GetStorageInfo` + `GetLogMessageCertificate` → Seriennr. (base64→HEX uppercase), Algorithmus, PublicKey, Zertifikat → `s_tse` (SERIAL, SIGALG, TFORMAT=`unixTime`, ENC=`UTF-8`, PUBLICKEY, CERT, USER=`TSE`, WDATE). Existiert die Seriennr. schon, Meldung „TSE ist schon vorhanden.“ (Rückgabe fehlt – kein return true; Bug).
- Quelle: lib/fiscal/FiscalDe.php:15-75, controllers/s_eod.php:1533-1540.

**F-BIL-414 Tägliche TSE-Datensicherung (`FISCAL::export`)**
- Zweck: Gesetzlich geforderte Vollsicherung der TSE-Daten in die DB (Prüfer-Export bleibt auch bei TSE-Defekt möglich).
- Ablauf: Bei Tagesabschluss/Schichtbeginn fragt der Client per `s_eod` ab, ob Backup nötig (`c_number tse-<pos>`.ANUMBER < heute → `tsebackup:true`), dann `tseBackupAction` → `storeTseInfo` + `export`. Export: Pfad `c_genera.tseexport` muss gesetzt sein; Zeitraum = ab `ANUMBER` (Default gestern 00:00) bis gestern 23:59:59; `LoginAdmin` (ggf. SelfTest), `UpdateTimeForFirst` als Administrator, `CancelExport`, `ExportFilteredByPeriodOfTime`, `GetExportData(todb)`, Ablage in `s_tsebackup` (ORG, FIRM, JPOSNO, TSEDATA = base64 → zlib, DATEFROM, DATETO, USER, WDATE); leere Exporte (zlib-Konstante) werden verworfen; `TSE1_ERROR_EXPORT_NO_DATA_AVAILABLE` gilt als Erfolg; `FinalizeExport`, `LogoutAdmin`; bei Erfolg `ANUMBER` = heute 00:00. Cloud-TSE: kein Datenabzug; stattdessen **montags** (`date('w')==1`, Kommentar sagt fälschlich „erster Tag des Monats“) werden offene Cloud-Transaktionen der Kasse abgebrochen (F-BIL-424).
- Quelle: lib/fiscal/FiscalDe.php:156-301, 517-542, controllers/s_eod.php:1360-1385, 1530-1556.

**F-BIL-415 Export aus DB-Backup in Dateien (`ExportBackupToFile`)**
- Für Zeitraum je Tag die `s_tsebackup`-Zeile lesen, entpacken, als `<ORG>-<FIRM>-TSE-<POS>-<Datum>.tar` ablegen, alle in ein ZIP und Download-Link zurück (Tool in `w_tse`, POST-Felder from/to/POSD/ORG/FIRM – **ORG/FIRM aus POST, nicht aus Session**).
- Quelle: lib/fiscal/FiscalDe.php:544-595, controllers/w_tse.php:455-470.

#### 2.3 Deutschland – fiskaly Cloud-TSE (KassenSichV-Middleware, API v2)

**F-BIL-416 Cloud-Signatur (`TseCloud::signRaw`)**
- Ablauf: neue UUID `txId`; `PUT /tss/{tse}/tx/{txId}?tx_revision=1` (state ACTIVE, client_id); bei Fehler 1 s warten und einmal wiederholen; dann `PUT …tx_revision=2` mit `state=FINISHED`, `schema.raw.process_type`, `process_data` (base64), jeweils Timeout 12 s und einmal Retry. Erfolg → Antwort-`qr_code_data` = Beleg-Signatur. Bearer-Token vorher per `POST /auth` (api_key/secret aus `c_code(germany, cloud)` CONTROL: `url,key,secret,orgId`; Fallback auf Master-Key im Code!).
- Quelle: lib/fiscal/TseCloud.php:613-667, 84-120, 682-717.

**F-BIL-417 Cloud-Ausfall: Fail-open + E-Mail-Alarm**
- Schlägt `signRaw` fehl: Fehlerzeile mit Haus/POS/TSE-ID in `logs/signerrorcloud.log`; **Beleg wird trotzdem akzeptiert** (`sign` gibt `true` mit Signaturtext „Cloud TSE not available“ zurück); E-Mail an Support, wenn Logdatei erstmals die Größe 1000 bzw. 10000 Byte überschreitet (nur Produktion).
- Folge: Belege ohne Signatur sind später nicht stornierbar (F-BIL-402).
- Quelle: lib/fiscal/FiscalDe.php:384-430.

**F-BIL-418 Cloud-TSE einrichten (Maske `w_tsecloud`, Setting `tsecloud=Y`)**
- Schritte der Maske (je Kasse `germany1`): `createTse` (PUT `/tss/{uuid}`, legt `s_tse`-Zeile mit SERIAL, SIGALG, TFORMAT, ENC, PUBLICKEY, CERT, PUK verschlüsselt, CLOUDTSSID an und trägt die TSE-ID in `germany1.CONTROL[1]` ein; Sperre falls Kasse schon eine TSE hat) → `personalizeTse` (PATCH state=UNINITIALIZED, Timeout 30 s) → `createAdminPin` (F-BIL-419) → `initializeTse` (state=INITIALIZED) → `createClient` (PUT `/tss/{id}/client/{uuid}`, `serial_number` = Kassen-Seriennr. `CONTROL[0]`, Metadaten `client_name`; schreibt Client-ID in `CONTROL[2]`; Sperre falls schon Client; Kasse braucht Seriennr. im Control-Feld) → `registerClient`/`unregisterClient` (state REGISTERED/DEREGISTERED) → `disableTse` (state DISABLED). Hilfen: `getTse`, `readTse`, `getClientList`, `listTssTransactions`, `listActiveTssTransactions`, `receiveTransaction`.
- Schutz: Aktionen create/Client verweigern, wenn lokale DB (127.0.0.1) mit Nicht-Test-Masterkey.
- Quelle: controllers/w_tsecloud.php:75-260, 376-382, 642-677, 736-742, 770-776; lib/fiscal/TseCloud.php:126-420.

**F-BIL-419 Admin-PIN/PUK-Verwaltung (Cloud)**
- `createAdminPin`: PIN = 10-stellige Zufallszahl (`random_int`), zentral je Haus als `c_code(germany, pin)` **AES-128-CTR mit festem Schlüssel und festem IV** (im Code) abgelegt; PUK aus `s_tse.PUK` entschlüsseln, `PATCH /tss/{id}/admin` (min. 6 Zeichen), danach Admin-Login. Existiert PIN schon, wird sie wiederverwendet (eine PIN für alle TSEs des Hauses). `loginAdmin` nutzt gespeicherte PIN; `logoutAdmin`.
- Quelle: controllers/w_tsecloud.php:176-219, 456-476, 528-560, 623-641; lib/fiscal/TseCloud.php:267-305.

**F-BIL-420 fiskaly-Organisation & API-Key (Mandanten-Onboarding)**
- Pro Haus eine fiskaly-Organisation (Dashboard-API v0): `createOrganization` (Felder: Name, Anzeigename, USt-ID, Kontaktperson, Adresse 1/2, PLZ, Ort, Bundesland, Land ISO-3 (Pflicht), Steuernummer, Wirtschafts-ID, Rechnungsadresse; `managed_by_organization_id` = fester ASSD-Mandant; leere Felder werden entfernt), `updateOrganization`, `retrieveOrganization`, `deleteOrganization` (nur mit Admin-/Masterkey-Token; löscht Organisation und leert Config), `createApiKey` (Name `api<yyyymmdd>`, Status enabled; Key/Secret werden im Klartext in `c_code(germany, cloud).CONTROL` gespeichert), `retrieve/list/deleteApiKey`, `enableEnvironment` (**LIVE, nicht umkehrbar**), `inviteUser`/`deleteUser`/`listUser` (Dashboard-Nutzer). Voreinbefüllung der Organisationsmaske aus `s_firm` (ADDR2/3/4, DESCRIPT, Datenbanknummer als Präfix des Anzeigenamens). Sperre: Organisation darf pro Haus nur einmal angelegt werden (`CONTROL[3]`).
- Quelle: controllers/w_tsecloud.php:259-375, 393-455, 477-527, 561-622, 720-760; lib/fiscal/TseCloud.php:157-175, 254-265, 322-375, 574-592, 728-757.

**F-BIL-421 Cloud-Exporte (DSFinV-K/TAR)**
- `exportArchive`, `exportSingleTransaction` (transaction_number), `exportMultipleTransactions` (von/bis TX-Nr), `exportTransactionsByDate` (von 00:00:00 bis 23:59:59 als Unix-Zeit), `receiveExportStatus`, `cancelExport`, `listExports`, `getTarFile` (lädt TAR in `public/pub/images/icons/` und liefert Link; Prüfung `substr(res,0,4)=='info'`), Export-Metadaten get/update.
- Quelle: controllers/w_tsecloud.php:679-735, 761-784; lib/fiscal/TseCloud.php:478-610.

**F-BIL-422 Offene Cloud-Transaktionen schließen (`closeOpenTransactions`)**
- Alle `ACTIVE`-Transaktionen der TSE abrufen und mit `state=CANCELLED`, `process_type=CANCEL`, `process_data`=bisherige Signatur, `revision+1` aktualisieren. Aufruf manuell aus Maske oder automatisch montags über `tseBackupAction` (nur für Kassen mit Cloud-TSE).
- Quelle: controllers/w_tsecloud.php:134-167; controllers/s_eod.php:1544-1555.

**F-BIL-423 Kassen-Rotation `backupTse` (Hardware-/Cloud-TSE tauschen)**
- Legt Kopie des `germany1`-Eintrags als `e_<POS>` an (Archiv der alten TSE-Verbindung) und kürzt den Originaleintrag auf die Seriennr. (`CONTROL[0]`), damit eine neue TSE zugewiesen werden kann. Fehler, wenn `e_<POS>` schon existiert.
- Quelle: controllers/w_tsecloud.php:16-46; views/w_tsecloud/view.phtml:867.

#### 2.4 Österreich (RKSV, A-Trust Cloud-HSM) – `SIGCREATE=2`

**F-BIL-430 Konfiguration Österreich**
- `c_code(austria, …)`: `credentials` (CONTROL `user,password,rka(Kassenkennung/Zertifikatsreferenz),serial`), `url` (A-Trust-Signaturservice), `aeskey` (Initial-AES-256-Schlüssel), `ust` (Zuordnung Steuersatz→Kategorie 1–5), `article` (Artikelzuordnung), `exclude` (POS ohne RKSV, Teilstring-Test!), `url-live` (nur für Zertifikatsabruf im Export). Konfig unvollständig → Signatur nicht möglich. AES-Key und Zähler je Kasse in `c_number pos-<POS>`-Satz: `SIGNATURE3` = Hash der letzten Signatur (Kette), `SIGNATURE4` = Umsatzzähler (Cent, 15 Zeichen rechtsbündig), `SIGNATURE5` = AES-Key, `SIGNATURE6` = letzter Monat `YYYYMM`.
- Quelle: models/mod_bill.php:3588-3640.

**F-BIL-431 Signaturerstellung Österreich (Beleg)**
- Ablauf je Rechnung: Datum lokal (Haus-Zeitzone); Plausibilität (Monatsbeleg nur einmal je Monat, Monatsbeleg nötig sobald Monat gewechselt); Kette: `hashPrev` = `SIGNATURE3` oder bei Erstbeleg Hash von (Firm+POS); Zählerstand `NNUMBER`; Umsatzzähler `aesrev` = alter + `AMOUNT*100`; Umsatzzähler wird **AES-256 (CTR)** verschlüsselt (Kassen-ID+Belegnr. als IV); Brutto-Aufteilung in 5 Steuersatz-Slots (`grossAt`: Position aus `ust`-Zeichenkette über Steuersatz; Fallback Kategorie 4); Nachricht: `_<rka>_<Firm+POS>_<Nr>_<Datum T-Format><5 Beträge mit Komma><aes>_<serial>_<hashPrev>`; Signatur per HTTPS-Aufruf `POST <url><user>/Sign/JWS` (JSON `password`, `jws_payload`, 30 s); Ergebnis (JWS) → `s_jhead.SIGNATURE`, Hash der Signatur → `SIGNATURE3`, neuer Zähler → `SIGNATURE4`, Monat → `SIGNATURE6`. QR/OCR-Code (`qrAt`) = Payload (Segment 2) + `_` + Signatur (Segment 3 base64url→base64) – der QR-Text wird für Belegdruck aufbereitet (Aufrufer nicht im Code gefunden → Druckvorlage/Report).
- Monatsbeleg: Datum wird auf letzten Tag des Vormonats 23:59:59 lokal gesetzt (Rückdatierung). Start-/Monats-/Schlussbeleg haben Betrag 0 und werden über `s_jhead.JMATCH` (`start`/`monat`/`schluss`-Kennung, Liste `$this->jmatch`) markiert.
- Fehler → „Signaturerstellung fehlgeschlagen. Bitte Internet-Verbindung prüfen…“, Buchung bricht ab.
- Quelle: models/mod_bill.php:3703-3764, 996-1012; models/mod_chilkat.php:46-165, 238-330.

**F-BIL-432 Storno Österreich**
- Wie 431, aber AES-Feld konstant `U1RP` (= „STO“ base64), Beträge negiert, Umsatzzähler minus Betrag; erfordert gültigen Monatsbeleg. Stornos dürfen nur aus Kassen im gleichen RKSV-Ausschluss-Status wie die Originalkasse erfolgen (Meldung „Belege aus Kasse … dürfen nicht von … aus storniert werden!“). Start-, Monats- und Schlussbelege sind nicht stornierbar.
- Quelle: models/mod_bill.php:3766-3815, 2395-2412, 3642-3700.

**F-BIL-433 Plausibilitäts-Checks Österreich (`austriaChecksAll`)**
- Regeln: Start-/Monats-/Schlussbeleg Betrag 0; Startbeleg nur einmal; Monatsbeleg nur einmal je Monat; ohne Startbeleg kein Verkauf; bei Monatswechsel erst Monatsbeleg; keine formularabhängigen Rechnungsnummern (`FACTURA`-Präfix); AES-Schlüssel muss vorhanden sein. Gilt in Billing, Void, Cashvoid.
- Quelle: models/mod_bill.php:3642-3700, 2446-2456.

**F-BIL-434 RKSV Datenerfassungsprotokoll-Export (`FiscalAt`, DEP-JSON)**
- Zweck: Export aller signierten Belege je Kasse als **DEP** (Datenerfassungsprotokoll) für Prüfer/FinanzOnline.
- Ablauf: Zeitraum auf Monatsgrenzen normalisiert (Default Vormonat); Selektion `s_jhead` mit `SIGNATURE <> ''`, sortiert ORG/FIRM/JPOSNO/JOURNALPNO; je Kasse eine Datei `DEP_<Firm><POS>_<YYYYMM>-<YYYYMM>[incomplete].json` mit Struktur `{"Belege-Gruppe":[{"Signaturzertifikat","Zertifizierungsstellen","Belege-kompakt":[JWS…]}]}`; Gruppenwechsel bei geänderter Zertifikats-Seriennr. (Segment 12 der gespeicherten `MESSAGE`); Zertifikat/CA-Kette wird live per `GET <url-live><user>/Certificate` (Basic-Auth, **SSL-Verify aus**) geholt; unbekannte Seriennr. → leere Zertifikatsfelder + Log. Alle Dateien in `AUSWERTUNG_<ts>.zip`.
- SQL baut Filter per String-Konkatenation (SQL-Injection-Risiko).
- Quelle: lib/fiscal/FiscalAt.php:1-162.

**F-BIL-435 A-Trust-Service-Konsole (`maintain/austria`)**
- Admin-Dialog: Umgebung Test/Live (URL, User, Partner voreingestellt), Aktionen Zertifikat abrufen, ZDA, Passwort ändern, Konto/Account anlegen (JSON-Eingabe), Senden; Button zum Erzeugen eines zufälligen AES-256-Schlüssels (base64). Quelle: controllers/maintain.php:128-170, views/maintain/austria.phtml, models/mod_chilkat.php:335-395.

#### 2.5 Deutschland – Prüferexporte (DSFinV-K, GoBD/GDPdU, Reservierungsprotokoll)

**F-BIL-436 DSFinV-K-Export (`dsfinv_k::start`)**
- Zweck: Digitale Schnittstelle der Finanzverwaltung für Kassensysteme (Taxonomie **2.2**), als ZIP für Betriebsprüfung.
- Filter (aus Report-Maske): Journal von/bis, Journalnr, Journal-Positionsnr, POS von/bis, Rechnungsnr von/bis (Default 0…999999), Rechnungsdatum von/bis (wird als Schichtnummer `JDAYNO` `yyyymmdd00..99` genutzt). Ohne Memory-/Zeitlimit; Ausgabeverzeichnis `public/pub/images/icons/DSFinV-K_<ts>/` + ZIP, Rückgabe Download-Link, Log `logs/dsfinvk.log`.
- Erzeugte Dateien (CSV `;`-getrennt, **Windows-1252**, ohne Kopfzeile, Dezimalkomma, Datum mit `T`): `transactions.csv` (Bonkopf: POS, Abschluss-Datum, Z-Nr, Bon-Nr = `JINVNO - s_eod.JINVNOS + 1`, Bontyp, Name, Storno-Flag (`JSTATE=3`), Start/Ende, Benutzer, Brutto, Kunde, Notiz), `lines.csv` (Bonpositionen), `lines_vat.csv`, `itemamounts.csv`/`subitems.csv` (Preisfindung, Rabatt, Untervorgänge), `transactions_vat.csv` (Summen je USt-Schlüssel), `datapayment.csv`, `transactions_tse.csv`, `references.csv` (Verweise ASSD-Reg./Storno auf Originalbon), `cashpointclosing.csv` (Z-Abschluss, Taxonomie 2.2), `cash_per_currency.csv` (nur EUR), `location.csv`, `cashregister.csv` (Marke ASSD, Modell „ASSD PMS“, Software „ASSD PMS3“, Seriennr. und Version aus `s_eod`), `vat.csv`, `tse.csv` (TSE-ID lfd., Seriennr., Algorithmus, Zertifikat in 2×1000 Zeichen base64), `businesscases.csv`, `payment.csv`, plus `index.xml` (Vorlage `r_jrep9bp-index.xml`) und DTD `gdpdu-01-09-2004.dtd`.
- Geschäftsregeln: nur POS **nicht** in `germany/exclude`; nur Köpfe mit `JSTATE <> ''`; Bontyp „Beleg“ für `TRANSACT` 05, 10, 12, 24, 25, 15 sonst „AVSonstige“ (Name aus `c_code_d(transact)`, Sprache D); Notiz „Nachbuchung Waren“ (12), „Differenz Eröffnung“ (24), „Differenz Abschluss“ (25), „Transfers hausintern“ (15/16); Zahlungen aus `s_journal` mit `JTYPE in (P, M)` und `EAMOUNT<>0`, Zahlart über `c_code(dsfinv_k2, <Konto>)` → sonst `dsfinv_k2/<Artikel>` → Default: Konto == `ACCOUNT_CA` ⇒ `Bar`, sonst `Unbar`; ohne Zahlungssätze Zeile `Keine`; Geschäftsvorfall (`gv_typ`, `gv_name`) aus Mapping `c_code(dsfinv_k1, <Konto|Artikel>)` (CONTROL `typ1,typ2,name`: zwei Typen = positiv/negativ); USt-Schlüssel (DSFinV-K 1–7: 1=19 %, 2=7 %, 5=nicht steuerbar, 6=steuerfrei, 7=nicht ermittelbar) aus **frei konfigurierbarem PHP-Ausdruck**, der aus `dsfinv_k2/vat1..vat3` zusammengesetzt und per `eval` mit `$jtax`, `$jinv_date` ausgewertet wird (setzt `$w`); `keine_ust_zuord` aus `dsfinv_k2`; TSE-Zuordnung: Signatur mit >6 `;` wird zerlegt (Segmente: Typ, Daten, TX-Nr., Signaturzähler, Start, Ende, Signatur, Public Key), TSE-ID = Index des Public Keys in `s_tse` (sortiert nach Seriennr.); ohne TSE-Segment wird der Signaturtext als TSE-Fehler ausgegeben (z. B. Ausfalltext).
- Gastdaten aus `s_guest` (ggf. gemeinsame „shared“-DB, Präfix aus `CConfig::getMySQLShared()`), Land Default `DEU`.
- Quelle: lib/fiscal/dsfinv_k.php:66-1050, models/mysql/mysql_w_dsfinvkmodel.php.

**F-BIL-437 DSFinV-K Variante 2 (`dsfinvk2`) und Tagesreport (`r_jpos01d`)**
- Kopie von `start` mit Fortschrittslog `logs/dsfinvk2.log` (~900 Zeilen Duplikat, ab Z. 2127) für große Datenmengen; `r_jpos01d($ch,$filter)` ist die Tages-/Schichtauswertung (Kassenbericht pro Schicht `JDAYNO`) mit derselben USt-Logik (Z. 1773-2125). Aufruf aus dem Report-Dispatcher über Code-Zuordnung `c_code(jreportp, 01d)` → `r_jpos01d` (siehe Migration `assd20220323_settingsDsfinvk_Gliederung`).
- Quelle: lib/fiscal/dsfinv_k.php:1773-2125, 2127-3309.

**F-BIL-438 GoBD-/GDPdU-Export Buchhaltung (`dsfinv_k::GoBD`)**
- Zweck: Steuerprüfer-Datenträger (Z3) nach GDPdU: Beschreibung `gdpdu-index.xml` (Vorlage `gdpdu-index.xml`, Platzhalter `YYYY.csv`) + DTD `gdpdu-01-08-2002.dtd`.
- Dateien im Ordner `GoBD_<Haus>_<Datum>`: `Firmenstamm.csv` (Bezeichnung, Adresse 1–4, Telefon), `Kontenplan.csv`, `Journal<Jahr>.csv`, `SummenListe<Jahr>.csv`, `Kontenblatt<Jahr>.csv`, `MehrwertsteuerZusammenfassung<Jahr>.csv`, `Reservierungen<Jahr>.csv`, `ReservierungenAenderungen<Jahr>.csv` (Änderungshistorie je Reservierung), `ReservierungenZimmer<Jahr>.csv`. Jahr = Jahr von `JINV_DATE` (sonst Vorjahr); Memory 8 GB; vorhandene Dateien im Ordner werden gelöscht; Bereich bis Tagesende (+86399 s).
- Reservierungsänderungen: Zeilen aus `s_reser.HISTORY` werden mit `ReservationHistoryLineParser` zerlegt (Format: `<Datum> <Zeit> <REGCODE> <ST_CONF> <POSITION> <Anreise> - <Abreise> =<Nächte> <Gäste> <Betten> <User> <Verpflegungsart> <CHECKIO>`; Datum/Zeit im Datumsformat des ändernden Benutzers, daher Strukturerkennung per Regex, 2-stelliges Jahr = 20yy, alte Zeilen mit zusammengeschriebenen Codes über 2. Head-Pattern); nicht lesbare Zeilen werden gezählt und im Log gemeldet.
- Quelle: lib/fiscal/dsfinv_k.php:1097-1770, lib/fiscal/ReservationHistoryLineParser.php:1-127.

**F-BIL-439 Fehlende Dateien für Prüferpaket**
- Hinweis: `lib/fiscal/reports/` enthält nur DTDs; die `index.xml`-Vorlagen (`r_jrep9bp-index.xml`, `gdpdu-index.xml`) fehlen im Repository (vermutlich in `a_reports`/Migration oder nicht mit kopiert) → im Neubau neu erzeugen (DSFinV-K 2.x Beschreibung). Quelle: lib/fiscal/dsfinv_k.php:112-113, 1143.

#### 2.6 Spanien (TicketBAI / Veri*factu über fiskaly SIGN ES) – `SIGCREATE=8`

Kontext: Der Controller `w_fiscales` heißt irreführend „fiscales“ und verwaltet **Spanien**, nicht Deutschland (`w_tsecloud` ist Deutschland). Klasse `FISCALES` (Datei `FiscalEs.php`). Die frühere Eigenentwicklung (`fiscalEsOld.php`, Klasse `FiscalEsBasq`) ist tot.

**F-BIL-440 Rechnungssignatur Spanien (`FISCALES::sign`)**
- Zweck: Jede Rechnung/Bon wird als Rechnung an fiskaly übertragen (fiskaly erzeugt TicketBAI-/Veri*factu-Meldung, Hash-Kette und QR-Daten).
- Ablauf: (1) Belegart-Konfig `c_code(receipt, <receipt>)` CONTROL **Zeichen 27 = `Y`** ⇒ vollständige Rechnung (COMPLETE) möglich, sonst vereinfachte Rechnung (SIMPLIFIED); ohne Gast (Kasse) immer vereinfacht; (2) Kasse: `c_code(spain1, <POS>)` CONTROL `signerId(36),clientId(36)` – beide UUID, sonst „Fiscal system not configured!“; (3) Payload bauen (F-BIL-441); (4) `PUT /clients/{client}/invoices/{uuid}`; (5) Erfolg: `message` = `invoiceId;clientId;data` und `signature` = `tbai;url` (Compliance-Kennung + Verifizierungs-URL des QR); Fehler → `content.message` als Fehlertext, Buchung bricht ab.
- Vollständige Rechnung: Pflichtfelder PLZ, Straße, Ort des Gastes (sonst Meldungen „Postal code must be filled.“ usw.); Steuernummer aus dem Gastfeld, dessen Name in `c_code(spain, taxnumber)` steht; Ländercode aus `NATION2` (2 Zeichen; Codes `E0`…`E1` werden zu `ES`); Spanien: Steuernummer Pflicht, wird über fiskaly `validation/tin` (AEAT mit Name) geprüft („Tax number or legal name is invalid.“); Ausland: Steuernummer (VIES-Prüfung) **oder** Reisepass (Gastfeld laut `c_code(spain, passport)`), Empfängertyp `TAX_NUMBER`/`PASSPORT`; Empfängername = NAME1+NAME2; Adresse `Straße, Ort`.
- Nur Rechnungen mit `JINVNO < 50000000` (≥ 50 Mio. = interne/nicht fiskalische Nummernkreise).
- Quelle: lib/fiscal/FiscalEs.php:327-475, models/mod_bill.php:1105-1125.

**F-BIL-441 Rechnungs-Payload & Nummerierung (`createInvoicePayload`)**
- Nummer = `JINVNO`; Serie/Text: wenn `FACTURA` Pos. 2–3 leer → Serie = POS, Text `POS-<JINVNO 8-stellig>`; sonst formularabhängig: Storno (Betrag<0 oder Betrag 0 mit `JSTATE=3`) nutzt Zeichen 3 von `FACTURA`, normale Rechnung Zeichen 2: Serie `POS-<Kennzeichen>`. 
- Positionen je `s_journal`-Zeile: Text `ARTD1`, Menge, Nettopreis = `EPRICEA/(1+JTAX/100)` auf 8 Stellen, Brutto-Zeilenbetrag `EAMOUNT`, Rabatt = Netto-Einzelpreis minus rabattierter Netto-Einzelpreis (wenn `JDISCOUNT≠0`), Konzept `NATIONAL_OR_SIMPLIFIED` (ES) bzw. `INTERNATIONAL_SERVICE`, System `REGULAR`, Kategorie `VAT` mit Satz `JTAX`; Gesamtbetrag `EAMOUNT` des Kopfes. 
- Quelle: lib/fiscal/FiscalEs.php:~510-560.

**F-BIL-442 Storno Spanien (`FISCALES::void`)**
- Originalbeleg wird komplett mit −1 multipliziert (Kopf: AMOUNT, EAMOUNT, JPAMOUNT1-4, JGROSS1-4, ETAXA1-4; Positionen: AMOUNT, EAMOUNT, EROUND, ETAXA, JQUANTITY, ARRIVALS) und dann als neue (negative) Rechnung über `sign` übermittelt (keine Rechnungs-Rectificativa mit Referenz im Code; Referenz nur über `voidInfo`-Parameter, der ungenutzt bleibt).
- Quelle: lib/fiscal/FiscalEs.php:300-326, models/mod_bill.php:1985-2005.

**F-BIL-443 fiskaly-SIGN-ES-Stammdaten (Maske `w_fiscales`, Level 99)**
- Taxpayer: `createTaxpayer` (Issuer legal_name, tax_number, territory, Adresse municipality/city/street/postal_code/number/country_code), `retrieveTaxpayer`, `setTaxpayerInformation`. Signer: `createSigner` (UUID; Zertifikat-Container pro Kasse; Ergebnis → `spain1.CONTROL[0]`), `listSigners`, `retrieveSigner`, `getCertificate` (PEM mit `|` statt Zeilenumbruch), `disableSigner`. Client: `createClient` (→ `spain1.CONTROL[1]`), `retrieveClient`, `listClients`, `disableClient`. Beide create-Aktionen sind auf lokaler DB (127.0.0.1) nur mit Test-Masterkey erlaubt. `retrieveSoftware`.
- Rechnungs-Werkzeuge: `retrieveInvoice` (Daten-JSON dekodiert), `remedyInvoice` (Korrektur: Typ REMEDY, übernimmt Positionen/Empfänger, erzeugt neue UUID), `enrichmentInvoice` (Empfänger nachträglich ergänzen, Typ ENRICHMENT, Nummer = Zeitstempel `YmdHis`), `cancelInvoice` (state CANCELLED).
- Exporte: `exportSeries` (Serie), `exportTimeRange` (von/bis; Ende 00:00 wird auf 23:59:59 gesetzt), `exportClient`, `receiveExportStatus`, `downloadExport` (speichert ZIP unter `public/pub/images/icons/`, liefert Link).
- Organisation/API-Key/Benutzer: identisch zur DE-Cloud (F-BIL-420) über `TseCloud` (Dashboard-API), inkl. Voreinbefüllung aus `s_firm`, Land `ESP`, Org-Daten in `c_code(spain, cloud)` CONTROL `url,id,key,secret,orgId`.
- Kassenauswahl: Combobox `spain1`, `selectCashbox` liefert CONTROL.
- Quelle: controllers/w_fiscales.php:1-796, lib/fiscal/FiscalEs.php:1-300, 560-846.

**F-BIL-444 Steuernummernprüfung (`validateTin`)**
- fiskaly `POST validation/tin`: Spanien Typ AEAT (Steuernummer+Name, Name Pflicht), sonst Typ VIES (Land + Nummer); Ergebnis `VALID` ⇒ true. Quelle: lib/fiscal/FiscalEs.php:258-298.

**F-BIL-445 Tote Spanien-Prototypen (`fiscalEsOld.php`, `FiscalEs.php.old/.old2`)**
- Direkter TicketBAI-Versand für die Foralgebiete Bizkaia/Araba/Gipuzkoa: eigene XML-Erzeugung (`T:TicketBai` v1.2, Hash-Kette über Vorgänger-Rechnung `JINVNO-1`), XAdES-Signatur mit Firmenzertifikat (.p12-Dateien in `lib/fiscal/cert`, Chilkat), Region/URLs aus `c_code(tbai, use_region|<region>_i|<region>_v)` (Test-Endpunkte), QR-URL. Nie aufgerufen; Platzhalter-NIF und Testadresse im Code. Im Neubau nicht übernehmen (fiskaly-Weg beibehalten oder API-Anbieter wählen). Quelle: lib/fiscal/fiscalEsOld.php:1-600.

#### 2.7 Tschechien (EET) – `SIGCREATE=3`

**F-BIL-450 EET 1.0 Registrierung (aktiv verdrahtet: `FiscalCz::sign`)**
- Zweck: Elektronische Registrierung von Barumsätzen beim Finanzamt in Echtzeit; Rückgabe der FIK (Fiskalischer Identifikationscode) bzw. BKP als Beleg-Signatur.
- Registriert werden nur **Kontaktzahlungen**: Zahlarten, deren Artikelkonto weder `ACCOUNT_P` (Anzahlung/Prepayment) noch `ACCOUNT_C` (City-Ledger) ist; ohne solche Zahlung wird nichts gesendet. Teilzahlungsfaktor `ratio2 = Σ(Kontaktzahlungen)/AMOUNT` (bei AMOUNT=0 → 1), Umrechnungsfaktor in CZK `ratio = EAMOUNT/AMOUNT`; Umsatz `celk_trzba = round(EAMOUNT*ratio2, 2)`. Buchungswährung muss CZK sein („Accounting Currency Must Be CZK!“).
- Ablauf: Konfig aus `c_code(czech, url|cert|credentials|vat)` und/oder `c_number pos-<POS>` (`SIGNATURE5` = Zertifikatsname,Aussteller; `SIGNATURE6` = DIČ, Betriebsstätte, Regime, DIČ Beauftragender); `url` CONTROL = URL, SOAPAction, Finanzamt-Name, SSL-Aussteller (SSL-Prüfung ist **auskommentiert**); Zertifikat (PKCS#12) in `c_code.IMAGE`. Verkaufsnachricht (`salemessage_cz`: Attribute `rezim`, `dat_odesl` (Europe/Berlin!), `prvni_zaslani=true`, `uuid_zpravy` (UUID v4), `celk_trzba`, `zakl_dan1..3`, `dan1..3`, `zakl_nepodl_dph` (steuerfrei), `dic_popl`, `dic_poverujiciho`, `id_provoz`, `id_pokl`=POS, `porad_cis`=Belegzähler `c_number.NNUMBER`, `dat_trzby`=Rechnungsdatum, optionale Felder cest_sluz, pouzit_zboz1..3, urceno_cerp_zuct, cerp_zuct); PKP = RSA-SHA256-Signatur über `DIČ|Betriebsstätte|Kasse|Belegnr|Datum|Betrag`, BKP = SHA-1-Hash des PKP; SOAP-Envelope, WS-Security-Signatur; HTTP-POST (Chilkat, 30 s); `parse_cz` liest FIK aus `Potvrzeni`; Ergebnis FIK → `SIGNATURE`, Nachricht + Quelldaten + BKP → `MESSAGE`.
- MwSt-Aufteilung `vat_cz`: je der 4 Brutto-/Steuersatz-Zeilen `net = round(JGROSS*ratio*ratio2/(1+JTAX/100), 2)`; Steuerschlüssel-Zuordnung über `c_code(czech, vat)` (Zeichen vor `:<Satz>` = Slot 1–4, Default 2 = erster ermäßigter Satz); Rundungsdifferenz wird dem Slot 1 (bzw. 2, wenn Slot 1 steuerfrei) angelastet, sodass Summe = Gesamtbetrag.
- Fehler (kein FIK): Buchung scheitert („EET – Electronic Sale Registration Failed. Please try again later…“) – **kein Offline-/Wiederholmodus** in V1.
- Quelle: lib/fiscal/FiscalCz.php:15-912, models/mod_bill.php:1043-1060.

**F-BIL-451 EET Storno (`FiscalCz::void`)**
- Storno wird als neue Registrierung mit negiertem Betrag (Kontaktzahlungsanteil des Originals) und aktuellem Zeitpunkt gemeldet; gleiche Fehlerbehandlung. Quelle: lib/fiscal/FiscalCz.php:736-892, models/mod_bill.php:1923-1940.

**F-BIL-452 EET 2.0 (Gesetz 180/2026, Schnittstelle 4.1) – `FiscalCz2` (neu, nicht verdrahtet)**
- Zweck: Nachfolger mit direkter Anbindung an den EET-Dienst, WS-Security (Body signiert: exklusive C14N, SHA-256, RSA-SHA256, Zertifikat als BinarySecurityToken), Antwort `Potvrzeni` mit **POK** (Muster UUID-v4 + 2 Hex) bzw. `Chyba` (negativer Code = temporär) / SOAP-Fault; Bestätigung muss zur UUID passen und (außer Testmodus) signiert sein.
- Ergebnisklassen: bestätigt (Signatur = POK); **nicht erreichbar/temporär** (Signatur = `*open`, Buchung gelingt, Wiederversand innerhalb 48 h mit identischen Daten aus `s_jhead.MESSAGE` JSON); abgelehnt (Buchung scheitert, Grund als Meldung).
- Datenmaske-Prüfungen (Kapitel 3.3.3): EIC `^CZ[0-9]{8,10}$`, Einheit 1–9 Ziffern, Kasse (`id_pokl`) und Belegnr (`porad_cis`) je 20/25 Zeichen Zeichenvorrat, max. Betrag 99 999 999,99; nur Kontaktzahlungsanteil; Storno = neue Nachricht mit negativem Betrag und aktuellem Zeitpunkt ohne Bezug zum Original.
- Konfiguration `c_code(czech, url|cert|credentials)` (Zertifikat als Data-URL in `IMAGE`, `credentials` = EIC, id_jednotky, (unused), EIC Beauftragender; `c_number.SIGNATURE6` überschreibt).
- Quelle: lib/fiscal/FiscalCz2.php:1-649, lib/fiscal/EetHttpClient.php; Tests tests/lib/fiscal/fiscalcz2/*.

**F-BIL-453 Nächtlicher Wiederversand offener EET-Meldungen (`FiscalCz2Resender`, Cron)**
- `CronMiscController::resendOpenEetSalesAction` (Aufruf vom externen Scheduler des Kunden, ohne Parameter): für alle Häuser mit `SIGCREATE=3` Rechnungen der letzten 7 Tage (`DAYS_BACK`) mit `SIGNATURE='*open'` erneut senden; bestätigt → POK als `SIGNATURE`; sonst Warnung im Log; Report nach `logs/eet-resend.log`. SQL baut Bedingung per String mit `addslashes`.
- Quelle: lib/fiscal/FiscalCz2Resender.php:1-88, controllers/CronMiscController.php:1591-1610.

#### 2.8 Italien (Fiskaldrucker Epson FPmate) – `SIGCREATE=4`

**F-BIL-460 Fiskalbon über Netzwerk-Fiskaldrucker (`FiscalIt::sign`)**
- Zweck: Jede Rechnung ohne Factura (`FACTURA` leer, `JINVNO < 50000000`) wird als Fiskalbon auf einem Epson-Fiskaldrucker (HTTP-XML `http://<IP>/cgi-bin/fpmate.cgi`) gedruckt; Rechnung mit Factura (Rechnungsform) geht nicht über den Drucker.
- Konfig: `c_code(italy, <POS>)` CONTROL `Drucker-IP, Z-Report-Flag (N = kein automatischer Z-Bericht)`; MwSt: `c_code(italy, iva<Satz*100 4-stellig><Konto-J>)` (zuerst mit Artikelkonto, dann nur Satz), CONTROL Zeichen 1–2 = Abteilung/`department`; Zahlart je Zahlungsartikel aus `s_article.ARGR3` = `paymentType-index`.
- Ablauf: Positionen → `printRecItem` (Betrag ≥ 0) / `printRecRefund` (negativ) mit Datum-Präfix (`JBEN_DATE`), Menge, Stückpreis `round(|AMOUNT/QTY|,2)`, Department, `justification=1`; Zahlungen → `printRecTotal` (nur positive bei Rechnung, nur negative bei Gutschrift; bei Betrag 0 und Zahlung 0 ein Null-Total); Wrapper `printerFiscalReceipt/beginFiscalReceipt…endFiscalReceipt`. Antwort `response success="true"` ⇒ OK; `DOCNUM` = Drucker-Seriennr. (`<assdserial>`, vom Drucker-Proxy angehängt), `SUPPLI` = Z-Bericht-Nr. (4) + Fiskalbon-Nr. (4) rechtsbündig mit Leerzeichen, `MESSAGE` = Fiskalzeilen aus Antwort, `SIGNATURE` = komplette XML-Antwort. Fehler: „Fiscal printer failed (no response/error response)“, Fehlfälle in `logs/fiscal-failed.txt`.
- Quelle: lib/fiscal/FiscalIt.php:10-260, models/mod_bill.php:1062-1080.

**F-BIL-461 Italien Rückgabe (Refund) und Storno (`sign` bei negativem Betrag, `void`)**
- Refund (AMOUNT<0): benötigt Verweis auf Originalbeleg (`voidInfo` mit POS + Rechnungsnr; Original muss Fiskalbon mit DOCNUM+SUPPLI sein, oder Altbeleg bis Jahr 2025 mit `TRANSACT <= 10` (dann Ersatzwerte `99999999`)); Drucker erhält `printRecMessage messageType=4` mit `REFUND <Z-Nr> <Bon-Nr> <ddmmyyyy> <Seriennr>`; positive Positionen auf Gutschrift sind verboten (Prüfung in `mod_bill`/`italyChecksAll`). 
- Storno (`void`): nur positive Fiskalbons (Gutschriften nicht stornierbar: „Italy: only positive fiscal receipts can be voided!“); Drucker erhält `VOID <Z-Nr> <Bon-Nr> <Datum> <Seriennr>`; DOCNUM/SUPPLI des Stornos zurück. (Bug: `' ' . STR_PAD_LEFT` statt Parameter, SUPPLI nicht korrekt aufgefüllt.)
- Quelle: lib/fiscal/FiscalIt.php:261-316, models/mod_bill.php:403-440, 3695-3700.

**F-BIL-462 Fiskaldrucker-Hilfen: Erreichbarkeit, Z-Bericht, Seriennummer**
- `isAlive` (vor Kartenzahlung, TCP-Probe), `fiscal_it` (HTTP-Basic-Auth, 30/60 s; fragt zusätzlich Drucker-Direct-IO-Befehle 3217/1138 für Seriennr. ab und hängt `<assdserial>` an die Antwort), Z-Bericht beim Schichtende (`<printZReport/>`, wenn `italy/<POS>` CONTROL Feld 2 ≠ `N`). Quelle: lib/fiscal/FiscalIt.php:317-420, controllers/s_eod.php:935-946.

#### 2.9 Polen (Fiskaldrucker / efsta EFR-Proxy) – `SIGCREATE=5`

**F-BIL-470 Fiskalbon Polen (`FiscalPl::sign`)**
- Konfig: `c_code(poland, <POS>)` CONTROL `EFR-URL, Z-Report-Flag`; MwSt-Gruppe: `c_code(poland, vat<Satz*100><VAT-Code>)` (dann nur Satz), letzte Stelle CONTROL = `TaxG`; fehlende Zuordnung → Fehlermeldung aus Check `vatpl`. Zahlart je Zahlungsartikel `ARGR3` = `PayG` (nur positive Zahlungen, nur wenn ARGR3 gesetzt).
- Format (efsta ESR): `<Tra><ESR TL=<Haus> TT=<POS> TN=<POS/Rechnungsnr>><PosA><Pos Amt PN Qty Pri Dsc TaxG/>…</PosA><PayA><Pay Amt PayG/></PayA></ESR></Tra>`; Rechnungsvariante (`FACTURA` gesetzt): `DT="Invoice" DN=<POS/Kennz/Nr>` + `<Ctm Nam Adr Zip City Ctry TaxId>` (TaxId = `DOCNUM`); Rückgabe (`AMOUNT<0`): `NF="Return"`, negative Preise, keine Zahlungen. Wichtig: Polen erlaubt **keine** 0-Beträge und gemischte Vorzeichen (alle Positionen gleiches Vorzeichen). 
- Erfolg: `Result RC="OK"`; `MESSAGE` = `<Fis …/>`-Element (Fiskalkennungen), `SUPPLI` = `ZI` (Z-Nr.) + `FN` (Bon-Nr.) je 4 Zeichen; `DOCNUM` = Kunden-Steuernr. (`MATCH2`) bei Rechnung.
- Quelle: lib/fiscal/FiscalPl.php:10-150, models/mod_bill.php:1081-1100.

**F-BIL-471 Storno/Rückgabe Polen, Z-Bericht, isAlive**
- `void`: erzeugt Gegenbuchung mit positiven Beträgen aus negiertem Original; Z-Bericht beim Schichtende `<Tra><ESR … NFS="Z"/></Tra>` wenn Flag ≠ `N`; `isAlive` fragt `…/peri/print/state` (URL aus `register` ersetzt) mit 5 s Timeout, `ErrorCode` im Body = nicht verfügbar. HTTP-Basic-Auth aktiviert, 30 s. Quelle: lib/fiscal/FiscalPl.php:151-315, controllers/s_eod.php:949-960.

#### 2.10 Ungarn (Online-Rechnung über szamlazz.hu-Agent, NAV-Meldung durch Dienstleister) – `SIGCREATE=7`

**F-BIL-480 Rechnung ausstellen (`FiscalHu::huInvoice('invoice')`)**
- Zweck: Rechnungen werden beim Rechnungsdienst „szamlazz.hu“ (Agent-API) erzeugt, der sie an NAV Online-Rechnung meldet; als Beleg-Referenz kommt die Rechnungsnummer (→ `s_jhead.MESSAGE`) und die Kundenportal-URL (→ `SIGNATURE`).
- Voraussetzungen/Konfig `c_code(hungarynav, …)`: `exclude` (POS ohne Meldung → still Erfolg), `apikey`, `einvoice` (e-Rechnung ja/nein), `paytype`, `prefix` (Rechnungsnummern-Präfix, `*pos` wird durch POS ersetzt), `unit` (Mengeneinheit), `tax-hu`/`tax-other` (PHP-Ausdruck, der per `eval` das Steuer-/Kundenfeld liefert – Inland vs. Ausland nach `nation1=='H'`), `taxloc`, `taxeu-hu`/`taxeu-other` (EU-Steuernr., ebenfalls `eval`), `vat-<VAT-Code>` (USt-Schlüssel je Zeile, sonst `JTAX`), `payexclude` (Zahlarten, die nicht als bezahlt gemeldet werden). Fehlende Einträge → Fehlermeldung „… not configured (hungarynav)“.
- Regeln: nur `JINVNO < 50000000`; Fälligkeit = `creditdue` der Reservierung falls Zahlart 4 > 0 (Kredit) und `creditdue >= Rechnungsdatum`, sonst +14 Tage, sonst Rechnungsdatum; Währung HUF oder EUR/EURO (MNB-Kurs aus `c_code(exchange, EURO HUF|EUR HUF)`, nur wenn `USER='*MNB'` (automatisch aktualisiert), sonst Fehler „Exchange rate of MNB required by automatic updates.“), andere Währungen verboten; Zeilenberechnung brutto = round(AMOUNT, 0 bei HUF / 2 sonst), Steuer = brutto/(100+JTAX)*JTAX (gerundet wie brutto), netto = brutto − Steuer, Netto-Stückpreis = round(netto/Menge, 2); Zeilentext `<Datum> <ARTD1>`; Kundendaten aus Gast (Rechnungsgast `s_guest_i` vorrangig). Kundenspezifisch hart codiert: Org `MHP` (Hostel-Kunde) mit eigener Zahlart-Übersetzung (CASH/CCard/Bank → ungarische Begriffe) und Dokumenttyp-Logik Anzahlung (`deposit`)/Schlussrechnung (`final`) über Artikel 5000 und abweichendes Erfüllungsdatum.
- Danach `xmlszamlakifiz`: Zahlungen (Zahlarten 1–4 ohne `payexclude`) werden als „kifizetve“ (bezahlt) an die Rechnung gemeldet, damit der offene Saldo stimmt.
- Quelle: lib/fiscal/FiscalHu.php:6-560, models/mod_bill.php:1025-1042.

**F-BIL-481 Storno-Rechnung Ungarn (`huInvoice('void')`)**
- Nur wenn Original `MESSAGE` (Rechnungsnr.) hat: `xmlszamlast` (Storno-Rechnung zur Nummer), Antwort Header `szlahu_vevoifiokurl`. Quelle: lib/fiscal/FiscalHu.php:~330-440, models/mod_bill.php:1905-1922.

#### 2.11 Belgien (Registrierkasse/FDM „Zwarte Doos“ via efsta ESR) – nicht produktiv verdrahtet

**F-BIL-490 `FiscalBe` (Entwurf)**
- Wie Polen über ESR-XML (`<Tra><ESR TL TT TN TaxId OprSSN>` plus `Cat`/`CatN` je Position), Konfig `c_code(belgium, <POS>)` CONTROL `URL, USt-Nr (BE-Präfix normalisiert), Bediener-SSN`; USt-Zuordnung `belgium/vat<Satz><VAT>` CONTROL `TaxG,Cat,CatN` (Test: 21 %=A, 12 %=B, 6 %=C, 0 %=D); `clockIn`/`clockOut` (NFS=LOGIN/LOGOUT: Bediener an-/abmelden, Belgien verlangt Operator-Registrierung), `isAlive`. Nur über Testaktionen (`an_helper/testFiscalBe*`) aufrufbar, **keine Hooks in `mod_bill`, `s_eod`**. Eine alternative GraphQL-Variante für das FDM (HMAC-SHA1-Auth, Endpunkt `sdk.zwartedoos.be`) liegt als `FiscalBe.php.GraphQl` ungenutzt.
- Quelle: lib/fiscal/FiscalBE.php:1-394, lib/fiscal/FiscalBe.php.GraphQl, controllers/an_helper.php:2360-2530.

#### 2.12 Querschnitt

**F-BIL-495 Fiskal-Dispatch nach `s_firm.SIGCREATE` (je Haus genau ein Verfahren)**
- Werte: ` `=keins, `2`=AT, `3`=CZ, `4`=IT, `5`=PL, `6`=DE, `7`=HU, `8`=ES; Hooks: Billing (`completeInvoice`), Storno (Rechnung/Reservierung/Journal), Vorab-Alive-Check bei Kartenzahlung (nur DE, IT, PL), Schichtende/Eröffnung (DE, IT/PL Z-Bericht), Transfers (DE). Nicht fiskalische Nummernkreise: `JINVNO >= 50000000` (interne Kasse/`INVNO_ST=Y`) umgehen IT/PL/HU/ES-Meldung; **DE verbietet** `INVNO_ST=Y`.
- Zusatz: Belegnummern bei DE nach Tag getrennt (`SPLITPER` wird bei `SIGCREATE=6` wie `Y` behandelt: Nummernkreis je Tag).
- Quelle: models/mod_bill.php (Zeilen siehe oben), models/mod_f_rb.php:4609-4720, controllers/s_eod.php, controllers/s_move.php.

**F-BIL-496 Fiskal-Daten am Beleg / Belegausgabe**
- Je Beleg werden `SIGNATURE` (DE: TSE-String/QR-Daten, AT: JWS, CZ: FIK/POK, IT/PL: Drucker-Antwort, HU: Kunden-URL, ES: `tbai;url`), `MESSAGE` (AT: Signaturnachricht; CZ: Verkaufsdaten + BKP/JSON; IT/PL: Fiskalzeilen; HU: Rechnungsnr.; ES: `invoiceId;clientId;data`), `DOCNUM` (IT: Drucker-Seriennr.; PL/HU: Kunden-Steuernr.), `SUPPLI` (IT/PL: Z-Nr.+Bon-Nr.) gespeichert; Ausdruck/QR-Code erfolgt in den Rechnungs-/Bon-Vorlagen (Report-Engine, in DB/Migrationen, nicht im PHP). Aufgabe Neubau: QR-/Belegtexte je Land als Template-Bausteine. Quelle: models/mod_reservation.php:5103-5110, models/repositories/JournalEntryRepository.php:78-195.

### 3. Daten

- **c_code (Konfiguration, FIELD → CODE → CONTROL kommagetrennt, positionsabhängig!)**: `germany/exclude` (POS ohne TSE), `germany/exclude2` (Journal-Maske: „OK“-Anzeige für ausgeschlossene POS), `germany/mwstgrenze` (14), `germany/cloud` (`url,apiKey,apiSecret,orgId`), `germany/pin` (verschlüsselter Admin-PIN), `germany1/<POS>` (Hardware: `clientId/Seriennr,IP,Port,SSL,deviceId,vendortype`; Cloud: `Seriennr,tseId,clientId`), `germany1/e_<POS>` (Archiv-Kopie), `fiskaly/adminPUK` (ungenutzt), `dsfinv_k1/<Konto|Artikel>` (Geschäftsvorfall-Mapping), `dsfinv_k2/<Konto|Artikel>` (Zahlart-Mapping) + `vat1..3` (PHP-Code!) + `keine_ust_zuord`, `austria/{credentials,url,url-live,aeskey,ust,article,exclude}`, `czech/{url,cert,credentials,vat}`, `italy/<POS>` und `italy/iva…`, `poland/<POS>` und `poland/vat…`, `hungarynav/*`, `belgium/<POS>|vat…`, `spain/{cloud,taxnumber,passport}`, `spain1/<POS>` (`signerId,clientId`), `receipt/<code>` (Zeichen 27 = vollständige Rechnung ES), `tbai/*` (tot).
- **c_number**: `pos-<POS>` (ANUMBER = Schichtdatum+Nr+Status; NNUMBER = Belegzähler; AT: SIGNATURE3–6; CZ: SIGNATURE5/6), `tse-<pos klein>` (ANUMBER = Datum der letzten TSE-Sicherung), `journalno`, `gledger`.
- **c_genera** (globale Settings, `readGeneraField`): `tsecloud` (Y = fiskaly-Cloud statt Hardware, wird auch über `CSettings::readSetting` gelesen), `tsehosts`, `tseausfall`, `tseexport` (Export-Pfad), `aopenpos`, `version`, `currency`.
- **s_firm**: `SIGCREATE` (char 1, Länderschalter), `INVNO_ST` (abw. Nummerierung), `ACCOUNT_CA` (Bar-Konto), `ACCOUNT_P`, `ACCOUNT_C` (Prepayment/City-Ledger), `TIMEZONE`, `ORGC/FIRMC` (Gästestamm-Referenz), Adress-/Steuerfelder.
- **s_tse**: SERIAL (char 68, PK, HEX-Seriennr.), SIGALG, TFORMAT (`unixTime`), ENC (`UTF-8`), PUBLICKEY, CERT (mediumtext), PUK (char 30, AES-verschlüsselt), CLOUDTSSID (char 36), USER, CDATE, WDATE. Keine ORG/FIRM-Spalte → TSE-Tabelle ist je Datenbank/Mandant, DSFinV-K liest alle TSE.
- **s_tsebackup**: PK (ORG, FIRM, JPOSNO, DATEFROM), TSEDATA longblob (zlib(base64(TAR))), DATETO, USER, WDATE.
- **s_jhead**: `SIGNATURE` mediumtext, `MESSAGE` mediumtext, `DOCNUM` char 20, `SUPPLI` char 8, `FACTURA` char 3 (Zeichen 1 = Form-Kennz., 2 = Rechnung, 3 = Storno), `JMATCH` char 9 (AT: start/monat/schluss), `JSTATE` (3 = storniert), `TRANSACT` (05/10/12/15/16/24/25/40 …), `JGROSS1..4`/`JTAX1..4`/`ETAXA1..4`, `JPTYPE1..4`/`JPAMOUNT1..4`, `JINVNO` (≥ 50 000 000 = nicht fiskalisch), `JDAYNO` (Schicht), `JPOSNO`.
- **s_eod**: PK (JOURNAL, JPOSNO, ZNUM); JINVNOS/JINVNOE (erste/letzte Bonnr der Schicht), PAYALL, PAYCASH, STNR, USTID, L_NAME/L_*USTID (Ort), POS_SERIAL (= `germany1.CONTROL[0]`), POS_VERSION (PMS-Version).
- Auffälligkeiten: (1) Konfiguration als CSV in einer Spalte, Positionssemantik nur im Code; (2) `germany1` hat je nach Modus **zwei Bedeutungen** der Felder 2/3 (IP/Port vs. TSE-/Client-UUID); (3) `germany` gilt auch in `w_fiscales` (ES) im Code teils mit `germany`-Key statt `spain` (Löschfunktionen) – Verwechslung; (4) `SUPPLI` char 8 nimmt zwei 4-stellige Zähler auf; (5) Bar/Unbar im DE-Beleg nur über Kontoabgleich `ACCOUNT_CA`; (6) Tabellenname `s_tsebackup` vs. Modellname `s_tse_backup` im Code (Migration `w_tsebackup`).

### 4. Schnittstellen / Jobs

| Schnittstelle | Richtung | Protokoll/Format | Auslöser |
|---|---|---|---|
| Hardware-TSE (Epson/Swissbit TSE1) | PMS → TSE-Gerät im LAN | TCP, XML-Hülle + JSON (`function`/`input`), Chilkat | Beleg, Eröffnung, Schublade, Transfer, Backup |
| fiskaly KassenSichV-Middleware v2 + Dashboard-API v0 | PMS → Cloud | HTTPS/JSON, Bearer aus API-Key/Secret | Beleg (signRaw), Verwaltungsmaske, Montags-Cleanup |
| fiskaly SIGN ES (TicketBAI/Veri*factu) | PMS → Cloud | HTTPS/JSON, Rechnungen, Taxpayer/Signer/Client, Exporte (ZIP/XML) | Rechnung/Storno ES, Maske `w_fiscales` |
| A-Trust RKSV-Sign (Österreich) | PMS → Cloud-HSM | HTTPS/JSON `Sign/JWS`, `Certificate`, ZDA | Beleg/Storno AT, Export DEP, Konsole `maintain/austria` |
| EET 1.0 (CZ Finanzverwaltung) | PMS → FS | SOAP + WS-Sec | Beleg/Storno CZ |
| EET 2.0 | PMS → FS | SOAP + WS-Sec (PKCS#12), POK | (nicht verdrahtet) + Cron `resendOpenEetSales` |
| Epson FPmate (IT) | PMS → Drucker | HTTP-XML `printerFiscalReceipt/Report` | Beleg/Storno/Z IT |
| efsta EFR (PL/BE) | PMS → Proxy | HTTP-XML `Tra/ESR` | Beleg/Storno/Z PL |
| szamlazz.hu Agent (HU) | PMS → Dienst | HTTPS-XML (`xmlszamla`, `xmlszamlast`, `xmlszamlakifiz`) | Rechnung/Storno/Zahlung HU |
| NAV/MNB-Kurse (HU) | indirekt | Kurse in `c_code(exchange)` durch Update-Job (`USER=*MNB`) | – |
| DSFinV-K 2.2 | Export (ZIP, CSV Win-1252, `index.xml`+DTD) | Report-Maske / Dispatcher | manuell durch Prüfer-Anforderung |
| GoBD/GDPdU (Z3) | Export (ZIP, CSV, `gdpdu-index.xml`) | Report-Maske | manuell |
| RKSV-DEP-Export (AT) | Export JSON/ZIP | Report-Maske | manuell / monatlich |
| TSE-TAR-Export | Export TAR/ZIP | `w_tse`/`w_tsecloud`, Tagesbackup | täglich (Hardware), manuell |

Jobs: (1) **Tagesbackup Hardware-TSE** – kein Cron, wird beim Schichtbeginn/Abschluss durch den Client angestoßen (`tsebackup:true`); (2) **Cloud-Offene-Transaktionen schließen** – ebenfalls aus dem Client, nur montags; (3) **EET-2.0-Resender** – externer nächtlicher Scheduler ruft `CronMisc/resendOpenEetSales`; (4) **Layout-Hinweis TSE-Ausfall**.

### 5. Schwächen / Fehler im Altsystem

Sicherheit (kritisch)
1. **Geheimnisse im Quelltext:** fiskaly-Live-Master-API-Key/-Secret (doppelt in `TseCloud` und `FiscalEs`, auskommentiert zusätzlich Test-Keys), feste ASSD-Mandanten-Org-ID, feste Admin-PINs, PUK und Host-Geheimnis der Hardware-TSE (mehrfach im Code), feste AES-Schlüssel/IV für Admin-PIN/PUK in `w_tsecloud`/`w_fiscales`, ein privater RSA-Schlüssel (`signSha1`, ungenutzt?), Zertifikatsdateien (.p12) samt PIN-Textdateien im Repo (`lib/fiscal/cert`). → Alles rotieren, in Secret-Store/Vault, Verschlüsselung mit Zufalls-IV (AES-GCM), keine Klartext-Keys in `c_code`.
2. **Mandantentrennung/Rechte:** `w_fiscales` Level 99, `w_tse`/`w_tsecloud` nur Level 20; Aktionen nehmen Org/Firm aus POST (z. B. `ExportBackupToFile`); Cloud-Master-Token als Fallback, wenn Haus keinen eigenen Key hat (alle Häuser könnten über ASSD-Master laufen).
3. **SQL-Injection:** `createAdminPinAction` (`tseId` konkateniert), FiscalAt `getRows`, DSFinV-K-Abfragen mit Filterwerten, Resender (nur `addslashes`).
4. **`eval`** von Konfigurationswerten (`dsfinv_k2/vat1..3`, `hungarynav/tax-*`, `taxloc`, `taxeu-*`) – Remote-Code-Execution bei kompromittierten Settings.
5. **TLS:** FiscalAt `CURLOPT_SSL_VERIFYPEER=false`; EET-1.0 SSL-Server-Prüfung auskommentiert.
6. Geschenk-URLs/Dateien: Exporte (TAR, ZIP, GoBD) landen in `public/pub/images/icons/` **öffentlich erreichbar** ohne Auth; Dateinamen vorhersagbar (Zeitstempel).

Fachliche Fehler/Lücken
7. **Fail-open bei Cloud-TSE-Ausfall** (`sign` liefert true + Text) → Belege ohne Signatur, später nicht stornierbar; E-Mail-Alarm nur zweimal (Dateigröße 1000/10000 Byte), nicht pro Ausfall. KassenSichV verlangt Dokumentation des Ausfalls (Meldung an Finanzamt) – kein Ausfallprotokoll.
8. `strpos($g_tsehosts, $_SERVER['HTTP_HOST'] === false)` (Klammerfehler) – Ausführungsrechner-Check wirkungslos.
9. `FISCAL::export`: `clientid` aus Feld 5 statt 0; `storeTseInfo` ohne Rückgabewert; `dsfinv_k` Geschäftsvorfall-Mapping mit invertierter Bedingung (`if ($dsfinv_k1) { zweiter Lookup }`) und falschem Feld `w_gvname`.
10. DE-Steuerzuordnung: `mwstgrenze=14` fasst 7/5,5/5 % zusammen; Slots 10,7 % und 5,5 % (Durchschnittssatz) und das **Corona-Jahr 2020 (16/5 %)** werden nicht behandelt; keine Prüfung Σ Brutto = Σ Zahlung (z. B. Rundung); Trinkgeld/Gutscheine (Einzweck/Mehrzweck) nicht unterschieden; Bar/Unbar nur per Konto; Fremdwährung ignoriert.
11. Kein Belegausgabepflicht-/Befreiungs-Handling (Papier/elektronisch), keine Meldung der TSE/Kassen an das Finanzamt (§146a AO Meldepflicht seit 2025: Mitteilung ELSTER), keine Kassen-Seriennr.-Verwaltung außerhalb `germany1.CONTROL[0]`.
12. Cloud-Export: URL-Parameter werden falsch verkettet (`?…?start…`), `listActiveTssTransactions` doppelt (Query + Body); `getTarFile` prüft Erfolg über Präfix `info`; Admin-PIN eine je Haus für alle TSE.
13. Hardware-TSE: Session pro Aufruf (open/login/start/finish/logout) → Latenz 5 s+ je Beleg, Race Conditions bei Parallelbelegen; Ablauf in großen Copy-Paste-Blöcken (~1600 Zeilen) mit identischen Muster; Fehlertexte nur deutsch; PIN `37566`-artige feste Werte machen Neubeschaffung/Wechsel unmöglich ohne Codeänderung.
14. Cloud-TSE-Montagslogik (Kommentar „erster Tag des Monats“, Code `w==1` = Montag); wird nur ausgelöst, wenn Kasse die Abschlussmaske nutzt.
15. AT: Zählerlogik Brutto-in-Cent als `intval(AMOUNT*100)` (Gleitkommafehler), Umsatzzähler/Hash-Kette nur in `c_number` (Race: parallele Belege), `exclude` per Teilstring (`strpos`) – POS `1` matcht `10`; AES-Key liegt in `c_code` im Klartext; Test-Credentials/URLs im View hart codiert.
16. ES: Storno ohne Referenz auf Originalrechnung (keine Rectificativa), `FiscalEs.php.old/.old2`, `fiscalEsOld` tot; Org-ID-Handling in `w_fiscales` benutzt `germany`-Keys bei Delete (Bug), DB-Host-Schutz `127.0.0.1` nur gegen Testsysteme.
17. CZ: EET 1.0 mit **Zeitzone Europe/Berlin** statt Prag; kein Offline-Modus; EET 2.0 fertig aber nicht verdrahtet; `FiscalCz`/`FiscalCz2` doppelt.
18. IT/PL/BE: Drucker-IP/Authentifizierung nur HTTP; `SUPPLI`-Bug; Z-Berichte nur bei Schichtende „end“; keine Offline-Pufferung; Duplikat der Positionslogik.
19. HU: kundenspezifischer Code (`org == 'MHP'`) im Kern; `eval`; Zahlungsmeldung ohne Fehlerbehandlung; Wechselkurs nur MNB-Auto.
20. Ungepflegte Altlasten: `.old/.old2`-Controller/Views, `lib/fiscal/test.php` (kein Fiskalbezug), `dskfinAction`, `testExportAction`/`signAction` mit Platzhalterdaten in Produktionscontroller, `FiscalBe.php.GraphQl`.
21. Keine automatisierte Überwachung (Healthcheck) von TSE-Verfügbarkeit, Zertifikatsablauf (TSE-Zertifikat 5 J., Cloud-Zertifikat), TSE-Speicherstand; keine Prüfung des Sicherungsstatus über mehrere Tage (Backup lückenhaft möglich).

### 6. Empfehlung Neubau (DE zuerst, Rest v2+)

Zuschnitt (Laravel 13):
- **Fiskal-Abstraktion**: `FiscalProvider`-Interface je Haus/Kasse (`sign(Receipt)`, `void(Receipt)`, `healthCheck()`, `export(period)`), Implementierungen `GermanyFiskalyCloudTse` (Phase DE), `GermanyLocalTse` (optional, nur wenn Hardware-Bestand relevant; sonst weglassen), später `Spain`, `Austria`, `Czech`, `Italy`, `Poland`, `Hungary`, `Belgium`. Erzeugung per Strategy aus `property.fiscal_provider` (Enum statt `SIGCREATE`-Zeichen).
- **Entities** (statt `c_code`-CSV): `fiscal_profile` (Haus, Land, Provider, Status), `fiscal_device`/`cash_register` (Haus, POS-Nr., Seriennr., Provider-Referenzen als typed Spalten: tss_id, client_id, ip/port, excluded-Flag, Archivierung `replaced_by_id`), `fiscal_secret` (verschlüsselt über Laravel `encrypted` + Key-Management), `fiscal_transaction` (Beleg-FK, Provider, Typ, Prozessdaten, Signaturdaten typisiert: tx_number, signature_counter, start/end time, signature, qr_payload, state `signed|failed|outage|open`, Fehlertext, retry_count), `tse_registry` (statt `s_tse`), `tse_export` (Dateien auf privatem Storage statt DB-Blob/Public), `fiscal_outage` (Start/Ende/Grund, Pflichtprotokoll). Belege referenzieren `fiscal_transaction`, nicht Freitext-Signatur.
- **Actions/Services (DE)**: `BuildDsfinvkProcessData` (Typ Beleg mit allen 5 USt-Slots, Konfiguration der Steuersätze als Datentabelle `tax_rate`→`dsfinvk_vat_id`, Zahlarten über `payment_method.dsfinvk_type` statt Konto==Bar), `SignReceipt`, `SignNonReceiptTransaction` (SonstigerVorgang: Kassenöffnung/-abschluss, Entnahme/Einlage, Geldzählung, Schubladenöffnung), `VoidReceipt` (negiert Original, bei Fehlen Originaldaten kontrollierte Ausnahme), `CloseOpenTransactions` (Scheduler), `TseHealthCheck` + Ausfallmodus als Workflow (Ausfall starten/beenden, Beleg-Hinweis, nachträglich nachsignieren falls möglich), `ExportDsfinvk` (Queue-Job, Storage, signierte Download-URL, Taxonomie 2.3+/aktuelle Version), `ExportTseArchive`, `ExportGobdGdpdu`.
- **Filament-Admin** (Rechte: Supervisor): Ressource „Kassen/TSE“ (Onboarding-Wizard: Organisation → API-Key → TSS anlegen → personalisieren → Admin-PIN → initialisieren → Client → registrieren, Status-Badges), Ausfallprotokoll, Export-Center, Healthboard. Statt Maske mit Rohaufrufen der API.
- **Sicherheit**: Master-Keys/Mandanten-Credentials in Secrets-Manager/`.env`, pro Haus eigener fiskaly-API-Key, kein `eval` (Steuer-/Zahlartmapping als Tabellen/Enums), parametrisierte Queries, keine öffentlichen Exportdateien.
- **Fehlerphilosophie**: Standard fail-**closed** (kein Beleg ohne Signatur), dokumentierte Ausfallfreigabe pro Haus mit Audit-Log statt Freitext-Setting; Queue-basiertes Nachsignieren, wo rechtlich zulässig.
- **Belegausgabe/QR**: DE-QR-Payload (V0-Format bzw. fiskaly-QR-Daten) als Template-Variable im Belegdruck; Pflichtangaben (TSE-Seriennr., Signaturzähler, Start/Ende, TX-Nr.); Meldepflicht (§146a AO) als Checkliste/Status im Kassen-Profil.
- **Länder**: DE komplett (Phase mit Abrechnung/Kasse, vgl. Roadmap-Phase Rechnung/Kasse). AT RKSV (A-Trust oder fiskaly-AT API), ES (fiskaly SIGN ES behalten; Verifactu), CZ EET 2.0 (nur `FiscalCz2` fortführen; EET 1.0 verwerfen), IT/PL/BE als Fiskaldrucker-Adapter, HU szamlazz-Adapter → alle **v2+**, jeweils hinter dem Interface; gemeinsames Muster: Preflight-Check, Retry mit Idempotenz-UUID, `open`-Status + Resender-Job (wie Cz2).
- **Weglassen**: `fiscalEsOld`/TicketBAI-Direktversand, EET 1.0, Hardware-TSE-Eigenprotokoll (nur bei nachgewiesenem Bestandsbedarf), `signSha1`, Testaktionen im Produktivcontroller, MHP-Sonderlogik als Konfiguration/Plugin.

### 7. Offene Fragen an Alex

1. Welche Häuser/Kunden nutzen heute noch **Hardware-TSE** (Epson/Swissbit) vs. fiskaly-Cloud? Reicht Cloud-only im Neubau?
2. Wer ist Vertragspartner bei fiskaly (ASSD als „managed by“-Mandant)? Soll jedes Haus eigene Organisation/API-Keys behalten oder zentral laufen? (Preis-/Abrechnungsmodell fiskaly pro TSS)
3. Gewünschtes Verhalten bei TSE-/Cloud-Ausfall: fail-open wie bisher (mit Ausfalltext) oder strikt blockieren? Wer meldet Ausfälle ans Finanzamt?
4. Welche Länder sind produktiv im Einsatz (Häuser je `SIGCREATE`)? Ist Belgien/EET 2.0 (CZ, Gesetz 180/2026) schon beauftragt?
5. Sollen DSFinV-K-Exporte weiter mit Taxonomie 2.2 oder aktueller Version (2.4/3.0)? Wer fordert sie an (Support/Kunde)? Sollen auch Z-Berichte/Kassenabschluss pro POS mit exportiert werden?
6. Zahlarten/Steuerschlüssel: Gibt es Fälle mit Gutscheinen, Trinkgeld, Fremdwährung, Durchschnittssätzen, die der DE-Beleg abbilden muss? Wie wird „ermäßigt“ definiert (14 %-Grenze)?
7. Kassen-Rotation (`backupTse`, `e_<POS>`): wie oft passiert das, und wie lange müssen alte TSE-Verbindungen/Exporte aufbewahrt werden (10 J.)?
8. Bleibt die Einrichtung von POS ohne TSE (`exclude`) erlaubt (z. B. Backoffice) und mit welcher Begründung (Umsatz, der nicht „Kasse“ ist)?
9. AT: Welche Kunden nutzen RKSV, welcher Signaturdienst-Vertrag (A-Trust)? Start-/Monats-/Jahresbeleg-Workflow bestehen bleiben?
10. Die Index-Vorlagen `r_jrep9bp-index.xml`/`gdpdu-index.xml` fehlen im Repo – gibt es sie im Original (a_reports/Migrations-JSON)?
11. Zertifikate/PIN-Dateien in `lib/fiscal/cert` und feste Keys im Code: sind sie noch gültig/in Produktion? (Rotation nötig – Verantwortung?)
12. Ungarn: Bleibt szamlazz.hu der Zielanbieter (statt direkter NAV-Anbindung)? Ist die MHP-Logik (Anzahlung/Schlussrechnung) allgemein gewünscht?

### Nicht im Detail analysiert

- `views/w_fiscales/view.phtml` (70 KB), `views/w_tse/view.phtml` + `fiskaly.phtml` (je ~65 KB), `views/w_tsecloud/view.phtml` – nur Aufrufe/AJAX-Endpunkte erfasst, kein vollständiges Feld-/Layoutinventar (Buttons ≈ Controller-Aktionen); `.old`/`.old2`-Dateien (`w_fiscales.php.old*`, `view.phtml.old*`, `FiscalEs.php.old*`) nur als Hinweis.
- `lib/fiscal/dsfinv_k.php` Zeilen 1160–1770 (GoBD-Journal/Kontenblatt/Summenliste/MwSt – Buchhaltungsexport, gehört auch zu Bereich Buchhaltung), 1773–3309 (`r_jpos01d`, `dsfinvk2` weitgehend Duplikat von `start`) – nur Struktur geprüft.
- `models/mysql/mysql_w_dsfinvkmodel.php` (temporäre Tabellen `r_jhead`, `w_journal`, `r_lines_*`) – nicht zeilenweise.
- `lib/fiscal/FiscalCz.php` Details `signxml_cz`/`pkeys_cz`/`parse_cz`, `lib/fiscal/fiscalEsOld.php` XAdES-Teil, `FiscalIt::fiscal_it` Direct-IO-Details, `FiscalHu` Storno-/Zahlungsdetails (Zeilen ~330–560), `FiscalBE::void`.
- `lib/fiscal/cert/*` (nur Dateitypen, Inhalte bewusst nicht gelesen), `lib/fiscal/test.php` (Hostel-Report, kein Fiskalbezug).
- Druckvorlagen (QR-Code, TSE-Zeilen am Bon) liegen in Report-Definitionen der DB/Migrationen (`custom/*.json`, `migrations/swi001/*`) – nicht ausgewertet.
- `controllers/an_helper.php` Test-Aktionen für Belgien (nur Aufrufbeispiel), `tests/lib/fiscal/*` (nur als Hinweis auf Testabdeckung CZ/CZ2).
