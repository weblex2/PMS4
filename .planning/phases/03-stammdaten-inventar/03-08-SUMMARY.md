---
phase: 03-stammdaten-inventar
plan: 08
subsystem: stammdaten
tags: [steuersaetze, gaestekategorien, filament, rest, mcp, live]
requires: [03-07]
provides: [TaxRate::rateOn, HouseDate::today, GuestCategory::localizedName]
key-files:
  created:
    - app/Models/House/{TaxRate,TaxRateValue,GuestCategory}.php
    - app/Actions/MasterData/ (Tax-Rate- und Guest-Category-Actions)
    - app/Support/MasterData/HouseDate.php
    - app/Filament/Resources/{TaxRates,GuestCategories}/
requirements-completed: [MD-01, MD-03]
completed: 2026-12-08
---

# Phase 3 Plan 08: Steuersätze und Gästekategorien Summary

Beides ist unter `/admin/tax-rates` und `/admin/guest-categories`, per REST und MCP pflegbar, live.

## Verhalten
- `TaxRate::rateOn($date)` liefert den Dezimalstring oder null.
- Nachträge mit vergangenem Datum sind erlaubt (D-23); ein geltender Wert ist weder ersetzbar noch löschbar. Derselbe Satz erneut ändert nichts.
- Folge: ein vertippter Nachtrag in der Vergangenheit lässt sich nicht korrigieren, nur durch einen weiteren Wert mit anderem Datum überlagern.
- `PATCH tax-rates/{id}` weist `valid_from`/`rate` ab (Werte nur über `.../values`).
- Werte pflegt man im Panel auf der Bearbeiten-Seite; ohne Änderungsrecht zeigt die Liste nur den aktuellen Satz.

## Prüfung
Volle Suite 833 grün (als www-data), Smoke 200, `03-admin-check.php` Exit 0. Keine Migration (Tabellen und Startwerte vorhanden), kein Dump. Oberfläche nicht im Browser angesehen, REST/MCP nicht mit echtem Token live aufgerufen. Gleichzeitige Werteänderungen (Zeilensperre) nicht per Test geprüft.

## Deviations from Plan
- Zusätzlich `HouseDate` und `TaxRateValueRules` (gemeinsame Regeln).
- [Rule 3] `HouseUserToolsTest` um die neuen Tools ergänzt; Pint-Importreihenfolge korrigiert.

## Commits
Vier Commits mit Präfix `T03-08:` (je Task Test rot, dann Umsetzung).

## Self-Check: PASSED
