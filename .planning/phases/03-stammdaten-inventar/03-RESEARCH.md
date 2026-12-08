# Phase 3: Stammdaten & Inventar - Research

**Researched:** 2026-12-08
**Domain:** Laravel 13 / Filament 5 / Livewire 4, Mehrhaus-DB, MariaDB 10.11
**Confidence:** HIGH (Codebasis gelesen, Live-Stand nur lesend geprüft), Datenmodell MEDIUM

<user_constraints>
## User Constraints (from CONTEXT.md)

### Locked Decisions
#### Inventar
- **D-01:** Schlafsaal ist gleichzeitig bettweise UND als ganzer Saal buchbar. Phase 3 legt die Struktur an (Beziehung Saal/Betten); die Belegungsprüfung (Saal belegt = alle Betten, ein belegtes Bett sperrt den Saal) gehört zu den Reservierungen
- **D-02:** Geschlechtsbeschränkung je Zimmer fest: gemischt / nur Frauen / nur Männer (erweitert INV-05)
- **D-03:** Zwei Sperrarten: "defekt" (nicht verkaufbar) und "außer Betrieb" (zählt nicht zur Auslastung), mit Zeitraum und Grund als Freitext
- **D-04:** Zimmertypen frei anlegbar; Ausstattung als Häkchen aus pflegbarer Liste
- **D-05:** Zimmer werden einzeln angelegt; keine Sammel-Anlage

#### Nummernkreise
- **D-06:** Vorbelegt: Rechnung, Storno, Reservierung, Gast, Debitor; weitere anlegbar
- **D-07:** Je Kreis fortlaufend oder jährlich neu; Jahr im Präfix möglich (`R2027-0001`)
- **D-08:** Rechnung/Storno lückenlos (Nummer erst beim Festschreiben); andere Kreise dürfen Lücken haben. Hinweis an Alex: mit Steuerberater bestätigen

#### Artikel, Steuer, Verpflegung, Gäste
- **D-09:** Je Artikel freies Feld Erlöskonto, kein fester Kontenrahmen
- **D-10:** Steuersätze je Haus mit "gültig ab"; 0/7/19 % vorbelegt; keine Formeln, kein eval
- **D-11:** Verpflegungsarten und Gästekategorien vorbelegt (Roadmap), frei änderbar und erweiterbar
- **D-12:** Artikelname Deutsch und Englisch
- **D-13:** HP/VP bestehen aus Bausteinen (HP = Frühstück + Abend, VP = Frühstück + Mittag + Abend), änderbar
- **D-14:** Verknüpfung Zimmertyp/Verpflegungsart/Gästekategorie → Artikel kommt erst in Phase 4
- **D-15:** Gästekategorien mit optionalem Alter von/bis
- **D-16:** Steuer-/Fiskalrecht nur Deutschland
- **D-17:** Übrige Alt-Codegruppen (Kassentasten, Buchungsarten, Garantie-/Ratencodes, Farbcodes, Gutscheine) erst in der Phase, die sie braucht

#### Rechte
- **D-18:** Neue Rechte "Stammdaten ansehen", "Stammdaten ändern", "Zimmer sperren", frei an Rollen vergebbar; Nummernkreise nur Admin

#### Weiterhin gültig
- Nach dem Speichern zurück zur Übersicht (Wunsch Alex 08.12.)
- Jede Funktion auch als REST-Endpunkt und MCP-Tool (`.planning/API-MCP-KONVENTION.md`)

### Claude's Discretion
Kein eigener Abschnitt in CONTEXT.md.

### Deferred Ideas (OUT OF SCOPE)
- Sammel-Anlage von Zimmern
- Artikel-Verknüpfungen und Preise (Phase 4)
</user_constraints>

