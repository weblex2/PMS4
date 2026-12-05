# Phase 1: Fundament - Research

**Researched:** 2026-12-05
**Domain:** Laravel 13 Multi-DB (eigene Lösung), Filament 5 Panel/Auth/MFA, Audit-Log, Pest gegen MariaDB
**Confidence:** MEDIUM-HIGH (Filament-API aus offiziellen 5.x-Docs; Transaktions-Verhalten per Experiment verifiziert; Filament-Menü-/Render-Hook-Details nicht verifiziert)

<user_constraints>
## User Constraints (from CONTEXT.md)

### Locked Decisions
Alle D-01 bis D-18 aus `01-CONTEXT.md` sind locked. Kurzfassung der planungsrelevanten:
- D-01/02/03: Rollen Admin, Rezeption, Housekeeping, Buchhaltung (spatie/laravel-permission); Login E-Mail+Passwort; 2FA optional pro User, Default AUS (auch Admins); Filament-Panel `/admin`, `APP_LOCALE=de`, nur `users.is_active = true`.
- D-04: User <-> mehrere Häuser; Hauswechsel per Hausumschalter im Menü (nur zugeordnete Häuser).
- D-05/06: Je Haus DB `pms_house_<id>` (Präfix `config('pms.house_db_prefix')`); zentrale DB `pms`: users, roles, houses, house_user, Sessions, Jobs; Haus-DB: Fachdaten inkl. Audit-Log.
- D-07: Eigene schlanke Lösung, KEIN stancl/tenancy. Verbindung `house` (database=null), Umschalten per `config()` + `DB::purge('house')`, Migrationen in `database/migrations/house`, Artisan-Befehl für Anlage/Migration.
- D-08: Haus anlegen = DB anlegen + migrieren; hausübergreifende Berichte nur per Aggregation.
- D-10: `HouseDatabase::create()` prüft Name (`[a-z0-9_]`, Präfix), überschreibt/löscht nie; Produktionscode löscht nie DBs.
- D-11: DB-User `pms`: nur `pms`, `pms_house_%`, `pms_test`, `pms_test_house_%`; kein GRANT OPTION.
- D-12: Audit-Log in Haus-DB (T15 Tabelle + Trait `Auditable`, T16 `audit:prune` + Schedule), 10 Jahre.
- D-13..16: Tests nur gegen `pms_test` (MariaDB, nie SQLite); `RefreshDatabase` für zentrale DB; Haus-DBs per Helper `dropTestHouseDatabases()` in `afterEach`; kein `--parallel`; fertig = `php artisan test` grün; Commit je Task mit Prefix `Txx:`.
- D-17: Reihenfolge T01,T02,T09 -> T03,T04,T05 -> T06,T10 -> T07,T08,T12,T13,T14,T15 -> T11,T16. D-18: T04-T08 sind Architekturteile (besonders sorgfältig).
- Task-Tabelle T01-T16 (siehe CONTEXT) ist der Zuschnitt; T01, T02, T09 erledigt.

### Claude's Discretion
Aufteilung in GSD-Plans (Reihenfolge, Gruppierung der Micro-Tasks) liegt beim Planner, solange Abhängigkeiten und locked Decisions eingehalten werden. Feste IP für CT 105 / Subdomain nicht Teil der Code-Planung.

### Deferred Ideas (OUT OF SCOPE)
- Inventar, Preise, Reservierungen (Phase 2 ff.)
- Hausübergreifende Ansicht in gemeinsamer Oberfläche (v2)
- Englische Oberfläche
</user_constraints>

<phase_requirements>
## Phase Requirements

| ID | Description | Research Support |
|----|-------------|------------------|
| TEST-01 | Pest gegen `pms_test`, Haus-Test-DBs gelöscht per Helper | Abschnitt "Test-Isolation" (CREATE DATABASE bricht Transaktion: verifiziert) |
| AUTH-01 | Login `/admin` deutsch, nur `is_active` | Filament `FilamentUser::canAccessPanel`, `->login()` |
| AUTH-02 | 4 Rollen | erledigt (T09) |
| AUTH-03 | Admin verwaltet User + Rollen + Häuser | Resource-Muster, spatie `syncRoles`, Pivot-Select |
| AUTH-04 | 2FA optional, Default aus | Filament App-Authentication ohne `isRequired` |
| HOUSE-01 | Haus-Stammdaten zentral | erledigt (T02) |
| HOUSE-02 | User<->House n:m | `belongsToMany`, T03 |
| HOUSE-03 | Verbindung `house`, connect() | `HouseDatabase::connect` |
| HOUSE-04 | create/migrate/Observer | `connectUsing`, `Artisan::call('migrate', ...)` |
| HOUSE-05 | `SetCurrentHouse` + Umschalter | Panel-`authMiddleware(isPersistent)`, Render-Hook |
| HOUSE-06 | Haus-Resource | Filament Resource (zentrale Verbindung) |
| AUDIT-01 | Audit-Log Haus-DB mit User+Zeit | eigener Trait + Modell, `house`-Connection |
| AUDIT-02 | 10 Jahre, `audit:prune` | Command + Schedule |
</phase_requirements>

## Summary

Alles Notwendige ist mit dem installierten Stack machbar; die Pakete lösen laut CONTEXT mit Laravel 13 auf. Filament 5.12.4 (veröffentlicht 2026-11-30) benötigt nur `php ^8.2` plus `chillerlan/php-qrcode` und `pragmarx/google2fa` (für MFA) [VERIFIED: Packagist p2 filament/filament.json]. **Wichtigster Befund:** `CREATE DATABASE` auf der zentralen Verbindung beendet die offene Test-Transaktion von `RefreshDatabase` und der Teardown wirft danach `PDOException: There is no active transaction` [VERIFIED: PDO-Experiment auf CT 105, 2026-12-05, `inTransaction()` = false, `rollBack()` wirft]. Die Spec in T04 ("über `DB::connection()`") ist deshalb zu ändern: DB-Anlage über eine **eigene, kurzlebige Verbindung** (`DB::connectUsing('house_admin', [...config house..., 'database' => null], force: true)`; `connectUsing` existiert in Laravel 13.45 [VERIFIED: vendor/.../DatabaseManager.php]). Damit bleibt die Transaktion auf `pms_test` intakt und `RefreshDatabase` funktioniert weiter. Das hilft auch in Produktion (kein impliziter Commit auf der Request-Verbindung).

