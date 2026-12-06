# 07b – Vorschlag Zielstruktur Datenbank (Neubau, MariaDB 10.11)

Bezug: `07-datenbank.md` (Altschema), `.planning/phases/01-fundament/01-CONTEXT.md` (D-R11 eine Installation = eine Firma, D-R12 `guest_pool`, D-R13 Nummernkreise zentral, D-R14 Actions/API/MCP), Roadmap (11 Phasen). Nur Vorschlag zur Abstimmung mit Alex; keine Migration geschrieben.

## 1. Leitlinien
1. **Zwei Datenbankebenen**: zentrale DB `pms` (Verbindung `mysql`) und je Haus `pms_house_<id>` (Verbindung `house`). Migrationen getrennt (`database/migrations`, `database/migrations/house`).
2. Kein `ORG/FIRM` mehr: ORG entfällt (eine Installation = eine Firma), FIRM entfällt in Haus-Tabellen (die DB *ist* das Haus). Haus-ID nur zentral (`houses.id`) und in zentralen Tabellen, die Häuser referenzieren.
3. Surrogatschlüssel `id` (BIGINT UNSIGNED AI) in jeder Tabelle; fachliche Nummern (Reservierungsnr., Rechnungsnr., Zimmernr.) als eigene UNIQUE-Spalten; echte Fremdschlüssel (InnoDB) innerhalb einer DB. Über DB-Grenzen (zentral ↔ Haus) nur Spalten ohne FK + Prüfung in der Action.
4. `utf8mb4` / `utf8mb4_unicode_ci`; Codes (z. B. `room_types.code`) mit `utf8mb4_bin`-Spalte oder normalisiert groß/klein.
5. Geld: `DECIMAL(12,2)` für Beträge (Rechnung brutto/netto je Zeile), Einzelpreise und Steuersatz `DECIMAL(12,4)` bzw. `DECIMAL(5,2)`/`(6,3)`; Menge `DECIMAL(10,3)`; Währung `CHAR(3)` ISO. Steuer je Zeile + Zeilen-Snapshot (Satz, Konto) – nie nachträglich aus Stammdaten ableiten. Alternativ Minor-Units (`BIGINT`) – Empfehlung: DECIMAL, `bcmath` in PHP.
6. Datum/Zeit: `DATE`/`DATETIME` (UTC) mit NULL statt `0000-00-00`; Zeitzone je Haus in `houses.timezone`; Nächte als `DATE`.
7. Flags als `BOOLEAN`; Status als PHP-Enum + `VARCHAR(20)` (kein ENUM-Typ in DB, damit Migrationen einfach); kein invertiertes Flag (Quota ≠ Reservierung → eigener Typ `kind`).
8. `created_at/updated_at` (Laravel), `created_by/updated_by` nullable; Soft-Delete nur für Stammdaten (`deleted_at`), **nie** für Rechnungen/Zahlungen.
9. Audit: Trait `Auditable` + Tabelle `audits` (zentral und je Haus, D-R3) statt Trigger; Rechnungen/Zahlungen zusätzlich append-only.
10. Konfiguration über Enums/Lang-Dateien/Settings statt `c_label/c_code/c_check`; fachlich variable Codelisten nur dort, wo Haus sie pflegt (Tabellen siehe 3).

