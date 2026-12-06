# 10 – Synthese der Altsystem-Analyse (Neubau Laravel 13 / Filament 5 / Livewire 4)

Quellen: verdichtete Bereichsanalysen (01–09, A–E), `07b-datenbank-zielmodell.md`, `ROADMAP.md`. Stand der Synthese: 2026-12-06. Funktionszahlen sind aus den IDs `F-XXX-NNN` der verdichteten Fassung gezählt (Suffix-Varianten wie `F-RES-080a` zählen einzeln); einzelne Bereichsdateien nennen leicht andere Summen (z. B. REP: 82 laut Quelle, 78 IDs verdichtet). Die Maskenkatalog-Tabellen (08 UI, Teil 5/7) sind nicht ID-nummeriert und daher unterzählt.

> **Nachtrag 06.12.2026 – Entscheidung D-R15 (Alex):** Keine Datenübernahme, keine Migration. Das Alt-PMS dient nur als Funktionsvorlage.
> Folgen für dieses Dokument: Frage 1 (Datenübernahme) ist beantwortet → leerer Start, Nummernkreise neu. Lücke L3 entfällt bis auf einen generischen Stammdaten-Import (Excel/CSV, ohne Altsystem-Bezug). `legacy_ident`-Mapping (Abschnitt 5) entfällt. Fragen 6 (Alt-Audit migrieren), 13 (Produktivwerte) und 30 (Card-on-file-Bestand) entfallen bzw. werden aus dem Quellcode beantwortet; Konfigurationswerte nur bei Bedarf gezielt bei Alex anfragen.

## 1. Kurzfazit

1. Das Altsystem (PHP 7.0, ca. 300 Migrationen, ~1.360 Testdateien) ist ein datengetriebenes Hotel-/Hostel-/Jugendherbergs-PMS mit Kasse, Fiskalisierung (8 Länder), Zahlungsprovidern, Channel-/Web-Schnittstellen und kundenspezifischem Code (YHA, SOK, A&O, LHA, AO, SJH, DJH).
2. Gezählte Funktionen gesamt: **735** IDs. Je Bereich: RES (Reservierung/Belegung/Zimmer) 82, GST (Gäste/Korrespondenz/Seminare) 65, MD (Stammdaten/Parameter) 40, REP (Reports/Exporte) 78, INT (Schnittstellen/Jobs) 95, DB (DB-Mechaniken) 16, UI (Oberfläche) 17 (unterzählt), ARC (Architektur/Rechte/Audit) 55, BIL (Abrechnung gesamt) 287 – davon Buchhaltung 87, Rechnung/Folio 58, Kasse 39, Zahlung/Gutschein/Karten 49, Fiskal 54.
3. Rund 40 % der Funktionen (Fiskal-Länder, Kartenprovider, Kassen-Integrationen, Kundenexporte, Seminare, Kiosk, Kontingente) sind für den MVP **nicht** nötig; der MVP-Kern liegt in RES, GST (Stamm/Teilnehmer), MD, Teilen von BIL (Rechnung/Folio/Zahlung) und ARC (Rechte, Audit).
4. Größtes Risiko 1: **Fachlogik in positionscodierten Strings** (`c_code.CONTROL`, `RUSERxx`, `ANUMBER`) – ohne Auswertung der Produktivwerte (Alex) ist das Zielmodell geraten.
5. Größtes Risiko 2: **GoBD/Nummernkreise** – Alt-System mit Lücken, Doppelvergabe, veränderbaren Belegen; im Neubau Phase 3/10 mit hartem Test- und Protokollkonzept zu lösen (Entscheidung „Lücken“ steht aus, `NUM-03`).
6. Größtes Risiko 3: **Roadmap ohne Platz** für Korrespondenz/Mailvorlagen, Gäste-Merge, Altdatenimport, Landesstatistik/Meldewesen, Journal/Periodenabschluss und Kasse – 14 Lücken (Abschnitt 3.2).
7. Risiko 4: **Betriebsmittel** (Pi/arm64, ~2 GB): PDF-Rendering (Stimulsoft entfällt, Chromium unklar), OR-Tools-Solver, Audit-Volumen.
8. Risiko 5: **Altlasten an Secrets** (Schlüssel im Quelltext/Repo, Klartext in `c_code`) – nichts übernehmen, Rotation klären (Frage 6.A9).
9. Das DB-Zielmodell 07b deckt ca. 80 % ab; Lücken vor allem in Korrespondenz, Zahlungs-Domäne, Journal/Perioden, Kasse, Fiskal, Zimmerzuteilungs-Regeln (Abschnitt 5).
10. Über 20 Funktionsgruppen sind bereichsübergreifend doppelt analysiert (Abschnitt 2, „Dupl.“) – bei der Planung je eine Quelle führen (Vorschlag in Spalte „Führend“).

## 2. Funktionskatalog kompakt

Legende Priorität: **MVP** = Milestone v1 (Phase 1–11), **später** = v2+ bzw. nach Bedarf, **weglassen** = nicht übernehmen. Phase = Ziel-Roadmap-Phase (V2 = Milestone v2+, „neu“ = Vorschlag neue Phase, siehe 3.3). Dupl. = Duplikat über Bereiche.

### 2.1 RES – Reservierungen, Belegung, Kalender, Zimmer (82)
| IDs | Funktionsgruppe | Zweck | Prio | Phase | Dupl. |
|---|---|---|---|---|---|
| RES-001..006, 025, 132 | Reservierung CRUD, Locking, Rückfragen | anlegen/ändern/stornieren, Konflikterkennung; Löschen -> Storno | MVP | 5 | Locks -> ARC-043 |
| RES-007, 008, 066, 072 | Pfade (Stays) und Gästezahl je Kategorie | Teilaufenthalte/Zimmerwechsel, Pax je Gästekategorie | MVP | 5 | – |
| RES-009 | Freiplätze (Freeleaders) | je N Gäste Freiplatz, heute per eval | MVP (als Regel) | 5/4 | – |
| RES-010, 017 | Reservierungstyp/Status, Gästecode-Vorbelegung | Statusmodell Anfrage/Option/Fest/Storno/Warteliste | MVP | 5 | MD-021 |
| RES-011, 012, 013, 018 | Fristen, Fristenliste/Mahnung, Garantie/Anzahlung | Option-Verfall, Anzahlungstermine, Mahnstufen | später (Option-Verfall MVP) | 5 / 10 / V2 | BIL-143 |
| RES-014 | Anfragen/Katalogversand | Marketing-Anfrage | weglassen | – | – |
| RES-015, 031..034, 036 | Belegungsplan, Schnellreservierung, An-/Abreise-/Inhouse-Listen, Verfügbarkeit je Typ | Kernkalender | MVP | 8 | REP-041, UI-010/011 |
| RES-030, 039 (Jahr/Typen/Preise), 038 | Jahresübersicht, Preis-/Typen-Tabs, Aktivitäts-Tab | Verfügbarkeitssicht | später | 8 / V2 | – |
| RES-016 | Blacklist-Warnung | Warnung bei Reservierung | MVP | 5 | GST-030..032, INT-109 |
| RES-019, 037 | Verpflegung am Pfad / Verpflegungsübersicht | Mahlzeiten je Tag | MVP | 7 | REP-039, INT-045 |
| RES-020, 021, 022, 023, 024 | Inklusivleistungen, Protokoll, Gästestatistik, Firmenkopie, Zeitslots | Pakete (Phase 4), Historie = Audit | Pakete MVP, Rest weglassen | 4 / 1 | – |
| RES-035, 052 | Konferenzräume | Tagungsräume/Sitzordnung | später | V2 | – |
| RES-040, 041, 055, 056 | Zimmerstatus/Hausstatus, Memo, Gültigkeitssperre | HK-Status, Sperren | MVP | 3 / 11 | UI-012, INT-046 |
| RES-050, 051, 053, 054, 057 | Zimmer, Zimmertypen, Schließzeiten, Sondertage, Einheiten-Bündel | Inventar | MVP (Bündel später) | 3 | MD-023, MD-025 |
| RES-060, 061, 062, 063 | Zimmergitter, Füllbetten, Bettnummern, Verschieben | Bettzuweisung (Dorm) | MVP | 5 | – |
| RES-064, 065, 097, 098, 099 | Auto-Zimmerverteilung, Geschlechtertrennung, Vorlagen/Kompatibilität | Gruppenverteilung | MVP | 6 | INT-125 |
| RES-070, 071 | Verfügbarkeit, Tagesbelegung `unit_nights` | Überbuchungsschutz | MVP | 5 | – |
| RES-080a..082c | Kontingente/Allotments | Partnerkapazität | später | V2 | – |
| RES-090..096, 100, 101 | OR-Tools-Optimierer, Reparatur, nächtlicher Lauf | Solver | später (PHP-Heuristik MVP in Phase 6) | 6 / V2 | INT-125 |
| RES-110..119 | Kiosk (Roommatik) | Self-Check-in-API | später | V2 | INT-034 |
| RES-120 | Programm-Events je Pfad | Ausflüge | weglassen/V2 | V2 | GST-110..112, MD-027 |
| RES-067, 082b, 130, 131 | `ST_REORG`, toter Optimierer, resy-Migration, `s_move` | Altlast | weglassen | – | – |

