---
phase: 03-stammdaten-inventar
plan: 13
subsystem: abnahme
tags: [abnahme, steuersaetze, d-24, live]
requires: [03-12]
provides: [PhaseThreeAcceptanceTest, TaxRateValueRules::isUsed]
key-files:
  created:
    - tests/Feature/MasterData/PhaseThreeAcceptanceTest.php
    - .planning/phases/03-stammdaten-inventar/03-TOKEN-REPORT.md
  modified:
    - .planning/ops/03-admin-check.php
    - app/Actions/MasterData/{TaxRateValueRules,SetTaxRateValue,DeleteTaxRateValue}.php
    - app/Filament/Resources/TaxRates/RelationManagers/ValuesRelationManager.php
    - app/Mcp/Tools/MasterData/{SetTaxRateValue,DeleteTaxRateValue}.php
    - lang/{de,en}/pms.php
    - tests/Feature/MasterData/TaxRatesTest.php
    - CLAUDE.md
requirements-completed: [INV-01, INV-02, INV-03, INV-04, INV-05, MD-01, MD-02, MD-03, MD-04, NUM-01]
decisions:
  - "D-24: Steuerwerte auch mit vergangenem gültig-ab änderbar und löschbar; nur der letzte verbleibende Wert bleibt; Sperre ab Verwendung kommt in Phase 10 über TaxRateValueRules::isUsed"
completed: 2026-12-10
---

# Phase 3 Plan 13: Gesamtprüfung und Abnahme Summary

Phase 3 ist abgenommen: Alex hat am 10.12.2026 mit "Approved" bestätigt (ebenso D-24 und den CLAUDE.md-Abschnitt "Haus-Muster").

## Task 1 (08.12.)
Abnahmetest je Startrolle und Sprache, Admin-Prüfung prüft auch Anlegen/Bearbeiten, Token-Bericht. Dumps vor der Abnahme nach Runbook B (`pms`, `pms_house_1`, `pms_house_2`, `*-pre-03-abnahme-20261208-202657.sql`).

## Task 2: Abnahme durch Alex
Approved. Daraus entstand D-24 (Steuerwerte korrigierbar), noch in diesem Plan umgesetzt.

## D-24 umgesetzt
- `SetTaxRateValue` ersetzt den Wert eines Datums auch in der Vergangenheit; `DeleteTaxRateValue` löscht auch vergangene Werte. Gilt für Oberfläche, REST (`PUT/DELETE tax-rates/{id}/values`) und MCP (Tools gleich, Beschreibungen angepasst).
- Der letzte verbleibende Wert eines Satzes bleibt unlöschbar (`delete_last`).
- Einziger Haken für später: `TaxRateValueRules::isUsed(TaxRateValue)` gibt `false` zurück. **Phase 10 muss dort die Prüfung gegen Rechnungen ergänzen**; Set (`used`) und Delete (`delete_used`) sowie das Ausblenden des Lösch-Buttons hängen schon daran.
- Texte DE/EN angepasst (Fehler und Lösch-Dialog).
- Alte Tests auf die Sperre umgeschrieben, neu: REST/MCP mit vergangenen Werten, Haken-Test, Panel-Test.

## Prüfung
Volle Suite 901 grün (als www-data, inkl. Concurrency), Smoke 200, `03-admin-check.php` Exit 0. Keine Migration, keine Datenänderung durch D-24, daher keine neuen Dumps. Voller Restore ungetestet. Oberfläche für D-24 nicht im Browser angesehen.

## Offen
- D-08 (lückenlose Nummern) mit Steuerberater bestätigen.
- Phase 10: Sperre ab Verwendung in `TaxRateValueRules::isUsed`.

## Deviations from Plan
- D-24 nachträglich im Plan umgesetzt (Entscheidung Alex 10.12.), nicht im ursprünglichen Plan.

## Commits
- 2d86202 T03-13: Abnahmetest, Admin-Prüfung auch Anlegen/Bearbeiten, Token-Bericht
- d4776d4 T03-13: Tests Steuerwerte korrigierbar (D-24, rot)
- 1854b57 T03-13: Steuerwerte korrigierbar (D-24)

## Self-Check: PASSED