Filament-Tenancy (`->tenant(House::class)`) bietet zwar fertigen Umschalter, verändert aber URLs (`/admin/{id}/...`, `/admin` leitet um bzw. braucht Tenant) und würde den T10-Test (`GET /admin` -> 200) und die locked Tasks T08 (Session-Middleware) / T11 (Umschalter im Menü) aushebeln. **Empfehlung: Filament-Tenancy NICHT verwenden.** Stattdessen Session `house_id` + Middleware `SetCurrentHouse` als persistente Panel-`authMiddleware`, und ein kleiner eigener Umschalter (Render-Hook + Route/Livewire-Action). Das entspricht D-07/D-08 und dem Task-Zuschnitt.

Für Audit-Log: eigenes Modell + Trait (kein Paket). `owen-it/laravel-auditing` 14.0.7 (Laravel 13 ok) und `spatie/laravel-activitylog` 5.1.6 (Laravel 13, PHP 8.4) existieren [VERIFIED: Packagist], bringen aber Konfigurations-Verbindung statisch, polymorphe Relationen und Unveränderlichkeit nicht von sich aus; ein eigener Trait (~50 Zeilen) auf der `house`-Connection ist einfacher, fixiert die Verbindung und ist für Gwen/Claude sauber testbar.

**Primary recommendation:** Eigene Lösung wie locked; DB-Anlage über separate `connectUsing`-Verbindung (NICHT die Test-Transaktionsverbindung); Filament ohne Tenancy; MFA mit Filament-eigenem App-Authentication (optional); Audit eigener Trait.

## Architectural Responsibility Map

| Capability | Primary Tier | Secondary Tier | Rationale |
|------------|-------------|----------------|-----------|
| Login/Session, is_active | Frontend Server (Filament/Laravel) | DB zentral | Auth-Cookies/Session in `pms`, `canAccessPanel` am User |
| Rollen/Rechte | API/Backend (spatie) | DB zentral | `model_has_roles` zentral |
| Haus-DB anlegen/migrieren | API/Backend (Service+Artisan) | DB-Server | DDL über eigene Verbindung; nie Löschen |
| Aktuelles Haus pro Request | API/Backend (Middleware) | Session | Session `house_id`, Zugehörigkeit gegen `house_user` |
| Hausumschalter | Frontend Server (Filament Render-Hook) | Backend (Route) | UI im Menü, Wechsel serverseitig geprüft |
| Audit-Log | API/Backend (Trait) | Haus-DB | Schreiben in `house`-Connection, User-ID zentral (ohne FK) |
| Audit-Prune | Backend (Scheduler) | Haus-DBs | Schleife über alle Häuser |

## Standard Stack

### Core
| Library | Version | Purpose | Why Standard |
|---------|---------|---------|--------------|
| laravel/framework | 13.45.0 (installiert) | Basis | [VERIFIED: composer show] |
| spatie/laravel-permission | 8.5.2 (installiert) | Rollen | [VERIFIED: composer show] |
| pestphp/pest | 5.3.7 + pest-plugin-laravel 5.0.1 (installiert) | Tests | [VERIFIED: composer show] |
| filament/filament | ^5.12 (aktuell 5.12.4, 2026-11-30) | Panel, Login, Resources, MFA | locked in CONTEXT; Livewire 4.4.x kommt transitiv [VERIFIED: Packagist; CONTEXT: composer --dry-run grün] |

### Supporting (transitiv durch Filament)
| Library | Purpose |
|---------|---------|
| pragmarx/google2fa ^8\|^9, pragmarx/google2fa-qrcode, chillerlan/php-qrcode | TOTP-App-Authentifizierung für MFA [VERIFIED: Filament `require`] |

### Alternatives Considered
| Instead of | Could Use | Tradeoff |
|------------|-----------|----------|
| Eigener Audit-Trait | owen-it/laravel-auditing 14.0.7 | Paket deckt Diff-Speicherung ab, aber Connection/Tabelle in Haus-DB und Unveränderlichkeit trotzdem Eigenbau; mehr Konfiguration als Code |
| Eigener Audit-Trait | spatie/laravel-activitylog 5.1.6 | dito; Fokus Activity-Feed statt Revisionssicherheit |
| Filament-Tenancy | eigener Umschalter | Tenancy ändert URLs, kollidiert mit T08/T10-Test/T11 |
| Filament MFA | laravel/fortify | Filament-MFA reicht, Fortify = zweites Auth-System |

**Installation (T10, nur claude, Container, 2 GB RAM):**
```bash
ssh root@192.168.178.134 'cd /var/www/pms && COMPOSER_MEMORY_LIMIT=-1 composer require filament/filament:"^5.12" -W --no-interaction'
ssh root@192.168.178.134 'cd /var/www/pms && php artisan filament:install --panels --no-interaction'
```
Container: 2048 MB RAM, 512 MB Swap, ~1,8 GB verfügbar [VERIFIED: free -m] - Composer-Resolve sollte reichen; `COMPOSER_MEMORY_LIMIT=-1` setzen, keine parallelen Prozesse (php-fpm/Queue-Worker vorher nicht nötig stoppen, aber nichts anderes Schweres laufen lassen). **Kein Node im Container** [VERIFIED: `which node npm` leer]: Das Filament-Panel selbst braucht KEIN npm - `filament:install --panels` / `filament:assets` publizieren vorkompilierte Assets nach `public/` (composer `post-autoload-dump` ruft `filament:upgrade`). Nur ein **eigenes Theme** (`make:filament-theme`) braucht Tailwind/Vite/npm [CITED: filamentphp.com/docs/5.x/styling/overview] -> Theme gehört NICHT in Phase 1 (Designer-Spec "nach T10"): entweder Theme lokal auf dem Pi-Host bauen und `public/build` committen/kopieren, oder Node im CT installieren (Entscheidung Alex, Open Question 3). Default-Theme + `->colors([...])` funktioniert ohne npm.

## Package Legitimacy Audit

