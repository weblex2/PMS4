# 11 – Inventar c_code / c_check und eval()-Stellen (Alt-PMS)

Quelle: `/home/pi/pms-legacy` (nur Lesezugriff). Stand: Analyse ohne Ausführung, Tests und DB-Zugriff.
Keine Kundendaten, keine Zugangsdaten. Bezeichner englisch, Text deutsch.

Hinweise zur Datenbasis:
- `/tmp/pmssyn/ccode-fields.txt` zählt `'FIELD' => 'x'` über das gesamte Repo, inklusive `tests/`. Die Top-Liste ist überwiegend Testfixtur (`testfld`, `dupkey`, `journalno`, `quota_`, `fld` ...). Die Zahlen sind deshalb nur Rohvorkommen. Zusätzlich wird je Feldname der Code-Kontext gezählt (`FIELD => 'x'`, `getCode/getComboBox/getCodeDescript('x')` in `controllers/`, `models/`, `lib/`, `custom/`, ohne Tests).
- Die echten Codegruppen ergeben sich aus den Formular-Controllern `controllers/c_code_b*.php` und den Doku-Dateien `docs/test-coverage/c_code_b*.md`, nicht aus der Zählliste.

---

## 1. Struktur

### 1.1 Tabellen (Schema aus `docker/pms-dev/sql/create_table_*.sql`, ergänzt um Migrationen)

Alle Tabellen: InnoDB, utf8mb3, Collation `utf8mb3_bin` (case- und akzentsensitiv, binär). Im Neubau ist das ein Punkt für MariaDB `utf8mb4_unicode_ci` oder bewusst `utf8mb4_bin` (Codes sind case-sensitiv: `regcode_ar`, `ruser01`, `-1`).

**c_code** (Werte-/Codetabelle, eine Zeile je Code)

| Altname | Typ | Bedeutung |
|---|---|---|
| POOL | char(6) | Pool-/Mandantenebene. Globale Codes haben `''` (Seed-Migrationen) |
| FORM | char(10) | Formular-/Kontextbezug, z. B. `c_code_b1`; oft `''` |
| FIELD | char(10) | Codegruppe (Feldname), z. B. `rtype`, `account`, `posd` |
| CODE | char(15) | Code-Schlüssel innerhalb der Gruppe |
| DISABLE | char(1) | `Y` = Code deaktiviert. Auswertung in `models/mod_baseassd.php` (~Z. 324) zusammen mit `c_check.DIS_ERROR` |
| DELETE | char(1) | Löschmarkierung. In den c_code-Modellen keine eigene Auswertung gefunden |
| PUBLIC | char(1) | Sichtbarkeitsflag. In den c_code-Modellen keine Auswertung gefunden (Semantik offen) |
| CONTROL | char(200) | Verhaltensstring je Code, teils PHP-Ausdruck, teils feste Positionen (siehe Kap. 3). Auf 200 vergrößert durch Migration `20240503000000` (vorher kleiner, Wert nicht ermittelt) |
| WDATE / CDATE | datetime | Änderungs- / Anlagezeitpunkt |
| USER | char(10) | Bearbeiter |
| IMAGE | mediumblob | Bild/Datei je Code (Migration `20200624145325`); für Kassen-Buttons (`c_code_b7`) und Dokumente (`c_code.md`: Bild, PDF oder beliebige Datei) |

Schlüssel: `PRIMARY KEY (POOL, FORM, FIELD, CODE)`, Sekundärindizes `(FIELD, POOL, FORM, CODE)` und `(FORM, POOL, FIELD, CODE)`.

**c_code_d** (Beschreibung je Code und Sprache)

| Altname | Typ | Bedeutung |
|---|---|---|
| POOL, FORM, FIELD, CODE | char | Verweis auf `c_code` |
| LANGUAGE | char(2) | Sprachcode (Seed: `D`, `E` ...). Teil des Schlüssels |
| DESCRIPT | char(40) | Beschreibungstext |
| ABBR | char(3) | Kurzzeichen (11 Fundstellen im Code) |
| CNT | decimal(4,0) | Zählerfeld, wird in `CMySQL_C_CodeModel::listWithDescription` mit ausgegeben (`cd.CNT`). Semantik nicht geklärt |
| PKEY | int | Zusätzlicher Schlüssel in `UNIQUE KEY PKEY (POOL, FORM, FIELD, CODE, LANGUAGE, WDATE, CNT)`. Semantik nicht geklärt; Seed-Werte z. B. 3886/3887 |
| WDATE, CDATE, USER | | wie bei c_code |

Schlüssel: `PRIMARY KEY (POOL, FORM, FIELD, CODE, LANGUAGE)`.

**c_check** (Feldprüfregel, eine Zeile je Feld)

| Altname | Typ | Bedeutung (Code-Auswertung wo belegt) |
|---|---|---|
| POOL, FORM, FIELD | char | Das geprüfte Feld. Schlüssel `(POOL, FORM, FIELD)` |
| RANGE | char(1) | Bereichs-Flag, Auswertung nicht geprüft |
| CHECKTYPE | char(2) | Prüftyp: `IL`, `NL`, `CB`, `EX`, sowie vereinzelt `A` (siehe 1.3) |
| DIS_ERROR | char(1) | `Y` = bei deaktiviertem Code (`DISABLE`) Fehler melden (nur bei `IL`), `mod_baseassd.php` ~324 |
| NULLA | char(1) | `Y` = leer ist erlaubt, `mod_baseassd.php` ~296 |
| AFROM / ATO | char(15) | Alphanumerischer Bereich (von/bis) |
| NFROM / NTO | decimal(20,6) | Numerischer Bereich |
| DFROM / DTO | datetime | Datumsbereich |
| ADEFAULT / NDEFAULT / DDEFAULT | char(80) / decimal / datetime | Standardwert je Datentyp |
| DELETE | char(1) | Löschmarkierung |
| ERRORF / ERRORP | char(40) / char(2) | Fehlerbezug (Feld bzw. Position); Auswertung nicht geprüft |
| APOOL, AFORM, AFIELD | char | Referenz auf die Codeliste bzw. ein Vergleichsfeld. Laut `docs/test-coverage/c_code_b1.md` zeigt eine `c_check`-Zeile vom Feld `field` auf FORM `c_code_b1` |
| VFUNCTION | text | Prüfausdruck (bei `EX`, per `SaferEval`) oder Dateiname einer Prüffunktion, wenn der Wert mit `external` beginnt (`include ROOT_DIR.VFUNCTION.'.php'`). Migration `20201105000001` |
| USER, CDATE, WDATE | | wie oben |

Schlüssel: `PRIMARY KEY (POOL, FORM, FIELD)`.

**c_check_d** (Fehlermeldung je Feld und Sprache)

