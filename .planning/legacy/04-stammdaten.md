# 04 – Stammdaten & Konfiguration (Kürzel MD)

Status: ENTWURF, wird abschnittsweise ergänzt (Stand 06.12.). Quellen: `/home/pi/pms-legacy` (nur gelesen).

## 1. Überblick

Das Alt-PMS hat **kein klassisches Stammdaten-Schema**, sondern ein generisches **Parametersystem** („ASSD“, aus dem Vorgänger PMS2/Windows), bei dem fast alles Konfigurierbare in wenigen Tabellen liegt:

| Tabelle | Rolle |
|---|---|
| `c_code` + `c_code_d` | generische Code-Listen (Combobox-Werte, aber auch ganze Fachstammdaten wie Verpflegungsarten, Garantien, Gästetypen, Konten, Raten-Codes, Kassenbuttons). Schlüssel `(POOL, FORM, FIELD, CODE)`; mehrsprachige Texte in `c_code_d` je `LANGUAGE`; Fachattribute stecken **gepackt in `CONTROL char(200)`** (Festbreiten-Offsets) |
| `c_check` + `c_check_d` | Feldvalidierung (Pflicht, Bereich, Listenprüfung, Ausdruck) inkl. Fehlertexte je Sprache und Feld-Defaults |
| `c_label` | **Labels/Überschriften/Masken/Sichtbarkeit je Feld und Sprache in der DB** (Mehrsprachigkeit der UI) |
| `c_number` (+ shared) | Nummernkreise |
| `c_genera` | globale Einstellungen (Key/Value: `FIELD`→`CODE char(80)`) |
| `c_pool` | Zuordnung Haus (ORG/FIRM) → Pool (überschreibt Labels/Checks/Nummern je Haus-Gruppe) |
| `c_user` | Benutzer, Sicherheitslevel, Einzelrechte |
| `c_autocode` | OLE-/Schnittstellen-Steuercodes („Control other applications“) |
| `s_article`, `s_article_p`, `s_pricelist`, `s_pmeta`, `s_suppli`, `s_unit`, … | echte Fachtabellen für Artikel/Preise/Lieferanten/Einheiten |

Alle Spaltennamen GROSS, `char`-Spalten mit Festlänge (`CODE char(15)`, `FIELD char(10)`!), Soft-Delete über `DELETE='Y'`, Sperre über `DISABLE='Y'`, Audit-Felder `USER/CDATE/WDATE`. Die Menüs „Reference Data“ (Menü 600) und „Settings“ (Menü 800) in `conf/production/menu/*.ini` sind die UI-Einstiege.

Beteiligte Dateien (bisher gelesen): `controllers/c_code*.php`, `c_number.php`, `c_user.php`, `models/mod_assd.php` (Klasse `CAssd` = Form-Layer: getCode/readCheck/readLabel/readNumber/getDefault/checkField), `models/mysql/mysql_c_codemodel.php`, `mysql_c_numbermodel.php`, `mysql_usermodel.php`, `lib/lib_settings.php` (`CSettings`), `conf/production/menu/*.ini`, `docker/pms-dev/sql/create_table_*.sql` (Schema), `custom/assd*.json` (126 DB-Update-Pakete mit Zeilen für `c_label`, `c_code`, `c_code_d`, `c_check`, `c_check_d`, `c_genera`, `c_number`, `a_reports`), `views/c_code_b*/list.phtml` (enthalten das CONTROL-Layout als JS).

## 2. Funktionskatalog (Teil 1: Parametersystem)

### F-MD-001 Generische Codepflege (`c_code`, Menü 840 „Combobox Lists“)
- Zweck: Admin pflegt beliebige Codelisten (POOL/FORM/FIELD/CODE), je Code Flags `DISABLE`, `DELETE`, `PUBLIC`, Bild (`IMAGE` mediumblob, base64-data-URI), CONTROL-Rohtext, Beschreibung je Sprache (`c_code_d.DESCRIPT char(40)`, `ABBR char(3)`).
- Rechte: `checkSecurityLevel(30)` (SECLEVEL >= 30), außer `showImage`.
- Ablauf: Liste/Grid (500 Zeilen/Seite, Sortierung nach beliebigem Schlüsselteil mit Folgesortierung), Suche mit Sprung auf Seite/Zeile, Add/Copy/Save/Delete in Transaktion; Beschreibungs-Datagrid wird als JSON gesendet und per `replaceDataset` ersetzt (nur wenn geändert); Copy kopiert Bild vom Original, wenn kein neues hochgeladen.
- Regeln: Duplikatprüfung auf Schlüssel beim Anlegen; Löschen löscht auch alle `c_code_d`-Zeilen; Bild löschbar per Checkbox; Änderungen am Feld `org` aktualisieren die Haus-Auswahl (`orgFirmList`). Variante `custom=1` arbeitet auf Array-Modellen (`W_CodeArray`) = Vorschau/Import aus `custom/*.json`.
- Quelle: `controllers/c_code.php:1-688`.

### F-MD-002 Gefilterte Code-Masken b1…b94 (Menü „Reference Data“)
Alle `c_code_bN` sind Kopien von `c_code` (je ~300–680 Zeilen, Copy&Paste!), die auf **ein FIELD** filtern und CONTROL in sprechende Felder zerlegen (Zerlegung im JS der View). Zuordnung (Menü-ID in Klammern):

| Maske | FIELD | Fachlich | Menü |
|---|---|---|---|
| b1 | `type*` (LEFT 4 = 'type') | Sondermahlzeiten-Typen („Special types of meals“) mit Artikelzuordnung + Preisgrid (Datum/Betrag/Währung) | 670 |
| b2 | `boardtype` | Verpflegungsplan („Meal plan“) | 668 |
| b4 | `regcode_ar` | Standard-Preisinformation je Anmeldecode („Default price information“) | 684 (Level 3) |
| b5 | `pos` | Zuordnung POS-Nummern | 679 |
| b6 | `rtype` (CODE 1..8) | Zimmerkategorien („Type of Rooms“) | 619 |
| b7 | `cmdcash` | Kassentasten-Definition | 686 (Level 3) |
| b8 | `posd` | POS-Definition (Kassen/Schubladen) | 6791 |
| b9 | `account` | Konten (Buchhaltung) | 687 (L3) |
| b91 | `atransact` | Buchungsvorgangstypen | 6871 (L3) |
| b92 | `guestcode` | Gästetypen | 6880 (L3) |
| b93 | `guarantee` | Garantien/Zahlungsgarantien inkl. Storno-/Raten-Restriktionen | 6882 |
| b94 | `ratecode` | Ratenpläne („Rate Plans“) | 6821 |

Alle: SECLEVEL-Prüfung (b92/b94 erben `CGuestController`), Add/Copy/Save/Delete/Search/Grid wie F-MD-001, Beschreibungen mehrsprachig, Duplikatprüfung, „msgbox920“ bei Suche ohne Treffer. Menü-`level` 2 bzw. 3 steuert Sichtbarkeit nach Benutzerlevel.

#### CONTROL-Layouts (Festbreiten-Offsets, 0-basiert, wie in `views/c_code_*/list.phtml`)
- **b2 boardtype** (len ~120): 0-5 `boardd1..6` (1 Zeichen, Wochentage/Flags je Verpflegungsart), 6-95 `type11..type65` (6 Gruppen × 5 Slots à 3 Zeichen: Sondermahlzeiten-Codes je Mahlzeit/Tag), 96-103 `article` (Artikel-Nr.), 104 `posboard2`, 105-108 `posboard1`, 109 `bmove`, 110-117 `article2`, 118 `n`, 119 `departext`.
- **b1 type\***: 0-7 `article`; Preise im Grid (separat).
- **b4 regcode_ar**: CODE = `regcode`(0-1)+`order`(3-7); CONTROL 0-7 `article`, 8-47 `info`, 48-49 `billit`, 50-55 `billtimes`/100.
- **b5 pos**: CODE 0-2 `pos1`, 4-6 `userpos`; CONTROL 0-2 `pos2`, 4-44 `info`.
- **b6 rtype**: 0-7 `article`, 10-11 `bed` (Betten), 12-31 `template1`, 32-51 `template2`, 52-59 `article2`, 62-81 `template3`, 84 `fill`, 85-184 `template4..8` (je 20 Zeichen; Templates der Auto-Zimmerzuteilung).
- **b7 cmdcash**: CODE 0-2 `cash`, 3-8 `pos`; CONTROL 0-7 `article`, 8-89 Bildpfad (auskommentiert, Bild in `IMAGE`), 90-93 `quantity`, 94 `tabprice`, 95 `invisible`, 96-101 `size1/2`, 102-109 `location1/2`, 110-117 `article2`, 118-133 `happyhour`/`happyhourt`, 134-140 `happyhourw`.
- **b8 posd**: 0-2 `possafe`, 3-35 `posw01..11` (je 3), 36-65 `drawer` (IP[:Port]), 66-111 `drawercmd` (PHP-Ausdruck für Schublade, wird per `eval` ausgeführt – siehe Schwächen), 112 `cardpay`, 113-118 `cardpay2`, 119 `stockwa`, 120 `norisauto`.
- **b9 account**: 0-32 `acc1..11` (je 3), 33 `acccounter`, 34 `acctype`, 35-42 `account`, 43-44 `atransact`, 45 `accrep`, 46 `jrefno_st`, 47-54 `account_d`, 55-60 `acgr`, 61 `aclist`, 62 `opentrans`, 63-77 `accc1..5`, 78-79 `vat` (Steuerschlüssel!), 80 `vatentry`, 81 `pay`, 82-89 `acgr2`.
- **b91 atransact**: 0-8 `inp1..9` (Eingabeflags), 20 `creditdeb`, 30-37 `account1`, 40-47 `account2`, 50 `openstatus`, 51 `blockno`, 52 `vatcalc`, 53-55 `inp10..12`, 56-58 `pos`, **59 = Zähler-Auswahl (3..6) für Rechnungsnummernkreis** (s_journal.php:~516).
- **b92 guestcode**: 0-1 `summaryorder`, 2-19 `color`, 21-38 `color_plan`, 39 `sum`, 49-50 `regcode`, 60-99 `template1/2`, 100-105 `sdays`, 106-113 `guarantee` (Vorgabe-Garantie), 114-115 `boardtype`.
- **b93 guarantee**: 0-2/3-5 `tpinad1d/termpinad1` … (3 Zahlungsfristen-/Terminpaare), 21-28 `jptype` (Zahlart-Artikel, nur Artikel mit `ST_PAYMENT='Y'` und PTYPE ∉ {4,5}), 29 `ccinput`, 30-39 `ruser04`, 40-43 `canceld1/cancelp1`, 44-53 `ruser02`, 54-61 `ratecode`, 62-67 `minlead/maxlead`, 68-95 `minstay/minstayth/maxstay/maxstayth`, 96-109 `cta/ctd` (Closed to Arrival/Departure), 110-116 `closedout`, 117-130 `maxpeople/minpeople`, 131-137 `termscxl`, 138-153 `canceld2..4/cancelp2..4` (Storno-Staffel: ab Tage vor Anreise → Prozent), Fallback 151-153 für `canceld1`.
- **b94 ratecode**: u. a. 100-105 `sdays` (weitere Details siehe Teil 2).