## 2. Zentrale DB `pms`
| Tabelle | Zweck | Wichtige Spalten | Altquelle |
|---|---|---|---|
| `users` | Benutzer | name, email UNIQUE, password, is_active, locale (de/en), two_factor_*, last_login_at | `c_user` (USERCODE→ nur noch `username` optional; FIRSTNAME/LASTNAME/EMAIL/LANGUAGE/TIMEZONE; Passwort-Codes CODE1..3 entfallen) |
| `roles`/`permissions`/`model_has_roles` … | spatie/laravel-permission | Rollen Admin, Rezeption, Housekeeping, Buchhaltung; feingranulare Permissions statt `RIGHTS01..10`, `U_VOID`, `U_PAY`, `U_ACCESS`, `SECLEVEL` | `c_user.SECLEVEL/RIGHTS*/U_*` |
| `houses` | Häuser | id, name, short_code, house_type (hotel/hostel/mixed), address (street, zip, city, country), phone, email, timezone, currency, default_checkin_time, default_checkout_time, db_name, is_active, settings JSON? (nur für Rest) | `s_firm` (ADDR1..4, PHONE, EMAIL, CURRENCY, TIMEZONE, CHECKINH/M, CHECKOUTH/M, HOUSETYPE) |
| `house_user` | Haus-Zuordnung | house_id, user_id (UNIQUE Paar) | `c_user.LIMITFIRM` (Textliste) |
| `company_settings` | Firmenweite Einstellungen (1 Zeile bzw. Key/Value) | guest_pool (`per_house`\|`shared`), legal_name, tax_id, vat_id, bank/iban/bic, default_language | `s_firm`-Bank/Fiskalfelder, `c_genera` (firmenweit) |
| `number_sequences` | Nummernkreise (D-R13) | id, key (`invoice`, `reservation`, `debtor`, …), scope (`house`\|`shared`), house_id NULL, prefix, suffix, padding, next_value BIGINT, reset_policy (never/yearly), updated_at; UNIQUE(key, scope, house_id) | `c_number` (NNUMBER, ANUMBER-Schritt), `c_counter` |
| `number_sequence_gaps` | Lückenprotokoll für GoBD-Kreise | sequence_id, number, reason, house_id, created_at | Neu (Altsystem: Lücken unprotokolliert) |
| `audits` | zentrales Audit (User/Rollen/Häuser) | id, user_id, auditable_type, auditable_id, event, old_values JSON, new_values JSON, ip, created_at (Index auditable, created_at) | `assd_log`/`audit_log` |
| `personal_access_tokens` | Sanctum (D-R14) | – | – |
| `changelog` (optional) | Release Notes | version UNIQUE, body, published_at; `changelog_reads(user_id, changelog_id)` | `changelog`, `changelog_notifications` |
| *bei `guest_pool=shared`:* `central_guests`, `central_guest_blacklist` | Gästestamm firmenweit | siehe 3.5, gleiche Struktur ohne `house_id`; Haus-DB hält dann nur `guest_id` + Snapshot | `s_guest`, `s_blacklist` (Shared-Modus des Altsystems) |

Entfällt zentral: `c_pool` (Pools ersetzt durch Firma-Einstellungen + Haus-Einstellungen), `c_lock` (Laravel Cache-Locks / DB `lockForUpdate`), `s_customer` (falls Web-Portal nicht übernommen), `a_reports`, `s_updates`, `s_aupd`, `migrations` (Laravel eigene).

## 3. Haus-DB `pms_house_<id>`
### 3.1 Haus-Einstellungen & Kalender
| Tabelle | Spalten (Auswahl) | Altquelle / Hinweis |
|---|---|---|
| `house_settings` | key, value (JSON/Text), UNIQUE(key) | Rest aus `s_firm`: Fristen `CONFD/EXPIRED/TERMD`, Stornoregeln (→ eigene Tabelle unten), `REMINDDAYS`, Kalenderfarben, Matchcode-Defaults, `INVNO_ST`, `SIGCREATE` (Fiskalmodus) |
| `cancellation_policies` + `cancellation_policy_steps` | policy: name, is_default; step: days_before_arrival, percent | `s_firm.CANCELD1..3/CANCELP1..3/CANCELW`, `s_reser.CANCEL*` (Kopie pro Reservierung → Snapshot `reservations.cancellation_terms` JSON) |
| `payment_terms_policies`/`deposit_rules` | deposit1..3: days_before / percent | `TPINAD1D..3D`, `TERMPINAD1..3`, `s_reser.PINAD1..3*` |
| `calendar_days` | date, type (holiday/season/note), label, date_to | `s_days` |
| `closures` | from, to, label, keep_conference_rooms_open | `s_closed` |
| `neighbor_houses` (optional) | name, zip, city, phone | `NBNAME1..4…` (Weiterempfehlung bei Ausbuchung; evtl. entfallen) |

