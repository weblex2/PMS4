---
phase: 01-fundament
plan: 06
subsystem: testing-i18n
tags: [factory, i18n, enum]
requires: [01-04]
provides: [UserFactory::inactive/withRole/admin, lang/de|en/pms.php, I18nParityTest, Role::label() übersetzt]
affects: [01-07, 01-16]
key-files:
  created:
    - lang/de/pms.php
    - lang/en/pms.php
    - tests/Feature/UserFactoryStatesTest.php
    - tests/Feature/I18nNavKeysTest.php
    - tests/Feature/I18nParityTest.php
    - tests/Feature/RoleLabelTest.php
  modified:
    - database/factories/UserFactory.php
    - app/Enums/Role.php
requirements: [AUTH-01, AUTH-02, I18N-01]
completed: 2026-12-06
---

# Phase 1 Plan 06: Factory-States, Übersetzungen, Role-Label Summary

UserFactory mit Defaults/States, erste Sprachdateien DE/EN mit Parity-Test und `Role::label()` aus `pms.roles.*`.

## Tasks (alle Gwen, jeweils GREEN im 1. Versuch)
- T10a: test 0ad2cdb, impl bbfefce
- T10d: test fbb2548, impl fe6bad2 (nur neue Dateien, 0 gelöschte Zeilen in lang/)
- T09a: test 711e633, impl 2aac670

## Ergebnis
Volle Suite 84 Tests grün (353 Assertions).

## Deviations from Plan
None - plan executed exactly as written. Hinweis: Import-Reihenfolge in UserFactory nicht alphabetisch (kosmetisch).

## Self-Check: PASSED