### 2.2 GST – Gäste, Teilnehmer, Korrespondenz, Seminare (65)
| IDs | Funktionsgruppe | Zweck | Prio | Phase | Dupl. |
|---|---|---|---|---|---|
| GST-001..006, 011, 013 | Gästestamm, Nummernvergabe, Suche, Picker | Gast CRUD + Suche | MVP | 5 | – |
| GST-007 | Anrede-Generator | Briefanrede | MVP (klein) | 5 | – |
| GST-008, 009, 010 | Kontakte, Aufenthaltshistorie, Gastraten | Ansprechpartner, Stats, Kundenpreise | MVP / MVP / später | 5 / 5 / 4 | – |
| GST-012, 030..032 | Blacklist (Pflege, Prüfung, Austausch) | Warnung/Sperre | MVP | 5 | RES-016, INT-109 |
| GST-020..025, 090 | Merge/Dubletten (einzeln, bulk, Cron) | Gästebereinigung | MVP (manuell), Rest später | 5 (Lücke L2) | INT-123/124 |
| GST-040..043 | Häuserstamm, Hausliste, Hausauswahl, Kundenportal-Zugänge | Häuser | MVP (Häuser), Portal weglassen | 1 | MD-031/032 |
| GST-050..052, 057 | Teilnehmer/Meldeschein-Erfassung | Rooming-/Meldeschein-Daten | MVP | 5 / 9 | INT-103 |
| GST-053 | Teilnehmerlisten-Import/Export Excel | Rooming-List | MVP | 5 / 6 | – |
| GST-054, 055 | Web-Check-in-Import, Ausweisscanner | externe Dienste | später | V2 | INT-030..033 |
| GST-056 | Meldeschein-Exporte (AVS, Bayerwald, Feratel …) | Behördenmeldung | später/Bedarf | V2 | REP-063/064, INT-131/132 |
| GST-060 | Gäste-Selektion r_guest | Serienbrief-Abfragen | später (Filament-Filter) | 11 | – |
| GST-070..079 | Briefe, Vorlagen, Mailversand, IMAP, Textbausteine | Korrespondenz | MVP-Kern (Vorlagen+Versand), IMAP später | 5/10 (Lücke L1) | INT-173, ARC-069 |
| GST-080 | Interne Nachrichten | Benutzer-Nachrichten | weglassen | – | – |
| GST-085 | Schnellsuche | Reservierungssuche | MVP | 5 | UI-014 |
| GST-086 | Fundsachen | Lost & Found | später | 11 | – |
| GST-087, 088, 094 | Telefonanlagen-Daemon, Dokumentenimport, CRM/PMS2-Sync | Altlast/Prototyp | weglassen | – | INT-121 |
| GST-091..093 | Anonymisierung/Löschfristen | DSGVO | MVP | 11 | INT-127/128/129a, DB-010 |
| GST-100..105 | Seminare | Bildungshaus-Betrieb | weglassen/V2 | V2 | – |
| GST-110..112, 115 | Programme/Attraktionen/Pakete | Zusatzprogramme | später | V2 | RES-120, MD-027 |

### 2.3 MD – Stammdaten und Konfiguration (40)
| IDs | Funktionsgruppe | Zweck | Prio | Phase | Dupl. |
|---|---|---|---|---|---|
| MD-001..005 | Generische Codepflege, `c_check`, `c_label`, Code-Auflösung | Formular-Engine | weglassen (Enums/Lang/Filament) | alle | DB-007, ARC-009/063/064 |
| MD-006 | Nummernkreise | atomare Vergabe, Präfix, Reset | MVP | 3 (NUM-01) | DB-003/004, ARC-062, BIL-058/108/155 |
| MD-007, 008, 036, 037 | Einstellungen, Pool, hotels.ini, Parameter in `c_code` | Settings | MVP (typisierte Settings) | 1 / 3 | DB-002/008, ARC-060/061 |
| MD-009, 034, 035 | Benutzer, Menürechte, Rechte-Modell | Rollen/Permissions | MVP | 1 / 11 | ARC-030..034 |
| MD-010..012 | Artikelstamm, Pauschalen, Folge-Artikel | Artikelmodell | MVP | 3 / 4 | – |
| MD-013, 014, 016, 017, 018 | Preisgrid, Perioden/Saisons, Paketpreis, Preisermittlung, Ratenpläne | Preislogik | MVP | 4 | – |
| MD-015 | Preisformeln/Yield (eval) | dynamische Preise | später (sichere Expression) | V2 | INT-130 |
| MD-019 | Steuersätze mit Gültig-ab | `tax_rates` | MVP | 3 | BIL-061/137 |
| MD-020 | Garantien | Zahlungsgarantie/Tarifbindung | später | V2 | – |
| MD-021, 022, 023 | Gästetypen/-kategorien, Verpflegungsstamm, Zimmerkategorien | Stammdaten | MVP | 3 / 7 | RES-051 |
| MD-024 | Kasse/POS-Stamm | Kassen | später | neu (Kasse) | BIL-200ff |
| MD-025, 026, 027 | Einheiten, Lieferanten, Aktivitäten | Web-Gruppen/Einkauf/Programm | weglassen/V2 | V2 | RES-057 |
| MD-028, 029, 030 | Update Items/Settings, `c_autocode` | Rollout-Werkzeuge, OLE | weglassen (Seeder/API) | – | ARC-066 |
| MD-031, 032 | Haus/Firma, Hausauswahl | Haus-Stamm | MVP | 1 | GST-040/042 |
| MD-033, 038, 039, 040 | Passwort, Zeit/Währung, Locks, Kleinfunktionen | – | MVP (Passwort, Zeitzone), Rest weglassen | 1 | ARC-043 |