### F-MD-003 Code-Auflösung (`CAssd::getCode/getCodeList/getCodeDescript…`)
- Regel: erst `c_check` zum Feld lesen; ist Checktyp `IL/NL/CB` mit abweichendem `APOOL/AFORM/AFIELD`, wird dort gelesen, sonst `(POOL='',FORM='',FIELD=<field>)`. Zeilen mit `DELETE='Y'` gelten als nicht vorhanden; `DISABLE='Y'` nur nach `DIS_ERROR`. `getCodeWildcard` nutzt SQL-LIKE (`_`/`%`) und liefert den längsten Treffer. `getCodeWithFallback`, `getControlFieldFromCode`.
- **Wichtig für Neubau:** In allen Lesepfaden wird effektiv nur `POOL=''/FORM=''` gelesen – das Pool-Konzept ist bei Codes faktisch tot (Kommentar „Andreas field specific pool is missing!“).
- Quelle: `models/mod_assd.php:1012-1300`.

### F-MD-004 Feldvalidierung (`c_check`, Menü 860 „Field Validation“)
- Pro (POOL,FORM,FIELD): `NULLA` (N = Pflicht), `RANGE`+`CHECKTYPE`, Bereiche `AFROM/ATO` (char), `NFROM/NTO` (num), `DFROM/DTO` (Datum; Sonderwerte `*date` + Offset in Tagen, `*user`, `*cur`), Listenprüfung `IL` (muss in Liste), `NL` (darf nicht in Liste), `CB` (Combobox), `EX` (Ausdruck), `DIS_ERROR`, Fehlerfeld/-seite `ERRORF/ERRORP`, Fehlertext je Sprache in `c_check_d.ERRORM`.
- Ausdruck `EX`: `VFUNCTION` (PHP-Code aus DB, per `SaferEval` + `eval`) oder Altweg über c_code-Zeilen (CODE blank, '01'..'09' konkateniert) oder `external/...`-PHP-Datei mit Funktion.
- Defaults (`getDefault`): `ADEFAULT` (`*user`, `*cur`, `*date`+`NDEFAULT` Tage, abhängig von Hotelday-Offset `c_genera.hotelday` = Sekunden, Default 18000), `NDEFAULT`, `DDEFAULT`.
- Auswahl bei mehreren Treffern: FORM-spezifisch vor allgemein, Pool nur wenn Pool vorhanden (`selectCheck`).
- Quelle: `models/mod_assd.php:144-512, 1489-1640, 1860-1990`; `controllers/c_check.php` (noch nicht im Detail).

### F-MD-005 Labels in der DB (`c_label`, Menü 830)
- Schlüssel `(SECTION, POOL, FORM, FIELD, LANGUAGE)`; SECTION: `LA` Label, `FC` Formular-Caption (inkl. Fehler-/Messageboxen `msgboxNN`), `MU` Menü, `BC` Buttons u. a.; Felder `LABEL char(30)`, `HEADER char(40)`, `WIDTH/WIDTHFORM/HEIGHT`, `ALIGNRIGHT`, `FORMAT`, `MASK`, `INVISIBLE`, `DISABLED`, `CBO/CBOLIST`, `APPLYPROPS`, `ERRORM`.
- Wirkung: **steuert Layout und Sichtbarkeit jedes Feldes** (Breiten der Grids, ausblendbare Felder, Eingabemasken), nicht nur Text. Mehrsprachigkeit = je Sprachcode ein Datensatz; Sprachen: C, D, E, F, I, N, R, S (+ ""), einbuchstabig (`char(2)`), Dateien `lang/*.xliff` fast leer (<600 B) – die eigentlichen Texte liegen nur in der DB.
- Auslieferung/Update: `custom/assd*.json` (126 Pakete: 826 Label-, 343 Code-, 718 Code-Text-, 78 Check-Zeilen u. a.), eingespielt über `w_custom` (Menü 876 „Update Settings“).
- Quelle: `models/mod_assd.php:1762-1860`, `docker/.../create_table_c_label.sql`.

### F-MD-006 Nummernkreise (`c_number`, Menü 870)
- Schlüssel `(POOL, FORM, FIELD)`; `NNUMBER` (aktueller Zähler dec 20,6), `ANUMBER char(20)` (Schrittweite **oder** Tages-Zählstring `YYYYMMDDNN` + Statusmarker), `NNUMBER2` (Rechnungen mit Betrag 0 und Zahlung: `+50.000.000`, wenn `s_firm.INVNO_ST='Y'`), `NNUMBER3..6` + `SIGNATURE3..6` (Serien/Kettensignatur für fiskalische Rechnungsserien Normal/Storno × zwei Faktura-Typen; SHA1-Signatur via Chilkat bei `SIGCREATE`), `DELETE`.
- Bekannte Felder (FIELD): `reg` (Reservierungsnummer, s_reser), `guest` (Gast-Nr., optional zentral/„shared“), `debtor` (shared), `suppli`, `seminarid` (ANUMBER='S' Präfix), `journalno`, `pos-<pos>` (je Kasse: Rechnungsnummer + Tageszähler), `heating`, `duplicate`, `wcipdf`, `accexport`.
- Auflösung: Pool+Form → Form → global (`readNumber`, `getNumber`). `getNumber()` erhöht per `UPDATE nnumber=nnumber+incr` und liest danach (Transaktion, Rückgabe = neuer Wert). Gast-/Debitorennummern: Sperre über `c_lock` (LockHelper mit Retry ~10 s nur für `c_number`), danach `modRec`. Fehlerfall `s_reser` setzt `reg` per modRec zurück (Lücken möglich).
- Sonderregel Tageszähler (POS): `ANUMBER` = Datum+2-4 Stellen; erster Beleg des Tages setzt `YYYYMMDD01`; Zähler überläuft ins Datum (Bug), neuer POS beginnt mit UTC-Datum.
- Quelle: `controllers/c_number.php`, `models/mysql/mysql_c_numbermodel.php:106-170`, `controllers/s_journal.php:500-545`, `models/mod_bill.php:2655-2700`, `docs/test-coverage/invoicenumberhelper.md`.

### F-MD-007 Einstellungen (`c_genera`, Menü 810/873)
- Key/Value-Tabelle (`FIELD char(10)` → `CODE char(80)`), gelesen über `CSettings::readSetting($field)` (gecachtes Singleton; `reload()` nach Änderung). `false` bei unbekannt, Default `decimals`=2.
- Bekannte Keys (gelesen): `mark1/mark2` (Datumstrenner), `century`, `seconds`, `hours`, `date` (Datumsformat-Code → Text aus c_code `date`), `hotelday` (Offset s), `org`/`firm` (Standardhaus), `jdayno`, `aopenpos`, `rtex`, `audit2`, `rtype`-Optionen u. v. m. Zweite Maske „General Settings Supervisor“ (873) zeigt zusätzliche Keys.
- Zeitzone: pro Benutzer (`c_user.TIMEZONE`, Offset-Code oder IANA-Name) und pro Haus (`s_firm.TIMEZONE`); Speicherung der Zeiten in UTC (`gmdate`), Anzeige per `CSettings::formatDateTime`.
- Quelle: `lib/lib_settings.php`.

### F-MD-008 Pool Haus/Organisation (`c_pool`, Menü 872)
- `(ORG, FIRM, FIELD)` → `POOL char(6)`; ordnet ein Haus einem Pool zu, damit Labels/Checks/Nummern pro Poolgruppe überschrieben werden können; im `CAssd`-Konstruktor geladen. Quelle: `models/mod_assd.php:55-82`, `controllers/c_pool.php` (noch zu lesen).

### F-MD-009 Benutzerverwaltung (`c_user`, Menü 690)
- Listet nur Benutzer mit `SECLEVEL <=` eigenem Level (und gleicher `UNIT`, falls eigener UNIT gesetzt = Mandanten-/Gruppen-Trennung). **Keine** `checkSecurityLevel`-Prüfung im `initController`, nur über Menü-Level.
- Felder: `USERCODE`, Passwort, `LOCKUSER` (X=gesperrt, kein Login), `SECLEVEL` (0–100), `USERNAME`, `FIRSTNAME/LASTNAME/EMAIL/DEPARTMENT`, `LANGUAGE`, Standard-`ORG/FIRM`, `LIMITFIRM` (Liste erlaubter Häuser), `LIMITPATH`, `UNIT`, `POS`, `TIMEZONE`, `DASHBOARD`, `RDESIGNER` (Report-Designer), `UUSER01/02`, Flags `AUTODATES`, `FILTERTYPE`, `MSGSPOOL`, `AROOM/AROOMPLAN/AOPTIM` (Zimmerzuteilung), `NODRAGDROP`, `RESERCASH`, `R_FIRM` (X = Mehrhaus-Reporting/Hauswechsel), `U_ACCESS`, `U_VOID` (N = darf nicht stornieren), `U_POSSAFE` (Y = darf POS/Kassen wechseln, Zugriff Kassensturz), `U_PAY` (maximaler Zahlartenlevel; Artikel mit `U_PAY` > Benutzerwert nicht buchbar), `USEROWN` (X = nur eigene Datensätze ändern; Löschen nur < 60 min nach Anlage), `USERCHIO`, `RIGHTS01..09` (**invertiert**: `X/Y` = gesperrt/Button disabled: 01 Neu, 02 Bearbeiten, 03 Kopieren, 04 Löschen, 05 cmd1, 06 cmd2, 08 cmd3; 07 = Rechnungsbutton in Journal (`'O'` = erlaubt); 09 = Preisänderung erlaubt).
- Regeln: Anlegen/Ändern nur für Level ≤ eigener Level mit Prüfung `seclevelt` (Default 20): wer unter Schwelle ist, darf nur gleich-/höhere Level vergeben; sonst Fehler `seclevel1`. Passwortregeln über `c_check`-Feld `passwd2`. Zeitzonen-Plausibilität. Passwort-Hash: `password_hash(BCRYPT)` in `NEWPASSWORD`; Altverfahren `CODE1..3` (siehe Schwächen).
- Login: Benutzername/Passwort, SSO via Azure oder ADFS (Zuordnung über `EMAIL`), `LIMITFIRM` begrenzt erlaubte Häuser, Initialpasswort (= Benutzername) und Ablauf (`usercode3`-Tage) erzwingen Passwortwechsel (`needsNewPassword` 1/2); Demo-Benutzer 10/20/30… ausgenommen.
- Quelle: `controllers/c_user.php`, `models/mysql/mysql_usermodel.php:118-276, 715-830`, `controllers/CPMSAjaxController.php:205-256`, `lib/controls/lib_assdbuttonscontrol.php:365-420`.

