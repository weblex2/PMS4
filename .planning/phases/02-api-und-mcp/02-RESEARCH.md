# Phase 2: API & MCP-Grundlage - Research

**Researched:** 2026-12-08
**Confidence:** HIGH (Pakete, Code-Ist-Stand), MEDIUM (Scramble-Details, Client-Verhalten)

<user_constraints>
## User Constraints (from CONTEXT.md)

### Locked Decisions
- **D-01:** Admins erstellen und widerrufen Tokens für jeden Benutzer; zusätzlich verwaltet jeder Benutzer seine eigenen Tokens im Profil
- **D-02:** Tokens laufen nicht ab; Ende nur durch Widerruf
- **D-03:** API/MCP können, was die Oberfläche kann, AUSSER: Admin-Kennzeichen vergeben/entziehen, Passwörter setzen, Tokens erstellen
- **D-04:** Rollen und Benutzerrechte aus 01.1 sind per API/MCP lesbar und zuweisbar (über `DelegationRules` und die vorhandenen Actions)
- **D-05:** MCP und API nur per HTTPS im LAN/Tailscale (`pms.home.noppenberger.org`), nicht öffentlich

### Claude's Discretion (Annahmen, Alex kann widersprechen)
- Per API/MCP angelegte Benutzer erhalten ein zufälliges, nirgends ausgegebenes Passwort; Login erst nach Passwortsetzen durch einen Admin in der Oberfläche (folgt aus D-03)
- Tokens deaktivierter Benutzer wirken nicht (401); Token-Klartext wird nur einmal angezeigt
- Anlegen/Ändern von Rollen-Vorlagen gehört nicht zu D-04 (nur lesen und zuweisen)
- Fehlerformat, Rate-Limit-Höhe, OpenAPI-Werkzeug: Research/Planung

### Deferred Ideas (OUT OF SCOPE)
- Öffentlicher Zugriff (z. B. claude.ai im Browser)
</user_constraints>

<phase_requirements>
## Phase Requirements

| ID | Kurz | Grundlage |
|----|------|-----------|
| API-01 | Tokens je Benutzer | Sanctum, Token-Actions, Filament-UI |
| API-02 | `/api/v1`, `X-House-Id` | Middleware auf `AccessibleHouses` |
| API-03 | Fehlerformat, Version | zentraler Renderer in `bootstrap/app.php` |
| API-04 | OpenAPI | Scramble |
| API-05 | Audit | Middleware, zentrale `audits` |
| API-06 | Rate-Limit | benannter Limiter je Token |
| MCP-01/02 | Server, Tools | `laravel/mcp`, gleiche Actions |
| MCP-03 | Muster ab Phase 3 | Verzeichnis-/Testkonvention unten |
</phase_requirements>

## Summary

Alle drei Pakete lösen im Container ohne Updates bestehender Pakete auf (`composer require --dry-run`, Laravel 13.45, PHP 8.4.28). Sanctum liefert die Token-Auth für REST und MCP; OAuth/Passport ist nicht nötig (kein claude.ai-Zugriff).

Die eigentliche Arbeit liegt in der Absicherung: vier Actions ohne Admin-Prüfung, Eingabefilter für D-03, Audit/Limit, und der Umstand, dass `/var/www/pms` live ist.

**Korrektur zur Annahme "Audit liegt je Haus":** `Audit::record` schreibt auf die Verbindung des Modells. `User`, `House`, `AccessRole` sind zentral, ihre Einträge liegen in `pms.audits`. Haus-`audits` nutzt noch kein Modell. API/MCP-Zugriffslog gehört deshalb in `pms.audits`; keine neue Migration nötig.

## Project Constraints (CLAUDE.md, LIVE-RUNBOOK)
- artisan/composer nur im Container als `www-data` (composer mit `HOME=/tmp`); jede Datei ist sofort live.
- Live-Migration nur nach Runbook Abschnitt 4 (Dump, Restore-Probe); nie `config:cache`, `migrate:fresh`.
- Tests nur gegen `pms_test` / `pms_test_house_*`, MariaDB, nicht parallel; Test zuerst, Commit je Task (`Txx:`), Blätter klein, Gwen aus.
- Nach jedem Schritt Smoke-Test + `.planning/ops/01.1-admin-check.php`; danach `chown` (auch `routes`).
- Fachlogik in `app/Actions`; UI-Texte DE/EN (Paritätstest); neue Tailwind-Klassen brauchen `npm run build`.

