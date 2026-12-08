---
phase: 03-stammdaten-inventar
plan: 02
subsystem: haus-schema
tags: [migration, house-db, seeds, live]
requires: [03-01]
provides: [13 Stammdaten-Tabellen je Haus-DB, Vorbelegungen Steuer/Verpflegung/Gästekategorien/Artikelgruppen]
key-files:
  created:
    - database/migrations/house/2026_12_08_3000*_create_*_table.php
    - database/migrations/house/2026_12_08_3001*_seed_*.php
    - tests/Feature/MasterData/HouseSchemaTest.php
requirements-completed: []
completed: 2026-12-08
---

# Phase 3 Plan 02: Haus-Schema Summary

13 Stammdaten-Tabellen (je eine Migration) und 4 Datenmigrationen mit Startwerten; live in `pms_house_1` und `pms_house_2`. Noch kein App-Code nutzt sie.

## Commits
Präfix `T03-02:`: Test (rot), dann Migrationen. Task 2 ohne Codeänderung.

## Live-Schritt
- Dumps `pms`, `pms_house_1`, `pms_house_2` (`*-pre-03-02-20261208-155755.sql`, Container `/root/backups`, Kopie Pi `/home/pi/backups/pms/`, sha256 gleich).
- Restore-Probe nach `pms_test` und `pms_test_house_restore1/2`: Tabellen- und Zeilenzahlen gleich; Suite danach 738 grün, Test-DBs aufgeräumt.
- `house:migrate 1`, geprüft, dann `house:migrate`. Je Haus: 15 Tabellen, 3 Steuersätze/3 Werte, 6 Verpflegungsarten/5 Bausteine, 5 Gästekategorien, 3 Artikelgruppen, 18 Migrationen.
- Smoke 200, Admin-Prüfung Exit 0.
- Voller Restore ist ungetestet.

## Decisions Made
- Auch die Pivot-Fremdschlüssel sind `restrictOnDelete` (Plan ließ es offen; Research P1: kein hartes Löschen).

## Deviations from Plan
- Keine. Keine bestehenden Tests mussten nachgezogen werden.
- Requirements nicht als erledigt markiert: dieser Plan liefert nur das Schema.

## Self-Check: PASSED