| Package | Registry | Age | Source | slopcheck | Disposition |
|---------|----------|-----|--------|-----------|-------------|
| filament/filament | Packagist | Jahre, Stable 5.12.4 (2026-11-30) | github.com/filamentphp/filament | nicht ausgeführt (PHP/Packagist; slopcheck deckt Packagist nicht ab) | Approved (offizielle Docs, bereits per `composer --dry-run` aufgelöst); T10 ist ohnehin claude-only mit Review von `composer.lock`-Diff |

**Packages removed:** none. **Flagged [SUS]:** none. Keine weiteren neuen Pakete in Phase 1 (Audit = Eigenbau). Transitive Filament-Abhängigkeiten (pragmarx/google2fa etc.) kommen aus Filaments eigenem `require` [VERIFIED: Packagist].

## Architecture Patterns

### System Architecture Diagram

```
Browser -> nginx -> Laravel (HTTP Kernel)
   |                    |
   | /admin/login       v
   |            Filament Panel 'admin'
   |              middleware: session, CSRF
   |              login (Filament Login Page) -> users (central DB 'pms')
   |              FilamentUser::canAccessPanel -> is_active ? 200 : 403
   |              authMiddleware (isPersistent):
   |                 SetCurrentHouse
   |                   session('house_id') ? : erstes zugeordnetes Haus
   |                   user->houses()->whereKey(id) else 403 / Fallback
   |                   HouseDatabase::connect(house)  -> config + purge('house')
   v                                |
Resources                           v
  central: User, House  --> connection 'mariadb' (pms)
  house-bound (Phase 2+) -> connection 'house' (pms_house_<id>)
  Auditable models --saved/deleted--> audits (house DB) { user_id, user_name, event, old/new json }

Haus anlegen (Filament HouseResource Create)
   House::created (Observer) -> HouseDatabase::create()  [connectUsing 'house_admin', database=null, CREATE DATABASE]
                              -> Artisan house:migrate {id} [migrate --database=house --path=database/migrations/house --force]
Scheduler daily -> audit:prune: foreach House -> connect -> DELETE audits WHERE created_at < now()-10y
```

### Recommended Project Structure
```
app/
├── Services/HouseDatabase.php         # create/exists/connect/current/migrate
├── Http/Middleware/SetCurrentHouse.php
├── Observers/HouseObserver.php
├── Models/Concerns/UsesHouseConnection.php   # protected $connection = 'house'
├── Models/Concerns/Auditable.php
├── Models/Audit.php                   # connection 'house', append-only
├── Console/Commands/HouseMigrate.php, AuditPrune.php
├── Filament/Resources/{HouseResource,UserResource}/...
└── Providers/Filament/AdminPanelProvider.php
database/migrations/house/             # Haus-Migrationen (T15 audits)
```
Laravel scannt `database/migrations` NICHT rekursiv: Unterordner `house/` wird von zentralem `migrate` ignoriert [ASSUMED: bekanntes Laravel-Verhalten, Migrator::getMigrationFiles nutzt `glob($path.'/*_*.php')`; im T06-Test absichern: zentrales `migrate` erzeugt keine Haus-Tabellen].

### Pattern 1: DB anlegen ohne Test-Transaktion zu zerstören
**Wann:** `HouseDatabase::create()` (T04).
```php
// Source: Laravel 13 DatabaseManager::connectUsing [VERIFIED: vendor]; Verhalten implizit-Commit [VERIFIED: PDO-Experiment]
private function adminConnection(): \Illuminate\Database\Connection
{
    $cfg = array_merge(config('database.connections.house'), ['database' => null]);
    return DB::connectUsing('house_admin', $cfg, force: true);   // force = purge + neu
}

public function create(House $house): string
{
    $name = $this->assertValidName($house);              // ^[a-z0-9_]+$ und str_starts_with(prefix)
    if ($this->exists($house)) { throw new RuntimeException("Datenbank $name existiert bereits"); }
    $this->adminConnection()->statement(
        "CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    );
    return $name;
}
public function exists(House $house): bool
{   // information_schema über zentrale Verbindung ist ok (reines SELECT, kein Commit)
    return DB::selectOne('SELECT COUNT(*) AS c FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
        [$house->databaseName()])->c > 0;
}
```
Hinweis: Backtick-Identifier kann nicht gebunden werden -> Validierung per Regex+Präfix VOR dem Statement ist die Injection-Schranke (`$name` kommt aus Präfix+Integer-ID).

### Pattern 2: Verbindung zur Haus-DB umschalten
```php
public function connect(House $house): void
{
    $name = $this->assertValidName($house);
    if (! $this->exists($house)) { throw new RuntimeException("Datenbank $name fehlt"); }
    config(['database.connections.house.database' => $name]);
    DB::purge('house');
    DB::reconnect('house');
}
public function current(): ?string { return config('database.connections.house.database'); }
```
Queue/Job-Sicherheit: Config-Änderung gilt nur im aktuellen PHP-Prozess. Ein Queue-Worker lebt über viele Jobs -> Jobs, die Haus-Daten anfassen, müssen die `house_id` im Payload tragen und in `handle()` `connect()` aufrufen (Hausverbindung ist sonst Rest des vorherigen Jobs). Phase 1 hat keine Haus-Jobs; Regel trotzdem im Plan verankern (Pitfall 4). `DB::purge` beendet nur die `house`-Verbindung; Sessions/zentrale Verbindung bleiben unberührt.

### Pattern 3: Haus-Migrationen programmatisch
```php
// house:migrate {id?}   [Source: Laravel MigrateCommand Optionen --database --path --force [VERIFIED: vendor]]
foreach ($houses as $house) {
    app(HouseDatabase::class)->connect($house);
    Artisan::call('migrate', [
        '--database' => 'house',
        '--path'     => 'database/migrations/house',
        '--force'    => true,
    ]);
    $this->line(Artisan::output());
}
```
Die `migrations`-Tabelle liegt je Haus-DB (Repository folgt `--database`). Haus-Migrationen dürfen KEIN `->connection()`/`Schema::connection()` setzen (Default-Connection wird vom Command auf `house` gestellt). `--path` relativ zum base_path (kein `--realpath` nötig).

