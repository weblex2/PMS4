# 07 – Datenbankschema des Altsystems (Kürzel DB)

Stand der Analyse: 2026-12-06. Quellen (nur gelesen, nichts ausgeführt, keine DB-Verbindung): `docker/pms-dev/sql/create_table_*.sql` (Schema-Snapshot ohne Daten, 121 Dateien), `create_routines.sql`, `create_triggers.sql`, `insert_migrations.sql`, `migrations/` (277 Dateien im Hauptordner + 156 in `common/` + Kundenordner), `models/mysql`, `models/keys`, `models/repositories`, `models/providers`, `lib/db`, `docs/test-databases.md`, `docs/*.md`.
Hilfsdatei der Analyse (lokal erzeugt, nur Struktur): `/tmp/dbwork/compact.txt`.

## 1. Überblick

Das Altsystem („PMS3“, PHP 7.0, MySQL/MariaDB) hält **eine Datenbank je Kunde/Installation** (z. B. `pms3test`), optional zusätzlich eine **Shared-DB** (`CMySQLShared`) für Gästestamm, Gäste-Statistik, Blacklist, Benutzer (`c_user`), Kunden-Logins (`s_customer`), Changelog und gemeinsame Nummernkreise. Innerhalb einer DB trennt der **Mandantenschlüssel `ORG`+`FIRM`** (je char(3)) mehrere Häuser/Betriebe; fast jede Fachtabelle trägt beide Spalten im Primärschlüssel.

Das Schema stammt aus einer **FoxPro/VFP-Vorgängerin** (Spaltennamen Großbuchstaben, `char(n)` statt varchar, Flags als `char(1)`, `'0000-00-00'`-Defaults, Wiederholgruppen `N1..N6`, `RT1..RT25`, `QNAM_0..17`, `DAY1..DAY31`). Zeichensatz `utf8mb3` / Collation `utf8mb3_bin` (case- und akzentsensitiv). Insgesamt **121 Tabellen** im Snapshot, davon ca. 22 `w_*` (Arbeits-/Work-Tabellen ohne PK, Strukturvorlagen für temporäre Tabellen), plus nach dem Snapshot per Migration ergänzte: `s_lostfind`, `t_accountingexportlog`, Spalten `s_reser_pa.PHONE`, `s_reser_pa.VISANUM`, `s_tse.PUK` char(30).

Der überwiegende Teil der 433 Migrationen (Hauptordner + `common/`) sind **Daten-Migrationen** (Reports in `a_reports`, Labels in `c_label`, Briefvorlagen, Dashboards als JSON-Import via `custom/custom_import.php`). Echte DDL-Migrationen sind selten (~140 Dateien enthalten ALTER/CREATE, viele davon Prozeduren/Idempotenz-Wrapper `information_schema`-Check + `PREPARE`). Migrationen laufen mit `bin/migrations up -g common` (Phinx-ähnlich, eigene Klasse `CMigration`, Tabelle `migrations(MIGRATION varchar(128), EXECUTED_AT)`, Charset latin1!). Kundenordner `demo`, `egi001`, `h77de`, `lag001`, `pmsr`, `soknl`, `swi001`, `yhauk` enthalten kundenspezifische Migrationen (insb. `yhauk` 157, `swi001` 93, `h77de` 74) – nicht im Test-Snapshot.

Zusätzliche, nicht im Snapshot enthaltene Tabellen laut Code: `t_accountingexport` (Model `mysql_t_accountingexportmodel`), `w_dbupdates`/`w_dsfinvk` (Models), `s_reser_temp`, sowie Import-/Auswertungs-Hilfstabellen in einzelnen Migrationen (`sihot_*_2026`, `sihot_deposit_2026`, `s_pricelist202011`, `s_reserlog_fresh`, `del_reser`, `jour_keep`, `tmp_reser` – Einmal-/Migrationstabellen, im Neubau irrelevant; siehe 3.9).

Zugriffsschichten (für die Beziehungen wichtig):
- `CMySQL_Model`-Ableitungen (`models/mysql/mysql_*model.php`) – je Tabelle ein Model, Schlüssel als assoziative Arrays, SQL mit String-Konkatenation.
- `GenericMySQLModel` + Repositories (`models/repositories/*`: Reservation, Participant, Room, Guest, Journal, KeyCard, Token, Voucher …) – neuere, typisierte Schicht.
- Key-Objekte (`models/keys/*`): `FirmKey(org,firm)`, `ReservationKey(org,firm,ident)`, `GuestKey` (Gastnummer **links mit Leerzeichen auf 10 aufgefüllt**), `JournalKey(journal,journalno,journalpno)`, `PathKey(reservationKey, POSITION>=1)`, `SupplierKey`, `EventTypeKey`.
- Provider (`models/providers`): `FirmProvider`, `GuestProvider`, `ArticleProvider` jeweils mit Caching-Dekorator.
- Verbindungen: `lib/db/DbConnectionSettings` (INI-Sektionen mit host/port/dbname/charset, Default-Charset `UTF8` = utf8mb3, `SET NAMES`), `ImmutableDbConnection`; Gäste-Merge zwischen mehreren DBs per Option `guestMergeSyncOrgFirm`/`ignoreForGuestMerge`.

## 2. Funktionskatalog (Datenbank-Mechaniken als Funktionen)

| ID | Name | Beschreibung | Quelle |
|---|---|---|---|
| F-DB-001 | Mandantenschlüssel ORG/FIRM | Jede Fachtabelle gehört zu `ORG`+`FIRM`; Benutzer sind per `c_user.ORG/FIRM/LIMITFIRM/LIMITPATH` eingeschränkt; Haus-Stammdaten in `s_firm`. | `s_firm`, `c_user` |
| F-DB-002 | Pool-Konzept für Konfiguration | `c_pool(ORG,FIRM,FIELD)->POOL`: ordnet Häuser einem Konfigurations-Pool zu; Labels/Codes/Checks/Nummernkreise werden je `POOL` gehalten, Fallback auf `POOL=''`/`FORM=''` (gemeinsame Defaults). | `mysql_c_numbermodel.php:106-150`, `ReadLabel` |
| F-DB-003 | Nummernkreise (c_number) | `getNumber(org,firm,form,field)`: löst Pool, sucht (POOL,FORM,FIELD) → (''/FORM) → (''/'') und erhöht `NNUMBER` um `ANUMBER` (Schrittweite, Default 1) in Transaktion `UPDATE nnumber=nnumber+incr` + `SELECT`. Beispiele: `s_reser/reg` (Reservierungsnummer), `s_suppli/suppli`, Kassen-/Rechnungsnummern. Zusätzlich `NNUMBER3..6` + `SIGNATURE3..6` (Hash/Signatur der Zählerstände für fiskalische Kreise). Shared-Variante `CMySQL_C_NumberSharedModel` (Zähler in Shared-DB). | `mysql_c_numbermodel.php` |
| F-DB-004 | Zähler c_counter | `getCounterId(form)`: `SELECT MAX` dann `UPDATE +1` – nicht atomar (Race Condition) – z. B. Kartenzähler `s_card.COUNTER`. | `mysql_c_countermodel.php:15-50` |
| F-DB-005 | Tabellen-Sperren c_lock | `c_lock(KEYHASH,TABLENAME,USERNAME,SESSIONID,DIALOGID,TYPE,LOCKTIME,HBTIME)` – Applikationssperren (Heartbeat), `CLockHelper`; Sperre z. B. auf `c_number`-Datensatz beim Vergeben der Reg-Nr. | `mod_assdbuttons.php:575-596`, `mysql_c_lockmodel.php` |
| F-DB-006 | Audit-Trail per Trigger | 189 Trigger (63 Tabellen × AI/AU/AD) schreiben Feld-Diffs nach `assd_log`/`assd_log_m` (bzw. `audit_log*` für „Audit2“-Tabellen); Schalter `c_genera.FIELD='audit'` CODE `Y`; Session-Variablen `@CUSER`, `@CFORM`, `@PMSVERSION`. Details 3.8. | `create_triggers.sql`, Migr. 20191206/20191207 |
| F-DB-007 | Mehrsprachige Oberfläche in DB | `c_label` (Beschriftungen/Buttons/Meldungen/Menüs je SECTION LA/BC/FC/MU), `c_code`+`c_code_d` (Codelisten + Beschreibungen je Sprache), `c_check`+`c_check_d` (Feldprüfungen + Fehlertexte), `c_icons`; Prozeduren `ReadLabel`, `langnew`, `langdel`. | siehe 3.1 |
| F-DB-008 | Allgemeine Einstellungen | `c_genera(FIELD,CODE char(80))` – Key/Value-Einstellungen (`org`, `firm`, `audit`, `actdow`, …) | `c_genera.md` |
| F-DB-009 | Währungsumrechnung | Funktion `currencyExchange(amount,curr1,curr2)`: liest Kurs aus `c_code` (FIELD='exchange', CODE=RPAD(curr1,4)+RPAD(curr2,4), CONTROL = Operator(1) + Kurs(13) + Rundung(1)); Operator `D` = dividieren, sonst multiplizieren; Rückgabe `FORMAT(ROUND(..),2)` als **varchar** (Migr. 20191113). | `create_routines.sql:5-48` |
| F-DB-010 | Pseudonymisierung (DSGVO) | Prozedur `pseudonymize('Yes')`: überschreibt per dynamischem SQL Personenfelder (`s_guest` 22 Felder, `s_reser_pa`, `s_jhead.JADDRESS*`, `s_journal.JBTEXT`, `s_suppli`, `c_user.USERNAME`, `s_cc.CCDETAIL*`, `s_reser`/`s_inquiry` MATCH1/MEMO/IN_MAIL/EMAIL, `s_blacklist`) – char(n) → Anfang + `*`, Text → `*pseudonym`, E-Mail → anonymisiert. Kein Löschen, kein Retention-Konzept. | `create_routines.sql:297-355` |
| F-DB-011 | Org/Firm-Umbenennung | Prozedur `org_firm_converter(alt,neu)`: aktualisiert ORG/FIRM in ~50 Tabellen von Hand (keine FKs → manuelle Liste, fehleranfällig). | `create_routines.sql:138-296` |
| F-DB-012 | Datumstabelle | Prozedur `fill_dates_table(from,to)` füllt temporäre Tabelle `dates(regdate,closed)` anhand `s_closed` (ORG='001', FIRM='002' **hartcodiert**!). | `create_routines.sql:51-60` |
| F-DB-013 | Sprach-Verwaltung | `langdel(lang)` löscht Sprache aus `c_label/c_code_d/c_check_d`; `langnew(neu,vorlage)` kopiert Sprachsatz via Temp-Tabelle. Migrationen rufen beides nach jedem Label-Import auf (Sprachen mit <1000 Labels werden gelöscht, >2000 werden aus `E` geklont). | Migr. `20260924170500_s_lostfind.php` u. a. |
| F-DB-014 | Test-DB-Aufbau | Snapshot aus `docker/pms-dev/sql` baut `pms3test`/`pms3test2` (Trigger vor Tests entfernt, Fake-/Compare-Modi); Snapshot-Refresh über `docker/menu.sh` Punkt 12. | `docs/test-databases.md` |
| F-DB-015 | Reservierungs-Änderungsprotokoll | `s_reserlog(ORG,FIRM,IDENT,REG,TABLE,TRANTYPE,PREVIOUS longtext,CURRENT longtext,DEPARTYYMM)` + `s_reserlog_archive` (JSON-/Text-Vorher/Nachher je Reservierungstabelle), unabhängig vom Trigger-Audit. | `mysql_s_reserlogmodel.php` |
| F-DB-016 | Datenaufbewahrung/Löschen | Migr. `20220908000001_del_old_data_prodedure.php` (Löschprozedur für Altdaten); `s_reserlog` partitionierbar über `DEPARTYYMM`. | Migration |

