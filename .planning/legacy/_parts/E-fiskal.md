# Teil E – Fiskalisierung / TSE (Bereich 03 Abrechnung, Kürzel BIL, IDs F-BIL-400 … 499)

Teildokument, wird später zusammengefügt. Quelle: `/home/pi/pms-legacy` (nur gelesen, nichts ausgeführt). Keine Zugangsdaten/Schlüssel/Kundendaten übernommen; hart codierte Geheimnisse im Altcode werden nur als Befund (Abschnitt 5) benannt, nie zitiert.

## 1. Überblick (Teil E)

Das Alt-PMS kennt pro Haus (`s_firm.SIGCREATE`) genau **einen** Fiskalmodus: `2`=Österreich (RKSV, A-Trust-Signatur), `3`=Tschechien (EET), `4`=Italien (Fiskaldrucker), `5`=Polen (Fiskaldrucker), `6`=Deutschland (KassenSichV/TSE, Hardware-TSE Epson/Swissbit **oder** fiskaly-Cloud-TSE), `7`=Ungarn (Online-Rechnung), `8`=Spanien (TicketBAI/Veri*factu über fiskaly). Belgien (`FiscalBe`, efsta/ESR) ist nur als Testaktion vorhanden und nicht in `mod_bill` verdrahtet. Die Hooks sitzen in `models/mod_bill.php` (Rechnung/Storno), `controllers/s_eod.php` (Kasseneröffnung/-abschluss/Geldzählung/Schublade/Tages-Backup), `controllers/s_move.php` (Geldtransfer/Warenbewegung). Der DSFinV-K-Export (`lib/fiscal/dsfinv_k.php`) und GoBD/GDPdU-Exporte erzeugen die Prüferdaten.

Beteiligte Dateien: `controllers/w_fiscales.php` (Spanien/fiskaly-SIGN-ES Verwaltung, 796 Z.), `controllers/w_tse.php` (Hardware-TSE Admin, 518 Z.), `controllers/w_tsecloud.php` (fiskaly Cloud-TSE Admin, 784 Z.), `views/w_fiscales/view.phtml`, `views/w_tse/view.phtml` + `fiskaly.phtml`, `views/w_tsecloud/view.phtml`, `lib/fiscal/{Tse,TseCloud,TseReceiptData,FiscalDe,dsfinv_k,FiscalAt,FiscalBE,FiscalCz,FiscalCz2,FiscalCz2Resender,EetHttpClient,FiscalEs,fiscalEsOld,FiscalHu,FiscalIt,FiscalPl,ReservationHistoryLineParser,test}.php`, `lib/fiscal/reports/` (GDPdU-DTDs), `lib/fiscal/cert/` (nur Zertifikatsdateien Typen: Autonomo/Empresa/Representante/Dispositivo je .p12/.pem-Variante + `_pin`-Dateien sowie CA-Baum – baskische TicketBAI-Zertifikatstypen; Inhalt nicht gelesen/nicht übernommen), `models/mod_chilkat.php` (Österreich-Krypto/Signatur), `models/mysql/mysql_w_dsfinvkmodel.php`, `controllers/maintain.php`+`views/maintain/austria.phtml` (A-Trust-Service-Konsole), `layouts/pms.phtml` (TSE-Ausfall-Banner), `controllers/a_jpos.php`.

Konfigurationsspeicher: **keine eigenen Tabellen**, sondern die generische Code-Tabelle `c_code` (FIELD/CODE/CONTROL, CONTROL = Komma-getrennte Liste, Positionsbedeutung implizit!), `c_number` (Zähler/State je POS) und `c_genera` (globale Settings). Eigene Tabellen nur `s_tse` und `s_tsebackup`.

## 2. Funktionskatalog

Rollen-Hinweis: `w_tse`/`w_tsecloud` → `checkSecurityLevel(20)`, `w_fiscales` → `checkSecurityLevel(99)` (nur Supervisor/ASSD-Support). Signieren selbst läuft im Kontext des jeweiligen Kassenbenutzers (kein Extra-Recht).

### 2.1 Deutschland – Signierung im laufenden Betrieb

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

### 2.2 Deutschland – Hardware-TSE (Epson/Swissbit „TSE1“ über TCP, Chilkat-Socket)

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

### 2.3 Deutschland – fiskaly Cloud-TSE (KassenSichV-Middleware, API v2)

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