### 2.4 REP – Reports, Statistik, Exporte (78)
| IDs | Funktionsgruppe | Zweck | Prio | Phase | Dupl. |
|---|---|---|---|---|---|
| REP-001..007, 012 | Report-Engine, Designer, Builder (Stimulsoft, eval) | Berichtsrahmen | weglassen (Report-Klassen) | 11 | – |
| REP-008, 011, 042 | PDF-Rendering, Druck, Export-Dialog | PDF/Druck | MVP (DomPDF/Browsershot) | 10 | BIL-081/149 |
| REP-009 | Mail-Reports (Cron, eval) | Berichtsversand | später | V2 | – |
| REP-010 | Rechnungsarchiv | PDF-Archiv | MVP (unveränderlich) | 10 | BIL-150 |
| REP-013..014, 016, 020, 035, 037, 038 | Dashboard, Belegungs-/Übernachtungs-/Gästestatistik | Kennzahlen | MVP (Basis), Rest später | 11 | – |
| REP-015, 018, 019 | Offene Posten, Debitoren, Vorauszahlungen | Forderungsreports | MVP (OP), Rest später | 10 / 11 | BIL-016 |
| REP-017, 021..024, 028..030 | Umsatz, Journalreports, Z-/Abschlussliste, Hauptbuch | Buchhaltungsreports | später (Umsatz MVP) | 11 / neu | BIL-042ff |
| REP-027, 031..034 | Fiskal-/Prüferexporte, Rechnung, Druck-Listen, Kalenderdrucke | – | Rechnung MVP, Fiskal später | 10 / V2 | BIL-436..439 |
| REP-039, 040, 080 | Küchenliste, Housekeeping-Liste, Küchen-API | Tageslisten | MVP | 7 / 11 | RES-037/039, INT-045/046 |
| REP-045, 051..073 | Fairmas, DWH, Customer Alliance, StayOK, CRM, NTAK, Orsys, TAC, Heizung, Wechselkurse, AVS/Feratel/Fiche … | Kundenexporte | später (nur bei Bedarf) | V2 | INT-120ff |
| REP-046, 047 | Audit-Viewer, Changelog | Protokoll | MVP | 1 | ARC-040/041, DB-006 |
| REP-048, 049, 050, 065, 082 | PMSR-Log, Vollständigkeits-Alarm, Zertifikat-Hinweis, Script-Monitoring | Betrieb | später (Health/Monitoring) | V2 | INT-142 |
| REP-074..076, 060 | DATEV/SAP/Infoma/Helios-Export, DATEV-Reimport | Buchhaltungsexport | später (DATEV zuerst) | V2 | BIL-068..079, INT-053/151 |
| REP-081 | Tagesabschluss-Listen (`s_eod`) | Z-Bericht-Liste | später | neu (Kasse) | BIL-228 |

### 2.5 INT – Schnittstellen, APIs, Jobs (95)
| IDs | Funktionsgruppe | Zweck | Prio | Phase | Dupl. |
|---|---|---|---|---|---|
| INT-001..003, 019, 064 | API-Dispatcher, Health, Raw-API, Heartbeat | Alt-API ohne Auth | weglassen (neu: Sanctum) | 2 | ARC-051 |
| INT-010..018 | Reservierung lesen/schreiben (PMSS, YHA, CRSdirect, assdserver) | Partner-API | später | V2 | – |
| INT-013 | Verfügbarkeits-API | `rq_getavailability` | MVP (REST) | 2/5 | – |
| INT-030..034 | Web-Check-in (WCI), Schlüsselkarten, WCI-Direct, Kiosk | Self-Service | später | V2 | RES-110, GST-054 |
| INT-040..044, 047 | POS-Anbindungen (Gastrofix, Vectron, Gastronovi, FIAS, Food-Notify) | Zimmerbelastung | später | V2 | BIL-350..352 |
| INT-045, 046 | Frühstück/Housekeeping-API | Tablet-Apps | MVP (via REST) | 7 / 11 | RES-040 |
| INT-050..055, 060 | BI/Stat/xView/Gäste-API, CRM | Berichts-APIs | später | V2 | REP-051.. |
| INT-053, 151 | DATEV-Online/Reimport | Buchhaltung | später | V2 | BIL-078/079 |
| INT-054 | Bestätigung/Rechnung per Mail | Mailversand | MVP | 5 / 10 | GST-073 |
| INT-061 | DSGVO-Tool Kertos | Auskunft/Löschung | ersetzen (Action) | 11 | GST-091 |
| INT-062 | SSO Azure/ADFS | Login | später | V2 | ARC-022/023 |
| INT-063 | TAC (HTNG) | Partner | weglassen | – | REP-071 |
| INT-100..110 | Internet-Schnittstelle (Download/Upload, Preise, Quoten, HK, WCI-Daten) | Channel-/Booking-Engine | später | V2 | – |
| INT-120..152 | Cron-Jobs (Journal-Check, Merge, Anonymisierung, Exporte, Monitoring, Wechselkurse) | Jobs | Anonymisierung/Merge MVP, Rest nach Bedarf | 11 / V2 | GST-090..093, REP-051.. |
| INT-125 | Nächtlicher Zimmer-Optimierer | Solver-Lauf | später | V2 | RES-100 |
| INT-130 | Yield-Preisimport | Preisquelle | später | V2 | MD-015 |
| INT-160..163 | Excel-Stammdatenimport, Rollout, Migration, Kunden-Einmalimporte | Import | Stammdaten-Import MVP, Rest weglassen | neu (Import) | MD-028/029 |
| INT-170..175 | Karten, Fiskal, E-Rechnung, Mail, Druck, Hilfen | Querschnitt | siehe BIL | V2 | BIL-3xx/4xx |
| INT-180 | Bestehender MCP-Server (Playwright, 162 Z.) | UI-Automation | weglassen (neuer MCP Phase 2) | 2 | – |