(Funktionen mit fachlicher UI-Logik gehören zu den anderen Bereichs-Dateien.)

## 3. Daten – Tabellenkatalog

Konventionen für alle Tabellen: Spalten `USER char(10)` (letzter Bearbeiter), `CDATE datetime` (angelegt), `WDATE datetime` (zuletzt geändert) in nahezu jeder Tabelle; `PKEY int [AUTO_INCREMENT]` als Ersatz-/Zusatzschlüssel in vielen Detailtabellen (nicht immer PK); Löschkennzeichen `DELETE char(1)` (`'Y'` = gelöscht, soft delete) und `DISABLE char(1)`; `FGCOLOR/BGCOLOR int` (Farbwerte für die Planungsansicht). Schlüsselbezug zwischen Tabellen **ausschließlich implizit** (Ausnahme: `changelog_notifications` → `changelog`). Alle Tabellen InnoDB, `utf8mb3_bin`, außer: `merge_log` (MyISAM), `migrations`, `pmsi_log_request` (latin1).

Abkürzungen: **K** = Schlüssel, **B** = Beziehungen (implizit), **T** = Trigger-Audit (Tabelle ist in den 63 Audit-Tabellen).

### 3.1 Konfiguration / Stammdaten-Infrastruktur (c_*)

| Tabelle | Zweck / Spalten / Beziehungen |
|---|---|
| `c_genera` | K `FIELD char(10)`. Key/Value-Einstellungen (`CODE char(80)`), z. B. `org`, `firm`, `audit` (Y/N), `jdayno`, `aopenpos`, `actdow`, `rtexweb`; `WDATE`. Gelesen über `CSettings`. T. |
| `c_pool` | K `ORG,FIRM,FIELD`. Zuordnung Haus → `POOL char(6)` (+`TEXT`, `DELETE`). Konfigurations-Pool: mehrere Häuser teilen Labels/Codes/Nummern. Implizit referenziert von `c_label/c_code/c_check/c_number.POOL`. T. |
| `c_code` | K `POOL,FORM,FIELD,CODE`. Codelisten (Dropdown-Werte) je Feld: `CODE char(15)` (zu kurze Länge: längere Codes werden still abgeschnitten), `DISABLE`, `DELETE`, `PUBLIC`, `CONTROL char(200)` = **positionskodierte Steuerzeichenkette** (z. B. Regcode: Zeichen 3 = `Y` → Quota; Wechselkurs: Operator(1)+Kurs(13)+Rundung(1); Integrations-Schalter `== 1`), `IMAGE mediumblob` (Datei/Data-URL). Implizit: `FIELD` benennt die Spalte einer Fachtabelle (z. B. `regcode`, `rtype`, `boardtype`, `guestcode`, `nation*`, `exchange`, `org`). Index FIELD, FORM. T (Audit2). |
| `c_code_d` | K `POOL,FORM,FIELD,CODE,LANGUAGE`. Beschreibungen je Sprache (`DESCRIPT char(40)`, `ABBR char(3)`, `CNT`, `PKEY`). Sprachen als char(2) (`D`,`E`, …). T. |
| `c_check` | K `POOL,FORM,FIELD` (26 Spalten). Feldprüfungen/Vorbelegungen je Formular-Feld (Pflicht, Bereich von/bis, Listenprüfung gegen Code, Ausdruck, **`VFUNCTION` = PHP-Code, wird per `SaferEval` ausgewertet bzw. `external…` inkludiert**, Defaults `NDEFAULT/DDEFAULT`, Duplikatschutz `dupkey`). T (Audit2). |
| `c_check_d` | K `POOL,FORM,FIELD,LANGUAGE`. Fehlermeldungen (`ERRORM char(50)`). |
| `c_label` | K `SECTION,POOL,FORM,FIELD,LANGUAGE` (23 Sp.). UI-Texte: `SECTION` LA=Label, BC=Button, FC=Caption/Messagebox, MU=Menü; `LABEL`, `HEADER`, Geometrie (`WIDTH`, `WIDTHFORM`, `HEIGHT`), `CBO`/`CBOLIST`, `FORMAT`, `MASK`, `INVISIBLE`, `DISABLED`, `ERRORM`. Lesen über Prozedur `ReadLabel(orgFirmChangeable, section, pool, form, field, lang)` mit Fallback auf `FORM=''`/`POOL=''`. Mehr als 2000 Zeilen je Sprache. T (Audit2). |
| `c_icons` | K `POOL,FORM,FIELD,CODE`. Icon-Blob je Code (`NAME`, `MIMETYPE`, `SIZE`). |
| `c_number` | K `POOL,FORM,FIELD` (18 Sp.). Nummernkreise: `NNUMBER dec(20,6)` Zählerstand (!), `ANUMBER char(20)` Schrittweite **oder** kodierte Zusatzinfo (journalno: Pos. 1-2 Journal; pos-X: Tages-/Schichtzähler, Pos. 12 = `C` geschlossen), `NNUMBER2..6`, `SIGNATURE3..6 char(172)` (Signaturen für fiskalische Zähler), `DELETE`. Beispiele: `s_reser/reg`, `journalno`, `pos-<pos>`, `gledger`, `suppli`. T. |
| `c_counter` | K `ID char(20)`, `ID_COUNT int`. Einfache Zähler (z. B. `s_card`). Nicht atomar (F-DB-004). Unique-Index `UID`. T. |
| `c_autocode` | K `OLETYPE,OLECMD,OLESUBTYPE`. Automatisierungs-Codes: `OLECODE mediumtext` (z. B. One-Click-Mail-Setup Typ 90/2). T. |
| `c_lock` | K `KEYHASH,TABLENAME`. Applikations-Sperren (User, Session, Dialog, `LOCKTIME`, `HBTIME` Heartbeat). Ohne CDATE/USER. |
| `c_printer` | K `PMACHINE,PTERMINAL,PWINUSER,USERCODE`. Drucker-Zuordnung je Arbeitsplatz/Benutzer (`PRINTER`, `PRINTERPOS` Bondrucker, `PORDER`). |
| `c_program` | K `ADATE`. Programm-Sitzungsmarker (`CLIENT`, `SESSION`) – Lebenszeichen. |
| `c_user` | K `USERCODE char(10)` (53 Sp.). Benutzer: `SECLEVEL char(2)` (Ziffern, 99 = Admin; als String verglichen), `CODE1..3 dec(10,0)` Legacy-Passwortcodes (aus ersten 10 Zeichen), `NEWPASSWORD char(255)` bcrypt, `USERNAME`, `FIRSTNAME/LASTNAME/EMAIL/DEPARTMENT`, `LANGUAGE`, `TIMEZONE`, `ORG/FIRM` (Heimathaus), `LIMITFIRM/LIMITPATH mediumtext` (erlaubte Häuser/Pfade als Text), `UNIT`, Rechte `U_ACCESS/U_VOID/U_POSSAFE/U_PAY/R_FIRM/RIGHTS01..10/AROOM/AOPTIM/AROOMPLAN/RESERCASH/NODRAGDROP/RDESIGNER/LOCKUSER`, `POS char(3)` (Standardkasse), `DASHBOARD`, `AUTODATES`, `FILTERTYPE`. In Shared-DB möglich (`CMySQLShared`). **Trigger loggt Passwortcodes im Klartext-Diff.** T (Audit2). |
| `changelog` | K `ID int AI`; unique `VERSION`; `LOG text` – Release Notes (Shared). |
| `changelog_notifications` | K `CHANGELOG_ID,USERCODE`; **einziger echter FK** (`CHANGELOG_ID → changelog.ID` ON DELETE CASCADE); `USERCODE → c_user` nur als Index `FK_changelog_notifications_c_user` ohne Constraint. |
| `migrations` | K `MIGRATION varchar(128)`, `EXECUTED_AT timestamp`; latin1. |
| `s_updates` | K `AUPDFOLDER,AUPDFILENAME`; `JSON longtext` – importierte Customizing-/Update-JSONs (Reports, Labels). `s_aupd(PKEY; WDATE,FILENAME,ACTION)` Update-Historie. T (`s_aupd`). |
| `a_reports` | K `ID int AI` (13 Sp.). Report-Definitionen: `FIELD`/`NAME`/`CATEGORY smallint`, `REPORT longblob` (Report-Designer-Layout), `CODE mediumblob` (SQL/PHP-Code), `LANGUAGE char(2)`, `PRINTER`, `NOTES`, `DELETE`. Wird durch viele Migrationen befüllt/aktualisiert. |
| `s_text` | K `ORG,FIRM,TEXTKEY` – Textbausteine/Briefvorlagen (`TEXTMEMO mediumtext`). T. |
| `s_entrance` | K `LANGUAGE,PAGE` – Begrüßungs-/Einstiegstexte (Web). |
| `s_msg` | K `USERCODE` – interne Nachrichten: 20 Wiederholfelder `MSG01..MSG20 char(254)`, `MSGCOUNT`, `LASTREAD`. `s_msgpa(USERCODE,DESCRIPT)` Nachrichten-Vorlagen/Empfängerlisten. T (`s_msgpa`). |
| `s_userlog` | K `PKEY AI`; Benutzer-Aktionslog: `USERACTION char(4)`, `USERSTAMP`, `USERDATA1..4`. T. |
| `pmsi_log_request` | `ID AI`, HTTP-Zugriffsprotokoll PMS-Integration (IP, Port, Method, URI, Status). latin1. |
| `pmsr_log` | K `PKEY AI`; Request/Response-Log der PMSR-Schnittstelle (`RQST/RESP longtext`, `SCNDS dec(10,3)`, `WDATE datetime(6)`). Unbegrenzt wachsend. |
| `merge_log` | MyISAM; Gästeabgleich-Log (`FILE longtext`). |
| `assd_log`, `assd_log_k`, `assd_log_m`, `audit_log`, `audit_log_k`, `audit_log_m` | Audit-Trail, siehe 3.8. |

### 3.2 Haus / Organisation / Kalender
| Tabelle | Zweck / Spalten / Beziehungen |
|---|---|
| `s_firm` | K `ORG,FIRM` (143 Sp.). Haus-Stammdaten **und** Haus-Einstellungen in einer Breitentabelle: Adresse `ADDR1..4`, `PERSON1/2`, `PHONE`, `FAX`, `EMAIL`, Bank `BANK/BANKCODE/ACCOUNT`, `ENVELOPPE`, `HOUSETYPE(1,2)` (Hotel/Hostel/Seminarhaus), `CURRENCY char(4)`, `TIMEZONE varchar(255)`, `TIMEOFFSET`, `CHECKINH/M`, `CHECKOUTH/M`, Stornofristen `CANCELD/W/D1..3/P1..3` (Tage/Prozent), Anzahlungs-/Terminfristen `CONFD`, `EXPIRED`, `TPINAD1D..3D`, `TERMPINAD1..3`, `REMINDDAYS`, Kinderklassen `CHILDC1..7` (Gästecodes), `LTAX..LTAX7` (Ortstaxe-Artikel), Konten `ACCOUNT_C/P/CA/S/D`, Kassen `ASSDPOS_ST/NO/DR`, `INVNO_ST` (Rechnungsnummernkreis-Variante), `SIGCREATE` (Signatur-/Fiskalmodus 1/2/4/6), Nachbarhotels `NBNAME1..4/NBZIP/NBCITY/NBTEL`, Freitextfelder `FUSER01..12,21..25`, `TEXT1..5`, Kalenderfarben `COLR/COLG/COLPLAN`, `QUOTA_ST/QUOTA_NO` (Web-Allotment-Gast), `ORGC/FIRMC` (Referenz-Haus für Preise/Gästeklassen), `DJHHOST/DJHPORT`. Wiederholgruppen + generische FUSER-Felder. T. |
| `s_days` | K `ORG,FIRM,DDAY`; Tagestypen (Feiertag/Saison): `DAYTYPE`, `DAYTEXT`, `DDAYTO`. T. |
| `s_closed` | K `ORG,FIRM,DFROM`; Schließzeiten (`DTO`, `OPENCROOM` Tagungsräume bleiben offen, `PKEY`). T. |
| `s_rstatus` | K `ORG,FIRM,RSTYPE,ROOM,REGDATE`; Zimmer-/Haus-Tagesstatus: `RSTYPE` (`H` = Haus ohne Zimmer, sonst Zimmerstatus/Housekeeping), `RSTATUS char(4)`, `PROBTYPE char(2)` (Problemcode, Ziffern/Buchstaben), `CLOSEDATE`, `SEX`, `HKUSER`, `HKTIME/HKTIMEFIN`, `RATING`, `NSTAY/NDEPART`, `IMAGE mediumblob`. T. |
| `s_dates` | K `PKEY AI`+ORG,FIRM,IDENT,DATETYPE,TERMDATE (PK enthält PKEY und fünf weitere Spalten – redundant). Reservierungs-Termine/Wiedervorlagen: `DATETYPE char(2)` (95 = …), `CLOSED`, `AUTOCTRL`, `REMINDD/REMINDL` (Erinnerungsstufe '',1–9,'*'), `TERMINFO`. B: `IDENT → s_reser`. T. |

