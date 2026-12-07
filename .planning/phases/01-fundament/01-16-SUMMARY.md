---
phase: 01-fundament
plan: 16
subsystem: auth
tags: [users, actions, roles, audit, i18n]
requires: [01-02, 01-08, 01-13]
provides:
  - "Actions CreateUser, UpdateUser, SetUserActive, UserRules (Rollen, Häuser, Selbstschutz, Audit)"
  - "Übersetzungsgruppe pms.user.* in de/en"
affects: [01-17]
tech-stack:
  added: []
  patterns: ["Transaktion um Anlage + Rollen-/Haus-Sync", "Audit roles_synced/houses_synced mit sortierten Werten"]
key-files:
  created:
    - app/Actions/Users/CreateUser.php
    - app/Actions/Users/UpdateUser.php
    - app/Actions/Users/SetUserActive.php
    - app/Actions/Users/UserRules.php
    - tests/Feature/UserActionsTest.php
    - tests/Feature/I18nUserKeysTest.php
    - tests/Feature/I18nUserFormKeysTest.php
  modified:
    - lang/de/pms.php
    - lang/en/pms.php
key-decisions:
  - "Leere Rollenliste meldet validation.custom.roles.min über explizite Message für roles.required (required greift vor min)"
  - "Fehlendes houses-Feld beim Update lässt Hauszuordnung unverändert"
requirements-completed: [AUTH-03]
duration: 20min
completed: 2026-12-07
---

# Phase 1 Plan 16: Benutzer-Actions Summary

Benutzer-Fachlogik als Actions mit Passwort min. 8, Selbstschutz (kein Selbst-Deaktivieren, keine Selbst-Entziehung der Admin-Rolle), transaktionalem Rollen-/Haus-Sync und zentralem Audit; Texte `pms.user.*` de/en.

## Tasks
1. T13: Test (rot) a270463, Implementierung 7748c74 (18 Tests).
2. T13a: Test (rot) 342e3c8, Texte b6815f1.
3. T13b: Test (rot) f61f789, Texte 4d28f53.

Volle Suite: 236 Tests grün. Lang-Diff: 0 gelöschte Zeilen, je ein `'user' =>`-Block.

## Deviations from Plan

- Gwen ist deaktiviert (CLAUDE.md): T13a/T13b setzte der Executor direkt selbst um, Test-zuerst-Ablauf beibehalten (Commit-Message mit Hinweis).
- Der erste T13a-Test-Commit enthielt versehentlich den Beispiel-Codeblock; vor Weiterarbeit per amend korrigiert (nicht gepusht).

## Known Stubs
Keine.

## Self-Check: PASSED