## 2b. Funktionskatalog (Teil 2: Artikel, Preise, Steuern, Verpflegung, Haus, Sonstiges)

### F-MD-010 Artikelstamm (`s_article`, Menü 681; Variante `s_article2` Menü 6812 „Youth Hostel“)
- Zweck: alle abrechenbaren Leistungen (Zimmer-/Bettenarten, Verpflegung, Extras, Pauschalen, **Zahlarten**, Kassenartikel) als ein Stamm je Haus (`ORG`,`FIRM`,`ARTICLE char(8)`).
- Rechte: nur Menü-/Label-Sperre (kein `checkSecurityLevel` im Controller); Menü ist `org/firm`-umschaltbar (`setOrgFirmChangable(true)`).
- Felder (Auswahl): Bezeichnung in bis zu 4 Sprachen (`ARTD1` + `LANG2/ARTD2`, `LANG3/ARTD3`, `LANG4/ARTD4`; `ARTDS` Kurztext), `MATCH`, Gültigkeit `DFROM/DTO` und `WEEKS`, `DISABLE`/`DELETE`, `PTYPE` (Art; `A` = Arrangement/Pauschale, `0` u. a. = Zahlart, `4/5` ausgeschlossen als Zahlart-Auswahl), `ST_PAYMENT` (`Y` Zahlart/Zahlungsmittel, `A` Arrangement, leer Leistung), `ST_INCL` (`Y` Inklusiv-Paket, `Z` Splitt-Variante „DJH Bayern“), `PRICETYPE`, `INP_PR/INP_DI/INP_DE/INP_PRT` (Preis/Rabatt/Beschreibung/Preis-je-Zeit editierbar: `Y`, `X` = Preis fix gesperrt), `AR_ACCESS`, `AR_VOID`, `U_PAY` (Mindest-Zahlungslevel des Benutzers), `VAT char(2)` (Steuerschlüssel), `JTAX` (Altfeld, Satz wird zur Laufzeit aus Code `vat` bestimmt), `ACCOUNT_J` (Ertragskonto, Auswahl gefiltert auf Konten mit Kennung `ar` bzw. `ho` je Maske), `ARGR1..3` (Artikelgruppen), `STOCK/BALANCE/STAFF/ACTIVITY` (Lager, Saldo, Personal-Artikel, Aktivität mit `ACTMIN/ACTMAX/ACTSTAFF/ACTDOW`), `OVERNIGHTS` (Übernachtungen je Einheit, für Statistik/City-Tax-Basis), `GUESTP` (Y = gastabhängige Preise/Raten anwendbar), `PFLEX` (Preis wird in Reservierungs-Preisen `s_reser_pr` gemerkt), `INCMIN/INCMAX/INCFIX/WEEKDAY` (Pauschale nur für Mindest-/Höchstnächte, Fix-Nächte, festen Anreisetag), `BOARDTYPE/BOARDSTART` (Pauschale enthält Verpflegungsart; >2 Zeichen = „mit Anreise/Abreise“-Variante), `EAN` (Barcode), `ARTEXTRA`, `ARTSINGLE`, `INTERNAL`, `FIRSTDAY`, `INCL_ADD`, `ADDDAY`, `NEWCODE/NEWCODE2/NEWDATE` (Folgeartikel nach Code).
- Regeln: Duplikatprüfung `ORG+FIRM+ARTICLE`; bei `ST_PAYMENT='A'` wird `PTYPE='A'` gesetzt, bei leerem `ST_PAYMENT` `PTYPE=''` (Index-Kopplung); Konto wird beim Anlegen nicht übernommen; Splitprüfung: jeder Split-Artikel muss existieren (Fehler `arNN1`), bei abweichender `VAT` Fehler `arNN2` (ein Paket darf nur Artikel gleicher Steuer enthalten); `OVERNIGHTS` des Pakets muss Summe(Split-OVERNIGHTS × Q) entsprechen, außer `ST_INCL='Z'`; Übernachtungen in normalen Artikeln nicht erlaubt (`overn2`). Preisfelder „NaN“ → 0.
- `s_article2` blendet Hinzufügen/Kopieren/Löschen und mehrere Felder aus, filtert `ST_PAYMENT in ('', 'A')` und `STAFF='Y'` (Bug: Array-Kriterium als Bereich).
- Zusatz: EAN-Auflösung (`resolveEanCode`), Artikel-Combobox-Daten (`getArticleComboData`, sortierbar, Session `order`), Picker-Modus (Artikel aus anderen Masken wählen).
- Quelle: `controllers/s_article.php`, `models/mod_assd.php:2324-2440`, `docker/pms-dev/sql/create_table_s_article.sql`.

### F-MD-011 Pauschalen / Split-Artikel
- Ein Artikel kann bis zu 10 Teil-Artikel enthalten: `AR01..10` (Artikel), `Q01..10` (Menge, dec 5), `PR01..10` (Fixpreis; 0 = Preis aus Preisliste; Sonderwerte: `999999` = „Restbetrag“, `999000.01..999099.99` = „x % vom Paketpreis“), `DA01..10` (Tagesmuster, je Zeichen Vorlauftag, `char(9)`). Beim Rechnungsdruck wird die Steuer anteilig gesplittet (`invoiceSplitTax`, `SPLITPER`, `SPLITDISC` je Haus).
- Preisbildung Pakete → F-MD-018. Quelle: `controllers/s_article.php:865-880`, `models/mod_f_rb.php:8830ff`.

### F-MD-012 Folge-Artikel (`s_article_p`)
- Je Artikel + `NEWCODE` (2 Zeichen) Liste `CODE char(5)` → `ARTICLE_N` (Artikel, der bei Wahl dieses Codes/Merkmals statt des Ausgangsartikels gebucht wird; z. B. Kinderstaffel/Altersklassen). Grid-Pflege im Artikelformular (`article_p_save`: ersetzt komplett, wenn geändert). Quelle: `controllers/s_article.php:882-930`.

### F-MD-013 Preisgrid je Artikel / Preisliste (`s_price`, Menü 682; `s_pricelist`)
- Struktur: Treppenfunktion je Artikel: Zeilen `(ORG,FIRM,ARTICLE,PRICEDATE)` mit `PRICEA dec(10,2)`, `PRICEC` (Währung char 4), optional `PFUNCTION` (PHP-Formel, s. F-MD-015). **Gültiger Preis = Zeile mit größtem `PRICEDATE <= Stichtag`** (`getPrice`: `ORDER BY PRICEDATE DESC LIMIT 1`; Datum leer → `0000-00-00`). Es gibt kein Ende-Datum; eine Zeile gilt, bis eine neuere kommt.
- Pflege: im Artikelformular als Grid (Diff gegen Bestand: nur neue/gelöschte Zeilen werden geschrieben, Schlüssel `Datum+Preis+Währung`), oder als Einzelmaske `s_price` (Add/Copy/Save/Delete mit Duplikatprüfung `Artikel+Datum`). Preis-Vorschau je Datum (`pricePerDate`, Menge 9999 = Übernachtungen).
- Währungsumrechnung: `CAssd::exchange` über Code `exchange` (Schlüssel = 2 Währungen à 4 Zeichen; CONTROL: Operator `D`/`M`, Kurs 13 Zeichen, Rundung) und `exchangeDouble` (Preiswährung → Hauswährung `c_genera.currency` → Rechnungswährung); HUF auf 0 Stellen gerundet.
- Quelle: `controllers/s_price.php`, `models/mysql/mysql_s_pricelistmodel.php:102-123`.

### F-MD-014 Preisperioden / Saisons („Meta Prices“, `s_pmeta`, Menü 6820)
- Saison-Eingabe: Periode `FROM..TO` (TO leer = offen), `PRICEA/PRICEC`, optionale `PFUNCTION`, Wochentagsmaske `WEEKLY char(7)` (`Y` je Mo..So) und Sondertage `SDAYS char(7)` (Tagestypen aus `s_days`: Feiertage/Ferien/Messe, je 1 Zeichen).
- Regel („CPMeta::children“, nach jedem Add/Save/Delete): für alle Tage von der frühesten Periode bis Tag nach der spätesten wird ein Tagespreis ermittelt in Rang-Reihenfolge, spätere überschreiben frühere: (1) Perioden ohne Wochentag/Sondertage, (2) nur Wochentag, (3) nur Sondertag (Tagestyp-Zeichen in `SDAYS`), (4) Wochentag+Sondertag. Aus der Tagesreihe wird `s_pricelist` neu geschrieben, **nur Tage mit Preiswechsel behalten eine Zeile**; nicht mehr benötigte Zeilen werden gelöscht (`nStatus=1`) oder `DELETE='Y'` markiert. Preisformel-Zeilen behalten ihren Preis, außer „Preis überschreiben“ (`priceow`) oder Neuanlage; manuell geänderte Preise außerhalb der Periode bleiben.
- Schwächen: Überlappung gleicher Art ohne `ORDER BY`; offene Periode wird nur bis zur spätesten Startperiode geschrieben; letzte Periode löschen löscht gesamte Preisliste; SQL per String-Konkatenation. Quelle: `models/mod_pmeta.php`, `controllers/s_pmeta.php`, `docs/test-coverage/cpmeta.md`.