### Pattern 4: Filament-Panel (T10)
```php
// Source: filamentphp.com/docs/5.x/users/overview, panel-configuration [CITED]
public function panel(Panel $panel): Panel
{
    return $panel->default()->id('admin')->path('admin')->login()
        ->profile()                                   // nötig für MFA-Einrichtung
        ->multiFactorAuthentication([
            \Filament\Auth\MultiFactor\App\AppAuthentication::make()->recoverable(),
        ])                                            // KEIN isRequired -> optional, Default aus
        ->authMiddleware([\App\Http\Middleware\SetCurrentHouse::class], isPersistent: true);
}
// User
class User extends Authenticatable implements FilamentUser
{
    public function canAccessPanel(\Filament\Panel $panel): bool { return (bool) $this->is_active; }
}
```
Deutsch: `APP_LOCALE=de`; Filament liefert `de`-Übersetzungen mit [CITED T10-Blatt; nicht separat verifiziert -> T10-Test `assertSee('Anmelden')` ist der Beleg]. Laravel-eigene Validierungstexte: `lang/de/*.php` ergänzen (Gwen-tauglich). Hinweis: Wenn `canAccessPanel` false liefert, antwortet Filament mit 403 (T10-Test erwartet `assertForbidden`) [ASSUMED: Docs sagen nichts; durch T10-Test zu bestätigen].

Inaktive User blockieren Login nicht, sondern das Panel (403 nach Login). Ist "inaktive kommen nicht hinein" so ausreichend, ja (Success-Criterion 1). Optional: zusätzlich Login-Sperre über `Login`-Page-Override - nicht nötig.

### Pattern 5: MFA optional (T14)
Migration: `text('app_authentication_secret')->nullable()`, `text('app_authentication_recovery_codes')->nullable()`. User: `implements HasAppAuthentication, HasAppAuthenticationRecovery` + Traits `InteractsWithAppAuthentication`, `InteractsWithAppAuthenticationRecovery` [CITED: filamentphp.com/docs/5.x/users/multi-factor-authentication]. Docs-Hinweis: Challenge-/Replay-State liegt im Default-Cache-Store -> **kein session-basierter Cache** (`CACHE_STORE=database` in `.env` ok; in `phpunit.xml` `array` ok). Secrets/Recovery-Codes sollten verschlüsselt gespeichert werden (`'encrypted'` Cast / `encrypted:array`) - in den Docs nicht erwähnt [ASSUMED: Filament-Trait liest Attribute direkt; Cast im T14-Test (Secret setzen/Challenge) verifizieren, sonst weglassen]. Default aus ist automatisch (kein Secret = kein MFA).

### Pattern 6: Hausumschalter (T11)
Kein Filament-Tenancy. Eigene Route `POST /admin/house/switch` (Panel-Auth-Middleware) setzt `session('house_id')` nach `canAccess`-Prüfung (`$user->houses()->whereKey($id)->exists()`), Redirect zurück. Darstellung per Render-Hook im Panel: `->renderHook(\Filament\View\PanelsRenderHook::..., fn () => view('filament.house-switcher'))`. Panel-`renderHook()` ist dokumentiert (BODY_START-Beispiel) [CITED]; welcher Hook-Name genau das Topbar-/Menü-Ende ist (`USER_MENU_BEFORE`, `TOPBAR_END` o.ä.), ist **nicht verifiziert** -> in T11 vorab aus `vendor/filament/filament/src/View/PanelsRenderHook.php` lesen. Alternativ `->userMenuItems([...])` (Items als Aktion) - Syntax in 5.x ebenfalls im Quelltext prüfen. T11 = claude (UI + Mehrdatei).

### Pattern 7: SetCurrentHouse (T08)
```php
public function handle(Request $request, Closure $next)
{
    $user = $request->user();
    $houses = $user->houses();                               // zentrale DB
    $id = $request->session()->get('house_id');
    $house = $id ? $houses->whereKey($id)->first() : null;
    $house ??= $user->houses()->orderBy('name')->first();    // Fallback erstes zugeordnetes Haus
    if (! $house) { /* User ohne Haus: nur Admin-Seiten (Häuser/User) zulassen, Haus-DB nicht verbinden */
        return $next($request); }
    $request->session()->put('house_id', $house->id);
    app(HouseDatabase::class)->connect($house);              // wirft, wenn DB fehlt -> 503/Hinweis
    return $next($request);
}
```
Als `authMiddleware(..., isPersistent: true)`: **Livewire-Update-Requests** laufen nicht durch normale Route-Middleware; persistent middleware wird erneut angewendet, Livewire-Doku: nur Klassenname, keine Middleware-Argumente [CITED: livewire.laravel.com/docs/4.x/security]. Sonst arbeiten Livewire-Aktionen (Tabellen, Formulare) auf der FALSCHEN/keiner Haus-DB (Pitfall 1). Admin ohne Haus-Zuordnung (z. B. erster Admin) muss Häuser anlegen können -> Middleware darf in dem Fall nicht abbrechen.

### Pattern 8: Audit (T15/T16)
Migration `database/migrations/house/…_create_audits_table.php`: `id`, `user_id` unsignedBigInteger nullable (KEIN FK, User liegt in anderer DB), `user_name` string nullable (Snapshot, da Users 10 Jahre überleben können), `event` string(20), `auditable_type`, `auditable_id`, `old_values` json null, `new_values` json null, `created_at` (kein `updated_at`), Index `(auditable_type, auditable_id)`, Index `created_at`. Trait:
```php
trait Auditable {
    public static function bootAuditable(): void {
        foreach (['created','updated','deleted'] as $ev) {
            static::$ev(fn (Model $m) => Audit::record($ev, $m));
        }
    }
}
// Audit::record: new self([... 'user_id' => auth()->id(), 'user_name' => auth()->user()?->name,
//   'old_values' => $event==='updated' ? array_intersect_key($m->getOriginal(), $m->getChanges()) : null,
//   'new_values' => $event==='deleted' ? null : $m->getChanges() ?: $m->getAttributes() ])->save();
```
Wichtig: In `updated` ist `getChanges()` gefüllt, `getOriginal()` liefert noch Altwerte (`syncChanges` vor Event, `syncOriginal` danach) - im Test absichern. `Audit` extends Model mit `$connection='house'`, `const UPDATED_AT = null`, `updating`/`deleting` werfen `LogicException` (Unveränderlichkeit auf Anwendungsebene); `audit:prune` löscht über Query Builder (`DB::connection('house')->table('audits')->where('created_at','<',now()->subYears(10))->delete()`), nicht über Eloquent-Delete. DB-seitige Absicherung (BEFORE UPDATE/DELETE-Trigger) ist möglich (pms-User hat ALL auf Haus-DBs), aber Prune müsste sie umgehen -> **nicht Phase 1** (Open Question 4). Auditable gilt in Phase 1 nur für Haus-DB-Stammdaten-Modelle; da es in Phase 1 noch keine Haus-Fachtabellen gibt, testet T15 mit einem Test-Modell (Test-only Migration-Tabelle in der Haus-DB via `Schema::connection('house')->create` im Test). House (zentrale Stammdaten) ist zentral - AUDIT-01 sagt "in der Haus-DB": für zentrale Modelle (House/User) kein Audit in Phase 1 (Open Question 4).

