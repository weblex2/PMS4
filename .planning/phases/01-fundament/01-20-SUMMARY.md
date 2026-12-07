---
phase: 01-fundament
plan: 20
subsystem: auth-i18n
tags: [filament, mfa, translations, i18n]
requires: [01-14, 01-19]
provides:
  - 2FA-Texte de/en laut UI-SPEC S2/S8 als Filament-Overrides
affects: [lang/vendor/filament-panels, UI-SPEC]
key-files:
  created:
    - lang/vendor/filament-panels/{de,en}/auth/multi-factor/app/actions/set-up.php
    - lang/vendor/filament-panels/{de,en}/auth/multi-factor/app/actions/disable.php
    - lang/vendor/filament-panels/{de,en}/auth/multi-factor/app/actions/regenerate-recovery-codes.php
    - lang/vendor/filament-panels/{de,en}/auth/multi-factor/app/provider.php
    - lang/vendor/filament-panels/{de,en}/auth/multi-factor/recovery-codes-modal-content.php
    - tests/Feature/MfaTranslationsTest.php
  modified:
    - lang/vendor/filament-panels/{de,en}/auth/pages/login.php
    - tests/Feature/MfaTest.php
    - .planning/phases/01-fundament/01-UI-SPEC.md
decisions:
  - "Kopplung Override <-> pms.profile.two_factor.* per Test (Literale in Sprachdateien)"
metrics:
  completed: 2026-12-07
  tasks: 1
requirements-completed: [AUTH-04, I18N-01]
---

# Phase 1 Plan 20: 2FA-Texte de/en Summary

2FA-Challenge-, Einrichten-, Recovery- und Ausschalten-Texte als Filament-Overrides (de/en), per `MfaTranslationsTest` an `pms.profile.two_factor.*` bzw. UI-SPEC-Werte gekoppelt.

Commits: `7fc6f11` (Test rot), `e549641` (Umsetzung). Suite: 266 grün.

## Deviations from Plan

- **[Rule 3]** `regenerate-recovery-codes.php` (de/en) zusätzlich angelegt: einzige Filament-Quelle für die Überschrift „Wiederherstellungscodes“.
- **[Rule 3]** `auth/pages/login.php` (de/en) um `multi_factor.heading/subheading/form.actions.authenticate.label` erweitert; dort liegen Challenge-Überschrift, Hilfetext und Button.
- **[Rule 1]** `MfaTest` erwartete Filament-Default „Deaktiviert“; auf „Ausgeschaltet“ (UI-SPEC) angepasst.
- UI-SPEC-Tabelle: MFA-Keys korrigiert (Hilfetext = `login.multi_factor.subheading`, Feldlabel = `login_form.code.label`).
- Kartenbeschreibung via `provider.management_schema.actions.below_content` überschrieben, Status-Badge via `messages.enabled/disabled`.
- Kein Filament-Key für „2FA eingeschaltet lassen“ (disable.cancel) – Filament-Default bleibt, wird nur aus `pms.php` bedient.

## Known Stubs

Keine.

## Self-Check: PASSED