### 3.2 Inventar (Phase 3) – Hotel-Zimmer und Hostel-Betten einheitlich als `units`
| Tabelle | Spalten | Altquelle / Hinweis |
|---|---|---|
| `unit_types` | id, code UNIQUE, name (translatable JSON), kind (`room`/`bed`/`space`/`conference`), capacity_beds, max_extra_beds, is_dorm, gender_policy (any/single/mixed_allowed), sort | `c_code(rtype)`+Beschreibung, Zimmertypen-Buchstabe `RTYPE`/`RT`, `s_roompa` (Zuteilungs-Parameter) |
| `units` | id, parent_id NULL (Bett → Zimmer), type_id, number/code (UNIQUE), name, building, floor, corridor, capacity (Betten bei Zimmer = Anzahl Kinder oder 1 bei Bett), amenities JSON/Pivot, sanitary (private/shared), sort, color, is_active, lock_system_name, valid_from NULL, valid_to NULL | `s_room` (ROOM 1-6 Nummer, 7-9 Suffix → entfällt: Zeitraum-Varianten per `unit_versions` oder nur `valid_from/to`), Bett bisher nur `BED`-Zähler + `BEDNAMES`/`INFO`-Pack → jetzt **eigene Zeile je Bett** (`parent_id`) |
| `unit_amenities` + `unit_amenity_unit` | Ausstattung (`SUPPLY`, `SANITARY`) | `s_room.SUPPLY/SANITARY` |
| `unit_blocks` | unit_id, from, to, reason (maintenance/closed), user | `s_rstatus` (RSTYPE ≠ H), `s_unit_quota.LOCK` |
| `unit_groups` (Einheit-Bündel) | name, template; Pivot `unit_group_unit` | `s_unit` (`ROOMS` Textliste, GMIN/GMAX/LMAX) |
| `conference_rooms` (optional, evtl. `units.kind = space`) + `conference_room_layouts` | seat plans, capacity | `s_croom`, `s_croom_p`, `s_croom_s` – nur falls Tagungsräume im Scope |
| `room_status` | unit_id, date, status (clean/dirty/inspected/out_of_order), problem_code, rating, hk_user_id, started_at, finished_at, note | `s_rstatus` (Phase 11 Housekeeping) |
| `lost_found_items` (optional) | unit_id, found_on, description, image_path, hk_user_id, collected_at, collected_by | `s_lostfind` (Bild nicht als Blob) |
| `key_cards` (optional) | reservation_id, unit_id, issued_at, valid_until, zones JSON | `s_card` (`ZONE1..40`, `CARDDATA`) |

### 3.3 Stammdaten Verpflegung, Steuer, Artikel (Phase 3/4)
| Tabelle | Spalten | Altquelle |
|---|---|---|
| `tax_rates` | id, code, name, rate DECIMAL(5,2), valid_from, valid_to, account_id NULL | `s_article.VAT/JTAX/NEWCODE/NEWDATE` (Steuerhistorie wird explizit) |
| `accounts` (Buchhaltungskonten, SKR) | number, name, type | `ACCOUNT_J/C/P/CA/S/D` char(8) |
| `meal_plans` | code, name, meals JSON (breakfast/lunch/dinner) | `c_code(boardtype)`, `BOARDTYPE/BOARDSTART` |
| `guest_categories` | code, name, is_child, age_from, age_to, billing_article_id | `c_code(guestcode)`, `CHILDC1..7`, `N1..N6` Altersklassen |
| `articles` | id, number UNIQUE, name (translatable), type (service/payment/deposit/tax/board/other), tax_rate_id, account_id, unit (night/person/piece/stay), pricing_mode (per_night, per_person, per_stay, first_day, …), is_active, valid_from/to, ean, group_id, sort | `s_article` (PTYPE/PRICETYPE/BILLIT, ARGR1..3, ARTD1..4+LANG) |
| `article_groups` | – | `ARGR1..3` |
| `article_child_rules` | article_id, guest_category_id, child_article_id | `ARTCH1..9D/R` |
| `article_tiers` (Staffel) | article_id, qty_from, price/linked article | `Q01..10/AR01..10/PR01..10/DA01..10` |
| `article_translations` oder JSON-Spalte | name je Sprache | `ARTD1..4/LANG2..4` |