### Anti-Patterns to Avoid
- `CREATE DATABASE` über die Standardverbindung (killt `RefreshDatabase`-Transaktion; PDO wirft beim Rollback) [VERIFIED].
- Haus-DB-Name aus Request/Formular - nur `prefix . $house->id` (Integer).
- Filament-Tenancy parallel zur eigenen Lösung (zwei Wahrheiten für "aktuelles Haus").
- `DB::purge('house')` ohne danach wieder zu verbinden in Long-Running-Workern.
- `migrate:fresh`/`DROP` in Produktions-Code.

## Don't Hand-Roll

| Problem | Don't Build | Use Instead | Why |
|---------|-------------|-------------|-----|
| Login, Passwort-Reset, Profil | eigene Auth-Views | Filament `->login()`, `->profile()` | getestet, deutsch |
| 2FA/TOTP | eigene TOTP-Logik | Filament AppAuthentication + recoverable | Replay-Schutz, QR |
| Rollen/Rechte | eigene Tabellen | spatie (schon da) | erledigt T09 |
| Haus-Migrationen ausführen | eigener Migrator | `Artisan::call('migrate', --database --path)` | Repository/Batches inklusive |
| Zusatzverbindung für DDL | roh `new PDO` | `DB::connectUsing()` | nutzt Laravel-Config/Reconnect |
| Hausumschalter-Dropdown | eigene JS-Lib | Filament-Dropdown/Blade + POST | WCAG, Alpine vorhanden |
| Schedule | eigener Cron | `routes/console.php` `Schedule::command('audit:prune')->daily()` | Laravel 13-Standard |

**Key insight:** Das Eigenbau-Teil bleibt klein (Service, Middleware, Observer, Trait); alles andere ist Framework/Filament.

## Runtime State Inventory
Greenfield-Phase, kein Rename/Refactor: ausgelassen. Einziger Runtime-State: `.env` (`APP_LOCALE=de` ergänzen, nicht committen) und DB-Rechte (bereits gesetzt, D-11).

## Common Pitfalls

### Pitfall 1: Livewire-Requests ohne Haus-Verbindung
**Was passiert:** Seite lädt (Middleware lief), Tabellenaktion/Formular schreibt in falsche/ungesetzte `house`-DB. **Ursache:** Livewire-Update-Route wiederholt nur persistente Middleware. **Vermeidung:** `authMiddleware([...], isPersistent: true)`; Test mit `Livewire::test()`/Update-Request nach Hauswechsel. **Warnsignal:** `SQLSTATE No database selected` auf `house`.

### Pitfall 2: CREATE DATABASE bricht Test-Transaktion
Siehe Pattern 1; Symptom: `There is no active transaction` im Test-Teardown. Zusätzlich: Observer im Test (House-Factory `create()`) legt jetzt automatisch eine Haus-DB an (T07) -> **jeder Test mit `House::factory()->create()` erzeugt echte Test-DBs und migriert** (langsam, ~Sekunden auf Pi). Gegenmaßnahme: Observer per Config-Flag `pms.auto_provision` (Test default false) oder Factory-State; nur T04-T08/T15 Tests aktivieren Provisioning. Und: `afterEach(dropTestHouseDatabases)` global für Tests, die Haus-DBs anlegen.

### Pitfall 3: T10-Test und Haus-Middleware
Sobald `SetCurrentHouse` im Panel hängt (T08/T10-Reihenfolge: T10 vor T08), muss `GET /admin` für einen User **ohne Haus** weiter 200 liefern (siehe Pattern 7 "kein Haus -> durchlassen"). T10-Test nutzt `User::factory()->create()` ohne Haus.

### Pitfall 4: Queue/Scheduler und Haus-Kontext
Jobs/Commands, die Haus-Daten nutzen, müssen `HouseDatabase::connect()` selbst aufrufen (Worker behält Config). `audit:prune` iteriert Häuser und verbindet je Haus; fehlt eine DB -> loggen und weitermachen, nicht abbrechen.

### Pitfall 5: Schedule im Test/Container
`Schedule::command('audit:prune')->daily()` in `routes/console.php`; Prod braucht Cron `* * * * * php artisan schedule:run` im CT (prüfen, Open Question 5). Test via `$this->artisan('schedule:list')`.

### Pitfall 6: Composer-/RAM
2 GB RAM, kein Node: `COMPOSER_MEMORY_LIMIT=-1`, keine parallelen Composer-Läufe; `filament:install` publiziert Assets (kein Build). `optimize`/`config:cache` NICHT vor Tests ausführen (gecachte Config ignoriert `phpunit.xml`-Env -> Tests könnten `pms` treffen!). Der Guard in Tests: erster Test `config('database.connections.mariadb.database') === 'pms_test'` (existiert T01-Setup? sonst als Wave-0-Guard ergänzen).

### Pitfall 7: Unique-Validierung zentral vs. Haus
Laravel `unique`/`exists` nutzen Default-Verbindung: Regeln für Haus-Tabellen brauchen `unique:house.table,col` (Phase 2).

## Code Examples

