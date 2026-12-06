# 06 – Schnittstellen, APIs, Online-Buchung, Integrationen, Importe, Cronjobs, MCP (Kürzel INT)

Stand der Analyse: nur Lesen der Code-Kopie `/home/pi/pms-legacy` (nichts ausgeführt, keine Zugangsdaten verwendet oder übernommen). Status: **Entwurf, wird abschnittsweise ergänzt** (Abschnitte 1–2 teilweise; Rest folgt).

## 1. Überblick

Das Alt-PMS ("PMS3", PHP, eigenes MVC-Framework, Mandanten = `ORG`/`FIRM`, Konfiguration überwiegend in der Tabelle `c_code`) hat **keine einheitliche Integrationsschicht**. Schnittstellen sind historisch gewachsen:

1. **`controllers/api.php`** (7236 Zeilen, ~35 Aktionen): Sammel-Controller für fast alle externen Partner (Kassen, Telefonanlage, BI, CRM, DSGVO-Tool, Reisebüro-/B2B-Buchung, Channel/Agent, Check-in-Web, SSO-Callbacks). Jeder Endpunkt hat eigenen Auth-Mechanismus (Key aus `c_code`).
2. **`controllers/apiV2.php` + `lib/apiV2`** (sauberer, Router `Bramus`, OpenAPI-Skizze `apiV2.yml`): Gast-Web-Check-in ("WCI Direct") mit Zugriffstoken pro Reservierung.
3. **`controllers/roommatik.php` + `lib/kiosk`**: REST-API für Self-Check-in-Kiosk (Roommatik) mit API-Key + Kiosk-ID.
4. **`controllers/m_internet.php`** (9629 Zeilen) + `s_internet.php`: die "Internet-Schnittstelle" = Pull/Push mit einem externen Interface-Server (Buchungs-Download als XML, Upload von Preisen/Kontingenten/Einheiten/Seminaren/Housekeeping/Web-Check-in-Daten/DNR-Liste/TripAdvisor). Läuft interaktiv, per Cron und als Live-Push (`api/rq_oldinterface`).
5. **Cron/Jobs**: `CronMiscController` (Aktionen `cronMisc/...`), `m_internet/cronInternetBookings`, `GastronoviSyncController`, `fairmas/writeXmlToExportFolder`; Scheduler laufen extern (siehe Abschnitt 4).
6. **Importe/Updates**: `w_import2` (Excel→Stammdatentabellen), `m_update`/`s_updates` (Settings/Artikel/Preise per FTP/DB-JSON-Dateien verteilen), `w_update` (Massen-Reservierungsmigration), `scripts/` (Einmal-Importe je Kunde).
7. **Zahlungs-/Fiskal-/Buchhaltungsmodule** (`lib/payment/*`, `lib/fiscal/*`, `lib/export/*`, `lib/accounting`) – gehören inhaltlich zu anderen Bereichen (Zahlung/Buchhaltung); hier nur als Schnittstelle gelistet.
8. **`pms-mcp-server/`**: Node-MCP-Server (siehe Abschnitt 4.9, folgt).

Beteiligte Dateien (Auswahl): `controllers/api.php, apiV2.php, apiV2.yml, roommatik.php, m_internet.php, s_internet.php, CronController.php, CronMiscController.php, GastronoviSyncController.php, heartbeat.php, cloudprint.php, printerOfflineAccess.php, m_update.php, s_updates.php, w_update.php, w_import2.php, maintain.php, m_ccweb4t.php, m_pca.php, fairmas.php, export.php`; `lib/apiV2/*, lib/hotapi/*, lib/wciDirect/*, lib/kiosk/*, lib/gastrofix/*, lib/vectron/*, lib/fias/FiasGateway.php, lib/http_requests.php, lib/CAdfsJwt.php, lib/yield_plain*.php`; Formate `Activity.wsdl, Activity.xsd, Common.xsd, Name.xsd, PmtPosting.xsd, Reservation.xsd` (HTNG-Schemas); Tabellen `c_code` (alle Keys/Konfigs), `s_internet`, `s_customer`, `s_aupd`, `c_number` (Sync-Zeitstempel), PMSI-Log (`CMySQL_PMSILogModel`), `s_reser*`, `s_guest*`, `s_rstatus`, `s_journal`.

### Querschnittsmuster (Auth, Antwort, Konfiguration)

- **Auth** fast immer: Key im POST-Body (`skey`/`key`) oder Header `X-Api-Key`, geprüft per `c_code`-Lookup (`$this->ch->getCode('<feldname>', $key)`). Keys liegen **im Klartext** in `c_code`. Systembenutzer je Schnittstelle (`*PMSI`, `*WCI`, `*FIAS`, `*VECTRON`, `*GASTROFIX`, `*APIV2`, `*CRON`, `*DATAPROT`).
- **Antwort**: gemischt – JSON (`{error:…}` mit HTTP 200!), XML, Klartext, Base64-XML. `api::response()` kann JSON oder XML (`format=xml`) mit `Access-Control-Allow-Origin: *`.
- **Konfiguration**: Positionsbasierte Substring-Strings in `c_code.CONTROL` (z. B. `substr($control,52,1)`), komma-/semikolon-getrennte Listen. Im Neubau durch typisierte Settings ersetzen.
- **Ein Mandant je Request**: `api.php` loggt als `*PMSI` ein und nutzt `c_genera` org/firm der Instanz; Haus wird teils per Parameter (`firm`, `property_id`, `houseId`) gewählt.

## 2. Funktionskatalog

Legende Rollen: "Extern/Key" = keine PMS-Benutzer-Rolle, nur API-Key. Quelle = `controllers/api.php:Zeile` falls nicht anders angegeben.

### 2.1 api.php – Dispatcher und Allgemeines

**F-INT-001 – API-Dispatcher / Systemlogin** (`api.php:29-202`)
Zweck: Einstieg für `/api/<action>`; `userModel->apiLogin('*PMSI')`, lädt org/firm/Währung, protokolliert unbekannte Aktionen in PMSI-Log (404). Fehler → `APIException`-Status oder "General error".
Aktionen: rq_readreservation, yhareadreservation, yhareadguest, rq_oldinterface, rq_getavailability, rq_test, assdserver, wciGetReservation, wciMakeKeyCard, wciSetCheckin, getBreakfast, logBreakfast, getBiData, setHousekeeping, recordPosSale, fias, getStatData, createReservation, createPayment, getCustomer, getXview, sjhLoadCrm, kertos*, datev, datevApiAuth, foodNotify, sjhGetReservations, ssoAzureCallBack, ssoAdfsCallBack, emailBookingConfirmation, gastrofix, vectron, guestApi{Stays,Guests,Spaces,SpaceTypes}, tac, rawApi{Reservation,Stays,ModifyReservation,ModifyGuest}.
Auffälligkeit: leere `…Action()`-Methoden existieren nur, um Framework-Warnungen "Action not found" zu unterdrücken.

**F-INT-002 – Health-Check `rq_test`** (`:2551`) – GET liefert Klartext "API Server is running <org>/<firm>", sonst 404. Ohne Auth.

**F-INT-003 – Antwort-Formatierung** (`:2988 response`, `:3031 formatAsXML`): Status/success/message/result, optional XML.

### 2.2 Reservierungen für Gruppen-/Agent-/Partner-Systeme

**F-INT-010 – `rq_readreservation` (PMSS-Lesen, XML)** (`:2591`, `:3216 createReadReservationXML`)
Zweck: Partner (Gruppenbuchungs-/CRS-System) liest Reservierung(en) per Suchbegriff `sterm1/sterm2`. Auth: `skey` ∈ `c_code` Feld `pmsskey`. Antwort XML (DOMDocument) mit Reservierungs-, Pfad-, Gast-, Zimmer-, Preisdaten; Fehler als `<error>` mit HTTP 200; jeder Aufruf in PMSI-Log. Quelle `:2591-2631, 3216-3411`.

**F-INT-011 – `yhareadreservation` / `yhareadguest`** (`:2633`, `:3413`, `:6017`)
Variante für YHA-Hostelverband (Youth Hostel Association): gleiche Auth (`pmsskey`; Gast-Variante nur Header `X-Api-Key`), Suche per E-Mail / Gastnummer (10-stellig linksbündig aufgefüllt) / `user05`. Eigenes XML bzw. JSON. Hängt mit Cron `yhaGuestMerge` (F-INT-084) zusammen.

**F-INT-012 – `rq_oldinterface` (Live-Push von Buchungen)** (`:2675`)
Zweck: Gruppen-Agent/Buchungsserver schickt Buchungs-XML direkt (statt Pull) → `m_internet->saveAction($xml)` → `createPMSIBookings`. Siehe F-INT-100ff. Antwort `<response><success>N</success><message>…`.
Auth: kein expliziter Key-Check im Aufruf selbst sichtbar (Schutz vermutlich nur über IP/Netz). **Prüfen.**

**F-INT-013 – `rq_getavailability`** (`:2686-2970`)
Zweck: Verfügbarkeit + Preise für Website/Buchungsmaschine als XML (`pmsdata-availability`). Auth: `skey` ∈ `pmsskey2` (XML- oder Form-Post). Eingaben: arrival, departure (leer = Lasttest), Haus, ggf. Gäste-Code/Artikel (Preislogik `w_guestcode`/`w_article`).
Regeln: Kontingent-Modus je Haus (`QUOTA_NO` leer → "1", sonst "I" = Webkontingent 2012), `freesale`-Formeln aus `c_code` (`freesale`/`1`,`2`; Formeln im PMS2-Format wie `MIN(#[16],150)` werden in PHP übersetzt und ausgewertet – `SaferEval`), Ergebnis je Datum: allotment, freesale, products (Preise je Produkt). Quelle `:2686-2970`.