<phase_requirements>
## Phase Requirements
| ID | Kurz | Unterstützung |
|----|------|---------------|
| INV-01 | Zimmertypen, Belegung, Ausstattung | `room_types`, `amenities`, Pivot |
| INV-02 | Zimmer (Nummer, Etage, Typ, Status) | `rooms` |
| INV-03 | Units room/bed | `units` |
| INV-04 | Sperren | `unit_blocks`, Recht `units.block` |
| INV-05 | Geschlecht | `rooms.gender` (D-02) |
| MD-01 | Steuersätze | `tax_rates` + `tax_rate_values` |
| MD-02 | Verpflegung | `meal_types` + Bausteine |
| MD-03 | Gästekategorien | `guest_categories` inkl. `is_companion` (MD-03 verlangt das Kennzeichen) |
| MD-04 | Artikel | `articles`, `article_groups` (oder Textfeld), Einheit, Steuersatz, Erlöskonto |
| NUM-01 | Nummernkreise | zentrale Tabellen + Row-Lock |
</phase_requirements>

## Summary

Das Gerüst ist da: Verbindung `house`, `UsesHouseConnection`, `Auditable` (schreibt automatisch in die DB des Modells), `HouseDatabase::migrate`, `house:migrate`, `EnterHouse`, `HouseTool`, Rechtekatalog. Es gibt aber noch **kein einziges Fachmodell auf `house`** und keine Haus-Resource; Phase 3 setzt das Muster. Keine neuen Pakete.

Drei Punkte entscheiden über die Qualität: (1) Filament-Seiten müssen an das Haus gebunden werden, mit dem sie geöffnet wurden, sonst schreibt ein alter Tab nach Hauswechsel in die falsche DB. (2) Der Nummernzähler braucht ein Sperrmuster ohne Deadlock bei Erstanlage und einen echten Zwei-Prozess-Test ausserhalb von `RefreshDatabase`. (3) Haus-Migrationen laufen live nicht automatisch: `house:migrate` mit Dump vorher, bevor Code gespeichert wird.

## Project Constraints (CLAUDE.md, Runbook)
- Repo ist die Live-App: gespeicherte Datei sofort aktiv. PHP/artisan nur per `ssh root@192.168.178.134`, als `www-data`; nach sshfs-Schreiben `chown`.
- Tests nur `pms_test` / `pms_test_house_*`, MariaDB, nicht parallel (Runner). Nie `config:cache`, `migrate:fresh|rollback|db:wipe` gegen Live. Produktionscode löscht nie DBs.
- Fachdaten in Haus-DB, Hotel/Hostel einheitlich `units`. Fachlogik nur in Actions. Keine hart codierten Texte (de/en, Paritätstest).
- Test-zuerst; Commit pro Task (`Txx:`); Gwen aus; Blätter ca. 80 Zeilen. Neue Blade-Klassen: `npm run build`.

## Architectural Responsibility Map
| Fähigkeit | Primär | Sekundär |
|-----------|--------|----------|
| Validierung + Rechte | `app/Actions` | Filament `canX` nur Sichtbarkeit |
| Inventar, Stammdaten | Haus-DB | - |
| Nummernkreise + Zähler | zentrale DB | Haus-Dokumente speichern nur die formatierte Nummer |
| Hauswahl | `SetCurrentHouse` (UI), `EnterHouse` (API/MCP) | - |

## Standard Stack
Vorhanden: laravel/framework ^13.17, filament ^5.12, laravel/mcp ^1.3, pest ^5.3, Sanctum, Scramble; PHP 8.4.28 (pcntl/posix vorhanden), MariaDB 10.11.19, REPEATABLE-READ [VERIFIED: Container]. **Keine neuen Pakete**, daher kein Package-Audit. Nicht: spatie/translatable (zwei Spalten `name_de`/`name_en`), Sequence-Pakete, MariaDB `SEQUENCE`/AUTO_INCREMENT (nicht lückenlos).

## Architecture Patterns

