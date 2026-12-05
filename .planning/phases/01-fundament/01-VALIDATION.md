---
phase: 1
slug: fundament
status: draft
nyquist_compliant: false
wave_0_complete: false
created: 2026-12-05
---

# Phase 1 — Validation Strategy

> Per-phase validation contract for feedback sampling during execution.

---

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Pest 5.3.7 + pest-plugin-laravel 5.0.1 (MariaDB `pms_test`, nie SQLite) |
| **Config file** | `phpunit.xml` (`PMS_HOUSE_DB_PREFIX=pms_test_house_`, `PMS_AUTO_PROVISION=false`, CACHE/SESSION array, QUEUE sync) |
| **Quick run command** | `ssh root@192.168.178.134 'cd /var/www/pms && rtk test php artisan test --filter=<Name>'` |
| **Full suite command** | `ssh root@192.168.178.134 'cd /var/www/pms && rtk test php artisan test'` |
| **Estimated runtime** | ~5–30 seconds (steigt mit Haus-DB-Tests) |

---

## Sampling Rate

- **After every task commit:** Quick run des Task-Tests, danach volle Suite
- **After every plan wave:** Volle Suite + `SHOW DATABASES LIKE 'pms_test_house_%'` leer + `SHOW DATABASES LIKE 'pms_house_%'` unverändert
- **Before `/gsd:verify-work`:** Full suite must be green, kein `config:cache` aktiv
- **Max feedback latency:** 60 seconds

---

## Per-Task Verification Map

Wird vom Planner pro Plan-Task konkretisiert. Grundlage (Requirement → Test):

| Requirement | Behavior | Test Type | Automated Command | File Exists | Status |
|-------------|----------|-----------|-------------------|-------------|--------|
| TEST-01 | Tests nur gegen `pms_test`/`pms_test_house_*`, Helper räumt auf, Guard bei Fremdpräfix | feature | `--filter=TestDatabaseGuard` | ❌ W0 | ⬜ pending |
| AUTH-01 | Login deutsch, aktiv → Panel, inaktiv → kein Zugang, Gast → Redirect | feature | `--filter=FilamentLogin` | ❌ | ⬜ pending |
| AUTH-02 | 4 Rollen vorhanden | feature | `--filter=RoleSeeder` | ✅ | ✅ green |
| AUTH-03 | Admin verwaltet User mit Rollen + Häusern; Nicht-Admin 403 | Livewire | `--filter=UserResource` | ❌ | ⬜ pending |
| AUTH-04 | MFA optional, Default aus, Login ohne MFA | feature | `--filter=Mfa` | ❌ | ⬜ pending |
| HOUSE-01 | House Model/Factory | feature | `--filter=House` | ✅ | ✅ green |
| HOUSE-02 | Pivot `house_user`, `hasHouse()` | feature | `--filter=HouseUser` | ❌ | ⬜ pending |
| HOUSE-03 | `HouseDatabase::connect/current`, zentrale Verbindung unberührt | feature | `--filter=HouseDatabaseConnect` | ❌ | ⬜ pending |
| HOUSE-04 | create (via `house_admin`-Verbindung) + Haus-Migrationen, Observer bei `auto_provision` | feature | `--filter=HouseDatabaseCreate`, `HouseMigrate`, `HouseObserver` | ❌ | ⬜ pending |
| HOUSE-05 | `SetCurrentHouse` (persistent), Umschalter nur eigene Häuser, User ohne Haus erlaubt | feature | `--filter=SetCurrentHouse`, `HouseSwitcher` | ❌ | ⬜ pending |
| HOUSE-06 | Admin legt Haus an → DB existiert | Livewire | `--filter=HouseResource` | ❌ | ⬜ pending |
| AUDIT-01 | Audit (Haus-DB + zentral, D-R3) mit user_id/user_name/Diff; Update/Delete eines Audits wirft | feature | `--filter=Auditable` | ❌ | ⬜ pending |
| AUDIT-02 | `audit:prune` löscht > 10 Jahre in allen Häusern + zentral, Schedule gelistet | feature | `--filter=AuditPrune` | ❌ | ⬜ pending |

*Status: ⬜ pending · ✅ green · ❌ red · ⚠️ flaky*

---

## Wave 0 Requirements

- [ ] `tests/Pest.php` — `dropTestHouseDatabases()` setzt vorher `house`-Verbindung zurück (`database=null`, `DB::purge('house')`)
- [ ] `tests/Feature/TestDatabaseGuardTest.php` — aktive Default-DB = `pms_test`, Präfix-Guard
- [ ] `config/pms.php` + `phpunit.xml` — `auto_provision` (D-R1)
- [ ] T04-Blatt auf `DB::connectUsing('house_admin', …)` umstellen (D-R5)
- [ ] Blätter T06–T08, T11–T16 schreiben, jeweils mit `Ausführung: gwen|claude`

---

## Manual-Only Verifications

| Behavior | Requirement | Why Manual | Test Instructions |
|----------|-------------|------------|-------------------|
| Deutsche Login-Optik + eigenes Theme (Kontrast WCAG AA) | AUTH-01 | Optik/Kontrast | `/admin/login` im Browser, Kontrast prüfen |
| Hausumschalter sichtbar im Menü | HOUSE-05 | Platzierung im Layout | Als User mit 2 Häusern einloggen, umschalten |

---

## Validation Sign-Off

- [ ] All tasks have `<automated>` verify or Wave 0 dependencies
- [ ] Sampling continuity: no 3 consecutive tasks without automated verify
- [ ] Wave 0 covers all MISSING references
- [ ] No watch-mode flags
- [ ] Feedback latency < 60s
- [ ] `nyquist_compliant: true` set in frontmatter

**Approval:** pending