### F-MD-015 Preisformeln / Yield-Management (`PFUNCTION`, `s_price::yieldManagement`)
- Button „Yield“ ruft `CMprice::updateAllPrices()`: lädt alle Preiszeilen ab heute mit nichtleerer `PFUNCTION`, wertet den **in der DB gespeicherten PHP-Code** per `eval(SaferEval::checkScript())` aus (Variablen u. a. `$n` = Tage ab heute, Zugriff auf `$this->a_free/a_all/a_freea` = freie/gesamte/Kontingent-Betten je Zimmertyp (aus `Cf_freebeds`, wenn Code `pricefile` Flag Y) und `$sdays` = Sondertagstyp der nächsten `sdays2` (max. 1500) Tage). Ergebnis zwischen −99999 und 999999 wird auf 2 Stellen gerundet und bei Änderung gespeichert (`CDATE` neu). Fehler → `CError` / Datei `logs/pricefunctionlog.txt` (anzeigen/leeren über `priceLog`, `checkPriceLog`, `deletePriceLog`). Mitgelieferte Formelbibliotheken: `lib/yield_plain.php` (liest xlsx mit Datum/Artikel/Preis; Pfad aus Code `yield/xlsfile`), `external/*/yield_*.php` (kundenspezifisch, nicht im Repo).
- Danach werden alle Arrangements (`PTYPE='A'`) neu bepreist (F-MD-016). Laufzeitlimit auf 600 s angehoben. Auslösung auch automatisch (Cron, siehe Abschnitt 4).
- Konkurrenzpreise (`getCompetitionPrice`): HTTPS-Abfrage eines externen Preisdienstes (Zugangsdaten im Quelltext hartkodiert – **nicht übernommen**).
- Quelle: `models/mod_price.php:1-200`, `controllers/s_price.php:396-445`.

### F-MD-016 Paketpreis-Automatik (`updateAutoPackagePrice`)
- Für jeden Artikel mit `PTYPE='A'` und `AR01<>''`: Paketpreis je Tag = Σ(`Q` × Preis des Split-Artikels an diesem Tag), wobei `PRn>0` Fixpreis sticht. Ohne Tagesmuster: aus den Preiswechseltagen der Split-Artikel (`getSplitPrices` zwischen gestern und `maxdays`); mit `DAn`: je Paket-Starttag über die Folgetage (Vorlauftag je Zeichen, Menge wird auf `Q`-Tage verteilt `Q/Tage × Preis(Tag+Vorlauf)`).
- Zeilen mit `USER='*PMS'`; zunächst Vormarkierung `*Dddhhmmss`, am Ende nicht berührte Zeilen gelöscht; nur Tage mit Preiswechsel gespeichert; Währung = Hauswährung. Quelle: `models/mod_price.php:285-388`.

### F-MD-017 Preisermittlung je Rechnungs-/Journalposition (Kernregel, `CF_rb::invoiceGetPrice`)
Reihenfolge für einen Artikel an Leistungsdatum `JBEN_DATE` (leer = Anreisetag):
1. `INP_PR='X'` und Preis ≠ 0 → unverändert.
2. Gemerkter Preis auf Reservierungs-Preisen (`s_reser_pr`, gleicher Artikel+Tag, nicht berechnet) und Artikel `INP_PR='Y'`/`INP_PRT` → dieser Preis.
3. Sonst Listenpreis (F-MD-013), umgerechnet in Rechnungswährung. Existiert keine Preiszeile → 0 (außer „US sales tax“-Zeilen).
4. Nur wenn `Artikel.GUESTP='Y'` und nicht Kasse (`s_cash`): Preismodifikatoren in Prioritätskette, erster Treffer gewinnt:
   a) Gast-/Kundenpreis `s_guest_p` (Gast = `GUEST_R` der Reservierung, Artikel, gültig ab `PRICEDATE`) mit `JDISCOUNT≠0` und **neuer als eine am Gast hängende Rate** (`*rate`-Eintrag);
   b) Ratenplan des Gastes (`*rate` → `X$<ratecode>` in `s_guest_p`);
   c) Rate aus der **Garantie** der Reservierung (Garantie-CONTROL 54-61 → `ratecode`, muss als Code existieren);
   d) Gästetyp (`guestcode` des Gastes bzw. der Reservierung → Pseudo-Gast `X#X<guestcode>`);
   e) kein Treffer: ist `INP_DI='N'` und Setting `guestpr`/`boardtypea` beginnt mit `D`, wird `JDISCOUNT` auf 0 gesetzt.
5. Anwendung eines Treffers (`invoiceGetGuestDiscount`): Rabatt = `JDIS<wochentag 1-7>` falls ≠0 sonst `JDISCOUNT`; Sondertag-Raten `JDISA..F` überschreiben, wenn der Tagestyp des Datums (`s_days`, sonst `getCustomDays`) an Position 0-5 der `SDAYS`-Maske (6 Zeichen aus Rate bzw. Gästetyp bzw. Gast-`SDAYS`) steht. Modus je Zeile `GUESTPR` (leer → Setting `guestpr`): `D` = Prozent-Rabatt in Spalte `JDISCOUNT` (nur −9,99..99,99 %), `P` = Eintrag ist neuer Preis, `V` = absoluter Abzug (`PRICEA − JDISCOUNT`), sonst = Preis × (1 − Rabatt/100) gerundet mit `roundx` (3 = immer abrunden, via `floorToCents`) bzw. `roundd`.
6. Position: `AMOUNT = round(SQUANTITY × PRICEA × (1 − JDISCOUNT/100), roundd)`; `JTAX` aus F-MD-019; `JSUBTYPE` 1 normal / 2 Nicht-Übernachtung / 3 Pauschale mit Teilen; `OVERNIGHTS` aus Artikel bzw. Zimmerbelegung (`roomjourna`, `pax<n>`-Räume).
- Quelle: `models/mod_f_rb.php:8461-8830`, `models/mod_journal.php:120-200`, `models/mysql/mysql_s_guest_pmodel.php` (nicht gelesen).

### F-MD-018 Ratenpläne (`ratecode`, Maske b94, Menü 6821)
- Ein Ratenplan ist ein Code (`FIELD='ratecode'`) mit Beschreibungen + **Preisgrid** (`s_guest_p` mit `GUEST='X$<code>'`): je Artikel Rabatt/Preis `JDISCOUNT`, je Wochentag `JDIS1..7`, je Sondertag `JDISA..F`, Modus `GUESTPR`, gültig ab `PRICEDATE`, Haus-Ziel `ORGC/FIRMC`; CONTROL 100-105 `sdays` (6 Zeichen = Reihenfolge der Sondertagstypen). Funktionen: Neu/Kopie (`copyRate` für anderes Datum)/Löschen je Datum+Gast (`delRatePerDateAndGuest`), Mehrhaus-Verteilung (org/firm-Auswahl), `i_dates` (Datumsauswahl), Zusammenfassung (`summary`).
- Lesezugriff `CGuestsManager` (`getRates`, `createRate`, `changeRate`, Rate-Pool-Cache). Quelle: `controllers/c_code_b94.php`, `models/mod_guestsmanager.php`.

### F-MD-019 Steuersätze (Code `vat`)
- Kein Steuertabelle: Code `vat` mit CODE = `<2 Zeichen Schlüssel>` (Grundsatz) und zusätzliche Zeilen `<VV><YYYY><MM><DD>` (**ab Datum gültige Sätze**, aufsteigend, die letzte mit Datum ≤ Leistungsdatum gewinnt); CONTROL 0-3 = Satz × 100 (z. B. `0700`), CONTROL 10-75 = Text für Netto-Ausweis (`netTax`). Weitere Codes: `vat2`, `tax`, `ltax`/`LTAX1..7` je Haus (Ortstaxe, s. s_firm), `taxsplit`.
- Quelle: `models/mod_f_rb.php:8304-8347`.

### F-MD-020 Garantien (`guarantee`, Maske b93, Menü 6882)
- Garantie = Zahlungsgarantie **und** Tarifbindung der Buchung. CONTROL-Layout siehe F-MD-002. Wirkung: Vorbelegung von `RUSER04/RUSER02` der Reservierung, Kreditkartenpflicht (`ccinput` Y), Zahlart-Artikel `jptype`, 3 Anzahlungs-Fristenpaare (`tpinad*d` Tage, `termpinad*` Prozent), Storno-Staffel (bis 4 Stufen Tage/Prozent, `termscxl`), Rate (`ratecode` → Preisermittlung), Buchungsrestriktionen (`minlead/maxlead`, `minstay/maxstay` (+`th` Schwellen), `cta/ctd`, `closedout` (in Anführungszeichen: Preis/Verkauf gesperrt), `minpeople/maxpeople`, `restrict*`), Kalender-Preisspalten je öffentlicher, nicht gesperrter Garantie ohne `closedout`.
- Quelle: `controllers/c_code_b93.php`, `views/c_code_b93/list.phtml:32-67`, `models/mod_assdbuttons.php:90-112`, `controllers/CCalendarController.php:715-740`, `controllers/s_reser.php:1170-1180`.

### F-MD-021 Gästetypen (`guestcode`, Maske b92, Menü 6880) und Gästekategorien
- Code je Gästegruppe (Einzel, Gruppe, Schule, Firma …). CONTROL: Sortierung in Summenzeile, Farbe/Planfarbe (18 Zeichen), Summenflag, `regcode`, Zimmer-Template 1/2, `sdays`, Standard-Garantie (106-113) und Standard-Verpflegung `boardtype` (114-115) – beide Vorbelegung bei Reservierung (`readMealplan`). Gästetyp-Preise über `s_guest_p` mit Pseudo-Gast `X#X<code>` (F-MD-017 d).
- Quelle: `controllers/c_code_b92.php`, `views/c_code_b92/list.phtml:383-392`, `models/mod_reservation.php:2455-2475`.