### Pest-Test für Seite mit Haus-DB
```php
afterEach(fn () => dropTestHouseDatabases());

it('connects after provisioning', function () {
    $house = House::factory()->create();
    $svc = app(HouseDatabase::class);
    $svc->create($house);
    $svc->connect($house);
    expect(DB::connection('house')->selectOne('SELECT DATABASE() d')->d)->toBe('pms_test_house_'.$house->id);
});
```
Hinweis: `dropTestHouseDatabases()` vor `DROP` die `house`-Verbindung `DB::purge('house')` aufrufen (offene Verbindung auf zu löschende DB ist unkritisch in MariaDB, aber `config(database.connections.house.database)` danach zurücksetzen, sonst zeigt die nächste Test-Connection auf eine gelöschte DB) -> im Helper ergänzen: `config(['database.connections.house.database' => null]); DB::purge('house');`.

### User-Relationen (T03)
```php
public function houses(): BelongsToMany { return $this->belongsToMany(House::class)->withTimestamps(); }
public function hasHouse(House|int $house): bool { return $this->houses()->whereKey($house instanceof House ? $house->id : $house)->exists(); }
```

### Filament UserResource Rollen/Häuser (T13, Filament-5-Schemas)
```php
// Filament 5: Forms in Schema-Klasse; Felder Select::make('roles')->relationship('roles','name')->multiple()
// und Select::make('houses')->relationship('houses','name')->multiple()->preload()
// Passwort: TextInput::make('password')->password()->dehydrated(fn ($s) => filled($s))->required(fn (string $operation) => $operation === 'create')
```
Exakte 5.x-Klassen/Namespaces (`Filament\Schemas\Schema`, `Filament\Forms\Components\*`, `Filament\Tables\Table`, `make:filament-resource`-Output) sind **nicht** verifiziert [ASSUMED] -> Planner: T12/T13 nach `php artisan make:filament-resource` generieren lassen (Claude), danach erst Felder Gwen/Claude. Rollen-Zuordnung nur für Admin: Resource-Zugriff über `canViewAny()` bzw. Policy mit `hasRole(Role::Admin->value)`. `spatie` `relationship('roles','name')` setzt via `HasRoles` Pivot `model_has_roles` korrekt (bei Teams-Feature aus) [ASSUMED].

## State of the Art

| Old | Current | Impact |
|-----|---------|--------|
| stancl/tenancy v3 | nur bis Laravel 12 (CONTEXT) | Eigenlösung locked |
| Filament 3 Forms im Resource | Filament 5 Schemas | Beispiele aus alten Tutorials nicht kopieren |
| Laravel `Kernel` schedule | `routes/console.php` | Laravel 11+ Struktur |
| Provider-Liste `config/app.php` | `bootstrap/providers.php` | `filament:install` registriert dort |

## Assumptions Log

| # | Claim | Section | Risk if Wrong |
|---|-------|---------|---------------|
| A1 | `canAccessPanel() === false` liefert 403 | Pattern 4 | T10-Test schlägt fehl -> Anpassen (Redirect/Logout) |
| A2 | Zentrales `migrate` ignoriert `database/migrations/house` | Struktur | Haus-Tabellen landen in `pms`; durch T06-Test abfangen |
| A3 | MFA-Secret-Spalten lassen sich mit `encrypted`-Cast speichern | Pattern 5 | MFA-Einrichtung bricht; Cast weglassen |
| A4 | Filament-5-Resource-API (Schema-Namespaces) | Code Examples | T12/T13-Blätter müssen aus generiertem Code abgeleitet werden |
| A5 | Render-Hook-Name für Menü-Umschalter | Pattern 6 | T11: Hook aus Quelltext wählen |
| A6 | Filament deutsche Übersetzung vollständig | Pattern 4 | Fehlende Strings -> `lang/vendor` ergänzen |
| A7 | Updated-Event: `getOriginal()`/`getChanges()` liefern Alt/Neu | Pattern 8 | Audit-Diff falsch; Test fängt ab |

## Open Questions (RESOLVED)

1. **Filament-Tenancy vs. eigener Umschalter** - Empfehlung: Eigenlösung (siehe oben). Weicht nicht von locked ab; Alex nur informieren.
   RESOLVED: D-R4 – eigener Umschalter (Session `house_id` + persistente Middleware `SetCurrentHouse`), kein `->tenant()`. Umgesetzt in Plan 01-09 / 01-11.
2. **House-Observer in Tests** - Auto-Provisioning per Config-Flag abschaltbar (`pms.auto_provision`)? Empfehlung: ja, Default `true` in Prod, `false` in `phpunit.xml`; T07-Test schaltet an.
   RESOLVED: D-R1 – `config('pms.auto_provision')`, Prod `true`, `phpunit.xml` `false`. Umgesetzt in Plan 01-01 (Config) und 01-05 (Observer).
3. **Theme-Build ohne Node** - Phase 1 nur Default-Theme + Farben; Designer-Theme später.
   RESOLVED: D-R2 – eigenes Vite-Theme bereits in Phase 1; Node 22 ist in CT 105 installiert (v22.23.5 / npm 10.9.9), Build im Container. Umgesetzt in Plan 01-04 (T10b).
4. **Audit-Reichweite** - zentrale Modelle (House, User) werden nicht in der Haus-DB auditiert; DB-Trigger-Unveränderlichkeit nicht in Phase 1. Fachlich ungeprüft (GoBD).
   RESOLVED: D-R3 – House/User werden in der zentralen DB `pms` auditiert (gleiche Tabelle `audits`). PM-Entscheidung: Unveränderlichkeit auf Anwendungsebene (append-only, `Audit`-Modell wirft bei update/delete), KEIN DB-Trigger in Phase 1 – Restrisiko akzeptiert, Alex informiert. Umgesetzt in Plan 01-03 / 01-08.
5. **Cron `schedule:run` im CT 105** - vorhanden? (nicht verifiziert).
   RESOLVED: Plan 01-12 Task 2 prüft `crontab -l -u www-data` und ergänzt die Zeile bei Bedarf (als www-data); Plan 01-18 prüft erneut.
