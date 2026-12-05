# Phase 1: Fundament - Pattern Map

**Mapped:** 2026-12-05
**Files analyzed:** 52 (neu/geändert)
**Analogs found:** 31 mit Repo-Analog / 52; 14 weitere mit verifiziertem Filament-5-Vendor-Analog (Spike); 7 ohne Analog

Quellen: Repo `/home/pi/pms` (T01, T02, T09, Setup-Commit) und Spike-Kopie `CT 105:/var/www/pms-spike` (Filament 5.12.4, Livewire 4.4.11). Auszüge aus dem Spike/Vendor sind mit "verified from vendor 5.12.x" markiert. Alles andere Filament-Spezifische ist NICHT verifiziert und im Abschnitt "No Analog Found" gelistet.

## File Classification

| Neu/Geändert | Role | Data Flow | Closest Analog | Match |
|---|---|---|---|---|
| `database/migrations/…_create_house_user_table.php` (T03) | migration | CRUD | `database/migrations/2026_12_05_000001_create_houses_table.php` | role-match |
| `app/Models/User.php` (+houses, is_active, locale, FilamentUser, MFA) | model | CRUD | sich selbst (Ist-Stand) + `app/Models/House.php` | exact |
| `app/Models/House.php` (+users()) | model | CRUD | sich selbst | exact |
| `database/migrations/…_add_is_active_locale_to_users_table.php` (T10) | migration | CRUD | `…create_houses_table.php` | role-match |
| `database/migrations/…_add_mfa_columns_to_users_table.php` (T14) | migration | CRUD | dito | role-match |
| `database/factories/UserFactory.php` (+inactive(), is_active, locale) | factory | CRUD | sich selbst (`unverified()`-State Z. 39-44) | exact |
| `app/Services/HouseDatabase.php` (T04/T05) | service | request-response (DDL) | keiner im Repo; Research Pattern 1/2; `tests/Pest.php` Z. 15-24 für Namensprüfung | partial |
| `app/Http/Middleware/SetCurrentHouse.php` (T08) | middleware | request-response | keiner im Repo; Filament `Authenticate` (Vendor) als Persistent-Middleware-Referenz | partial |
| `app/Http/Middleware/SetLocale.php` | middleware | request-response | dito | partial |
| `app/Observers/HouseObserver.php` (T07) | observer | event-driven | keiner im Repo | none |
| `app/Providers/AppServiceProvider.php` (Observer registrieren) | provider | event-driven | sich selbst | exact |
| `config/pms.php` (+auto_provision) | config | – | sich selbst (5 Zeilen) | exact |
| `app/Console/Commands/HouseMigrate.php` (T06) | command | batch | keiner im Repo (nur `routes/console.php` inspire) | none |
| `app/Console/Commands/AuditPrune.php` + `routes/console.php` Schedule (T16) | command | batch | `routes/console.php` | partial |
| `database/migrations/house/…_create_audits_table.php` (T15) | migration | CRUD | `…create_houses_table.php` | role-match |
| `app/Models/Audit.php`, `app/Models/Concerns/Auditable.php`, `UsesHouseConnection.php` | model/trait | event-driven | `app/Models/House.php` (Modellform) | partial |
| zentrale `audits`-Migration (D-R3) | migration | CRUD | `…create_houses_table.php` | role-match |
| `app/Enums/Role.php` (label via `__()`) | enum | transform | sich selbst Z. 12-20 | exact |
| `database/seeders/RoleSeeder.php` | seeder | batch | unverändert (Referenz) | exact |
| `app/Providers/Filament/AdminPanelProvider.php` (T10) | provider/config | request-response | Spike `AdminPanelProvider.php` (verified vendor 5.12.x) | exact |
| `bootstrap/providers.php` (+Provider) | config | – | Ist-Stand + Spike `bootstrap/providers.php` | exact |
| `app/Filament/Pages/Dashboard.php` (custom, Aktuelles-Haus-Karte) | page | request-response | Spike `Belegungsplan.php` + Vendor `Pages/Dashboard.php` | role-match |
| `resources/views/filament/pages/dashboard.blade.php`, `filament/brand.blade.php`, `filament/house-switcher.blade.php` | view | request-response | Spike `belegungsplan.blade.php` (`<x-filament-panels::page>`) | role-match |
| `app/Filament/Resources/HouseResource.php` + `HouseResource/{Schemas,Tables,Pages}` (T12) | resource | CRUD | keiner im Repo; Vendor `Resources/Resource.php` Signaturen; Generator `make:filament-resource` | partial |
| `app/Filament/Resources/UserResource.php` + Unterordner (T13) | resource | CRUD | dito | partial |
| `app/Filament/Pages/Auth/EditProfile.php` | page | CRUD | Vendor `Filament\Auth\Pages\EditProfile` (erweitern) | partial |
| Hausumschalter Route/Controller `POST /admin/house/switch` (T11) | controller | request-response | `app/Http/Controllers/Controller.php` (leer) + `routes/web.php` | none |
| `resources/css/filament/admin/theme.css`, `vite.config.js`, `package.json` | config/theme | – | Vendor `stubs/ThemeCss.stub`; Ist-`vite.config.js`, `resources/css/app.css` | partial |
| `resources/views/errors/{403,404,419}.blade.php` | view | request-response | keiner | none |
| `lang/{de,en}/pms.php`, `lang/{de,en}/validation.php`, `lang/vendor/filament-*/{de,en}/…` | lang | transform | keiner (kein `lang/` im Repo); Vendor `resources/lang/de/auth/pages/login.php` | partial |
| `database/migrations/house/` (Verzeichnis) | config | – | `database/migrations/` | role-match |
| `phpunit.xml` (+APP_LOCALE, PMS_AUTO_PROVISION) | config | – | sich selbst Z. 20-36 | exact |
| `.env.example` (APP_LOCALE=de, APP_FALLBACK_LOCALE=de) | config | – | sich selbst | exact |
| `tests/Pest.php` (Helper-Fix, afterEach) | test-support | – | sich selbst Z. 7-24 | exact |
| `tests/Feature/HouseUserTest.php` (T03) | test | CRUD | `tests/Feature/HouseModelTest.php`, `RoleSeederTest.php` | exact |
| `tests/Feature/HouseDatabaseCreateTest.php` (T04), `…ConnectTest.php` (T05), `HouseMigrateTest.php` (T06), `HouseObserverTest.php` (T07) | test | request-response | `tests/Feature/HouseConnectionConfigTest.php` + T04-Blatt | role-match |
| `tests/Feature/SetCurrentHouseTest.php` (T08), `HouseSwitcherTest.php` (T11) | test | request-response | Spec-Test in `tasks/T10.md` (`actingAs` + `get`) | role-match |
| `tests/Feature/FilamentLoginTest.php` (T10) | test | request-response | Blatt `tasks/T10.md` (Test steht dort fertig) | exact |
| `tests/Feature/HouseResourceTest.php` (T12), `UserResourceTest.php` (T13), `MfaTest.php` (T14) | test | CRUD | `RoleSeederTest.php` Aufbau; Livewire-Test: keine Repo-Analogie | partial |
| `tests/Feature/AuditableTest.php` (T15), `AuditPruneTest.php` (T16) | test | CRUD/batch | `HouseModelTest.php` | role-match |
| `tests/Feature/I18nParityTest.php` | test | transform | `HouseConnectionConfigTest.php` (`require base_path(...)`-Muster Z. 22) | partial |