### 3.3 Zimmer, Betten, Tagungsräume, Einheiten
| Tabelle | Zweck / Spalten / Beziehungen |
|---|---|
| `s_room` | K `ORG,FIRM,ROOM char(9)`: Zimmer; **`ROOM`: Zeichen 1-6 = Basis-Zimmernummer, 7-9 = Suffix der Gültigkeitsvariante** (zeitliche Versionierung über `DFROM/DTO`, mehrere Zeilen je physischem Zimmer). `BED dec(2,0)` = Gesamtbettenzahl (Kapazität; Betten sind **keine** eigenen Datensätze, Bettnummern stehen gepackt in `s_reser_rb.INFO`), `SPAREBED` (tolerierte Zusatzbetten), `RT dec(2,0)` Typ-Nr., `RTYPE char(1)` Zimmertyp-Code, `BUILDING/FLOOR/CORRIDOR`, `SUPPLY char(3)` (Ausstattung), `SANITARY char(10)`, `DESCRIPT char(30)` (Teilstring `dorm` schaltet automatisches Bettenfüllen ab), `BEDNAMES char(30)` (Bettbeschriftungen), `CARD_ROOM char(80)` (Name im Schließsystem, `*no` = keine Karten), Artikel `ARTICLE/ARTICLEN/ARTICLER/ARTICLEPR/ARTICLERT/ARTVIP`, `FILL` (**tote Spalte**, nie gelesen), `ROUSER/ROTEXT`, `PKEY`, `BGCOLOR`. T (Audit2). |
| `s_roompa` | K `ORG,FIRM,DESCRIPT`; Zimmer-Zuteilungsparameter/Vorlage (`PREFROOM*`, `PREFRTYPE*` als Textlisten, `FILL`, `MODE`, `DO1..6`). T. |
| `s_croom` (+`_p`,`_s`) | Tagungsräume: `s_croom` K `ORG,FIRM,CROOM char(20)`, `HIERARCHY` 1/2 (Haupt/Teilraum), `ALLOW/DENY`, `PR_TY_CR`, `ARTICLE`; `s_croom_p` Bestuhlungen (`SEATPLAN char(2)`, `SEATN` Plätze); `s_croom_s` Teilräume (`CROOMSUB`). T. |
| `s_unit`, `s_unit_quota` | Buchbare Einheiten (K `UNITID char(8)`): `NAME1/2`, `ROOMS mediumtext` (Zimmerliste als Text), `GMIN/GMAX/LMAX`, `TEMPLATE`, `ROOMIGNORE`; `s_unit_quota(UNITID,DATE)` Tagessperren (`LOCK`, `INFO1/2`). T. |
| `s_card` | K `ORG,FIRM,IDENT,COUNTER`. Schlüsselkarten: `ROOM`, `BED`, `ZONE1..ZONE40 char(1)` (40 Wiederholspalten), `CARDDATA`, `ISSUED`, `DEPARTURE`. B: `IDENT → s_reser`. T. |
| `s_lostfind` (neu, Migr. 2026-09/11) | K `ORG,FIRM,IDENT char(13)`: Fundsachen: `ROOM`, `REGDATE`, `DESC text`, `IMAGE mediumblob`, `HKUSER`, `COLLECTED tinyint`, `COLNAME`, `COLDATE`. `IDENT` hier char(13) statt 17. |

### 3.4 Gäste, Kunden, Lieferanten
| Tabelle | Zweck / Spalten / Beziehungen |
|---|---|
| `s_guest` | K `ORG,FIRM,GUEST char(10)` (78 Sp.). Gäste/Adressen (inkl. Firmen, Agenturen, Reiseveranstalter): `NAME1..3`, `LASTNAME`, `FIRSTNAME`, `STREET`, `ZIP`, `CITY`, `STATE`, `NATION1/2`, `COUNTRY`, `ZIP_CITY` (abgeleitet), `SALUTATION/SALUT1`, `LANGUAGE`, `PHONE/PHONE2/FAX/EMAIL`, `MATCH1/2` (Matchcodes für Suche), `GUESTCODE char(3)` (Gästeklasse, steuert Preise/Kinderklasse), `NOTE`, `RES_LOCK/ADR_LOCK/EDITLOCK`, `BIRTH`, `MEMO`, `STAYS`, `LAST_STAY`, `FIRST_INQ`, `ABC`, `CATCLASS`, Bank/SEPA `BANK/BANKCODE/ACCOUNT/ACCOUNTN/DDEBITING`, **Kreditkarte im Klartext** `CCNUMBER/CCEXPIRE/CCNAME/CCTYPE`, Mahn-/Terminvorgaben `TERMCH/TERMPINAD*/TPINAD*/TERMD`, `USER01..14`, `SDAYS`, `GUESTMA` (Master-Gast, Duplikat-Zusammenführung), `CRMID char(32)`, `SOUND char(4)` (Soundex), `HISTORY mediumtext`, `DELETE`. Gastnummer links mit Leerzeichen aufgefüllt (`GuestKey`). Shared-DB-fähig. T. |
| `s_guest_a` | K `ORG,FIRM,GUEST`; Unter-Adressen/Zuordnung `SUBORG/SUBFIRM/SUBGUEST` (Gast → übergeordneter Gast, `FIX_GMA`). |
| `s_guest_p` | K `ORG,FIRM,GUEST,ORGC,FIRMC,ARTICLE,PRICEDATE`; gastspezifische Preise/Rabatte: `GUESTPR char(2)`, `JDISCOUNT`, `JDIS1..7/A..F` (Rabatt je Zimmertyp/Belegungsart), `RATECODE`. T (Audit2). |
| `s_guest_st` | K `ORGC,FIRMC,IDENT,POSITION,TYPE`; Gäste-Aufenthaltsstatistik je Reservierungsposition (`STAYYEAR/STAYMONTH/STAYTYPE`, `TOTAL`, `NUMBER`, `ROOM`, `BDATE/BVALUE` Umsatz, `SUBTYPE`, `CANCELLED`). Redundant zu `s_reser`; Shared-fähig, ORG/FIRM (Gast) ≠ ORGC/FIRMC (Haus). T. |
| `s_blacklist` | K `BLACKIDENT char(21)`; Sperrliste: `SEARCH1/2/3`, `BLACKINFO`, `DELETE`. Shared-fähig (INI-Schalter `blacklist`). Haus-unabhängig (kein ORG/FIRM). T. |
| `s_customer` | K `LOGINNAME char(20)`; Web-Kundenlogin (Reiseveranstalter-Portal): `LOGINPW varchar(255)`, `GUEST_R/G/I/RCO/GCO` (Gastbezüge), Rechte `ALLOTMENT/SEEPRICES/GUESTENTRY/EXTRAS/PAY`, Vorbelegungen `REGCODE/GUARANTEE/BOARDTYPE/NIGHTSDEF/ARRIVALDEF`, `BOOKDATES text`. Shared-fähig. |
| `s_suppli` | K `ORG,FIRM,SUPPLI char(8)`; Lieferanten (Adresse wie Gast, `BIC/IBAN`, `AUTOPAY`, `DUEDAYS`, `JBTEXT1`). T. |
| `s_blacklist`… | s. o. |
| `s_inquiry` | K `ORG,FIRM,REG`; Anfragen/Katalogversand: `CATCODE`, `CATPLAN`, `CATSTAT`, `CATREVIEW`, `STAFF`, `JUSTCLOSED`, `IN_MAIL`. T. |
| `s_zip` | K `COUNTRY,ZIP,CITY,STATE`; PLZ-Verzeichnis (`ZUSER01`). |

### 3.5 Reservierungen
Zentrale Aggregat: **`s_reser` (Kopf, 1 Zeile je Buchung/Gruppe) → `s_reser_p` (Pfade/Teilbuchungen) → `s_reser_rb` (Zimmerzuteilung) und `s_reser_d` (Tagesbelegung)**. Alle teilen `ORG,FIRM,IDENT`.