| Altname | Typ | Bedeutung |
|---|---|---|
| POOL, FORM, FIELD, LANGUAGE | char | Schlüssel `(POOL, FORM, FIELD, LANGUAGE)` |
| ERRORM | char(50) | Fehlertext in der Sprache |
| USER, CDATE, WDATE, PKEY | | wie oben |

### 1.2 Wofür c_check vs. c_code

- **c_code** = die Werte selbst. Eine Zeile je Code (Zimmertyp, Konto, Kassenbutton, Gastcode, Verpflegung ...). Der Code trägt die Beschreibung (`c_code_d`) und über `CONTROL` das Verhalten.
- **c_check** = die Regel für ein Eingabefeld. Sie sagt, ob ein Wert zulässig ist: gegen eine Codeliste (`IL`/`NL`/`CB`), gegen einen Bereich (`AFROM/ATO`, `NFROM/NTO`, `DFROM/DTO`), per Ausdruck oder Funktion (`EX`/`VFUNCTION`). Dazu kommen Defaults und der Fehlertext.
- Verbindung: `c_check.AFORM/AFIELD` (bzw. APOOL) zeigt auf die Codegruppe, aus der die Liste gelesen wird. Ein Feld kann also eine Regel haben, die auf eine andere Codegruppe zeigt.

### 1.3 Prüftypen in c_check (aus Code belegt)

| CHECKTYPE | Auswertung im Code | Vorkommen (Repo, ohne Tests) |
|---|---|---|
| `IL` | Feldwert muss in der Codeliste stehen, sonst Fehler (`mod_baseassd.php` ~326/335; `mod_assd.php` ~399/408). Bei `DISABLE='Y'` nur mit `DIS_ERROR='Y'` | häufigster Typ (37 Treffer in Migrationen/Tests) |
| `NL` | Negativliste: Fehler, wenn der Wert in der Liste steht (`mod_baseassd.php` ~330) | 2 |
| `CB` | Listenprüfung ohne eigenen Fehlerzweig in den gelesenen Zeilen (Semantik nur vermutet: Auswahl/Combo) | 3 |
| `EX` | Ausdruck oder Funktion: `VFUNCTION` wird ausgewertet (`mod_baseassd.php` ~342, `mod_assd.php` ~474 mit `SaferEval`) | Einzelfälle |
| `A` | nur einmal in Tests/Code gefunden, Bedeutung unklar | 1 |

Die Bedeutung von `CB` und `A` sowie die Ausprägung von `RANGE` und `ERRORP` ist aus dem Code nicht eindeutig belegbar (offene Punkte, Kap. 6).

### 1.4 Sprachabhängigkeit

- `c_code`: sprachneutral. Die Texte liegen in `c_code_d`, eine Zeile je Sprache.
- `c_check`: sprachneutral. Die Fehlertexte liegen in `c_check_d` je Sprache.
- Seed-Sprachen in Migrationen: `D` und `E` (z. B. CXL-Texte).

### 1.5 Lesepfad (Join)

`CMySQL_C_CodeModel::listWithDescription` verbindet `c_code` mit `c_code_d` über `POOL, FORM, FIELD, CODE` und optional `LANGUAGE`. Die Bearbeitung der Codes läuft über `CMySQL_C_Code_DModel::replaceDataset()`. Der Validierungspfad liest `c_check` über `CAssd` (Felder in `mod_assd.php`, `mod_baseassd.php`).

---

## 2. Codegruppen-Katalog

### 2.1 Formular-Gruppen (Controller `controllers/c_code_bN.php`)

Quelle der Beschreibung: `docs/test-coverage/c_code_b*.md`. Vorkommen = Code-Kontext in Nicht-Test-Code.

| Controller | FIELD (Gruppe) | Zweck | Standard/Beispiel (laut Doku) | Fundstellen | Verwendungen |
|---|---|---|---|---|---|
| c_code_b1 | `type*` (`LEFT(FIELD,4)='type'`) | Gastarten `type11`–`type65`: CONTROL = Artikel (8), Beschreibung, Preise in `s_pricelist` | Gastartcodes | `controllers/c_code_b1.php` | über `type`-Präfix |
| c_code_b2 | `boardtype` | Verpflegungsarten: CONTROL `boardd1-6`, Guest-Types, Artikel, Positionen fix | `boardd1-6` | `controllers/c_code_b2.php:173`, `:198` | 22 |
| c_code_b4 | `regcode_ar` | Artikel je Registrierungscode (CODE = Register, Reihenfolge, CONTROL Artikel, billit/billtimes in Hundertstel) | Code + Reihenfolge | `controllers/c_code_b4.php:78`, `:102` | 2 |
| c_code_b5 | `pos` | Verkaufsstellen je Benutzer: CODE `pos1`, `userpos`; CONTROL `pos2`, Info | `pos1`, `userpos` | `controllers/c_code_b5.php:73`, `:97` | 19 |
| c_code_b6 | `rtype` | Zimmertypen: Codes 1–8, mit `c_genera rtex='Y'` auch 9 und A–P; CONTROL Artikel, Bettenzahl, 8 Roomplan-Vorlagen | Codes 1–8, 9, A–P | `controllers/c_code_b6.php`, `controllers/s_templ.php:73` | 70 |
| c_code_b7 | `cmdcash` | Kassen-Buttons: CODE = Kasse (3 Zeichen) + POS (3); CONTROL Artikel, Bild, Menge, Tischpreis, Happy Hour | Kasse+POS | `controllers/c_code_b7.php`, `controllers/s_cash.php:946` | 12 |
| c_code_b8 | `posd` | Kassengeräte: CONTROL Tresor, Kellnerpositionen 01–11, Schublade, Schubladenbefehl, Kartenzahlung, Lager | Kellner `01`–`11` | `controllers/c_code_b8.php:113`, `controllers/s_updates.php:129` | 39 |
| c_code_b9 | `account` | Kontocodes: CONTROL Konten, Kontotyp, Gegenkonto, Buchungsart, Kontogruppen, MwSt-/Zahlungsflags | Konto + Flags | `controllers/c_code_b9.php:89`, `:111` | 50 |
| c_code_b91 | `atransact` | Buchungsarten: CONTROL Eingabeflags, Soll/Haben, zwei Konten, Offen-Status, Blocknummer, MwSt-Berechnung | feste Positionen | `controllers/c_code_b91.php`, `controllers/c_code_b9.php:90` | 24 |
| c_code_b92 | `guestcode` | Gastcodes: CONTROL Summenreihenfolge, Farben, Summe, Registrierungscode, zwei Roomplan-Vorlagen, sdays, Garantie, Verpflegung | feste Positionen | `controllers/s_internet.php:89`, `controllers/s_reser.php:204` | 30 |
| c_code_b93 | `guarantee` | Garantie-/Anzahlungscodes: CONTROL aus drei Terminen (Tage und Prozent), Zahlart, Kreditkarte, Benutzerfelder, Stornotage | 3 Termine je Code | `controllers/c_code_b93.php`, `controllers/s_reser.php:1172` | 11 |
| c_code_b94 | `ratecode` | Ratencodes: CONTROL 100 Leerzeichen + sdays; Beschreibung; Raten in `s_guest_p` unter Gast `'X$'.code` | Leerzeichen + sdays | `controllers/c_code_b94.php:248`, `:272` | 9 |

