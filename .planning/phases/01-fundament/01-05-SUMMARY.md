---
phase: 01-fundament
plan: 05
subsystem: database
tags: [multi-house, migrations, observer, action]
requires: [01-01, 01-03]
provides: [HouseDatabase::migrate, house:migrate, ProvisionHouseDatabase, HouseObserver]
affects: [01-13, 01-15]
key-files:
  created:
    - app/Console/Commands/HouseMigrate.php
    - app/Actions/Houses/ProvisionHouseDatabase.php
    - app/Observers/HouseObserver.php
    - tests/Feature/HouseMigrateTest.php
    - tests/Feature/ProvisionHouseDatabaseTest.php
    - tests/Feature/HouseObserverTest.php
  modified:
    - app/Services/HouseDatabase.php
    - app/Providers/AppServiceProvider.php
requirements: [HOUSE-04]
completed: 2026-12-06
---

# Phase 1 Plan 05: Haus-Migrationen und Auto-Provisioning Summary

`house:migrate {id?}` und `HouseDatabase::migrate()` migrieren Haus-DBs robust (fehlende DB wird gemeldet, Exit 1); `ProvisionHouseDatabase` + `HouseObserver` legen beim Anlegen eines Hauses die DB an und migrieren sie, gated by `pms.auto_provision`.

## Tasks
- T06 (7092799): migrate() + Command, 8 Tests.
- T07 (388275b): Action (idempotent), Observer (nur `created`, kein Delete), Registrierung in AppServiceProvider, 6 Tests.

## Deviations from Plan
- Test "Fehler propagiert": `HouseDatabase` ist `final` und nicht mockbar; stattdessen echter Fehler über ungültigen Präfix (`Bad-` -> InvalidArgumentException aus der Injection-Schranke), Präfix wird im finally zurückgesetzt. Verhalten (Exception propagiert, Haus-Zeile bleibt) wie gefordert.
- Tests wurden zusammen mit der Implementierung geschrieben, nicht separat rot gelaufen (kein eigener RED-Commit).
- Gwen wurde nicht eingesetzt (beide Tasks `executor: claude`).

## Verification
Volle Suite: 71 Tests grün; keine `pms_test_house_*` DBs übrig; `house:migrate` gegen Prod: Exit 0.

## Self-Check: PASSED