| Tabelle | Zweck / Spalten / Beziehungen |
|---|---|
| `s_reser` | K `ORG,FIRM,IDENT char(17)` (134 Sp., 22 Indizes). **`REG char(10)`** = Reservierungs-/Vorgangsnummer (aus c_number `reg`, links aufgefüllt, UI-Nummer), `IDENT` = interner Schlüssel (Internetbuchung: `I`+Typ(3)+Regnr(7)+4+2 Stellen; Zeitstempel-/Zufallsanteil). Wichtige Gruppen: **Typ/Status** `REGCODE char(2)` (Reservierungsart aus c_code; CONTROL Pos. 3 `Y` = Quota), `REGCODE_O` (Vorwert), **`QUOTA char(1)` invertiert: `'0'`=Allotment/Quota, `'1'`=Reservierung**, `STORE`, `REDUCE_Q`, `ST_CONF` + `ST_CONFD` (bestätigt), `ST_CANCEL`, `ST_EXPIRE`, `ST_WAIT` (Warteliste), `ST_CREDIT`, `ST_PINAD1/2`, `ST_INVOICE`, `ST_TEXT`, `ST_LETT_CR/CU`, `ST_AGREEM`, `ST_RBRTYPE/ST_RBBED/ST_REORG` (Zuteilungsstatus), `BILLED`, `OVERBOOK`, `JAUTO`; **Gäste** `GUEST_R` (Rechnungsempfänger), `GUEST_G` (Gruppe/Gastgeber), `GUEST_I` (Interessent/Agentur) + `_RCO/_GCO` (Ansprechpartner), `GUESTCODEP`; **Zeitraum** `ARRIVAL/DEPARTURE datetime`, `NIGHTS`, `ALT_ARRIVE/ALT_DEPART`, `INQUIRY`; **Personen** `NUMBER` + `N1..N6` (Anzahl je Altersklasse/Belegungsart); Suche `MATCH1/2/3` (Gruppenname usw.), `EMAIL`; Anzahlung `PINAD1..3` (+`D` Datum, `C` Währung, `L` Mahnstufe, `PINAD`, `PINADC`, `PINADI`), Kredit/Zahlungsziel `CREDITOPEN`, `CREDITC`, `CREDITDUE/L/I`; Storno `CANCELD/W/L`, `CANCELD1..3`, `CANCELP1..3`, `CANCELLED` (Storno-Datum); Verfall `EXPIRE/L`; Pauschale `INCLUSIVE`, `INCPRICE/C`, `INCDES`; Garantie `GUARANTEE char(8)`; Zahlung online `AUTHAMOUNT/AUTHID/AUTHTOKEN`, `RESERPAY`; Umsatz `BDATE/BVALUE`; Frei-/Zusatzfelder `RUSER01..10`, `RUSER21..25`, `TYPE42..49 char(6)` (kodierte Zusatztypen); Text `MEMO`, `TEXT`, `HISTORY`, `IN_MAIL mediumtext` (komplette Eingangsmail); Bestuhlung `SEATPLAN`, `COUNT`; `JNUMBER` (letzte Journalnummer der Reservierung); Farbe `COLOR/FGCOLOR/BGCOLOR`. Typ-Inkonsistenz: `NUMBER dec(5,0)` vs. `s_reser_p.NUMBER dec(4,0)`. T. |
| `s_reser_p` | K `ORG,FIRM,IDENT,POSITION dec(3,0)` (227 Sp.!). Pfad/Teilreservierung (Position 1..n): eigener `ARRIVAL/DEPARTURE/NIGHTS`, `NUMBER/NUMBERBOOK`, `BEDS/BEDSBOOKED`, `BFILL`, `COUNT`, `SPLIT`; Check-in-Status `CHECKIN`, `CHECKIO char(1)` ('', ' ', '0','1','8','*'); Zimmertyp-Wiederholgruppen **1..25**: `RTRx` (gebucht), `RTBx` (belegt), `RTEXx` (extern), `RTIx char(20)` (Info), `NBRTx` (nicht verfügbare), `SPRTx` (Zusatzbetten); Altersklassen `N1..N6,B1..B6,R1..R6`, `CHILDREN1..9`, `D12/D34/D56(+R)`; Verpflegung `BOARDTYPE char(2)`, `BOARDSTART`, `BOARD1..8` (Anzahl je Mahlzeit), `BOARDINFO`; `PATHINFO char(80)` (Pfadbeschreibung, 2019 verlängert), `INT_ARR/INT_DEP`, `DOWLOCK` (Wochentags-Sperrmaske int), `PRIVATE`, `MIX` (gemischte Belegung), `RT_NAME`, `INCL` (Pauschale), `QDAYS/QHOURS`. Pfad-Nr. wird in Nachbartabellen als `POSITION` (bzw. `POS` in `s_reser_bo`) geführt. T. |
| `s_reser_d` | K `ORG,FIRM,IDENT,POSITION,REGDATE`. Tagesbelegung (eine Zeile je Nacht/Pfad): `BEDS dec(8,3)` (Bruchteile!), `RT1..RT25 dec(8,3)` belegte Zimmer je Typ, `N1..N6/B1..B6`, `NUMBER/NUMBERBOOK`, **Denormalisierte Kopfkopien** `REG`, `MATCH1`, `GUEST_R`, `REGCODE`, `QUOTA`, `REDUCE_Q`, `REGSTAT`, `QDAYS/QHOURS`. Verfügbarkeitsengine liest diese Tabelle; Quotas (s_quota) werden hierhin materialisiert (POSITION 1, IDENT der Quota). |
| `s_reser_rb` | K `ORG,FIRM,IDENT,POSITION,ROOM char(9)`. Zimmer-/Bettenzuteilung: `RTYPEUSED char(1)`, `BEDS`, `BFILL`, `B1..B6` (Belegung je Altersklasse), `SEX dec(1,0)` (Geschlecht Dorm), `FIX`, `MIX`, `CHECKIO`, `VIP varchar(128)`, `MATCH1R varchar(128)`, `INFO varchar(120)`. Ein Bett im Schlafsaal = Zeile mit Bettnummer im `ROOM`-/INFO-Code. Zimmer-Verfügbarkeit entsteht aus `s_room` ⟕ `s_reser_rb`. T. |
| `s_reser_pa` | K `ORG,FIRM,IDENT,NO int`; **Teilnehmer/Meldeschein** (48 Sp.): `NO` (1 = Hauptgast, wird bei jedem Speichern neu nummeriert), `PKEY AI` (stabile ID), `POSITION` (Pfad, 0 = nicht zugeordnet), `JPURPOSE` (Reisezweck), `DOCTYPE/DOCNUM/DOCISSU/DOCEXP/VISANUM` (Ausweis/Visum), `LASTNAME/LASTNAME2/FIRSTNAME`, Adresse `STRNUM/STREET/ZIP/ZIP2/CITY/NATION1/NATION2`, `GENDER` (1/2), `BIRTH/BIRTHPLACE`, `VPLATE/VNATION` (Kennzeichen), `CHILDREN`, `ROOM`, `ARRIVAL/DEPARTURE`, `PCHECKIO`, `RELPERS/KINSHIP/SNUMBER`, `EMAIL`, `PHONE` (2025 neu), `DIET/DIET2`, `CONSENT`, `COMMENT`, `PUSER01..05`. Personenbezogen (DSGVO). T. |
| `s_reser_a` | K `ORG,FIRM,IDENT,REGDATE,ARTICLE`; Zusatzleistungen/Pakete je Tag (`NUMBER`, `PACKNUM`, `INFO`). T. |
| `s_reser_bo` | K `PKEY AI,ORG,FIRM,IDENT,POS,REGDATE,POSITION char(4)`; Verpflegungs-Bestellungen je Tag/Slot: `POSITION` **char(4) numerisch mit führenden Nullen** (nur diese Tabelle), `BOARDTYPE`, `QUANTITY`, `QUANTITY1..6/TYPE1..6` (Mahlzeit-Mengen und -Typen), `LOCK1`, `TIME2..6`. Entspricht `s_breakfast` (Frühstücks-Zähler je Tag). T. |
| `s_reser_cr` | K `ORG,FIRM,IDENT,PERIOD1,PERIOD2,CROOM`; Tagungsraum-Belegung: `ATTCROOM`, `HIERARCHY`, `SEATPLAN`, `CRPERSONS`, **`OWN01..OWN64 char(1)`** (Zeitslot-Belegungsmaske in 64 Spalten), `SLOTSTART/SLOTEND`, `CANCELCR`. T. |
| `s_reser_pr` | K `ORG,FIRM,IDENT,ITEMID`; Preis-/Leistungspositionen der Reservierung (Artikel, `PRICEA`, `BILLIT char(2)` Abrechnungsart: 20-22 und 80-82 = pro Aufenthalt, `BILLTIMES`, `BILLDATE`, `LOCKED`, `JPOSNO`, `JDAYNO`). T. |
| `s_reser_event` | K `ID AI`; Programmpunkte/Ausflüge je Reservierung (`ATTRACT`, `PACK`, `TITLE`, `DESCRIPTION`, `REGDATE`, Zeiten, `NUMBERAT`, `LOCKED tinyint`, `ORDERID/VOUCHERID` + `OLD_*`). B: `IDENT/POSITION → s_reser_p`; `ATTRACT → s_attract`; `PACK → s_attrpack`. Einzige Reservierungstabelle mit ID als PK. |
| `s_reserlog`, `s_reserlog_archive` | siehe F-DB-015. Indizes `LKEY`, `REG`, `DEPARTYYMM`. |
| `s_cash` | K `ORG,FIRM,IDENT` (95 Sp.). **Kopie von `s_reser`-Spalten** (Barverkauf/Kassenvorgang als pseudo-Reservierung; Journal-Anker für Tageskasse ohne Zimmer). Gleiche Spalten wie `s_reser`, aber kürzere `MATCH1 char(10)`, `COLOR_1` statt `COLOR`. T. |
| `s_quota` | K `ORG,FIRM,IDENT` (190 Sp.). Allotment-Vertrag: `REG`, `GUEST_R`, `REGCODE`, `STORE` (materialisieren), Zeitraum, **18 Slots (0..17)** je `QNAM_i char(12)` (Slot-Name), `QNBO_i`, `QNB_i dec(6,3)` (Bettenregel), `QRTO_i`, `QRTYPE_i`, `QRT_i dec(6,3)` (Zimmertyp-Regel), `QROOMS0..8 mediumtext`, `AR0..11` (Artikel), `BED0..11`, `ENSUITE0..11`, `RTYPEHW0..11`, `FREEBEDS`, `QDAYS/QHOURS` (Release). **Slots 12–17 wurden später als Spalten angehängt** (Spaltenreihenfolge im Snapshot). T. |
| `s_quota_d` | K `ORG,FIRM,IDENT,REGDATE`; je Tag `QUOTA_0..17 dec(8,1)`, `FLOAT0..17` (Float-Quota aktiv), `FLOATMIN/MAX/REST`, `LEAD0..17` (Vorlauftage). Wiederholgruppen 18×7. T. |
| `s_pickup` | K `PKEY AI` (bigint); Abhol-/Transfer-Positionen vor Rechnungsbuchung (Journal-Vorstufe): gleiche Spalten wie `s_journal` (`JTYPE`, `JQUANTITY`, `ARTICLE`, `EPRICEA`, `EAMOUNT`, `JBUILDER`, …). T. |
| `s_dates`/`s_auto` | s. 3.2 / 3.9 (`s_auto`: Dokumente/OLE-Dateien je `IDENT1/IDENT2`, `OLEFILE mediumblob`, `IDENTTYPE`). T. |
| `s_token` | K `ORG,FIRM,IDENT,TOKEN varchar(200)`; Zahlungs-/Karten-Tokens je Reservierung (Unique `UTOKEN`). |
| `s_seminar` | K `ORG,FIRM,IDENT` (84 Sp.); Seminar-/Kursdaten zur Reservierung: `SEMINARID`, `SEMGROUP`, `SEMCODE`, `SEMSTATUS`, `SEMNAME1/2`, `SEMDESC01..05`, `SEMTEXT01..09 mediumtext`, Teilnehmerzahlen `SEMFREE/SEMNUMBER/SEMLECT/SEMWAITING/SEMMIN/SEMMAX`, `SEMSTAFF/SEMORGA`, `LOCATION`, Statistik `PARTNUMT/U/W`, `PARTDAYT/U/W`, `CHILDT/U/W`, `FEMALET`, `STATUSER01..04`. |
| `s_attract`, `s_attrpack`, `s_attrpack_event` | Ausflüge/Programme: `s_attract(ATTRACT)` (Zeiten, `SUPPLI`, `ARTICLE`, `GROUPSIZE`, `MAXGRPTIME`, `VOUCHER`), `s_attrpack(PACK)` Pakete (`ARTICLE`, `MAXNUM`), `s_attrpack_event(ID)` Paket→Ausflug je `DAYINDEX`. |
| `s_breakfast` | K `ORG,FIRM,IDENT,POSITION,WDATE`; Frühstücks-Anzahl `QUANTITY` je `REGDATE`. |
| `s_spool` | K `PKEY AI` (64 Sp.); Brief-/Mail-Spool: je Spalte `mediumtext` mit zusammengesetzten Texten (ARRIVAL, N1..B6, PR_*, IN_* …), Mahnstufen `REMINDL/REMINDD`, `LETTER char(3)`, `LANGUAGE`, `COPY`. |
| `autoemails` | K `PKEY AI`; geplante Auto-Mails (`RUNDATE`, `EMAIL`, `TEMPLATE`, `STATUS`). |
| `s_voucher` | K `PKEY AI`; Gutschein-Transaktionen: `VOUCHER_CODE`, `TRANSACTION_TYPE`, `AMOUNT`, `OLD_BALANCE/NEW_BALANCE`, `TRANSACTION_ID`, `REVERSED_TRANSACTION_ID`, `ERROR_CODE/MESSAGE`, Journal-Bezug (`JOURNAL,JOURNALNO,JOURNALPNO`, nullable). |