### 2.2 Codegruppen ohne eigenes Formular oder mit Doku-Lücke (aus Code)

| FIELD | Zweck | Fundstellen | Verwendungen (Code-Kontext) |
|---|---|---|---|
| `letter` | Briefvorlagen-Auswahl; CODE = Vorlage, Beschreibung je Sprache, Betreff über `subject` + `'m_letter'.code` | `controllers/m_letter.php:130`, `controllers/a_dates.php:663` | 32 |
| `subject` | Betreffzeile zu Briefvorlage (`m_letter<code>`) | `controllers/m_letter.php:133` | Teil von `letter` |
| `housekstat` | Housekeeping-Status mit CONTROL-Ausdruck für die Statusfarbe | `models/mod_housekeeping.php:64`, `:578` | 2 (Vorkommen gesamt) |
| `note1`, `note2` | Zusatznotizen im Kalender; CONTROL = PHP-Bedingung | `controllers/CCalendarController.php:2346`, `:2355` | Ausdruck wird ausgewertet |
| `cxl` | Stornostaffel: Codes `-1`, `00`, `01`, `03`, `07`, `14`, `21`, `45`, `99`; Texte z. B. "CXL0NG bis 18:00 nicht garantiert" (Seed, Migration `20200325115150`) | Migration `20200325115150` | Auswertung im Code nicht geprüft |
| `cancelfee` | Storno-Prüfregel in c_check (Typ `IL`, Liste `regcode_ar`) | Migration `20200109093956` | 1 (c_check) |
| `vat1`, `vat2`, `vat3` | MwSt-Zeilen, CONTROL wird zu einem PHP-Ausdruck `w_vatid` zusammengesetzt | `lib/fiscal/dsfinv_k.php:127`–`:135` | 10 eval-Stellen |
| `status1`, `status2` | Reservierungsstatus-Ausdruck (zwei Zeilen konkatenieren) | `controllers/export.php:1501`–`:1509` | 2 eval-Stellen |
| `income`, `income2` | Ertrags-Ausdruck (konkatenierbar) | `controllers/export.php:1512`–`:1520` | 2 eval-Stellen |
| `pay` (w_pay) | Zahlart-Ausdruck, CONTROL-Zeile | `controllers/export.php:1981`, `:2119` | 2 eval-Stellen (Feldname nicht vollständig geprüft) |
| `channelNTAK` | NTAK-Kanal-Ausdruck (Gruppe `hungary`) | `controllers/export.php:1791`–`:1794` | 1 eval-Stelle |
| `tax-hu`, `tax-other` (Gruppe `hungarynav`) | Steuerausdruck (Ungarn), CONTROL = PHP | `lib/fiscal/FiscalHu.php:98`–`:106` | 3 eval-Stellen mit `taxloc`, `taxeu_hu` |
| `freesale` | Freiverkaufs-Formel (API) | `controllers/api.php:2856`, `:2885` | 1 eval-Stelle |
| `crsimport` | CRS-Import-Formel, Platzhalter `#val`, Formel = `substr(CONTROL,10,190)` | `controllers/m_internet.php:3052`, `:4833` | 10 eval-Stellen |
| `table` | Import-Tabellenname (POST) und Prüfregel (`VFUNCTION`) | `controllers/w_import2.php:143`–`:157` | 2 eval-Stellen |
| `germany` | Länderspezifische Fiscal-Gruppe (DE, DSFinV-K) | `controllers/w_fiscales.php:614` | 27 |
| `zugferd` | E-Rechnungs-Mapping (ZUGFeRD/XRechnung), CODE = BT-Code, CONTROL = Ausdruck | `lib/accounting/XRechnung.php:13`, `:1583`–`:1594` | 5 |
| `e_guma` | Gutschein-Anbieter-Konfiguration | `lib/payment/voucher/eGuma/EGumaConfig.php:77` | 1 |
| `ccdisreuse` | Wiederverwendbare CC-Labels (Migration 2026) | `migrations/20260226140000_cc_reusable_labels.php` | 0 im Code (nur Migration) |
| `ruser01`…`ruserNN` | Freie Reservierungs-Zusatzfelder (`RUSER01`, `RUSER04`); Codes über `getCodeDescript('ruser01', ...)` | `models/mod_pmsr.php:676`, `:720` | 106 Dateien mit `RUSERnn` (Code und Tests) |
| `rtex` | Flag in `c_genera` (Zimmertyp 9/A–P freischalten), kein c_code-FIELD | `models/mod_quotasmanager.php:444`, `models/mod_f_freebeds.php:414` | 5 |
| `mailClient` | Mail-Client-Einstellung (c_genera) | `controllers/c_genera.php:86` | 5 |
| `sauto` | Automatik-Konfiguration | `controllers/m_auto.php:288` | 4 |
| `regcode` | Registrierungs-/Gastcode-Familie | `controllers/s_guest.php:1383`, `:1472` | 43 |
| `firm`, `org`, `nation1`, `nation2`, `salutation`, `guestcode` | Teils Spaltennamen, teils Codegruppen (Anrede, Land) | `controllers/s_guest.php:193`, `:209`, `:1750` | siehe Top-60 |

### 2.3 Top-60 aus ccode-fields.txt (mit Einordnung)

Spalten: Vorkommen = Rohzahl in `ccode-fields.txt` (inkl. Tests). Code = Code-Kontext in Nicht-Test-Code (grob; generische Wörter wie `name`, `date`, `org` treffen auch Spaltennamen). Einordnung: **Testfixtur** = nur in `tests/`; **Spalte** = Spaltenname, keine Codegruppe; **Gruppe** = echte Codegruppe.

