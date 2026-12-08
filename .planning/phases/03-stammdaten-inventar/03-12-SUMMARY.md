---
phase: 03-stammdaten-inventar
plan: 12
subsystem: numbering
tags: [nummernkreise, filament, rest, mcp]
requires: [03-11]
provides: [SaveNumberSequence, DeleteNumberSequence, ListNumberSequences, SeedHouseNumberSequences, number-sequences REST/MCP]
key-files:
  created:
    - app/Actions/Numbering/{NumberingGate,ListNumberSequences,SaveNumberSequence,DeleteNumberSequence,SeedHouseNumberSequences}.php
    - app/Filament/Resources/NumberSequences/
    - app/Http/Controllers/Api/V1/NumberSequenceController.php
    - app/Http/Resources/V1/NumberSequenceResource.php
    - app/Mcp/Tools/Numbering/
    - tests/Feature/Numbering/NumberSequenceTest.php
  modified: [app/Actions/Houses/ProvisionHouseDatabase.php, app/Models/NumberSequence.php, app/Mcp/Servers/PmsServer.php, routes/api.php, lang/de/pms.php, lang/en/pms.php]
requirements-completed: [NUM-01]
completed: 2026-12-08
---

# Phase 3 Plan 12: Nummernkreise verwalten Summary

Nummernkreise sind für Admins in Oberfläche, REST und MCP pflegbar; neue Häuser erhalten Rechnung, Storno und Reservierung über `ProvisionHouseDatabase`.

## Commits
Präfix `T03-12:`, je Task Test-Commit (rot belegt) und Umsetzungs-Commit.

## Prüfungen
Volle Suite 891 grün, Smoke 200, Admin-Prüfung Exit 0 (inkl. /admin/number-sequences). Keine Migration, keine Datenänderung live (8 Kreise, 0 Zähler), daher keine Dumps.

## Deviations from Plan
- Zusätzlich `NumberingGate` (gemeinsame Admin-Prüfung).
- Bestehende Erwartungen an Admin-Menü und Admin-Tool-Liste um die Nummernkreise ergänzt.

## Hinweis
Die Wechselregel ist wörtlich umgesetzt: Hat ein Haus-Kreis Nummern vergeben, lässt sich ein deaktivierter firmenweiter Kreis desselben Schlüssels nicht wieder aktivieren, auch wenn er früher selbst Nummern vergeben hat.

## Self-Check: PASSED