### 2.6 DB, UI, ARC – Mechaniken, Oberfläche, Querschnitt (88)
| IDs | Funktionsgruppe | Zweck | Prio | Phase | Dupl. |
|---|---|---|---|---|---|
| DB-001, 002, 011, 012 | ORG/FIRM, Pool, Umbenennung, Datumstabelle | Mandantenmodell | weglassen (Haus-DB) | 1 | ARC-035/036 |
| DB-003, 004, 005 | Nummernkreise, Zähler, Locks | Zähler | MVP (neu gebaut) | 3 | MD-006 |
| DB-006, 015, 016 | Audit-Trigger, Reservierungslog, Aufbewahrung | Protokoll | MVP (Trait Auditable) | 1 | ARC-040, REP-046 |
| DB-007, 013 | Labels/Sprachen in DB | i18n | weglassen (Lang-Dateien) | 1 | MD-005, ARC-011 |
| DB-008, 009 | Settings, Währungsumrechnung | Settings / Kurse | MVP / später | 1 / V2 | BIL-036 |
| DB-010 | Pseudonymisierung | DSGVO | MVP (Action) | 11 | GST-091 |
| DB-014 | Test-DB-Aufbau | Tests | MVP (Pest/Factories) | 1 | ARC-090 |
| UI-001..007 | Login, Rahmen, Fenstersystem, Heartbeat, Buttons, Shortcuts, Menürechte | Shell | weglassen (Filament) | 1 | ARC-020 |
| UI-010..014 | Kalender, An-/Abreise, Zimmerstatus, Startseite, Schnellsuche | Kernmasken | MVP | 8 / 11 | RES-030ff |
| UI-020, 030, 031 | Listenmaske, Reservierungsdialog, Walk-in | CRUD-Muster | MVP (Filament) | 3 / 5 | RES-015 |
| Maskenkatalog | s_cash, s_eod, s_acc, s_card, s_seminar, a_reports, w_* | Kasse/Buchhaltung/Wartung | später bzw. weglassen | V2 | BIL, REP |
| ARC-001..015, 080..084 | Framework, Routing, Cache, Migrationen, Deploy, Build | Technik | weglassen (Laravel) | 1 | – |
| ARC-020..025 | Login, Passwortregeln, SSO, Sessions, technische Logins | Auth | MVP (Passwort, Rate-Limit), SSO später | 1 / V2 | UI-001, MD-009 |
| ARC-030..036 | SECLEVEL, Menüsichtbarkeit, RIGHTS, Flags, Hauswahl, Shared-DB | Rechte | MVP (Rollen) / Matrix | 1 / 11 | MD-035 |
| ARC-040..043 | Audit-Trigger, Viewer, Login-Protokoll, Locks | Protokoll | MVP / Locks weglassen (optimistic) | 1 | DB-006 |
| ARC-050, 051 | Cron-Mechanismus, REST-API v1 | Jobs/API | MVP (Scheduler, Sanctum) | 1 / 2 | INT-001 |
| ARC-060..070 | Settings/Pools/Codes/Mehrhaus-Kopie/Verteilung/Wartung/Krypto/Mail/HTTP | Querschnitt | Mehrhaus-Kopie später (Haus klonen), Rest weglassen | 3 / V2 | MD-028 |
| ARC-090..093 | Teststruktur, Infrastruktur, Test-Doku, Regeln als Fachwissen | Tests | MVP (Testfälle aus `open-findings.md` übernehmen) | 1 ff. | DB-014 |

### 2.7 BIL – Abrechnung (287)
| IDs | Funktionsgruppe | Zweck | Prio | Phase | Dupl. |
|---|---|---|---|---|---|
| BIL-001..031, 033 | Manuelle Buchungsmaske (Konten, Split, Vorlagen, OP) | freies Buchen | später (kleiner Kern MVP: Zahlung/Anzahlung) | 10 / neu | – |
| BIL-032, 060, 061 | Kontenplan, Konto-/Buchungsart-Loader, MwSt zeitabhängig | `accounts`, `tax_rates` | MVP | 3 / 10 (ACC-02) | MD-019, BIL-137 |
| BIL-034, 035, 042..047 | Saldoübersicht, Journalabschluss, Monatsabschluss, Saldovortrag | Periodenlogik | später | neu (Buchhaltung) | REP-021ff |
| BIL-036 | Währungsumrechnung | Kurse | später (EUR-only MVP) | V2 | DB-009 |
| BIL-037..041, 051..054 | Journal-Liste/Suche, Storno, Gästekonto-Lauf, Cutoff | Journal/Storno | Storno MVP, Rest später | 10 / neu | – |
| BIL-048..050, 200..235, 240..251 | Schichtende, Kasse, Zählung, Z-Bericht, Schublade, Einlage/Entnahme | Bar-Kasse | später | neu (Kasse) | MD-024 |
| BIL-055..059 | Neue Buchungsbibliothek (Zahlung, JournalWriter, Nummern) | Referenzlogik | MVP (als Tests/Vorbild) | 10 | MD-006 |
| BIL-062..067 | Positionsgrid | Folio-Positionen | MVP | 9 / 10 | – |
| BIL-068..079 | DATEV-Export, API, Reimport | Buchhaltungsexport | später | V2 | REP-074, INT-053 |
| BIL-080..085, 152..154 | E-Rechnung (CII, ZUGFeRD, UBL, Billit, KSeF) | E-Invoice | später | V2 | INT-172 |
| BIL-086, 087 | m_auto-Hinweis, Testskripte | – | weglassen | – | – |
| BIL-100..123, 134..145 | Abrechnungsfluss, Storno, Split, Summen, Auto-Billing, Prepayment | Rechnungskern | MVP | 9 / 10 | – |
| BIL-124, 300..326 | Kartenzahlung, Datatrans/Stripe, Token, Paylink | Online-Zahlung | später (Payment v2) | V2 | INT-170 |
| BIL-125, 330..335 | Gutscheine (e-guma) | Wertgutscheine | später | V2 | – |
| BIL-136 | City-Tax-/Net-Tax-Zuschläge | City-Tax | MVP | 4 / 9 | MD-019 |
| BIL-126..133, 400..496 | Fiskal (DE-TSE, AT, IT, PL, HU, CZ, ES, BE, DSFinV-K) | Kassenfiskal | später (DE zuerst) | V2 | REP-027, INT-171 |
| BIL-140 | Sammelrechnung (Statements) | Sammelabrechnung | MVP (Gruppen) | 10 | – |
| BIL-146, 147 | Gästekonto-Lauf | Periodenabgrenzung | später | neu | BIL-051 |
| BIL-148, 350..352 | Externer Kassenverkauf, Gastro-POS | POS-Ingestion | später | V2 | INT-040..043 |
| BIL-149..151, 155..158 | Rechnungsdruck, Archiv, Mail, Journalnummern, Alarme | Dokumente | MVP | 10 | REP-008/010 |
| BIL-360..364 | Schlüsselkarten (`s_card`) | Türschloss | später | V2 | INT-031 |

## 3. Roadmap-Abgleich

### 3.1 Zuordnung Altfunktionen zu Phasen
| Phase | Gehören hinein (Auswahl, siehe Abschnitt 2) |
|---|---|
| 1 Fundament | ARC-020..025/030..036/040..043/050, MD-009/031/033, DB-006/014, REP-046/047, GST-040/042, Passwort-/Rate-Limit-Regeln, Audit nicht abschaltbar, Zeitzone (ARC-012), Secrets-Regel (ARC-068) |
| 2 API & MCP | INT-001ff (neu), ARC-051, INT-013, INT-180 (ersetzt), Webhook-HMAC, technische Akteure statt `*PMSI` |
| 3 Stammdaten | RES-050..057, MD-006/019/021..023, MD-010 (Basis), DB-003, Sondertage/Schließzeiten, Haus-Settings |
| 4 Preise | MD-011..014/016..018, BIL-136, GST-010, RES-009/020, Rundung/Währung |
| 5 Reservierung/Gäste | RES-001..013/016..018/060..063/070..072, GST-001..013/020..025/030..032/050..053/070..079/085 |
| 6 Gruppen-Belegung | RES-064/065/097..099 (Regeln, Wünsche), RES-009 Freiplätze, GST-053 |
| 7 Verpflegung | RES-019/037, MD-022, GST-050 Diät, REP-039, INT-045 |
| 8 Kalender | RES-030..036, UI-010/011, REP-041 |
| 9 Front Office | GST-050..057 (Meldeschein), RES-040, BIL-062..067/134/136, Check-in/-out, Fundsachen-Erfassung (GST-086) |
| 10 Abrechnung | BIL-032/055..061/100..123/137..145/149..151/155, BIL-040/041 (Storno), REP-008/010/015, Rechnungsmails (INT-054) |
| 11 HK/Reports/Rechte | RES-040, REP-013..021/038..040, GST-060/086/091..093, DB-010, INT-061 (ersetzt), MD-035 |
| V2+ | Kontingente, Stornoregeln/Garantie, MinLOS, E-Rechnung, DATEV, Channel/Buchungsmaschine, Payment (BIL-3xx), TSE/Fiskal (BIL-4xx), Kiosk/WCI, SSO, Kundenexporte |