| # | Feld | Vorkommen | Code | Einordnung | Standard/Beispiel | Fundstellen (max. 3) |
|---|---|---|---|---|---|---|
| 1 | testfld | 37 | 0 | Testfixtur | – | tests/models/mod_assd/CAssd_CodeList_Test.php |
| 2 | dupkey | 33 | 0 | Testfixtur | – | tests/helpers/controllers/CodeSettingsControllerTest_Base.php |
| 3 | journalno | 15 | 0 | Testfixtur (Journal-Spalte) | – | tests/models/mod_bill/CBillTest_Base.php |
| 4 | rtype | 14 | 70 | Gruppe (c_code_b6) | 1–8, 9, A–P | controllers/c_code_b6.php, controllers/s_templ.php:73 |
| 5 | quota_ | 12 | 0 | Testfixtur (Präfix) | – | tests/models/mod_quotasmanager/CQuotasManager_State_Test.php |
| 6 | printlist | 12 | 4 | Gruppe (Report-Zuordnung) | – | controllers/a_builder.php:135, controllers/a_reports.php:888 |
| 7 | a | 12 | 0 | Testfixtur (Array-Key) | – | – |
| 8 | fld | 11 | 0 | Testfixtur | – | tests/helpers/tables/TablesCases.php |
| 9 | letter | 10 | 32 | Gruppe (Briefvorlagen) | CODE = Vorlage | controllers/m_letter.php:130, controllers/a_dates.php:663 |
| 10 | date | 10 | 4 | Spalte/generisch | – | lib/lib_settings.php:52 |
| 11 | cmdcash | 10 | 12 | Gruppe (c_code_b7) | Kasse(3)+POS(3) | controllers/c_code_b7.php, controllers/s_cash.php:946 |
| 12 | name | 9 | 1 | Spalte/generisch | – | controllers/a_builder.php:54 |
| 13 | gledger | 9 | 0 | Testfixtur | – | tests/models/mod_bill/CBill_ReserCancellationChecks_Test.php |
| 14 | germany | 9 | 27 | Gruppe (DE-Fiscal) | – | controllers/w_fiscales.php:614 |
| 15 | currency | 9 | 10 | Spalte/Gruppe (Währung) | – | controllers/s_countca.php:56, controllers/s_move.php:57 |
| 16 | roomtype | 8 | 0 | Testfixtur (Zimmertyp → rtype) | – | tests/models/array/CArray_W_CodeModelTest.php |
| 17 | reg | 8 | 1 | generisch | – | controllers/s_reser.php:1426 |
| 18 | vat | 7 | 7 | Gruppe (MwSt, über c_code_b9 und vat1–3) | – | controllers/c_code_b9.php:111, controllers/s_acc.php:52 |
| 19 | org | 7 | 25 | Spalte (Mandant) | – | controllers/a_stat.php:33 |
| 20 | audit2 | 7 | 0 | Testfixtur/unklar | – | – |
| 21 | audit | 7 | 0 | Testfixtur/unklar | – | – |
| 22 | posd | 6 | 39 | Gruppe (c_code_b8) | Kellner 01–11 | controllers/c_code_b8.php:113, controllers/s_updates.php:129 |
| 23 | firm | 6 | 23 | Spalte (Betrieb) | – | controllers/s_guest.php:209 |
| 24 | transact | 5 | 9 | unklar (Nähe atransact) | – | controllers/s_journal.php:260 |
| 25 | rtex | 5 | 5 | Flag (c_genera) | `Y` | models/mod_quotasmanager.php:444, models/mod_f_freebeds.php:414 |
| 26 | r_test | 5 | 0 | Testfixtur | – | tests/controllers/m_update/MUpdate_Import_Test.php |
| 27 | regcode | 5 | 43 | Gruppe (Gastcode-Familie) | – | controllers/s_guest.php:1383, :1472 |
| 28 | name1 | 5 | 0 | Spalte | – | – |
| 29 | guestcode | 5 | 30 | Gruppe (c_code_b92) | – | controllers/s_internet.php:89, controllers/s_reser.php:204 |
| 30 | b | 5 | 0 | Testfixtur | – | – |
| 31 | amount | 5 | 0 | Testfixtur | – | tests/models/mod_assd/CAssd_GetFormFields_Test.php |
| 32 | account | 5 | 50 | Gruppe (c_code_b9) | Konto + Flags | controllers/c_code_b9.php:89 |
| 33 | zugferd | 4 | 5 | Gruppe (E-Rechnung) | BT-Codes | lib/accounting/XRechnung.php:13 |
| 34 | salutation | 4 | 8 | Gruppe (Anrede) | – | controllers/s_guest.php:1750 |
| 35 | nation1 | 4 | 9 | Spalte/Gruppe (Land) | – | controllers/s_guest.php:193 |
| 36 | myfield | 4 | 0 | Testfixtur | – | tests/models/mod_assd/CAssd_GetCode_Test.php |
| 37 | valvoid | 3 | 0 | Testfixtur (Storno) | – | tests/models/mod_bill/CBill_ReserCancellation_Test.php |
| 38 | sauto | 3 | 4 | Gruppe (Automatik) | – | controllers/m_auto.php:288 |
| 39 | regcode_ar | 3 | 2 | Gruppe (c_code_b4) | Code + Reihenfolge | controllers/c_code_b4.php:78 |
| 40 | ratecode | 3 | 9 | Gruppe (c_code_b94) | 100 Leerzeichen + sdays | controllers/c_code_b94.php:248 |
| 41 | pos | 3 | 19 | Gruppe (c_code_b5) | pos1, userpos | controllers/c_code_b5.php:73 |
| 42 | page | 3 | 0 | generisch (Pagination) | – | – |
| 43 | nation2 | 3 | 11 | Spalte/Gruppe (Land 2) | – | controllers/s_guest.php:191 |
| 44 | mailClient | 3 | 5 | Flag (c_genera) | – | controllers/c_genera.php:86 |
| 45 | jreportr | 3 | 2 | Report-Zuordnung | – | controllers/a_reports.php:117 |
| 46 | jreport | 3 | 2 | Report-Zuordnung | – | controllers/a_journal.php:55 |
| 47 | journal | 3 | 8 | Spalte/Kennung | – | controllers/a_journal.php:308 |
| 48 | guestcodeb | 3 | 4 | Gruppe (zweiter Gastcode) | – | controllers/CCalendarController.php:902 |
| 49 | guarantee | 3 | 11 | Gruppe (c_code_b93) | 3 Termine | controllers/s_reser.php:1172, controllers/c_code_b93.php |
| 50 | fileout | 3 | 2 | Report-Ausgabeart | – | controllers/r_guest.php:492 |
| 51 | e_guma | 3 | 1 | Gruppe (Gutschein) | – | lib/payment/voucher/eGuma/EGumaConfig.php:77 |
| 52 | ccdisreuse | 2 | 0 | Migration (2026) | – | migrations/20260226140000_cc_reusable_labels.php |
| 53 | boardtype | 2 | 22 | Gruppe (c_code_b2) | boardd1–6 | controllers/c_code_b2.php:173 |
| 54 | atransact | 2 | 24 | Gruppe (c_code_b91) | Flags | controllers/c_code_b9.php:90, controllers/s_journal.php:279 |
| 55 | age | 2 | 0 | Testfixtur | – | tests/models/mod_assd/CAssd_CheckData_Test.php |
| 56 | voucher | 2 | 0 | unklar | – | – |
| 57 | version | 2 | 0 | generisch | – | – |
| 58 | valvoidt | 2 | 0 | Testfixtur | – | – |
| 59 | usercode3 | 2 | 0 | unklar | – | – |
| 60 | stopyield | 2 | 0 | unklar | – | – |

