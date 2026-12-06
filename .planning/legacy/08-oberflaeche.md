# 08 – Oberfläche: Menüstruktur, Masken, Bedienabläufe, Frontend-Technik (UI)

Stand: Teil 1 (Gerüst, Shell, Menübaum). Weitere Abschnitte werden ergänzt. Nur gelesen/analysiert, nichts ausgeführt.
Hinweis: Alle Beschriftungen, Tab-Namen, Button-Texte und Tastenkürzel stehen NICHT im Code, sondern in der DB (Tabelle `c_label`, Maske/Feld/Sprache) – hier nur aus Code-Strukturen abgeleitet.

## 1. Überblick

Das Alt-PMS ist eine MDI-artige Desktop-Oberfläche im Browser: Eine Hauptseite (`layouts/pms.phtml`) mit Kopfzeile, ausfahrbarem Menü (`#topbar`) und Dialogfenstern. Jede Maske ist ein per AJAX nachgeladenes jQuery-UI-Dialogfenster (`dlg.open`), dessen Inhalt `views/<controller>/<action>.phtml` plus ein Inline-`load`-Skript liefert. Geöffnete Fenster erscheinen als Reiter in `#head`. Maskeninhalte (Labels, Tabs, Buttons, Sichtbarkeit, Rechte) werden zur Laufzeit aus der DB (`c_label`, Klasse `CAssd`/`mod_assd.php`) erzeugt.

Beteiligte Dateien:
- Shell: `layouts/pms.phtml` (328 Z.), `pms_login.phtml`, `form.phtml` (nur `<div class="form">`), `403/maintenance/empty_database/misc/pdf/print_schedule/calendar/mail/logout.phtml`
- Controller-Basis: `controllers/CPMSController.php` (Seitenrahmen, Login, SSO ADFS/Azure, Menü, Sprache, Zeitzone), `CPMSAjaxController.php` (Masken-Controller: Locks, Rechteprüfung, Kontextwechsel Haus), `CAbstractPMSController.php` (ORG/FIRM, Sprache, Zeitzone, POS-Terminal)
- Menü: `conf/<env>/menu/*.ini` (Main, Reservation, PosAccounting, Reports, ReferenceData, Maintenance, Settings, Help; Window.ini nur production und ungenutzt)
- JS: `public/pub/javascript/custom.js` (12.660 Z., Klasse `DLG` = gesamte Masken-Engine), `javascript/src/**` (ca. 12.300 Z. ES-Module, per Webpack zu `public/pub/javascript/main.js` gebündelt: Reservierungsdialog, Zimmerzuteilung, Planungsansicht (FullCalendar Scheduler), Kartenzahlung, Gutscheine, Berichte, Mail), `javascript/test/**`
- CSS: `public/pub/css/pms3.css` (6.650 Z.), style1–7 (Farbschemata, gewählt wird 3), print.css
- Views: 155 phtml (zusammen ca. 66.000 Zeilen; s_reser/list 7.364, reservations/list 7.056, s_guest 2.525, s_cash 2.310, s_acc 1.912, s_seminar 1.735)
- Übersetzung: `lang/*.xliff` enthalten nur je 1 Dummy-Eintrag ("Login"); echte Texte stammen aus `c_label` (Sprachen C,D,E,F,I,N,R,S)

### Genutzte Fremdbibliotheken (nicht analysiert)
jQuery, jQuery UI (Dialog, Tabs, Datepicker, Autocomplete, Spinner), Bootstrap 3 (Grid, Dropdown), jquery.datetimepicker (Uhrzeit), spectrum (Farbwahl), jquery-linedtextarea, jquery.resizableColumns, base64.js, FileSaver.js, table2CSV.js, Chart.js 2.8, CKEditor 4 (Briefe/Mails/Texte), Stimulsoft Reports/Dashboards/Viewer/Designer (kommerziell, Lizenzschlüssel steht im Klartext in `layouts/pms.phtml` – Sicherheitsproblem, hier nicht wiedergegeben), FullCalendar Scheduler (im Webpack-Bundle, Datei `fullCalendarSchedulerView.js`), React-ähnliche Hooks/Contexts in `javascript/src/contexts` (Übersetzungs-/Service-Provider), snow.js (Weihnachtseffekt).

## 2. Shell und globale Bedienung

### F-UI-001 Anmeldung (`pms_login.phtml`, `CPMSController::initController`, `emptyLoginAction`)
Felder: Benutzer (wird in Großbuchstaben gewandelt), Passwort, Haus (Org/Firm, Autovervollständigung "ORG/FIRM - Beschreibung"), optional System/Umgebung (test, staging, debug, devel, demo – Liste aus `conf/production/.environments`), SSO-Knöpfe (ADFS, Azure). Cookie `orgfirm`/`username` merkt das Haus. Nach Erfolg Redirect auf Referer. Fehlermeldung aus `c_label` (`m_signon`). Wartungsmodus: Datei `.maintenance` im Root zeigt `maintenance.phtml`; leere DB zeigt `empty_database.phtml`. Einstellung "Passwort ändern erzwingen" (`needsNewPassword`) steuert Dialog `m_password`.
Schwäche: Umgebungs-/Test-DB-Wahl direkt auf der Produktions-Loginseite (`testdb`, `livedb`-POST-Felder schalten DB um).