```
Filament-Seite --SetCurrentHouse(Session)--+
REST --ResolveApiHouse(X-House-Id)---------+--> Action (Recht + Validierung) --> Haus-Modell --> pms_house_N (+audits)
MCP HouseTool(house_id) --EnterHouse-------+          \--> EffectivePermissions (zentral)
Admin --> NumberSequence-Actions --> pms (number_sequences, number_counters)
```

### P1: Haus-Migrationen
- Pfad `database/migrations/house`, Buchführung in der `migrations`-Tabelle der jeweiligen Haus-DB. Das normale `migrate` sieht sie nicht.
- Neue Häuser: `HouseObserver` -> `ProvisionHouseDatabase` (bei `pms.auto_provision`). **Bestehende Häuser: nur manuell** `runuser -u www-data -- php artisan house:migrate` (Fehler je Haus, Exit 1, andere laufen weiter).
- Live: `pms_house_1`, `pms_house_2`, beide nur mit `audits` [VERIFIED].
- Ablauf (eigener Plan-Schritt, vor dem ersten Code, der die Tabellen nutzt): Runbook Abschnitt 4 plus Dump **beider Haus-DBs und `pms`**, Restore-Probe der Haus-Dumps in `pms_test_house_*`, `house:migrate 1`, prüfen, dann `house:migrate`. Runbook-Satz "Haus-DBs nicht anfassen" galt für 01.1; im Phasen-Runbook ausdrücklich ersetzen.
- MariaDB-DDL ist nicht transaktional: eine Tabelle je Migration; Vorbelegungen in eigenen Datenmigrationen, in Transaktion, ohne `app/`-Klassen (Muster Migration 100004). So bekommen alte und neue Häuser dieselben Startwerte, und Löschungen durch Benutzer kommen nicht zurück.
- Alle Migrationen nur additiv.

### P2: Haus-Modelle
`use UsesHouseConnection, Auditable;` auf **jedem** Haus-Modell. Zusätzlich:
- Transaktionen: `DB::connection('house')->transaction()`. `DB::transaction()` schützt nur `pms`.
- Rules: `Rule::unique(Room::class, 'number')` (löst zu `house.rooms` auf [VERIFIED: DatabaseRule::resolveTableName]), nie `'unique:rooms'`.
- `DB::table()` nur als `DB::connection('house')->table()`.
- Keine FKs/Joins auf zentrale Tabellen.
- Pivot-`sync` (Ausstattung, Verpflegungs-Bausteine) feuert keine Model-Events: in der Action `recordAudit(...)`.
- Kein hartes Löschen referenzierbarer Stammdaten: `is_active`, FK `restrictOnDelete` (Phase 4/5 referenziert) [ASSUMED].

### P3: Datenmodell (Empfehlung, MEDIUM)
- `room_types`(code, name_de, name_en, max_occupancy, is_dorm), `amenities`, `amenity_room_type`.
- `rooms`(number unique, floor, room_type_id, gender enum mixed|female|male default mixed, is_active).
- `units`(room_id, kind room|bed, label, is_active). Jedes Zimmer hat genau eine `room`-Unit; Schlafsaal zusätzlich je Bett eine `bed`-Unit. D-01 folgt aus gemeinsamem `room_id`, kein `parent_id` nötig. Room-Unit wird von der Zimmer-Action angelegt; Betten einzeln.
- `unit_blocks`(unit_id, kind defective|out_of_service, starts_on, ends_on, reason). Sperre der Room-Unit eines Saals meint den ganzen Saal; Auswertung in Phase 5. Datumssemantik festlegen (siehe A1).
- `tax_rates`(name) + `tax_rate_values`(tax_rate_id, valid_from, rate decimal(5,2), unique(tax_rate_id, valid_from)).
- `meal_types`(code, name_de, name_en) + `meal_type_components`(meal_type_id, component_id); keine Selbstreferenz und keine Verschachtelung zulassen.
- `guest_categories`(name_de, name_en, age_from?, age_to?, is_companion).
- `articles`(name_de, name_en, article_group, unit, tax_rate_id, revenue_account string null). Kein Preis (Phase 4).