### 3.2 Altfunktionen ohne Roadmap-Entsprechung – Lücken (Nummerierung L1..L14)
| # | Lücke (Quelle) | Vorschlag |
|---|---|---|
| L1 | Korrespondenz: Brief-/Mailvorlagen, Platzhalter-Resolver, Mail-Log, Versand M365/SMTP (GST-070..079, INT-173, ARC-069) | **Bestehende Phase 5 erweitern** (Vorlagenmodul + Mail-Log; Phase 2/5-Bestätigungsmail nutzt es), Rechnungsmails Phase 10 |
| L2 | Gäste-Merge/Dubletten, Merge-Audit (GST-020..025) | Phase 5 erweitern (manueller Merge + Audit); automatische Cron-Merges weglassen |
| L3 | Altdaten-/Stammdatenimport (INT-160..163, DB-Frage 1) | **Neue Phase** „Import/Migration“ (nach Phase 3 für Stammdaten, nach 10 für Historie, nur falls Migration gewollt) |
| L4 | Fristen/Mahnwesen/Anzahlungserinnerung (RES-011/012, BIL-143) | Phase 10 erweitern (Fristenliste + Mahnstufen), Stornostaffel V2 |
| L5 | Journal, Perioden-/Monatsabschluss, Gästekonto-Cutoff, Kontenplan-Nutzung (BIL-034..054, 146/147) | Neue Phase „Buchhaltung/Journal“ (v2) – im MVP nur Rechnungen/Zahlungen/ACC-01/02 |
| L6 | Bar-Kasse/POS, Schicht, Zählung, Z-Bericht (BIL-200..251, MD-024) | Neue Phase „Kasse“ (v2), **nur falls Alex Bedarf bestätigt**; „Zimmer-Buchung per Kasse“ als Folio-Posting in Phase 9 abbilden |
| L7 | Fiskal/TSE (BIL-126..133, 400..496) | Bewusst v2 (Roadmap nennt TSE); `FiscalProvider`-Interface schon in Phase 10 vorsehen |
| L8 | Zahlungsprovider, Card-on-file, Paylink, Gutscheine (BIL-124, 300..335) | Bewusst v2 (Payment); Datenmodell `payments` in Phase 10 muss Provider-Referenzen zulassen |
| L9 | Meldewesen/Landesstatistik (GST-056, REP-063/064/057/058, Frage REP-2) | Phase 9 (Meldeschein) bleibt; **Behördenexporte/Landesamt-Statistik als neue Phase v2**, Länder per Alex klären |
| L10 | Web-Check-in, Online-Buchung, Channel-Anbindung, Kiosk (INT-030..034, 100..110, RES-110ff) | Bewusst v2 (Buchungsmaschine/Channel); Phase-2-API so schneiden, dass sie darauf aufsetzt |
| L11 | Kundenexporte/Integrationen (REP-051..073, INT-134..149) | V2 „Integrationen nach Bedarf“ (`integration_runs`, Job-Interface) |
| L12 | Housekeeping-Zusatz: Fundsachen, Problemmeldungen, Statusfarb-Regeln, Mobile-HK-API (GST-086, INT-046/107, REP-040) | Phase 11 erweitern |
| L13 | Schlüsselkarten/Türschloss (BIL-360..364, INT-031) | V2, eigene Integration |
| L14 | Optimistische Sperren/Konfliktmeldung statt `c_lock` (ARC-043, RES-006) | Querschnitt ab Phase 3 als Success Criterion ergänzen |

Zusätzlich bewusst weggelassen (keine Lücke): Seminare/Programme/Events, Konferenzräume (V2), interne Nachrichten, Telefonanlagen-Daemon, CRM-/PMS2-Sync, Lieferanten, Google Print, Formular-Engine.

### 3.3 Roadmap-Inhalte ohne Entsprechung im Altsystem (neu gedacht)
- Sanctum-Tokens, REST `/api/v1`, OpenAPI, Rate-Limit, MCP-Server (Phase 2): Alt-API ohne Auth, MCP nur Playwright-Automation.
- 2FA optional, Hausumschalter per Pivot, Audit-Prune, Pest/`pms_test`-Guard (Phase 1).
- Night Audit mit No-Show-Markierung (Phase 9): im Altsystem **nicht vorhanden** (BIL-C Frage 3), Übernachtungen werden anders gebucht – fachliche Definition mit Alex nötig.
- Angebote mit Endpreisen inkl. City-Tax (Phase 9): Alt nur Katalog-/Anfragen (RES-014) und Preisermittlung ohne Angebotsobjekt.
- DSGVO-Export und verschlüsselte Ausweisnummern (Phase 11): Alt nur Kertos-Tool/Anonymisierungs-Crons.
- Debitorennummer je Gast per Nummernkreis (Phase 5): Alt hat Gästenummer + Debitorenkonto, keine eigene Debitorennummer.
- Rooming-List-CSV (Phase 5): Alt Excel/XLSX-Import; CSV mit Vorschau/Validierung ist neu.
- Atomare Nummernvergabe mit Parallel-Test, Haus-DB je Haus, Gästepool `per_house`/`shared`, Optimistic Locking: Alt andere/fehlerhafte Mechanik.

## 4. Querschnitts-Schwächen des Altsystems (Top 15) und Gegenmaßnahmen im Neubau