## Pattern Assignments

### Test-Konventionen (gilt für alle Tests)

**Analog:** `tests/Feature/HouseModelTest.php`, `RoleSeederTest.php`, `HouseConnectionConfigTest.php`

Pest-Funktionsstil `it('…', function () {…})`, KEIN `describe`, kein `uses()` pro Datei (kommt aus `tests/Pest.php`). Chained `expect(...)->toBe()->and(...)`. Seeder per `$this->seed(RoleSeeder::class)`.

```php
// tests/Feature/RoleSeederTest.php 1-30
use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Role as RoleModel;

it('assigns a role to a user', function () {
    $this->seed(RoleSeeder::class);
    $user = User::factory()->create();
    $user->assignRole(Role::Reception->value);
    expect($user->fresh()->hasRole('reception'))->toBeTrue()
        ->and($user->fresh()->hasRole('admin'))->toBeFalse();
});
```
Fehlerfall-Test: `it(...)->throws(LogicException::class)` (HouseModelTest 30-32).

---

### `tests/Pest.php` (Helper-Fix, Wave 0)

**Analog:** sich selbst, Z. 7-24

Ist-Stand (Z. 7-24):
```php
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

function dropTestHouseDatabases(): void
{
    $prefix = (string) config('pms.house_db_prefix', '');
    if (! str_starts_with($prefix, 'pms_test_')) {
        throw new RuntimeException('Refusing to drop non-test databases');
    }
    foreach (DB::select('SHOW DATABASES LIKE ?', [str_replace('_', '\_', $prefix).'%']) as $row) {
        DB::statement('DROP DATABASE `'.array_values((array) $row)[0].'`');
    }
}
```
Anzupassen (Research Wave 0): vor dem Droppen `config(['database.connections.house.database' => null]); DB::purge('house');`; globales `afterEach(fn () => dropTestHouseDatabases())` hier registrieren, damit nicht jede Datei es setzt. Achtung: Der Helper nutzt die Default-Verbindung für `DROP DATABASE` (impliziter Commit nach dem Test: unkritisch, Transaktion ist im Teardown schon vorbei oder bereits beendet; Reihenfolge im Test prüfen, sonst `connectUsing`-Admin-Verbindung benutzen). Guard-Test hinzufügen: `expect(config('database.connections.mariadb.database'))->toBe('pms_test')`.

---

### `database/migrations/…_create_house_user_table.php` (T03; ebenso Audits/User-Spalten)

**Analog:** `database/migrations/2026_12_05_000001_create_houses_table.php`