### F-UI-002 Hauptrahmen (`pms.phtml`)
Kopf (`#head`): Logo, Titel "© Jahr ASSD<Bildschirmtext> (POS-Nr.)", Reiterleiste offener Fenster. Menü-Schaltfläche in `.nav` fährt `#topbar` (Hauptmenü, Slide). Globale JS-Variablen: `orgFirmList`, `curOrg/curFirm`, `cOrg/cFirm`, `errorTitle`, `firstDay`, `userOrg/userFirm`, `switchboard`, Heartbeat `hb`. Versteckte Inputs reichen Einstellungen ans JS: Datums-/Zahlenformat, Standarddrucker/Export, `openCalendar` (Kalender nach Login öffnen, wenn Benutzerflag `aroomplan=X`), `openDashboard`, `openControlFixedDates` (autodates=X), Hotelstichtag, `secLevel`, `msgtimer`, Währung, TSE-Ausfall-Text, Voucher-Aktiv, Changelog-Ungelesen.
Farbschema fest 3 (style3); Fehlerfeldfarbe aus Einstellung `errorcol` (PMS-2-Altwert 8080ff wird auf #f2dede gemappt). Kontrastmodus pro Haus (`hotels.ini`, `contrast`). Viewport fix 1300 px (nicht responsiv, kein Mobil/Tablet).
Banner: TSE-Ausfall (roter Hinweis "gesetzlich erforderliche TSE ... außer Betrieb", nur Haus mit SIGCREATE=6), freier Bildschirmhinweis aus `c_check screen/info`.

### F-UI-003 Fenster-/Reitersystem (`custom.js` DLG: `open`, `close`, `openTile`, `refreshDialogs`, `bigForm`, `setFormFullHeight`)
- Jede Maske = Dialog mit Attribut `dlg` (ID), `href`, `pdlg` (Elterndialog). Mehrfach geöffnete Fenster pro Reservierung werden erkannt (`dlg.d[]`-Schleife) und nach vorn geholt statt doppelt geöffnet.
- Reiter in `#head > .bar > .holder`; Min-/Maximieren, Kachelanzeige (`openTile`, `modeColors`).
- Mindestgröße typ. 1040×690 (Reservierung 1040×720).
- `confirmDiscardChanges`, `setDataChanges`: Warnung bei ungespeicherten Änderungen.
- Fehler (`setErrors`), Warnungen (`setWarnings`, zeitgesteuert ausblendend) und Meldungsboxen (`setMessage` mit Ja/Nein, Texte aus `c_label` msgboxNN) als Overlay im Fenster.
- Sperren (Locks): vor Bearbeiten `getLock`/`CPMSAjaxController::getLockAction` (Schlüssel-Hash + DialogID + Session), Freigabe `releaseLock`, `releaseDialogLocksAction` beim Schließen, `checkLockAction` periodisch; Sperrmeldung `msgbox02`. Ausnahme: für s_reser/s_guest/s_card wird fehlendes Lock "ignoriert" (Kommentar Andreas).
- Haus-Wechsel im Fenster (`changeFirm`, `houseChange`, `orgFirmChangable`): zweite DB-Verbindung per FUSER12 (Switchboard); Masken, die Haus-wechselbar sind, laufen dann gegen fremde DB.

### F-UI-004 Heartbeat/Nachrichten (`startHeartbeat`, `startMessageRefresh`, `startPMSRHeartbeat`, `controllers/heartbeat.php`)
Heartbeat-URL/Intervall (`hb_interval`, Default 10) hält Session am Leben und meldet Abmeldung (`{"logout":true}` → Login-Overlay). `msgtimer` pollt `s_msg/getMessageTimerData` für Benutzernachrichten. PMSR-Heartbeat nur im RevControl-Fenster.

### F-UI-005 Standard-Maskenbuttons (CASSDButtonsControl, `mod_assd.php:514`)
Ansicht: Neu (`cmdadd`), Ändern (`cmdedit`), Kopieren (`cmdcopy`), Löschen (`cmddelete`), Beenden (`cmdexit`); Bearbeiten: Speichern (`cmdsave`), Zurück/Verwerfen (`cmdrev`). Reservierung zusätzlich: Teilnehmer/Scandoc (`cmdpart`), Briefe (`cmd1`→`m_letter/view`), Dokumente fremder Anwendungen (`cmd2`→`m_auto/view`), E-Mail (`cmd3`→`m_mail/view`), Schlüsselkarten (`cmdcard`→`s_card/list`). Einblend-/Sperrlogik pro Modus (`tmpdsbl`-Attribut). Rechte: `rights01` Neu, `rights02` Speichern, `rights03` Kopieren, `rights04` Löschen (Spalten `c_user.RIGHTS01..10`, Wert 'X' = verboten, serverseitig in `CPMSAjaxController::checkAssdButtonsPermissions`).
Außerdem `cmdpaste`, `cmdcopyh`, `cmdpasteh` (Kopieren/Einfügen Haus bzw. Zeile), `cmdexpert`.

### F-UI-006 Tastenkürzel (custom.js)
- Button-Kürzel: Label-Markierung `\<X` in `c_label` → Unterstreichung + Attribut `shortkey`. Taste X (ohne Strg) löst Klick des sichtbaren, aktivierten Buttons im obersten Fenster aus, wenn der Fokus nicht in Eingabefeld/Textarea ist; mit Alt+X auch im Eingabefeld. Icon-Buttons: Kürzel nach `#` im Titel. Kürzel sind pro Sprache/Maske verschieden und kollidieren potenziell.
- Alt+C: Fokus-Zyklus Reiterleiste → Navigation → Formular.
- Strg+←/→: Tabs der aktiven Maske wechseln (mit Umlauf); Strg+↑/↓ in Navigation/Topbar: Menüpunkte durchlaufen; Enter öffnet.
- Enter/Pfeil ↑↓ in Gridzeilen (`table.dgrid tr input`): Zeile wechseln, Pfeil ↓ in Rechnungsgrid legt neue Zeile an; im Maskengrid Pfeil ↑/↓ wählt Zeile, ←/→ blättert (Zeile 11629 ff.).
- Enter im Suchfeld (`#search`) startet Suche; Tippen in `sField`-Feldern sucht live (außer s_reser/s_guest "very slow").
- Taschenrechner (`dlg.calculator`, `#calculator`): Tastatureingabe 0–9 + − * / % . Enter, c, Backspace.
- Datumsfelder: Kürzel-Eingabe (`formatDatePicker`: Tippen von Teildatum, + / − usw., Zeile 12238 ff.), Datepicker lokalisiert (`datepicker-local.js`).
Schwäche: Kürzel nirgends dokumentiert, nur über DB-Labels; keine Hilfeübersicht.

### F-UI-007 Menü-Rechte (`checkMenuItemRights`, `pms.phtml`)
Sichtbarkeit je Menüpunkt aus `c_label` (Typ `MU`, Schlüssel `menuNNN`): Flags `APPLYPROPS`, `INVISIBLE`, `DISABLED`, Spalte `FORMAT` = Liste gesperrter Sicherheitsstufen (Zeichenvergleich `strpos(FORMAT, SECLEVEL)`). Serverseitig dieselbe Prüfung bei jedem AJAX-Aufruf (Antwort `{"err": msgbox26}`); Ausnahmen: heartbeat, m_letter, s_guest, s_card, a_mails (außer browse), a_reports (angemeldet), c_label getPrinterOptions/getLabels, c_code showImage; s_article nur list/list2; s_reser-Aktionen dürfen, wer Kasse (menu010) darf. Zusätzlich `c_user.SECLEVEL` (0–100), `USEROWN` ("nur eigene Daten ändern", Löschen nur eigene und < 60 min alt), Haus-Beschränkung `LIMITFIRM`.
Sonderregeln: Menü "Automatische Zimmerzuteilung" (menu625) ausgeblendet wenn User-Flag `aroom=O`; "Anfragen" (menu115) nur wenn Org "DCT" existiert; "Fairmas Export" nur bei Einstellung `fairmasExp=Y`; Hilfe öffnet externes Handbuch (help.assd.com, D bzw. E) mit Zugriffsschlüssel in URL (Sicherheitsproblem, nicht wiedergegeben).

## 3. Menübaum (Produktion; `conf/production/menu/main.ini` + Untermenüs)

Jeder Eintrag: Titel (englischer Default in ini, echte Beschriftung aus `c_label`), pmskey, Controller/Action. Alle Masken laufen über `CPMSAjaxController`-Controller. "todo" = `index/todo` (Platzhalter, nicht umgesetzt).

### Menü "Reservation" (menu100)
| Titel | pmskey | Controller/Action |
|---|---|---|
| Reservations | menu105 | s_reser/list |
| Guests/Customers | menu110 | s_guest/list |
| Seminars (nur in Variante debug-ini abweichend; in production unter ReferenceData) | menu1103 | s_seminar/list |
| Inquiries for Catalogues | menu115 | s_inquiry/list (nur wenn Org DCT) |
| Allotment per days | menu117 | s_quota/list |
| Retrieve Internet Bookings | menu120 | m_internet/index |
| Read Key Cards | menu121 | s_card/list |
| Calendar Schedule | menu310 | a_calendar/index |
| Overview Day | menu320 | a_dayview/index |
| Find Tool Bar | menu135 | m_search/index |
| Print Letters (auskommentiert) | menu410 | index/todo |
| Messages | menu138 | s_msg/view |
| General Fixed Dates | menu140 | s_dates/list |
| Lost and Found | menu145 | s_lostfind/list |
| Change Password | menu175 | m_password/index |
| Sign Off | menu180 | index/logout |
| Exit (auskommentiert) | menu190 | index/logout |

### Menü "POS/Accounting" (menu000)
Cash Register menu010 s_cash/view · Begin/End of Day menu020 s_eod/list · Deposit/Withdrawal POS/Safe menu030 s_move/view · Count Money/Drawer menu032 s_count/view · Transactions menu035 s_journal/list · Accounting menu060 s_acc/view · Real Accounts menu065 a_accstock/index · Credit Card Transactions menu070 s_cc/index · Guest Ledger/"Credit Card Transactions" (Titel-Duplikat im ini) menu080 s_gledger/index · (Online Payment menu068 s_dta = todo, auskommentiert)

### Menü "Reports" (menu300)
Control Fixed Dates menu340 a_dates/view · POS Closing menu365 a_jpos/view · Booking Journal menu370 a_journal/index · Business Reports menu375 a_reports/view · Summary menu390 a_stat/view · Query Mailmerge/Labels/Reports menu420 r_guest/list · Billing Statements menu425 r_invoice/list. (mod_label/add_label/mod_list/add_list auskommentiert, todo)

### Menü "Reference Data" (menu600)
Hostels/Hotels menu610 s_firm/list · Closed Days menu615 s_closed/list · Type of Rooms menu619 c_code_b6/list · Rooms menu620 s_room/list · Auto Room Assignment menu625 s_templ/list · Web Group Booking menu628 s_unit/list · Guests/Customers menu110 s_guest/list (Duplikat) · Seminars menu1103 s_seminar/list · Blacklist menu635 s_blacklist/list · Other Rooms menu640 s_croom/list · Special Days menu650 s_days/list · Meal plan menu668 c_code_b2/list · Special types of meals menu670 c_code_b1/list · Additional Texts menu675 s_text/list · Internet Booking Interface menu677 s_internet/list · Allocation POS Numbers menu679 c_code_b5/list · POS definition menu6791 c_code_b8/list · Multi Property Reporting menu680 r_firm/list · Customer logins menu1101 s_customer/list · Articles/Items menu681 s_article/list · Articles Youth Hostel menu6812 s_article/list2 · Pricelist/Rates menu682 s_price/list · Meta Prices menu6820 s_pmeta/list · Rate Plans menu6821 c_code_b94/list · Update Items/Prices menu683 w_items/list · Default price information menu684 c_code_b4/list · Button Def. Cash Register menu686 c_code_b7/list · Accounts menu687 c_code_b9/list · Accounting transaction types menu6871 c_code_b91/list · Cash Count Data menu688 s_countca/list · Guest Types menu6880 c_code_b92/list · Suppliers menu6881 s_suppli/list · Guarantees menu6882 c_code_b93/list · Event Types menu6883 s_attract/list · Travel programs menu6884 s_attrpack/list · Users menu690 c_user/list

### Menü "Maintenance" (menu700)
Merge Customers menu704 w_merge/view · Auto-Update menu715 m_update/view · Update Black List menu720 w_black/view · Database Audit Trail menu780 audit/viewLog · Audit Articles/Prices menu781 audit/viewNew · Import Guest Addresses menu775 (todo) · Logs menu7992 maintain/logs · TSE Cloud Configuration menu7721 w_tsecloud/view · TSE Configuration menu772 w_tse/view · Fiscal ES menu7722 w_fiscales/view · Cash register Austria menu7993 maintain/austria · Fairmas Export menu7994 fairmas/view · RevControl menu950 a_pmsr/list · Changelogs menucl10 changelog/changelog · Update Reservations menu740 w_update/view · Import Data menu778 w_import2/list · Move Rooms menu777 (Titel leer) w_move/list. Auskommentiert/todo: Reorganisation, Database Toolkit, Command, ActiveX, Delete invalid reservations, w_import, w_rborka.

### Menü "Settings" (menu800)
General Settings menu810 c_genera/index · Labels menu830 c_label/index · Combobox Lists menu840 c_code/list · Field Validation menu860 c_check/list · Number Counter menu870 c_number/list · Pooling Organisation/House menu872 c_pool/list · General Settings Supervisor menu873 c_genera/list · Control other applications menu874 c_autocode/list · Update Settings menu876 w_custom/list · DB Update menu773 s_updates/view · Edit Letters menu880 m_letter/browse · Edit Reports menu885 a_reports/browse · Edit Emails menu887 a_mails/browse · Report (Builder) menu886 a_builder/list. (c_printer, setup = todo)

### Menü "Help" (menua00)
Help Contents menua10 (öffnet externes Handbuch) · About menua95 help/about · Zertifikat-Import-Anleitung menua99 help/howTo · Druckeinstellungen menua98 help/print · Excel-Preise importieren menua97 help/excelPrice. (What's new, Info at start = todo)

Hinweis zu Varianten: `conf/debug|demo|staging|test/menu` unterscheiden sich nur in Reihenfolge/Zuordnung (z. B. Seminars/Customer logins im Debug-Menü unter Reservation, s_inquiry/s_card dort todo). `Window.ini` (Cascade/Arrange/Hide/Show/Cycle, alle todo) existiert nur in production und ist in `main.ini` auskommentiert.

Nicht im Menü, aber von Masken geöffnet (Dialoge): m_guest/m_bfc/m_reser/m_void (s_reser-Unterdialoge), m_letter/view+mail+letter, m_mail/view, m_auto/view, m_part/view (Teilnehmer), m_quickres/view (Schnellreservierung), m_room/view, m_rstatus (Zimmerstatus), m_pack_sel, m_attrpack, m_attr_sel, m_optimize (Zimmerzuteilungs-Optimierer), m_scandoc, m_cc_select, m_ccweb4t, m_paylink, m_payopt, m_pca, m_stripe_card, m_firm, m_search, posCookie/assign (POS-Terminal-Zuordnung, nur SECLEVEL ≥ 80), cloudprint, a_dayview/a_calendar-Submasken (a_calendar01..22), s_reser_event (Terminplan-/Eventkalender-Druckansicht).

## 4. Maskenkatalog – Planungs- und Tagesansichten

### F-UI-010 Kalender-Schedule `a_calendar` und Tagesübersicht `a_dayview` (`CCalendarController`, `templates/calendar/a_calendarNN.phtml`)
Beide Menüpunkte sind dieselbe Engine (`CCalendarController`, Formularname `a_calendar` bzw. `a_dayview` in Session `calendarForm`), unterschiedlich konfiguriert über `c_label` (Reiterliste `pageN`; `getCalendarTabsCount`). `indexAction` springt auf den ersten konfigurierten Reiter. Die Reiter sind Server-gerenderte Templates; Daten per AJAX (`CCalendarController/readXxxAction`). Haus ist wechselbar (`orgfirmcontrol`, Switchboard-DB). Gemeinsame Kopfleiste (`CAdayviewButtonsControl`): Anreise/Abreise (Spinner + Datepicker), Nächte, Sortierung, Geschlecht/Typ, Optionen, Auto-Zimmer (`cmdaroom` → s_templ/list), Speichern/Undo, Gast/Allotment (`guest_r`, Picker s_guest), Haus, Quota-Schalter (`cmdquota`), Tag/Woche/Monat/Jahr vor/zurück (`cmd_dp/dn/wp/wn/mp/mn/yp/yn`), Refresh, Drucken/Vorschau (Bericht je Reiter `reportNN` über `a_reports/reportData`), Preise (`cmdprice`), Reservierung öffnen (`cmdrs`), Beenden.
Reiter (Template → Inhalt, laut Controller-Kommentaren):
| Nr | Inhalt | Lese-Action |
|---|---|---|
| 01 | Jahresansicht (Tage × 12 Monate, Belegung) | readAnnual |
| 02 | Gästeliste (im Haus) | readGuestsList |
| 03/04/05 | weitere Listen-/Übersichtsvarianten (04: Hausübersicht mit Filterdialog `m_bfc_calendar04`; Aufruf "Ask AI" `calendar04AskAi`) | readTypes / readRoomPeriod |
| 06 (und 16) | **Belegungsplan Zimmer/Betten × Tage** (Tape Chart) | readCalendar |
| 07 | Tagungs-/Sonderräume (croom) | readCrooms |
| 08 | Anreisen (Checkbox/Popup Check-in) | readArrivals |
| 09 | Abreisen (Check-out) | readDepartures |
| 10 | Mahlzeiten | readMeals |
| 11 | In-House/Anreisen-Abreisen kombiniert | readInhouse |
| 17 | Housekeeping (Zimmerstatus je Tag, Probleme/Memo `m_input`, Export `m_export`) | readHousekeeping |
| 18 | Zimmertyp-Verfügbarkeit (Filter `m_bfc_calendar18`) | readRoomTypes |
| 19 | Preise je Zimmertyp/Tag (Inline-Änderung `updatePrice`) | readRoomPrices |
| blocks | Sperren/Blocks | readBlocks |
| 20/21 | Aktivitäten/Event-Zeitplan; Haus-Gesamtübersicht | readActivities |
| 22 | Zimmerzuteilungs-Optimierung (Szenarien/Score, JS `roomAllocation/*`, `fullCalendarSchedulerView.js`) | readCalendar22 |

**Belegungsplan (Tab 06) – Interaktionen**
- Darstellung: HTML-Tabelle `#calendar`; die ersten 5 Spalten = Zimmer/Etage/Flur/Typ/Bett, danach 1 Spalte pro Tag; Reservierungen als `div.r` (Farbe aus Gast-/Reservierungsart, Text Gast, Status), Zimmerzeile pro Bett (Hostel) oder Zimmer (Hotel); "overbooked"-Zeilen; geschlossene Tage (`closedDay`); Heute/Wochenende farblich. Sticky Header über eigenen Scroll auf `tbody`.
- Neue Reservierung: Maus drücken auf freie Zelle und über Tage (auch über mehrere Zimmerzeilen) ziehen → markierte Zellen (`.clicked`), Mouseup öffnet `m_quickres/view` (Schnellreservierung) mit Zimmer(n), Anreise, Nächte, Bett; Auto-Scroll am Rand; nur mit Recht `rights01`; nicht auf Tagungsräumen, Überbuchungszeilen, geschlossenen Tagen.
- Reservierung verschieben: `div.r` per jQuery-UI-Draggable **nur senkrecht** (axis y) auf andere Zeile ziehen (Droppable pro Zeile) → Zimmer-/Bettwechsel (`CCalendarController/switchRoom`); Datum ändert sich dabei nicht. Auto-Scroll beim Ziehen an Ober-/Unterkante. Bei Konflikt (Ziel belegt) Dialog mit 3 Aktionen: Zimmer tauschen (`changeRooms`), umlegen (`switchRoom`), Abbrechen; bei abweichendem Zimmertyp Warnung (msg8) mit Bestätigung. Highlight-Popup (`getHighlightDetails`) zeigt Details/Bettwechsel. Undo-Verlauf (`undoChange`, `historyArray`) mit Undo-Button (`cmdundo`).
- Klick auf Reservierungsbalken öffnet Reservierungsdialog `s_reser` (oder holt bereits offenes Fenster nach vorn, `openExistingReservationForm`); Klick auf Spalte 5 (Bett) = Bett-Detail/Filter.
- Rechtsklick auf Balken: Kontextmenü (`rightClickEventBinder`, Einträge aus `popup020xx`: Reservierung, Aufenthalt verlängern (+1..5 Nächte `popup021_n`), Aufenthalt, Farbe, Verpflegung, Datum, Memo/Info, Zimmer, Tagungsräume, Rechnung, Fast View, Check-in/out, Umschalten/Switch); Rechtsklick auf leere Zelle: Zimmerstatus-Dialog `m_rstatus/m_rstatus2` (Geschlechtszuordnung/sperren pro Bett und Tag).
- Klick auf Tageskopf: `m_rstatus/view` (Zimmer-/Bettstatus für Zeitraum mit Text/Anhängen). Klick auf Kopfspalten 1–3: Zimmerfilter-Dialog (`#room-filter`, Filter Etage/Flur/Zimmertyp/Gebäude). Filterbuttons `.filterRooms`.
- Tooltips/Fast View per Hover (`s_reser/fastView`, Dialog `m_reser`).
- Optimieren: `cmdopt` → `m_optimize/view` (Zeitraum, Gruppen-/Wochenregeln, Schätzwerte Gäste/Auslastung, Start `m_optimize/start`).
Schwächen: Zimmerwechsel nur vertikal (kein Datum-Drag/Resize, Verlängern nur über Kontextmenü/Dialog); kein Touch; Rendering des gesamten Plans als große Tabelle mit jQuery-Delegation (langsam bei vielen Betten); Logik für Konflikte im Browser verteilt (Template mit >1.600 Zeilen).

### F-UI-011 Anreisen-/Abreiselisten mit Check-in/out (Tab 08/09, `CCalendarController::checkAction`, `updateCheckData`)
Liste Anreisen bzw. Abreisen (je Reservierungsposition/Pfad, Detailansicht je Zimmer `duplicated`). Filter-Popup `popup017` (Check-Status A–E), Stil `style_ar`, Aufklappoptionen `popup020xx` (siehe oben). Status-Setzen per Popup/Klick, POST `checked` ∈ {A,B,C,D,E}:
| Code | Wert in `s_reser_p.CHECKIO` | Bedeutung |
|---|---|---|
| A | 1 | eingecheckt |
| B | 8 | ausgecheckt |
| C | '' | kein Status (Reset) |
| D | 0 | Zwischenstatus "0" (vermutlich erwartet/angereist ohne Check-in) – fachlich klären |
| E | '*' | Sonderstatus Check-in mit Marker (vermutlich Kurzzeit-/Tageszimmer) – klären |
Regeln: Wirkt nur wenn Einstellung `checkinext = Y`; Sperre durch offene Bearbeitung der Reservierung (Lock) → `success:false`; bei `adjusttime = Y` wird Anreisezeit auf "jetzt" gesetzt, wenn am Anreisetag eingecheckt (bzw. Abreisezeit beim Check-out am Abreisetag), außer Benutzer `*CRON`; schreibt Historie (`addHistory`) und Reservierungslog, aktualisiert `s_reser.CDATE/USER`. Gruppen-Rückfall: Status je Zimmer, Gesamtstatus aus MIN/MAX(CHECKIO) (`readCheckinAndMergePerReservation`): einheitlich → Status, sonst leer.
`batchCheckOutAction` (Cron/Knopf): für alle heutigen Abreisen mit Status 1/0, die bezahlt sind (Rechnung "X" abgerechnet) oder Einstellung `nobill = Y`, und deren Abreisezeit < jetzt und jetzt > Haus-Auscheckzeit (`CHECKOUTH/M`) → Status B.

### F-UI-012 Zimmerstatus/Housekeeping (`m_rstatus`, Kalender-Tab 17, `saveRoomStatusAction`, `labelRoomAsTouchedAction`)
Dialog `m_rstatus/view`: Zeitraum (date1/date2), Text, "anhängen"; `m_rstatus2`: Geschlecht (sex) je Bett/Tag. Housekeeping-Tab: Probleme/Memo mit Typ (probtype, 99 = freier Text), Bildupload/-anzeige (`getImage/showImage`), Abbrechen/Leeren verborgen für vergangene Tage. Export-Dialog `m_export` (Dateityp, Bereich, Anhängen, E-Mail mit Sprache/Anrede/Betreff).

### F-UI-013 Startseite (`index/index.phtml`)
Kachel-Dashboard mit Direktlinks: Reservierungen, Gäste, Seminare, Kalender, Tagesübersicht, Suche, Kasse, Nachrichten, Fixtermine, Schublade öffnen (`s_count/openCashDrawerDirectly`), Abmelden. Nach Login ggf. automatisch Kalender (Benutzerflag aroomplan), Dashboard (`dashboard`), Kontrolle Fixtermine (autodates), Changelog-Dialog (`changelog/m_changelog`, "nicht mehr zeigen" → `markAsRead`).

### F-UI-014 Schnellsuche `m_search` (Menü "Find Tool Bar")
Maske: Haus, Suchtyp (`stype`), Suchfeld, "+/- Tage" (`moredays`, `cmd_inc/dec`), Suchen (`cmdfind`), Grid (`m_search/grid`). Liefert Reservierungen/Gäste; Doppelklick öffnet `s_reser`.

## 5. Maskenkatalog – Stammdaten und Einstellungen (generisches Muster)

### F-UI-020 Muster "Listenmaske" (Grid-Reiter + Bearbeiten-Reiter + Standardbuttons)
Fast alle Stammdaten-Masken folgen demselben Muster (`views/<ctl>/list.phtml`, Aktionen `list, grid, searchGrid, add, copy, save, delete, recPos`): Reiter 1 = Grid (Spalten per `printGridField`, Breiten aus `c_label.WIDTH`, sortierbar per Klick auf Spaltenkopf, Suchfeld je durchsuchbarer Spalte, serverseitig paginiert `grid`/`gridsPagingOnScroll` mit Nachladen beim Scrollen, Spaltenbreiten per `resizableColumns`), Reiter 2+ = Formular (Bootstrap-Grid, Label links, Feld rechts). Standardbuttons Neu/Ändern/Kopieren/Löschen/Beenden und im Bearbeitungsmodus Speichern/Zurück (F-UI-005), Sperrung des Datensatzes (Lock), Audit-Block `recinfo` (Benutzer, `cdate`, `wdate`), Löschen = Soft-Delete-Flag (Feld `delete`, Spalte "Del") bei manchen Tabellen, Hooks `onAdd/onEdit/onCopy` je View. Validierung: serverseitig `checkData` (Regeln aus `c_check`: Typ, Pflicht `nulla`, Bereich `range` von/bis, Default, Fehlertext, eigene Funktion `vfunction`), Fehler markieren Felder (`input.error`, Farbe aus Einstellung `errorcol`). Druck/Vorschau je Liste über `a_reports/reportData` (`cmdpr`/`cmdpreview`).
Tabellenspalten "user/cdate/wdate" erscheinen in fast jedem Grid.
Empfehlung Neubau: **Filament-Resource** (siehe Abschnitt 9).

### Katalog der Stammdaten-/Einstellungsmasken (Controller → Zweck; Felder/Spalten laut View)
(Feldnamen sind Alt-Control-Namen; Bedeutung laut Code/DB-Spalte.)
| Maske (Controller) | Zweck | Reiter | Wichtige Felder/Spalten | Besonderheiten |
|---|---|---|---|---|
| s_firm Hostels/Hotels | Hausstamm (Org/Firm) | 9 | org, firm, descript, housetype (Hotel/Hostel), quota_st/no, term_st, bookroom, autorefr, matchdef, match2st, searchg, st_spare, st_allroom, hostelbedc, showgender, Adresse addr1-4, Ansprechpartner, Telefon/Fax, Bank, E-Mail, showf_b/rt/r, fuser01-12 (FUSER12 = DB des Hauses), Kinderkategorien CHILDC1-7, TIMEZONE, CHECKOUTH/M, SIGCREATE (TSE-Typ) | Hat Kopieren-zwischen-Häusern (`copyPropertiesBetweenHotels`) |
| s_closed | Schließtage | 2 | dfrom, dto, descript, opencroom | |
| c_code_b6 Zimmerkategorien | Zimmertypen | 2 | code, descript, article2, bed, fill, template1-8, disable, public | kein add/delete im Controller (nur save) |
| s_room Zimmer | Zimmer/Betten | 3 | room, dfrom/dto (gültig), rtype, bed (Betten), building, floor, corridor, supply, sanitary, descript, rotext, card_room, sparebed, fill, articlert, artvip, bednames | Bettenvorbelegung aus Zimmertyp; Löschen prüft aktive Reservierung (`checkForActiveReservation`); Zimmerliste druckbar (printlist) |
| s_templ Auto Room Assignment | Zuteilungsvorlagen | 2 + Dialoge pref/types | system, descript, fill, mode, building, fillb, floor, fillf, corridor, fillc | Unterdialoge Präferenzen/Zimmertypen |
| s_unit Web-Gruppenbuchung | Einheiten für Gruppenbuchung | 4 | unitid, name1/2, descript1/2, gmin, gmax, lmax, template, roomignore, rooms | `changeSUnitQuota` |
| s_guest Gäste/Kunden | Adressstamm | 7 | guest, name1/lastname/firstname, name3, street, birth, nation, zip/city, language, salutation, match1/2 (Suchbegriffe), guestcode (Gästeart), phone, fax, email, memo, res_lock, note, stays, last_stay, first_inq, ccname/ccnumber/ccexpire (Kreditkarte), bank, termch, Konditionen (tpinad…), Preisdatum-Grid (Raten) | Duplikatprüfung, Blacklist-Check (`checkBlacklist`), Kopieren der Gastnummer, Gast-Historie-Grid `guests_st_grid`, aktive Buchungen `active_bookings_grid`, Zugriff auch aus Pickern (kein Menürecht nötig), Einfügen/Kopieren von Hausdaten (`cmdcopyh/cmdpasteh`) |
| s_seminar Seminare | Seminare/Kurse | 7 | seminarid, semname1/2, semstatus, arrival/departure, semmin/semmax, semfree/semnumber/semwaiting, semlect (Dozenten), Artikel, Kategorien, Online-Flags semweb, Teilnehmer-Import (`importPreview`, `dataImport`, `getRegcodeRemap`), Kalkulation (`calculateStatistics`) | Teilnehmerliste `active_bookings_participants_grid` |
| s_inquiry | Katalog-Anfragen | 2 | catcode, reg, catstat, catreview, guest, abc, staff, catplan | nur Org DCT |
| s_quota Allotment | Kontingente je Tag | 6 | reg, match1, guest_r, regcode, arrival/departure, freebeds, dow1-7, float, floatmin/max/rest, lead, arrival_av/departure_av/nights_av, qoper, color, qrooms0, lastupdate | Grid `quota_d_grid`, Änderung `changeQuotaData`, Preisänderung `changePrice` |
| s_blacklist | Sperrliste | 2 | blackident, search1-3, descript, blackinfo | Abgleichsmaske `w_black` |
| s_croom Sonstige Räume | Tagungs-/Nebenräume | 3 | croom, dfrom/dto, croomorder, hierarchy, building/floor/corridor, allow/deny/hide, pr_ty_cr | Grids Preise (`croom_p_grid`) und Sonderpreise (`croom_s_grid`) |
| s_days Sondertage | Feiertage/Tagesarten | 2 | dday, ddayto, daytype, daytext | |
| c_code_b2 Verpflegung | Mahlzeitenpläne | 3 | code, descript, boardd1-8 mit type11-85 (Artikel/Preise je Mahlzeit) | |
| c_code_b1 Sonderkost | | 2 | code, descript | |
| s_text Zusatztexte | Textbausteine | 2 | textkey, textmemo, descript | Picker in Reservierung |
| s_internet | Schnittstelle Internet-Buchung | 5 | id, is_enabled, in_server/secure/stype/path*, in_user, in_house, in_type, catcode, passkey, regcode, template1-3, lastpdate/lastadate/lastmdate | Passkey/Zugang in Klartextfeld (Sicherheit) |
| c_code_b5 POS-Nummern | Zuordnung Terminal→POS | 2 | pos1, userpos, pos2 | |
| c_code_b8 POS-Definition | Kassen | 2 | code, descript, possafe, drawer, drawercmd, cardpay, cardpay2, stockwa, norisauto | |
| r_firm Mehrhaus-Reporting | Hausgruppen für Berichte | 2 | listident, descript, listfirms | |
| s_customer Kunden-Logins | Zugänge Gruppen-/Web-Portal | 4 | loginname, active, guest_r, allotment, searchtype, rtypesonly, roomsonly, pay, regcode, guarantee, template, email, seeprices, extras, nightsdef, arrivaldef, arrivalmin, departmax, bookdates | Passwort-/Login-Verwaltung |
| s_article / list2 Artikel | Artikelstamm (Logis, Extras, Kasse) | 6 | article, ean, st_payment, artd1-4 (Bezeichnung), match, ptype, account_j, vat, stock, overnights, firstday, incl_add, artch1-9r/d (Kinderpreise), ar_access/ar_void, disable | `list2` = Jugendherbergs-Variante (eigene Rechtezeile menu6812); EAN-Auflösung (`resolveEanCode`), `pricePerDate` |
| s_price | Preisliste je Artikel/Datum | 2 | article, pricedate, pricea, pricec, pfunction | Yield-Management (`yieldManagement`), Preis-Log (`priceLog`, `deletePriceLog`) |
| s_pmeta Meta-Preise | Preis-Raster je Zeitraum/Wochentag | 2 | article, from, to, pricea/priceow/pricec, weekly, sdays, dow1-7, pfunction | Buttons Speichern/Löschen/Drucken |
| c_code_b94 Rate Plans / c_code_b92 Gästearten | Ratenpläne bzw. Gästetypen | 3 | code, descript, public, org/firm, pricedate, sdays, guestpr (Preisgrid), summaryorder, color, color_plan | Gemeinsamer Controller `CGuestController` für Preis-Grid |
| w_items Update Items/Prices | Massenänderung Artikel/Preise | – | Haus, Datum, Upload/Download-Buttons, Import | Tabellenimport |
| c_code_b4 Default price info | Standard-Preisinfo | 2 | code, order, info, billit, billtimes | |
| c_code_b7 Kassentasten | Tastenbelegung Kasse | 2 | code, cash, pos, quantity, tabprice, invisible, article2, happyhour/t/w, Bild (cmdget upload) | Bildupload (`getFile/showImage`) |
| c_code_b9 Konten | Buchhaltungskonten | 3 | code, acctype, acccounter, accrep, acgr2, aclist, opentrans, pay, vat, vatentry | |
| c_code_b91 Buchungsarten | | 3 | inp1-12, creditdeb, openstatus, blockno, vatcalc, pos | |
| s_countca Kassenzähldaten | Münz-/Scheinwerte | 2 | article, pos, dfrom/dto, jquantity, pricea, currency, amount | |
| s_suppli Lieferanten | | 4 | suppli, name1/2, Adresse, iban, bic, jbtext1, autopay, duedays, memo, Summen/Zeitraum | Nummernkopie |
| c_code_b93 Garantien | Garantie-/Storno-Bedingungen | 3 | tpinad1-3 (Anzahlungsstufen), minlead/maxlead, minstay/maxstay, cta/ctd/closedout, minpeople/maxpeople, termscxl, canceld1-4/cancelp1-4 | |
| s_attract / s_attrpack | Event-Typen / Reiseprogramme | 2 | attract, descript, directions, article, suppli, voucher, groupsize, maxgrptime, maxprstime, paygrp, boardslot, starttime/endtime/triptime; pack, article, maxnum | |
| c_user Benutzer | Benutzerverwaltung | 5 | usercode, lockuser, seclevel, username, rights01-08 (Buttons), r_firm, msgspool, userown, u_access, u_void, u_possafe, org, aroom, aroomplan, dashboard, resercash, nodragdrop, rdesigner, unit, limitfirm, language, timezone, POS | Passwort per Alt-Hash; Sicherheitsproblem prüfen |
| c_genera / mod_genera | Allgemeine Einstellungen (Key/Value) | 5 | language, nation1, org, firm, reseredit, printer, warning, addins, ar_order, natsort, ac_order, pdf, gridtip, date, mark1/2, century, seconds, hours, actdow, point, separator, statusbar, toolsize, toolbar, max, cas2/3, zoom, bell, assdpos_pa | `c_genera/list` (Supervisor) = Rohliste field/code mit Löschen |
| c_label Labels | Maskenbeschriftung/Eigenschaften je Sprache | 3 | section, pool, form, field, language, label, header, width, cbo, errorm, widthform, height, applyprops, disabled, invisible, format (gesperrte Stufen), mask, alignright, cbolist | **Zentrale UI-Definition in DB**, siehe Neubau-Hinweis |
| c_code Combobox-Listen | Auswahllisten | 2 | pool, form, field, code, descript, disable, public, control, imagedel | Bildupload |
| c_check Feldvalidierung | Validierungsregeln | 3 | pool, form, field, checktype, dis_error, nulla, range, afrom/ato, nfrom/nto, dfrom/dto, adefault/ndefault/ddefault, vfunction, errorm | Fehlertext-Grid |
| c_number Nummernkreise | | 2 | nnumber, anumber | |
| c_pool Pooling | Zuordnung Org/Haus zu Pools | 2 | org, firm, field, pool, text | |
| c_autocode | Steuerung anderer Anwendungen (OLE/Automation) | 2 | oletype, olecmd, olesubtype, olecode | Altlast Windows-OLE |
| w_custom Update Settings | Massenimport Einstellungen (Datei) | – | usercode, cdate, Upload/Download | |
| s_updates / m_update | Auto-Update-Pakete | 2 / Dialoge ftp+db | aupdfolder, aupdfilename, supdjson | FTP-/DB-Upload |
| s_dates | Allgemeine Fixtermine | 2 | termdate, closed, autoctrl, terminfo | Kontrolle in `a_dates` (Erinnerungen) |
| s_lostfind Fundsachen | Fundbüro | 2 | regdate, room, desc, reporter, collected, Foto-Upload | Vergangene Reservierungen `past_reservations_grid` |
| s_msg Nachrichten | interne Nachrichten | 2 | msgurgent, msgactive, msgprivate, msgbody, Empfängergrid, Vorlagen | Senden, Vorlagen speichern, Timer-Polling |
| m_password | Passwort ändern | – | altes/neues Passwort | Pflicht bei `needsNewPassword` |

## 6. Reservierungsmaske `s_reser` (Kern des Systems)

### F-UI-030 Reservierungsdialog (`controllers/s_reser.php` 4.061 Z., `views/s_reser/list.phtml` 7.364 Z.; Kopie `views/reservations/list.phtml` + Controller `reservations` für externe Links "Reservierung per Link öffnen", Formularname `s_reser`)
**Aufbau:** 13 Reiter (Anzahl/Sichtbarkeit pro Haus über `c_label`-Seiten, `getReservationPages`, `maxTabs`; Hostel/Hotel/Seminar-Haus blenden Felder aus über `s_firm.HOUSETYPE2`-Stellen). Tab-Namen aus DB; Inhalt nach Code:
| Reiter | Inhalt (Felder) |
|---|---|
| 1 Liste | Grid aller Reservierungen (Spalten Regcode, Abgerechnet-Status, Reg-Nr., Match1, Anreise, Abreise, Rechnungskunde (guest_r), Gastkunde (guest_g), Pfad, Anzahl, Bett, Zimmertyp, Match2/3, Name2/3, PLZ/Ort, Gästeart, Benutzer, cdate, wdate); Zeilenfarbe nach Abrechnung (rot = O offen, grün = X komplett, gelb = teilweise); Filter-Radios (5 Optionen: alle/…, per `option1..5`), Sortier-Combo `pos_sort` + Suchfeld `f_pos_input` (Datumsfelder bekommen Datepicker) |
| 2 Reservierung | Reg-Nr., Position (`count`, Pfadwahl), Rechnungskunde (`guest_r` + Picker `s_guest/list`), Regcode (Buchungsart, steuert Allotment/Reduktion `reduce_q`/`allotment`), Gästeart, Quota-Tage/-Stunden, Anreise/Abreise/Nächte (Spinner + Datepicker, `alt_arrive/alt_depart`, Uhrzeiten `int_arr/int_dep`), Wochentags-Sperre (`dow1..7`, `dowlock`), Anfragedatum, Personenzahl, Split-Schalter, Betten, Inklusiv-Leistung/-Preis, Zimmerzuteilungs-Button (`cmdaroom2`) |
| 3 Gast/Kontakt | Farbe, Gastkunde (`guest_g`), Veranstalter (`guest_i`), Match1-3, freie Benutzerfelder `ruser01-10/21-25` (Comboboxen), Kinderkategorien `children1-9` (Beschriftung aus `s_firm.CHILDC1-7`), Alter-Bereiche |
| 4 Verpflegung | Verpflegungsart (`boardtype`), Start (`boardstart`), `board1-8` je Mahlzeit, Info, Mahlzeit-Zeiten `time2-6` (Autocomplete mit Verfügbarkeitsprüfung `getTimeDropdownAvailability`), Buttons Zeile+/− |
| 5 Konditionen | Bestätigungsstatus (`st_conf`, Datum), Garantie, Anzahlungsstufen 1–3 (`pinad1-3`: Betrag, Prozent/Art, Datum, Steuer-Buttons), Storno-Fristen `canceld1-3/cancelp1-3`, Kreditkarten-Autorisierung (`authamount/authid/authtoken`, `cmdcctransactions`), Option/Ablaufdatum (`expire`), Kreditlimit (`creditopen/crediti/creditdue`), Zahlungsart (`reserpay`), Zahlungslink (`cmdpaylink` → `m_paylink`), Terms-Grid |
| 6 Texte | Text/Memo (Doppelklick im Bearbeiten-Modus löscht/entsperrt Memo), Textbausteine (`st_text` über `s_text`), Brief-Standards (`st_lett_cr/cu`), Vereinbarung (`st_agreem`), E-Mail |
| 7 Zimmer | Zimmer-/Bettenzuteilung: Zimmertypen-Grid (`roomsGrid`): je Zeile Buchungszahlen je Gästekategorie n1–n6 (Männer/Frauen/Leiter/Fahrer/…), `beds`, `bfill` (Füllbetten), Buttons in/out/+/− pro Zeile (`dlg.callDlgFunc(..., 'buttons', ['bin'|'bout'|'plus'|'minus'])`), `mix`-Checkbox, `match1r`, Bettenbezeichnung `rinfo` (frei tippbar, Tooltip freie Betten); Zimmersuche mit Filter (`cmdfilter`, "nur verfügbar"), Sortierung (`cmdorder`, Popup Gebäude/Zimmer/frei/eigen/Bett), Buttons Zimmer/Bett/Zimmer+Bett, Auto-Zimmer, Tagesansicht (`cmddayview` → a_dayview), Gast-Zimmer löschen (`cmddelgu`), Zimmer-Zeile löschen (`cmddelrt`), `private`/`overbook`-Flags |
| 8 Sonstige Räume/Termine | Tagungsräume (`croomsGrid`), Wiederholung (`repeatw`), Zeitraum `period1/2` mit Tag/Woche vor/zurück, Sitzplan (`seatplan`), Programm-/Event-Kalender (React `EventCalendarTab`, FullCalendar timeGrid; Termin anlegen/einmalig/löschen/buchen/Gutschein `cmdaddevt`, `cmdaddonce`, `cmdbook`, `cmdvoucher`; Berichte Reiseplan/Wegbeschreibung/Zusammenfassung) |
| 9 Pfade | Teilreservierungen (Pfad = `s_reser_p.POSITION`): Pfad-Grid, kopieren/neu/löschen (`i_cmdcopy/add/del`), Historie; "Pfad-Split" = nur Zimmerwechsel derselben Gruppe |
| 10 Preise | Preis-Grid (`pricesGrid`: Artikel, Menge, Datum, Preis Erw./Kind, gesperrt, Info, abrechnen ja/nein, mal, ab Datum, Gästeart-Preis) mit Artikel-Sortier-Popup; Zeile+/− |
| 11 Rechnung | Rechnungsköpfe (`billingsTwoGrid`: je `s_jhead` eine Rechnung/Beleg, Status-Farbe) und Positionsgrid (`billingsGrid`); Felder Rechnungsadresse (`jaddress`), Text, Fälligkeit, Dokumentnummer/Gastbeleg (`docnum`, `guestjh`), Nummernart (`jauto`), Währung, Rabatt, Zahlarten 1–4 mit Beträgen (`jptype1-4`/`jpamount1-4`, Restbetrag farbig rot/grün), Kassentasten `cmdcash51–70` (Schnellartikel; Rechtsklick öffnet Tastenbelegung `c_code_b7`), Zeile+/−, Kopf+/−/Split (`i_jcmdhsp`) und "Split bis heute" (`i_jcmdhsp2`), Taschenrechner, Abrechnen/Storno-Button (`cmdbill`), Drucken/Vorschau/Mail (`cmdpr/cmdpv/cmdml`), Beleg-Typ-Combo `receipt`, Barcode-Eingang (`barcodeStartKey`) |
| 12 Aktivitäten | Aktivitäten-/Ereignisgrid (`actdate`) |
| 13 Fuß | Datumsblöcke/Footer (`cmddate1/2`), Info (`recinfo`), Suchfeld-Footer |
**Button-Leiste** (Reservierungsvariante, F-UI-005): Neu, Ändern, Kopieren, Teilnehmer (`cmdpart`; Meldung wenn Scandoc nicht konfiguriert, nur Scandoc-Modus "LUX" implementiert), Löschen, Briefe, Dokumente, E-Mail, Schlüsselkarten, Beenden / Speichern, Zurück.
**Mechanik:** Die Reservierung wird serverseitig als Session-Objekt gehalten (`CResManager`/`CReservation`, "ResPool", Modus `add|edit|view`); jedes geänderte Feld löst `change` → `s_reser/changeReserField` (oder `changeSJheadRow`, `changeReserPrRow`, `changeRoomRow`, `addGridRow`/`deleteGridRow` je Grid) aus, der Server rechnet neu (Verfügbarkeit `d_free`, Preise, Zeiträume, Zimmer) und liefert den kompletten Datensatz zurück (`dlg.changeReservationData`/`response`). Speichern (`s_reser/save`) schreibt in einer Transaktion `s_reser`, `s_reser_p`, `s_reser_d`, `s_reser_pr`, `s_reser_bo`, `s_reser_rb`, `s_reser_cr`, `s_jhead`, `s_journal`, `s_dates` und die Historie. Beim Schließen werden Locks und Session-Objekt freigegeben (`clearResPool`, `releaseDialogLocks`). Ansichtsmodus lädt per `peekReservation` (read-only Spiegel, `d_free` rot bei negativem Freibestand).
Weitere Aktionen: `splitReservation`, `mergeReservation`, `extendStay`, `splitInvoice`, `VatInvoice`, `lockAllRooms`, `getQuestions`/`processQuestions` (Fragen vor dem Speichern, Einstellung `showQuestionsBeforeSave`), `goToReservation`, `fastView` (Kurzansicht im Kalender), `startReservation`, `modReservation`.
Unterdialoge: `m_guest` (Auswahl/Anlage Gast: 3 Buttons), `m_bfc` (Filter), `m_reser` (Kurzdaten einer Reservierung, z. B. für Auswahl), `m_void` (Storno-Grund + ggf. POS/Rechnungsnummer bei Gutschrift/Void).
Sonderfunktionen: Barcode-Scanner (`widgets/barcodeReceiver.js`, Startzeichen + Modifikatoren aus Einstellungen: erkennt EAN-Artikel → Zeile in Preis-/Rechnungsgrid, oder "Rechnungs-Barcode" löst Abrechnen aus), Gutscheine (eGuma/Voucher, `voucherService`), Kartenzahlung (React `CardTransactionsDialog`, Stripe/CCWeb4T, `m_payopt`, `m_stripe_card`, `m_cc_select`), Zahlungslink (`m_paylink`).
Schwächen: Eine Datei mit >7.000 Zeilen PHP+JS+HTML gemischt; 577 Inline-AJAX-Aufrufe in Views; Zustand in PHP-Session pro Reservierung (nicht tab-/mehrbenutzerfest, Lock-Hilfskonstrukte); jedes Feld = Server-Roundtrip; zwei fast identische Views (s_reser vs. reservations); Tab-Nummern fest im JS (`#tabs-10` = Rechnung) obwohl Reiter in DB konfigurierbar; Fehlermeldungen via `alert` (49 Stellen).

### F-UI-031 Schnellreservierung/Walk-in `m_quickres` (`controllers/m_quickres.php`)
Aufruf: Auswahl freier Zellen im Belegungsplan (F-UI-010), auch mehrere Zimmer, oder Kontext. Maske: Zimmer (`room`, Button `cmdrooms` → `a_rooms/view` Mehrfachzimmer mit Personenzahl je Zimmer), Gast (`guest`, Match1/Match2, Picker s_guest), Buchungsart (`regcode`), Pfadinfo, Gästeart, Nationalität, Verpflegung, Anreise (fix, mit Uhrzeit-Picker), Abreise (Datum + Uhrzeit), Nächte, Personen, Kinder 1–7, Geschlecht (nur Hostel; bei Hotel ausgeblendet), "Füllen" (`fill` = Zimmer exklusiv/Füllbetten), "Mischen" (`mix`), Zimmertyp (`rtype`, "*" = egal), Inklusivleistung/-preis, Memo, Benutzerfelder, Buttons **Erstellen** (`cmdcrea`: baut die Reservierung im Session-Objekt und öffnet den vollen `s_reser`-Dialog im Add-Modus zum Nacharbeiten), **Erstellen und Speichern** (`cmdcreasav`: vergibt Reg-Nr., schreibt Reservierung in einer Transaktion, schreibt Pickup, Meldung, schließt, aktualisiert Plan), Abbrechen, "Als Standard speichern" (`setdefault`: nicht implementiert, `alert`).
Jede Feldänderung postet an `m_quickres/quickReservation` bzw. `changeReserField` (Server validiert: Kapazität, Regcode, Pflichtfelder `performCustomChecks`, Meldungen `msgbox`).

## 7. Maskenkatalog – Kasse, Buchhaltung, Berichte, Wartung

| Maske | Zweck / Aufbau | Aktionen / Besonderheiten |
|---|---|---|
| **s_cash Kasse** (`index` = Einstiegsmaske Haus wählen + Kassenplatz sperren; `view` = Kassenbildschirm 2.310 Z.) | POS-Verkauf ohne Reservierung (Pseudo-Reservierung mit Ident = Kassen-Nr.): Kassentasten (Artikel-Kacheln `getCashButtons`, pro POS/Haus, Layout "free" per `cmdstyle`), Buchungsgrid (Menge, Datum, Zimmer, Auswahl, Artikel, Beschreibung, Preis, Rabatt, Betrag), Zahlarten 1–4, Rabatt, Fälligkeit, Dokumentnr., Rechnungsadresse (`jaddress`), Text, Reservierung zuordnen (`reserf`, `resers`, `i_reser` – Zimmerbuchung auf Zimmerrechnung), Nummernart `jauto`, Beleg-Typ `receipt` | Abrechnen (`cmdbill`), Drucken/Vorschau, Split Kopf, Schublade öffnen (`openCashDrawer`), Zwischenstand (`saveCurrentState`/`tableRevert`/`rollbackRevert`: "Tisch"/Zwischenablage), Kassenplatz-Sperre (`lockDefaultCashRegister`/`lockNewInstance` – zweite Instanz mit Rückfrage `msgbox02/021`), Storno über `m_void`, Barcode-Eingang, Positionsbuttons mit Größe/Position (`positionButton`/`sizeButton`) |
| **s_eod Tagesabschluss/Schichtbeginn** | Siehe Ablauf F-UI-044 | Felder: POS (`pos`), Kassentag (`jdayno`), POS-Dropdown (`posd`), Anfangsbestand (`cashbeg`), Differenz Start, Einnahmen/Ausgaben (`cashcredit/cashdebit`), Umsatz (`cashsales`), Soll (`cashcalc`), gezählt (`cashcount`), Plus/Minus, Text; Zählgrid (Stückelung); Buttons Zählung buchen (`cmdcash`), Neu zählen (`cmdrecash`), Zählung löschen (`cmddelcash`), Schicht/Tag buchen (`cmdcashd`), TSE-Backup, Kassentag-Nummer ändern |
| **s_move Ein-/Auszahlung Kasse/Tresor** | Geld zwischen POS und Tresor/POS | Felder Transaktion, Quell-/Ziel-POS, Menge, Betrag, Währung; "Zählen" (`cmdcount`), Buchen (`book`), Drucken |
| **s_count Kassenzählung/Schublade** | Zählen der Schublade außerhalb des Abschlusses | `lastCounting`, `totalSum`, `check`, Schublade öffnen, Zählung löschen/neu |
| **s_journal Transaktionen** | Suche/Anzeige aller Journalbuchungen (4 Reiter: Liste, Detail, Beleg, Signatur/Nachrichten) | Suche (`journalSearch`), Filter POS/Rechnungsnr./Betrag/Datum/Kassentag/Journal-Nr., Anzeigefelder TSE-Signatur (`signature`), Beleg Drucken/Vorschau, **Void/Storno Rechnung** (`voidInvoice`, `voidInvoiceMessages`) nur für Buchhaltungs-Journal, mit Prüfung gegen Cutoff-Datum (`gledger`) und Schichtende; kein DB-Transaktionsschutz laut Code-Kommentar |
| **s_acc Buchhaltung** | Manuelle Buchungen (Eingangsrechnungen, Lieferanten, Konten): Haus, POS, Belegdatum, Rechnungsnr., Betrag/Währung, Soll/Haben, Referenz, Reservierung, Lieferant, Projekt, Text, Zahlungsziel (`duedays`), Auto-Zahlung, MwSt-Aufteilung 1–7 (netto/brutto/Betrag), Buchungsmuster (`pattern`, `modPattern`, `deletePattern`), Offene-Posten-Abgleich (`getOpenAmount`, `atransact`, `refreshAtransact`), Konto-Aufteilung (`getAccountSplit`) | `book`, `logic` (Plausibilität), `validateReg`, `validateSuppli`, Seiten-Grids (`page3Grid`, `page4Grid`), Suche, Drucken |
| **a_accstock Reale Konten** | Kontostände (nur Anzeige + Schließen) | |
| **s_cc / s_gledger** | Kreditkarten-Transaktionen (Liste, Suchfelder `getSearchFields`) / Gästekonto-Lauf: Cutoff-Datum, "Guest Ledger Run" (`guestLedgerRun`), letzte Rechnungen stornieren (`voidLastInvoices`), Cutoff aktualisieren (`updateCutoffDate`), Bericht | Menü-Titel von s_gledger fälschlich "Credit Card Transactions" |
| **a_journal Buchungsjournal / a_jpos Kassenabschluss / a_reports Business Reports / a_stat Summary** | Berichtsmasken: Filter (Haus, Journal-Nr. von/bis, POS, Rechnungsnr., Rechnungs-/Leistungsdatum, Datumsart), Berichtsauswahl (Combo `jreport…`), Drucken/Vorschau; a_stat: Zeitraum (`stat_f/t/d`), Regcode-/Status-/Gästeart-Bereiche, 8–9 Kennzahlen-Checkboxen (`stat_10..45`), Excel-Export, Auswertung `guestStatistic` | Ausgabe immer über Stimulsoft-Report-Template + JSON-Dataset (siehe F-UI-050) |
| **a_dates Fixtermine kontrollieren** | Liste fälliger Termine (Anzahlung/Option/Storno) mit "Erinnern" (`cmdremind` → Dialog `reminder`: Neues Datum, Brief/Fax/E-Mail, Betreff, Mail/Drucken/Vorschau, Rückgängig `undoReminder`) | `saveReminder`, `updateRec`, wird nach Login automatisch geöffnet wenn User-Flag `autodates=X` |
| **a_reports/view+browse, a_builder, m_letter/browse, a_mails/browse** | Bearbeiten von Berichts-, Brief-, E-Mail-Vorlagen: Liste + Editor (Stimulsoft Designer bzw. CKEditor 4), Sprache wählbar, speichern/löschen/öffnen/aktualisieren | Berichtsbauer `a_builder` (4 Reiter: Feld, OLE-Name, Beschreibung, Kategorie, Sprache, Notizen, Bericht) |
| **r_guest Abfragen/Serienbriefe/Etiketten** | Abfragebauer (5 Reiter): Name/Beschreibung, Berichtstyp, Join, Sortierung, Dateiausgabe; Filter auf Haus, Anreise/Abreise-Zeiträume (mit Wochentags-/Monatsstufen), Nächte, PLZ, Notiz, Aufenthalte, letzter Aufenthalt, Erstanfrage, Geburtstag, Änderungs-/Anlegedatum, Reg-Nr. u. v. m., freie SQL-Bedingung (`sql`), Briefauswahl | Vorschau, Drucken, Excel/CSV-Export (`queryDataXlsExport/CsvExport`), Trefferzahl vorab (`getQueryDataCount`), Treffer-Dialog `r_guestres`; **freies SQL-Feld = Injection-Risiko prüfen** |
| **r_invoice Abrechnungsauszüge** | Sammelrechnungs-/Statement-Definition (2 Reiter): statno, Beschreibung, Rechnungskunde, Reservierungen nach Zeitraum hinzufügen (`igrid_addByGuest/addByReg`), Drucken | |
| **m_letter view/mail** | Brief zu Reservierung/Gast: Brief-Combo, Sprache, Fax, E-Mail, Betreff, Mail senden/Drucken/Vorschau; `mail.phtml` = E-Mail-Editor (4 Reiter, Von, An, Cc, Betreff, CKEditor, Anhänge) | Versand über `a_mails/emailData`, OAuth-Mail (Doku `mail-m365-oauth.md`) |
| **m_auto** | Dokumente/Dateien zur Reservierung (OLE-Altlast: Typ, Datum, Titel, Name, Pfad): hinzufügen/anzeigen/entfernen/drucken, Dateiupload | `visualizeFile`, `setAppType` |
| **m_mail** | Posteingang-/Mailansicht zur Reservierung (Antwort-Button) | |
| **m_part Teilnehmerliste** (1.260 Z.) | Meldeschein-/Teilnehmerdaten pro Gast: Zweck (`jpurpose`), Dokumenttyp/-nr./-ablauf, Name, Vorname, Geschlecht, Geburt/-ort, Anschrift, Nation, E-Mail, Kennzeichen, Kinder, Verwandtschaft, Zeiten, Einwilligung (`consent`), Pfadzuordnung | Import (`cmdimport`, Web-Import), Scan (`cmdscan`, `m_scandoc`), externe Meldesysteme (Buttons Ferat-EL, BM, MS, "openweb"), Export (`exportpart`); siehe `docs/participants.md` |
| **s_card Schlüsselkarten** | Kartenausgabe (3 Reiter: Raumliste mit Auswahl/Raum/Bett/ausgegeben/Abreise/User; Einstellungen; Zonenfreigaben `zone1-40`) | Aktionen: Karte lesen (`readCard`), Karte schreiben/ausgeben (`issueCard`, `loadCard`), alle markieren, offene Karten löschen, Zähler, Benutzerlog; Schnittstelle zum Schließsystem |
| **m_internet** | Abruf von Internetbuchungen (OTA/Webimport): OK startet Import (`m_internet/save`), Statusfenster mit Fortschritt/Fehlern; zusätzlich Preis-/Verfügbarkeits-Upload (`updatePrices`, `updateFloats`) und Cron (`cronInternetBookings`) | Konfiguration in `s_internet` |
| **m_room, a_rooms, m_rstatus, m_optimize, m_search** | Zimmerwahl-Dialoge (Raumliste mit Kategorien d12/d34/d56, Füllen, Gebäude/Etage/Flur, Modus), Optimierung, Suche | |
| **w_merge Kunden zusammenführen** | Quell-/Ziel-Gast wählen (Picker), Start | liest Gäste desselben Org über Häuser |
| **w_move Zimmer verschieben (Massen)** | Von-Zimmer, Nach-Zimmer, Zeitraum, feste auslassen, Bericht, Ausführen | Parameterübergabe `BEDS` als Bettenkey zweifelhaft (siehe `docs/dorm-bed-assignment.md` §4.6) |
| **w_update, w_import2, w_items, w_black, w_custom** | Massen-Update Reservierungen (Vergangenheit/Zukunft), Datenimport (Tabelle wählen, Datei laden, Daten ersetzen), Artikel-/Preis-, Blacklist-, Einstellungs-Import je Upload/Download | |
| **w_tse, w_tsecloud, w_fiscales, maintain/austria, fairmas** | Fiskalisierung: TSE Hardware (4 Reiter, ca. 40 Aktionen: Test, Setup, Login Admin, Zeit setzen, Export, Selbsttest, Kasse registrieren…), TSE-Cloud (Fiskaly: Organisation, API-Key, Client, Export, Admin-PIN), Spanien (TicketBAI/Verifactu-artig: Steuerpflichtiger, Signer, Serien-Export, Rechnungskorrektur), Österreich (AES-Schlüssel, Meldung), Fairmas-Export (Tage zurück/vor, Umsatzgruppen) | Gehört zu Fiskal-Bereich anderer Agenten; UI hier: je 1.300–2.600 Zeilen |
| **audit/viewLog, viewNew, viewField** | Audit-Trail: Kriterien, Tabelle, Benutzer, Transaktionstyp; Feld-Vorher/Nachher-Dialog (`getFieldData`) | Menü "Database Audit Trail" / "Audit Articles, Prices" |
| **maintain/logs, changelog, a_pmsr (RevControl), s_updates/m_update, c_genera/switchPrinter** | Logs ansehen/Truncate, Release-Notes (Pflege + "gelesen"), Revenue-Control-Anzeige (Pause/Start/alle/eigene/Export, Heartbeat), Updates, Druckerwahl | |
| **s_seminar Seminare** | Seminarstamm + Teilnehmer/Dozenten, Kapazität (min/max, frei, Warteliste), Online-Veröffentlichung, Kalkulation (`cmdcalcula`), Teilnehmer anlegen (`cmdaddpart`, `addSeminar`), Quoten (`cmdaddquot`), Dozenten (`cmdaddlect`), Import (`cmdimppart` mit Vorschau/Remap) | Teilnehmer = Reservierungen (Regcode-Umsetzung) |
