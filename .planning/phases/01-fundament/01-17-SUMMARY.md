---
phase: 01-fundament
plan: 17
subsystem: admin-ui
tags: [filament, users, resource, i18n, self-protection]
requires: [01-14, 01-15, 01-16]
provides:
  - "Filament-Benutzer-Resource (Liste, Anlegen, Bearbeiten), nur Admin, ohne Löschen"
  - "Benutzerliste mit Spalten, Filtern Rolle/Status, Deaktivieren/Aktivieren"
affects: []
tech-stack:
  added: []
  patterns: ["Resource ruft nur Actions (CreateUser/UpdateUser/SetUserActive)", "ValidationException-Schlüssel auf data.* umgeschrieben"]
key-files:
  created:
    - app/Filament/Resources/Users/UserResource.php
    - app/Filament/Resources/Users/Schemas/UserForm.php
    - app/Filament/Resources/Users/Pages/ListUsers.php
    - app/Filament/Resources/Users/Pages/CreateUser.php
    - app/Filament/Resources/Users/Pages/EditUser.php
    - app/Filament/Resources/Users/Tables/UsersTable.php
    - tests/Feature/UserResourceTest.php
    - tests/Feature/UsersTableColumnsTest.php
    - tests/Feature/UsersTableActionsTest.php
key-decisions:
  - "CheckboxList roles bekommt explizit ->in(alle Rollen), da Filament sonst die gesperrte Admin-Option auf dem eigenen Datensatz als ungültig ablehnt; Selbstschutz erzwingt die Action"
  - "Passwort-Bestätigung wird nicht dehydriert; Seiten ergänzen password_confirmation für die Action (confirmed-Regel)"
requirements-completed: [AUTH-03, AUTH-04, I18N-02]
duration: 25min
completed: 2026-12-07
---

# Phase 1 Plan 17: Benutzer-Resource Summary

Admin-only Filament-Verwaltung für Benutzer (Rollen, Häuser, Sprache, 2FA-Status) die ausschliesslich über die Actions aus Plan 01-16 schreibt, mit UI- und Server-Selbstschutz und ohne Löschaktion.

## Tasks
1. T13c: Test (rot) 99018c8, Resource/Formular/Seiten 805b3c4 (15 Tests).
2. T13d: Test (rot) 3e16f04, Spalten f9e3b7b.
3. T13e: Test (rot) 6c307cf, Filter/Zeilenaktionen cc359d0.

Volle Suite: 261 Tests grün.

## Deviations from Plan

- Gwen ist deaktiviert (CLAUDE.md): T13d/T13e wurden vom Claude-Executor direkt nach Vorlage umgesetzt, Test-zuerst-Ablauf eingehalten.
- [Rule 1 - Bug] `CheckboxList` lehnte die gesperrte Admin-Option auf dem eigenen Datensatz via In-Regel ab; `->in()` mit allen Rollen gesetzt.
- Test "Häuser mit Suffix" prüft die Select-Optionen per `assertFormFieldExists`, da preload-Optionen nicht im HTML stehen. `RoleSeeder` im Test-`beforeEach`.
- Blätter T13d/T13e blieben unverändert (generierte Pfade stimmen, Resource wurde manuell nach Häuser-Muster angelegt statt per make:filament-resource).

## Known Stubs
None.

## Self-Check: PASSED
