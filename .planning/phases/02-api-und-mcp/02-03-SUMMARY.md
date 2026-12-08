---
phase: 02-api-und-mcp
plan: 03
subsystem: auth
tags: [sanctum, tokens, filament, audit]
requires:
  - phase: 02-02
    provides: Sanctum, Token-Tabelle, HasApiTokens
provides:
  - CreateToken, RevokeToken (Prüfung und Audit)
  - Seite /admin/api-tokens (eigene Tokens; ?user=ID nur Admins)
affects: [02-04, 02-07, 02-09]
key-files:
  created:
    - app/Actions/Tokens/CreateToken.php
    - app/Actions/Tokens/RevokeToken.php
    - app/Filament/Pages/ApiTokens.php
    - resources/views/filament/pages/api-tokens.blade.php
    - tests/Feature/Tokens/TokenActionsTest.php
    - tests/Feature/Tokens/ApiTokensPageTest.php
  modified:
    - app/Filament/Pages/Auth/EditProfile.php
    - app/Filament/Resources/Users/Tables/UsersTable.php
    - lang/de/pms.php
    - lang/en/pms.php
key-decisions:
  - "Token-Klartext nur in privater Livewire-Eigenschaft: ein Render, nicht in Snapshot oder Session"
requirements-completed: []
completed: 2026-12-08
---

# Phase 02 Plan 03: Token-Verwaltung

**Benutzer verwalten eigene API-Tokens im Profil, Admins die aller Benutzer; Erstellen und Widerruf stehen im Audit.**

## Commits

| Task | Commit | Inhalt |
|------|--------|--------|
| 1 Test | 443f8d0 | Token-Actions (rot: 10 Fehler) |
| 1 | 2801d61 | CreateToken, RevokeToken |
| 2 Test | 7f8dc49 | Token-Seite (rot: 7 Fehler) |
| 2 | 06d4f38 | Seite, View, Links, Texte |

## Prüfungen

- Volle Suite 527 grün, Smoke 200, Admin-Prüfung Exit 0
- `/admin/api-tokens` ohne Anmeldung 302
- `npm run build` als www-data
- Keine Migration, keine Abnahme mit Testdaten auf der Live-DB
- Nicht im Browser angeklickt

## Deviations from Plan

- Erster voller Lauf: 2 rot (generischer Text "Abbrechen"/"Cancel"; `PhaseOneAcceptanceTest` zählt `modalSubmitActionLabel` je `requiresConfirmation`). Angehalten und gemeldet, nach Freigabe durch den Auftraggeber-Agenten behoben: "Token behalten"/"Keep token", Erstellen-Modal über `modalSubmitAction`.
- API-01 nicht als erledigt markiert: "Token-Rechte = Rollen des Benutzers" ist erst mit den Endpunkten prüfbar.

## Known Stubs

Keine.

## Self-Check: PASSED

Neue Dateien und vier Commits vorhanden, Suite grün.