### 3.6 Preise, Artikel, Konten
| Tabelle | Zweck / Spalten / Beziehungen |
|---|---|
| `s_article` | K `ORG,FIRM,ARTICLE char(8)` (126 Sp.). Artikelstamm (Leistungen, Zahlungsarten, Steuern): `MATCH`, Gültigkeit `DFROM/DTO`, Bezeichnungen **`ARTD1..ARTD4` + `LANG2..4`** (feste 4 Sprachen), `ARTDS`, `PTYPE char(1)` (Artikeltyp: Zahlungsart-Klassen, 4 = …, 5 = Zahlung offen, 9 = Anzahlungskonto; `''` kommt vor), `PRICETYPE`, `ACCOUNT_J` (Erlöskonto), `VAT char(2)` (Steuercode), `JTAX dec(5,2)` (Steuersatz **im Artikel**), `NEWCODE/NEWCODE2/NEWDATE` (Steuer-/Artikelwechsel), `OVERNIGHTS`, `LENGTH`, `WEEKS`, `WEEKDAY`, `BOARDTYPE/BOARDSTART`, `INCL*`/`INC*`, Staffelpreise **`Q01..Q10`, `AR01..AR10`, `PR01..PR10`, `DA01..DA10`**, Kind-Artikel **`ARTCH1D/R..ARTCH9D/R`** (9 Kinderaltersklassen), `ARGR1..3` (Artikelgruppen), Aktivität `ACTIVITY/ACTMAX/ACTMIN/ACTDOW/ACTSTAFF`, `EAN`, `INP_PR/DI/DE/PRT` (Eingabe erlaubt: Preis/Rabatt/Beschr.), `U_PAY`, `STOCK/BALANCE/STAFF`, `GUESTP`, `PFLEX`, `ARTEXTRA`, `ARTSINGLE`. T (Audit2). |
| `s_article_p` | K `ORG,FIRM,ARTICLE,NEWCODE,CODE`; Artikel-Ableitungen (`ARTICLE_N`) je Code. T. |
| `s_pricelist` | K `ORG,FIRM,ARTICLE,PRICEDATE`; Preis je Artikel ab Datum (`PRICEA dec(10,2)`, `PRICEC char(4)` Währung, `PFUNCTION mediumtext` = Preisformel als PHP/Ausdruck!, `DELETE`). T (Audit2). |
| `s_pmeta` | K `PKEY AI`; Preis-Metaregeln (`FROM`,`TO`, `WEEKLY`, `SDAYS`, `PFUNCTION`) – Spaltennamen `FROM`/`TO` sind reservierte Wörter. T (Audit2). |
| `s_incl` | K `ORG,FIRM,INCLUSIVE`; Pauschalen (Inklusivleistungen) mit `ARTICLE`, `NIGHTS`, `BOARDTYPE`. |
| `s_countca` | K `ARTICLE` (ohne ORG/FIRM!); Kassen-Schnellartikel (`POS`, `JQUANTITY`, `PRICEA`, `INP_*`). T. |
| `s_accpa` | K `ORG,FIRM,JBTEXT` (50 Sp.); Buchungsvorlagen/Konten-Schnellbuchung: `ATRANSACT`, `ACCOUNT1/2`, `ACCOUNT11..19`, `AMOUNT1..9`, `VAT01..09`, `DISCOUNT`, `AUTOPAY`, `DUEDAYS`. T. |
| `s_dta` | K `ORG,FIRM,JREFNO,JBEN_DATE,PKEY`; DTA/SEPA-Zahlungsaufträge (`IBAN`, `BIC`, `JBTEXT1..4`, `JINVNO`). T. |

### 3.7 Kasse / Journal / Rechnung / Fiskal
Kern: **`s_jhead` (Belegkopf = Rechnung/Zahlung/Buchung) 1:n `s_journal` (Belegzeilen)**; Beleg gehört zu `IDENT`+`JNUMBER` (Rechnung Nr. innerhalb einer Reservierung) und zu einer Kasse `JPOSNO`. Rechnungsnummer `JINVNO dec(8,0)` aus `c_number pos-<pos>`; Journalblatt `JOURNAL char(2)`+`JOURNALNO dec(8,0)`+`JOURNALPNO dec(12,0)` (Journal/Seite/Zeile, aus `c_number journalno`); Tagesabschluss `JDAYNO char(10)` (Datum 8 + Schichtnr 2: `YYYYMMDDnn`).

| Tabelle | Zweck / Spalten / Beziehungen |
|---|---|
| `s_jhead` | K `ORG,FIRM,IDENT,JNUMBER dec(4,0)` + `PKEY int` (79 Sp.). Belegkopf: `TRANSACT char(2)` (Belegart: 05/10 Rechnung, 15+ …, 20 Kassensturz, 24/25 Kassendifferenz Beginn/Ende, 35 Kontenbuchung; arbiträre Strings kommen vor), `JSTATE char(1)` (2/3/9; 9 = storniert), `VOID`, `JVINVNO/JVINV_DATE/JVPOSNO` (Storno-Gegenbeleg), `VOIDREASON/VOIDMETHOD`, `OPENSTATUS/EOPENSTATUS`, `JBLOCKNO` (Saldoblock), `CURRENCY`, `AMOUNT dec(13,2)`, Zahlungen **`JPTYPE1..4` (Artikel) + `JPAMOUNT1..4` + `JPDETAILS1..4`**, Steuer **`JTAX1..4` + `JGROSS1..4` + `ETAXA1..4`** (4 Steuergruppen als Spaltengruppe), Fremdwährung `EAMOUNT/ECURRENCY`, `JADDRESS/JADDRESS2 mediumtext` (**Rechnungsadresse als Textkopie**), `GUEST`, `GUESTCODE`, `NATION2`, `JMATCH`, `DUEDAYS/DUEDATE/AUTOPAY`, `ROOM`, `ARTICLE/PROJECT/SUPPLI`, `BOARDTYPE`, `DOCNUM char(20)` (externe Belegnr.), `FACTURA char(3)`, **Fiskal**: `MESSAGE`, `SIGNATURE mediumtext` (TSE/RKSV-Signatur), `JTEXT`. Indizes auf `JINVNO`, `JDAYNO`, `JOURNALPNO`, `WDATE`, `JINV_DATE`, `GUEST`. **Keine Unveränderlichkeit** – Zeilen werden gelöscht (`deleteJhead`, `deleteJournalPerReservation`). T. |
| `s_journal` | **ohne Primärschlüssel**, `PKEY int AI` + Index `UPKEY` (49 Sp.). Belegzeile: `JTYPE char(1)` (z. B. `M` = Bewegung/Movement), `JSWITCHCD`, `JBEN_DATE` (Leistungsdatum), `JREAL_DATE`, `JINV_DATE datetime`, `ROOM`, `JSELECT`, `JQUANTITY dec(7,0)`, `ARTICLE`, `ARTD1`, `PRICEA dec(10,2)`, `AMOUNT dec(13,2)`, `JDISCOUNT dec(5,2)`, Fremdwährung `EPRICEA/EAMOUNT/ECURRENCY/EROUND`, `ETAXA`, `JTAX`, `VAT`, `ARRIVALS/OVERNIGHTS` (Statistik), **`JBUILDER char(1)` Herkunft 0–6**, `JSTATE`, `JSUBTYPE`, `ACCOUNT_J/ACCOUNT_C` (Soll/Haben-Konto als char(8)), `JBTEXT`, `JREFNO`, `EOPEN dec(13,2)` (offener Betrag), `MAINROW` (Bezug auf Hauptzeile – Selbstreferenz via `PKEY`), `POSITION`, `PAXINROOM`. Index `ACCOUNT(ACCOUNT_J,JOURNAL,JOURNALNO)` (2023 geändert). T. |
| `s_eod` | K `JOURNAL,JPOSNO,ZNUM`; Tagesabschluss/Z-Bon (`JDAYNO`, `JINVNOS/E` Rechnungsnummern von-bis, `PAYALL/PAYCASH`, **Firmenadresse als Kopie** `NAME/STREET/ZIP/CITY/COU/STNR/USTID` und `L_*`, `POS_SERIAL`, `POS_VERSION`, `MISC`). PK ohne ORG/FIRM trotz Mandantenspalten. |
| `s_pos` | K `POSNO char(2)`; Kassen (`INVNO`, `MATCHPRE`, `GUEST`, `REGCODE`). **PK ohne ORG/FIRM** (Kassennr. global eindeutig). T. |
| `s_cc` | K `PKEY AI`; Kreditkarten-/Payment-Transaktionen: `CCINST`, `CCTERM`, `CCAID`, `CCTIME/CCDATE` (char), `CCTRANSR`, `CARDLAST4`, `CCDETAIL1/2 mediumtext` (Rohantwort), Journalbezug. T. |
| `s_tse`, `s_tsebackup` | Fiskal (DE): `s_tse(SERIAL char(68))` TSE-Stammdaten (`SIGALG`, `TFORMAT`, `PUBLICKEY`, `CERT`, `PUK`, `CLOUDTSSID`); `s_tsebackup(ORG,FIRM,JPOSNO,DATEFROM)` – **Spaltendefinitionen vertauscht**: `ORG char(68)`, `FIRM char(21)`, `JPOSNO char(31)` (Längen der Tabelle `s_tse`, Copy-and-paste-Fehler); `TSEDATA longblob`. |
| `r_invoice` | K `ORG,FIRM,STATNO`; Sammelrechnung/Statement (`STATLIST mediumtext` = Liste von Idents als Text, `GUEST_I`, Zeiträume). T. |
| `r_guest`, `r_firm` | Report-Parameterspeicher: `r_guest` (89 Sp.) Selektionskriterien von/bis (`…2` Spalten = „bis“) für Gästereports; `r_firm(LISTIDENT)` Hauslisten (`LISTFIRMS mediumtext`). T (`r_guest`). |
| `t_accountingexportlog` (neu 2026-01) | K `logid int unsigned AI`; DATEV-Export-Log: `upname`, `upid` (Index), `upstatus`, `uptext`, `wdate`, `cdate ON UPDATE`. Einzige Tabelle mit **kleingeschriebenen Spalten** und Defaults `CURRENT_TIMESTAMP`. |

