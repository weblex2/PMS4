---
phase: 3
slug: stammdaten-inventar
status: draft
nyquist_compliant: true
wave_0_complete: false
created: 2026-12-08
---

# Phase 3 — Validation Strategy

Quelle: 03-RESEARCH.md "Validation Architecture". Läufe nur seriell, nie mit gecachter Config.

## Test Infrastructure
- Framework: Pest 5.3; `phpunit.xml`, `tests/TestCase.php` (DB-Guard auf `pms_test`), `tests/Pest.php`
- Voll: `ssh root@192.168.178.134 'cd /var/www/pms && test ! -f bootstrap/cache/config.php && rtk test runuser -u www-data -- env -u DB_DATABASE -u DB_URL php artisan test'`
- Schnell: `ssh root@192.168.178.134 'cd /var/www/pms && test ! -f bootstrap/cache/config.php && rtk test runuser -u www-data -- env -u DB_DATABASE -u DB_URL php artisan test --filter=Name'`
- Concurrency (ab 03-11): `ssh root@192.168.178.134 'cd /var/www/pms && test ! -f bootstrap/cache/config.php && rtk test runuser -u www-data -- env -u DB_DATABASE -u DB_URL php artisan test --testsuite=Concurrency'`
- Smoke und Admin-Prüfung: 01.1-LIVE-RUNBOOK 3 und 3b; ab 03-04 `.planning/ops/03-admin-check.php`

## Sampling Rate
- Je Task: der Filter aus der Tabelle (im Schnell-Befehl)
- Je Plan/Welle: volle Suite, Smoke, Admin-Prüfung (03-LIVE-RUNBOOK D)
- Vor Abnahme: volle Suite inklusive Concurrency grün

## Per-Plan Verification Map
Befehl jeweils im Container mit dem SSH-Rahmen oben.

| Plan | Wave | Requirement | Befehl | Status |
|---|---|---|---|---|
| 03-01 | 1 | INV-04, MD-04 (D-18, D-19) | `php artisan test --filter=PermissionCatalog` | pending |
| 03-02 | 2 | INV-01..05, MD-01..04 (Schema) | `php artisan test --filter=HouseSchema` | pending |
| 03-03 | 3 | INV-01, Hausbindung | `php artisan test --filter="HouseBinding\|MasterData"` | pending |
| 03-04 | 4 | INV-01, REST/MCP | `php artisan test --filter="Amenities\|Parity\|ToolList"` | pending |
| 03-05 | 5 | INV-01..03, INV-05 | `php artisan test --filter="RoomTypes\|RoomsTest"` | pending |
| 03-06 | 6 | INV-01..03, INV-05 | `php artisan test --filter="InventoryApi\|InventoryTools\|Parity"` | pending |
| 03-07 | 7 | INV-04 | `php artisan test --filter=UnitBlocks` | pending |
| 03-08 | 8 | MD-01, MD-03 | `php artisan test --filter="TaxRates\|GuestCategories"` | pending |
| 03-09 | 9 | MD-02 | `php artisan test --filter=MealTypes` | pending |
| 03-10 | 10 | MD-04 | `php artisan test --filter=Articles` | pending |
| 03-11 | 11 | NUM-01 parallel | `php artisan test --testsuite=Concurrency` | pending |
| 03-12 | 12 | NUM-01 | `php artisan test --filter=NumberSequence` | pending |
| 03-13 | 13 | alle (Abnahme) | `php artisan test --filter=PhaseThreeAcceptance` | pending |

## Wave 0 Requirements
Testdateien entstehen test-first im jeweiligen Plan; Framework ist vorhanden.
- `tests/Feature/MasterData/` (HouseSchema, Access, Amenities, TaxRates, GuestCategories, MealTypes, Articles, PhaseThreeAcceptance)
- `tests/Feature/Inventory/` (HouseBinding, RoomTypes, Rooms, UnitBlocks)
- `tests/Feature/Api/InventoryApiTest.php`, `tests/Feature/Mcp/` (InventoryTools, ToolList; Parity vorhanden)
- `tests/Feature/Numbering/` (AllocateNumber, NumberSequence)
- `tests/Concurrency/NumberAllocationTest.php`, `allocate-worker.php`, Suite in `phpunit.xml`

## Manual-Only Verifications
| Verhalten | Requirement | Schritte |
|---|---|---|
| Oberfläche DE/EN, Zwei-Tab-Hauswechsel, Präfixe | alle | 03-13 Task 2 |
| Live-Migration aller Haus-DBs | Schema | 03-02 Task 2 |