Gesamtbild Top-60 (grobe Einordnung): etwa 20 echte Gruppen, etwa 25 Testfixturen oder generische Wörter, etwa 15 Spaltennamen.

### 2.4 Rest der Liste (Vorkommen ≤ 2, nur Namen)

Mit 2 Vorkommen: spain, ruser05, probtype, price, ovr_fld, orsys, oleexteq, nation3, nation, menu, jdiscount, jdayno, imptest, housekstat (echte Gruppe, siehe 2.2), guestma1, guest, germany1, field_b, field_a, field, email, descript, czech, cutoffnew, ccyes, ccreusable, ccno, cancelfee2, billitapi, avs, aupd, attract, article1.

Mit 1 Vorkommen: zip_city, wrapfld, weekday, wanted, vectron, user02, user01, user, uppms3, uploadpms3, unwanted, type6, type4, terminfo, table, tab2, suppli, subject, srcfld, spain1, sex, seclevel1, s3, rtoken, rtex2, roundd, room_tally, room_alloc, r_guest, remarks, reg2, QUOTA_, quantity, prl_tally, position, popup023_4, popup023_1, poland, pmsr, payone_trm, paint, otherfld, other, olename, nullfld, NIGHTS, NAME, msgtimer, msgbox91, msgbox54, msgbox53, msgbox31, msg3box2, m_report, moverep, mixfld, migrDate, loginpw, logc, letter_log, letter2, label, jpurpose, italy, invoice, in_server, impcheck, iarchive, hotelday, gender, fuser12n, fuser12, float, fld_z, fld_y, fld_x, fld_a, FirstDOW, fillboardtimes, fileopen, fairmasExp, exchange, dlpms3, delfld, deleted, decimals, daytype, datetype, creditdeb, country, color, code, cmdpreview, cmdorderar, cmdorder, cmdcopy, cmdaroom2, cmdaroom, cl_tally, CITY, cdate, cancelfee, boardslot, article3, article, artd1, adfs_jwks, abcdefghij, ABC, abc.

Die meisten Einträge sind Testfixtur oder Spalten. Echte Codegruppen darunter: `cancelfee` (c_check), `subject`, `table`, `boardslot`, `article1`/`article3` (Gruppen-Kontext c_code_b1/b2), `cmdcopy`/`cmdorder`/`cmdaroom` (Kassen-Buttons), `payone_trm` (Zahlungsterminal-Konfiguration), `fillboardtimes` (Verpflegungszeiten).

---

## 3. Kodierte Logik (Felder, deren Inhalt Verhalten steuert)

| Muster | Wo gesetzt | Was es bewirkt | Auswertung |
|---|---|---|---|
| CONTROL mit **festen Positionen** (z. B. `boardd1-6`, Kassen-Positionen, Artikel an Position 8) | c_code_b1…b94 | Feste Teilfelder, Auslesen per Position/Länge | Controller, Models (jeweils Testbasis `CCodeBnTest_Base`) |
| CONTROL = **PHP-Ausdruck** (`return …`) | `tax-hu`, `taxloc`, `taxeu_hu`, `channelNTAK`, `freesale`, `housekstat`, `note1`/`note2`, `vat1-3`, `status1/2`, `income`, `pay` | Berechnet Steuer, Status, Statusfarbe, Notiz-Bedingung, Freiverkauf, Ertrag | eval-Stellen, siehe Kap. 4 |
| CONTROL **konkatenieren** über mehrere Zeilen | `vat1`+`vat2`+`vat3` (dsfinv_k.php:127–135); `status1`+`status2`; `income`+`income2` | Ein Ausdruck entsteht aus mehreren Codezeilen. Sehr fragil: Änderung an einer Zeile verändert den Ausdruck | eval auf dem zusammengesetzten String |
| CONTROL-Präfix `#` | c_check-Name im Feld (mod_f_rb.php:1490–1497) | Statt Ausdruck wird die `VFUNCTION` des genannten c_check-Felds verwendet | readCheck + eval |
| Formel mit Platzhalter `#val` | `crsimport` (`substr(CONTROL,10,190)`) | `str_replace('#val', Summe/Preis)` und dann eval | m_internet.php, 10 Stellen |
| CONTROL **Schubladenbefehl** (Bytes an fixer Position 66, Länge 46) | `posd` (c_code_b8) | `'return '.trim(substr(CONTROL,66,46))` wird eval-t und an den Drucker/Schublade geschrieben | lib_settings.php:612–632 |
| `*CRON` als Präfix im CONTROL | c_code-Nachrichtenregel (`*CRON;ASSD;;N;N` bzw. `*CRON;USER1,USER2;text;active;urgent`) | Erzeugt Systemnachricht statt Benutzernachricht | models/mysql/mysql_s_msgmodel.php:146; mod_reservation.php:3403 überspringt Zeitanpassung bei `$user != '*CRON'` |
| `*cancel` als Feldwert | c_check-Seed `cancelfee` (Migration `20200109093956`) | Markierung, Auswertung im Code nicht geprüft | offen |
| `RUSERnn` (Zusatzfelder Reservierung) | s_reser-Felder | Codes der Gruppe `ruserNN` (z. B. `RUSER01` = Marktcode) | mod_pmsr.php:676/720 u. a.; 106 Dateien |
| `TYPE42`–`TYPE45` (Verpflegung je Reservierung) | s_reser | Konstante `BOARD_FIELDS`, Setter im Reservierungsmodell | mod_reservation.php:86, :3325 |
| `TERMCH='X'` (Gast) | s_guest | Wählt Gast-TERMD statt Firm-TERMD | mod_bill.php:2320, mod_f_rb.php:1147 |
| `TERMD` (Storno-/Termin-Ausdruck) | s_guest, s_firm | Ausdruck `return …` für Termin/Storno | mod_bill.php:2323/2342, mod_f_rb.php:1150/1164 |
| Präfix `external` im `VFUNCTION` | c_check | Lädt Datei `ROOT_DIR.VFUNCTION.'.php'` und ruft Funktion gleichen Namens | mod_baseassd.php (Zweig `external`); mod_assd.php (SaferEval-Zweig für `EX`) |
| `DISABLE='Y'` + `DIS_ERROR='Y'` | c_code + c_check | Deaktivierter Code ist bei `IL` ein Fehler | mod_baseassd.php ~324–334 |
| `NULLA='Y'` | c_check | Leeres Feld ist erlaubt | mod_baseassd.php ~296 |
| Codes `-1`, `00`, `01`, `03`, `07`, `14`, `21`, `45`, `99` (Gruppe `cxl`) | Seed | Stornostaffel (Texte "CXL0NG bis 18:00 nicht garantiert") | Auswertung im Code nicht geprüft (offen) |
| `CODE` der Report-/Mail-Vorlage | a_reports, a_mails, r_guest, m_letter | Vorlagen-**PHP-Code** wird eval-t (Berichte, Mails) | Kap. 4 |
| `SaferEval` | lib/util/SaferEval.php | Syntax- und Token-Prüfung vor eval. Verbotene Funktionen: `system`, `exec`, `execute`, `passthru`, `shell_exec`, `proc_open`, `popen`, `curl_exec`, `curl_multi_exec`, `parse_ini_file`, `show_source`; verbotene Zeichen: Backtick; SQL-Reservewörter als Tokens | Blacklist, keine Whitelist. Nicht gesperrt sind u. a. Dateizugriffe und `include` in der Liste (Stand Code) |