### 3.8 Audit-Trail im Detail
- Tabellen: `assd_log(ILOG_KEY int, CTRAN_TYPE char(1) I/U/D, CTBL_NAME char(12) [Großbuchstaben, **max. 12 Zeichen**], CTAG_NAME char(10) ('PKEY' o. ä.), CKEY_TYPE ('S'), CREC_KEY char(67) = Konkatenation der PK-Spalten **ohne Trennzeichen**, MACTIONS mediumtext, LMEMOS Y/N, CUSERMSG1 = Formularname, CUSERMSG2 = PMS-Version, CUPD_WHO, TUPD_WHEN)`, `assd_log_m(ILOG_KEY, CFIELD, MORIG, MUPDATED)` (Feld-Diffs), `assd_log_k(INEXTKEY)` Ein-Zeilen-Zähler. Dasselbe als `audit_log*` (neues Schema „Audit2“, `newTables`) für 15 Tabellen (`c_check, c_check_d, c_code, c_code_d, c_genera, c_label, c_pool, c_user, s_article, s_article_p, s_croom, s_guest_p, s_pmeta, s_pricelist, s_room`) – deren Änderungen in eine getrennte Tabelle gehen.
- Mechanik: je Tabelle `AFTER INSERT/UPDATE/DELETE`-Trigger (63 Tabellen, 189 Trigger, 1,3 MB SQL, aus Migration generiert). Ablauf: Benutzer `@CUSER` sonst `NEW.USER` (bei DELETE `SESSION_USER()`), Formular `@CFORM`, Version `@PMSVERSION` (Default '3'); Abbruch wenn `c_genera 'audit'` ≠ 'Y' (Standard `N`); Schlüssel via `assd_log_k.INEXTKEY` (nicht atomar: SELECT dann UPDATE +1 in jedem Trigger → Hotspot/Race); je Feld `CALL LogModification(key, feld, alt, neu, isMemo)`, das **`MACTIONS` per `CONCAT` aufbaut (`~feld~alt~neu~\n`) und zusätzlich Zeile in `*_m` schreibt** (Doppelspeicherung); bei UPDATE nur geänderte Felder (`OLD<>NEW`, NULL-unsicher).
- Shared-Tabellen (`s_guest`, `s_guest_st`) werden bei aktivem Sync nicht geloggt.
- Lücken: nicht geloggt werden `s_reserlog`, `s_voucher`, `pmsr_log`, `s_token`, `s_lostfind`, `s_tse*`, `s_eod`, `s_attract*`, `s_reser_event`, `s_seminar`, `s_spool`, `autoemails`, `s_customer`, `changelog*`, `c_lock`, `a_reports`. Passwort-Codes (`c_user.CODE1..3`, `NEWPASSWORD`) landen im Klartext in `*_m`; Viewer `controllers/audit.php` ohne Rechtepruefung und mit SQL-Injection (`getLogs` max. 1000 Zeilen, ohne Hinweis).
- Retention: keine Aufbewahrungsregel, keine Partitionierung (Tabellen wachsen unbegrenzt; Tests entfernen die Trigger vor DB-Tests).

### 3.9 Work-/Hilfs-Tabellen (`w_*`) und Einmaltabellen
`w_activ, w_arrival, w_article, w_board, w_calen, w_croom, w_croomcal, w_dates, w_price, w_quickres, w_quota, w_room, w_roombed, w_rtype, w_year` – **ohne Primärschlüssel**, Strukturvorlagen für Ergebnismengen (`CREATE TEMPORARY TABLE w_…`) der Belegungsplan-/Kalender-/Reportberechnung: `w_roombed` (238 Spalten: `DAY1..31`, `IDENT1..31`, `BGCOLOR1..31`, `FGCOLOR1..31`, `SEX1..31`, `POSITION1..31`, `STATUS1..31` = Monatsraster je Bett), `w_croomcal` (24 Sektionen × `SECTION/IDENT/BGCOLOR/FGCOLOR`), `w_croom` (181 Spalten), `w_calen` (`DAY1..31`), `w_year(DAY)`. Im Neubau durch Abfragen/DTOs zu ersetzen. Einmal-/Migrationstabellen: `sihot_*_2026` (Import aus Fremd-PMS), `s_pricelist202011`, `s_reserlog_fresh`, `del_reser`, `jour_keep`, `tmp_reser`, `tmp_migration_index` – nicht übernehmen.

## 3a. ER-Übersichten (Mermaid; alle Beziehungen implizit über Spaltengleichheit, nur `changelog_notifications` hat einen echten FK)

### Reservierung
```mermaid
erDiagram
  s_firm ||--o{ s_reser : "ORG,FIRM"
  s_guest ||--o{ s_reser : "GUEST_R/G/I (10 Zeichen, links aufgefuellt)"
  s_reser ||--|{ s_reser_p : "ORG,FIRM,IDENT"
  s_reser_p ||--o{ s_reser_d : "IDENT,POSITION"
  s_reser_p ||--o{ s_reser_rb : "IDENT,POSITION"
  s_reser_p ||--o{ s_reser_pa : "IDENT,POSITION (0=keine)"
  s_reser ||--o{ s_reser_bo : "IDENT,POS"
  s_reser ||--o{ s_reser_a : "IDENT"
  s_reser ||--o{ s_reser_pr : "IDENT"
  s_reser ||--o{ s_reser_cr : "IDENT"
  s_reser ||--o{ s_reser_event : "IDENT,POSITION"
  s_reser ||--o| s_seminar : "IDENT"
  s_reser ||--o{ s_dates : "IDENT"
  s_reser ||--o{ s_card : "IDENT"
  s_reser ||--o{ s_token : "IDENT"
  s_reser ||--o{ s_reserlog : "IDENT"
  s_reser ||--o{ s_guest_st : "IDENT,POSITION"
  s_quota ||--o{ s_quota_d : "IDENT,REGDATE"
  s_quota ||--o{ s_reser_d : "materialisiert (POSITION 1)"
  s_room ||--o{ s_reser_rb : "ROOM"
  s_attract ||--o{ s_reser_event : "ATTRACT"
  s_attrpack ||--o{ s_attrpack_event : "PACK"
  s_attract ||--o{ s_attrpack_event : "ATTRACT"
```

### Abrechnung / Kasse
```mermaid
erDiagram
  s_reser ||--o{ s_jhead : "IDENT,JNUMBER"
  s_jhead ||--|{ s_journal : "IDENT,JNUMBER"
  s_journal }o--|| s_article : "ARTICLE"
  s_jhead }o--o| s_pos : "JPOSNO"
  s_pos ||--o{ s_eod : "JPOSNO"
  s_journal ||--o{ s_journal : "MAINROW -> PKEY"
  s_jhead ||--o{ s_cc : "JOURNAL,JOURNALNO,JOURNALPNO"
  s_jhead ||--o{ s_voucher : "JOURNAL,JOURNALNO,JOURNALPNO"
  s_jhead ||--o| s_jhead : "JVINVNO (Storno-Gegenbeleg)"
  s_reser ||--o{ s_pickup : "IDENT"
  c_number ||--o{ s_jhead : "pos-X -> JINVNO; journalno -> JOURNAL*"
  s_article ||--o{ s_pricelist : "ARTICLE,PRICEDATE"
  s_article ||--o{ s_article_p : "ARTICLE,NEWCODE"
  s_suppli ||--o{ s_dta : "JREFNO/SUPPLI"
  r_invoice }o--o{ s_reser : "STATLIST (Text)"
```

### Gäste / Stammdaten
```mermaid
erDiagram
  s_guest ||--o{ s_guest_a : "GUEST -> SUBGUEST"
  s_guest ||--o{ s_guest_p : "GUEST,ARTICLE,PRICEDATE"
  s_guest ||--o{ s_guest_st : "GUEST"
  s_guest }o--o| s_guest : "GUESTMA (Master)"
  s_guest }o--|| c_code : "GUESTCODE/NATION1 via FIELD"
  s_customer }o--o{ s_guest : "GUEST_R,G,I"
  s_firm ||--o{ s_room : "ORG,FIRM"
  s_firm ||--o{ s_croom : "ORG,FIRM"
  s_room }o--o| s_article : "ARTICLE"
  s_unit ||--o{ s_unit_quota : "UNITID"
  s_firm ||--o{ s_article : "ORG,FIRM"
  s_firm ||--o{ s_closed : "ORG,FIRM"
  c_user }o--|| s_firm : "ORG,FIRM,LIMITFIRM"
```

### Konfiguration / Mehrsprachigkeit
```mermaid
erDiagram
  c_pool ||--o{ c_label : "POOL"
  c_pool ||--o{ c_code : "POOL"
  c_pool ||--o{ c_check : "POOL"
  c_pool ||--o{ c_number : "POOL"
  c_code ||--|{ c_code_d : "POOL,FORM,FIELD,CODE"
  c_check ||--|{ c_check_d : "POOL,FORM,FIELD"
  c_code ||--o| c_icons : "POOL,FORM,FIELD,CODE"
  changelog ||--o{ changelog_notifications : "FK ID (CASCADE)"
  c_user ||--o{ changelog_notifications : "USERCODE (kein FK)"
  assd_log ||--o{ assd_log_m : "ILOG_KEY"
  audit_log ||--o{ audit_log_m : "ILOG_KEY"
```

## 4. Schnittstellen / Jobs rund um die DB

- **Migrations-Runner** `bin/migrations up -g <gruppe>` (Gruppen `common` plus Kundenordner); Idempotenz über `information_schema`-Check + `PREPARE`; `down()` fast immer leer; Datenmigrationen via `custom/custom_import.php` + JSON (`assd2026…json`). Migrationsdatei `220250210_mpart_add_checks_sulcus.php` hat fehlerhaften Zeitstempel (führende 2) und sortiert dadurch hinter alle anderen.
- **Shared-DB-Sync**: `guestMergeSyncOrgFirm`, `ignoreForGuestMerge`, `CSyncJob` für `sharedUsers` (c_user über Häuser), Tabelle `merge_log`; Blacklist optional zentral.
- **Test-Snapshot** (`docker/pms-dev/sql`) wird bei Containerstart eingespielt; Trigger werden vor DB-Tests entfernt; Test-Modi `real/fake/compare/faked settings`.
- **Datenexporte direkt aus DB**: DATEV (`t_accountingexportlog`), DSFinV-K (`w_dsfinvk`-Model), XRechnung/ZUGFeRD (`lib/accounting`, liest `s_jhead/s_journal/s_eod`), Fairmas-Export, TSE-Cloud (`s_tse*`).
- **Pseudonymisierung** (`pseudonymize`) und **Altdaten-Löschprozedur** (Migr. 2022) als manuell aufzurufende Prozeduren, kein Cron im Schema.
- Logging in der DB: `pmsr_log`, `pmsi_log_request`, `s_userlog`, `assd_log`, `s_reserlog`, `autoemails`, `s_spool`.

## 5. Probleme / Schwächen im Altsystem

### 5.1 Namensschema
- Tabellenpräfixe sind fachlich uneinheitlich: `s_` (Stamm- **und** Bewegungsdaten gemischt, ~80 Tabellen), `c_` (Konfiguration/Codes/System), `a_` (nur `a_reports`), `r_` (Report-Parameter, mal Parameterspeicher `r_guest`, mal Datenlager `r_invoice`), `w_` (Work, PK-los), `t_` (neu, nur 2 Tabellen), ungeprefixt (`changelog`, `merge_log`, `migrations`, `autoemails`, `pmsr_log`, `pmsi_log_request`, `assd_log`, `audit_log`). Heißt: Präfix sagt nichts über Lebensdauer oder Mandantenbezug aus.
- Spaltennamen: GROSS (Legacy), klein nur in `t_accountingexportlog`; SQL-reservierte oder problematische Namen: `FROM`, `TO`, `DESC`, `DELETE`, `USER`, `COUNT`, `NUMBER`, `NO`, `TEXT`, `SELECT`, `TABLE`, `CURRENT`, `PREVIOUS`, `POSITION`, `DATE`, `LOCK`, `MATCH`, `ORDER`, `SQL`, `LENGTH` – alles muss in Backticks, mehrere Tabellen haben `POS`/`POSITION`/`POSNO`/`JPOSNO` für verschiedene Dinge (Pfad vs. Kasse vs. Zeile).
- Wiederholgruppen mit Nummernsuffixen statt Detailtabellen (siehe 5.5), kryptische Kürzel (`ST_*`, `RUSER01..25`, `TYPE42..49`, `FUSER*`, `USER01..14`, `CODE1..3`).
- Semantik von Suffixen uneinheitlich: `_R/_G/_I` (Rechnung/Gruppe/Interessent), `_O` (original/old), `_RCO/_GCO` (Contact), `2` = „bis“ in `r_guest`, `…C` = Währung (`PINAD1C`), `…L` = Mahnstufe/Letter (`PINAD1L`), `…D` = Datum (`PINAD1D`).
- Implizite Quellen für Spaltenbedeutung: `c_code.FIELD` benennt die Spalte, deren Werte die Codeliste beschreibt (kein Katalog der Zuordnung Tabelle.Spalte → Codefeld).