Anonyme Migrationsklasse, `bigIncrements('id')`, `->timestamps()`, `down()` mit `dropIfExists`:
```php
// 2026_12_05_000001_create_houses_table.php 1-34 (Kern)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('houses', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 150);
            $table->char('country', 2)->default('DE');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('houses'); }
};
```
Übernehmen: Dateiname-Schema `2026_12_05_0000NN_…` (T10 sieht `2026_12_05_000010_add_is_active_to_users_table.php` vor), Imports `Migration`, `Blueprint`, `Schema`. Für `house_user`: `foreignId('house_id')->constrained()->cascadeOnDelete()`, `foreignId('user_id')->constrained()->cascadeOnDelete()`, `unique(['house_id','user_id'])`, `timestamps()` (passend zu `withTimestamps()`).
**Haus-Migrationen** (`database/migrations/house/…_create_audits_table.php`): gleiche Form, aber KEIN `->connection()`/`Schema::connection()` (Research Pattern 3); `user_id` unsignedBigInteger OHNE FK; nur `created_at`.
**Neue Spalten an users** (is_active default true, locale string(5) default 'de', app_authentication_secret/recovery_codes text nullable): `Schema::table('users', fn (Blueprint $t) => …)`, `down()` per `dropColumn`.

---

### `app/Models/User.php` und `app/Models/House.php` (Relationen, FilamentUser, MFA)

**Analog:** `app/Models/User.php` Z. 1-33 (Ist-Stand) und `app/Models/House.php`

User nutzt Laravel-13-Attribute statt `$fillable`-Property:
```php
// app/Models/User.php 7-19
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable;

    protected function casts(): array   // Methode, nicht Property
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }
}
```
House dagegen: klassisches `protected $fillable` + `protected $casts` (Z. 15-21). Beim Erweitern des jeweiligen Modells den Stil der Datei beibehalten (User: Attribute `#[Fillable([... 'is_active', 'locale'])]` + `casts()`-Methode mit `'is_active' => 'boolean'`).

**Relationen (T03, aus Research Code Examples):**
```php
public function houses(): BelongsToMany { return $this->belongsToMany(House::class)->withTimestamps(); }
public function hasHouse(House|int $house): bool { return $this->houses()->whereKey($house instanceof House ? $house->id : $house)->exists(); }
// House: public function users(): BelongsToMany { return $this->belongsToMany(User::class)->withTimestamps(); }
```
**FilamentUser (T10)** (verified from vendor 5.12.x, `Filament\Models\Contracts\FilamentUser`; `Http/Middleware/Authenticate.php` ruft `abort_if(..., 403)` wenn `canAccessPanel` false):
```php
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
class User extends Authenticatable implements FilamentUser
{
    public function canAccessPanel(Panel $panel): bool { return (bool) $this->is_active; }
}
```
=> A1 (403 bei inaktiv) ist damit aus dem Vendor-Code bestätigt.
**MFA (T14)** (verified from vendor 5.12.x): `implements HasAppAuthentication, HasAppAuthenticationRecovery` (`Filament\Auth\MultiFactor\App\Contracts\…`) + Traits `InteractsWithAppAuthentication`, `InteractsWithAppAuthenticationRecovery` (`…\App\Concerns\…`). Der Trait setzt `mergeCasts(['app_authentication_secret' => 'encrypted'])` und `mergeHidden` selbst in `initializeInteractsWithAppAuthentication()` => A3 geklärt: KEINEN eigenen Cast ergänzen. Getter: `getAppAuthenticationSecret()`, `saveAppAuthenticationSecret()`, `getAppAuthenticationHolderName()` (= `$this->email`).

---

### `database/factories/UserFactory.php` und `HouseFactory.php`

**Analog:** `UserFactory.php` Z. 36-44 (State-Muster)

```php
public function unverified(): static
{
    return $this->state(fn (array $attributes) => [
        'email_verified_at' => null,
    ]);
}
```
Neu analog: `public function inactive(): static { return $this->state(fn (array $a) => ['is_active' => false]); }`, plus in `definition()` `'is_active' => true, 'locale' => 'de'`. HouseFactory (Z. 15-29) setzt `check_in_time`/`check_out_time` bewusst nicht (DB-Defaults) – nicht ändern. Beachte: `House::factory()->create()` triggert ab T07 den Observer; `PMS_AUTO_PROVISION=false` in `phpunit.xml` (D-R1).

---

### `app/Services/HouseDatabase.php` (T04/T05, service, request-response, ARCHITEKTUR)

**Analog:** kein Service im Repo (`app/Services` existiert nicht). Bausteine aus dem Repo:
- Namensbildung: `House::databaseName()` (`app/Models/House.php` 23-30) wirft `LogicException`, wenn ungespeichert; Präfix aus `config('pms.house_db_prefix')`.
- Prefix-Guard-Muster: `tests/Pest.php` 17-20 (`str_starts_with($prefix, …)` + `RuntimeException`).
- Verbindungsdefinition: `config/database.php` 87-105 (Verbindung `house`, `database => null`, sonst Kopie von `mariadb`).

Konventionen (aus Repo): `final class`, namespace `App\Services`, strikte Typen, deutsche Fehlermeldung wie in T04-Blatt ("Datenbank $name existiert bereits"), Exceptions: `InvalidArgumentException` (ungültiger Name), `RuntimeException` (existiert / fehlt).
Code zum Kopieren: Research Pattern 1 (`create` über `DB::connectUsing('house_admin', array_merge(config('database.connections.house'), ['database' => null]), force: true)`; `exists` über `information_schema.SCHEMATA` auf der Default-Verbindung) und Pattern 2 (`connect`: `config([...house.database => $name]); DB::purge('house'); DB::reconnect('house');`). `connectUsing` ist im Vendor von Laravel 13.45 vorhanden (Research, verified). **Abweichung vom T04-Blatt:** Blatt schreibt `DB::connection()`; Research verlangt `connectUsing` (sonst `There is no active transaction` im Teardown). T04-Blatt muss entsprechend korrigiert werden.