### F-MD-022 Verpflegung (Stamm): Verpflegungsplan, Sondermahlzeiten, Artikelbindung
- `boardtype` (b2): Code = Verpflegungsart (2 Zeichen, z. B. Frühstück/HP/VP); CONTROL `boardd1..6` (6 Mahlzeitenslots, 1 Zeichen Kennung), `typeNM` (5 Gruppen × 6 Slots × 3 Zeichen: Sondermahlzeit-Typ je Slot/Tag-Position), `article`/`article2` (Artikel, der die Verpflegung abrechnet), `posboard1/2` (POS-Zuordnung), `bmove`, `departext`.
- `type*` (b1): Sondermahlzeiten (vegetarisch, vegan, Allergie …) mit eigenem Artikel und **eigenem Preisgrid** (Datum/Betrag/Währung, nur in Maske).
- Artikel mit `BOARDTYPE`/`BOARDSTART`: Pauschalen erzeugen Mahlzeiten (`inclboard`, `boardcreate` A = täglich, B = mit Anreise/Abreise-Logik); Mahlzeitenstände je Tag in `s_reser_bo` (Reservierungsseite) und `s_breakfast` (`IDENT`, `POSITION`, `REGDATE`, `QUANTITY`); Auswertung `CMeals::getGridData` (Küchenliste, 3 Sortierungen, summiert/geteilt je Mahlzeitentyp und Gästecode) – gehört zu Kalender/Tagesübersicht.
- Quelle: `controllers/c_code_b1.php`, `c_code_b2.php`, `views/c_code_b2/list.phtml:69-111`, `models/mod_reservation.php:1600-1650`, `models/mod_meals.php`.

### F-MD-023 Zimmerkategorien (`rtype`, Maske b6, Menü 619)
- CODE 1..8; Beschreibung, Standardartikel (Zimmerpreis, 52-59 `article2` Zweitartikel), Bettenzahl (`bed`), Füll-Art (`fill`), bis 8 Zuteilungs-Templates (Auto-Zuteilung). Zusätzlich `rtype2` u. a. Codes. Verbindung zur Zimmerliste `s_room` (andere Analyse). Quelle: `controllers/c_code_b6.php`, `views/c_code_b6/list.phtml:52-63`.

### F-MD-024 Kasse/POS-Stamm (b5 `pos`, b7 `cmdcash`, b8 `posd`)
- `pos`: Zuordnung POS-Nr. (Kasse) ↔ Benutzer-POS; `posd`: Kassen-/POS-Definition (Safe-Zuordnung `possafe`, Weiterleitungen `posw01..11`, **Kassenschublade per IP/Port + Befehl** (`drawercmd` PHP-Ausdruck, `CSettings::openDrawer` → `fsockopen` + `eval`), Kartenzahlung, Lagerabbuchung `stockwa`); `cmdcash`: Kassentasten (Artikel, Menge, `tabprice`, unsichtbar, Größe/Position, Happy-Hour-Fenster `happyhour/-t/-w`, Bild). Zugehörige Buchhaltung (Konten b9, Buchungstypen b91, Zählerwahl) → Bereich Abrechnung, hier nur Stammdatenseite. Quelle: `controllers/c_code_b5/b7/b8/b9/b91.php`, `lib/lib_settings.php:607-640`.

### F-MD-025 Einheiten (`s_unit`, Menü 628 „Web Group Booking“)
- „Vermietbare Einheit“ für die Web-Gruppenbuchung: `UNITID`, Namen/Beschreibung 2-sprachig (HTML), `ROOMS` (Zimmerliste, eine je Zeile), `GMIN/GMAX/LMAX` (Gruppengröße/Leiter), `TEMPLATE`, `ROOMIGNORE`; Sperrtage/Notizen je Datum in `s_unit_quota` (Session-gepuffert bis Speichern); Verfügbarkeitsrechnung `unit_gridAction` aus Zimmergültigkeit, Schließzeiten und Belegung. (Hinweis: „Einheiten“ ist hier **keine** Maßeinheit.) Quelle: `controllers/s_unit.php`, `docs/test-coverage/s_unit.md`.

### F-MD-026 Lieferanten (`s_suppli`, Menü 6881)
- Adressstamm (NAME1/2, Anschrift, Telefon/Fax/E-Mail, Bank/IBAN/BIC, `ABC`, `AUTOPAY`, `DUEDAYS`, Memo, 8 freie Felder `USER0x/1x`). Nummer rechtsbündig 8 Zeichen, vergeben aus Nummernkreis `s_suppli/suppli` (ANUMBER = Schrittweite); `copySuppliNumber` schlägt Nummer beim Kopieren vor. Verwendet als Besteller für Aktivitäten (`s_attract.SUPPLI`) und für Anhänge (`m_auto`). Quelle: `controllers/s_suppli.php`, `models/mod_supplier.php`.

### F-MD-027 Aktivitäten & Reiseprogramme (`s_attract` Menü 6883, `s_attrpack` Menü 6884)
- Aktivität: Beschreibung, Weg, Start/Ende/Fahrtzeit, Lieferant, Artikel, `BOARDSLOT` (belegt Mahlzeit), Gruppengröße/-zeiten, `PAYGRP`, `ORDER` (Bestellung an Lieferant), `VOUCHER`, Farben, `DISABLE`. Löschen verweigert, wenn Reservierung/Paket sie nutzt. Paket („Reiseprogramm“): `PACK`, Artikel, `MAXNUM`, Farben + Ereignisse je Tag (`s_attrpack_event`: Aktivität, `DAYINDEX`, Zeiten). Dialoge `m_attrpack` (Aktivitäten auswählen, Max-Anzahl) und `m_pack_sel`. Zugriff über Repositories (`EventTypeRepository`, `EventPackageRepository`). Quelle: `controllers/s_attract.php`, `s_attrpack.php`, `m_attrpack.php`, `m_pack_sel.php`, `models/mod_event_type.php`.

### F-MD-028 Update Items/Prices (`w_items`, Menü 683, Level 20)
- Export/Import von Artikeln (+`s_article_p`), Preisen, Lieferanten und Gästen (`r_guest`) zwischen Systemen: `loadItems` (Zeitraum nach `WDATE/CDATE`) → Session-Staging-Arrays → JSON-Export/-Import (`loadItemsFromJson`, `getItems`) → `updateItems` schreibt (Ersetzen je Schlüssel, `DELETE='Y'` löscht). Quelle: `controllers/w_items.php`, `docs/test-coverage/w_items.md`.

### F-MD-029 Update Settings (`w_custom`, Menü 876; Level 20/30)
- Export von Einstellungen eines Zeitraums/Benutzers (`c_genera`, `c_label`, `c_code`(+`_d`), `c_check`(+`_d`), `c_number`, `c_pool`, `c_autocode`, `a_reports`) als JSON, Import mit Vorschau und je-Tabelle-Auswahl; importierter Report-Code wird vorab geprüft (`checkImportedReportCode`). Das ist der **Konfigurations-Rollout-Mechanismus** (126 mitgelieferte Pakete `custom/assd*.json`). Quelle: `controllers/w_custom.php`.

### F-MD-030 Steuerung externer Anwendungen (`c_autocode`, Menü 874)
- Tabelle `(OLETYPE, OLECMD, OLESUBTYPE)` → `OLECODE` (Text/Skript, z. B. E-Mail-Einrichtung 90/2); Add/Copy/Save/Delete, Level 30. Altlast aus PMS2/OLE; Copy/Save prüfen gegen falsches Modell (c_pool). Quelle: `controllers/c_autocode.php`, `docs/test-coverage/c_autocode.md`.

### F-MD-031 Haus/Firma (`s_firm`, Menü 610 „Hostels/Hotels“)
- Mandantenstruktur: **ORG (3) = Organisation/Kette, FIRM (3) = Haus**; Installation/Kunde = `$_SERVER['CN']` (je Kunde eigene DB). Bearbeiten Level 20, **Anlegen/Kopieren/Löschen Level 80**.
- Felder (Gruppen): Adresse/Ansprechpartner/Bank (`ADDR1-4`, `PERSON1/2`, `PHONE`, `EMAIL`, `BANK*`), `HOUSETYPE` (Code `housetype`, CONTROL 0-14/16-30 → `HOUSETYPE1/2`; Pos 4 der Typ-2-Kennung steuert erlaubte `HOSTELBEDC`), Kontingent (`QUOTA_ST`, `QUOTA_NO`), Buchungsoptionen (`BOOKROOM`, `SEARCHG`, `MATCHDEF`, `MATCH2ST`, `AUTOREFR`, `ST_EXPERT/SPARE/ALLROOM`), Zahlungs-/Stornoregeln als Hausvorgabe (`TPINAD1-3D`/`TERMPINAD1-3`, `CANCELD/W/D1-3/P1-3`, `EXPIRED/2`, `CONFD`, `REMINDDAYS`), Check-in/-out-Zeiten (`CHECKINH/M`, `CHECKOUTH/M`), Nachbarhäuser (`NB*`), Kinderaltersklassen (`CHILDC1-7`) und deren Steuer/Ortstaxe-Artikel (`LTAX`, `LTAX1-7`), Konten (`ACCOUNT_C/P/CA/S/D`), Rechnungsnummer-Variante (`INVNO_ST`), Signatur (`SIGCREATE`), Währung (`CURRENCY`), Zeitzone (`TIMEZONE` IANA, Pflicht gültig; `TIMEOFFSET`), POS-Defaults (`ASSDPOS_ST/NO/DR`), Splitt-Optionen (`SPLITPER/DISC`), `ORGC/FIRMC` (zentrales Gäste-Haus für firmenweiten Gästestamm), Farben, 5 Textblöcke, freie Felder `FUSER01-25`.
- Regeln: `QUOTA_NO` rechtsbündig auf 10 aufgefüllt; `HOSTELBEDC` muss zum Haustyp passen (`hostelbedl`-Check); Hauswechsel-Liste wird nach Änderung neu gebaut. Bug: `housetype2` wird beim Anlegen mit 15, beim Speichern mit 14 Zeichen aus CONTROL geschnitten.
- Quelle: `controllers/s_firm.php`, `docker/.../create_table_s_firm.sql`.

