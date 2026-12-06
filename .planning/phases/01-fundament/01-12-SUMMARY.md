---
phase: 01-fundament
plan: 12
subsystem: audit
tags: [audit, retention, scheduler, cron, gobd]
requires: [01-05, 01-08]
provides:
  - "audit:prune (10-Jahres-Aufbewahrung zentral + je Haus)"
  - "Scheduler-Eintrag täglich 03:15, cron in CT 105"
affects: [audit]
key-files:
  created:
    - app/Console/Commands/AuditPrune.php
    - tests/Feature/AuditPruneTest.php
    - tests/Feature/AuditPruneScheduleTest.php
  modified:
    - routes/console.php
decisions:
  - "Gwen deaktiviert: Claude setzt T16/T16a direkt um, Test-zuerst eingehalten"
metrics:
  completed: 2026-12-06
  tasks: 2
---

# Phase 1 Plan 12: Audit-Aufbewahrung Summary

`audit:prune` löscht Audit-Einträge älter als 10 Jahre zentral und in allen Haus-DBs; täglich 03:15 im Scheduler, cron von www-data ruft `schedule:run` jede Minute.

## Commits
- T16 test (rot) und T16 Command
- T16a test (rot) und T16a Scheduler

## Sicherheitsreview AuditPrune.php (Zeile für Zeile)
Einzige Schreibzugriffe: `DB::table('audits')->where('created_at', '<', now()->subYears(10))->delete()` und dasselbe über `DB::connection('house')`. Kein truncate, kein DROP, kein `Audit::`-Modell, keine DB-Anlage oder -Löschung. Fehlende Haus-DB wird gemeldet, Exit 1, übrige Häuser werden bereinigt.

## Container-Cron (Wiederherstellung nach Neuaufbau)
In CT 105 war `cron` nicht installiert. Deviation (Rule 3): `apt-get install cron`, `systemctl enable --now cron`, dann:
`(crontab -l -u www-data 2>/dev/null; echo '* * * * * cd /var/www/pms && php artisan schedule:run >> /dev/null 2>&1') | crontab -u www-data -`
`schedule:list` zeigt `15 3 * * * php artisan audit:prune`.

## Deviations
Rule 3: cron-Paket im Container nachinstalliert (Debian-Standardpaket). Sonst wie geplant.

## Verifikation
Volle Suite: 143 passed.

## Self-Check: PASSED