## Architectural Responsibility Map

| Fähigkeit | Ebene |
|-----------|-------|
| Rechteprüfung | Actions (nicht Controller/Tool) |
| Auth, Limit, Audit, Hauswahl | HTTP-Middleware, gemeinsam für API und MCP |
| Ein-/Ausgabeform | API-Resources / MCP-Tools (dünn) |
| Tokens, Audit | zentrale DB |

## Standard Stack

| Paket | Version | Zweck |
|-------|---------|-------|
| `laravel/sanctum` | `^4.5` (v4.5.0) | Tokens |
| `laravel/mcp` | `^1.3` (v1.3.0, zieht `symfony/yaml`) | MCP-Server |
| `dedoc/scramble` | `^0.13.55` | OpenAPI aus Routen/FormRequests/Resources, ohne Annotationen |

Scramble statt L5-Swagger/handgepflegter YAML: Doku kann nicht vom Code abweichen (SC3). Es ist 0.x, also Minor pinnen.

### Package Legitimacy Audit
| Paket | Quelle | slopcheck | Disposition |
|-------|--------|-----------|-------------|
| laravel/sanctum | laravel.com/docs | nicht gelaufen | offiziell, freigegeben |
| laravel/mcp | laravel.com/docs, in REQUIREMENTS genannt | nicht gelaufen | offiziell, freigegeben |
| dedoc/scramble | scramble.dedoc.co | nicht gelaufen (kennt Composer vermutlich nicht) | [ASSUMED], Checkpoint für Alex |

`composer require --dry-run` meldete keine Security-Advisories.

### Installation
```bash
runuser -u www-data -- env HOME=/tmp composer require laravel/sanctum:^4.5 laravel/mcp:^1.3 dedoc/scramble:^0.13.55
runuser -u www-data -- php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
runuser -u www-data -- php artisan vendor:publish --tag=ai-routes
```
**Nicht** `php artisan install:api` verwenden (ändert Dateien und migriert in einem Zug, umgeht das Runbook). `routes/api.php` von Hand anlegen und in `withRouting(api: ..., apiPrefix: 'api')` eintragen, Gruppe `prefix('v1')`.

## Architecture Patterns

```
Client --HTTPS--> Caddy(.11) --> nginx
  /api/v1/*  ┐
  /mcp       ┘-> secure-Check -> auth:sanctum (is_active) -> SetLocale -> LogAccess -> throttle:pms-token
        REST: ResolveApiHouse -> Controller ┐
        MCP : Tool(house_id)               ├-> Actions / EffectivePermissions / DelegationRules -> DB
```

```
app/Http/Middleware/{ResolveApiHouse,LogTokenAccess,RequireHttps}.php
app/Http/Controllers/Api/V1/   app/Http/Resources/V1/
app/Mcp/Servers/PmsServer.php  app/Mcp/Tools/{Houses,Users,Rights}/
app/Actions/Tokens/{CreateToken,RevokeToken}.php
tests/Feature/{Api,Mcp,Tokens}/
```

### 1. Tokens
- `HasApiTokens` am User. `config/sanctum.php`: `expiration => null` (D-02), **`guard => []`** (Standard `web` akzeptiert sonst Session-Cookies vor dem Token). [VERIFIED: Sanctum Guard.php v4.5.0]
- Deaktivierte Benutzer:
```php
Sanctum::authenticateAccessTokensUsing(fn ($token, bool $valid) => $valid && (bool) $token->tokenable?->is_active);
```
- Keine Abilities (Rechte = Benutzerrechte, bei jedem Request frisch aus der DB).
- `CreateToken`/`RevokeToken`: Akteur aktiv und (Admin oder selbst). Beide auditieren (`token_created`, `token_revoked`, ohne Hash/Klartext). Klartext einmal in der UI anzeigen, nicht in Session/Notification-Tabelle speichern.
- UI: Abschnitt im Profil (`EditProfile`) und beim Benutzer (`EditUser`), am besten eine gemeinsame Livewire-/Filament-Komponente. Kein API-Endpunkt zum Erstellen (D-03).

