---
phase: 03-stammdaten-inventar
plan: 01
subsystem: rechte
tags: [rights, migration, tests]
requires: [Phase 01.1 Rechtesystem]
provides: [masterdata.view, masterdata.manage, units.block, readyHouse/connectedDb/enterTestHouse]
key-files:
  created:
    - database/migrations/2026_12_08_200001_add_masterdata_rights_to_start_roles.php
    - tests/Feature/Rights/StartRoleMasterDataTest.php
  modified:
    - config/pms-permissions.php
    - lang/de/pms.php
    - lang/en/pms.php
    - tests/Pest.php
requirements-completed: []
completed: 2026-12-08
---

# Phase 3 Plan 01: Rechte und Startrollen Summary

Drei neue Rechte (D-18) im Katalog mit DE/EN-Texten; Startrollen per Datenmigration belegt (D-19), live.

## Commits
Je Task Test zuerst (rot), dann Umsetzung; Präfix `T03-01:`.

## Live-Schritt
- Dumps `pms`, `pms_house_1`, `pms_house_2` (`*-pre-03-01-20261208-155231.sql`, Container `/root/backups`, Kopie Pi `/home/pi/backups/pms/`, sha256 gleich), Restore-Probe in Test-DBs mit gleichen Tabellen-/Zeilenzahlen.
- Nur Migration 200001 ausstehend, ausgeführt. Rechte je Rolle per SELECT geprüft.
- Smoke 200, Admin-Prüfung Exit 0, Suite 735 grün.
- Voller Restore nach `pms` ist ungetestet.
- Live existiert zusätzlich die Rolle "Teamleitung": nicht Teil von D-19, unverändert (hat keine Stammdaten-Rechte).

## Deviations from Plan
- [Rule 1] Bestehende Tests mit exakten Rechtelisten nachgezogen (EffectivePermissions, RightsMigration, RoleMatrixPage, RoleResource).
- INV-04 und MD-04 nicht als erledigt markiert: dieser Plan liefert nur die Rechte; Sperren und Artikel folgen (03-07, 03-10).

## Self-Check: PASSED
