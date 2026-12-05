# PMS für Hotels & Hostels – Anforderungskatalog

Stand: 2026-12-05 · Stack: Laravel 13, PHP 8.4, MariaDB 10.11 · Erstellt von: researcher (KI)

## Annahmen
- Das System ist von Anfang an **mandantenfähig für mehrere Häuser** (`properties`). Im MVP gibt es eine UI für ein Haus, das Datenmodell ist aber schon für mehrere ausgelegt.
- Backoffice mit **Filament/Livewire** (Empfehlung von PM, noch offen). Die Oberfläche ist auf Deutsch, die Texte liegen von Anfang an in Übersetzungsdateien, damit Englisch später leicht dazukommt.
- Standort ist Deutschland: EUR, 7 % MwSt. auf Übernachtung, 19 % auf sonstige Leistungen.
- **Kassen-TSE** wird nur nötig, wenn eine elektronische Kasse (Bar/POS) betrieben wird. Im MVP keine Barkasse im System, also keine TSE-Pflicht. Das bitte steuerlich prüfen lassen.
- Die **Buchbare Einheit** ist abstrahiert: Ein ganzes Zimmer (Hotel) und ein einzelnes Bett (Schlafsaal) werden als dieselbe „Unit“ behandelt.

Legende: **MVP** = Version 1 · **Später** = v2 · **Optional** = nach Bedarf

---

## 1. Stammdaten: Häuser, Zimmer, Betten
| Funktion | Prio |
|---|---|
| Haus (Property): Adresse, Steuernummer, Logo, Zeitzone, Check-in/out-Zeiten | MVP |
| Zimmertypen (EZ, DZ, Schlafsaal 6er, Female-Dorm …) mit Max. Belegung, Ausstattung | MVP |
| Zimmer mit Nummer, Etage, Typ, Status | MVP |
| **Betten als eigene buchbare Einheit** in Schlafsälen (`units`: room oder bed) | MVP |
| Zimmer sperren (Out of Order/Service) mit Zeitraum und Grund | MVP |
| Geschlechtsbeschränkte Schlafsäle (female only / mixed) | MVP |
| Zimmer kombinieren/teilen (z. B. Schlafsaal komplett als Privatzimmer verkaufen) | Später |
| Mehrere Häuser in einer Oberfläche | Später |

## 2. Reservierungen, Gruppen, Kontingente
| Funktion | Prio |
|---|---|
| Reservierung anlegen/ändern/stornieren mit Status (angefragt, bestätigt, eingecheckt, ausgecheckt, storniert, No-Show) | MVP |
| Reservierung mit mehreren Units und Gästen | MVP |
| Verfügbarkeitsprüfung ohne Überbuchung (DB-Transaktion + Lock) | MVP |
| Automatische Bettzuweisung im Schlafsaal | MVP |
| **Gruppenbuchung**: Gruppe als Kopf mit Teilnehmerliste, Rooming-List-Import (CSV), Sammelrechnung oder Einzelrechnungen | MVP |
| Buchungsquelle (Telefon, Walk-in, E-Mail, OTA) | MVP |
| Bestätigungs-E-Mail (PDF) | MVP |
| Stornobedingungen und Gebühren | Später |
| **Kontingente/Allotments** für Reiseveranstalter, Schulen mit Abruffrist (Release) | Später |
| Warteliste, Optionen mit Ablaufdatum | Optional |

## 3. Belegungskalender, Preise, Saisons
| Funktion | Prio |
|---|---|
| Belegungskalender (Gantt: Units × Tage), Drag & Drop zum Verschieben | MVP (Drag & Drop: Später) |
| Preispläne (Rate Plans) pro Zimmertyp, Preis pro Bett oder Zimmer | MVP |
| Saisons/Tagespreise | MVP |
| Mindestaufenthalt (MinLOS), geschlossen für Anreise/Abreise | Später |
| Gruppen- und Firmenpreise, Rabatte, Wochenendaufschlag | Später |
| Altersgruppen (Kinder), Zusatzleistungen (Frühstück, Bettwäsche, Handtuch, Spind) | MVP |
| Dynamische Preise nach Auslastung | Optional |

## 4. Check-in/out, Gast, Folio
| Funktion | Prio |
|---|---|
| Gastprofil (Kontakt, Nationalität, Ausweis, Geburtsdatum, Notizen, Historie) | MVP |
| Dublettenprüfung beim Anlegen | Später |
| Check-in (Ausweis erfassen, Meldeschein, Unit zuweisen) / Check-out (Folio ausgleichen) | MVP |
| **Gastfolio**: Buchungen von Übernachtung, Extras, Kurtaxe; mehrere Folios pro Reservierung (Split) | MVP |
| Tagesabschluss (Night Audit): Übernachtungen automatisch buchen, No-Shows markieren | MVP |
| Online-Check-in / Self-Check-in, Schlüsselkarten, Spindcodes | Optional |

## 5. Rechnungen, Zahlungen, Anzahlungen
| Funktion | Prio |
|---|---|
| Rechnung aus Folio, fortlaufende Nummer, korrekte MwSt. (7 %/19 %), PDF | MVP |
| Unveränderbarkeit: Korrektur nur per Stornorechnung (GoBD) | MVP |
| Zahlungen erfassen (bar, Karte, Überweisung), Teilzahlungen, Anzahlungen | MVP |
| E-Rechnung (XRechnung/ZUGFeRD) für B2B, Pflicht beim Versand ab 2027/28 | Später |
| Offene Posten, Mahnungen, Debitorenkonto für Firmen/Veranstalter | Später |
| DATEV-Export | Später |