**F-INT-014 – `assdserver` (Alt-Interface von 2010 für A&O)** (`:3595-3718`)
Auth: `skey` ∈ `c_code` `assdserver`; `CONTROL[0..10]` = definitive Allotments. Kommandos (Position im String): `RALL<ddd>` (Verfügbarkeit je Zimmertyp/Tag, Ausgabe `SEND<YYYYMMDD>#<hex-Typ>/<frei>/…;`), `ROOM<YYYYMMDD><ddd>` (freie Zimmer je Tag gruppiert nach RTYPE+BED, aus Tagesansicht `CCalendar a_dayview`, ohne gesperrte/definitive). Klartext-Protokoll, Zimmertypen hex 1..15 (rtex = erweitert).

**F-INT-015 – `createReservation` ("CRSdirect-API", B2B-Buchung)** (`:1738-2160`)
Zweck: Reisebüro/Veranstalter ("Customer" in `s_customer`) legt per Login-Name direkt Gruppenreservierung an. Auth: `skey` ∈ `crsskey` + `loginname` (`s_customer.LOGINNAME`, ACTIVE='X').
Kundenkonfig `s_customer`: ALLOTMENT ('Y' Kontingent reduzieren / 'Z' optional per `reduce_q` / sonst Freesale), SEARCHTYPE 1..4 (1=Personen je Zimmertyp `rtypes[]`, 2=Gesamtzahl `number`, 3=Zimmeranzahl single/double/triple/quad → Personen = s+2d+3t+4q, 4=Split n1..n6), TEMPLATE (Auto-Zimmerzuteilung), REGCODE/REGCODEV (void), GUEST_R/I/G/RCO/GCO, GUARANTEE, CXL, RUSER01..07, BOARDTYPE, GUESTENTRY.
Ablauf: Validierung → Reservierung im Speicher (`CReservation`) → Prüfung Kontingent (Gesamt/je Zimmertyp; ohne Kontingent: Block `GUESTCODEB` Limit) → automatische Zimmerzuteilung → Freesale-Überbuchungscheck (booked_r ≤ free_r) → Gast ggf. speichern → Speichern → bei Fehler 2. Zuteilungsversuch, sonst Auto-Storno (REGCODEV) → ggf. `s_cc` (Karte) → Rechnung/Output.
Fehlercodes (`errorno`): 100 Zuteilung fehlgeschlagen, 102 Freesale überbucht, 130/132/134 Speichern/Auto-Storno, 200/201/202/204 Kontingent, 300/302/304/306/307/310 Eingabe, 400–404 Auth/Login/Session.
TODOs im Code: Restriktionen prüfen, Kontingente-Upload nach Speichern triggern, Überbuchung nachträglich neu zuordnen. Quelle `:1738-2160`.

**F-INT-016 – `getCustomer`** (`:2509`) – Login-Name oder E-Mail → Kundenprofil (`s_customer`, lowercase-Keys) + Labels (`c_code_d` Form `api` Field `subject`). Auth `crsskey`. Fehler 400–403.

**F-INT-017 – `createPayment` (Zahlungsbuchung, "Test, nicht benutzen")** (`:1641`) – bucht Betrag auf Reservierung per `s_acc::book` mit **hartkodierten** Konten/Transaktion/POS. Kommentar: Test 16.12.2023 – "don't use". Im Neubau nicht übernehmen (Zahlungsschnittstelle stattdessen sauber über Payment-Provider-Webhooks).

**F-INT-018 – `getGuestNumber` / `createGuest` / `updateReservation`** (`:1551-1630`, `:2179`, `:2306`) – interne Hilfen: Gastnummer aus Nummernkreis `c_number` (geteilt `sharedgnum=Y` oder pro Haus) mit Sperre (3×1 s Retry), Format 10 Zeichen rechtsbündig; `checkValidGuestNumber` per ungeschütztem SQL (Injection-Gefahr).

**F-INT-019 – Raw-API (Admin-/Integrator-Zugriff auf Rohdaten)** (`:6601-7236`)
- `rawApiReservation`: Key `rawskey`, Eingabe org/firm/ident + `grids[]` → liefert Reservierungs-Grids (s_reser, s_reser_p, rb, pr, journal …).
- `rawApiStays`: Aufenthaltsliste.
- `rawApiModifyReservation`: Key `rawmodskey`; Eingabe `ident`, `gridChanges[]`; Sperre über `LockHelper` (Fehler "Reservation is locked" inkl. Sperrinhaber), arbeitet auf `CReservation` aus Pool; schreibt Grid-Änderungen generisch.
- `rawApiModifyGuest`: Key `rawmodskey`, `mode` view|edit, `guest`.
Zweck: Eigene Integrationen/Importe ohne Spezial-Endpunkt. Risiko: sehr mächtig, schwache Validierung. Neubau: gezielte, versionierte Endpunkte statt Raw-Grids.

### 2.3 Check-in-Web (WCI) und Gäste-Self-Service

**F-INT-030 – `wciGetReservation`** (`:3725`) – POST (skey,mailtype,firm,ident) liefert Base64-kodiertes XML mit Reservierungsdaten für die externe Web-Check-in-Seite (E-Mail-Link an Gast). Auth: `skey` ∈ `webskey`. Konfig über `c_code`-Felder `webagent, webfields, webrooms, webtabsdis, webgeneric, webextras`, Filter `webupload2` (`<mailtype> R1..R3`). `ident='*all'` = alle laut Upload-Filter. **SQL-Injection**: `ident` wird unmaskiert in Filter eingebaut. Quelle `:3720-3810`, Erzeugung `m_internet::internetOneUploadWebCheckinReservations` (`m_internet.php:7735`).

**F-INT-031 – `wciMakeKeyCard`** (`:3817`) – erzeugt Zimmerschlüssel (Türschloss-Encoder) für Reservierung/Zimmer/Bett über `s_card::wciCard(ident,room,bed,encoder)`; `encoder` = POS für `card_conf`. Antwort XML `<status>OK` / `<error>`. Auth `webskey`.

**F-INT-032 – `wciSetCheckin`** (`:3879`) – setzt Check-in/Check-out (`CHECKIO`) je Pfad (`s_reser_p`), Benutzer `*WCI`, Prüfung Reservierung gesperrt, Transaktion, Historie (`addHistory`) und Reserlog; Antwort JSON `{status:'Success'}`. Auth `webskey`.

**F-INT-033 – apiV2 WCI-Direct (neue Web-Check-in-Strecke)** (`controllers/apiV2.php`, `lib/apiV2/*`)
Router-Endpunkte (Basis `/apiV2`, CORS `*`, Header `X-Pms-Access-Token`):
- `GET /wciDirectConfig` (öffentlich): Länder, Nationalitäten, Hausname, Diäten, Zimmertypen, Kurtaxe-Optionen, je Sprache D/E (`de`/`en`), fehlende Übersetzungen werden aufgefüllt, deaktivierte/ausgeschlossene Optionen (`excl_<feld>`) entfernt.
- `GET /accessTokenInfo`: löst Token → Reservierungs-ID.
- `GET /reservations/{id}`: Reservierung inkl. stays (Zimmer/Betten, Supervisor-Zimmer mit Geschlechtsrestriktion optional), guests, checkIn-Status, `config` (Feldkonfig je Gasttyp, `xlsImportEnabled`, `minimumAge`).
- `POST /reservations/{id}/guests`: Teilnehmerliste setzen (Mapper `ApiV2GuestMapper`, Pflicht: Nachname).
- `PUT /reservations/{id}/checkIn`: Check-in mit **Pflicht-Signatur (Data-URL)**: pro Pfad CHECKIO='0' (= Web-Check-in), optional pro Zimmer, optional Zimmer fixieren (`fixrooms`), Signatur als Datei `check-in-signature.png` in `s_auto` (Typ RG/CS), Diät-Codes→Verpflegung (`updateBoards`), Kommentar → Memo, benutzerdefiniertes Feld je Ereignis (`events`: link-sent, participants-saved, check-in-complete → RUSERxx=Wert), Historie je Pfad, Teilnehmerliste/Meldeschein als PDF rendern (`ParticipantListRenderer`) und Signatur löschen. Transaktion + Reservierungssperre.
- Test-Token (`ApiV2TestReservation`): synthetische Beispiel-Reservierung für Entwickler.
Konfig (`c_code` Feld `wci_direct`): `sign_in_url` (Muster Link), `xlsimport`, `fixrooms`, `supgender`, `minage`, `events`, Feldkonfig `regfld/supfld/mainfld`, `housename`. Link-Erzeugung: `WciDirectService::getSignInUrl` (Token 10 Zeichen, eindeutige Großbuchstaben+Ziffern, ein Token je Reservierung).
Fehlercodes `ApiV2Exception`: resourceNotFound, accessTokenMissing, invalidAccessToken(ForReservation), reservationNotFound, reservationLocked, checkInSignatureMissing, guestLastNameMissing, unexpectedError.
Daneben: separate React-Webapp `docker/wci-direct-agent|wci-direct-dev` (nicht in Kopie).

**F-INT-034 – Roommatik-Kiosk-API (Self-Check-in)** (`controllers/roommatik.php`, `lib/kiosk/*`)
Auth: Header `X-Api-Key` + `X-Kiosk-Id`; Konfig `kiosk` in `c_code` (CSV: apiKey, Transaktionscode, + Key/Value `allowDirtyRoom, allowProblemRoom, createKeys, allowMultipleOpenInvoices, allowMultiplePaths`, `pos`, Konten je Zahlungsart). Leerer Key wird abgelehnt.
Endpunkte: `GET /dateTime`, `GET /reservations`(Suche), `GET /reservations/{id}`, `POST /reservations/{id}/guests`, `DELETE …/guests/{n}`, `PUT/DELETE …/rooms/{roomId}/checkIn`, `POST …/payments`, `POST …/guestDocuments`, `PUT/DELETE …/lock` (Reservierungssperre während Kiosk-Vorgang).
Check-in-Sperrgründe (`KioskCheckInBlockReason`): tooEarly (Anreise in Zukunft), moreThanOnePath, multipleOpenInvoices, doNotRentList (Blacklist), unsupportedReservationType. Optional Schlüsselerzeugung. Sprache per ISO-Code in GET-Parameter. CORS nur lokal (Swagger).