6. **User ohne Haus** (z. B. neuer Admin) - Verhalten Panel.
   RESOLVED: Plan 01-09 (T08) – Benutzer ohne erlaubtes Haus erreichen `/admin` (200, kein 403); Admins sehen alle aktiven Häuser ohne Zuordnung (D-R8); Dashboard/Umschalter zeigen „Kein Haus zugeordnet“ bzw. „Kein Haus vorhanden“ (Plan 01-11).

## Environment Availability

| Dependency | Required By | Available | Version | Fallback |
|------------|------------|-----------|---------|----------|
| PHP | alles | ✓ | 8.4 | - |
| Composer | T10 | ✓ | (im CT) | - |
| MariaDB | alle | ✓ | 10.11, User `pms` mit CREATE auf Test-/Haus-Präfixen (PDO-Experiment: CREATE/DROP `pms_test_house_zz1` erfolgreich) | - |
| ext intl, mbstring, zip, gd, sodium, bcmath | Filament | ✓ | - | [VERIFIED: php -m] |
| Node/npm | nur eigenes Theme | ✗ | - | Default-Theme; Build extern |
| RAM | Composer | 2 GB / 512 MB Swap | frei ~1,8 GB | `COMPOSER_MEMORY_LIMIT=-1` |

**Missing, blocking:** keine. **Missing with fallback:** Node (Theme später).

## Validation Architecture

### Test Framework
| Property | Value |
|----------|-------|
| Framework | Pest 5.3.7 + pest-plugin-laravel 5.0.1 |
| Config | `phpunit.xml` (MariaDB `pms_test`, `PMS_HOUSE_DB_PREFIX=pms_test_house_`, CACHE array, SESSION array, QUEUE sync) |
| Quick run | `ssh root@192.168.178.134 'cd /var/www/pms && php artisan test --filter=<Name>'` |
| Full suite | `ssh root@192.168.178.134 'cd /var/www/pms && php artisan test'` |

### Phase Requirements -> Test Map
| Req ID | Behavior | Test Type | Automated Command | File Exists? |
|--------|----------|-----------|-------------------|-------------|
| TEST-01 | Test-DB `pms_test`, Präfix, Helper räumt auf, Weigerung bei Nicht-Test-Präfix | feature | `--filter=HouseDatabaseCreate` (+ eigener Guard-Test) | Teilweise (T04 sieht Cleanup-Test vor) |
| AUTH-01 | Login deutsch, aktiv 200, inaktiv 403, Gast redirect | feature | `--filter=FilamentLogin` | ❌ T10 (Blatt fertig) |
| AUTH-02 | 4 Rollen | feature | `--filter=RoleSeeder` | ✅ T09 |
| AUTH-03 | Admin legt User mit Rolle + Häusern an; Nicht-Admin 403 | Livewire/feature | `--filter=UserResource` | ❌ T13 |
| AUTH-04 | MFA-Felder, Default kein Secret, Profil erreichbar, Login ohne MFA bei leerem Secret | feature | `--filter=Mfa` | ❌ T14 |
| HOUSE-01 | House Model/Factory | unit/feature | `--filter=House` | ✅ T02 |
| HOUSE-02 | Pivot, `hasHouse` | feature | `--filter=HouseUser` | ❌ T03 |
| HOUSE-03 | `connect`, zentrale unberührt, Wechsel, fehlende DB | feature | `--filter=HouseDatabaseConnect` | ❌ T05 (Blatt fertig); Config T01 ✅ |
| HOUSE-04 | create, migrate (Tabelle `migrations` + `audits` in Haus-DB), Observer provisioniert, zentrales migrate lässt `house/` aus | feature | `--filter=HouseMigrate`, `HouseObserver` | ❌ T04/T06/T07 |
| HOUSE-05 | Middleware: Fallback-Haus, fremdes Haus abgelehnt, Session gesetzt; Umschalter zeigt nur eigene Häuser; Livewire-Request nutzt Haus-DB | feature | `--filter=SetCurrentHouse`, `HouseSwitcher` | ❌ T08/T11 |
| HOUSE-06 | Admin legt Haus an (Livewire create) -> DB existiert | Livewire | `--filter=HouseResource` | ❌ T12 |
| AUDIT-01 | created/updated/deleted -> Eintrag mit user_id/user_name/Diff in Haus-DB; Update/Delete des Audits wirft | feature | `--filter=Auditable` | ❌ T15 |
| AUDIT-02 | prune löscht >10 Jahre, behält jüngere; mehrere Häuser; Schedule gelistet | feature | `--filter=AuditPrune` | ❌ T16 |

### Sampling Rate
- Per Task-Commit: `--filter=<Task-Test>`, danach volle Suite (D-16).
- Per Wave: volle Suite + `SHOW DATABASES LIKE 'pms_test_house_%'` leer + `SHOW DATABASES LIKE 'pms_house_%'` unverändert.
- Phase-Gate: Suite grün (aktuell 13 Tests), keine Reste, `config:cache` nie aktiv.

### Wave 0 Gaps
- [ ] `dropTestHouseDatabases()` erweitern: `config(['database.connections.house.database'=>null]); DB::purge('house');` vor dem Droppen (Pitfall 2/Beispiel)
- [ ] Guard-Test: aktive Default-DB = `pms_test` (falls nicht vorhanden)
- [ ] T04-Blatt anpassen: `connectUsing` statt `DB::connection()`; Cleanup per `afterEach` in den Haus-DB-Tests (oder global in `Pest.php`)
- [ ] Config-Flag `pms.auto_provision` (für T07) oder Factory-Entscheidung
- [ ] Blätter T06, T07, T08, T11-T16 schreiben

## Security Domain

### Applicable ASVS Categories
| Category | Applies | Standard Control |
|----------|---------|-----------------|
| V2 Authentication | yes | Filament Login, bcrypt (`BCRYPT_ROUNDS`), Filament throttling, MFA optional |
| V3 Session | yes | Laravel Session (DB-Driver); `house_id` nur nach `house_user`-Prüfung gesetzt; Session-Fixation durch Laravel-Regenerate beim Login |
| V4 Access Control | yes | `canAccessPanel` (is_active), Rollen via spatie, Resource-Policies (User/House nur Admin), IDOR beim Hauswechsel (Server prüft jedes Mal) |
| V5 Input Validation | yes | Filament-Form-Validierung; DB-Name nie aus Input |
| V6 Cryptography | yes | MFA-Secrets: nie selbst bauen; Verschlüsselung via Laravel `encrypted`-Cast (A3) |