---

### `app/Http/Middleware/SetCurrentHouse.php` und `SetLocale.php` (T08, middleware)

**Analog:** keine eigene Middleware im Repo (`bootstrap/app.php` 14-16 kennt nur `trustProxies`). Registrierung ausschließlich als Panel-Persistent-Middleware, NICHT in `bootstrap/app.php`.

Panel-Seite (verified from vendor 5.12.x, `Panel/Concerns/HasMiddleware.php` 52-62): `authMiddleware(array $middleware, bool $isPersistent = false)`; mit `isPersistent: true` zusätzlich `persistentMiddleware($middleware)` (Livewire-Update-Requests). Reihenfolge nach UI-SPEC: `SetLocale` VOR `SetCurrentHouse`. Beide nur Klassennamen (keine Parameter).
Inhalt SetCurrentHouse: Research Pattern 7, ergänzt um D-R8 (Admin: nur Existenz + `is_active`, nicht `house_user`; `$user->hasRole(Role::Admin->value)`), User ohne Haus durchlassen (Pitfall 3). Aufrufe: `app(HouseDatabase::class)->connect($house)`.
SetLocale: `app()->setLocale($user->locale)`, `Carbon::setLocale(...)`; Fallback `de`.

---

### `app/Observers/HouseObserver.php` (T07) und Registrierung

**Analog:** `app/Providers/AppServiceProvider.php` Z. 20-23 (`boot()` ist leer; hier `House::observe(HouseObserver::class)` bzw. `#[ObservedBy]` am Modell).
Gate: `config('pms.auto_provision')` (D-R1) – Datei `config/pms.php` analog erweitern:
```php
// config/pms.php (Ist 1-5)
return [
    'house_db_prefix' => env('PMS_HOUSE_DB_PREFIX', 'pms_house_'),
    // neu: 'auto_provision' => env('PMS_AUTO_PROVISION', true),
];
```
Test-Muster zum Prüfen des Literals im Default: `HouseConnectionConfigTest` Z. 21-27 (`toContain("env('PMS_HOUSE_DB_PREFIX', 'pms_house_')")`); gleiche Technik für `PMS_AUTO_PROVISION`.

---

### `app/Console/Commands/HouseMigrate.php`, `AuditPrune.php` (T06/T16, command, batch)

**Analog:** `routes/console.php` Z. 6-8 (nur Closure-Command) – kein Klassen-Command im Repo. Laravel-13-Autodiscovery: Klassen in `app/Console/Commands` werden automatisch geladen. Schedule-Zeile in `routes/console.php` (`Schedule::command('audit:prune')->daily();` mit `use Illuminate\Support\Facades\Schedule;`, neben dem vorhandenen `Artisan`-Import).
Kern: Research Pattern 3 (`Artisan::call('migrate', ['--database' => 'house', '--path' => 'database/migrations/house', '--force' => true])`) und Pitfall 4 (pro Haus `connect()`, fehlende DB loggen und weitermachen). Prune über Query Builder: `DB::connection('house')->table('audits')->where('created_at', '<', now()->subYears(10))->delete()`.

---

### `app/Providers/Filament/AdminPanelProvider.php` (T10 + Theme + i18n)

**Analog:** Spike `/var/www/pms-spike/app/Providers/Filament/AdminPanelProvider.php` (verified vendor 5.12.x)

**Imports + Middleware-Stack** (1:1 übernehmen, von `filament:install` erzeugt):
```php
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;   // Laravel 13 (nicht VerifyCsrfToken)
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return $panel->default()->id('admin')->path('admin')->login()->darkMode(false)
    ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
    ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
    ->pages([Dashboard::class])
    ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
    ->middleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class,
        AuthenticateSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
        SubstituteBindings::class, DisableBladeIconComponents::class, DispatchServingFilamentEvent::class])
    ->authMiddleware([Authenticate::class]);
```
Registrierung (Spike `bootstrap/providers.php`):
```php
return [
    App\Providers\AppServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
];
```
(Repo-Ist verwendet `use`-Import + `AppServiceProvider::class`; `filament:install` ergänzt die Zeile selbst.)

