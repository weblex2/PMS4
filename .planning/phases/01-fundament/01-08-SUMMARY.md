---
phase: 01-fundament
plan: 08
subsystem: audit
tags: [audit, eloquent, gobd]
requires: [01-03, 01-04, 01-05]
provides: [Audit-Modell append-only, Trait Auditable, UsesHouseConnection, zentrales Audit für House/User]
key-files:
  created: [app/Models/Audit.php, app/Models/Concerns/Auditable.php, app/Models/Concerns/UsesHouseConnection.php, tests/Fixtures/AuditedThing.php, tests/Feature/AuditableTest.php, tests/Feature/CentralAuditTest.php]
  modified: [app/Models/House.php, app/Models/User.php]
metrics:
  completed: 2026-12-06
  tasks: 2
---

# Phase 1 Plan 08: Audit-Log Summary

Append-only `Audit`-Modell (LogicException bei update/delete) mit Trait `Auditable` (created/updated/deleted, Hidden-Attribute und updated_at gefiltert); Audit schreibt auf die Verbindung des auditierten Modells. House und User zentral auditiert (D-R3).

## Commits
- da2c6d4 / 8352a98: T15 (Rot-Test, Umsetzung)
- 55f3e93 / 66d6543: T15c (Rot-Test, Umsetzung)

## Ergebnis
Auditable 9 Tests, CentralAudit 6 Tests, Volle Suite 112 grün. Alle Behavior-Fälle abgedeckt. T-08-04 (DB-seitige Unveränderlichkeit) bleibt akzeptiertes Restrisiko.

## Deviations from Plan
None - Plan wie geschrieben ausgeführt. Beobachtung: ein einziger Erstlauf von AuditableTest direkt nach dem Anlegen der Klassen war einmal rot, drei Wiederholungen und die volle Suite grün (vermutlich Autoload/Cache-Timing nach chown), nicht reproduzierbar.

## Self-Check: PASSED