### 2.4 Österreich (RKSV, A-Trust Cloud-HSM) – `SIGCREATE=2`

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

### 2.5 Deutschland – Prüferexporte (DSFinV-K, GoBD/GDPdU, Reservierungsprotokoll)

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

### 2.6 Spanien (TicketBAI / Veri*factu über fiskaly SIGN ES) – `SIGCREATE=8`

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

### 2.7 Tschechien (EET) – `SIGCREATE=3`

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

### 2.8 Italien (Fiskaldrucker Epson FPmate) – `SIGCREATE=4`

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

### 2.9 Polen (Fiskaldrucker / efsta EFR-Proxy) – `SIGCREATE=5`

**F-BIL-470 Fiskalbon Polen (`FiscalPl::sign`)**
- Konfig: `c_code(poland, <POS>)` CONTROL `EFR-URL, Z-Report-Flag`; MwSt-Gruppe: `c_code(poland, vat<Satz*100><VAT-Code>)` (dann nur Satz), letzte Stelle CONTROL = `TaxG`; fehlende Zuordnung → Fehlermeldung aus Check `vatpl`. Zahlart je Zahlungsartikel `ARGR3` = `PayG` (nur positive Zahlungen, nur wenn ARGR3 gesetzt).
- Format (efsta ESR): `<Tra><ESR TL=<Haus> TT=<POS> TN=<POS/Rechnungsnr>><PosA><Pos Amt PN Qty Pri Dsc TaxG/>…</PosA><PayA><Pay Amt PayG/></PayA></ESR></Tra>`; Rechnungsvariante (`FACTURA` gesetzt): `DT="Invoice" DN=<POS/Kennz/Nr>` + `<Ctm Nam Adr Zip City Ctry TaxId>` (TaxId = `DOCNUM`); Rückgabe (`AMOUNT<0`): `NF="Return"`, negative Preise, keine Zahlungen. Wichtig: Polen erlaubt **keine** 0-Beträge und gemischte Vorzeichen (alle Positionen gleiches Vorzeichen). 
- Erfolg: `Result RC="OK"`; `MESSAGE` = `<Fis …/>`-Element (Fiskalkennungen), `SUPPLI` = `ZI` (Z-Nr.) + `FN` (Bon-Nr.) je 4 Zeichen; `DOCNUM` = Kunden-Steuernr. (`MATCH2`) bei Rechnung.
- Quelle: lib/fiscal/FiscalPl.php:10-150, models/mod_bill.php:1081-1100.

**F-BIL-471 Storno/Rückgabe Polen, Z-Bericht, isAlive**
- `void`: erzeugt Gegenbuchung mit positiven Beträgen aus negiertem Original; Z-Bericht beim Schichtende `<Tra><ESR … NFS="Z"/></Tra>` wenn Flag ≠ `N`; `isAlive` fragt `…/peri/print/state` (URL aus `register` ersetzt) mit 5 s Timeout, `ErrorCode` im Body = nicht verfügbar. HTTP-Basic-Auth aktiviert, 30 s. Quelle: lib/fiscal/FiscalPl.php:151-315, controllers/s_eod.php:949-960.

### 2.10 Ungarn (Online-Rechnung über szamlazz.hu-Agent, NAV-Meldung durch Dienstleister) – `SIGCREATE=7`