## 6. Housekeeping
| Funktion | Prio |
|---|---|
| Zimmer-/Bettstatus: sauber, schmutzig, geprüft, außer Betrieb | MVP |
| Tagesliste Reinigung (Abreisen, Bleiber), mobil nutzbar | MVP |
| Status automatisch auf „schmutzig“ bei Check-out | MVP |
| Aufgaben zuweisen an Personal, Mängel/Wartungstickets | Später |

## 7. Reports
| Funktion | Prio |
|---|---|
| An-/Abreiseliste, In-House-Liste | MVP |
| Belegung (Zimmer und Betten), Umsatz nach Kategorie | MVP |
| ADR, RevPAR, RevPAB (Revenue per Available Bed, für Hostels) | Später |
| Statistik-Meldung an Landesamt (Beherbergungsstatistik) | Später |
| Export CSV/Excel | MVP |

## 8. Rechtliche Pflichten Deutschland
| Pflicht | Inhalt | Prio |
|---|---|---|
| **Meldeschein** (§ 29–30 BMG) | Pro Gast/Familie, Gruppen ab 10 Personen: Sammelmeldeschein für Reiseleiter. Seit 2025 **entfällt die Pflicht für deutsche Staatsangehörige** – für ausländische Gäste weiterhin. Digital mit Unterschrift möglich, 1 Jahr aufbewahren, danach innerhalb von 3 Monaten löschen | MVP |
| **City-Tax / Kurtaxe** | Kommunal verschieden (Prozent oder Pauschale pro Person/Nacht, Befreiungen z. B. Geschäftsreise, Kinder). Als konfigurierbare Regel je Haus, eigener Folio-Posten | MVP |
| **GoBD** | Unveränderbarkeit, Nachvollziehbarkeit (Audit-Log), Aufbewahrung 8–10 Jahre, Verfahrensdokumentation | MVP (Grundlagen) |
| **TSE / KassenSichV** | Nur bei elektronischer Barkasse. Anbindung über Cloud-TSE (z. B. fiskaly) | Später |
| **DSGVO** | Datenminimierung, Löschfristen, Auskunft/Export pro Gast, Rollen & Rechte, Verschlüsselung (Ausweisnummer), Auftragsverarbeitung | MVP |
| **Preisangaben/AGB** | Endpreise inkl. MwSt. und City-Tax im Angebot | MVP |

## 9. Anbindungen (später)
| Anbindung | Hinweis | Prio |
|---|---|---|
| Channel-Manager (z. B. SiteMinder, Channex, Hostelworld/Booking via Channel-Manager) | Verfügbarkeit, Preise, Reservierungen synchronisieren. Channex hat eine offene API und ist günstig für den Start | Später |
| Eigene Buchungsmaschine (Website) | Livewire-Widget oder API | Später |
| Zahlungsanbieter (Stripe, Adyen) | Anzahlungen, Vorautorisierung, Payment-Links | Später |
| Kartenterminal, Türschlösser, Buchhaltung (DATEV, lexoffice) | | Optional |
| REST-API für Drittsysteme | | Später |

## 10. Querschnitt
- Benutzer, Rollen & Rechte (Admin, Rezeption, Housekeeping, Buchhaltung) – **MVP** (z. B. spatie/laravel-permission)
- Audit-Log für alle Änderungen an Buchungen und Rechnungen – **MVP**
- Geld nur als Integer in Cent, Datumswerte als `date` (Nächte = [Anreise, Abreise))
- Tests mit Pest, jede Domain-Regel mit Test

---

## Kern-Datenmodell (Entwurf)
`properties` → `room_types` → `rooms` → `units` (room|bed)
`rate_plans`, `rates` (Datum × Raten-Plan × Zimmertyp), `seasons`
`guests`, `groups`, `reservations` → `reservation_units` (Unit, von, bis, Preis) → `reservation_guests`
`folios` → `folio_items` (Leistung, Menge, Betrag, MwSt.) · `payments` · `invoices` (+ `invoice_items`, unveränderbar)
`registration_forms` (Meldeschein) · `tax_rules` (City-Tax) · `housekeeping_status`, `out_of_order` · `audit_logs` · `users`, `roles`

---

## Vorschlag Meilensteine (Basis für GSD-Roadmap)
| # | Meilenstein | Inhalt |
|---|---|---|
| M1 | Fundament | Auth, Rollen, Filament, Audit-Log, Property-Stammdaten, Pest-Setup |
| M2 | Inventar | Zimmertypen, Zimmer, Betten/Units, Sperren |
| M3 | Preise | Raten-Pläne, Saisons, Tagespreise, Extras, Preisberechnung (Service + Tests) |
| M4 | Reservierungen | Gäste, Reservierung, Verfügbarkeit ohne Überbuchung, Bettzuweisung, Gruppen + Rooming-List |
| M5 | Kalender | Belegungskalender, An-/Abreiselisten |
| M6 | Front Office | Check-in/out, Meldeschein, City-Tax, Folio, Night Audit |
| M7 | Abrechnung | Rechnungen (GoBD), Storno-Rechnung, Zahlungen, Anzahlungen, PDF |
| M8 | Housekeeping & Reports | Status, Reinigungsliste, Belegungs- und Umsatzreports, DSGVO-Export/Löschung → **MVP fertig** |
| M9+ | Später | Kontingente, Stornoregeln, MinLOS, E-Rechnung, DATEV, Channel-Manager, Buchungsmaschine, Payment, TSE |

### Eignung für Micro-Tasks (Qwen 3.5)
Gut geeignet: Migrationen, Models + Relationen, Factories, Filament-Resources pro Model, einzelne Validierungsregeln, Preis-Hilfsfunktionen, Report-Queries, PDF-Templates.
Bei coder-opus lassen: Verfügbarkeit/Locking, Preisberechnungs-Engine, Night Audit, GoBD-Rechnungslogik, Kalender-Komponente.