**Zusätze nach UI-SPEC, mit verifizierten Signaturen (vendor 5.12.x):**
- `->profile(?string $page = EditProfile::class, bool $isSimple = true)` (HasAuth 285) → eigene Klasse `App\Filament\Pages\Auth\EditProfile` übergeben.
- `->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: false)` (HasAuth 690; Default `isRequired = false`) – `use Filament\Auth\MultiFactor\App\AppAuthentication;`. Methoden von `AppAuthentication`: `make()`, `recoverable()`, `brandName()`, `codeWindow()`, `recoveryCodeCount()`.
- `->authMiddleware([SetLocale::class, SetCurrentHouse::class], isPersistent: true)` (zweiter Aufruf additiv zum ersten; `authMiddleware` merged mit `[...$this->authMiddleware, ...$middleware]`).
- `->viteTheme('resources/css/filament/admin/theme.css')` (HasTheme 27: `string|array $theme, ?string $buildDirectory = null`).
- `->colors([...])`: Palette-Arrays aus UI-SPEC; Spike nutzte `Color::generatePalette('#115E59')` (funktioniert, aber UI-SPEC verlangt die explizite verschobene Palette → Hex-Arrays beim Build gegen Filament 5 prüfen, UI-SPEC "Verify at build time").
- Render-Hook (HasRenderHooks 19): `->renderHook(string $name, Closure $hook, string|array|null $scopes = null)`; verfügbare Namen in `Filament\View\PanelsRenderHook` (verified): `USER_MENU_BEFORE = 'panels::user-menu.before'`, `TOPBAR_END = 'panels::topbar.end'`, `TOPBAR_START/BEFORE/AFTER`, `SIDEBAR_NAV_START`, `CONTENT_START`, `BODY_START`. → A5 geklärt: UI-SPEC-Wunsch `USER_MENU_BEFORE` existiert in 5.12.4.
```php
->renderHook(\Filament\View\PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.house-switcher'))
```
- Schrift OHNE externe Anfrage: Default-Provider ist `LocalFontProvider`, der bei leerer URL `''` ausgibt (`FontProviders/LocalFontProvider.php`); `BunnyFontProvider` wird nur gewählt, wenn `->font('X')` OHNE Provider gesetzt wird (`HasFont::getFontProvider()`). Der Spike-Aufruf `->font('Inter')` lädt deshalb von Bunny → NICHT übernehmen. Für die Phase: entweder gar kein `->font()` (Default `Inter Variable` lokal, Preload aus Filament) oder `->font('Inter Variable', provider: \Filament\FontProviders\LocalFontProvider::class)`; Fontsource-Import kommt in `theme.css`.
- Kein `AccountWidget`/`FilamentInfoWidget` (UI-SPEC `->widgets([])`), kein `->font('Inter')`, kein `->registration()/->passwordReset()`.
- `->brandName('PMS')`, `->brandLogo(fn () => view('filament.brand'))`, `->brandLogoHeight('2rem')` (HasBrandLogo 16/23 verified), `->sidebarCollapsibleOnDesktop()` (HasSidebar 23), `->globalSearch(false)` (HasGlobalSearch 31: `string|bool $provider`).

**Lang/Deutsch (verified):** Filament liefert `de` mit (`vendor/filament/filament/resources/lang/de/auth/pages/login.php`). Vorhandene Strings stimmen mit dem UI-SPEC bereits überein: `title=Anmelden`, `form.email.label=E-Mail-Adresse`, `form.password.label=Passwort`, `form.remember.label=Angemeldet bleiben`, `form.actions.authenticate.label=Anmelden`. Abweichend vom UI-SPEC: `heading` = "Melden Sie sich an." (UI-SPEC will `Anmelden`) → Override in `lang/vendor/filament-panels/de/auth/pages/login.php` nur für geänderte Keys (Key-Pfad `auth/pages/login`, Namespace `filament-panels`). Weitere Pakete mit eigenem `resources/lang/de`: `actions`, `forms`, `tables`, `support`, `schemas`, `notifications`, `widgets`, `infolists`.

---

### `app/Filament/Pages/Dashboard.php` + Blade (custom Seite)

**Analog:** Spike `app/Filament/Pages/Belegungsplan.php` + `resources/views/filament/pages/belegungsplan.blade.php` (verified vendor 5.12.x) und Vendor `Filament\Pages\Dashboard`.

```php
// Spike Belegungsplan.php 1-25 (Seitenform in Filament 5)
use Filament\Pages\Page;
use Filament\Support\Enums\Width;

class Belegungsplan extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';
    protected string $view = 'filament.pages.belegungsplan';      // NICHT static in Filament 5
    protected static ?string $title = 'Belegungsplan';             // für i18n stattdessen getTitle()/getNavigationLabel() überschreiben
    public function getMaxContentWidth(): Width|string|null { return Width::Full; }
    protected function getViewData(): array { return [ /* … */ ]; }  // Daten pro Render, keine Livewire-Property
}
```
Blade-Gerüst: `<x-filament-panels::page> … </x-filament-panels::page>`.
Vendor `Dashboard`: `$routePath = '/'`, `$navigationSort = -2`, `getNavigationLabel()`, `getNavigationIcon()` sind `#[Unexposed]` statisch überschreibbar. Für `__()`-Labels Methoden (`getNavigationLabel()`, `getTitle()`) überschreiben, nicht Property-Initialisierer (UI-SPEC "Resource properties"). Die Karte "Aktuelles Haus" liest `House::find(session('house_id'))` (zentrale Verbindung).
**Achtung (Spike):** Tailwind-Klassen in eigenen Blades werden vom Filament-Standard-CSS nicht kompiliert → mit eigenem Theme (`@source '../../../../resources/views/filament/…'`, siehe Theme) ODER Filament-Komponenten benutzen. `Width`-Enum: `Filament\Support\Enums\Width`.