**F-BIL-480 Rechnung ausstellen (`FiscalHu::huInvoice('invoice')`)**
- Zweck: Rechnungen werden beim Rechnungsdienst „szamlazz.hu“ (Agent-API) erzeugt, der sie an NAV Online-Rechnung meldet; als Beleg-Referenz kommt die Rechnungsnummer (→ `s_jhead.MESSAGE`) und die Kundenportal-URL (→ `SIGNATURE`).
- Voraussetzungen/Konfig `c_code(hungarynav, …)`: `exclude` (POS ohne Meldung → still Erfolg), `apikey`, `einvoice` (e-Rechnung ja/nein), `paytype`, `prefix` (Rechnungsnummern-Präfix, `*pos` wird durch POS ersetzt), `unit` (Mengeneinheit), `tax-hu`/`tax-other` (PHP-Ausdruck, der per `eval` das Steuer-/Kundenfeld liefert – Inland vs. Ausland nach `nation1=='H'`), `taxloc`, `taxeu-hu`/`taxeu-other` (EU-Steuernr., ebenfalls `eval`), `vat-<VAT-Code>` (USt-Schlüssel je Zeile, sonst `JTAX`), `payexclude` (Zahlarten, die nicht als bezahlt gemeldet werden). Fehlende Einträge → Fehlermeldung „… not configured (hungarynav)“.
- Regeln: nur `JINVNO < 50000000`; Fälligkeit = `creditdue` der Reservierung falls Zahlart 4 > 0 (Kredit) und `creditdue >= Rechnungsdatum`, sonst +14 Tage, sonst Rechnungsdatum; Währung HUF oder EUR/EURO (MNB-Kurs aus `c_code(exchange, EURO HUF|EUR HUF)`, nur wenn `USER='*MNB'` (automatisch aktualisiert), sonst Fehler „Exchange rate of MNB required by automatic updates.“), andere Währungen verboten; Zeilenberechnung brutto = round(AMOUNT, 0 bei HUF / 2 sonst), Steuer = brutto/(100+JTAX)*JTAX (gerundet wie brutto), netto = brutto − Steuer, Netto-Stückpreis = round(netto/Menge, 2); Zeilentext `<Datum> <ARTD1>`; Kundendaten aus Gast (Rechnungsgast `s_guest_i` vorrangig). Kundenspezifisch hart codiert: Org `MHP` (Hostel-Kunde) mit eigener Zahlart-Übersetzung (CASH/CCard/Bank → ungarische Begriffe) und Dokumenttyp-Logik Anzahlung (`deposit`)/Schlussrechnung (`final`) über Artikel 5000 und abweichendes Erfüllungsdatum.
- Danach `xmlszamlakifiz`: Zahlungen (Zahlarten 1–4 ohne `payexclude`) werden als „kifizetve“ (bezahlt) an die Rechnung gemeldet, damit der offene Saldo stimmt.
- Quelle: lib/fiscal/FiscalHu.php:6-560, models/mod_bill.php:1025-1042.

**F-BIL-481 Storno-Rechnung Ungarn (`huInvoice('void')`)**
- Nur wenn Original `MESSAGE` (Rechnungsnr.) hat: `xmlszamlast` (Storno-Rechnung zur Nummer), Antwort Header `szlahu_vevoifiokurl`. Quelle: lib/fiscal/FiscalHu.php:~330-440, models/mod_bill.php:1905-1922.

### 2.11 Belgien (Registrierkasse/FDM „Zwarte Doos“ via efsta ESR) – nicht produktiv verdrahtet

**F-BIL-490 `FiscalBe` (Entwurf)**
- Wie Polen über ESR-XML (`<Tra><ESR TL TT TN TaxId OprSSN>` plus `Cat`/`CatN` je Position), Konfig `c_code(belgium, <POS>)` CONTROL `URL, USt-Nr (BE-Präfix normalisiert), Bediener-SSN`; USt-Zuordnung `belgium/vat<Satz><VAT>` CONTROL `TaxG,Cat,CatN` (Test: 21 %=A, 12 %=B, 6 %=C, 0 %=D); `clockIn`/`clockOut` (NFS=LOGIN/LOGOUT: Bediener an-/abmelden, Belgien verlangt Operator-Registrierung), `isAlive`. Nur über Testaktionen (`an_helper/testFiscalBe*`) aufrufbar, **keine Hooks in `mod_bill`, `s_eod`**. Eine alternative GraphQL-Variante für das FDM (HMAC-SHA1-Auth, Endpunkt `sdk.zwartedoos.be`) liegt als `FiscalBe.php.GraphQl` ungenutzt.
- Quelle: lib/fiscal/FiscalBE.php:1-394, lib/fiscal/FiscalBe.php.GraphQl, controllers/an_helper.php:2360-2530.

### 2.12 Querschnitt

**F-BIL-495 Fiskal-Dispatch nach `s_firm.SIGCREATE` (je Haus genau ein Verfahren)**
- Werte: ` `=keins, `2`=AT, `3`=CZ, `4`=IT, `5`=PL, `6`=DE, `7`=HU, `8`=ES; Hooks: Billing (`completeInvoice`), Storno (Rechnung/Reservierung/Journal), Vorab-Alive-Check bei Kartenzahlung (nur DE, IT, PL), Schichtende/Eröffnung (DE, IT/PL Z-Bericht), Transfers (DE). Nicht fiskalische Nummernkreise: `JINVNO >= 50000000` (interne Kasse/`INVNO_ST=Y`) umgehen IT/PL/HU/ES-Meldung; **DE verbietet** `INVNO_ST=Y`.
- Zusatz: Belegnummern bei DE nach Tag getrennt (`SPLITPER` wird bei `SIGCREATE=6` wie `Y` behandelt: Nummernkreis je Tag).
- Quelle: models/mod_bill.php (Zeilen siehe oben), models/mod_f_rb.php:4609-4720, controllers/s_eod.php, controllers/s_move.php.