Ergänzung: `SaferEval::checkScript` hat die Option `return $code` (auskommentiert), mit der die Prüfung abgeschaltet werden könnte. Der Code wird vor dem eval in `if(0){…}` geprüft, nur die Syntax (Dead-Code-Sandbox). Die Sperrung ist also keine Laufzeit-Sandbox.

---

## 4. eval()-Inventar

Gezählt über das gesamte Repo (ohne `vendor/` und `tests/`): 71 Treffer. Davon 1 auskommentiert (`models/mod_baseassd.php:978`). Aktiv: 70. Davon ist 1 der SaferEval-Wrapper selbst (`lib/util/SaferEval.php:179`). Auswertungsstellen für Benutzer-, DB- oder Konfigurationsstrings: **69**.

Risiko: **hoch** = String stammt aus einem Feld, das Anwender/Admin-Formulare, Importe oder POST setzen; keine Prüfung oder nur Blacklist ohne Kontext. **mittel** = Admin-/Konfigurationsfeld, mit SaferEval oder fester Form. **niedrig** = fester Ausdruck mit Parametern.

Ersatz-Kürzel: `Strategy` = feste PHP-Klasse je Fall; `Enum+match` = geschlossene Werte; `ExprLang` = symfony/expression-language mit Variablen-Whitelist; `Tpl` = Blade/Twig-Template; `Regel-Tabelle` = strukturierte Daten (Tage, Prozent, Bereich) statt Ausdruck; `Calc-Service` = Berechnungsservice.