### 3.4 Preise (Phase 4)
| Tabelle | Spalten | Altquelle |
|---|---|---|
| `rate_plans` | code, name, valid_from/to, meal_plan_id, currency, rules JSON (Wochentage `WEEKLY/SDAYS`, Mindestaufenthalt) | `s_pmeta` (+`PFUNCTION`-Formeln → deklarative Regeln statt Code), `s_incl` (Pauschalen) |
| `rate_prices` | rate_plan_id, unit_type_id / guest_category_id, valid_from, valid_to, amount | `s_pricelist`, `s_article.PR01..` |
| `seasons` | name, from, to, weekdays mask | `s_days`, `WEEKS` |
| `city_tax_rules` | rule per Haus: amount/percent, exemptions (Alter, Zweck), cap_nights | `s_firm.LTAX..LTAX7` |
| `guest_rates` (kundenspezifische Preise) | guest_id, article/rate, valid_from, discount % / amount | `s_guest_p` (`JDIS*`, `RATECODE`) |
| `packages` (Inklusivleistungen) | code, items | `s_incl` |

### 3.5 Gäste (Phase 5; per_house = hier, shared = zentral gespiegelt)
| Tabelle | Spalten | Altquelle |
|---|---|---|
| `guests` | id, number UNIQUE, type (person/company/agency/school/…), salutation, first_name, last_name, company_name, street, zip, city, country (ISO2), nationality, language, email, phone, phone2, birth_date, notes, search_name (normalisiert, ersetzt MATCH1/2/SOUND), merged_into_id NULL, marketing_consent, is_blocked, created/updated | `s_guest` (NAME1..3 → company_name/ansprechpartner, `GUESTCODE` → `guest_categories`, `MATCH*`, `SOUND` entfallen) |
| `guest_contacts`/`guest_addresses` (optional) | mehrere Adressen/Ansprechpartner | `s_guest_a` (SUBGUEST), `RUSER` |
| `guest_bank_accounts` | guest_id, iban, bic, holder, sepa_mandate_ref/date | `BANK/BANKCODE/ACCOUNT/DDEBITING` (Kreditkarten **nicht** übernehmen) |
| `guest_blacklist` | id, name patterns / email / phone, info, created_by, is_active | `s_blacklist` (SEARCH1..3, BLACKINFO) |
| `guest_stay_stats` (nur View/Materialisierung) | – | `s_guest_st` entfällt; Berechnung aus `reservations` |
| `payment_tokens` | guest_id/reservation_id, provider, token, last4, expires | `s_token`, `s_cc.CARDLAST4`, `s_guest.CC*` (nur Tokenisierung) |