---

### `resources/css/filament/admin/theme.css`, `vite.config.js`, `package.json` (D-R2)

**Analog:** Vendor-Stub `filament/stubs/ThemeCss.stub` (verified):
```css
@import '{{ filamentThemeCssPath }}';

@source '../../../../app/Filament/{{ classDirectory }}**/*';
@source '../../../../resources/views/filament/{{ viewDirectory }}**/*';
```
`php artisan make:filament-theme admin` erzeugt dies; danach die `@theme`-/Fontsource-/Focus-Blöcke aus UI-SPEC "Typography" und "Theme Implementation Notes" anhängen. Repo-Ist: `vite.config.js` und `resources/css/app.css`/`resources/js/app.js` (Laravel-13-Default) – dort nur `input` um `resources/css/filament/admin/theme.css` erweitern (Reihenfolge/Format der bestehenden Datei übernehmen; nicht gelesen, vor Änderung `Read`). `package.json` Pin `@fontsource-variable/inter` exakt `5.3.0` (UI-SPEC Registry Safety). `public/build` bleibt gitignored; Build im CT 105 mit Node 22.

---

### `app/Filament/Resources/HouseResource.php` / `UserResource.php` (T12/T13)

**Analog:** kein Resource im Repo, keiner im Spike (nur Page). Verifiziert aus dem Vendor (5.12.x):
- Basis: `Filament\Resources\Resource` mit `protected static ?string $model`, `public static function form(Schema $schema): Schema`, `infolist(Schema)`, `table(Table $table): Table`.
- Seitenklassen: `Filament\Resources\Pages\{ListRecords, CreateRecord, EditRecord, ManageRecords}`; Hooks in `CreateRecord`: `getCreatedNotification()`, `getCreatedNotificationTitle()`, `getCreatedNotificationMessage()`, `getRedirectUrl()`; in `EditRecord`: `getSavedNotification()`, `getSavedNotificationTitle()`, `mutateFormDataBeforeSave()`, `getRedirectUrl()`.
- Navigation/Rechte: statische Methoden `getNavigationGroup()`, `getNavigationSort()`, `shouldRegisterNavigation()`, `canAccess()` (in `Pages/Page.php` bzw. `CanAuthorizeAccess`), Resource-Ebene `canViewAny()` per Konvention (Quelle: Docs; in dieser Vendor-Version nicht in `Resource.php` gegrept → NICHT verifiziert, nach Generierung prüfen).
- Komponenten-Klassen existieren (verified per `ls`): `Filament\Schemas\Components\{Section, Grid, Group}`, `Filament\Forms\Components\{TextInput, Toggle, Select, CheckboxList, TimePicker, FileUpload}`, `Filament\Tables\Columns\{TextColumn, IconColumn, ImageColumn}`, `Filament\Tables\Filters\{TernaryFilter, SelectFilter}`, `Filament\Actions\{Action, EditAction}`.
- Modal-Labels (UI-SPEC Regel): `->requiresConfirmation()` (`CanRequireConfirmation`), `->modalHeading()`, `->modalDescription()`, `->modalSubmitActionLabel()`, `->modalCancelActionLabel()` (alle in `actions/src/Concerns/CanOpenModal.php`, verified).

Action-Modell aus dem Spike (verified vendor 5.12.x), Muster für Deaktivieren-Aktion und Filament-Actions allgemein:
```php
// Spike Belegungsplan.php 83-110
public function editReservationAction(): Action
{
    return Action::make('editReservation')
        ->modalHeading(fn (array $arguments) => 'Reservierung #'.($arguments['id'] ?? ''))
        ->slideOver()
        ->modalSubmitActionLabel('Speichern')      // in PMS: __('pms.…'), Wert darf nicht "Speichern" sein (UI-SPEC)
        ->fillForm(fn (array $arguments): array => Model::findOrFail($arguments['id'])->only([...]))
        ->schema([ TextInput::make('guest')->label('Gast')->required(), Select::make('unit_id')->searchable()->options(fn () => [...]), DatePicker::make('start_date')->required() ])
        ->action(function (array $data, array $arguments, Action $action) {
            // Validierung; bei Konflikt:
            Notification::make()->title('…')->body('…')->danger()->send();
            $action->halt();
            // …
            Notification::make()->title('Gespeichert')->success()->send();
        });
}
```
Namespace-Hinweis aus dem Spike: `Filament\Forms\Components\{DatePicker, Select, Textarea, TextInput}`, `Filament\Notifications\Notification`, `->schema([...])` statt `->form([...])`.
**Vorgehen für T12/T13:** `php artisan make:filament-resource House --generate` im CT 105 ausführen lassen (Claude), danach Felder aus UI-SPEC S6/S7 einsetzen; Gwen erst NACH generiertem Referenzcode (GWEN-TASK-RULES: keine Filament-Aufgaben ohne Referenz im Blatt). Business-Logik gehört in Action-Klassen (`app/Actions/…`, D-R14), nicht in Resource/Livewire (z. B. `DeactivateHouse`, `SyncUserRolesAndHouses`).
Sicherheit (User-Resource): Nicht-Admin 403 auf direkter URL (Acceptance Check 2); spatie-Rollen via `HasRoles` (`syncRoles`), Rollenwerte aus `App\Enums\Role` (`value` als Option-Key, Label `Role::label()`).