### 2.4 Kassen, Gastronomie, Telefon (Operative Anbindungen)

**F-INT-040 – Gastrofix-Kasse "InvoiceToRoom"** (`api.php:~165`, `lib/gastrofix/*`)
XML-RPC-artig: Root `<method name=…><authentication clientkey=…>`; Methoden `GetVersion`, `RoomsLookupList` (Zimmer-/Gast-Suche für die Kasse, Filter checked-in, Feld+Muster), `InvoiceToRoom` (Kassenrechnung auf Zimmer buchen), `RoomsGetList` (Legacy, no-op). Auth: `clientkey` ∈ `c_code pmsgf/clientKey`; Artikel `pmsgf/article`. Buchung via `DiningChargeProcessor::addCharge` (Datum = lokales Hausdatum, Referenz "Rechnungsnr / Zeit", Betrag in Cent, Währung) in `s_reser_pr`, Reservierung `BILLED='O'` (offene Rechnung), Reservierungssperre (Dialog-ID Gastrofix), Benutzer `*GASTROFIX`; jede Anfrage + Antwort + Dauer in Log-Tabelle (`GastrofixRequestLogger`). Fehlercode "103.10" (Auth/Reservierung unbekannt/gesperrt).

**F-INT-041 – Vectron-Kasse "VGPMS" (Protokoll 1.2)** (`api.php:593-652`, `lib/vectron/*`)
Brückendienst `external/vectron/vectronserver.cjs` (TCP→HTTP, nicht in Kopie) leitet jede JSON-Kassennachricht an `api/vectron`. Auth: `X-Api-Key` ∈ `vectronkey`; Header `X-Vgpms-Connection-Id` Pflicht (eine Sitzung je TCP-Verbindung). Zustand der Kassen-Sitzung (mehrstufig) wird als serialisiertes `VgpmsMessageProcessor`-Objekt im Cache 300 s gehalten. Nachrichten: Information→Request→RequestReply, Details/PartialPayment (Positionen buchen), InvVoid (Storno per Gegenposten), AccessLevelCheck; LoadCard/BalanceCheck bewusst nicht unterstützt (kein Karten-/Kundenkonto im PMS). "AccountID" = Reservierungsnummer `REG`; Artikel aus `c_code vectron/article` (muss im Artikelstamm existieren), Währung Default EUR, Systembenutzer `*VECTRON`, Sperr-Dialog-ID 700.

**F-INT-042 – Gastronovi / HotAPI** (`GastronoviSyncController.php`, `lib/hotapi/*`)
Cloud-Kasse über REST `https://hotapi.io/api/v1` (Bearer-Key aus `c_code hotapi_api`). Zwei Cron-Aktionen: `syncCheckinsAction` (aktuelle Check-ins des Tages `S_Cash::getCurrentCheckins` → Zimmer(6 Zeichen)+Name an `/checkins` synchronisieren; Referenz = Reservierungsschlüssel+Zimmer) und `collectSalesAction` (`GET /sales/fresh`; je Verkauf Zahlungen auf Zimmer-Reservierung als Preiszeile `s_reser_pr` buchen, `BILLED='O'`, in Transaktion, Reservierungssperren, danach `POST /sales/confirm/{id}`; Verkäufe ohne Zimmerbezug `…/skip/{id}`; Doppelverarbeitung wird erkannt und geloggt). Artikelnummer über `HotapiArticleNoProvider`. Kommentar im Code: künftig `DiningChargeProcessor` nutzen. Login `cronUserLogin`.

**F-INT-043 – POS-Verkauf buchen `recordPosSale`** (`api.php:435-515`)
Generischer Kassenimport: Key `posskey`, Eingabe `data.jposno, jptype1, jaddress, rows[{article,quantity,price?}]` → legt Dummy-Reservierung `ident=API`/`cash` an, Positionen (Preis aus Preisliste, wenn kein Preis), bucht Barrechnung (`CBill->bill`) in der angegebenen POS. Antwort JSON mit Rechnungskopf oder Fehlermeldung.

**F-INT-044 – Telefonanlage FIAS (BG-Phoenics / Imagicle)** (`api.php:541-590, 681-820`, `lib/fias/FiasGateway.php`)
Eingehend: Node-Gateway `external/phone` (nicht in Kopie) leitet FIAS-Records (Text oder JSON `{record,port,client}`; Link-Events `{event,port}` nur Log) an `api/fias` (Auth `X-Api-Key` ∈ `fiaskey`, sonst 401). Verarbeitung:
- `RE` mit Feld `RS` (Zimmerstatus): Mapping 1/2→Typ `D` (schmutzig), 3/4→`C` (gereinigt), 5/6→`S`+`C` (kontrolliert); löscht widersprechende Status; schreibt `s_rstatus` (Heutiges Hausdatum, Benutzer `*fias`). Housekeeping-Rückmeldung per Telefon.
- `PS` (Posting Simple, Gebühr `PT=C`): hängt Zeile "Telefongebuehr" an `s_reser.MEMO` der eingecheckten Reservierung des Zimmers an (Betrag `TA`/100, gewählte Nummer `DD`); **keine echte Buchung** ("later"); `PT=T` (Zählimpulse `MP`) nicht unterstützt.
Ausgehend: `FiasGateway::buildGuestInRecord/…Out` baut GI/GO-Records (Zimmer `RN`, Reservierungsnr `G#`, Name `GN/GF`, Sprache `GL` mit Mapping D→GE,E→EA,F→FR,I→IT,S→SP, Datum `DA`) und sendet an lokalen Gateway-Prozess (`http://127.0.0.1:8091/send`). Telefonlog `logs/tk.log`. Mehrere Telefonanlagen/Häuser über TCP-Port am Gateway (Zuordnung "später").

**F-INT-045 – Frühstück `getBreakfast` / `logBreakfast`** (`:3977`, `:4014`) – Key `webskey`; Liste der Frühstücksgäste/Verpflegung des Tages bzw. Erfassung "Frühstück genommen" (Frühstückskontrolle Restaurant-App). Details siehe Quelle.

**F-INT-046 – Housekeeping `setHousekeeping`** (`:4065`) – Key `hkskey` (POST: regdate, room (Präfix-LIKE), rstype, action D/C/O, rsinfo). Setzt/ändert/löscht Zimmerstatus-Einträge `s_rstatus`; RSTYPE `R` = Problemmeldung mit Open/Close (CLOSEDATE) und Textanhängen. Mobile-Housekeeping-App. (SQL-Fragment `room LIKE "…%"` ungeschützt eingebaut.)

**F-INT-047 – Food-Notify / Küchen-Bestellsystem** (`api.php:5340-5695`)
Key `X-Api-Key` ∈ `c_code apikey`; `?ep=articles` liefert Menü-Artikel (aus `c_code` FIELD `menu`: `<Artikel>;<lunch|dinner>;<Wochentag 0=So>`, Frühstück `BF`, Preis aus Preisliste zum Vortag, MwSt aus Steuerklasse) und `?ep=invoices` liefert Rechnungen/Verpflegungsdaten zu `date` (Tag = Vortag). Standard-Menü je Mahlzeit und Wochentag, Menü-Zuordnung zur Reservierung (`foodNotifySetStdMenuForReg/SetMenu`). Zweck: Anbindung eines externen Verpflegungs-/Abrechnungstools für Teilnehmerverpflegung.

### 2.5 Reporting-/BI-/Buchhaltungs-APIs

**F-INT-050 – BI-Datenexport `getBiData`** (`:4202-4470`)
GET (`skey` ∈ `biskey`, **Key in der URL**). Tabellen-Whitelist (per `strpos` auf Konkatenat – schwache Prüfung): s_journal, s_jhead, s_reser, s_reser_p, s_reser_rb, s_guest, s_firm, c_code_journal/c_code_d1/c_code_d2 (Codes+Texte), s_room, s_closed, s_occ (Belegung je Tag/Zimmer aggregiert), s_article, s_pickup (Umsatz/Übernachtungen je Tag, REGNEWX = neu/storniert). Parameter `database`, `orgfirm` (ORG3+FIRM3), `journalno` (inkrementell), `from/to`, `start=50` (Vollexport statt 5-Zeilen-Vorschau). Eigene **Read-Only-DB-Verbindung** (`ImmutableDbConnection`, Konfig-Sektion `ASSDBI`), Ausgabe CSV, ungepuffert, bis 4 GB RAM / 600 s. Datenfelder je Tabelle fest eingestellt (kein Klartextname außer Anonymisierung nicht erkennbar – Gastname/Adresse/E-Mail sind in `s_guest`-Export enthalten → DSGVO-relevant). Filterparameter `from/to/journalno` ungeprüft in SQL.

**F-INT-051 – Statistik-API `getStatData`** (`:4477-4885`) – POST Key `statskey`; `data.action` ∈ `finance` (Journal je Buchungsdatum, Abgleich mit Auswertung j_rep32), `statistics` (Zimmer/Nächte/Belegung nach Zeitraum), `inventory` (Zimmerbestand); `dfrom/dto` (Default gestern).

**F-INT-052 – xView-Export `getXview`** (`:4887-5004`) – Key `xviewskey`; `action=xview`: Journalzeilen (ohne Typ C/M) nach Leistungsdatum `JBEN_DATE`, max. **93 Tage**, mit Abschlussnummer (aus `c_code journal`), Steuer/Konten/Nation/Gästegruppe; `action=code` (Feld ∈ guestcode,state,transact,nation*) → Codetabellen (Sprache D). Genutzt für externe Analyse-/Controlling-Systeme.