### 3.6 Reservierung & Belegung (Phase 5/6/8)
```mermaid
erDiagram
  reservations ||--|{ reservation_stays : has
  reservation_stays ||--o{ stay_unit_assignments : assigns
  reservation_stays ||--o{ stay_demands : requests
  reservations ||--o{ reservation_participants : "guests/Meldeschein"
  reservation_participants }o--o| reservation_stays : "optional pro Stay"
  reservations ||--o{ reservation_items : "Extras/Leistungen"
  reservations ||--o{ reservation_meals : "Verpflegung pro Tag"
  reservations }o--|| guests : "booker/payer/group"
  stay_unit_assignments }o--|| units : unit
  stay_unit_assignments ||--o{ unit_nights : "Belegung je Nacht"
  quotas ||--o{ quota_days : per_day
  quotas ||--o{ unit_nights : "materialisiert (kind=quota)"
  reservations ||--o{ reservation_events : "Programmpunkte"
  reservations ||--o{ reservation_notes : history
```
| Tabelle | Spalten | Altquelle / Hinweis |
|---|---|---|
| `reservations` | id, number UNIQUE (aus Nummernkreis), kind (`reservation`\|`option`\|`waitlist`\|`quota`? – nein: Quota eigene Tabelle), status (inquiry/option/confirmed/checked_in/checked_out/cancelled/no_show), type_code (reservation_types), booker_guest_id, payer_guest_id, group_guest_id NULL, agency_guest_id NULL, name (Gruppenname, ersetzt MATCH1), arrival_date, departure_date, nights, check_in_time, check_out_time, total_guests, notes, internal_notes, source (manual/web/ota/import), external_ref, option_expires_at, confirmed_at, cancelled_at, cancel_reason, cancellation_terms JSON (Snapshot), deposit_terms JSON, guarantee_type, meal_plan_id, rate_plan_id, color | `s_reser` (134 Spalten): `REG→number`, `IDENT` entfällt (nur Import-Mapping `legacy_ident`), `GUEST_R/G/I/RCO/GCO`, `REGCODE`, `QUOTA` (→ `quotas`), `ST_*` → `status` + Timestamps, `PINAD*` → `payments`/`deposit_requests`, `CANCEL*` → Snapshot, `RUSER*/TYPE4x` → strukturierte Felder oder `custom_fields` JSON, `IN_MAIL` → `reservation_documents`/mails |
| `reservation_types` | code, name, is_blocking, counts_in_stats, color, default_status | `c_code(regcode)` + `CONTROL`-Flags (Quota-Flag etc. ausformuliert in Spalten) |
| `reservation_stays` | id, reservation_id, position (1..n), arrival_date, departure_date, nights, guests_total, guests_by_category JSON → besser `stay_guest_counts(stay_id, guest_category_id, count)`, meal_plan_id, path_info, is_private, mix_gender (bool) | `s_reser_p` (POSITION, N1..N6, CHILDREN*, BOARD*, PATHINFO, `INT_ARR/DEP`) |
| `stay_demands` | stay_id, unit_type_id, quantity_requested, quantity_extra_beds, label | Spaltengruppen `RTR/RTB/RTEX/RTI/NBRT/SPRT 1..25` → Zeilen (eine je Zimmertyp) |
| `stay_unit_assignments` | id, stay_id, unit_id, beds_booked, filler_beds, gender (m/f/x/null), is_fixed, check_in_at, check_out_at, vip_note, notes | `s_reser_rb` (ROOM, BEDS, BFILL, SEX, FIX, CHECKIO→Timestamps); Bettnummern aus `INFO`-Pack → Verknüpfung auf Bett-Units (`assignment_beds(assignment_id, unit_id)`) |
| `unit_nights` | id, unit_id, date, reservation_id/stay_id/quota_id NULL, assignment_id, beds_taken DECIMAL(5,2)→INT, status (booked/blocked/quota), UNIQUE(unit_id,date,assignment_id) | Verfügbarkeits-/Belegungsraster; ersetzt `s_reser_d` (BEDS, RT1..25, Kopien REG/MATCH1/GUEST_R/REGCODE/QUOTA) – eine Zeile je Einheit und Nacht, kein Denormalisieren |
| `availability_counts` (optional Cache) | unit_type_id, date, booked, quota, capacity | berechnet; Phase 8 |
| `reservation_participants` | id, reservation_id, stay_id NULL, position_no, first_name, last_name, birth_date, birth_place, gender, nationality, street, zip, city, country, email, phone, id_doc_type, id_doc_number (verschlüsselt), id_doc_issued/expires, visa_number, purpose_of_stay, vehicle_plate/nation, is_child, children_count?, relation, diet_code(s), diet_note, arrival_at, departure_at, checked_in_at, consent_registered_at, comment | `s_reser_pa` (PKEY→id, NO nur Anzeige-Reihenfolge, `POSITION` 0=ungeordnet → NULL) |
| `participant_diets` / `diets` | code, name | `DIET/DIET2`, `c_code(diet)` (Phase 7) |
| `reservation_items` | id, reservation_id, stay_id NULL, article_id, quantity, unit_price, valid_from/to or date, billing_mode (per_night/per_person/per_stay/first_day…), billed_at NULL, locked | `s_reser_pr` (ITEMID, `BILLIT` 20-22/80-82), `s_reser_a` (Zusatzleistungen je Tag, PACKNUM) |
| `reservation_meals` | reservation_id, date, meal_type (breakfast/lunch/dinner/packed), quantity, diet_code NULL, time, locked, info | `s_reser_bo` (QUANTITY, QUANTITY1..6/TYPE1..6, TIME2..6), `s_breakfast` |
| `quotas` | id, name, partner_guest_id, reservation_type_id, valid_from, valid_to, release_days, release_hours, materialize (bool), ... | `s_quota` (190 Spalten, QNAM/QNB/QRT 0..17) |
| `quota_lines` | quota_id, slot, label, unit_type_id, rule (rooms/beds), amount, article_id | Slot-Spalten → Zeilen |
| `quota_days` | quota_line_id, date, allotted, float_min, float_max, float_rest, lead_days | `s_quota_d` (`QUOTA_i`, `FLOAT*`, `LEAD*`) |
| `reservation_events` | reservation_id, stay_id, event_type_id, package_id, title, description, date, start_time, end_time, travel_minutes, quantity, order_ref, voucher_ref, locked | `s_reser_event`, `s_attract`, `s_attrpack*` (nur falls Ausflüge im Scope); `event_types`, `event_packages` als Stammdaten |
| `reservation_reminders` | reservation_id, kind (deposit/final_payment/option/…), due_date, level, done_at, info | `s_dates` (DATETYPE, REMINDD/L, TERMINFO), `s_spool.REMINDL` |
| `reservation_documents` | type (confirmation/invoice/letter/mail_in/mail_out), path/blob ref, sent_at, template | `s_auto`, `s_spool`, `IN_MAIL`, `autoemails` |
| `reservation_history` | – | `s_reserlog` ersetzt durch Audit (`audits`) |
| `conference_bookings` (optional) | reservation_id, conference_room_id, from_at, to_at, seat_plan, persons, slots | `s_reser_cr` (`OWN01..64` Zeitslots → Zeitintervall) |
| `seminars` (optional, nur falls Scope) | reservation_id, … | `s_seminar` (84 Spalten) |