---

### `app/Filament/Pages/Auth/EditProfile.php` (Profil, Sprache, MFA)

**Analog:** Vendor `Filament\Auth\Pages\EditProfile` (verified, 5.12.x). Überschreibbare Hooks: `getNameFormComponent()`, `getEmailFormComponent()`, `getPasswordFormComponent()`, `getPasswordConfirmationFormComponent()`, `getCurrentPasswordFormComponent()`, `defaultForm(Schema $schema): Schema`, `mutateFormDataBeforeSave(array $data): array`, `getSavedNotification()`, `getSavedNotificationTitle()`, `getRedirectUrl(): ?string`, `isSimple()`, `getLayout()`. Für "Sprache wirkt sofort" (UI-SPEC): `getRedirectUrl()` auf `/admin/profile` + volle Redirect. `Select::make('locale')` mit `in:de,en`.

---

### Hausumschalter T11 (View + Route)

**Analog:** keiner (kein Controller mit Logik; `app/Http/Controllers/Controller.php` ist leer, `routes/web.php` nicht gelesen). Gerüst: Research Pattern 6 (`POST /admin/house/switch`, Panel-Auth-Middleware `Filament\Http\Middleware\Authenticate`), Blade-Komponenten `x-filament::dropdown` / `x-filament::dropdown.list.item` (NICHT verifiziert). Hook-Name `USER_MENU_BEFORE` ist verifiziert (siehe Panel). Logik des Zugriffs (Admin: alle aktiven, sonst `house_user` + aktiv) in EINER Action-Klasse (`app/Actions/…`), die auch `SetCurrentHouse` benutzt (eine Wahrheit, D-R14/D-R8).

---

### `lang/{de,en}/pms.php`, `validation.php`, `lang/vendor/…` (D-R10)

**Analog:** kein `lang/` im Repo. Format: reines PHP-Array (`return [...]`), verschachtelt nach `<area>.<group>.<name>` (UI-SPEC "Key schema"). Filament-Referenzformat (verified): `vendor/filament/filament/resources/lang/de/auth/pages/login.php`: `return ['title' => 'Anmelden', 'form' => ['email' => ['label' => 'E-Mail-Adresse'], …]]`. Overrides unter `lang/vendor/filament-panels/{de,en}/auth/pages/login.php` etc. (Paketnamen: `filament-panels`, `filament-actions`, `filament-forms`, `filament-tables`, `filament-schemas`, `filament-notifications`; exakter Namespace pro Paket beim Bau aus `vendor/filament/*/resources/lang` ableiten).
Parity-Test: Muster aus `HouseConnectionConfigTest.php` Z. 22 (`require base_path('config/pms.php')`) → `require base_path('lang/de/pms.php')` und rekursive Schlüsselmenge vergleichen.
`App\Enums\Role::label()` heute Literal-Text (`app/Enums/Role.php` 12-20: `'Rezeption'` …) und wird von `RoleSeederTest` Z. 32-37 mit deutschen Literalen geprüft → bei der Umstellung auf `__('pms.roles.'.$this->value)` bleibt der Test grün, solange `APP_LOCALE=de` in `phpunit.xml` gesetzt ist.

---

### `phpunit.xml`, `.env.example`

**Analog:** `phpunit.xml` Z. 20-36 (Muster `<env name="…" value="…"/>`); ergänzen: `APP_LOCALE=de`, `APP_FALLBACK_LOCALE=de`, `PMS_AUTO_PROVISION=false` (D-R1). `DB_URL=""` steht bereits dort (verhindert URL-Override). `CACHE_STORE=array`, `SESSION_DRIVER=array` bereits gesetzt (für MFA-Challenge-State im Cache geeignet; Research Pattern 5).

---

## Shared Patterns

### Hausverbindung `house` (alle Haus-DB-Zugriffe)
**Source:** `config/database.php` 87-105, `config/pms.php`, `app/Models/House.php` 23-30
Zugriff nur über `HouseDatabase::connect()`; Modelle für Haus-DB-Tabellen: `protected $connection = 'house'` (Trait `UsesHouseConnection`); Validation-Regeln auf Haus-Tabellen: `unique:house.table,col` (Pitfall 7). Produktionscode löscht nie DBs (D-10).

### Test-Isolation
**Source:** `tests/Pest.php` 7-24, `phpunit.xml`
Zentrale DB: `RefreshDatabase` (automatisch für `Feature`). Haus-DBs: `afterEach(fn () => dropTestHouseDatabases())`; `CREATE DATABASE` nur über `connectUsing('house_admin', …)`. Nie `config:cache` vor Tests, kein `--parallel`.

### Autorisierung nach Rolle
**Source:** `app/Enums/Role.php`, `database/seeders/RoleSeeder.php` 13-16, `app/Models/User.php` (`HasRoles`)
```php
$user->hasRole(Role::Admin->value)           // Prüfung (Resource::canViewAny, Middleware)
RoleModel::findOrCreate($case->value, 'web') // Guard 'web'
```