| # | Schwäche (Bereiche) | Neubau |
|---|---|---|
| 1 | **`eval()`/PHP-Code in Datenfeldern** (`a_reports.CODE`, `c_check.VFUNCTION`, `PFUNCTION`, `regcodef`, DSFinV-K-VAT, `OLECODE`); `SaferEval` nur Blacklist (RES, GST, MD, REP, ARC, BIL) | Verbot per Review-Regel/Larastan; Formeln als deklarative Regeln/Strategie-Klassen; Report = Klassen im Repo |
| 2 | **SQL-Injection endemisch** (String-Konkatenation, `sField`, `org/firm` aus Request) (alle Bereiche) | Eloquent/Query Builder mit Bindings; Pest-Test „kein Raw-SQL mit Request-Daten“; Larastan |
| 3 | **Secrets im Quelltext/Repo/`c_code`** (fiskaly-Master-Key, Cryptor-AES-Key, Stripe/Datatrans/Adyen, DATEV-Token, API-Keys, Logins in Doku) (ARC, BIL, GST, REP) | Secrets nur `.env`/`encrypted`-Cast; Log-Redaction; Rotation der Alt-Secrets bestätigen (Frage 6.A9); nichts übernehmen |
| 4 | **Mandantentrennung nur per Konvention** (`org/firm` aus GET/POST, Cookie-DB-Switch, `copyPropertiesBetweenHotels` für alle) (ARC, DB) | eigene DB je Haus, `SetCurrentHouse` + `house_user`; Test „fremde House-Id -> 403“; kein Cookie-Switch |
| 5 | **Rechte lückenhaft** (Controller ohne Menüeintrag offen, Substring-Check `1` in `10`, `U_*`-Flags, Level-20 ändert Admin) (ARC, MD) | Default deny, Policies je Aktion, Rechte-Matrix (Phase 11); Test „jede Route hat Policy“ |
| 6 | **Cron/API ohne Auth** (`cronLogin()` immer true, `*PMSI` ohne Passwort, Gastrofix-Key leer) (ARC, INT) | Scheduler/Queue statt HTTP-Cron; API nur mit Sanctum-Token; technische Akteure mit Minimalrechten; Webhooks HMAC |
| 7 | **Keine GoBD-Unveränderbarkeit**: Journalzeilen/Rechnungen änderbar, Storno verändert Original, hartes Löschen von Reservierungen inkl. Journal (BIL, RES, DB) | Rechnungen/Zahlungen append-only (Policy + DB), Storno = Gegenrechnung, Reservierung nie löschen sondern stornieren/archivieren, `finalized_at` |
| 8 | **Nummernkreise unsicher** (read-modify-write, Nr. 1 nach gelöschter Zeile, Zähler nach Rollback committed, Tageszähler-Überlauf) (MD, DB, BIL) | zentrale `number_sequences` mit Row-Lock, Lückenprotokoll, Parallel-Test (NUM-01), Alt-Fehler als Testfälle |
| 9 | **Positionscodierte Strings** (`CONTROL`, `INFO`-Bettpack, `RUSER01..25`, `ANUMBER`) ohne Layout-Katalog (MD, DB, RES, BIL) | typisierte Spalten/Enums/Settings; `custom_fields` nur nach Produktivauswertung (Frage 6.B3) |
| 10 | **Wiederholgruppen in Spalten** (RT1..25, N1..N6, QUOTA_0..17, JTAX1..4) und invertierte Flags (`QUOTA`) (DB, RES) | Zeilentabellen (`stay_demands`, `stay_guest_counts`, `quota_lines`), `kind`-Enum |
| 11 | **Fehlende FKs/PKs, char(n)-Padding, `0000-00-00`, utf8mb3_bin** (DB) | InnoDB-FKs, Surrogat-`id`, NULL-Daten, utf8mb4_unicode_ci, DECIMAL/Enums |
| 12 | **Audit trigger-basiert, abschaltbar, 2–3 parallele Logs, keine Retention** (DB, ARC, REP) | `Auditable` + `audits` (Haus + zentral), nicht abschaltbar, 10 Jahre `audit:prune`, keine Secrets im Log |
| 13 | **DSGVO-Mängel**: Karten-/Bankdaten im Klartext, Ausweisscans ohne Frist, Anonymisierung nur als kundenspezifische Crons mit hartem 2/7-Jahre, kein Auskunftsweg (GST, DB, INT, BIL) | keine PAN, nur Provider-Token + Einwilligung; verschlüsselte Ausweisnummer; konfigurierbare Fristen; `ExportGuestData`/`AnonymizeGuest` (Phase 11) |
| 14 | **Zahlungs-/Fiskalfluss ohne Transaktionsklammer** (Gutschein -> Karte -> Rechnung best effort, Fail-open bei TSE-Ausfall, Callback ohne Verifikation, Session-Cache für laufende Zahlungen) (BIL-D/E) | Payment-Intents mit Idempotenz + Reconciliation-Job, Fiskal fail-closed mit dokumentiertem Ausfall (v2), Webhook-Signaturen |
| 15 | **Gott-Controller, Session-Zustand, globale Singletons, kundenspezifischer Code im Kern, veraltete Toolchain (PHP 7.0, SwiftMailer, Stimulsoft)** (ARC, alle) | `app/Actions` + Filament ohne Fachlogik (D-R14), Livewire mit DB-Zustand, Feature-Flags je Haus statt `hotels.ini`-Sonderfälle, aktuelle Pakete, DomPDF/Browsershot statt Stimulsoft |

Weitere Einzelpunkte (nicht Top 15): öffentliche Exportdateien (`pub/images/icons`), TLS-Prüfung aus, Zeitzonen-Mischung UTC/lokal, Dateien als base64/BLOB in der DB, Mehrfach-Implementierung (Platzhalter 3–4x, Exporte 4x, Nummernlogik 3x), geschlechtsbezogene Trennung nur beratend, keine serverseitige Bettkollisionsprüfung.

## 5. Abgleich mit dem DB-Zielmodell (07b)

Abgedeckt sind: Häuser/Benutzer/Nummernkreise/Lückenprotokoll/Audit, Inventar (`units` inkl. Bett als Zeile), Artikel/Steuer/Konten, Preise, Gäste, Reservierung/Stays/`unit_nights`/Teilnehmer/Verpflegung/Quoten, Rechnung/Zahlung/Kasse (Grundtabellen), Housekeeping, Vorlagen.

### 5.1 Fehlende Entities (aus den Funktionen abgeleitet)
| Entity | Herkunft | Phase |
|---|---|---|
| `guest_merges` (Quelle, Ziel, Umhängungen JSON, Benutzer, Zeit) | GST-020..022 | 5 |
| `guest_documents` (Ausweisscan als Datei, Löschfrist) | GST-055, Schwächen | 9 / 11 |
| `mail_logs`, `correspondence_entries`, `text_snippets` (07b hat nur `message_templates`) | GST-070..079 | 5 |
| `room_allocation_templates` + Items (Zimmerlisten, Geschlechtsregel, bindend/Präferenz), `room_type_compatibility`, `allocation_settings` je Haus | RES-064/097/101 | 6 |
| `group_free_rules` (Freiplatz-Regel je N Gäste, Kategorie, Max) | RES-009 | 4 / 5 |
| `unit_gender_overrides` je Nacht (Zimmer-Geschlecht), Hart-/Warn-Schalter | RES-040/065 | 6 |
| `participant_wishes` (Zimmerwünsche zusammen/getrennt), `participant_imports` | Roadmap GRP-02, GST-053 | 5 / 6 |
| `reservation_deadlines` inkl. Mahnstufe (07b: `reservation_reminders`, aber ohne Mahnlauf/Brief-Verknüpfung) | RES-011/012 | 10 |
| `booking_types`, `journal_periods`, `guest_ledger_cutoffs`/`runs`, `booking_templates`, `ledger_entries` (Doppelbuchung) | BIL-001..054 | neu (Buchhaltung) |
| `cash_denominations`, `cash_counts` + Lines, `cash_movements`, `z_reports`, `pos_buttons`, `cash_shifts` (07b nur `cash_sessions`) | BIL-200..251 | neu (Kasse) |
| `payment_transactions` (Intent/Idempotenz), `payment_refunds`, `stored_payment_methods` (Token + Einwilligung), `payment_links`, `voucher_*` (teils vorhanden) | BIL-300..335 | V2 |
| `fiscal_profile`, `fiscal_device`, `fiscal_transaction`, `fiscal_outage`, `tse_export`, `fiscal_secret` | BIL-400..496 | V2 |
| `invoice_statements` (Sammelabrechnung) | BIL-140 | 10 |
| `login_events` (Erfolg/Fehlschlag), `users.password_changed_at`, `must_change_password`, `version`-Spalte für Optimistic Locking | ARC-020/021/043 | 1 |
| `currencies`, `exchange_rates` | BIL-036, DB-009 | V2 (nur falls Mehrwährung) |
| `integration_runs`, `report_schedules`, `export_files` (privat) | REP-009, INT-120ff | V2 |
| `hk_problem_reports`, `hk_status_rules` (Statusfarben) | RES-040, REP-040, INT-046 | 11 |
| `articles.dsfinvk`-Mapping, `payment_methods.dsfinvk_type` | BIL-400ff | V2 |
| `import_runs` vorhanden – ergänzen um Mapping `legacy_ident` je Entity | INT-160ff | Import-Phase |