### 3.7 Abrechnung (Phase 9/10, GoBD)
| Tabelle | Spalten | Altquelle / Hinweis |
|---|---|---|
| `invoices` | id, number UNIQUE (Nummernkreis, Lücken protokolliert), type (invoice/credit_note/proforma/receipt/deposit_invoice), reservation_id NULL, guest_id NULL, billing_snapshot JSON (Name, Adresse, USt-ID), issue_date, service_from/to, due_date, currency, net_total, tax_total, gross_total, paid_total (abgeleitet), status (draft/issued/paid/cancelled), cancels_invoice_id NULL (Storno → Gegenrechnung), cancelled_by_invoice_id NULL, signature/tse_data JSON NULL, pdf_path, issued_by, finalized_at – nach `finalized_at` **unveränderlich** (DB-Trigger/Policy verbietet UPDATE/DELETE) | `s_jhead` (TRANSACT, JINVNO, JSTATE, VOID/JVINVNO, JADDRESS-Text, JTAX/JGROSS, SIGNATURE, JNUMBER) |
| `invoice_lines` | id, invoice_id, position, article_id NULL, description, quantity, unit_price, discount_percent, net_amount, tax_rate, tax_amount, gross_amount, account_number, service_date, stay_id NULL | `s_journal` (JQUANTITY, PRICEA, JDISCOUNT, AMOUNT, JTAX, VAT, ACCOUNT_J, JBEN_DATE, `E*` Fremdwährung entfällt; `JBUILDER` Herkunft → `source`) |
| `invoice_tax_summary` (oder berechnet) | invoice_id, tax_rate, net, tax, gross | `JTAX1..4/JGROSS1..4/ETAXA1..4` |
| `payments` | id, invoice_id NULL, reservation_id NULL, guest_id NULL, method_id, amount, currency, paid_at, reference, cash_session_id NULL, status, reversed_payment_id NULL | `JPTYPE1..4/JPAMOUNT1..4`, `s_cc`, `PINAD*` (Anzahlungen = payments vom Typ deposit, später mit Rechnung verrechnet) |
| `payment_methods` | code, name, kind (cash/card/transfer/voucher/…), account_id, is_active | `s_article` mit `PTYPE`-Zahlungsarten |
| `deposit_requests` | reservation_id, due_date, amount, status, paid_payment_id | `PINAD1..3` |
| `cash_registers` | name, position_no, fiscal_mode, tse_serial | `s_pos`, `s_tse` (Haus-DB oder zentral je Fiskalpflicht) |
| `cash_sessions` (Schicht/Tagesabschluss) | register_id, opened_at, closed_at, opening_cash, counted_cash, difference, z_number, … | `s_eod`, `JDAYNO`, TRANSACT 20/24/25 |
| `folio_postings` (Phase 9 Folio) | reservation_id, stay_id, article_id, qty, price, post_date, billed_invoice_id NULL | `s_journal` im offenen Zustand (`JSTATE`, `EOPEN`), `s_pickup` |
| `vouchers` + `voucher_transactions` | code, balance; tx: amount, old/new balance, ref, error | `s_voucher` |
| `accounting_exports` | type (datev/…), period, status, file_path, error | `t_accountingexportlog`, `r_invoice`/`s_gledger` |
| `tse_transactions`, `fiscal_records` | nur falls DE-Fiskal im Scope | `s_tse`, `s_tsebackup`, `SIGNATURE` |