### F-MD-032 Haus-Auswahl (`m_firm`)
- Read-only Dialog: Liste der Häuser einer Organisation (`org` aus GET, ohne Beschränkung auf die eigene!), gefiltert auf `c_user.LIMITFIRM` (Substring-Match), Sortierung/Suche. Fehler: Suche ignoriert LIMITFIRM. Quelle: `controllers/m_firm.php`.

### F-MD-033 Passwort ändern (`m_password`, im Menü „Reservation“)
- Eigenes Passwort ändern: Prüfung Benutzer = Sitzungsbenutzer + aktuelles Passwort (bcrypt oder Legacy-Codes), neues ≠ aktuelles, Regel optional über `c_check m_password/usercode3`; Zwangswechsel (`needsNewPassword` 1 = Passwort gleich Benutzername, 2 = abgelaufen nach `usercode3` Tagen) nur im Browser erzwungen. Quelle: `controllers/m_password.php`, `docs/test-coverage/m_password.md`.

### F-MD-034 Menüs und Menü-Berechtigung
- Menüstruktur aus `conf/<env>/menu/*.ini` (`main.ini` Hauptbereiche Reservation, POS/Accounting, Reports, Reference Data, Maintenance, Settings, Help; je Eintrag `pmskey` = Label-Schlüssel `menuNNN`, `controller`, `action`, `level` (2 = Menüeintrag, 3 = Reiter innerhalb der Maske, **kein Sicherheitslevel**), `icon`). Menütext je Sprache aus `c_label` (SECTION `MU`).
- **Berechtigung je Menüpunkt:** Label `MU/menuNNN` mit `APPLYPROPS='Y'`: `INVISIBLE='Y'` sperrt für alle, sonst sperrt, wer `strpos(FORMAT, <eigenes SECLEVEL>)` findet (FORMAT = Aufzählung gesperrter Levels). Geprüft beim Controller-Aufruf (`CPMSAjaxController` ~Zeile 335-380; Ausnahme: `s_reser` darf bei Recht auf `s_cash` Kassen-Aktionen). Zusätzlich harte Prüfungen `checkSecurityLevel(n)` in einzelnen Controllern: 20 (c_genera, s_firm-Ändern, w_items, w_custom, w_tse*, fairmas), 30 (c_code, c_check, c_label, c_number, c_pool, c_autocode, c_genera-list, w_*), 80 (s_firm anlegen/löschen, posCookie), 99 (a_builder, w_fiscales).
- Quelle: `models/mod_menu.php`, `controllers/CPMSAjaxController.php:305-385`, `conf/production/menu/*.ini`.

### F-MD-035 Rechte-Modell (Zusammenfassung)
- Ebenen: (1) `SECLEVEL` 0-100 pro Benutzer; (2) Menü-Sperre über Label-FORMAT (F-MD-034); (3) Einzelrechte `RIGHTS01-09`, `U_ACCESS`, `U_VOID`, `U_POSSAFE`, `U_PAY`, `USEROWN`, `R_FIRM`, `AROOM*`, `NODRAGDROP` (F-MD-009); (4) `LIMITFIRM` (erlaubte Häuser, Login-Prüfung per Substring) und `UNIT` (Teilmandant: Benutzer sehen nur gleiche UNIT); (5) Feld-/Button-Sperre über c_label `INVISIBLE/DISABLED`; (6) Haus-/Kunden-Flags in `hotels.ini` (F-MD-036). Keine Rollen/Gruppen, keine Permission-Tabelle; Rechte sind in vielen Controllern verstreut (grep `getUserData()['RIGHTS`).

### F-MD-036 Kunden-/Haus-spezifische Schalter (`conf/<env>/hotels.ini`)
- INI-Abschnitt je Kunde/Haus (`[<CN>]`, `[<ORG>]`, `[<ORG-FIRM>]`): `cardsForFutureDates`, `invoicePositionQuantity` (1 = YHA, 2 = Nordmark), `sharedGuests` (Gäste firmenweit), `sharedUsers`, `noQuickres`, `m_internetCustomGuests`, `marketCode`, `ccUser`, `allUser` (RUSER05 automatisch füllen), `automaticBedFiller`, `legacyPassword`, `contrast`. Konfigurationsabweichungen pro Kunde stecken also in Dateien statt Datenmodell – im Neubau als Haus-/Mandanten-Einstellungen führen.

### F-MD-037 Integrations- und Funktionsparameter in `c_code` (CONTROL)
Viele Funktionsschalter und **Schnittstellen-Zugangsdaten** liegen als Codes in `c_code` (FIELD + CODE, Wert im CONTROL, Trenner `,` oder `;` oder Festbreite). Häufig gelesene FIELD (Anzahl Zugriffe): `accexport`(79), `rtype`(55), `account`(44), `regcode`(32), `posd`(27), `expfin`(25), `in_status`(24), `accexportk`(24), `germany`(22) `letter`(21), `guestcode`(21), `hungary`(20), `email`(20), `atransact`(20), `in_error`(18), `feratel`(18), `dsfinv_k2`(18), `warning`, `subject`, `adfs`, `scandoc`, `hungarynav`, `exchange`, `czech`, `visitdata`, `pos`, `boardtype`, `vat2`, `ofs`, `is_reser`, `datev`, `card_error`, `azure`, `austria`, `spain`, `poland`, `italy`, `belgium`, `kertos`, `wci_direct`, `stripecfg`, `payone`, `hubspotcrm`, `sms`, `sftp`, `imap`, `iarchive`, `fiskaly`, `tbai`, `orsys`, `omnitec`, `vectron`, `gastrofix`-nahe, `aiapi`, `dayview`, `housek*`, `semcode/semstatus/semuser01-10` (Seminare), `usermemo`, `yield`, `pricefile`, `prseclevel`, `scanmap`, `regmap`, `nationmap`, `weekday`, `sauto` (S3 für Anhänge) u. v. m. (~330 verschiedene FIELD-Namen im Code). Diese Parameter gehören fachlich zu Schnittstellen/Land/Zahlung (andere Bereiche); für den Neubau ist wichtig: **getrennt strukturierte Einstellungen + Secrets in Env/verschlüsselt**, nicht in Code-Tabelle.

### F-MD-038 Zeit, Datum, Währung, Zahlenformat
- `CSettings` bietet zentrale Format-/Konvertierfunktionen: Datumsformat aus Code `date` + Trenner (`mark1/mark2`) + Jahrhundert/Sekunden/Stunden-Flags, Zahlenformat `point`/`separator`/`decimals`, Rundung `roundd`/`roundx`/`roundp`, lokale Zeit je Haus (`TIMEZONE`) oder Benutzer, UTC-Speicherung, `getHotelday` (Hotelday-Offset 18000 s = Tageswechsel 5:00), Währungs-Umrechner, QR-Code-Erzeugung, Nummernformatierer. Quelle: `lib/lib_settings.php`, `lib/util/CurrencyUtils.php`.

### F-MD-039 Locks für Stammdatenmasken (`c_lock`, `LockHelper`)
- Datensatzsperre je Dialog (`DIALOGID`, Tabelle, Schlüssel-Hash, `LOCKTIME`, Heartbeat `HBTIME`); Heartbeat-Intervall/Fehlzähler aus `general.ini` (`hb_interval`, `hb_miss_count`); Retry-Logik (~10 s) nur für Tabelle `c_number`. Gehört zur Mehrbenutzer-Absicherung aller Masken (Bereich Querschnitt). Quelle: `controllers/helpers/LockHelper.php`.

### F-MD-040 Weitere Kleinfunktionen
- `s_token::getWebCheckInUrlWithToken`: signierte Web-Check-in-URL (WCI-Direct) je Reservierung (`WciDirectService`), Token-Objekt `Token` (`models/mod_token.php`).
- `c_label::getLabels / loadFormTexts / getPrinterOptions`: JSON-Dienste zum Nachladen von Labels (Code-Format `SECTION:field[:COLUMN]`) bzw. aller Formulartexte; Druckmenü-Optionen.
- `CAssd::getFilterOptions`, `setNationPriority` (Länderlisten mit Prioritätsländern zuerst), `getMaxTabs` (max. 13 Reiter pro Maske), `calculateGridSizes` (Spaltenbreiten in % aus Label-`WIDTH`).
- `CMapping` (Hilfsklasse, PMS2-Port einer Map-Struktur, viele Methoden „not implemented“), `CParam` (leere Hülle), `RecordMetadata` (Wertobjekt für WDATE/CDATE/USER).
- Hausweise Währungs-/Tally-Zähler: `c_genera::updateTally`.

## 3. Daten