### 5.2 Fehlende/zu klärende Felder an vorhandenen Tabellen
- `houses`/`company_settings`: `fiscal_provider`, Handelsregister/Rechtsform/Verkäufer-Stadt (E-Rechnung BT-30), Absender-Mailpostfach je Haus, Hausnummer Meldewesen (`municipality_id`, `object_id`), `guest_pool`-Wirkung auf Merge.
- `guests`: Leitweg-ID, Käufer-USt-Id (Alt: freie Felder `USER13/14`), `anonymized_at`, `marketing_consent_at`, Kontaktrolle (Hauptgast/Kontakt, `GUESTMA`), `blacklist`-Stufe (warnen/blockieren) und Gültig-bis.
- `blacklist`: alle gefüllten Kriterien müssen passen (Alt-Bug Wildcard), Rechtsgrundlage/Frist.
- `reservation_participants`: Meldeschein-Pflichtfelder je Land (Zweck, Visum, Kennzeichen, Einwilligung), Diät als eigenes sensibles Feld (Gesundheitsdaten), Raumzuordnung beim Zimmerwechsel nachführen (GST-057).
- `reservations`: Rechnungsempfänger-Snapshot (Name/Adresse/USt-ID), Rechnungs-/Dokumentsprache (Gastsprache) getrennt von UI-Sprache, `is_private` (Privatisierung) und Auto-Füllbetten-Flag, `legacy_ident`.
- `invoices`: `payment_terms`, Mahnstufe, `exported_at` (Sperre nach DATEV-Export, Frage BIL-9), Fiskal-Referenz, XRechnung-Felder.
- `articles`: Komponenten (Typ Fix/Rest/Prozent statt Magic Numbers `999999`), Aufteilungsregeln für Pauschalen mit Steuer-Split.
- `number_sequences`: Reset-Regel Jahr/Tag, Kasse/Journal-Scope, Sperre bei Löschung (Alt: Nr. 1 nach `DELETE`).
- `units`: `valid_from/valid_to` (Gültigkeitsvarianten) – Entscheidung offen (07b Abschnitt 7), Geschlechtsbeschränkung Dorm (`gender_policy`) ist vorhanden.
- `stay_unit_assignments`: serverseitige Bett-Kollisionsprüfung als DB-Constraint (`UNIQUE(unit_id,date)` in `unit_nights` – prüfen, dass Dorm-Betten damit abgedeckt sind).

## 6. Konsolidierte offene Fragen an Alex (30, nach Dringlichkeit)

Kürzel Herkunft: 01 RES, 02 GST, 04 MD, 05 REP, 06 INT, 07 DB, 09 ARC, A/B/C/D/E = BIL-Teile (Buchhaltung, Rechnung, Kasse, Zahlungen, Fiskal).

### A. Blockiert Phase 1/2 (Fundament, API)
1. **Datenübernahme**: Altdaten (Gäste, Reservierungshistorie, Rechnungen 10 Jahre) migrieren oder leerer Start mit Stammdatenimport? Rechnungsnummern-Zähler fortführen? (07 Fr. 1+2, 09 Fr. 9) – bestimmt auch ob Phase „Import“ nötig ist.
2. **Kundenmodell**: nur ein Betreiber (D-R11) oder später mehrere in einer Installation? Gibt es Kunden, bei denen Häuser Stammdaten/Codes teilen (Pool), und reicht „Haus klonen“ statt `copyPropertiesBetweenHotels`? (09 Fr. 1+8)
3. **Rollen/Rechte**: Reichen die vier Rollen plus Permission-Matrix, oder werden Storno `U_VOID`, Zahlartstufen `U_PAY`, „nur eigene Daten“, Hauswechsel-Sperre, Report-Designer, POS-Safe real genutzt? `LIMITPATH` nötig? (09 Fr. 2, 04 Fr. 6, C Fr. 11)
4. **Passwortregeln**: Ablaufdauer/Zwangswechsel wie im Alt-System oder nur Mindestlänge 8 (D-R7)? (09 Fr. 4)
5. **SSO** (Azure/ADFS): ab wann, welcher IdP, Benutzeranlage per IdP erlaubt? (09 Fr. 3)
6. **Audit**: 10 Jahre, nicht abschaltbar – einverstanden? Lesezugriffe (Gästedaten) mitprotokollieren? Wer sieht das Log? Wieviel Alt-Audit migrieren? (09 Fr. 5, 05 Fr. 6)
7. **Sprachen**: außer DE/EN (Alt: E, D, F, I, N, R, S, C) – welche Dokument-/Gastsprachen? Briefvorlagen/Artikelnamen mehrsprachig im Stamm? (09 Fr. 6, 04 Fr. 10)
8. **Locks**: pessimistisches Bearbeitungs-Lock gewünscht oder reicht Konflikterkennung beim Speichern (Optimistic Locking)? (09 Fr. 7)
9. **Secrets**: Bestätigung, dass Alt-Zugangsdaten (Quelltext, Skills, `c_code`, fiskaly, DATEV) rotiert und nicht übernommen werden; wer rotiert? (09 Fr. 10, E Fr. 11)
10. **Hosting**: genügt CT 105 (arm64, ~2 GB) für Audit-Volumen, Reports, PDF-Rendering (Chromium auf arm64?) und evtl. Solver; Backup-Ziel je Haus-DB? (09 Fr. 11, 01 Fr. 7)

### B. Blockiert Phase 3/4 (Stammdaten, Preise, Nummernkreise)
11. **Nummernkreise**: welche sind rechtlich relevant (Rechnung, Storno, Journal, Kasse, Gast, Reservierung, Debitor)? Lückenlos Pflicht (`NUM-03`)? Präfix/Jahresreset, je Haus oder firmenweit? (04 Fr. 7, A Fr. 8, 09)
12. **Artikel-/Konten-Modell (ACC-01/02)**: Artikelarten, Kontenrahmen (SKR03/04 oder je Haus frei), Rollen Forderung/Anzahlung/Bar, Folio-Zuordnung je Artikel. (04 Fr. 5, A Fr. 4)
13. **Produktivwerte der Parameter**: Export der real genutzten `c_code`-Felder (REGCODE, GUESTCODE, BOARDTYPE, Anrede, Nation, Steuercodes) nur als Codes ohne Kundendaten; welche der ~330 Codegruppen/Schalter werden genutzt? Sonderfelder `RUSERxx/TYPE42..49` – Referenzkunden? (07 Fr. 9+10, 04 Fr. 1+11, 09 Fr. 12)
14. **Preismodell**: genügt Preisliste je Artikel mit Gültig-ab + Saison/Wochentag/Sondertag? Formeln/Yield nötig? Rabattmodi `D/P/V`? Pauschalen als Σ Komponenten, Steuer-Split auf Rechnung? Währungen/Umrechnung im MVP? (04 Fr. 2–4)
15. **Steuer/City-Tax**: Sätze und Kategorien (19/7 %, befreit, nicht steuerbar, Ausland), City-Tax als durchlaufender Posten/eigene Regel mit Befreiungen? Befreiungsgrund § 4 Nr. 18 UStG allgemein? (04 Fr. 5, A Fr. 5)
16. **Inventar**: Bett immer Unterobjekt eines Zimmers oder frei buchbar; gemischter Betrieb Zimmer-/Bettverkauf (`HOUSETYPE2` Z/K)? Zimmer-Gültigkeitsvarianten (Suffix 7–9) – wofür, reicht `valid_from/to`? Realmaxima (Zimmertypen, Quota-Slots)? (07 Fr. 3+4, 01 Fr. 11+15)
17. **Gästekategorien/Freiplätze**: Kategorien (Teilnehmer m/w, Leiter, Busfahrer, Sonstige), Freiplatzregel (1 je 20?), Paar-/Einheitenlogik D12/D34/D56 noch nötig? (01 Fr. 3)

