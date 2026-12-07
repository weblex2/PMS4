---
phase: 01-fundament
plan: 13
subsystem: haus-verwaltung
tags: [actions, validation, i18n]
requires: [01-05, 01-08, 01-10]
provides: [CreateHouse, UpdateHouse, SetHouseActive, HouseRules, HouseProvisioningFailed, pms.house/country/currency Übersetzungen]
affects: [01-15]
key-files:
  created:
    - app/Actions/Houses/CreateHouse.php
    - app/Actions/Houses/UpdateHouse.php
    - app/Actions/Houses/SetHouseActive.php
    - app/Actions/Houses/HouseRules.php
    - app/Exceptions/HouseProvisioningFailed.php
    - tests/Feature/HouseActionsTest.php
    - tests/Feature/I18nHouseKeysTest.php
    - tests/Feature/I18nHouseFormKeysTest.php
  modified:
    - lang/de/pms.php
    - lang/en/pms.php
requirements: [HOUSE-01, HOUSE-04, HOUSE-06]
completed: 2026-12-07
---

# Phase 1 Plan 13: Haus-Actions und Übersetzungen Summary

Haus anlegen/bearbeiten/(de)aktivieren als Actions mit zentraler Validierung (HouseRules), sicherem Fehlerpfad bei fehlgeschlagener DB-Anlage (Haus inaktiv, HouseProvisioningFailed) sowie die vollständigen Häuser-Texte (house, country, currency) in de/en.

## Tasks
- T12: Test `902e3bd`, Impl `c788088`
- T12a/T12b: gemeinsamer Test-Commit (rot) `130dda7`; T12a Impl (Teil A) und T12b Impl (Teil B, country, currency) `5fa438d`

## Deviations from Plan
- Gwen ist laut Projektregel deaktiviert: T12a/T12b direkt vom Executor umgesetzt (Sprachdateien per Skript angehängt). Die Tests beider Blätter wurden in einem Commit zusammengefasst.
- Harter Sprachdatei-Gate erfüllt: 0 gelöschte Zeilen in `lang/`.
- Das Akzeptanzkriterium `grep -c "'house' =>"` = 1 trifft literal nicht zu (2 Treffer), da ein bereits vorhandener Skalarschlüssel `'house' => 'Haus'` existiert; die Gruppe `house` ist nur einmal vorhanden.

## Verification
Volle Suite im Container: 186 Tests grün.

## Self-Check: PASSED