### 2. Hauswahl (zustandslos)
`SetCurrentHouse` **nicht** wiederverwenden: es nutzt Session und fällt still aufs erste Haus zurück; `SwitchHouse` schreibt ebenfalls nur Session. Wiederverwenden: `AccessibleHouses::canAccess`, `HouseDatabase::connect`, `CurrentHouse`.
- REST: `X-House-Id` fehlt auf hausgebundener Route → 400; nicht numerisch, fremd, inaktiv, unbekannt → 403 (gleich, keine Existenz-Auskunft); `RuntimeException` beim Connect → 503. Kein Fallback.
- MCP: Argument `house_id` je Tool (Header lassen sich pro Aufruf nicht setzen). "Hauswahl" = Tool `list-houses` + Argument; kein serverseitiger Zustand. (Annahme A1)

### 3. Endpunkte / Tools

| REST | MCP-Tool | Recht | Action |
|------|----------|-------|--------|
| GET houses, houses/{id}, houses/current | list-houses, get-house | angemeldet; nur zugängliche (Admin: auch inaktive) | AccessibleHouses / Query |
| POST/PATCH houses, PUT houses/{id}/active | create/update-house, set-house-active | Admin | CreateHouse, UpdateHouse, SetHouseActive |
| GET me | whoami | angemeldet | - |
| GET/POST/PATCH users, PUT users/{id}/active | list/get/create/update-user, set-user-active | Admin | CreateUser, UpdateUser, SetUserActive |
| GET house-users, house-users/{id}/rights | list-house-users, get-user-rights | `users.view` im Haus | `explain()` |
| PUT house-users/{id}/roles | set-user-roles | DelegationRules | SyncUserHouseRoles |
| PUT house-users/{id}/rights/{permission} | set-user-right | DelegationRules | SetUserHouseRight |
| GET roles | list-roles | Admin oder `users.view` im Haus | Query; zusätzlich `assignableRoleIds` ausgeben |

Leserechte exakt wie `EditUserRights::authorizeTarget` / `UserRights::usersQuery`: Ziel muss im Haus sein, Nicht-Admins sehen keine Admins. Diese Logik liegt heute in Filament-Seiten: als Action/Query herausziehen und von UI, API, MCP nutzen (D-R14).

### 4. Admin-Prüfungen und Action-Anpassungen (Pflicht, zuerst)

| Action | Änderung |
|--------|----------|
| `CreateHouse`, `UpdateHouse`, `SetHouseActive` | Parameter `User $actor` ergänzen, `is_active && is_admin` sonst `AuthorizationException` |
| `SetUserActive` | Actor vorhanden, Admin-Prüfung ergänzen |

Anzupassende Aufrufer: `HousesTable` (2x), `Houses/Pages/CreateHouse`, `EditHouse`, `UsersTable` (unverändert), Tests `HouseActionsTest`, ggf. `UserActionsTest`/`AdminFlagTest`. Signatur und Aufrufer im selben Schritt speichern (Live). `CreateUser`, `UpdateUser`, `SetUserAdminFlag` prüfen schon; Rechte-Actions prüfen über DelegationRules. Rollen-Actions werden nicht exponiert.

### 5. D-03-Fallen in den Benutzer-Endpunkten
- `password`, `password_confirmation`, `is_admin`: in API/MCP mit 422 ablehnen (`prohibited`), nicht still verwerfen. `UpdateUser` würde beides sonst ausführen.
- Create: `Str::password(40)` als password + confirmation, nie ausgeben.
- `UpdateUser` verlangt `first_name,name,email,locale` und nicht-null: PATCH mit aktuellen Werten mergen.
- `houses` in `UpdateUser` löscht Rollen/Ausnahmen entzogener Häuser. Die UI fragt nach: API/MCP verlangen dann `confirm_house_removal: true` (sonst 409).
- Passwort-Reset ist im Panel nicht aktiviert; E-Mail-Änderung ermöglicht also keine Übernahme.

### 6. Fehlerformat (nur REST)
```json
{"error": {"code": "validation_failed", "message": "...", "details": {"email": ["..."]}}}
```
401 `unauthenticated`, 403 `forbidden`, 404 `not_found`, 405 `method_not_allowed`, 400 `house_required`, 409 `conflict`, 422 `validation_failed`, 429 `rate_limited` (Retry-After behalten), 503 `house_unavailable`, 500 `server_error` (auch `HouseProvisioningFailed`). Umsetzung per `$exceptions->render()` nur für `api/*`. Bei 500 nie Exception-Text: `APP_DEBUG=true` ist live. Version im Pfad `/api/v1`; Erfolg als Resource (`data`, `meta` bei Pagination).