### Known Threat Patterns
| Pattern | STRIDE | Mitigation |
|---------|--------|------------|
| SQL-Injection über DB-Namen in `CREATE DATABASE` | Tampering | Regex `^[a-z0-9_]+$` + Präfix + Integer-ID, kein Request-Input |
| Zugriff auf fremdes Haus (Session-`house_id` manipuliert/ID-Raten) | Elevation | Middleware prüft `house_user` bei jedem Request (persistent) |
| Versehentlicher Zugriff auf Produktiv-DB in Tests | Tampering | Präfix-Guard im Helper + gecachte Config vermeiden (Incident-Muster aus anderem Projekt) |
| Audit-Manipulation | Repudiation | append-only Modell, kein Update/Delete-Pfad, Prune nur über Command |
| Inaktiver User mit bestehender Session | Elevation | `canAccessPanel` wird je Request geprüft |
| Löschen von DBs durch Produktionscode | Denial | nicht implementiert (D-10) |

## Gwen-Eignung der Tasks (nach GWEN-TASK-RULES.md)

| Task | Ausführung | Begründung / Gwen-Happen |
|------|-----------|--------------------------|
| T03 | **gwen** | Pivot-Migration + 2 Relationen + `hasHouse()`; Snippet in Code Examples; 1-2 Dateien -> in 2 Blätter teilen: (a) Migration, (b) Relationen+Test |
| T04, T05, T06, T07, T08 | **claude** | Architekturkern (Regel "immer claude") |
| T09 | erledigt | - |
| T10 | **claude** | Paketinstallation + Panel-Setup |
| T10a (neu, abspaltbar) | gwen | `lang/de/*.php` Ergänzungen, `UserFactory::inactive()` State |
| T11 | **claude** | Mehrdatei-UI + Umschalter-Logik |
| T12 | claude (Resource generieren, `make:filament-resource`); Feldliste danach evtl. gwen | unbekannte Filament-5-API |
| T13 | **claude** | Rechte/Rollenzuweisung = sicherheitsrelevant |
| T14 | **claude** | Auth-Sicherheit, Paket-API |
| T15 | Migration (Haus-`audits`) = gwen (1 Datei, Spalten vorgegeben); `Audit`-Modell + Trait = claude (Unveränderlichkeit) | in 3 Blätter schneiden |
| T16 | Command `audit:prune` = **gwen** möglich (1 Datei ~30 Zeilen, Signatur und Query vorgegeben, Test vorab); Schedule-Zeile `routes/console.php` = gwen | Schleife über Häuser mit `connect()` vorgeben |

Faustregel für Pläne: Gwen-Blätter nur nach rotem, von Claude geprüftem Test; Snippets oben (Relationen, Prune-Query, Migration-Spalten) 1:1 ins Blatt kopieren. Da Gwen kein Filament-5-Wissen hat, KEINE Filament-Aufgaben an Gwen ohne generierten Referenzcode im Blatt.

## Empfohlene Plan-Gruppierung (Vorschlag, Planner entscheidet)
1. **Plan 01 Wave 0 + Haus-Kern:** T03, Test-Helper-Fix, T04, T05 (Reihenfolge D-17).
2. **Plan 02 Panel/Auth:** T10 (+T10a), danach T06, T07 (Provisioning), T08.
3. **Plan 03 Verwaltung:** T12, T13, T14.
4. **Plan 04 Audit + Umschalter:** T15 (3 Blätter), T11, T16.
(D-17 schreibt T10 vor T07/T08 - T08 muss "User ohne Haus" tolerieren, Pitfall 3.)

## Sources

### Primary (HIGH)
- Packagist p2 `filament/filament` (5.12.4, 2026-11-30, requires), `owen-it/laravel-auditing` (14.0.7, Laravel ^13), `spatie/laravel-activitylog` (5.1.6)
- `vendor/laravel/framework` im CT 105 (`DatabaseManager::connectUsing`, `MigrateCommand`, `RefreshDatabase`)
- Eigenes PDO-Experiment auf CT 105 (CREATE DATABASE in Transaktion -> `inTransaction()` false, rollBack wirft)
- filamentphp.com/docs/5.x: users/overview, users/multi-factor-authentication, users/tenancy, panel-configuration (middleware `isPersistent`), styling/overview
- livewire.laravel.com/docs/4.x/security (persistent middleware)

### Secondary / Tertiary
- Render-Hook-/Resource-API-Details: nicht über Docs verifiziert (A4, A5)

## Metadata

**Confidence breakdown:**
- Standard stack: HIGH (Versionen verifiziert)
- Architektur Multi-DB: HIGH für Transaktions-Pitfall, MEDIUM für Panel-Middleware/Hooks
- Filament-Resource/Menü-Details: LOW-MEDIUM (beim Bau aus generiertem Code/Quelltext ableiten)
- Pitfalls: MEDIUM-HIGH

**Research date:** 2026-12-05
**Valid until:** 2027-01-04 (Filament 5 bewegt sich schnell)

## Project Constraints (from CLAUDE.md)
- PHP/composer/artisan/Tests nur im Container `ssh root@192.168.178.134 'cd /var/www/pms && …'`; git im Mount `/home/pi/pms` erlaubt.
- Tests nur gegen `pms_test` (MariaDB, nie SQLite/`pms`), Präfix `pms_test_house_`, Cleanup-Helper, kein paralleles Testen, Produktionscode löscht nie DBs.
- Mehrhaus eigene Lösung, kein stancl/tenancy.
- Fertig = `php artisan test` grün; ein Commit pro Task, Message `Txx: …`.
- Blätter tragen `Ausführung: gwen|claude`; Bei rotem Test/unklarem Blatt anhalten; Architekturfragen -> Alex.
- `.env` nie committen; `APP_DEBUG` unverändert; CT 107 nicht anfassen.
- GoBD: Audit 10 Jahre; 2FA optional Default aus.
