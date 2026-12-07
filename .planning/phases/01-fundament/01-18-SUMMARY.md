---
phase: 01-fundament
plan: 18
subsystem: abnahme
tags: [acceptance, deployment, checkpoint]
requires: [01-09, 01-11, 01-12, 01-14, 01-15, 01-17, 01-19, 01-20]
provides:
  - "PhaseOneAcceptanceTest (UI-SPEC-Checks 2, 4, 7, 9, 10, D-R14, XSS)"
  - "Visuelle Abnahme der Phase 1 durch Alex"
key-files:
  created:
    - tests/Feature/PhaseOneAcceptanceTest.php
requirements-completed: [TEST-01, I18N-01, AUTH-01, HOUSE-05]
completed: 2026-12-07
---

# Phase 1 Plan 18: Abnahme Summary

## Tasks
1. T99: Abnahmetest und Deployment-Prüfung, Commit 5148082. Volle Suite: 279 Tests grün.
2. Visuelle Abnahme (Checkpoint): Alex hat am 2026-12-07 freigegeben ("Sichtprüfung ist ok").

## Stand Produktion (bei der Verifikation am 2026-12-07 geprüft)
- Alle zentralen Migrationen `Ran`, `/admin/login` antwortet 200, `public/storage` verlinkt.
- `schedule:run` in der Crontab von www-data; `audit:prune` täglich 03:15.
- Keine `pms_test_house_*`-Datenbank vorhanden; keine ungepushten Commits.

## Offen
- Lighthouse-Werte (optional): nicht gemeldet.
- `audit:prune`: Stichtag sollte auf dem Kalenderjahresende beruhen (§147 AO); Archiv/Legal Hold unentschieden (zurückgestellt).