### P4: Filament gegen Haus-DB, Hausbindung (wichtigster Punkt)
`SetCurrentHouse` ist persistente Livewire-Middleware und läuft bei `/livewire/update` **vor** der Hydrierung; `ModelSynth` lädt `$record` per `(new $class)->newQueryForRestoration()` also aus der dann verbundenen DB [VERIFIED: vendor]. Das Haus kommt aber aus der **Session**, nicht aus der Komponente. Folge: Tab A zeigt Zimmer 5 aus Haus 1, in Tab B Wechsel auf Haus 2, Speichern in Tab A trifft Zimmer 5 in Haus 2. Ebenso: `SwitchHouseController` macht `redirect()->back()`, auf `/admin/rooms/5/edit` erscheint dann das fremde Zimmer.

Pflicht: ein Trait für **alle** Haus-Pages (List/Create/Edit, auch eigene Pages/RelationManager):

```php
trait BoundToHouse
{
    #[Locked]
    public ?int $boundHouseId = null;

    public function mountBoundToHouse(): void
    {
        $this->boundHouseId = app(CurrentHouse::class)->house?->id;
    }

    public function hydrateBoundToHouse(): void
    {
        abort_unless($this->boundHouseId === app(CurrentHouse::class)->house?->id, 409);
    }
}
```
Besser als 409 (UX): Redirect auf die Übersicht mit Hinweis. Zusätzlich beim Hauswechsel von Datensatz-URLs auf die Übersicht leiten. Hook-Reihenfolge per Test absichern [ASSUMED: hydrate-Trait-Hook läuft vor Actions]. Ist die ID im anderen Haus nicht vorhanden, wirft schon die Hydrierung 404 (unkritisch).

- Gemeinsame Basis `canAccess()`: Haus vorhanden **und** `CurrentHouse->available` **und** `EffectivePermissions::can(user, house, 'masterdata.view')`; create/edit `masterdata.manage`. Ohne `available`-Prüfung entstehen SQL-Fehler. Filaments Default (ohne Policy) erlaubt alles, also alle `can*` überschreiben (Muster `AccessRoleResource`), `canDeleteAny` false.
- Schreiben nur über Actions: `handleRecordCreation`/`handleRecordUpdate` mit `ValidationException`-Mapping auf `data.*` (Muster `Roles/Pages/CreateRole`). Auch Tabellen- und Delete-Aktionen.
- Redirect auf Übersicht ist panelweit konfiguriert; eigene Pages selbst weiterleiten (`SaveRedirectTest`).
- `Livewire::test` durchläuft keine Middleware: Test verbindet Haus selbst (`HouseDatabase::connect` + `app()->instance(CurrentHouse::class, ...)`). Mindestens ein HTTP-GET je Resource.

### P5: Nummernkreise
Zentral: `number_sequences`(key, house_id null = firmenweit, prefix, start_value, digits, reset never|yearly, gapless) und `number_counters`(sequence_id, period int: 0 oder Jahr, next_value, unique(sequence_id, period)). Eindeutigkeit der Definition: NULL ist in Unique-Indizes nicht eindeutig, daher generierte Spalte `COALESCE(house_id,0)` oder `house_id` 0 = firmenweit. Präfix-Platzhalter `{YEAR}`/`{YY}` per `strtr`. Jahr = Belegdatum in Haus-Zeitzone (als Parameter übergeben).

```php
// in einer Transaktion, DB::transaction($fn, 5)
$c->statement('INSERT INTO number_counters (sequence_id, period, next_value) VALUES (?,?,?)
               ON DUPLICATE KEY UPDATE sequence_id = sequence_id', [$id, $period, $start]);
$row = $c->table('number_counters')->where(['sequence_id'=>$id,'period'=>$period])->lockForUpdate()->first();
$c->table('number_counters')->where('id', $row->id)->update(['next_value' => $row->next_value + 1]);
```
Nicht `insertOrIgnore` + `FOR UPDATE`: INSERT IGNORE nimmt bei Duplikat nur eine Shared-Sperre, zwei Transaktionen blockieren sich beim Upgrade [ASSUMED, InnoDB-Verhalten; der Paralleltest prüft es]. Retry-`attempts` wirkt nur auf der äussersten Transaktion.