**F-BIL-496 Fiskal-Daten am Beleg / Belegausgabe**
- Je Beleg werden `SIGNATURE` (DE: TSE-String/QR-Daten, AT: JWS, CZ: FIK/POK, IT/PL: Drucker-Antwort, HU: Kunden-URL, ES: `tbai;url`), `MESSAGE` (AT: Signaturnachricht; CZ: Verkaufsdaten + BKP/JSON; IT/PL: Fiskalzeilen; HU: Rechnungsnr.; ES: `invoiceId;clientId;data`), `DOCNUM` (IT: Drucker-Seriennr.; PL/HU: Kunden-Steuernr.), `SUPPLI` (IT/PL: Z-Nr.+Bon-Nr.) gespeichert; Ausdruck/QR-Code erfolgt in den Rechnungs-/Bon-Vorlagen (Report-Engine, in DB/Migrationen, nicht im PHP). Aufgabe Neubau: QR-/Belegtexte je Land als Template-Bausteine. Quelle: models/mod_reservation.php:5103-5110, models/repositories/JournalEntryRepository.php:78-195.

## 3. Daten

- **c_code (Konfiguration, FIELD → CODE → CONTROL kommagetrennt, positionsabhängig!)**: `germany/exclude` (POS ohne TSE), `germany/exclude2` (Journal-Maske: „OK“-Anzeige für ausgeschlossene POS), `germany/mwstgrenze` (14), `germany/cloud` (`url,apiKey,apiSecret,orgId`), `germany/pin` (verschlüsselter Admin-PIN), `germany1/<POS>` (Hardware: `clientId/Seriennr,IP,Port,SSL,deviceId,vendortype`; Cloud: `Seriennr,tseId,clientId`), `germany1/e_<POS>` (Archiv-Kopie), `fiskaly/adminPUK` (ungenutzt), `dsfinv_k1/<Konto|Artikel>` (Geschäftsvorfall-Mapping), `dsfinv_k2/<Konto|Artikel>` (Zahlart-Mapping) + `vat1..3` (PHP-Code!) + `keine_ust_zuord`, `austria/{credentials,url,url-live,aeskey,ust,article,exclude}`, `czech/{url,cert,credentials,vat}`, `italy/<POS>` und `italy/iva…`, `poland/<POS>` und `poland/vat…`, `hungarynav/*`, `belgium/<POS>|vat…`, `spain/{cloud,taxnumber,passport}`, `spain1/<POS>` (`signerId,clientId`), `receipt/<code>` (Zeichen 27 = vollständige Rechnung ES), `tbai/*` (tot).
- **c_number**: `pos-<POS>` (ANUMBER = Schichtdatum+Nr+Status; NNUMBER = Belegzähler; AT: SIGNATURE3–6; CZ: SIGNATURE5/6), `tse-<pos klein>` (ANUMBER = Datum der letzten TSE-Sicherung), `journalno`, `gledger`.
- **c_genera** (globale Settings, `readGeneraField`): `tsecloud` (Y = fiskaly-Cloud statt Hardware, wird auch über `CSettings::readSetting` gelesen), `tsehosts`, `tseausfall`, `tseexport` (Export-Pfad), `aopenpos`, `version`, `currency`.
- **s_firm**: `SIGCREATE` (char 1, Länderschalter), `INVNO_ST` (abw. Nummerierung), `ACCOUNT_CA` (Bar-Konto), `ACCOUNT_P`, `ACCOUNT_C` (Prepayment/City-Ledger), `TIMEZONE`, `ORGC/FIRMC` (Gästestamm-Referenz), Adress-/Steuerfelder.
- **s_tse**: SERIAL (char 68, PK, HEX-Seriennr.), SIGALG, TFORMAT (`unixTime`), ENC (`UTF-8`), PUBLICKEY, CERT (mediumtext), PUK (char 30, AES-verschlüsselt), CLOUDTSSID (char 36), USER, CDATE, WDATE. Keine ORG/FIRM-Spalte → TSE-Tabelle ist je Datenbank/Mandant, DSFinV-K liest alle TSE.
- **s_tsebackup**: PK (ORG, FIRM, JPOSNO, DATEFROM), TSEDATA longblob (zlib(base64(TAR))), DATETO, USER, WDATE.
- **s_jhead**: `SIGNATURE` mediumtext, `MESSAGE` mediumtext, `DOCNUM` char 20, `SUPPLI` char 8, `FACTURA` char 3 (Zeichen 1 = Form-Kennz., 2 = Rechnung, 3 = Storno), `JMATCH` char 9 (AT: start/monat/schluss), `JSTATE` (3 = storniert), `TRANSACT` (05/10/12/15/16/24/25/40 …), `JGROSS1..4`/`JTAX1..4`/`ETAXA1..4`, `JPTYPE1..4`/`JPAMOUNT1..4`, `JINVNO` (≥ 50 000 000 = nicht fiskalisch), `JDAYNO` (Schicht), `JPOSNO`.
- **s_eod**: PK (JOURNAL, JPOSNO, ZNUM); JINVNOS/JINVNOE (erste/letzte Bonnr der Schicht), PAYALL, PAYCASH, STNR, USTID, L_NAME/L_*USTID (Ort), POS_SERIAL (= `germany1.CONTROL[0]`), POS_VERSION (PMS-Version).
- Auffälligkeiten: (1) Konfiguration als CSV in einer Spalte, Positionssemantik nur im Code; (2) `germany1` hat je nach Modus **zwei Bedeutungen** der Felder 2/3 (IP/Port vs. TSE-/Client-UUID); (3) `germany` gilt auch in `w_fiscales` (ES) im Code teils mit `germany`-Key statt `spain` (Löschfunktionen) – Verwechslung; (4) `SUPPLI` char 8 nimmt zwei 4-stellige Zähler auf; (5) Bar/Unbar im DE-Beleg nur über Kontoabgleich `ACCOUNT_CA`; (6) Tabellenname `s_tsebackup` vs. Modellname `s_tse_backup` im Code (Migration `w_tsebackup`).