| Nr | datei:zeile | Auswertung | Herkunft des Strings | SaferEval | Risiko | Ersatz |
|---|---|---|---|---|---|---|
| 1 | models/mysql/mysql_webcheckinmodel.php:97 | WCI-Freigabebedingung (Ausdruck mit Gast-/Reservierungsdaten) | Webcheckin-Konfiguration (webagent, webrooms, webgeneric, webextras), Quelle c_code/Config | nein | mittel | ExprLang mit Variablen-Whitelist |
| 2 | models/mod_price.php:127 | Preisformel (Cache-Zweig, gleicher String wie zuvor) | s_pricelist.PFUNCTION (Preisliste je Firma) | nein | hoch | Calc-Service (Preisformel als Strategy) |
| 3 | models/mod_price.php:135 | Preisformel (erste Auswertung) | s_pricelist.PFUNCTION | ja | mittel | Calc-Service |
| 4 | models/mod_housekeeping.php:578 | Statusfarbe Housekeeping | c_code FIELD `housekstat`, CONTROL | nein | mittel | Enum+match (Status→Farbe-Tabelle) |
| 5 | models/mod_bill.php:2323 | Storno-/Termin-Ausdruck des Gastes | s_guest.TERMD (Gasteingabe) | nein | hoch | Regel-Tabelle (Tage, Prozent) |
| 6 | models/mod_bill.php:2342 | Storno-/Termin-Ausdruck der Firma | s_firm.TERMD (Admin) | nein | mittel | Regel-Tabelle |
| 7 | models/mod_baseassd.php:425 | Feldprüfung aus DB (Ausdruck) | c_check.VFUNCTION (Feldregel, Level 30 schreibbar) | nein | hoch | Validator-Klassen je Regel |
| 8 | models/mod_f_rb.php:1150 | Storno-/Termin-Ausdruck Gast (Rechnungslauf) | s_guest.TERMD | nein | hoch | Regel-Tabelle |
| 9 | models/mod_f_rb.php:1164 | Storno-/Termin-Ausdruck Firma | s_firm.TERMD | nein | mittel | Regel-Tabelle |
| 10 | models/mod_f_rb.php:1501 | Kinder-/Flex-Positionen aus Feld-Ausdruck | c_code CONTROL (max. 80 Zeichen) oder c_check.VFUNCTION bei `#` | ja | mittel | Strategy je Positionstyp |
| 11 | models/mod_f_rb.php:1520 | dto. | dto. | ja | mittel | dto. |
| 12 | models/mod_f_rb.php:1539 | dto. | dto. | ja | mittel | dto. |
| 13 | models/mod_f_rb.php:1558 | dto. | dto. | ja | mittel | dto. |
| 14 | models/mod_f_rb.php:1600 | dto. | dto. | ja | mittel | dto. |
| 15 | models/mod_f_rb.php:1619 | dto. | dto. | ja | mittel | dto. |
| 16 | models/mod_f_rb.php:2608 | Artikel-Flex-Formel | c_check.VFUNCTION (`$check['VFUNCTION']`) | ja | mittel | Calc-Service |
| 17 | models/mod_f_rb.php:3283 | Mengen-Flex-Formel | c_check.VFUNCTION | ja | mittel | Calc-Service |
| 18 | models/mod_f_rb.php:9640 | Steuer-Feld-Ausdruck (`#`-Präfix, SaferEval) | c_check (taxControlField) | ja | mittel | Steuer-Regel-Tabelle |
| 19 | models/mod_f_rb.php:9649 | Steuer-Bedingung (Split in `;`) | Steuer-CONTROL, ohne SaferEval | nein | hoch | Regel-Tabelle |
| 20 | models/mod_f_rb.php:9844 | Rabatt-Bedingung | Array aus Rabattregel (Index 7) | nein | hoch | Strategy (Rabatt-Regel) |
| 21 | models/mod_f_rb.php:9900 | Rabatt-Preis-Formel | Array aus Rabattregel (Index 8) | nein | hoch | Calc-Service |
| 22 | models/mod_assd.php:474 | Feldprüfung (Ausdruck, SaferEval) | c_check.VFUNCTION | ja | mittel | Validator-Klassen |
| 23 | lib/lib_settings.php:632 | Schubladen-Befehl wird ausgewertet und an Drucker geschrieben | c_code posd, CONTROL Pos. 66, Länge 46 | nein | mittel | Byte-Sequenz als Hex-Feld, kein eval |
| 24 | lib/accounting/XRechnung.php:1594 | BT-Code-Mapping (`@eval`, Fehler unterdrückt) | c_code zugferd, CONTROL | ja | mittel | Mapping-Tabelle (kein Ausdruck) |
| 25 | lib/fiscal/dsfinv_k.php:503 | MwSt-Satz (zusammengesetzt aus vat1–3) | c_code vat1–3 CONTROL, konkateniert | nein | hoch | Steuersatz-Tabelle (Satz, Gültigkeit) |
| 26 | lib/fiscal/dsfinv_k.php:588 | dto. | dto. | nein | hoch | dto. |
| 27 | lib/fiscal/dsfinv_k.php:619 | dto. | dto. | nein | hoch | dto. |
| 28 | lib/fiscal/dsfinv_k.php:708 | dto. | dto. | nein | hoch | dto. |
| 29 | lib/fiscal/dsfinv_k.php:1953 | dto. (Zuweisung `$w_vattemp`) | dto. | nein | hoch | dto. |
| 30 | lib/fiscal/dsfinv_k.php:1973 | dto. | dto. | nein | hoch | dto. |
| 31 | lib/fiscal/dsfinv_k.php:2772 | dto. | dto. | nein | hoch | dto. |
| 32 | lib/fiscal/dsfinv_k.php:2844 | dto. | dto. | nein | hoch | dto. |
| 33 | lib/fiscal/dsfinv_k.php:2868 | dto. | dto. | nein | hoch | dto. |
| 34 | lib/fiscal/dsfinv_k.php:2932 | dto. | dto. | nein | hoch | dto. |
| 35 | lib/fiscal/FiscalHu.php:106 | Steuer-Feld (Ungarn, `tax-hu`/`tax-other`) | c_code Gruppe `hungarynav`, CONTROL | nein | hoch | Steuer-Regel-Tabelle |
| 36 | lib/fiscal/FiscalHu.php:145 | Steuer lokal (`taxloc`) | c_code, CONTROL | nein | hoch | dto. |
| 37 | lib/fiscal/FiscalHu.php:156 | Steuer EU (`taxeu_hu`) | c_code, CONTROL | nein | hoch | dto. |
| 38 | controllers/s_guest.php:813 | Feldprüfung Gast | c_check.VFUNCTION (`$modify`) | ja | mittel | Validator-Klassen |
| 39 | controllers/s_guest.php:1034 | dto. | dto. | ja | mittel | dto. |
| 40 | controllers/s_guest.php:1214 | dto. | dto. | ja | mittel | dto. |
| 41 | controllers/s_guest.php:1902 | Matching-Ausdruck (`aamatch1`) | Property-Konfiguration | nein | mittel | Regel (Feld + Operator) |
| 42 | controllers/helpers/ImportMails.php:273 | Mail-Import-Regel | c_check.VFUNCTION | nein | hoch | Regel-Tabelle |
| 43 | controllers/CCalendarController.php:2346 | Notiz-Bedingung Kalender (note1) | c_code `note1` CONTROL | nein | mittel | Enum+match |
| 44 | controllers/CCalendarController.php:2355 | Notiz-Bedingung Kalender (note2) | c_code `note2` CONTROL | nein | mittel | Enum+match |
| 45 | controllers/api.php:2885 | Freiverkaufs-Menge (API) | c_code `freesale` CONTROL, `round(eval)` | nein | hoch | Calc-Service |
| 46 | controllers/m_letter.php:501 | Brief-Inhalt (PHP im Vorlagenfeld) | Vorlagen-CODE (Tabelle Report) | nein | hoch | Tpl (Blade/Twig, `{{ }}`-Variablen) |
| 47 | controllers/w_import2.php:172 | Modell-Klasse per `'get'.$datatype.'Model()'` | POST `w_import2` (Benutzereingabe), Allowlist nur in `loadFileAction` | nein | hoch | Match-Tabelle Tabellenname → Factory |
| 48 | controllers/w_import2.php:225 | Transformation der Importdaten | c_code `table`.CONTROL → c_check.VFUNCTION | nein | hoch | Transform-Klassen je Tabelle |
| 49 | controllers/m_internet.php:3066 | CRS-Summe (`#val`) | c_code crsimport, `substr` ab 10 | nein | hoch | Calc-Service |
| 50 | controllers/m_internet.php:3067 | CRS-Preis (`#val`) | dto. | nein | hoch | Calc-Service |
| 51 | controllers/m_internet.php:3124 | CRS-Summe | dto. | nein | hoch | Calc-Service |
| 52 | controllers/m_internet.php:3125 | CRS-Preis | dto. | nein | hoch | Calc-Service |
| 53 | controllers/m_internet.php:3378 | CRS-Summe | dto. | nein | hoch | Calc-Service |
| 54 | controllers/m_internet.php:3379 | CRS-Preis | dto. | nein | hoch | Calc-Service |
| 55 | controllers/m_internet.php:4871 | CRS-Summe (Formel `w_formula`) | c_code crsimport | nein | hoch | Calc-Service |
| 56 | controllers/m_internet.php:4872 | CRS-Preis | dto. | nein | hoch | Calc-Service |
| 57 | controllers/m_internet.php:4922 | CRS-Summe | dto. | nein | hoch | Calc-Service |
| 58 | controllers/m_internet.php:4923 | CRS-Preis | dto. | nein | hoch | Calc-Service |
| 59 | controllers/r_guest.php:510 | Report-Inhalt (PHP) | Report-Tabelle, Feld CODE, ohne SaferEval | nein | hoch | Tpl |
| 60 | controllers/export.php:1794 | NTAK-Kanal-Ausdruck | c_code `channelNTAK`, CONTROL | nein | hoch | Regel-Tabelle |
| 61 | controllers/export.php:1813 | Reservierungsstatus (konkateniert aus status1/2) | c_code status1+status2 | nein | mittel | Enum+match |
| 62 | controllers/export.php:1981 | Zahlart (`w_pay`) | c_code pay, CONTROL | nein | mittel | Enum+match |
| 63 | controllers/export.php:2039 | Ertrag (`w_income`) | c_code income+income2 | nein | mittel | Enum+match |
| 64 | controllers/export.php:2119 | Zahlart (`w_pay`, zweiter Export-Zweig) | dto. | nein | mittel | Enum+match |
| 65 | controllers/export.php:2165 | Ertrag (`w_income0`) | dto. | nein | mittel | Enum+match |
| 66 | controllers/a_reports.php:345 | Report-Inhalt (PHP, SaferEval) | Report-Tabelle, CODE (Level 99 zum Ändern) | ja | mittel | Tpl |
| 67 | controllers/a_reports.php:1151 | Mail-Report-Konfiguration | c_check.VFUNCTION | nein | hoch | Regel-Tabelle |
| 68 | controllers/a_mails.php:382 | Anhang-Inhalt (Mailvorlage, PHP) | Mail-Vorlage CODE | nein | hoch | Tpl |
| 69 | controllers/a_mails.php:440 | Mailtext (PHP) | Mail-Vorlage CODE | nein | hoch | Tpl |

