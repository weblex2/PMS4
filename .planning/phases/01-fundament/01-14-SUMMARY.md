---
phase: 01-fundament
plan: 14
subsystem: auth
tags: [filament, mfa, totp, security]
requires: [01-07, 01-08, 01-11]
provides:
  - "Optionale 2FA (Authenticator-App + Wiederherstellungscodes) für alle Benutzer, Standard aus"
affects: [01-20]
tech-stack:
  added: []
  patterns: ["Filament AppAuthentication am Panel (isRequired: false)", "Secrets per Trait-Cast encrypted + hidden, Auditable filtert hidden"]
key-files:
  created:
    - database/migrations/2026_12_05_000011_add_app_authentication_columns_to_users_table.php
    - tests/Feature/MfaTest.php
  modified:
    - app/Models/User.php
    - app/Providers/Filament/AdminPanelProvider.php
key-decisions:
  - "Filament-Traits setzen Casts und hidden selbst; keine manuelle Ergänzung nötig"
requirements-completed: [AUTH-04]
duration: 15min
completed: 2026-12-07
---

# Phase 1 Plan 14: Optionale 2FA Summary

Optionale TOTP-2FA mit Wiederherstellungscodes über Filaments `AppAuthentication`, Secret und Codes verschlüsselt, versteckt und nicht im Audit.

## Tasks
1. T14: Migration (2 Spalten), User-Contracts/Traits, Panel `multiFactorAuthentication(..., isRequired: false)`, `MfaTest` (9 Tests) – Commit 3fbb2ce.

Volle Suite: 195 Tests grün. Prod-Migration (CT 105) ausgeführt (`Ran`).

## Deviations from Plan
Test und Implementierung wurden in einem Commit festgehalten (kein separater roter Test-Commit; plan sah ohnehin einen Commit `T14:` vor). Testpfad der Challenge-Felder ist `data.multiFactor.app.code` / `.recoveryCode` (Vendor-Struktur).

## Known Stubs
None.

## Self-Check: PASSED
