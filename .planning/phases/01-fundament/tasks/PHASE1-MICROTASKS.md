# Phase 1 – Micro-Tasks (Entwurf, je ≤80 Zeilen + Pest-Test)
| # | Task | Abhängig von |
|---|------|--------------|
| T01 | Verbindung `house` in config/database.php (Kopie von mariadb, database=null) + Test | – |
| T02 | Migration + Model `House` (zentral: name, adresse, steuernr, ustid, logo, waehrung, zeitzone, checkin/out) + Test | – |
| T03 | Pivot `house_user` + Relationen User↔House + Test | T02 |
| T04 | Service `HouseDatabase::create(House)` → `CREATE DATABASE pms_house_<id>` + Test | T01, T02 |
| T05 | Service `HouseDatabase::connect(House)` (config setzen, DB::purge) + Test | T01 |
| T06 | Artisan `house:migrate {id?}` für database/migrations/house + Test | T04, T05 |
| T07 | Observer: House created → create + migrate + Test | T04, T06 |
| T08 | Middleware `SetCurrentHouse` (Session house_id, Zugriff prüfen) + Test | T03, T05 |
| T09 | spatie/laravel-permission + Seeder 4 Rollen + Test | – |
| T10 | Filament-Panel installieren, Login, nur aktive Benutzer + Test | T09 |
| T11 | Filament-Hausumschalter im Menü (nur zugeordnete Häuser) + Test | T08, T10 |
| T12 | Filament-Resource House (Admin) + Test | T02, T10 |
| T13 | Filament-Resource User inkl. Rollen/Häuser (Admin) + Test | T03, T09, T10 |
| T14 | 2FA optional (Filament MFA, default aus) + Test | T10 |
| T15 | Audit-Log-Tabelle in Haus-DB + Trait `Auditable` + Test | T06 |
| T16 | Command `audit:prune` (älter als 10 Jahre) + Schedule + Test | T15 |

Reihenfolge: T01, T02, T09 → T03, T04, T05 → T06, T10 → T07, T08, T12, T13, T14, T15 → T11, T16.
Architekturteile (T04–T08) prüft coder-opus besonders genau.