### 5.2 char-Längen / Typen
- Alles `char(n)` (blank-padded, `utf8mb3_bin`): Vergleiche und Joins verlassen sich auf Padding. `GUEST` ist **links** mit Leerzeichen aufgefüllt (`str_pad … STR_PAD_LEFT`), `REG` ebenso; `c_code.CODE` rechts aufgefüllt (`RPAD`). Schlüssel „sehen“ je nach Ort unterschiedlich aus → Fehlerquelle beim Join.
- Längen-Inkonsistenzen derselben Information: `MATCH1` char(30) (`s_reser`) / char(10) (`s_cash`); `MATCH2` char(20)/char(15); `NUMBER dec(5,0)` (s_reser) vs. dec(4,0) (s_reser_p/_d); `ZIP char(7|8|10)`; `BANKCODE char(11|10|8|40)`; `ACCOUNT char(35|20|60)`; `IBAN char(35)` (max. 34 gültig); `EMAIL char(64)` (RFC erlaubt 254); `PHONE char(20)`; `COUNTRY char(30)`; `CITY char(25)` (zu kurz für viele Orte); `CODE char(15)`, `CONTROL char(200)`, `CODE char(80)` in `c_genera`.
- `IDENT char(17)` (alle Reservierungstabellen) vs. `IDENT char(13)` (`s_lostfind`) vs. `IDENT char(18)` (`w_calen`); `PKEY` mal `int`, mal `bigint`, mal AUTO_INCREMENT, mal bloß `int` ohne AI.
- `s_tsebackup.ORG char(68)`, `FIRM char(21)`, `JPOSNO char(31)`: falsch kopierte Längen (stammt von `s_tse.SERIAL/SIGALG/TFORMAT`).
- Zählerstand `c_number.NNUMBER dec(20,6)` (6 Nachkommastellen für ganze Zahlen; `JOURNALNO` kommt als `'5.000000'` zurück); `ANUMBER` doppelt belegt (Schrittweite und positionskodierte Metadaten).
- `char(1)`-Flags statt BOOLEAN/ENUM; Domäne unklar (`''`, `' '`, `'0'`, `'1'`, `'*'`, `'8'`, `'Y'`/`'N'`, Buchstaben). PHP-7-loser Vergleich (`== 0`) hängt von `''` ab – siehe `docs/php-8-migration/inventory.md` (RTYPEUSED, RTYPE, TRANSACT, PTYPE, REMINDL, PROBTYPE, ASSDPOS_ST).
- Positionskodierte Strings als „Datenfelder“: `c_code.CONTROL` (Pos.-Flags), `c_number.ANUMBER`, `s_reser_rb.INFO` (gepackte Bettnummern), `s_room.BEDNAMES`, `s_article.WEEKS/ACTDOW`, `s_pmeta.WEEKLY/SDAYS (char(7))`, `s_unit.ROOMS`, `c_user.LIMITFIRM/LIMITPATH` (Textlisten), `r_invoice.STATLIST`, `s_roompa.PREF*`.
- Typ-Fehlgriffe: `s_cc.CCTIME/CCDATE char`, `s_cc.CCTRANSRH binary(2)`, Zeiten (`STARTTIME char(5)`), `s_reser_event.LOCKED tinyint(1)` (einziger Boolean), `BEDS dec(8,3)` (Bruchteile, rundungsanfällig), `RTx dec(8,3)`.

### 5.3 Invertierte / zweideutige Flags
- **`QUOTA`: `'0'` = Quota/Allotment, `'1'` = Reservierung** (`s_reser`, `s_reser_d`, `s_quota`, `s_cash`); `''` = je nach PHP-Version Quota/nicht Quota; daneben transienter Wert `'I'`. Wird aus `c_code(regcode).CONTROL` Pos. 3 abgeleitet und in jede Tagesbelegungszeile kopiert.
- `DELETE='Y'` (soft delete) neben `DISABLE='Y'`; Löschkennzeichen werden in Eindeutigkeitsprüfungen vergessen (`c_number` mit `DELETE='Y'` wird bei `readNumber` übersprungen → Nummer 1 wird erneut vergeben → doppelte Rechnungsnummern, siehe `docs/test-coverage/invoicenumberhelper.md`).
- `STORE='Y'` (Quota materialisieren), `ST_*='Y'/'N'/''` (Status), `CHECKIO` ('1'/'8'/'*'), `FILL` (tot in `s_room`), `PRIVATE`, `MIX`, `FIX` – nirgends dokumentierte Domänen; `SELECT char(1)` in `s_firm` (reserviertes Wort als Spalte).
- `s_room.FILL` tot, `s_firm.NEWFLD char(10)` Platzhalter, `s_firm.ASSDPOS_ST` „wahrscheinlich ungenutzt“, `s_dates.AUTOCTRL`, `s_guest.EDITLOCK/RES_LOCK/ADR_LOCK`.

### 5.4 Fehlende FKs / Integrität
- **Kein einziger FK außer `changelog_notifications → changelog`**. Referentielle Integrität nur in PHP; Löschen von Reservierungen durch Modelle (`deleteJournalPerReservation`, `LhaDeleteOldReservations` über alle Häuser einer DB!), Waisen möglich (`s_reser_pa.POSITION` nach Pfad-Löschen „stale“).
- Primärschlüssel: Mehrere Tabellen **ohne PK** (`s_journal` – obwohl Kerntabelle –, `assd_log*`, `audit_log*`, alle `w_*`), PKs mit Surrogatanteil im zusammengesetzten Schlüssel (`s_dates`, `s_reser_bo`: PKEY+5 Spalten), PK ohne Mandantenschlüssel obwohl `ORG/FIRM` vorhanden (`s_eod`, `s_pos`, `s_countca`), PK nur `PKEY` bei fachlich eindeutigen Tupeln (`s_cc`, `s_jhead` hat PK(ORG,FIRM,IDENT,JNUMBER) + `PKEY`).
- Zusammengesetzte Textschlüssel: `assd_log.CREC_KEY` = PK-Spalten ohne Trennzeichen (nicht rückparsebar bei variabler Länge).
- Duplizierte Index-Namen/-Sets: `s_reser` hat 22 Indizes, davon spiegelbildliche `T_*`-Varianten mit `REGCODE(1)`-Präfix; Index `NO`/`CREDITOPEN` nur auf `(ORG,FIRM)` = nutzlos; `KEY NO (ORG)`.
- Zeitliche Defaults `'0000-00-00'`/`'0000-00-00 00:00:00'` statt NULL – setzt nicht-strikten `sql_mode` voraus (laut Docs: sonst scheitern leere Datumswerte, `STRICT_TRANS_TABLES` bricht Inserts); MariaDB 10.11 mit strict (Default) würde `NOT NULL DEFAULT '0000-00-00'`-Inserts ohne Wert ablehnen/zulassen je nach Modus – im Neubau durch NULL ersetzen.
- Gäste-Shared-Modus: `s_guest` kann in Shared-DB liegen, Reservierungen in Kunden-DB → Joins über Datenbanken hinweg ohne Integrität (`GUEST_R` verweist ggf. in andere DB).
- Nummernkreise: `c_counter` (SELECT MAX + UPDATE, nicht atomar), `c_number` (UPDATE+SELECT in Transaktion, aber Applikationssperre `c_lock` mit Retry; `saveIncrementedNumber()` ignoriert Fehler – Nummer kann doppelt vergeben werden; Tages-/Schichtzähler `ANUMBER` Überlauf bei 100. Öffnung → Datum 2099123199→2099123200; neue Kasse startet mit UTC-Datum, wiedereröffnete mit lokalem), Lock-Key-Groß-/Kleinschreibung (`pos-T` vs. `pos-t`).

### 5.5 Denormalisierung / Wiederholgruppen
- Tagesraster als Spalten: `w_roombed` (31 Tage × 7 Attribute), `s_reser_cr.OWN01..64`, `w_croomcal`, `s_card.ZONE1..40`, `s_msg.MSG01..20`.
- Zimmertypen als Spalten: `RT1..RT25`, `RTR/RTB/RTEX/RTI/NBRT/SPRT 1..25` (7×25 = 175 Spalten in `s_reser_p`!), `QRT/QNB/QNAM… 0..17` in `s_quota`, `QUOTA_/FLOAT/FLOATMIN/FLOATMAX/FLOATREST/LEAD 0..17` in `s_quota_d` – eine feste Obergrenze von 25 Zimmertypen/18 Quota-Slots, nachträgliches Anhängen von Spalten (Slots 12–17, RT16–25 stehen am Tabellenende).
- Altersklassen `N1..N6`, `B1..B6`, `R1..R6`, `CHILDREN1..9`, `ARTCH1..9 D/R`, `CHILDC1..7`, `JDIS1..7,A..F`, `JPTYPE1..4`, `JTAX1..4`, `Q01..10/AR01..10/PR01..10/DA01..10` (Staffelpreise im Artikel), `ARTD1..4 + LANG2..4`.
- Kopien statt Referenzen: `s_reser_d` (REG, MATCH1, GUEST_R, REGCODE, QUOTA, REDUCE_Q pro Tag); `s_cash` ≈ komplette Kopie von `s_reser`; `s_guest_st` (Statistik-Redundanz zu `s_reser`/`s_journal`); `s_jhead.JADDRESS/JADDRESS2` (Adresse als Text, GoBD-bedingt sinnvoll, aber nicht strukturiert); `s_eod` Firmenadresse; `s_reserlog`; `s_spool` (komplette Briefinhalte als `mediumtext`-Spalten je Feld).
- Konfiguration + Stammdaten in Breitentabelle: `s_firm` (143 Spalten) mischt Adresse, Bank, Fristen, Kasse, Fiskal, Farben, Nachbarhotels.
- Berechnete/abgeleitete Spalten gespeichert: `ZIP_CITY`, `GUESTCODE` in `s_quota` (bei jedem Speichern aus `s_guest` neu), `STAYS`, `LAST_STAY`, `BVALUE`, `NIGHTS`, `SOUND`.
- Doppelte Währungsmodelle: Betrag + `*C`-Währungsspalte je Betrag (`PINAD1C`, `INCPRICEC`, `CREDITC`, `PRICEC`) plus Fremdwährungsspalten `E*` im Journal (`EAMOUNT/EPRICEA/ETAXA/EROUND`).

### 5.6 Mehrmandantenfähigkeit (ORG/FIRM)
- Zweistufig `ORG`(Betreiber) + `FIRM`(Haus), je char(3), in nahezu allen Fachtabellen im PK; **kein Mandanten-/Haus-Entity mit ID** (`s_firm` ist zugleich Haus-Stamm und Konfigurationsbreite). Zusätzlich existiert ein dritter Trennmechanismus (`POOL` für Konfiguration) und ein vierter (getrennte DBs pro Kunde, Shared-DB).
- Hartcodiertes Haus in Prozedur `fill_dates_table` (`ORG='001' AND FIRM='002'`), Löschroutinen über alle Häuser einer DB, `org_firm_converter` mit manueller Tabellenliste (vergisst neue Tabellen; Liste ohne `s_lostfind`, `s_reser_event`, `s_attract*`, `s_voucher`, `s_token`…).
- Tabellen ohne Mandantenbezug trotz Mandantenfachlichkeit: `s_pos` (Kassen), `s_eod`-PK, `s_countca`, `s_blacklist`, `s_customer`, `c_user` (globale Benutzer, Haus nur über `LIMITFIRM` Text), `s_aupd`, `s_userlog`, `a_reports` (pro DB), `c_printer`.
- Berechtigungen auf Haus-Ebene als Textlisten (`LIMITFIRM`, `LIMITPATH`) statt Relation.
- **Zielarchitektur (D-R11/12/13)** löst das auf: eine Installation = eine Firma, je Haus eigene DB, zentrale DB nur für Benutzer/Rollen/Häuser (+ Nummernkreise/ggf. Gästestamm).