### C. Blockiert Phase 5–7 (Reservierung, Gruppen, Verpflegung)
18. **Reservierungstypen/Status**: reale `regcode`-Werte; reicht Anfrage → Option → Fest → Storno/Warteliste? Bedeutung „Typ beginnt mit 2“? Löschen entfällt (nur Storno/Archiv) – einverstanden? (01 Fr. 1+9)
19. **Geschlechtertrennung** hart (Blockade) oder warnen? Leiter/Busfahrer in Schülerzimmern, „gemischt erlaubt“? (01 Fr. 4)
20. **Schlafsäle/Zimmerwechsel**: Bettnummern wirklich nötig (Schlüsselkarten, Meldewesen, Kiosk)? `RBINFO='Y'` aktiv? Zimmerwechsel mitten im Aufenthalt als Pfad-Split Kernfunktion? Check-in-Sonderzustände `0`/`*`? (01 Fr. 5, 6, 14)
21. **Solver**: nächtlicher OR-Tools-Lauf produktiv genutzt? Externer Python-Dienst akzeptabel oder rein PHP (RAM)? (01 Fr. 7)
22. **Kontingente/Allotments**: braucht ihr sie überhaupt oder reichen Optionen mit Verfallsdatum? Release/Float/Web-Kontingent? Stornostaffel (3 Stufen), Fristen in Reservierungs- oder Abrechnungsphase? (01 Fr. 2+8)
23. **Gästepool/Merge/Blacklist**: je Haus oder firmenweit, Merge über Häuser, Bestandskunden mit Shared-Gästestamm? Blacklist Warnung oder Sperre, wer pflegt, Rechtsgrundlage/Frist? (02 Fr. 5+7, 07 Fr. 7, 01 Fr. 12)
24. **Korrespondenz**: Mailversand über Microsoft 365 (Graph/SMTP-OAuth), Absenderpostfach je Haus, IMAP-Eingang und `autoemails` nötig? Bestandsvorlagen übernehmen oder neu in Blade/Markdown? (02 Fr. 4+9)
25. **Seminare/Programme/Events/Konferenzräume, interne Nachrichten, Fundsachen im MVP**? (02 Fr. 3+8+10, 01 Fr. 13, 04 Fr. 9)

### D. Blockiert Phase 8–11 und v2
26. **Meldewesen/Statistik**: welche Länder-Meldepflichten und Systeme (AVS, Feratel, Bayerwald, WLCM, NTAK, Fiche de Police, Statistisches Landesamt DE)? Welche Integrationen/Exporte (Fairmas, StayOK, Customer Alliance, DATEV, SAP …) für Neukunden? (02 Fr. 1, 05 Fr. 2+3)
27. **Kalender/Reports**: welche der 22 Kalender-Tabs und Reports sind real im Einsatz (Basisreports fehlen im Repo – Dump nötig); PDF-Weg Stimulsoft oder Blade/DomPDF, Layout-Treue der Rechnung? Housekeeping-Statusregeln? Exportzugriff per signierter URL/SFTP statt öffentlicher Datei? (01 Fr. 10, 05 Fr. 1+4+7+9)
28. **Kasse/Night Audit/Fiskal**: Bar-Kasse mit Artikel-Buttons und Z-Bericht gebraucht oder Barzahlung auf Rechnung? Gab es im Alt-System einen echten Nachtabschluss? Welche Fiskal-Länder (nur DE-TSE?), Cloud vs. Hardware, Verhalten bei Ausfall? (C Fr. 1–3, E Fr. 1–4)
29. **Buchhaltung/Export/E-Rechnung**: Journal-/Monatsabschluss und Gästekonto-Cutoff weiter nötig? DATEV-Bedarf (Format, Connect-API) und Storno nach Export? E-Rechnung ab wann/für wen (Leitweg-ID, Profil)? Mehrwährung? (A Fr. 2, 3, 6, 9–11)
30. **Zahlungen und DSGVO-Fristen**: aktive Zahlungsprovider und Card-on-file-Bestand (Datatrans-Token), Mehrfachzahlungen/Gutscheine, Aufbewahrungs-/Löschfristen (2/7 Jahre, offene Posten) und Einwilligung für Kartendaten. (D Fr. 1–6, 02 Fr. 6, 07 Fr. 8)

## 7. Empfohlene nächste Schritte

1. **Fragenblock A (1–10) mit Alex klären**, bevor Phase 1 über das bereits Geplante hinaus erweitert wird; zuerst Datenübernahme (Frage 1) und Hosting/PDF (Frage 10).
2. **Roadmap anpassen** (Skill `gsd-phase`): Phase 5 um Korrespondenz/Mail-Log und Gäste-Merge erweitern (L1, L2), Phase 10 um Fristen/Mahnstufen (L4), Phase 11 um Fundsachen/HK-Zusatz (L12), Querschnitts-Kriterium „Optimistic Locking“ ergänzen (L14); Neue Phasen/Meilensteine vormerken: Import (L3), Buchhaltung/Journal (L5), Kasse (L6) sowie V2-Backlog für L7–L11, L13.
3. **Produktivdaten-Export** vom Altsystem anfordern (nur Codes/Konfiguration, keine Kundendaten): `c_code`-Wertelisten, Menü-`FORMAT`/Rechte, Basis-Reports und Rechnungslayout – Voraussetzung für Seeder, Rollen-Mapping und Report-Umfang (Fragen 13, 27).
4. **07b nachziehen**: fehlende Entities aus Abschnitt 5.1 als Entwurf ergänzen (zuerst Phase-5-relevante: `guest_merges`, `mail_logs`, `correspondence_entries`, `room_allocation_*`, `group_free_rules`, `participant_wishes`), `custom_fields`-Entscheidung treffen.
5. **Phase 3 vorbereiten**: Nummernkreis-Konzept finalisieren (zentral vs. Haus-Scope für GoBD-Kreise, Lückenprotokoll, Parallel-Test mit den Alt-Fehlern als Testfällen) und ACC-01/02-Klärung mit Alex terminieren, da Preismodell (Phase 4) und Rechnungsfundament (Phase 10) daran hängen.
6. **Testfälle aus dem Altsystem sichern**: `docs/test-coverage/open-findings.md` und die „Behaviour that looks wrong“-Listen als Quelle für Negativ-Tests (Überbuchung, Bettkollision, Nummernvergabe, Storno, Blacklist-Matching) und für Policy-/Isolationstests übernehmen.
7. **Sicherheits-Hygiene sofort**: Rotation der im Alt-Repo/Doku gefundenen Zugangsdaten anstoßen (Fiskal, DATEV, Payment, Cloud, Staging/Demo), Secret-Store-Konzept (`.env` + `encrypted`-Cast je Haus) in Phase 1/2 festschreiben, kein Material aus dem Alt-Repo in Neubau kopieren.
8. **v2-Schnittstellen vorbereiten statt bauen**: in Phase 2/10 nur die Erweiterungspunkte (Interfaces `PaymentGateway`, `FiscalProvider`, `OutboundExport`, Provider-Referenzen an `payments`/`invoices`, `integration_runs`) festlegen; Kassen-, Fiskal-, Payment-, Channel- und Kundenexport-Funktionen erst nach Alex' Prioritätenliste (Fragen 26, 28–30) in einen v2-Milestone einplanen.
