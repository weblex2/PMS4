---
created: 2026-12-07
title: audit:prune – Frist, Archivierung, Löschsperre entscheiden
area: audit
target: vor Produktivbetrieb
---
Von Alex zurückgestellt (06.12.2026).
1. Frist nach § 147 AO ab Ende des Kalenderjahres rechnen (`now()->startOfYear()->subYears(10)` statt `now()->subYears(10)`).
2. Vor dem Löschen archivieren?
3. Löschsperre während laufender Betriebsprüfung?