**Lückenlos über zwei DBs (D-08):** Rechnungen liegen in der Haus-DB, Zähler zentral; zwei Verbindungen = nicht atomar. Lösung: gleicher MariaDB-Server und DB-User `pms` (Grants auf beide [VERIFIED]), daher kann die Vergabe **auf der Verbindung `house` mit qualifiziertem Namen** (`pms.number_counters`, Name aus `config`) in derselben Transaktion wie die Rechnung laufen. Also Signatur `allocate(NumberSequence $s, ?Connection $on = null)` und Tabellennamen immer qualifizieren. In Phase 3 mindestens ein Test: Rollback auf `house` gibt die Nummer zurück (nur in der Concurrency-Suite möglich, da `house` unkommittete Daten der Test-Transaktion nicht sieht).

Regeln: Admin-only in der Action; zentrale Resource ohne Hausbindung; Definition `Auditable`, Zähler nicht. Startwert/Reset nach erster Vergabe nicht rückwärts änderbar (sonst Dubletten) [ASSUMED]. Phase 3 vergibt noch keine Nummern fachlich: kein REST/MCP zum Ziehen einer Nummer.
Vorbelegung D-06: idempotente Action je Haus (in `ProvisionHouseDatabase` aufrufen) plus zentrale Datenmigration für Haus 1 und 2. Hinweis: Observer ist in Tests aus (`auto_provision=false`).

### P6: Rechtekatalog
`config/pms-permissions.php` ergänzen:
```php
'masterdata' => ['masterdata.view', 'masterdata.manage'],
'units' => ['units.block'],
```
Mitzuziehen: `lang/{de,en}/pms.php` (`permission.groups.*`, `permission.masterdata.view.label|helper` usw.); `PermissionCatalogTest` (exakte Liste **und** Literal-Regex um `masterdata\.`/`units\.` erweitern, sonst bleiben Tippfehler unentdeckt); nach weiteren fest verdrahteten Schlüssellisten in Tests greppen (RightsMatrix, UserRights). RoleForm/Matrix bauen sich aus dem Katalog. Startrollen: nichts automatisch vergeben ausser Alex wünscht es (Frage Q1). `units.block` ohne `masterdata.view`: Sperr-Seite/Action muss eigenständig lesbar sein.

### P7: REST/MCP
Je Funktion: Action -> Controller `Api/V1` + Resource -> Route **in der `ResolveApiHouse`-Gruppe** -> `HouseTool` (erste Zeile `$this->enterHouse($request)`) -> `PmsServer::$tools` -> Zeile in `ParityTest` -> je Recht Erlaubt/Verboten für REST und MCP. Nummernkreise: zentral, `PmsTool` + `AdminOnly`.
- Actions bekommen `(User $actor, House|int $house, ...)` und prüfen das Recht selbst; Datensatz-IDs erst **nach** Rechteprüfung auflösen, keine Modellbindung.
- `ParityTest` verlangt Route<->Tool; ein Tool darf mehrere Routen abdecken.
- `PmsServer::$defaultPaginationLength = 50`: mit den neuen Tools wird die Grenze voraussichtlich überschritten. Entweder wenige Tools (je Entität list/save/delete bzw. ein parametrisierter Typ für die einfachen Lookups) oder Paginierung anheben und `tools/list` testen (auch `maxPaginationLength` prüfen) [ASSUMED].
- Gemeinsame Basis für die einfachen Lookups (Ausstattung, Gästekategorie, Verpflegung) spart Code, Parität bleibt je Route.