### Panel-Zugang
**Source:** `Filament\Http\Middleware\Authenticate` (Vendor) + `User::canAccessPanel()`
403 bei `is_active = false`; nicht angemeldet → Redirect `/admin/login`. Test-Vorlage vollständig in `tasks/T10.md` (`FilamentLoginTest`).

### Persistente Panel-Middleware (SetLocale, SetCurrentHouse)
**Source:** `Panel/Concerns/HasMiddleware.php` 52 (verified)
`->authMiddleware([...], isPersistent: true)`; nur Klassennamen; Livewire-Updates durchlaufen sie sonst nicht.

### Lokalisierung
`__('pms.…')` überall; keine Literale in `app/` und `resources/views/` (Acceptance Check 9). Labels in Resources über Methoden, nicht statische Property-Initialisierer.

### Commits / Tasks
Ein Commit pro Task, Message `Txx: …`; Gwen-Blätter nur nach rotem, von Claude geprüftem Test (GWEN-TASK-RULES). Einzel-Datei-Aufgaben mit Snippet (T03 Relationen, T15 Migration-Spalten, T16 Prune-Query, `lang/`-Dateien, `UserFactory::inactive()`) sind Gwen-tauglich; Filament-/Architektur-Dateien nicht.

## No Analog Found

| File | Role | Data Flow | Grund |
|---|---|---|---|
| `app/Observers/HouseObserver.php` | observer | event-driven | Kein Observer/Event im Repo; Muster aus Laravel-Docs (`created` → `HouseDatabase::create` + `Artisan::call('house:migrate')`, Gate `config('pms.auto_provision')`) |
| `app/Console/Commands/HouseMigrate.php`, `AuditPrune.php` | command | batch | Kein Klassen-Command im Repo; Research Pattern 3 |
| Hausumschalter-Controller/Route/Blade | controller/view | request-response | Keine Controller-Logik im Repo; Blade-Dropdown-Komponenten nicht verifiziert |
| `resources/views/errors/{403,404,419}.blade.php` | view | request-response | Keine Fehler-Views im Repo; Layout "Login-Karte" analog Filament-Simple-Layout (Vendor `filament-panels::components.layout.simple`, nicht gelesen) |
| Filament-Resource-Code (Form/Table-Felder) | resource | CRUD | Weder Repo noch Spike hat ein Resource; vor T12 `make:filament-resource` im CT 105 ausführen und Output als Referenz in die Blätter kopieren (Research A4) |
| Livewire-Tests für Filament (`Livewire::test(CreateHouse::class)`) | test | CRUD | Kein Livewire-Test im Repo oder Spike ("keine Tests"); Muster aus Filament-Testing-Docs, nicht verifiziert |
| `Filament`-Tabellen-Aktionen (Deaktivieren/Aktivieren, Badge-Spalten) | action | CRUD | Nur `Filament\Actions\Action` aus dem Spike (Page-Action) verifiziert; Table-Actions-Namespace `Filament\Actions\*` (Filament 5 vereinheitlicht) per `ls tables/src/Actions` nicht bestätigt (Verzeichnis enthielt nur `HeaderActionsPosition.php`) |

## Befunde, die den Plan beeinflussen

1. **T04-Blatt korrigieren:** `DB::connection()` → `DB::connectUsing('house_admin', …, force: true)` (Research Pattern 1). Sonst Teardown-Fehler.
2. **A1 bestätigt:** `Authenticate`-Middleware liefert 403 bei `canAccessPanel() === false` (T10-Test `assertForbidden` passt).
3. **A3 geklärt:** `InteractsWithAppAuthentication` setzt `encrypted`-Cast und `hidden` selbst; Migration nur `text` nullable.
4. **A5 geklärt:** `PanelsRenderHook::USER_MENU_BEFORE` existiert (Konstanten gelistet), `TOPBAR_END` als Fallback.
5. **Spike-Falle Font:** `->font('Inter')` aktiviert `BunnyFontProvider` (externe Anfrage, Acceptance Check 6). Nicht übernehmen; Default `LocalFontProvider` bzw. explizit setzen.
6. **Login-Überschrift:** Filament-`de` liefert `heading` = "Melden Sie sich an."; UI-SPEC will "Anmelden" → Override-Datei nötig, Test `assertSee('Anmelden')` ist durch `title`/Button ohnehin grün.
7. **Laravel-13-Middleware:** CSRF-Klasse heißt `Illuminate\Foundation\Http\Middleware\PreventRequestForgery`.
8. **Filament-5-Page:** `protected string $view` (nicht static), `schema()` statt `form()`, `Width` aus `Filament\Support\Enums`.
9. **User-Modell nutzt `#[Fillable]`-Attribut** (Laravel 13), House klassisches `$fillable`; Stil beim Erweitern beibehalten.
10. **`tests/Pest.php`-Helper** braucht Config-Reset + Purge und globales `afterEach` (Wave 0).

## Metadata

**Analog search scope:** `/home/pi/pms` (app, config, database, tests, routes, bootstrap, phpunit.xml), Spike `CT 105:/var/www/pms-spike` (Provider, Page, Blade, `vendor/filament/*`)
**Files scanned:** ca. 45 (Repo 25, Vendor/Spike 20)
**Pattern extraction date:** 2026-12-05