| Tabelle | Schlüssel | Bedeutung/Auffälligkeiten |
|---|---|---|
| `c_code` | POOL(6),FORM(10),FIELD(10),CODE(15) | generische Codes; `DISABLE/DELETE/PUBLIC char(1)`, `CONTROL char(200)` (Festbreiten-Pack), `IMAGE mediumblob`; **utf8mb3 + utf8mb3_bin (case-sensitive)**; `DELETE` als `'Y'`, `DISABLE`/`PUBLIC` als `'Y'`/leer (Flags uneinheitlich: `X/O`, `Y/N`, `Y/''`) |
| `c_code_d` | wie c_code + LANGUAGE(2) | `DESCRIPT char(40)`, `ABBR char(3)`, `CNT`, `PKEY`; einbuchstabige Sprachcodes D, E, F, I, N, R, S, C |
| `c_check`, `c_check_d` | POOL,FORM,FIELD (+LANGUAGE) | Validierung; `RANGE`,`NULLA`,`CHECKTYPE`(IL,NL,CB,EX,…),`A*`/`N*`/`D*` Von/Bis/Default, `VFUNCTION text` (PHP-Code), Fehlertexte `ERRORM char(50)` |
| `c_label` | SECTION(2),POOL,FORM,FIELD,LANGUAGE | Labels + Layout + Sichtbarkeit + Menü-Berechtigung (`FORMAT`); `LABEL char(30)`, `HEADER char(40)`; ~800 Zeilen in Updatepaketen allein |
| `c_number` (+ shared) | POOL,FORM,FIELD | siehe F-MD-006; `NNUMBER` dec(20,6) obwohl ganzzahlig |
| `c_genera` | FIELD(10) | globale Einstellungen, `CODE char(80)`; Keys inkl. gemischter Groß-/Kleinschreibung (`FirstDOW`, `migrDate`, `RasTimeout`, `mailClient`) |
| `c_pool` | ORG,FIRM,FIELD | Haus → POOL; im Code kaum wirksam |
| `c_user` | USERCODE(10) | Benutzer; Passwort `NEWPASSWORD` (bcrypt, char 255) + Legacy `CODE1-3`; `RIGHTS01-10`, `U_*`, `LIMITFIRM/LIMITPATH mediumtext`, `UNIT`, `TIMEZONE` (Offset-Code oder IANA!), `DASHBOARD`, `LOCKUSER` (X/O) |
| `c_autocode`, `c_icons`, `c_counter`, `c_printer`, `c_program`, `c_lock` | – | Nebentabellen (c_icons/printer/program im Code kaum genutzt) |
| `s_article` | ORG,FIRM,ARTICLE(8) | siehe F-MD-010; ~120 Spalten, wiederholte Spaltenblöcke (`AR01..10`,`Q01..10`,`PR01..10`,`DA01..10`,`ARTCH1D..9R`); `ARTCHnD/R` = Kinderklassen-Zuordnung (Artikel je Kategorie) |
| `s_article_p` | ORG,FIRM,ARTICLE,NEWCODE,CODE | Folge-Artikel |
| `s_pricelist` | ORG,FIRM,ARTICLE,PRICEDATE | Preistreppe; `PFUNCTION mediumtext`; `PKEY` |
| `s_pmeta` | PKEY auto | Saisonperioden; Spalten heißen `FROM`,`TO` (reservierte Wörter!) |
| `s_guest_p` | ORG,FIRM,GUEST,ARTICLE,PRICEDATE | gast-/raten-/gästetypabhängige Preise; GUEST-Pseudoschlüssel `X$<rate>`, `X#X<guestcode>`, Artikel `*rate   ` |
| `s_suppli` | ORG,FIRM,SUPPLI | Lieferanten; Nummer rechtsbündig mit Leerzeichen |
| `s_unit`, `s_unit_quota` | ORG,FIRM,UNITID | Web-Gruppen-Einheiten |
| `s_attract`, `s_attrpack`, `s_attrpack_event` | ORG,FIRM,… | Aktivitäten, Pakete |
| `s_firm` | ORG(3),FIRM(3) | Haus, ~200 Spalten, viele Wiederholungen (`FUSER01-25`, `NB*1-4`, `CHILDC1-7`, `LTAX1-7`) |
| `s_breakfast`, `s_reser_bo` | – | Mahlzeitenstände |

Beziehungen: ORG+FIRM in praktisch jeder Tabelle (Haus = Mandant innerhalb der Installation); Artikel ↔ Preis (1:n Treppe) ↔ Saison (`s_pmeta` erzeugt `s_pricelist`); Garantie.CONTROL → Ratecode → `s_guest_p`; Gästetyp.CONTROL → Garantie/Verpflegung; Verpflegung.CONTROL → Artikel; Rtype.CONTROL → Artikel/Templates; Atransact.CONTROL(59) → Nummernkreis-Spalte.
Auffälligkeiten (invertierte Flags/Längen): Checkboxen als `X`(an)/`O`(aus) in Formularen, in DB aber `Y/N/leer` je Feld gemischt; `RIGHTSnn='X'/'Y'` bedeutet **gesperrt**; `U_VOID='N'` bedeutet nicht stornieren; `char`-Felder mit Leerzeichen-Padding (CODE 15 Zeichen, `QUOTA_NO` 10, Lieferantennr. 8) – Schlüsselvergleiche brauchen trim; `s_pricelist.PRICEC` 4 Zeichen; `FIELD char(10)` zwingt zu Abkürzungen (`regcode_ar`, `atransact`); Datum `0000-00-00` als „leer“; Zeiten UTC, Benutzer-`TIMEZONE` entweder Zahl-Code (2/344/…) oder IANA-Name.

## 4. Schnittstellen/Jobs

- **Cron/Hintergrund:** Yield-/Preisformel-Lauf (`CMprice::updateAllPrices`, auch über Button `yieldManagement`; Cron-Aufruf in `CronController`, in diesem Bereich nicht verifiziert – siehe Lücken); Paketpreis-Automatik läuft im selben Lauf.
- **Import/Export von Stammdaten:** `w_items` (Artikel/Preise/Lieferanten/Gäste JSON), `w_custom` (Einstellungen JSON; Rollout `custom/assd*.json`), Preis-Excel „excel_prices“ (Menü Help; nicht untersucht), Yield-xlsx (`lib/yield_plain.php`, PhpSpreadsheet).
- **Extern:** Konkurrenzpreis-Dienst (HTTPS Basic-Auth, hartkodiert), Azure-/ADFS-SSO beim Login (Matching über `c_user.EMAIL`), Kassenschublade per TCP (Port 9100), `sauto`-S3-Ablage für Anhänge.
- **Sessions/Caches:** `CSettings` (Singleton, `reload`), `CAssd` pro Controller (Cache der Codes/Checks je Request), Staging-Arrays `CArray_W_*Model` in der Session für `w_items`/`w_custom`.

## 5. Schwächen/Fehler im Altsystem

1. **Packed `CONTROL`-Felder** (Festbreiten-Offsets, 0-basiert, teils in JS, teils in PHP, teils mit Überschneidung, z. B. `canceld1` an 40 und Fallback 151) – nicht typisiert, nicht migrierbar ohne Layout-Katalog (oben), 10+ Parsing-Orte (`substr(CONTROL, n, m)` in ≥ 40 Dateien).
2. **Copy&Paste-Masken** `c_code_b*`/`c_check`/`c_pool`/`c_autocode` (13+ × ~400 Zeilen identischer Code; `c_autocode` prüft copy/save gegen falsches Modell).
3. **Code-Ausführung aus der DB**: `c_check.VFUNCTION`, `s_pricelist.PFUNCTION`, `posd.drawercmd`, `c_autocode.OLECODE` → `eval` (mit `SaferEval`-Allowlist, die erkennt nur die ersten Tokens, Lücke: einmal geprüfte Formel wird danach ungeprüft wiederverwendet). Im Neubau: Formelsprache (Expression-Evaluator) statt PHP-eval.
4. **Zugriffsschutz lückenhaft**: Artikel/Preise/Benutzer/Lieferanten/Einheiten/Codes b1..b94 (außer wenigen) ohne `checkSecurityLevel`; Menüsperre über `strpos(FORMAT, level)` (Substring-Treffer, z. B. Level „1“ in „10“); `c_user` list zeigt Level ≤ eigenem, aber keine Prüfung beim Speichern außer `seclevelt`-Regel; `c_genera::save` Level 20 ohne Validierung, `changeCode` 30; `m_firm` ohne Org-Einschränkung; `getLabels` für jeden eingeloggten Benutzer mit unescaptem SQL.
5. **SQL-Injection-Muster**: Suchfeld `sField` ungeprüft in SQL (alle `searchGrid`), `w_items`-Parameter, `copySuppliNumber`, Pricelist-SQL per Konkatenation.
6. **Passwörter/Zugang**: Legacy-Hash (`encodePassword`: nur 10 Zeichen, Zeichen gekappt bei 't') parallel zu bcrypt; Initialpasswort = Benutzername, Pflicht-Wechsel nur clientseitig; kein Lockout/Throttling; Passwortregel nur über optionalen Check; Demo-Benutzer-Ausnahme `10;20;30`.
7. **Secrets im Code/Config-Tabellen**: Zugangsdaten für Fremddienst hartkodiert in `mod_price.php`; API-Keys/URLs/Passwörter von Integrationen im `c_code.CONTROL` (Klartext, in Backups/Update-JSON).
8. **Nummernkreise**: Zähler-Update ohne Zeilensperre bei `modRec`-Pfaden (read-modify-write in PHP), gelöschte Zeile (`DELETE='Y'`) → Nummer 1 immer wieder (Duplikat-Rechnungsnummern), Fehler beim Speichern werden ignoriert, Tageszähler `YYYYMMDDNN` läuft ins Datum über, Reservierungsnummer wird nach Fehler per modRec zurückgesetzt (Lücken/Rennen), Lock-Key-Case-Fehler (`pos-T` vs `pos-t`), UTC- vs. Lokaldatum.
9. **Preismodell**: Treppenpreise ohne Ende-Datum (letzter Preis gilt ewig), Saison-Neuberechnung löscht Preislisten, überschreibt manuell gepflegte Zeilen; Rundung/Währung an mehreren Stellen (roundd/roundx/HUF); Prozent-Rabatt-Grenzen −9,99..99,99 hart; Sonderwerte 999999/999000.xx als „Magic Numbers“ im Preisfeld; Gast-Preis-Vorrang nur über Datumsvergleich.
10. **Mehrsprachigkeit in der DB mit 1-Buchstaben-Sprachcodes** und leeren `lang/*.xliff`; Beschreibungen auf 40 Zeichen (`DESCRIPT`), Labels 30; fehlende Labels führen zu Warnungen/Abstürzen (`readLabel` false).
11. **Schlüssel- und Typprobleme**: CODE `char(15)` schneidet überlange Codes still ab; `FIELD char(10)`; Case-sensitive utf8mb3_bin; `NNUMBER` dec(20,6); Spaltennamen `FROM`/`TO`/`DELETE`/`PUBLIC`/`LANGUAGE`/`ORDER` (reservierte Wörter, Backticks nötig).
12. **Soft-Delete uneinheitlich** (`DELETE='Y'` in Stammdaten, aber Preis-Delete mal hart, mal markiert; `delete` lässt Preise des Artikels stehen); kein Änderungsprotokoll außer `USER/CDATE/WDATE` (Audit-Trail `assd_log` separat).
13. PHP-8-Risiken (documentiert in `docs/test-coverage/*.md`): `array_column(false)`, `strpos`-Vergleiche, leere Strings in Arithmetik.

## 6. Empfehlung Neubau

