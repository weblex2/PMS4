---
phase: 01-fundament
plan: 01
subsystem: testing, multi-house-db
tags: [pest, mariadb, house-database, test-guard]
requires: []
provides:
  - "Test-Guard + globaler Cleanup über Verbindung house_admin"
  - "App\\Services\\HouseDatabase (create/exists/connect/current)"
  - "config pms.auto_provision (D-R1)"
affects: [01-02, house-provisioning]
tech-stack:
  added: []
  patterns: ["DDL nur über separate Verbindung house_admin (D-R5)"]
key-files:
  created:
    - app/Services/HouseDatabase.php
    - tests/Feature/TestDatabaseGuardTest.php
    - tests/Feature/HouseDatabaseCreateTest.php
    - tests/Feature/HouseDatabaseConnectTest.php
  modified:
    - tests/Pest.php
    - config/pms.php
    - phpunit.xml
    - .env.example
key-decisions:
  - "Pest ->afterEach() am globalen pest()->extend(...)-Aufruf ruft dropTestHouseDatabases()"
  - "auto_provision als (bool) env(...) gecastet, da phpunit <env value=false> als leerer String ankommt"
requirements-completed: [TEST-01, HOUSE-03, HOUSE-04]
duration: 15min
completed: 2026-12-06
---

# Phase 1 Plan 01: Test-Guard und HouseDatabase Summary

Abgesicherte Testbasis (Guard, Cleanup über house_admin) und Service HouseDatabase mit transaktionsneutralem create() sowie connect()/current().

## Commits
- 64b5d14 T00: Test-Guard, Cleanup über house_admin, auto_provision-Flag
- 4543d8b T04: HouseDatabase::create()
- e03b7d5 T05: HouseDatabase::connect()/current()

Volle Suite: 31 Tests grün, keine pms_test_house_*-Reste.

## Deviations from Plan

**1. [Rule 1 - Bug] SHOW DATABASES LIKE mit Binding schlägt fehl** – auf der house_admin-Verbindung (echte Prepared Statements) Syntaxfehler. Fix: Abfrage über information_schema.SCHEMATA mit LIKE ?. Datei: tests/Pest.php.

**2. [Rule 1 - Bug] PMS_AUTO_PROVISION=false aus phpunit.xml ergab ''** – config/pms.php nutzt jetzt `(bool) env('PMS_AUTO_PROVISION', true)`; das geforderte Literal bleibt enthalten.

## Known Stubs
None.

## Self-Check: PASSED