### Anti-Patterns
Haus-ID aus Request-Body statt `EnterHouse`; Queries in `static` Eigenschaften oder Options ausserhalb von Closures (laufen vor der Verbindung); `max()+1`; `exists`-Regel ohne Verbindung; Fachlogik in Filament.

## Don't Hand-Roll
| Problem | Nutzen |
|---------|--------|
| Hauszugang | `EnterHouse` / `SetCurrentHouse` |
| Audit | `Auditable` |
| Rechte | `EffectivePermissions::can` |
| Fehlerformat | `ApiErrors`, `PmsTool` |
| Haus-Migration | `house:migrate` |

## Runtime State
Additive Phase, keine Umbenennung. Relevant: zwei Live-Haus-DBs brauchen Migration; zentrale Migrationen + Vorbelegung Nummernkreise für Haus 1/2; `npm run build` bei neuen Klassen.

## Common Pitfalls
1. Stale Tab / Hauswechsel schreibt ins falsche Haus (P4).
2. Code live vor `house:migrate`: 500 für alle Benutzer.
3. `DB::transaction`/`unique:` auf der falschen Verbindung.
4. Deadlock bei erster Zählerzeile (P5).
5. Globale Pest-Funktionen: `readyHouse()`/`connectedDb()` stehen in `SetCurrentHouseTest`; für Wiederverwendung nach `tests/Pest.php` verschieben, nicht doppelt definieren.
6. `CurrentHouse` ist scoped und die Verbindung prozessglobal: in Tests nach Hauswechsel neu setzen.

## Validation Architecture
| | |
|---|---|
| Framework | Pest 5.3, `phpunit.xml`, `tests/TestCase.php` (DB-Guard), `tests/Pest.php` |
| Voll | `ssh root@192.168.178.134 'cd /var/www/pms && test ! -f bootstrap/cache/config.php && rtk test runuser -u www-data -- env -u DB_DATABASE -u DB_URL php artisan test'` |
| Schnell | gleich, mit `--filter=Name` |

| Req | Verhalten | Datei (alle neu, Wave 0) |
|-----|-----------|--------------------------|
| INV-01..03,05 | Anlegen, Room-/Bed-Units, Geschlecht, Daten nur im gewählten Haus | `tests/Feature/Inventory/RoomsTest.php` |
| INV-04 | Sperrarten, Zeitraum, `units.block` erlaubt/verboten | `Inventory/UnitBlocksTest.php` |
| MD-01..04 | Vorbelegung nach `migrate`, gültig-ab, HP/VP-Bausteine, DE/EN | `MasterData/*Test.php` |
| D-18 | Katalog, `canAccess`, Action-Verbote | `Rights/PermissionCatalogTest.php` (ändern), `MasterData/AccessTest.php` |
| Hausbindung | Seite in Haus A öffnen, `CurrentHouse` auf B, `save` schreibt nichts in B | `Inventory/HouseBindingTest.php` |
| NUM-01 | Format, jährlich, Scope, Admin-only | `Numbering/NumberSequenceTest.php` |
| NUM-01 parallel | nie doppelt; Rollback gibt Nummer zurück | `tests/Concurrency/NumberAllocationTest.php` |
| SC6 | REST + MCP + Parität | `Api/*`, `Mcp/*`, `Mcp/ParityTest.php` |