**Fachliche Zuschnitte (Entities)** statt generischer Code-Tabelle:
- *Mandanten/Häuser* (Roadmap Phase 1/3): `houses` (aus `s_firm`, ohne Wiederholungsspalten; Haus-Einstellungen als typisiertes Settings-Objekt + Tabelle `house_settings`), Organisation optional (`organizations`), Zeitzone/Währung/Check-in/-out-Zeiten pro Haus, `shared guests` als Haus-Gruppen-Flag.
- *Benutzer/Rechte* (Phase 1 + 11): Spatie-Rollen/Permissions (`<ressource>.<aktion>`); `SECLEVEL`/`RIGHTS01-09`/`U_*` auf konkrete Permissions abbilden (Mapping-Tabelle aus F-MD-009/035: Add/Edit/Copy/Delete, Storno, Preisänderung, POS-Wechsel, Zahlart-Limit, Nur-eigene-Daten, Mehrhaus-Reporting); `LIMITFIRM` → `house_user`; `UNIT` → Teilmandant optional weglassen; SSO (Azure/ADFS) später.
- *Stammdaten Inventar* (Phase 3): Zimmerkategorien (b6), Verpflegungsarten (b2+b1), Steuersätze (`tax_rates` mit `valid_from`), Gästekategorien (b92), Artikelstamm, Nummernkreise (`number_sequences`: Schlüssel, Präfix, Schrittweite, Reset-Regel; **atomares Vergeben per DB-Sperre/`UPDATE … RETURNING`**, Lücken-/Storno-Regeln GoBD).
- *Preise & Artikel* (Phase 4): `articles` (Preis-/Steuer-/Kontofelder, Typ-Enum statt `PTYPE/ST_*`-Flags), `article_components` (aus AR/Q/PR/DA mit Typ Fix/Rest/Prozent statt Magic Numbers), `price_periods` + materialisierte `daily_prices` (oder Berechnung on-the-fly mit Gültig-von/bis), `rate_plans` + `rate_plan_prices` (aus `ratecode` + `s_guest_p`: Rabatt/Preis/Absolutabzug, Wochentage, Tagestypen), `guest_categories`, `price_lists`; Preisberechnung als **ein Service** `PriceResolver` mit der Kette aus F-MD-017 (Override → Gast → Rate → Garantie-Rate → Gästetyp → Liste), Rundung konfigurierbar; Formeln (PFUNCTION) in MVP weglassen oder durch sichere Expression-Language (v2).
- *Garantien/Stornoregeln* (v2, Roadmap nennt Stornoregeln/MinLOS später): `guarantee_types` mit typisierten Spalten statt CONTROL-Offsets (Fristen, Staffel, Restriktionen).
- *Verpflegung* (Phase 7): `meal_plans`, `meal_slots`, `special_meal_types`, Artikelbindung.
- *Weglassen/später*: `c_autocode`, `c_printer`, `c_program`, OLE/Schubladen-eval, Aktivitäten/Reiseprogramme (`s_attract/s_attrpack`, v2), Lieferanten (Phase 4 minimal oder v2), `s_unit` (Web-Gruppenbuchung → Buchungsmaschine v2), `w_items`/`w_custom` (ersetzt durch Seeder/Export-Import per API), `hotels.ini` (→ Haus-Settings), Meta-/Yield-Preisformeln, Konkurrenzpreis-API.
- *Mehrsprachigkeit*: Laravel-`lang/`-Dateien (DE/EN) für UI; **fachliche Texte** (Artikel-/Code-Bezeichnungen) als Übersetzungs-JSON oder `*_translations`-Tabelle; Labels/Masken-Layout/Sichtbarkeit nicht in DB nachbauen (Filament-Komponenten), nur Feldsichtbarkeit pro Rolle.
- *Einstellungen*: typisierte Settings (Spatie Settings oder eigene `settings`-Tabelle, Scope global/Haus/Benutzer), Secrets in `.env`/verschlüsselt, Fassade `settings('house.currency')`.
- Actions/Services (Roadmap D-R14): `CreateArticle`, `ResolvePrice`, `BuildDailyPrices`, `NextNumber`, `CreateRatePlan`, `AssignUserPermissions` – gemeinsam für Filament, REST, MCP.

Zuordnung Phasen: Phase 1 (Benutzer/Rollen/Häuser/Sprache), Phase 3 (Zimmerkategorien, Steuersätze, Verpflegungsarten, Gästekategorien, Artikelstamm, Nummernkreise), Phase 4 (Preise, Saisons/Perioden, Ratenpläne, Extras, City-Tax-Regel, Pauschalen, automatische Preisberechnung), Phase 7 (Verpflegung/Mahlzeiten-Slots), Phase 9/10 (Nummernkreise für Rechnung/Journal, Zähler je Kasse), Phase 11 (Rechtematrix), v2+ (Garantie-/Stornoregeln, Aktivitäten, Yield, SSO, Konkurrenzpreis).

## 7. Offene Fragen an Alex

1. Welche **Codegruppen/Funktionsschalter** werden produktiv genutzt (Liste der ~330 `c_code`-FIELD)? Insbesondere Länder-Fiskal (germany/hungary/spain/…), Feratel, Datev – Neubau braucht nur die genutzten.
2. **Rate-Plan-Modell**: Sind Garantie (Zahlungsgarantie) und Ratenplan fachlich getrennt zu führen (Alt: Garantie verweist auf Rate)? Welche Rabattmodi (`D`, `P`, `V`, Prozent-Standard) werden real gebraucht? Wochentags- und Sondertags-Rabatte nötig?
3. **Preislogik**: Genügt Preisliste je Artikel mit Gültig-ab (Treppe) + Saisonperioden/Wochentag/Sondertag? Preisformeln/Yield (PHP) weiter nötig? Preiswährungen/Umrechnung im MVP?
4. **Pauschalen**: Reichen Paket = Σ Komponenten (Fix/Rest/Prozent, Tagesmuster)? Wird die Steuer-Aufteilung auf Rechnung (Split) benötigt (Roadmap: Artikel mit Preis/Steuersatz/Konto)?
5. **Steuersätze**: Mehrere Sätze je Artikel/Zeitraum (Alt: ab-Datum-Zeilen) – ausreichend ab-Datum-Gültigkeit je Haus/Land? City-Tax als eigene Regel (Altes `LTAX/CHILDC` je Haus)?
6. **Rechte**: Welche der Einzelrechte (`RIGHTS01-09`, `U_ACCESS/U_VOID/U_POSSAFE/U_PAY/USEROWN/R_FIRM`) werden aktiv genutzt? Reicht Rollen-Modell Admin/Rezeption/Housekeeping/Buchhaltung + Permission-Matrix? Brauchen wir `UNIT`-Teilmandanten?
7. **Nummernkreise**: Welche Kreise sind rechtlich relevant (Rechnung, Storno, Journal-Tageszähler, Kassenbelege, Gäste-, Reservierungs-, Debitorennummer)? Lückenlos erforderlich? Präfixe/Jahresreset gewünscht? Nummerierung je Haus oder mandantenweit?
8. **Mandant/Firma**: Entspricht Alt-ORG (Kette) / FIRM (Haus) dem Neubau-Haus mit eigener DB? Wird firmenweiter Gästestamm (`sharedGuests`, `ORGC/FIRMC`) gebraucht (Roadmap: ja per Haus oder firmenweit)?
9. **Lieferanten, Einheiten (Web-Gruppenbuchung), Aktivitäten/Reiseprogramme**: im MVP entbehrlich?
10. **Labels/Mehrsprachigkeit**: Sprachen über DE/EN hinaus (Alt: D, E, F, I, N, R, S, C)? Müssen Kunden eigene Feldbezeichnungen/Reiter pflegen können (Alt: ja, über c_label)?
11. **Konfigurations-Rollout** (`custom/assd*.json`): Gibt es aktive Kunden, deren Konfiguration migriert werden muss (Alt-DB-Dump)? Dann Migrations-Mapping Code→neue Tabellen einplanen.
12. **Zugangsdaten**: Der Konkurrenzpreis-Dienst und evtl. weitere im Code/Config hinterlegte Zugänge sind kompromittiert → rotieren (kein Übernehmen in den Neubau).

## Nicht im Detail analysiert (Dateien)

- `controllers/c_check.php`, `c_pool.php`, `c_label.php` (nur Struktur/Docs, nicht jede Maske), `s_closed.php`, `s_days.php` (Sondertage – Preis-/Rate-Wirkung gelesen, Maske nicht), `s_room.php`, `s_croom.php`, `s_templ.php`, `s_text.php`, `s_blacklist.php`, `s_customer.php`, `s_internet.php`, `s_countca.php`, `s_updates.php`, `m_auto.php` (Anhänge), `w_items.php`-Details (Tabellenstaging), `w_custom.php`-Details (Import pro Tabelle).
- `models/mysql/mysql_s_guest_pmodel.php` (getGuestPerArticle), `mysql_s_articlemodel.php`, `mysql_c_codemodel.php` (außer b1-Suche), `mysql_c_labelmodel.php` (Stored Procedure `ReadLabel`), `mysql_c_checkmodel.php`, `mysql_s_pmetamodel.php`.
- `models/mod_assdbuttons.php` (Reservierungs-Speicherprüfungen, außer `checkGuarantee`), `models/mod_meals.php` (Küchenliste, Bereich Kalender), `models/mod_f_rb.php` (nur Preis-/Steuerteile), `models/mod_reservation.php` (nur Verpflegung/Garantie-Bezüge).
- `lib/controls/*` (Form-Layer: Textbox/Combobox/Datagrid/Buttons), `framework/` (Dispatcher, Session, Cache), `lang/*.xliff` (praktisch leer).
- `custom/assd*.json` (126 Update-Pakete) wurden nur strukturell (Tabellenschlüssel, Zeilenanzahl) ausgewertet, nicht inhaltlich; die konkreten Standard-Label- und Code-Inhalte (Beschriftungen von RIGHTS01-09, Codewerte für PTYPE/ST_INCL/PRICETYPE/BOARDSTART) liegen in der nicht mitgelieferten Basis-DB und sind deshalb **nicht belegt** (Bedeutungen oben teils aus Code-Verwendung abgeleitet).
- `c_code_b*` Detailmasken (Feldlabels) wurden nur über CONTROL-Offsets und Controllerlogik ausgewertet; einzelne Slot-Bedeutungen (`boardd1-6`, `typeNM`, `inp1-12`, `acc1-11`, `posw01-11`) ohne Labeltexte nicht eindeutig.
- Cron-Aufruf des Yield-Laufs (`CronController`, `conf/*/cron.ini`) nicht verifiziert.