### 7. Rate-Limit
```php
RateLimiter::for('pms-token', fn (Request $r) => Limit::perMinute((int) config('pms.api_rate_limit', 120))
    ->by($r->user()?->currentAccessToken()?->getKey() ?? $r->ip()));
```
Gleicher Limiter an API und MCP (gemeinsames Budget je Token). 120/min, weil MCP-Handshake und `tools/list` mitzählen. Cache-Store `database` reicht.

### 8. Audit (API-05)
Middleware nach Auth, vor Throttle (so werden 403/429 mitgeloggt), schreibt in `pms.audits`:
`event` `api_access` / `mcp_access` (Spalte ist `string(20)`), `auditable` = Token (`PersonalAccessToken`, ID), `new_values` = `{action: "GET api/v1/users/{user}" bzw. MCP-Methode+Toolname, status, house_id}`. `user_id`/`user_name` kommen aus `auth()`. Nie Header, Body oder Argumente speichern. MCP-Toolfehler sind HTTP 200 mit `isError`: Ergebnis aus der Antwort lesen. Fachliche Änderungen auditieren die Actions weiterhin selbst. `audit:prune` deckt die zentrale Tabelle ab (Lesezugriffe bleiben damit 10 Jahre, A2).

### 9. MCP-Server
```php
// routes/ai.php
Mcp::web('/mcp', PmsServer::class)->middleware([RequireHttps::class, 'auth:sanctum', SetLocale::class, LogTokenAccess::class, 'throttle:pms-token']);
```
- Streamable HTTP (POST; GET/DELETE → 405). Origin-Prüfung erlaubt `APP_URL`; Clients ohne Origin passieren. [VERIFIED: Quelltext v1.3.0]
- Tools: `schema()`, `$request->user()`, `Response::structured([...])`; `shouldRegister` blendet Admin-Tools für Nicht-Admins aus. Das ist nur Komfort, die Action prüft.
- `ValidationException`/`AuthorizationException` aus Actions werden automatisch zu Tool-Fehlern.
- `public int $defaultPaginationLength = 50;` am Server, Standard 15 ist kleiner als die Tool-Zahl (~14, ab Phase 3 mehr).
- Client: `claude mcp add --transport http pms https://pms.home.noppenberger.org/mcp --header "Authorization: Bearer <token>"` [ASSUMED]

### 10. OpenAPI
Routen `/docs/api` und `/docs/api.json`; `api_path` auf `api/v1`; Bearer-Schema über `security_strategy` (`MiddlewareAuthSecurityStrategy`). [CITED: scramble.dedoc.co/installation]
Zugriff: Standard ist "in `local` für alle offen", und live läuft `APP_ENV=local`. Deshalb Middleware auf `['web', 'auth:web,sanctum']` setzen (jeder aktive Benutzer).

## Don't Hand-Roll
| Problem | Nutzen |
|---------|--------|
| Token-Erzeugung/Hashing | Sanctum |
| JSON-RPC/MCP-Protokoll | laravel/mcp |
| OpenAPI-YAML | Scramble |
| Zähler fürs Limit | `RateLimiter` |
| Rechte in Controllern/Tools | Actions, `EffectivePermissions`, `DelegationRules` |

## Common Pitfalls
1. **Scramble ist ab `composer require` live und offen.** `config/scramble.php` (restriktive Middleware) vor dem require anlegen.
2. **`/mcp` ohne Token liefert 302 auf `/admin/login`**, wenn kein JSON-Accept kommt (`redirectGuestsTo`). `shouldRenderJsonWhen` um `$request->is('mcp')` erweitern.
3. **HTTP im LAN:** nginx lauscht auf :80, `http://192.168.178.134/api` nähme Tokens im Klartext an (verletzt D-05). `RequireHttps` (`$request->secure()`, TrustProxies .11 ist gesetzt); in Tests `https://`-URLs oder Ausnahme für `testing`.
4. **Tests:** `Sanctum::actingAs` hat keinen echten Token (ID für Limit/Audit fehlt); `createToken` + `withToken` nutzen. Zwischen zwei Requests eines Tests `app('auth')->forgetGuards()`, sonst bleibt der widerrufene Token "angemeldet".
5. **Reihenfolge live:** Token-Migration (zentral, Runbook 4 inkl. Dump) vor Code, der `tokens` liest (UI-Abschnitt, Routen).
6. **`HouseDatabase::connect` ist Prozess-Config:** je Request/Tool-Aufruf neu verbinden, nie Zustand aus früherem Aufruf annehmen.
7. **Laufende Rechte:** keine Rechte im Token oder Cache ablegen.