**Echter Paralleltest unter den Projektregeln** ("keine parallelen Tests" betrifft den Runner; ein Test darf Kindprozesse starten):
- `RefreshDatabase` gilt für ganz `Feature`; Kindprozesse sähen die Daten nicht. Daher eigene Suite `tests/Concurrency` (in `phpunit.xml` ergänzen; `pest()->extend(TestCase::class)->in('Concurrency')` ohne `RefreshDatabase`, DB-Guard greift weiter).
- `beforeEach`: `artisan migrate:fresh` (nur nach Guard, also `pms_test`); `afterEach`: `RefreshDatabaseState::$migrated = false` und `dropTestHouseDatabases()`, damit Feature-Tests sauber neu aufbauen. Kein `DatabaseTruncation` (löscht die Startrollen aus Migration 100004).
- Worker `tests/Concurrency/allocate-worker.php`: bootet die App, **bricht ab, wenn DB != `pms_test`**, zieht N Nummern, gibt JSON aus. Start per `Process`/Symfony Process mit explizitem Env (`APP_ENV=testing`, `DB_DATABASE=pms_test`, Hauspräfix, `DB_URL=''`). Kein `pcntl_fork` (geteilter PDO-Socket).
- Fall 1 deterministisch: Elternprozess vergibt in offener Transaktion; Kind gestartet; nach ca. 2 s läuft es noch (blockiert); Commit; Kind erhält n+1.
- Fall 2 Last: 4 Worker x 25 ab **leerem** Zähler, Start-Barriere (Datei oder Zeitpunkt): 100 eindeutige, lückenlose Werte, keine Fehler.
- Gegenprobe beim Entwickeln: ohne `lockForUpdate` muss der Test rot werden.

Sampling: je Task `--filter`, je Welle volle Suite; zusätzlich Runbook-Smoke (Login 200, Admin-Prüfung inkl. neuer URLs).

## Security Domain
| ASVS | Control |
|------|---------|
| V2/V3 | unverändert (Filament, Sanctum) |
| V4 | Action-Prüfung + `EnterHouse`; IDOR zwischen Häusern durch DB-Trennung + Hausbindung; Nummernkreise `is_admin` |
| V5 | Validator in Actions, `fillable` eng, Enums per `Rule::in`; Präfix ohne eval, Zeichen begrenzen |
| V6 | nicht betroffen |

Bedrohungen: Cross-House-Write (P4); doppelte Belegnummer (P5); SQL-Injection über qualifizierten DB-Namen (nur aus `config`, Muster prüfen).

## Environment Availability
PHP 8.4.28, pcntl, MariaDB 10.11.19, Grants für `pms`, `pms_test`, `*_house_%` vorhanden. Nichts fehlt.

## Assumptions Log
| # | Annahme | Risiko |
|---|---------|--------|
| A1 | Sperre als `[starts_on, ends_on)` (Ende = wieder frei), Ende optional offen | Phase-5-Verfügbarkeit um einen Tag falsch |
| A2 | "Status" in INV-02 = aktiv/inaktiv; Reinigungsstatus Phase 11 | fehlendes Feld |
| A3 | Nummernkreise werden je Haus vorbelegt (Scope später änderbar vor erster Vergabe) | Debitor/Gast eher firmenweit |
| A4 | Deaktivieren statt Löschen | UX-Erwartung |
| A5 | InnoDB-Lockverhalten, Trait-Hook-Reihenfolge, MCP-Paginierung wie beschrieben | durch Tests absichern |

## Open Questions
1. Sollen Startrollen (z. B. Rezeption: `masterdata.view`, `units.block`) vorbelegt werden? Empfehlung: nein, Alex vergibt selbst, oder kurz nachfragen.
2. Debitor/Gast firmenweit oder je Haus vorbelegen (A3)?
3. D-08: Steuerberater-Bestätigung steht aus; Lückenprotokoll (NUM-03) erst Phase 10.
4. REQUIREMENTS MD-04 verlangt "Detailklärung vor Phase-Planung"; CONTEXT D-09/D-12/D-14 deckt das für den Stamm ab, "Artikelgruppe" und "Einheit" sind nicht entschieden. Empfehlung: Freitext bzw. kleine pflegbare Liste.

## Sources
Primär: Codebasis (`HouseDatabase`, `HouseMigrate`, `EnterHouse`, Middleware, Rechte, Tests), `vendor` (PersistentMiddleware, ModelSynth, DatabaseRule), Live-Container lesend (DB-Liste, Tabellen, Grants, Versionen), Planungsdokumente. Keine Web-Recherche.