### 3.8 Sonstiges
| Tabelle | Zweck | Altquelle |
|---|---|---|
| `audits` | je Haus (D-R3, Trait Auditable); Indizes (auditable_type, id), created_at; Prune > 10 Jahre | `assd_log*`/`audit_log*`, `s_userlog`, `s_reserlog` |
| `notifications_internal` (optional) | user_id, body, read_at | `s_msg`, `s_msgpa` |
| `message_templates` (Briefe/Mails) | key, language, subject, body, house_specific | `s_text`, `c_label` Briefvorlagen, `c_autocode` |
| `jobs`, `failed_jobs`, `cache_locks` | Laravel | `c_lock` |
| `import_runs` (Phase Migration) | source, status, counts | `merge_log` |

## 4. Altfeld-Zuordnung (Auswahl, nach Wichtigkeit)
| Altfeld | Neu | Anmerkung |
|---|---|---|
| `ORG`, `FIRM` (überall) | entfällt (Haus-DB) / `houses.id` | `ORGC/FIRMC` → entfällt |
| `IDENT` char(17) | `reservations.id` (+ `legacy_ident` beim Import) | nie als Schlüssel exponieren |
| `REG` | `reservations.number` | aus Nummernkreis `reservation` |
| `POSITION`/`POS` | `reservation_stays.position` | Pfad-Nr.; Nachbartabellen per `stay_id` |
| `GUEST`, `GUEST_R/G/I` | `guests.id`, `reservations.payer/booker/group/agency_guest_id` | Padding entfällt |
| `REGCODE`, `QUOTA`, `STORE` | `reservations.type_code` / `quotas.*` | Invertierung entfällt |
| `ST_CONF/CANCEL/EXPIRE/WAIT` | `reservations.status` + Timestamps | |
| `ARRIVAL/DEPARTURE/NIGHTS` | `arrival_date/departure_date/nights` (nights berechnet) | Zeitanteil in `check_in_time` |
| `N1..N6`, `CHILDREN*`, `B/R` | `stay_guest_counts` | Kategorien konfigurierbar |
| `RT1..25`, `RTR..SPRT` | `stay_demands` | |
| `BEDS`/`BFILL`/`SEX` | `stay_unit_assignments.beds_booked/filler_beds/gender` | |
| `PINAD1..3` + Datum/Währung/Level | `deposit_requests` + `payments` | |
| `CANCELD/W/P*` | `cancellation_terms` Snapshot | |
| `PHONE/EMAIL/MATCH*` | `guests.*` / `reservations.name` | `MATCH`/`SOUND` → Suchindex (FULLTEXT/normalisiert) |
| `JINVNO`, `JNUMBER`, `JOURNAL*`, `JDAYNO` | `invoices.number`, `invoice_lines.position`, `cash_sessions.z_number` | Journalseite/-zeile entfallen |
| `JTAX`, `VAT`, `ACCOUNT_J` | `invoice_lines.tax_rate/account_number` (Snapshot) | |
| `JPTYPE/JPAMOUNT` | `payments` | |
| `USER`/`CDATE`/`WDATE` | `created_by`/`created_at`/`updated_at` | |
| `DELETE='Y'` | `deleted_at` (Stammdaten) | |
| `RUSER01..25`, `FUSER*`, `USER01..14`, `TYPE42..49` | `custom_fields` (JSON je Entity + Definition `custom_field_definitions`) **oder** strukturiert, nach Auswertung der Produktivnutzung | Alex klären (Frage 9 in 07) |
| `c_label/c_check/c_code/c_icons` | Lang-Dateien, Validation, Enums, `lookup`-Tabellen | UI-Texte nicht in DB |

