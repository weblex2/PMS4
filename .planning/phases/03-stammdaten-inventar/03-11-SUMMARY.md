---
phase: 03-stammdaten-inventar
plan: 11
subsystem: numbering
tags: [nummernkreise, migration, concurrency]
requires: [03-10]
provides: [number_sequences, number_counters, NumberSequence::resolve, AllocateNumber, Testsuite Concurrency]
key-files:
  created:
    - database/migrations/2026_12_08_400001_create_number_sequences_table.php
    - database/migrations/2026_12_08_400002_create_number_counters_table.php
    - database/migrations/2026_12_08_400003_seed_number_sequences.php
    - app/Models/NumberSequence.php
    - app/Actions/Numbering/AllocateNumber.php
    - tests/Concurrency/NumberAllocationTest.php
    - tests/Concurrency/allocate-worker.php
    - tests/Feature/Numbering/AllocateNumberTest.php
  modified: [phpunit.xml, tests/Pest.php]
requirements-completed: []
completed: 2026-12-08
---

# Phase 3 Plan 11: Nummernvergabe Summary

Zentrale Nummernkreise mit atomarer Vergabe (Upsert + `lockForUpdate`), Parallelität per Zwei-Prozess-Test belegt.

## Commits
Präfix `T03-11:`, je Task Test-Commit und Umsetzungs-Commit.

## Live-Schritt
- Dumps `pms`, `pms_house_1`, `pms_house_2` (`*-pre-03-11-20261208-195710.sql`, Container `/root/backups`, Kopie Pi `/home/pi/backups/pms/`, sha256 gleich). Restore-Probe in Test-DBs: Tabellen- und Zeilenzahlen gleich.
- Genau die drei Migrationen 400001-400003 ausstehend, ausgeführt. 8 Kreise (2 firmenweit, 3 je Haus), 0 Zähler.
- Smoke 200, Admin-Prüfung Exit 0.
- Voller Restore nach `pms` ist ungetestet.

## Tests
Concurrency 4 grün, volle Suite zweimal hintereinander 860 grün.

Gegenprobe (nicht committet): Upsert und `lockForUpdate` durch SELECT/INSERT/UPDATE ersetzt: Concurrency 1, 2 und 2b rot, 3 grün. Danach Original wiederhergestellt.

## Deviations from Plan
- Task 1: Die Migrationen entstanden vor dem ersten Testlauf, daher kein Rot-Nachweis für die Seed-Tests. Task 2 wurde rot nachgewiesen.
- NUM-01 bleibt offen bis 03-12 (Verwaltung, Vorbelegung neuer Häuser).

## Offen für 03-12
Häuser, die vor 03-12 neu angelegt werden, erhalten noch keine Haus-Kreise.

## Self-Check: PASSED