## Environment Availability
| Abhängigkeit | Stand |
|--------------|-------|
| PHP 8.4.28, Laravel 13.45.0, Composer 2.11.3 | vorhanden, Config nicht gecacht |
| TLS-Proxy `pms.home.noppenberger.org`, `APP_URL` https | laut Konfiguration vorhanden; `/api` von außen nicht getestet |
| MCP-Testclient | Claude Code auf dem Pi-Host; manueller Abnahmetest |

## Validation Architecture
| | |
|--|--|
| Framework | Pest 5, `phpunit.xml`, MariaDB `pms_test` |
| Befehl | Runbook Abschnitt 2; einzeln mit `--filter=` |
| Stand | 478 Tests grün (01.1-Verifikation) |

| Req | Nachweis (Wave 0: alle Dateien fehlen) |
|-----|----------|
| API-01 | `Tokens/TokenActionsTest`: selbst/Admin ja, fremd 403; widerrufen/fehlend/inaktiv 401; kein Ablauf |
| API-02 | `Api/HouseHeaderTest`: 400/403/Admin alle; `Api/PermissionTest`: ohne `users.view` 403 (01.1 D-07); Delegation über API |
| API-03 | `Api/ErrorFormatTest` je Statuscode, kein Trace |
| API-04 | `Api/OpenApiTest`: Gast abgewiesen; jede `api/v1`-Route steht in `api.json` |
| API-05 | `Api/AccessLogTest` für REST und MCP, ohne Geheimnisse |
| API-06 | `Api/RateLimitTest`: Limit per Config klein, 429, zweiter Token frei |
| MCP-01/02 | `Mcp/*`: HTTP 401 ohne Token; `PmsServer::actingAs($u)->tool(...)`, `assertHasErrors`; Parität zu REST |
| D-03 | password/is_admin per REST und MCP abgelehnt |
| Admin-Checks | je Action: Nicht-Admin wirft |

## Security Domain
| ASVS | Maßnahme |
|------|----------|
| V2/V3 | Sanctum-Token (SHA-256), `guard => []`, Widerruf, inaktiv = 401 |
| V4 | Prüfung in Actions; IDOR: Ziel muss im Haus sein; gleiche 403 |
| V5 | bestehende Rules + `prohibited`; MCP-Argumente validieren |
| V6/V9 | keine eigene Krypto; HTTPS erzwingen |

Restrisiko: nie ablaufende Admin-Tokens (D-02) bedeuten Vollzugriff bis zum Widerruf; `last_used_at` in der Token-Liste anzeigen. Fehlversuche ohne gültigen Token sind nicht gedrosselt (nur LAN, akzeptabel). MCP-Clients sind LLMs: Freitext aus der DB in Tool-Antworten ist Prompt-Injection-Fläche.

## Vorgeschlagene Reihenfolge
1. Admin-Prüfungen in Actions + Leselogik aus Filament ziehen
2. Pakete, Konfiguration, Token-Migration (Live-Schritt)
3. Token-Actions + UI
4. API-Gerüst: Middleware, Fehlerformat, Limit, Audit
5. Endpunkte (Häuser, Benutzer, Rechte)
6. MCP-Server + Tools
7. OpenAPI, Abnahme mit echtem Client

## Assumptions / Open Questions (RESOLVED)
| # | Annahme/Frage | Empfehlung |
|---|---------------|------------|
| A1 | MCP-Hauswahl als Argument statt Zustand | so umsetzen |
| A2 | Auch Lesezugriffe 10 Jahre im Audit | so lassen, Menge klein |
| A3 | 120 Aufrufe/min je Token | konfigurierbar |
| A4 | `confirm_house_removal` bildet die UI-Rückfrage ab | so umsetzen |
| Q1 | Eigenes Profil (Name, E-Mail, Sprache) für Nicht-Admins per API? Die UI kann es, eine Action fehlt | RESOLVED 2026-12-08: nein (D-06). Haus-Logo ebenfalls nein (D-07) |

## Sources
- laravel.com/docs/13.x/sanctum, laravel.com/docs/13.x/mcp
- Quelltext laravel/mcp v1.3.0, laravel/sanctum v4.5.0 (GitHub-Tags)
- scramble.dedoc.co/installation
- Composer im Container (`show -a`, `require --dry-run`), Projektcode

**Gültig bis:** ca. 2027-01-07