## 4. Schnittstellen / Jobs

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

## 5. Schwächen / Fehler im Altsystem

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

## 6. Empfehlung Neubau (DE zuerst, Rest v2+)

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

## 7. Offene Fragen an Alex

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

## Nicht im Detail analysiert

- `views/w_fiscales/view.phtml` (70 KB), `views/w_tse/view.phtml` + `fiskaly.phtml` (je ~65 KB), `views/w_tsecloud/view.phtml` – nur Aufrufe/AJAX-Endpunkte erfasst, kein vollständiges Feld-/Layoutinventar (Buttons ≈ Controller-Aktionen); `.old`/`.old2`-Dateien (`w_fiscales.php.old*`, `view.phtml.old*`, `FiscalEs.php.old*`) nur als Hinweis.
- `lib/fiscal/dsfinv_k.php` Zeilen 1160–1770 (GoBD-Journal/Kontenblatt/Summenliste/MwSt – Buchhaltungsexport, gehört auch zu Bereich Buchhaltung), 1773–3309 (`r_jpos01d`, `dsfinvk2` weitgehend Duplikat von `start`) – nur Struktur geprüft.
- `models/mysql/mysql_w_dsfinvkmodel.php` (temporäre Tabellen `r_jhead`, `w_journal`, `r_lines_*`) – nicht zeilenweise.
- `lib/fiscal/FiscalCz.php` Details `signxml_cz`/`pkeys_cz`/`parse_cz`, `lib/fiscal/fiscalEsOld.php` XAdES-Teil, `FiscalIt::fiscal_it` Direct-IO-Details, `FiscalHu` Storno-/Zahlungsdetails (Zeilen ~330–560), `FiscalBE::void`.
- `lib/fiscal/cert/*` (nur Dateitypen, Inhalte bewusst nicht gelesen), `lib/fiscal/test.php` (Hostel-Report, kein Fiskalbezug).
- Druckvorlagen (QR-Code, TSE-Zeilen am Bon) liegen in Report-Definitionen der DB/Migrationen (`custom/*.json`, `migrations/swi001/*`) – nicht ausgewertet.
- `controllers/an_helper.php` Test-Aktionen für Belgien (nur Aufrufbeispiel), `tests/lib/fiscal/*` (nur als Hinweis auf Testabdeckung CZ/CZ2).