## 5. Entfällt ersatzlos / nicht übernommen
- Alle `w_*` Tabellen; `c_lock`, `c_counter`, `c_program`, `c_printer` (Druck später evtl. `printers`), `s_updates`, `s_aupd`, `a_reports` (Reports als Code/Filament-Exports), `s_spool`, `s_userlog`, `pmsr_log`, `pmsi_log_request` (→ Laravel-Logging/Telescope), `merge_log`, `s_zip` (PLZ-Verzeichnis: externes Paket/Seed), `s_entrance`, `r_guest`/`r_firm`/`r_invoice` (Report-Parameter), Einmalimporte (`sihot_*`, `jour_keep`, `del_reser`, `tmp_*`), Trigger/Prozeduren (`ReadLabel`, `langnew/langdel`, `LogModification*`, `org_firm_converter`, `fill_dates_table`, `currencyExchange`, `pseudonymize` → Action `AnonymizeGuest`).
- Klartext-Kreditkarten (`s_guest.CC*`), PHP-Code in Daten (`VFUNCTION`, `PFUNCTION`), Blob-Spalten für Dateien (→ Storage + Pfad), `s_cash`-Pseudoreservierung (→ `receipts` mit eigener Rechnungsart).

## 6. Migrationsreihenfolge (Haus-DB, Vorschlag)
1. `audits` (Phase 1) → 2. `house_settings`, `calendar_days`, `closures` → 3. `unit_types`, `units`, `unit_blocks`, `meal_plans`, `guest_categories`, `tax_rates`, `accounts`, `articles`(+Kinder) → 4. `rate_plans`, `rate_prices`, `seasons`, `city_tax_rules` → 5. `guests`(+Blacklist; bei shared zentral), `reservation_types`, `reservations`, `reservation_stays`, `stay_*`, `unit_nights`, `reservation_participants`, `quotas*` → 6. Verpflegung (`reservation_meals`, `diets`) → 7. `reservation_items`, `payments`, `invoices`, `invoice_lines`, `cash_*` → 8. `room_status` (HK).
Zentral: `number_sequences` vor Phase 3 (Verwendung ab Phase 5/10).

## 7. Offene Modellierungsfragen
- Bett als eigene `units`-Zeile (Vorschlag) vs. Zählkapazität: beeinflusst Verfügbarkeitsrechnung (`unit_nights` je Bett) – Performance bei großen Hostels prüfen (z. B. 300 Betten × 365 Tage = ~110k Zeilen/Jahr, unkritisch).
- Gäste-Pool `shared`: Haus-DB referenziert `guest_id` ohne FK; Snapshot der Gastdaten in `reservations` (Name/Adresse zum Buchungszeitpunkt) sinnvoll, damit Rechnungen/Meldescheine nicht von späteren Stammdatenänderungen abhängen.
- Nummernkreis zentral, Verwendung in Haus-DB: Vergabe außerhalb der Haus-Transaktion → Lücken (D-R13); für Rechnungen Protokoll in `number_sequence_gaps` oder Vergabe in derselben Transaktion durch Haus-lokalen Kreis (Variante: GoBD-Kreise immer `house`-Scope).
- Zeitlich gültige Zimmervarianten (`DFROM/DTO`, Suffix 7-9) → `units.valid_from/valid_to` oder reine Historie über Audit? Fachlich klären.
- JSON-`custom_fields` vs. echte Spalten für Sonderfelder (`RUSERxx`).
