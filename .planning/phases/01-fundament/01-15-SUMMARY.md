---
phase: 01-fundament
plan: 15
subsystem: ui
tags: [filament, resource, houses, i18n]
requires: [01-13]
provides:
  - "Filament-Häuser-Verwaltung (Liste, Anlegen, Bearbeiten, Aktivieren/Deaktivieren), nur Admin, ohne Löschen"
affects: [01-16, 01-20]
tech-stack:
  added: []
  patterns: ["Filament-Seiten rufen nur Actions (CreateHouse/UpdateHouse/SetHouseActive)", "ValidationException aus Actions mit data.-Präfix als Formfehler"]
key-files:
  created:
    - app/Filament/Resources/Houses/HouseResource.php
    - app/Filament/Resources/Houses/Schemas/HouseForm.php
    - app/Filament/Resources/Houses/Tables/HousesTable.php
    - app/Filament/Resources/Houses/Pages/ListHouses.php
    - app/Filament/Resources/Houses/Pages/CreateHouse.php
    - app/Filament/Resources/Houses/Pages/EditHouse.php
    - tests/Feature/HouseResourceTest.php
    - tests/Feature/HousesTableTest.php
key-decisions:
  - "Bei fehlgeschlagener Provisionierung unterdrückt die Create-Seite die Erfolgsmeldung und leitet über getRedirectUrl() auf die Edit-Seite"
requirements-completed: [HOUSE-01, HOUSE-06, I18N-01]
duration: 25min
completed: 2026-12-07
---

# Phase 1 Plan 15: Häuser-Resource Summary

Admin-only Filament-Resource für Häuser mit fünf Formularabschnitten, Logo-Upload (PNG/JPG/WebP, max 2 MB), Aktionen statt Löschen und Tabelle nach S6; alle Texte aus `pms.house.*`.

## Tasks
1. T12c: Resource, Form, Seiten – Commits Test (rot) und 4e8c20a (12 Tests).
2. T12d: HousesTable – Test-Commit (rot, 7 Tests) und 0677f96.

Volle Suite: 214 Tests grün. `npm run build` und `view:clear` ausgeführt.

## Deviations from Plan

**1. [Rule 3 - Blocker] Provisionierungsfehler-Test ohne Mock**
- `HouseDatabase` ist `final` und nicht mockbar; der Test lässt die Bereitstellung stattdessen über ungültigen `pms.house_db_prefix` ('Bad-') scheitern (Präfix danach zurückgesetzt, da der Cleanup-Helper ihn prüft).

**2. [Rule 2] Clientseitige vat_id-Regel**
- `regex` mit `validationMessages` aus `validation.custom.vat_id.regex` im Formular ergänzt, damit der Fehler bei leerem Namen gemeinsam erscheint; Uppercase per `dehydrateStateUsing`.

**3. T12d von Claude umgesetzt**
- Gwen ist deaktiviert (Projektentscheidung 06.12.); Vorlage 1:1 übernommen, Test-zuerst eingehalten.

## Known Stubs
None.

## Self-Check: PASSED