### 5.7 Zeichensätze / Collation
- Tabellen `utf8mb3` + `utf8mb3_bin`: kein Emoji/4-Byte-Unicode (nur BMP), **binäre Collation** → Suche/Vergleich case- und akzentsensitiv (Matchcodes/`SOUND` kompensieren), eindeutige Indizes unterscheiden `A`/`a`. Verbindung `SET NAMES 'UTF8'` (= utf8mb3). Funktion `currencyExchange` liefert `utf8mb4` (Mischkollation). `migrations`/`pmsi_log_request` latin1. Spätere Migrationen schreiben `utf8_bin` (Alias mb3). `ROW_FORMAT=DYNAMIC` überall. Im Neubau `utf8mb4` + `utf8mb4_unicode_ci` (oder `_0900`-ähnlich in MariaDB: `utf8mb4_unicode_520_ci`) und explizite Case-Behandlung für Codes.
- Index-Präfix-Probleme: Indizes auf `mediumtext` vermieden, aber lange `char(200)` ohne Index durchsucht (`CONTROL`).

### 5.8 Geldbeträge / Zahlen
- Beträge `decimal(13,2)` (Journal, Kopf, Anzahlung), Einzelpreise `decimal(10,2)`, Steuer `decimal(5,2)` (Satz), Mengen `decimal(7,0)`, Rabatt `decimal(5,2)` – Rundung zeilenweise, keine einheitliche Präzision (Einzelpreis mit 2 Stellen: Netto-/Brutto-Rückrechnung ungenau, Rundungsdifferenz-Spalte `EROUND dec(10,2)` im Journal als Pflaster); Steuer in `JTAX1..4`/`JGROSS1..4`/`ETAXA1..4` im Kopf *und* je Zeile `JTAX/VAT/ETAXA` (Doppelhaltung, Konsistenz nur per Code). Steuersatz steckt als Prozentzahl im Journal und zusätzlich als Code `VAT char(2)`; `s_article.JTAX` ist veränderlich (Steuerwechsel via `NEWCODE/NEWDATE`) → rückwirkende Änderung des Satzes verfälscht nicht, weil Satz in Zeile kopiert, aber Zuordnung zum Steuercode nicht historisiert.
- Währungsumrechnung als Funktion mit **varchar**-Rückgabe und Kurs aus `c_code.CONTROL` (Textparsing); Kursfeld 13 Zeichen, Rundungsstelle ein Zeichen.
- `BEDS`, `RTx` als `dec(8,3)`: Zimmeranteile (Dorm), aber rechnerisch Summen aus Dezimalbrüchen.
- Zählerstände als `dec(20,6)`.
- Keine Unveränderlichkeit/GoBD-Mechanik in der DB: Belege können geändert/gelöscht werden; Signatur nur als Text (`s_jhead.SIGNATURE`); Storno über `JSTATE=9` + Gegenbeleg (`JVINVNO`) – Neubau: Append-only (siehe CONTEXT: Rechnungen unveränderlich, Storno-Rechnung).

### 5.9 Audit-Mechanik (Schwächen, Kurzfassung)
Trigger-basiert, 189 Trigger, standardmäßig **aus** (`audit`=N) → keine lückenlose Historie; Schlüssel-Zähler als Single-Row-Tabelle (Sperr-Hotspot, Race); Doppelspeicherung (`MACTIONS` + `*_m`); `CREC_KEY` unstrukturiert; `CTBL_NAME char(12)` schneidet längere Tabellennamen; zwei parallele Systeme (`assd_log`, `audit_log`) je Tabellenklasse; User nur über Session-Variable (sonst `USER`-Spalte, bei Löschen DB-User); sensible Daten (Passwortcodes, Kartendaten) im Log; Viewer ohne Rechte-Check/mit SQL-Injection; keine Retention/Archivierung (GoBD: 10 Jahre gefordert). Zusätzlich `s_reserlog` als drittes Verfahren.

### 5.10 Sicherheit im Schema
- Kreditkartendaten im Klartext (`s_guest.CCNUMBER/CCEXPIRE/CCNAME/CCTYPE`) – PCI-Verstoß; `s_cc` hält nur `CARDLAST4` + Roh-Antwort, `s_token` Token. `s_internet.IN_PASSWD char(14)` (Mail-Passwort im Klartext, max. 14 Zeichen), `s_customer.LOGINPW`, `c_user.CODE1..3` (Legacy-Passwortcode aus nur 10 Zeichen) + bcrypt, `s_internet.PASSKEY`.
- Ausführbarer Code in Datenfeldern: `c_check.VFUNCTION` (PHP `SaferEval`), `s_pricelist.PFUNCTION`/`s_pmeta.PFUNCTION` (Preisformeln), `a_reports.CODE`, `c_autocode.OLECODE`.
- Binärdaten in der DB: `a_reports.REPORT longblob`, `s_tsebackup.TSEDATA longblob`, `s_auto.OLEFILE mediumblob`, `c_code.IMAGE`, `c_icons.ICON`, `s_rstatus.IMAGE`, `s_lostfind.IMAGE` – Backups/Replikation aufgebläht.
- Prozeduren mit `DEFINER=pmsuser@%`/`@localhost` (Umzug scheitert ohne diesen User); dynamisches SQL in `pseudonymize`.

## 6. Empfehlung Neubau (Zusammenfassung, Details in `07b-datenbank-zielmodell.md`)
- Zentrale DB `pms`: `users`, Rollen/Rechte, `houses`, `house_user`, `audits`, `number_sequences` (D-R13), `settings`/`company` (D-R11/D-R12: `guest_pool`), optional `guests`+`blacklist` bei `shared`.
- Haus-DB `pms_house_<id>`: `units` (D: Hotel-Zimmer und Hostel-Betten einheitlich), `unit_types`, Tarife/Preise, `reservations` → `reservation_stays`(Pfade) → `reservation_unit_assignments`, `reservation_nights`/Verfügbarkeit, `guests` (per_house), `invoices`+`invoice_lines`+`payments` (append-only, Storno über Gegenrechnung), `cash_*`, `audits`.
- Wegfall: alle `w_*`, `r_*` Parametertabellen, `c_label`/`c_check`/`c_code`-Mechanik (→ Laravel-Lang, Enums, Validation-Rules, Lookup-Tabellen), `c_lock`, `c_counter`, `c_program`, Trigger-Audit (→ Trait `Auditable`), Einmal-Importtabellen, Spalten-Wiederholgruppen.
- Phasen-Zuordnung (ROADMAP, 11 Phasen): Phase 1 Fundament (houses, users, audits, Haus-DB), Phase 3 Stammdaten & Inventar (unit_types, units, Sperren, Steuersaetze, Verpflegungsarten, Gaestekategorien, Artikel, Nummernkreise D-R13), Phase 4 Preise & Artikel (Ratenplaene, Saisons, City-Tax), Phase 5 Reservierungen & Gaeste (guest_pool D-R12, Blacklist, Reservierung, Verfuegbarkeit), Phase 6 Gruppen-Zimmerbelegung, Phase 7 Verpflegung, Phase 8 Kalender, Phase 9 Front Office (Meldeschein = `reservation_participants`), Phase 10 Abrechnung (GoBD), Phase 11 Housekeeping/Reports/Rechte.

## 7. Offene Fragen an Alex
1. Soll die **Migration von Altdaten** (Gäste, Reservierungshistorie, Rechnungen der letzten 10 Jahre, Journal) überhaupt erfolgen, oder startet der Neubau mit leerer Haus-DB (nur Stammdaten-Import)? Davon hängt ab, wie viel Altstruktur (REG/IDENT/Journalnummern) erhalten bleiben muss (GoBD: 10 Jahre Archiv der Altrechnungen z. B. als PDF/XML-Archiv).
2. Bleiben **Rechnungsnummern/Journal-Nummernkreise** des Altsystems fortlaufend (Übernahme des Zählerstands je Kasse/`pos-X`) oder darf ein neuer Kreis beginnen?
3. **Hotel- und Hostel-Gemischtbetrieb**: sind Betten (Dorm) immer Unterobjekte eines Zimmers (Zimmer→Betten) oder frei buchbare Einheiten? (Altsystem: Bett nur als Zähler/Packstring.)
4. Welche der 18 Quota-Slots / 25 Zimmertypen werden real genutzt (Produktivmaxima)? Reicht ein `quota_rules`-Modell mit freier Anzahl?
5. Sind **`s_cash`** (Barverkauf als Pseudo-Reservierung), **`s_seminar`**, **`s_attract*`/`s_reser_event`**, **`s_card`** (Schlüsselkarten), **`s_inquiry`**, **`s_customer`** (Web-Portal), **`s_dta`** (DTA), **`s_countca`** für den Neubau-MVP relevant? (Vorschlag: nein, außer Meldeschein/City-Tax.)
6. Fiskal-Länder: nur DE (TSE) im Neubau oder AT/CZ/HU/PL/ES/IT/BE ebenfalls? Betrifft `s_tse*`, Signaturspalten, Zählerstände (`NNUMBER3..6`).
7. Gästestamm: `per_house` als Default – gibt es Bestandskunden mit Shared-Gästestamm (Sync-Konfiguration), die gemergt werden müssen (`GUESTMA`, `merge_log`)?
8. Kreditkartenklartext in `s_guest`: im Altbestand vorhanden? Löschen/Nicht-Übernahme bestätigen.
9. Kundenspezifische Migrationen (Ordner `yhauk`, `swi001`, `h77de`, `egi001`, `lag001`, `soknl`, `pmsr`) – wer sind die Referenzkunden für den Neubau, damit deren Sonderfelder (`RUSERxx`, `FUSERxx`, `TYPE42..49`) in strukturierte Felder übersetzt werden können?
10. Welche `c_code`-Felder sind für den Betrieb fachlich relevant (REGCODE-Typen, GUESTCODE, BOARDTYPE, Nation, Anrede, Steuercodes)? Liste der produktiven Werte wird für Seeders benötigt (Datenexport durch Alex; nur Codes, keine Kundendaten).

## 8. Nicht im Detail analysiert
- Kundenordner-Migrationen `migrations/{demo,egi001,h77de,lag001,pmsr,soknl,swi001,yhauk}` (kundenspezifische DDL/Daten, nicht gelesen).
- Die ~290 Report-/Label-/Brief-Migrationen im Hauptordner und `migrations/common` (Dateinamen ausgewertet, Inhalte = Reportcode/Labels).
- `migrations/zeborg_indexes.sql`, `custom/*.json` (Customizing-Importe, Datenfiles).
- Models: `mysql_s_resermodel.php` (61 KB), `mysql_s_quotamodel.php` (41 KB), `mysql_usermodel.php` und die Detail-SQLs in `mod_*.php` – nur auf Schlüssel-/Zählerlogik geprüft, Joins nicht vollständig katalogisiert.
- Genaue Domänenwerte der `char(1)`-Flags (`ST_*`, `JTYPE`, `JSUBTYPE`, `TRANSACT`-Vollliste, `REGSTAT`, `RSTYPE`) – stehen in `c_code` (Produktivdaten, nicht im Repo).
- Docker-Init-SQL anderer Container (`docker/pms-agent*`, `wci-direct*`, `easyzvt`, `opi`, `payone`): nicht gelesen.