Nicht zu den 69 gezählt: `lib/util/SaferEval.php:179` (eval im Wrapper selbst, nur Syntaxprüfung in `if(0){…}`) und `models/mod_baseassd.php:978` (auskommentiert).

Zeilen 7 und 22 zeigen die Inkonsistenz: derselbe `VFUNCTION`-Inhalt wird an einer Stelle mit, an der anderen ohne SaferEval ausgewertet.

Zeilen 47 und 48: Der POST-Tabellenname erreicht `eval` (47), obwohl die Allowlist in `loadFileAction` nur den Admin-Import-Pfad schützt. Bei Zeile 47 ist die Prüfreihenfolge im Code nicht vollständig gelesen.

---

## 5. Gruppierung der eval()-Muster

| Muster | Stellen (Nr. aus Kap. 4) | Anzahl | Neubau-Empfehlung |
|---|---|---|---|
| **A. Preis-, Rabatt- und CRS-Formeln** (`#val`, `PFUNCTION`, Rabatt, Freiverkauf) | 2, 3, 16, 17, 20, 21, 45, 49–58 | 17 | Ein `PriceFormula`-Service mit Variablen-Whitelist (`base`, `nights`, `persons`, `board` ...) und Ausdrucksparser (ExprLang). Preisregeln als strukturierte Tabelle (Typ + Parameter). Kein eval. |
| **B. Steuer-Zusammenbau** (`vat1–3`, `tax-hu`, `taxloc`, `taxeu_hu`, MwSt-Flags, XRechnung-Mapping) | 18, 19, 24–37 | 16 | Steuersatz-Tabelle mit Gültigkeitszeitraum und Land/Art. Mapping BT-Code → Feld als Tabelle. Konkatenation über mehrere Codezeilen abschaffen. |
| **C. Feldvalidierung über VFUNCTION/CONTROL** (`c_check`, Gastregeln) | 7, 10–15, 22, 38–40 | 11 | Validator-Klassen je Regel, Auswahl über Enum-Regeltyp. Für Admin-Eingaben Regel-Tabelle statt Code. `external`-Include entfernen. |
| **D. Storno-/Termin-Bedingungen** (`TERMD`) | 5, 6, 8, 9 | 4 | Regel-Tabelle (Tage vor Anreise, Prozent). Kein Ausdruck. Zusätzlich offen: Hat `TERMCH` (Gast-Schalter) im Neubau noch eine Bedeutung? |
| **E. Report-, Brief- und Mailvorlagen mit PHP-Code** (`CODE` in a_reports, a_mails, r_guest, m_letter) | 46, 59, 66, 68, 69 | 5 | Template-Engine (Blade/Twig) mit Platzhaltern. PHP-Code aus der DB ist der größte Einzelrisikopunkt, daher ersatzlos streichen. |
| **F. Import-Dispatch** (`w_import2` Modellname, Transform, ImportMails) | 42, 47, 48, 67 | 4 | Match-Tabelle Tabellenname → Factory und Transform-Klassen je Tabelle. Keine Funktionsnamen aus Eingaben. |
| **G. Kassen-, Export- und Drucker-Befehle** (`status`, `income`, `pay`, Schublade, NTAK) | 23, 60–65 | 7 | Enum+match für Status, Zahlart, Ertrag. Schubladenbefehl als Byte-Sequenz (Hex). |
| **H. Anzeige- und Bedingungsausdrücke** (Statusfarbe, Kalendernotiz, WCI) | 1, 4, 43, 44 | 4 | Enum+match bzw. ExprLang mit fester Variablenliste. |
| **I. Matching** (`aamatch1`) | 41 | 1 | Regel (Feld + Operator). |

Summe: 17 (A) + 16 (B) + 11 (C) + 4 (D) + 5 (E) + 4 (F) + 7 (G) + 4 (H) + 1 (I) = 69 Auswertungsstellen. Jede Nummer aus Kap. 4 ist genau einem Muster zugeordnet. Der SaferEval-Wrapper (`lib/util/SaferEval.php:179`) ist nicht mitgezählt.

Top-3 nach Anzahl: **A (Preis-/CRS-Formeln, 17)**, **B (Steuer-Zusammenbau, 16)**, **C (Feldvalidierung, 11)**.

---

## 6. Offene Punkte (aus dem Code nicht ersichtlich)

1. Produktive Werte der CONTROL-Ausdrücke: `vat1–3`, `status1/2`, `income/income2`, `pay`, `tax-hu`, `taxloc`, `taxeu_hu`, `channelNTAK`, `freesale`, `crsimport`, `housekstat`, `note1/note2`. Welche Ausdrücke laufen tatsächlich, nur Struktur, keine Kundendaten.
2. Bestand an `PFUNCTION`-Preisformeln (Anzahl, Muster) in `s_pricelist` und welche Variablen darin vorkommen.
3. Bestand an `TERMD`-Ausdrücken (Gast und Firma) und ob `TERMCH` noch benutzt wird.
4. Bestand an `c_check.VFUNCTION`-Einträgen (Anzahl, Typ `EX`, `external`-Pfade) und wer sie anlegt (Level 30 laut `docs/test-coverage/c_check.md`).
5. Report- und Mailvorlagen mit PHP-Code in `CODE`: Anzahl, Eigenbau gegenüber Standard, Editor-Berechtigung (Level 99 laut Doku). Entscheidet, ob Vorlagen migriert oder neu geschrieben werden.
6. Bedeutung der Prüftypen `CB` und `A` sowie `RANGE` und `ERRORP` in `c_check`.
7. Bedeutung von `c_code.DELETE`, `PUBLIC`, `c_code_d.CNT`, `PKEY` und `ABBR` (Anzeige, Sortierung, Zähler?).
8. Fachliche Bedeutung der Stornostaffel `cxl` (Codes `-1`, `00`, `01`, `03`, `07`, `14`, `21`, `45`, `99`): Stunden oder Tage, Prozent oder Betrag. Im Code nicht geprüft.
9. Anzahl der Codes je Gruppe in Produktion (nur Größenordnung), für die Migration.
10. Welche Länder-/Fiscal-Gruppen im Neubau nötig sind (Ungarn `hungarynav`/NTAK, Deutschland DSFinV-K, ZUGFeRD/XRechnung, Gutscheinanbieter `e_guma`). Das entscheidet über Umfang der Steuer-Muster B und G.
11. Ob der POST-Parameter `w_import2` (Tabellenname, Kap. 4 Nr. 47) vor Zeile 172 gegen die Allowlist geprüft wird. Der Pfad `loadFileAction` ist geschützt, der andere Zweig nicht vollständig gelesen.
12. Welche Sprachcodes produktiv genutzt werden (Seed nur `D`, `E`) und ob weitere Sprachen in `c_code_d` und `c_check_d` existieren.