**F-INT-053 – DATEV-Online-API (OAuth2 + PKCE)** (`api.php:204-430`)
`datevApiAuth` erzeugt State+PKCE und legt sie in einer **Datei im Webroot** ab (`datev_oauth.json` mit client_id/**client_secret im Klartext**), leitet zum DATEV-Login; `datev` (Callback) liest Zustandsdatei – dort **hartkodierter Windows-Pfad** (`C:\wamp64\…`) und Debug-Ausgabe von Code/State. Scopes: openid, profile, email, accounting:documents, accounting:dxso-jobs, accounting:clients:read, datev:accounting:extf-files-import, datev:accounting:clients. Credentials aus `c_code datev/api` (CSV). Der eigentliche Export liegt in `lib/export/datev` (Bereich Buchhaltung). Schwach: Secrets in Datei, Pfad, kein Cleanup.

**F-INT-054 – Buchungsbestätigung/Rechnung per E-Mail `emailBookingConfirmation`** (`:5006-5263`) – Key `confkey`; `data.action` ∈ `bookingConf` | `invoice`, `booking` (REG oder MATCH2), `name`, `firm`. Sucht Reservierung (SQL-Konkatenation mit Eingabe!), erzeugt Bestätigung/Rechnung (PDF/Mailtext) – damit externe Buchungsmaschine Mails des PMS auslösen kann.

**F-INT-055 – Gäste-API (Reporting für Hotel-App/Guest-Journey-Tool)** (`:5697-6015`)
Vier POST-Endpunkte `guestApiStays, guestApiGuests, guestApiSpaces, guestApiSpaceTypes`; Auth Header `X-Api-Key` == `c_code guestapi/apikeyin` (einfacher Stringvergleich, nicht timing-sicher); Pflicht `property_id`; Filter `stay_ids`, `date_filter`, `guest_ids`. Liefert Aufenthalte, Gäste, Räume (Spaces) und Raumtypen in generischem Property-Management-Format.

### 2.6 CRM, Datenschutz, SSO, Sonstiges

**F-INT-060 – CRM-Anbindung (Kette, Hauskunde)** (`sjhLoadCrm`, `sjhGetReservations`; Cron `sjhCrmUpload`, `sjhCrmUploadReservations`)
- `sjhLoadCrm` (Key `crmkey`, `data[]` Zeilen mit E-Mail, Geschlecht, Sprache, Firma, Vorname/Nachname, Adresse, Geburtstag, Card, Ablaufdatum): legt Gäste an/aktualisiert (Zähler inserts/updates/errors). Schreibt Rohdaten ins Log (hartkodierter Pfad `/var/www/00060/logs/crm.txt`).
- `sjhGetReservations` (Key `crmkey`, `email`, optional `ident`=ORG-FIRM-IDENT): liefert Reservierungen des Gastes für CRM.
- Cron `sjhCrmUpload`: Gäste (CDATE ≥ letzter Sync, `USER != '*IMP'`, gültige E-Mail) per Token-Login zum CRM schieben; Lock 1 h, Laufzeit max. 55 min; Sync-Zeitpunkt in `c_number` `sjhcrm`. `sjhCrmUploadReservations`: Reservierungen (Zuordnung E-Mail ↔ `org-firm-ident`) analog (`c_number sjhcrmres`, Lock `sjhcrm2`).

**F-INT-061 – DSGVO-Tool "Kertos" (Auskunft/Löschung)** (`api.php:826-1295`)
Key `X-Api-Key` ∈ `kertoskey`; Endpunkte: `kertos` (`data_subject_identifier`=E-Mail, `operation` read|delete: read liefert Gastdatensätze, delete anonymisiert Gast + alle Reservierungen laut Tabellen/Feldlisten aus `c_code kertos`; max. 100 Reservierungen, sonst Fehler "call support"), `kertosEmailFromReg` / `kertosRegsFromEmail` (Zuordnung Reservierungsnummer↔E-Mail, Haus-DB über `dbprefix`+houseId), `kertosAnonymizeReg` (einzelne Reservierung anonymisieren). Konfig `kertos/dbprefix`, `kertos/dbfix` (immer gleiche DB), je Tabelle Feldliste. SQL mit Eingabe-Konkatenation (`match2`).

**F-INT-062 – SSO Azure AD / ADFS Callback** (`:5267-5335`, `lib/CAdfsJwt.php`)
OAuth2/OIDC-Code-Flow: Callback tauscht `code` gegen JWT im Login des Benutzermodells (`login('azure'|'adfs',…)`), ADFS prüft `state` (hash_equals gegen Session), Fehler → generische "Benutzer oder Passwort falsch"-Meldung, technische Ursache nur im Log; Rücksprung-URL aus `c_code azure|adfs/pms`. Benutzerabgleich: ADFS-Konto muss PMS-Benutzer entsprechen (`getAdfsUserNotFound`). JWT-Verarbeitung in `CAdfsJwt` (310 Zeilen, Signaturprüfung/Claims – Details Bereich Auth).

**F-INT-063 – TAC-Schnittstelle (HTNG "Single Guest Itinerary" SOAP)** (`api.php:6093-6600`; Schemas `Activity.wsdl/xsd, Common.xsd, Name.xsd, Reservation.xsd, PmtPosting.xsd`)
SOAP/WS-Security: Passwort im `UsernameToken` muss `c_code tac/X-API-KEY` entsprechen; Aktion aus WS-Addressing-Header (`…#FetchReservation|FetchProfile|Subscription`). Antworten XML (Hand-gebaut mit Namespaces `http://htng.org/PWS/2008B/SingleGuestItinerary/{Name,Reservation,Common}/Types`), Antwort ohne Kompression, `Content-Length`.
- `FetchReservation` (ResortId=Haus, ReservationID=Ident-Pfad `<ident>-<path>`) → Reservierung inkl. Pakete (`PackageElements` aus Artikeln im Journal, Liste `c_code tac/packages`, je Menge ein Element).
- `FetchProfile` (ProfileID=Gastnummer).
- `Subscription` (SUBSCRIBE-Bestätigung, tauscht PMS- und TACSPA-Profil-IDs).
Konfig `c_code tac` (CSV: URL, User, Passwort, ResortId, Debug) → Debug-Log `logs/tac.log` mit **vollständigem Request/Response**.

**F-INT-064 – Hilfs-Endpunkte** – `heartbeat` (`heartbeat.php`: Browser-Heartbeat, aktualisiert Sperren der offenen Dialoge je PHP-Session; ohne Session; `clearSessionLocks` ungenutzt), `cloudprint`/`printerOfflineAccess` (Google-Cloud-Print OAuth: Autorisierungs-Redirect + Callback speichert Refresh-Token in `c_genera` `rtoken`; Google Cloud Print wurde 2021 eingestellt → **tot**).

*(Fortsetzung: 2.7 Internet-Schnittstelle m_internet, 2.8 Cron, 2.9 Importe/Updates, 2.10 Sonstige, dann Abschnitte 3–7.)*

### 2.7 Internet-Schnittstelle (m_internet / s_internet) – "Booking Engine"-/Channel-/Web-Anbindung

Konzept: Das PMS betreibt **keine eigene Buchungsmaschine**. Die öffentliche Buchungsstrecke (Website/Booking Engine, Hostel-Webseiten, Channel-Manager) läuft auf externen "Interface-Servern" (Feld `IN_SERVER`). Das PMS (a) lädt Buchungen als XML herunter (Pull), (b) lädt Verfügbarkeit, Preise, Einheiten, Seminare, Aktivitäten, Tagungsräume hoch (Push), (c) bekommt Buchungen alternativ live gepusht (`api/rq_oldinterface`, F-INT-012). Konfiguration je Haus in Tabelle `s_internet` (Pflege in Maske `s_internet`, F-INT-110).

**F-INT-100 – Interface-Läufe (interaktiv / Cron)** (`m_internet.php:193 saveAction`, `:281 processProperties`, `:9368 cronInternetBookingsAction`)
Ablauf je freigeschaltetem Haus (`IS_ENABLED='X'`, `IN_STYPE`): 1) Buchungen herunterladen (`createBookings`), 2) wenn neue: Preise berechnen (`CMprice::updateAllPrices`) und Kontingent-/Frei-Zahlen (`Cf_quota::updateAllFloats`) neu rechnen, 3) alle Uploads (`internetLoopServers`), 4) erneut Buchungen laden (während des Uploads eingetroffene) bis keine neuen mehr. Sperren: `m_internet` (bzw. `m_internet<in_stype>`) 30 min, `lockEnginesAndQuotas`; Laufzeit bis 3 h. Server-Typen `IN_STYPE`: A (Standard-Buchungsserver, mit Preis-/Quota-Berechnung), Q (Quota only), N (NTAK Ungarn), weitere Sondertypen. Cron-Variante legt Benutzer `*CRON` an (Cron-Aufrufe jede Minute!) und schreibt Fehler nach `logs/risauto.log`.
Meldungen: nach Lauf Nachricht ans Team über `c_code in_msg` (S = neue Buchungen, W = Warnungen, SI/WI interaktiv, LO = gesperrte Reservierung) via `S_MsgModel::sendMessageControl` (Format `*CRON;Empfänger,Prio;Text;N;N`).
Sonderregel "Pending payment": enthält die Antwort `<pending>Y`, werden Kontingente **nicht** hochgeladen (offene Zahlung im Buchungsprozess, `CMapping`), Hinweis "in ~15 Min. erneut".

**F-INT-101 – Buchungs-Download und XML-Format** (`parseBookingsXml :349`)
POST an `<https|http>://<in_server>/<in_path>` mit Parametern `user, passwd, count (letzte verarbeitete Nummer), house, type, pms3=YES`. Antwort XML `<bookings><booking>…</booking></bookings>`, Fehler `<ERROR>NNN` (500 Auth, 501 Haus unbekannt). Encoding wird erkannt (UTF-8/ISO/Windows-1252) und zu UTF-8 konvertiert; Sonderzeichen werden ersetzt (`replaceSpecialXMLElements`). **TLS-Prüfung ist abgeschaltet** (verify_peer false), Basic-Auth-Zugang zum Interface-Server fest im Quelltext. Bei Parse-/Ladefehlern: E-Mail an Support (fest verdrahtete Adresse).
Booking-Felder (aus Code): regnr (laufende Nr., Zähler `IN_COUNT`), f_regnr (Fremdreferenz → `MATCH2`), type, fromd, arrival/depart(+time), per (Personen), lastname/firstname/name1/lastname2/contact/salutation, str/zip/city/state/cou/nation/tel/fax/mail/lang, template/roomtemplate/roomallocation/roomfix/unit/private/mix/d12,d34,d56, rtype11..16/21..26/rtypeused, children1..9, board_type/boardtypemulti/boardinfo, txt/mail_body/pathinfo, paths/path, quotas/quota, articles/article, rooms/room, regcode/guarantee/cxl/expire/guest/guest_r/guest_i, ruser01..10, user01/02/11/12, total/paid/currency/pinad,pinad2,pinadi,pinadd,pinad2d (Zahlungen/Rückerstattungen), crediti/cards/card (Kreditkarte), pbank/pbcd/pacc/paho/pbcd (Bankdaten), tagent, promotioncode/subcode, cratecode1, st_conf/st_confd, restid, identityType/identityId, nocheckin, autovoidcount, participants, pmsreg, pending.

**F-INT-102 – Reservierung aus Buchung erzeugen/ändern** (`createReservation :612`, `modifyReservation :1630`, `updateReservation :1982`, `createGuest :2148`, `createJournal :2862`, `createPath :3480`, `fillPathsTypes :3683`, `pathsProcessing :5784`, `setRtypeNumbers :1544`)
Je `s_internet.IS_RESER`-Code (Verarbeitungsart, Detailkonfig `c_code is_reser`): Standard = Reservierung; `G`/`N` nur Gast; `K` Katalogeintrag (Legacy, nicht gespeichert); `C` Stornierung (`createVoid :2506`, Regcode-Wechsel auf Void-Code, Sperren); `1/2/3` und weitere = WCI-Downloads (Extras/Teilnehmer/Türschlüssel, F-INT-105).
Regeln:
- Änderung statt Neuanlage, wenn `f_regnr` einer vorhandenen Reservierung mit Regcode ≥ '2 ' entspricht (`MATCH2`), inkl. Versionssuffix `-NN` (Booking.com ab Stelle 9, Expedia 9; HNS-Typen mit 3–4 Bindestrichen ab Stelle 15/17) → Suche abwärts nach dem höchsten existierenden Suffix. Bereits eingecheckte Reservierungen werden **nicht** geändert (Log + Zähler weiterschieben).
- Kanal-Erkennung am Präfix von `f_regnr` für Haus-Typ "Channel Manager Seezeit/HNS" (hartkodierte Haus-ID im Code): `SZR-`→RUSER05 `100` (Direkt), `BOOKING*`→`400`, `EXPEDIA*`→`410`, `AIRBNB*`→`420`, `HRS*`→`430`; Match2 = Teil nach `_`. → im Neubau als Tabelle "Kanäle" abbilden.
- Ident-Erzeugung `getIdent(regnr,type)` mit Duplikatschutz innerhalb eines Laufs.
- Reservierungssperre je Ident (`s_reser`), bei Sperre Fehler 183/185 und Nachricht `LO`, Abbruch (Wiederholung beim nächsten Lauf).
- Gast anlegen/zuordnen (`createGuest`, `fillMatch1`, `buildMatch1`, Fehler 120 "kein eindeutiger Gästecode"), Gastnummer über Nummernkreis mit Sperre.
- Preis/Journal: `createJournal`/`createJournalModify` (Preisliste je Datum `s_pricelist`, Rabatt `arnr_disc`, Währungsumrechnung `currency2currency`, Raten-Preislogik `getRatePrice1..3`), Inklusivleistungen `createIncl`, Verpflegung (`board_type`/multi), Pakete.
- Fehlercodes `IN_ERROR_*`: 104 Daten, 105 Zugang, 120 Gastcode, 130 mehrere Pfade, 131 mehrere Verpflegungsarten, 150/151/152/153 Personenaufteilung/Zahl/Betten-Zimmer/mehr Gäste als Betten, 154 keine Reservierung zur Stornierung, 155 in Benutzung, 160 Mapping Gästegruppe↔Zimmertyp, 180 DB-Update, 181/182 Interface/Quota gesperrt, 200–203 Quota-Warnungen (überbucht, nicht vorhanden, außerhalb, Anfrage mit Quota), 500/501 Auth/Haus, 901–904 TripAdvisor.
- Zahlung aus dem Web: `prepaymentChecks`, `preCancelationChecks`, `createPayment`, `createExtraPayments`: wenn `is_reser`-Code Zahlungsart (Transaktion `atransact`) und `paid='Y'` und Web bezahlt → Zahlungsbuchung (Konto-Positionen aus `c_code atransact.CONTROL` per Spaltenposition: MwSt-Kalkulation Pos. 52, Soll/Haben Pos. 20, Konto J Pos. 30, Konto C Pos. 40). Währungs-Mismatch (erste 3 Zeichen) → Zahlung wird **nicht** importiert (Log). Stornobuchung: `total − pinad` (Stornokosten als Erlös).
- Regcode-Regeln `regcodeUser` (Position in `c_code regcode.CONTROL`: Kontingentrelevanz, Speichern, Storno/Ablauf-/Kredit-/Wait-/Invoice-Flags, Bestätigung).
- Quota: `updateQuota`, `updateCRoom` (Konferenzraum), `updateActivities`; Kontingentänderungen im Booking-XML (`quotas/quota`, `getQuotaChangesFromString`), Warnung bei Überbuchung.
- Reservierungsinfo/Memo aus Buchungstexten (`concatenateReserMemo`), Fehler im Info-Feld der Reservierung (`addReserError`).

**F-INT-103 – Teilnehmer/Extras/Türschlüssel-Download (WCI-Rückkanal)** (`internetOneDownload :6828`, `createParticipants :6343`, `createRoomkeys :6209`, `updateRuser :6161`)
`IS_RESER` ∈ {Extras, Participants, Doorkeys}: der externe Server liefert XML mit Gast-Teilnehmerlisten (→ `s_reser_pa`, PDF-Anmeldung als Dokument "webregpdf"), Extras (→ Preiszeilen) und Türcodes/Schlüssel (→ `s_card`), jeweils mit Sperre je Reservierung und Zähler je Booking. Setzt RUSER-Felder je Ereignis. Bekannte Abweichung: Import setzt `POSITION` der Teilnehmer auf 0 (docs/participants.md).

**F-INT-104 – Upload Verfügbarkeit/Kontingente** (`internetOneUploadQuota :8723`)
POST (Basic-Auth) an `<server>/<IN_PATH_EX>`: Body `user=…&passwd=…&house=…&quota=` + kompakt kodierte Tagesliste: je Tag Werte `q0,q1,…,q11` (bei erweiterten Zimmertypen `rtexweb=Y` bis q17; Nullwerte leer; angehängte Kommas gekürzt), Sprungmarke `D<YYYYMMDD>;` bei Lücken, `R;` = identisch zum Vortag. Erfolg: Antwort enthält `<STATUS>`; `<ERROR>NNN` bricht ab; erfolgreiche Quota-Datensätze werden "aktualisiert" markiert. Quelle der Zahlen: `s_quota` (Web-Allotment je `REG`). Vollständiger Neuaufbau durch Kontingent-Engine siehe Bereich Verfügbarkeit.

**F-INT-105 – Upload Preise / Raten** (`internetOneUploadPrices :6928`, `getRatePlans :9019`, `getRatePrice1..3 :9198-9293`)
POST an `IN_PATH_PR`: Preisfelder je Artikel/Datum in Cent (`exchange(...)*100`, 10-stellig rechtsbündig), geschlossene Tage (Closed Days), Garantiecodes (`guarantee`, reservierte Trennzeichen `& ; ! ¦ ×` werden ersetzt), Raten-Pläne `X$<Ratecode>` (nur wenn Ratecode öffentlich `PUBLIC='Y'`, nicht disabled/deleted, Artikel aktiv; Basisrate `X$BAR_01` plus Rabatt-Raten `JDISCOUNT<>0`, Wochentags-/Sondertage), Rate-Berechnungsarten 1–3. `LASTPDATE` = Zeitpunkt letzter Preis-Upload (−15 s Sicherheitsabstand); Upload nur bei Änderungen oder einmal je 7 Tage. **Haus-spezifische Sonderfälle hartkodiert** (z. B. bestimmte ORG/FIRM-Kombinationen). Antwortprüfung `<STATUS>`/`<ERROR>`.
Preis-Ursprung kann Yield-Datei sein (F-INT-130).

**F-INT-106 – Upload Einheiten (Gebäude/Gruppen), Seminare, Aktivitäten, Tagungsräume** (`:8833 Units`, `:8938 Seminars`, `:7116 Extras`, `:7258 MeetingRooms`)
- Units (`IN_PATH_UN`): `s_unit` (nicht gelöscht, Sortierung `UNITID`), Datumsfenster `uadate1/2` aus Defaults; Textfelder maskiert (`! ; &` ersetzt) – freie Betten je Einheit über `Cf_freebeds`.
- Seminars (`IN_PATH_SE`): `s_seminar` (seminarid, Name, freie Plätze) plus Artikel-Gruppen mit Beschreibung/Bullet Points/Verfügbarkeitsbereichen (`availranges`).
- Extras/Activities (`IN_PATH_AC`, `LASTADATE`): Zusatzleistungen mit Verfügbarkeit (Stand 2014).
- MeetingRooms (`IN_PATH_MR`, `LASTMDATE`): Tagungsraum-Verfügbarkeit (Stand 2015).

**F-INT-107 – Upload Housekeeping (Mobile HK)** (`internetOneUploadHouseKeeping :8069`, `IN_PATH_HK`)
Aktive Zimmer des Tages (`CHousekeeping::getGridData`), Standardzeiten Check-in/-out aus `s_firm.CHECKINH/M, CHECKOUTH/M`, Überschreibung `c_code webhk checkin/checkout`, Out-of-Order-Regcodes (`webhk ooo`), früheste Anreise je Zimmer, Zimmerstatus aus `s_rstatus`, Fundsachen `s_lostfind`. Gegenstück: `api/setHousekeeping` (F-INT-046) und FIAS-Rückmeldung (F-INT-044).

**F-INT-108 – Upload Web-Check-in-Daten** (`internetOneUploadWebCheckin :7486`, `…GuestsOnly :7677`, `…Reservations :7735`, `IN_PATH_WR`)
Je `webupload`-Mailtyp (nicht disabled) und Datentyp R (Reservierungen) / G (Gäste) / B (Buchungen) mit Filter aus `webupload2` (`<Typ> R1..R3` – SQL-Fragment-Konfiguration in c_code!) werden Reservierungs-/Gästedaten als XML (Base64) an den Web-Check-in-Server geschickt, der daraus Einladungs-E-Mails erzeugt; Rückkanal siehe F-INT-103.

**F-INT-109 – DNR-Liste ("Do Not Rent") / Blacklist-Sync** (`internetOneUploadDnrList :7943`, `IN_PATH_DN`) – POST mit `user, passwd, house, passkey` an externen Server (Port 80/443 über Chilkat-HTTP); Antwort-Statuscode ≠ 200 → Fehler 101/Status. Gegenstück zur Blacklist der Kiosk-Prüfung.

**F-INT-109a – TripAdvisor Review Express** (`internetOneUploadTripAdv :8407`)
Täglicher Upload der Abreisen (Rückblick `daysBack` Default 21) an TripAdvisor-Partner-API: Konfiguration `c_code tripadv` (active, server, path1/path2, apikey, agreement, Location-ID je Haus `ORG+FIRM-<id>`, `*NO` = Haus nimmt nicht teil, Omit-Listen für Regcodes/Gästegruppen, `cfgDaysBack`). Prüft Opt-in-Status des Hauses, JSON-Antworten; Zeitsteuerung: erst ab 01:00 oder zufällig verteilt in der ersten Stunde (damit nicht alle Häuser um 0:00 laufen); letzter Lauf in `c_number`. Fehlercodes 901–904.

**F-INT-110 – Pflegemaske `s_internet`** (`controllers/s_internet.php`)
Zweck: Admin pflegt Interface-Einträge (Grid mit Seiten: Internet-Daten, Anlage/Create, Reservierungsanlage, Benutzerfelder). Felder: ID, IS_ENABLED, DESCR, IN_SERVER, IN_SECURE (O = http), IN_STYPE (Combo), IN_PATH (Download), IN_PATH_EX (Quota), IN_PATH_PR (Preise), IN_PATH_UN (Units), IN_PATH_SE (Seminare), IN_PATH_AC (Aktivitäten), IN_PATH_MR (Meeting), IN_PATH_HK (Housekeeping), IN_PATH_WR (Web-Check-in), IN_PATH_DN (DNR), IN_USER, IN_PASSWD (Klartext in DB), PASSKEY, IN_HOUSE, IN_TYPE, IN_COUNT (laufender Zähler), ORG/FIRM, REG, IS_RESER, CATCODE, GUEST, LASTPDATE/LASTADATE/LASTMDATE (UTC, Anzeige lokal), REGCODE/ALTREGCODE, GUESTCODE, USER02, IN_PER2PER, ARNR_DISC, TEMPLATE1..3 (Zimmerzuteilungsvorlagen, nur nicht-`#SYSTEM#`-Vorlagen), COLOR/BGCOLOR/FGCOLOR, RUSER01..10, GUEST_R, GUEST_I, GUARANTEE; Funktionen list/grid/searchGrid/add/copy/save/delete/recPos. Rechte: Systemadmin-Maske (OrgFirm nicht wechselbar). Validierung `validateInterfaceParameters` (`m_internet.php:3968`).

### 2.8 Cron-/Hintergrundjobs (CronMiscController, Export-Aktionen)

Alle Aktionen sind HTTP-Aufrufe `<host>/cronMisc/<aktion>` bzw. `<host>/export/<aktion>`; Zeitplan liegt **außerhalb des Repos** (externe Scheduler je Kunde, laut Projekt-CLAUDE.md). Die `conf/*/cron.ini` kennt nur: `m_internet/cronInternetBookings` (jede Minute, Überlappung erlaubt), `cronMisc/reportJournalIncompleteness` (jede Minute!), `fairmas/writeXmlToExportFolder` (jede Minute). Zugriffsschutz `CronController`: IP-Allowlist (`conf/<env>/cron.ini ip[]`, enthält interne Netze) **oder** Cron-Login – bei Fehlschlag wird aber nur "IP not authorized" geloggt und **der Controller läuft trotzdem weiter** (kein exit) → faktisch ungeschützt. Locks über `LockHelper` (benannte Locks mit Ablaufzeit), Sync-Zeitstempel in `c_number`.

| ID | Aktion | Zweck / Regeln | Quelle |
|---|---|---|---|
| F-INT-120 | `cronMisc/reportJournalIncompleteness` | Prüft Journal-Summen-Vollständigkeit (`S_JournalModel::checkSumsCompleteness`), mailt Bericht an feste Support-Adresse | CronMisc:55 |
| F-INT-121 | `downloadDataFromPMS2/3`, `uploadDataToPMS2/3`, `downloadDeletedData(3)`, `readCachedFiles(3)`, `readCachedGuestStFiles(3)` | **Gäste-/Kundenabgleich zwischen Instanzen** (PMS2↔PMS3 und zentrale Shared-DB `pmslivesharedmaster`): s_guest, s_guest_st (Aufenthaltsstatistik), Benutzer; inkrementell über `c_number`-Zeitstempel (`my<org><firm>`, `dlpms3`, `uppms3`, `uploadpms3`), 5-min-Rücksprung, Ausschluss eigener Häuser (`getFirmsToExclude`), Löschungen via JSON-Dateien in `cache/jobs/<firm>/sync|sync3` (`markForDeletion`), `#`-Benutzerpräfix verhindert Rückimport | CronMisc:119-1033 |
| F-INT-122 | `sjhCrmUpload`, `sjhCrmUploadReservations` | CRM-Kette siehe F-INT-060 | :1069, :1367 |
| F-INT-123 | `deduplicateGuests` | Gäste mit gleicher E-Mail zusammenführen (Merge-Kandidaten `['email']`, erster = Ziel, Rest per `MergeIntoCommand` inkl. Gastdaten), Lock 2 h, Laufzeit 115 min, kompaktes Bulk-Log/Mail | :1446 |
| F-INT-124 | `yhaGuestMerge` | YHA-spezifischer Gäste-Merge nach `YhaGuestMergeConfig` (c_code), benannter globaler Lock `yha-guest-merge` 12 min | :1610 |
| F-INT-125 | `runNightlyRoomAllocationOptimization` | Nächtliche Zimmerzuteilungs-Optimierung (DormBedAssigner/OR-Tools-Solver extern `docker/or-tools-flask`), Bericht an Empfänger; Details `docs/room-allocation.md` (Bereich Zimmerplanung) | :1509 |
| F-INT-126 | `resendOpenEetSales` | Tschechien-EET: offene Verkäufe erneut senden (`FiscalCz2Resender`), Log `logs/eet-resend.log` (EET in CZ seit 2023 ausgesetzt) | :1600 |
| F-INT-127 | `LhaAnonymizeGuests` | DSGVO: Gäste, deren letzte Abreise > 2 Jahre zurück, anonymisieren (Felder → erster Buchstabe + `*`, `USER='*DATAPROT'`); danach zugehörige Reservierungen (MATCH1/2, IN_MAIL, MEMO) | :1649 |
| F-INT-128 | `LhaDeleteOldReservations` | Alte Reservierungen löschen (Kundenspezifisch LHA) | :1710 |
| F-INT-129 | `importEmails` | IMAP-Postfach auslesen (`ImportMails`, `c_code imap`): Reservierungsnummern aus Betreff/Text extrahieren, Mails/Anhänge als Dokument an Reservierung hängen (`s_auto`), Flag/Benutzerfeld setzen, Regelwerk (`checkRule`/`buildSQL`) → automatischer Brief/Report-Versand, Reminder schließen; Passwort verschlüsselt (OpenSSL) | :1736, helpers/ImportMails.php |
| F-INT-129a | `aoMarkReserForAnonymisation`, `aoAnonimizeReg` | DSGVO (A&O): Reservierungen > 2 Jahre in RUSER10 markieren ('A'; 'N' wenn offene Posten), dann anonymisieren nach Feldlisten `c_code kertos` | :1743, :1827 |
| F-INT-130 | Yield-Preisimport (`lib/yield_plain.php`, `yield_plain2.php`) | Preis-Matrix aus Google-Sheet (xlsx-Export per URL aus `c_code yield/xlsfile`, lokaler Cache `external/files/<md5>.xlsx`, Fallback Datei `Preismatrix.xls`): Layout 1 = Spalten Datum/Artikel/Preis, Layout 2 = Zeilen Datum × Spalten Artikel; ersetzt `PRICEA` je Datum/Artikel, sonst bleibt Listenpreis. Stop-Datum `stopyield` (Default) schaltet Yield für spätere Daten ab. Externe Yield-Systeme (Yield4You, LAJ) im Verzeichnis `external/` (nicht in Kopie). | lib/yield_plain*.php; models/mod_f_rb.php:9006 |
| F-INT-131 | `export/avsCron` | Täglich: Meldescheine (AVS, österr. Meldedaten) für heutige Anreisen (Regcode `2%`, RUSER10 leer): Teilnehmer aus `s_reser_pa` → XML (`m_part::avsMakeXml`) → Versand (`avsSend`), Statusmail an `c_code avs/email` | export.php:19 |
| F-INT-132 | `export/feratelCron` | Täglich (Parameter `sendDeparture`): Meldescheine an Feratel (Tourismus-Meldesystem) für Anreise-/Abreisetag von gestern; Reservierungen ohne Teilnehmer werden übersprungen/geloggt (`logs/feratel.log`) | export.php:85 |
| F-INT-133 | `export/startInterface` (+ `exportGuest`) | Generischer Delta-Export Gäste/Reservierungen/Termine (Felderlisten aus `c_check` `exp_guest/exp_reser/exp_dates`, Stand `c_number exp_date`, Umsatz brutto je Reservierung), Dateiablage + Upload SharePoint (MS Graph) | export.php:173-520 |
| F-INT-134 | `vjhCustomerAlliance`, `CustomerAlliance` | Gäste-Feedback/Umfrage-Dienst "Customer Alliance": Gästeliste (Name, Mail, Sprache de/fr/nl/en, An-/Abreise) per HTTP an Dienst, Konfig `custallian` (hotel_id, access_key, horizon, regcodes, url, log) | :526, :643 |
| F-INT-135 | `ofsExport`, `ofsGreeting` | OFS (Hostel-Verband Feedback/Gruß-Mailings): XML `<ofsdaten account=…>` mit Gästen, Gruppentypen-Mapping (Familie 200, Junior 101, Gruppe 301 …), Zeitfenster `range_from/to`, Regcode-Filter, `send=0` nur Datei | :2264, :2471 |
| F-INT-136 | `wflHeatingExport` | Heizungs-/Gebäudemanagement: belegte Zimmer/Blöcke per Mail an `c_code heating/recipient` (Delta seit letztem Lauf, optional Kundennummer als Booking_Code) | :808 |
| F-INT-137 | `SchulzWciExport` (+ SharePoint-Hilfen getToken/graphGet/uploadFile/listFiles/deleteFile) | Export WCI-Daten in SharePoint-Ordner (Microsoft Graph, OAuth Client Credentials); `c_code sharepoint lastexport` | :910, :317-520 |
| F-INT-138 | `hungaryExchangeRate`, `hungaryExchangeRate3`, `sjhExchangeRate` | Wechselkurse laden (MNB/EUR via napiarfolyam.hu; SJH-Währungsservice) und in Kurstabelle schreiben | :1070-1335 |
| F-INT-139 | `hungaryNtak` / `orsys` | Ungarn **NTAK** (Tourismus-Datenmeldung): Eintrag `s_internet IN_STYPE='N'`; `orsys` sendet Rechnungen/Bons (JSON: remoteId, cancelled, grandTotal, receipts.orderItems mit NTAK-Kategorie/Einheit aus Artikel-Feld `NTAK` `kat,einheit,menge`, payments, VAT) an Orsys-Kassensystem; Lock 1 h, Fortschritt `c_number orsys` (letzte JOURNALPNO) | :1336-2205, :6254-6467 |
| F-INT-140 | `StayOkForcastExport`, `StayOkVisitorDataExport`, `StayOKStatExport`, `StayOkFinExport`, `StayOkSFTPUpload` | Berichtsexporte an Betreiber-Controlling (Forecast/Finanz/Statistik) und Visitordata (NL) per SFTP (Zugangsdaten `c_code sftp`), Konfig `expfor/expstat/expfin/visitdata` (Zeiträume, Fake-Folio, Regcode-Filter), Dateiformate CSV/XML-artig | :3365-4250 |
| F-INT-141 | `lhaGetHubspotData`, `lhaHubspotCrm`, `djhCrmExport` | CRM-Export (HubSpot-Token in `c_code hubspotcrm`, Delta über `lastupdate`; DJH-Variante per SFTP) | :5433-6226 |
| F-INT-142 | `scriptCheckWeb`, `scriptCheckKeys` (+ `…WebUpload/Download`, `…MobileKeys`, `sendWarningMail`) | Monitoring: alle 30 min prüfen, ob in den letzten 60 min Web-Uploads/Downloads (Preise/Buchungen) stattfanden; täglich prüfen, ob mind. 5 Mobile-Keys (Zeitfenster 12–15 Uhr) ausgestellt wurden; sonst Warnmail | :5853-6050 |
| F-INT-143 | `aoShift003` | Kundenspezifischer Kassen-/Schichtabschluss für österr. Häuser | :6468 |
| F-INT-144 | `guestApiReservationChange` / `tac` | Push geänderter Reservierungen an Guest-API (Lock 130 s, Stand `c_number guestapi`) bzw. TAC-Partner (neue Reservierungen/Gäste `tacSendReser/Guest`, Profil-/Statusbenachrichtigungen, Lock `TACAPI`) | :6505, :7008-7288 |
| F-INT-145 | `aoMclimate` | Zimmer-/Klimasteuerung (MClimate-IoT): belegte Zimmer/Konferenzräume des Tages (Anwesenheit, Belegung) per HTTP an Hersteller-API (`c_code mclimate token/url`, Log `logs/mclimate.log`) | :6642 |
| F-INT-146 | `duplicateReservations` | Dubletten-Erkennung bei Reservierungen (inkrementell, Lock 30 min, 4 GB RAM) | :6777 |
| F-INT-147 | `migrateDocsToS3` | Dokumente aus `s_auto.olefile` (BLOB in DB) nach S3 auslagern (100 je Lauf, Konfig `c_code sauto s3`) | :7289 |
| F-INT-148 | `GastronoviSync/syncCheckins`, `…/collectSales` | siehe F-INT-042 | GastronoviSyncController |
| F-INT-149 | `fairmas/writeXmlToExportFolder`, `generateXml` | **Fairmas Revenue-Management-Export**: XML mit Reservierungs- (rev_rb), F&B- (rev_fb) und Sonstigen Umsätzen (rev_ot), Parameter `days_back`, `days_next`, `rbi_date`; Datei in `pub/images/icons`, max. 10 alte Exporte; Rechte Sicherheitsstufe ≥ 20 (außer Cron) | fairmas.php, lib/export/fairmas |
| F-INT-150 | `export/johnKnoxFicheDePolice`, `ofs…` | Länderspezifische Meldescheine/Fiche de Police (CSV-Spalten HOTEL_CD, BULLETIN_NO, DATE_ARRIVEE …) | :2214 |
| F-INT-151 | `datevReimport` | Re-Import von DATEV-Rückmeldungen (Verzeichnis aus `c_code datev reimport_loc`) mit Fehlermail | :2741 |
| F-INT-152 | `CCache/CSyncJob` (`bin/console syncDB`, `writeGuestStatistics`) | Symfony-Console-Kommandos: `syncDB` (Sync-Jobs verarbeiten), `writeGuestStatistics` (Gäste-Statistik `s_guest_st` schreiben) | bin/commands |

### 2.9 Datenübernahme-Importe und Stammdaten-Verteilung

**F-INT-160 – Stammdaten-Import aus Excel `w_import2`** (`controllers/w_import2.php`)
Excel-Datei (PhpSpreadsheet) in genehmigte Tabellen laden: `s_guest_p, s_pricelist, s_days, s_pmeta, s_article, c_code, c_code_d, c_check_d, c_label, s_attract, s_attrpack, s_attrpack_event, s_suppli, s_article_p`. Ablauf: Upload (nach `pub/images/icons`), Vorschau (`previewData`), `loadFile` mit Option "ersetzen". Kopfzeile = Spaltennamen, Whitelist-Prüfung gegen `c_code table`-Eintrag mit `USER='ASSD'` (nur Hersteller-Freigabe), Feldprüfregeln `c_check VFUNCTION`, Modellauswahl per **`eval`**. Primärschlüssel-basiertes Upsert.

**F-INT-161 – Settings-/Stammdaten-Update (Rollout) `m_update` / `s_updates`** (`controllers/m_update.php`, `s_updates.php`)
Hersteller verteilt Konfigurations-JSON-Dateien an Kundeninstallationen: **manuell** (Dialog) oder **automatisch** (`automaticUpdate`). Quellen in `s_aupd`-Konfig (`getEntries('M')`): FTP-Server (Host, User, Passwort in DB, Ordner) oder DB-Quelle (Host beginnt mit `*`). Dateien `*.json`, Präfix `ex…` ignoriert, `fupd…` = Datei-Updates (nicht implementiert), bereits angewandte Dateien (Tabelle `s_aupd`, Dateiname klein, ≤ 50 Zeichen) übersprungen. Aktion pro Eintrag (3 Flags, Y/N): [0] Settings (`c_genera, c_label, c_code, c_code_d, c_check, c_check_d, c_number, c_pool, a_reports`), [1] Artikel/Preise/Lieferanten/Gästereports (`s_article, s_article_p, s_pricelist, r_guest`; Artikel werden gelöscht+neu geschrieben), [2] Blacklist (`s_blacklist`). `s_updates` = Pflege der Update-Einträge (Grid/Add/Copy/Save/Delete). Außerdem Export-Funktion (`internetDoExport`, Upload-Dialog `uploadToDir` mit Verzeichnisbrowser). Dateien liegen als `conf/db/assdYYYYMMDD_<name>.json` (≈ Migrationsskripte als Daten).

**F-INT-162 – Migration Reservierungen `w_update`** (`controllers/w_update.php`)
Einmal-/Wartungswerkzeug: lädt Reservierungen (alle / Anreise heute / Migration Zimmerbuchungen "Z" / Auto-Zimmerzuteilung "A" / Amadeus-XML-Migration "M") und rechnet sie neu (`getReservation edit`, Preise `Cf_rb->invoice`, speichern) – Hintergrund: Migration von Fremdsystemen/Neuberechnung. Schreibt Debug in `logs/debug.txt`. Hartkodierte Datums-/Regcode-Filter für ein Projekt (Venedig 2023-02-27).

**F-INT-163 – Kunden-Einmalimporte (`scripts/`)** – CLI-PHP-Skripte (laufen gegen DB `an`), Zweck: Gästestamm aus Fremdsystemen nach `s_guest` übernehmen:
| Skript | Quelle/Format (nur Struktur) |
|---|---|
| `import-rhm-crm.php`, `import-rhm-rep-name.php`, `renumber-rhm-guest.php/.sql` | Opera/Fidelio-CRM-Profilexport (CSV, ISO-8859-1, `;`), Schlüssel `XCMS_ID`→`CRMID` (Dedup), Firma vs. Individual, "Nachname, Vorname"-Split, PLZ/Ort-Split; Anrede-Datei ergänzt `SALUT1/SALUTATION`; Neu-Nummerierung ab Startwert in 10er-Schritten, 10 Zeichen rechtsbündig |
| `import-rhb-kunden.php`, `import-man-kunden.php` | gleiches Opera-MFD-Format, aus xlsx→CSV (UTF-8, `,`, RFC4180), mit Umsatz-/Nächte-Kennzahlen, Kontaktadresse (MAN) |
| `import-nhs-sihot-gaeste.php` | SiHot-PMS: Gäste aus API-Antwort `S_GUEST_GET_V016` (JSON-Spalte in Hilfstabelle, gefüllt durch `an_helper::SiHotFetchGuests`), Gästetypen 2/3/5/6 → Organisation (NAME2 = Orgname, NAME1 leer) |
| `import-bgn-haa-adressen.php` | Adress-CSV (Windows-1252, `;`, mehrzeilige Felder, manuelles Parsing wegen `fgetcsv`-Endlosschleife) |
| `import-debitor-cvjm.php` | Debitoren-CSV (GASTNR→GUEST, NAME→LASTNAME, FIRMA1→NAME1, ORT→CITY) |
| `import-nsz-erzgebirge.php`, `update-nsz-erzgebirge-names.php` | Kundenliste-CSV (UTF-8 BOM, `;`, Spaltennamen = s_guest-Felder), Nachbearbeitung Namenssplit "Nachname, Vorname" mit Backup-Tabelle |
| `add-label-migration.php`, `add-settings-migration.php` | Generatoren für Migrations-/Label-Dateien (Entwicklerwerkzeug) |
Alle: Dry-Run-Modus teils vorhanden, Pfade Windows-lokal hartkodiert, ORG/FIRM fest. Weitere im Projektumfeld genannte Importformate (Seezeit, HausManager-ODBC, SIHOT-CSV, AWO-XML, CVJM, CityLight) – Dateien nicht im Code-Bestand; nur Zweck bekannt (Gäste-/Buchungsübernahme bzw. Channel-Anbindung Seezeit/HNS in m_internet).
Weitere Importwege: Teilnehmerlisten-Excel (`m_part::importWebAction`, `xlsimport` in WCI Direct), Teilnehmer-/Gäste-Import via Web-Check-in (F-INT-103), `ZebParticipants.xml(.old)` im Repo-Root = Beispiel-Teilnehmerexport (ZEB).

### 2.10 Zahlungen, Fiskal, Buchhaltung, Mail, Druck (Schnittstellen-Sicht; Fachdetail in anderen Bereichen)

**F-INT-170 – Kartenzahlung/Terminals** (`lib/payment/*`, `CardTransactionController`, `m_ccweb4t`, `m_paylink`, `m_stripe_card`)
Provider: **Datatrans** (Redirect/Token, XML+JSON-API, Token-Check, Refund über Alt-Transaktion), **Stripe** (Terminal + Card Setup, Payment Options), **Adyen** (Terminal API), **Payone**, **CCredit**, **OPI** (Oracle Payment Interface, Node-Bridge `docker/opi`), **EasyZVT** (ZVT-Terminal, Node-Bridge `docker/easyzvt`). Terminal aktiv je POS, wenn in `c_code posd` Port (Pos. 112) und Passwort (Pos. 114–119) gesetzt. Aktionen: Transaktion anlegen, async/sync Cancel, Karte-auf-Datei zahlen, Refund, Void-or-Refund, Token-Erzeugung/-Prüfung (`m_ccweb4t`: Check/Create-Token-UI), Paylink (Zahlungslink, `m_paylink::createPaylink`, Ablauf konfigurierbar), Fehlermeldungstexte aus `m_ccweb4` msg05/06/08/11/12/19. Zustandsmaschine über `CardTransaction`/`CardTransactionStore`.

**F-INT-171 – Fiskalisierung** (`lib/fiscal/*`): Deutschland TSE (Hardware `Tse.php`, Cloud `TseCloud`/Fiskaly, `FiscalDe`), DSFinV-K-Export (`dsfinv_k.php`, Maske `w_tse`, `w_tsecloud`, `w_fiscales`), Österreich (`FiscalAt` + Maske `maintain/austria`: Zertifikat/ZDA/Passwort/Konto über Chilkat, AES-Key-Generator), Belgien (`FiscalBE`), Tschechien (`FiscalCz`/`Cz2`, EET-HTTP-Client), Spanien (`FiscalEs`), Ungarn (`FiscalHu`, NTAK), Italien (`FiscalIt`), Polen (`FiscalPl`). → Bereich Fiskal/Rechnung.

**F-INT-172 – E-Rechnung und Buchhaltungsexporte**: XRechnung/ZUGFeRD (`lib/accounting/XRechnung.php`, 84 KB, BT-Mapping `docs/xrechnung_bt_mapping.md`; zusätzlich Sonderformat `an_helper::xrechnungBay` für bayerische Behörden), DATEV (Buchungsstapel `datevExport`, Online-API `DatevAPI`, F-INT-053, Reimport F-INT-151), SAP (`sapExport`, `sapExport00537`), Helios, Infoma, Archivierung Rechnungen in AWS S3 (`lib/archive/AwsBucket`, `AwsInvoiceArchive`, SigV4 selbst gebaut).

**F-INT-173 – Mail** (`framework/lib/lib_mail.php`, `lib/mail/*`): SMTP (SwiftMailer) mit Passwort oder **Microsoft 365 OAuth2/XOAUTH2** (`M365AccessTokenProvider`, Client-Credentials, `docs/mail-m365-oauth.md`; From muss Postfach sein), Mail-Platzhalter (`MailSubstitutionHelper`), IMAP-Eingang (F-INT-129).

**F-INT-174 – Druck**: `printerOfflineAccess`/`cloudprint` = Google Cloud Print (OAuth2 Offline-Token in `c_genera rtoken`; Dienst eingestellt → tot); Berichte/PDFs über Report-Renderer (`start_report_renderer.cmd`, Docker `reports` Node-Dienst Port 8080); Etiketten/Bons über Fiskal-/Kassenmodule. Lokaler Druck im Browser.

**F-INT-175 – Sonstige Hilfsfunktionen**: `m_pca` (PostCodeAnywhere-Adressabfrage für Gastanlage, XML-Antwort-Parsing, Konfiguration aus c_code), `maintain` (Log-Dateien anzeigen/kürzen/löschen: `logs`, `logFile`, `truncateFile`), `lib/http_requests.php` (curl-Wrapper `HttpRequest`, **SSL-Verify aus**), `lib/util/HttpService.php` (neuer HTTP-Wrapper), `lib/paytoken.php` (Zahlungs-Token-Hilfe), `heartbeat` (F-INT-064).

## 4.9 Bestehender MCP-Server (`pms-mcp-server/`)

**F-INT-180 – MCP-Server "pms-automation"** (`index.js`, 162 Zeilen; Node ESM, `@modelcontextprotocol/sdk` ^1.0.1, `playwright` ^1.40, Transport stdio).
Tools: (1) `echo` (Konnektivitätstest), (2) `create_reservation(guest_name, arrival_date DD.MM.YYYY, departure_date, reservation_type="24")`.
Funktionsweise: **UI-Automatisierung per headless Chromium (Playwright)** – kein API-Aufruf: Basic-Auth-Header an Staging-URL, Login-Formular (Benutzer, Umgebung "Demo"), Menü "Reservations" → "Add" → Gast per Matchcode suchen und auswählen → Daten eintragen → Regcode-Button → Speichern → liest Reservierungsnummer aus Feld `res_no`. Selektoren: `input#name`, `select#env`, `a.reservations`, `button#cmdadd`, `a#cmdguest1`, `button#cmdsave`, `input#res_no`.
Auth/Konfiguration: URL, HTTP-Basic-Zugang und App-Login kommen aus Umgebungsvariablen, **mit im Quelltext hartkodierten Standardwerten** (Passwörter im Klartext im Repo – Alex: rotieren, nicht übernehmen). Keine Autorisierung der MCP-Aufrufer, keine Eingabevalidierung, Rückgabe als Text. `test_server.js`, `test_wrapper.js` = Handtests.
Neubau-Empfehlung: Kein Playwright-Wrapper, sondern MCP-Server (PHP/Laravel-seitig oder dünner Node-Proxy) auf der **neuen REST-API**, mit Token-Auth (Sanctum), Tools wie `search_guest`, `check_availability`, `create_reservation`, `get_reservation`, `list_arrivals`, `checkin`, nur lesende Tools standardmäßig.

*(Fortsetzung folgt: Abschnitte 3 Daten, 4 Schnittstellen-Tabelle/Jobs, 5 Schwächen, 6 Empfehlung, 7 Fragen, "nicht im Detail analysiert".)*
