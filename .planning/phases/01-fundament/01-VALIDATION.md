---
phase: 1
slug: fundament
status: draft
nyquist_compliant: true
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

### Task → Test (vom Planner befüllt, Revision 1)

Jede auto-Task hat ein `<automated>`-Kommando; Gwen-Tasks committen den Test vorab rot. Wave 0 = Plan 01-01 Task 1 (T00), noch nicht ausgeführt.

| Task | Plan | Wave | Executor | Requirements (Plan) | Automated Command (im Container, `rtk test php artisan test …`) | Status |
|------|------|------|----------|---------------------|------------------|--------|
| T00 | 01-01 | 1 | claude | TEST-01, HOUSE-03, HOUSE-04 | `--filter=TestDatabaseGuard` + volle Suite | ⬜ pending |
| T04 | 01-01 | 1 | claude | TEST-01, HOUSE-03, HOUSE-04 | `--filter=HouseDatabaseCreate` + volle Suite | ⬜ pending |
| T05 | 01-01 | 1 | claude | TEST-01, HOUSE-03, HOUSE-04 | `--filter=HouseDatabaseConnect` + volle Suite | ⬜ pending |
| T03a | 01-02 | 1 | gwen | HOUSE-02 | `--filter=HouseUserTable` + volle Suite | ⬜ pending |
| T03b | 01-02 | 1 | gwen | HOUSE-02 | `--filter=UserHousesRelation` + volle Suite | ⬜ pending |
| T03c | 01-02 | 1 | gwen | HOUSE-02 | `--filter=HouseUsersRelation` + volle Suite | ⬜ pending |
| T15a | 01-03 | 2 | gwen | AUDIT-01 | `--filter=HouseAuditsMigration` + volle Suite | ⬜ pending |
| T15b | 01-03 | 2 | gwen | AUDIT-01 | `--filter=CentralAuditsMigration` + volle Suite | ⬜ pending |
| T10 | 01-04 | 2 | claude | AUTH-01, I18N-02 | `--filter=FilamentLogin` + volle Suite | ⬜ pending |
| T10b | 01-04 | 2 | claude | AUTH-01, I18N-02 | `--filter=PanelTheme` + volle Suite + curl-Check | ⬜ pending |
| T06 | 01-05 | 3 | claude | HOUSE-04 | `--filter=HouseMigrate` + volle Suite | ⬜ pending |
| T07 | 01-05 | 3 | claude | HOUSE-04 | `--filter=ProvisionHouseDatabase`, `--filter=HouseObserver` + volle Suite | ⬜ pending |
| T10a | 01-06 | 3 | gwen | AUTH-01, AUTH-02, I18N-01 | `--filter=UserFactoryStates` + volle Suite | ⬜ pending |
| T10d | 01-06 | 3 | gwen | AUTH-01, AUTH-02, I18N-01 | `--filter=I18nNavKeys`, `--filter=I18nParity` + volle Suite | ⬜ pending |
| T09a | 01-06 | 3 | gwen | AUTH-01, AUTH-02, I18N-01 | `--filter=RoleLabel`, `--filter=RoleSeeder` + volle Suite | ⬜ pending |
| T10e | 01-07 | 4 | gwen | I18N-01, I18N-02 | `--filter=I18nProfileKeys` + volle Suite | ⬜ pending |
| T10f | 01-07 | 4 | claude | I18N-01, I18N-02 | `--filter=LocaleTest` + volle Suite | ⬜ pending |
| T15 | 01-08 | 4 | claude | AUDIT-01 | `--filter=AuditableTest` + volle Suite | ⬜ pending |
| T15c | 01-08 | 4 | claude | AUDIT-01 | `--filter=CentralAudit` + volle Suite | ⬜ pending |
| T08 | 01-09 | 5 | claude | HOUSE-05 | `--filter=AccessibleHouses`, `--filter=SetCurrentHouse` + volle Suite | ⬜ pending |
| T11 | 01-09 | 5 | claude | HOUSE-05 | `--filter=SwitchHouse` + volle Suite | ⬜ pending |
| T11a | 01-10 | 5 | gwen | I18N-01 | `--filter=I18nDashboardKeys` + volle Suite | ⬜ pending |
| T10g | 01-10 | 5 | gwen | I18N-01 | `--filter=I18nErrorKeys` + volle Suite | ⬜ pending |
| T10i | 01-10 | 5 | gwen | I18N-01 | `--filter=I18nValidation`, `--filter=LocaleTest` + volle Suite | ⬜ pending |
| T11b | 01-11 | 6 | claude | HOUSE-05, AUTH-01, I18N-01 | `--filter=HouseSwitcher` + volle Suite | ⬜ pending |
| T11c | 01-11 | 6 | claude | HOUSE-05, AUTH-01, I18N-01 | `--filter=DashboardPage` + volle Suite | ⬜ pending |
| T10h | 01-11 | 6 | claude | HOUSE-05, AUTH-01, I18N-01 | `--filter=ErrorPages` + volle Suite | ⬜ pending |
| T16 | 01-12 | 6 | gwen | AUDIT-02 | `--filter=AuditPruneTest` + volle Suite | ⬜ pending |
| T16a | 01-12 | 6 | gwen | AUDIT-02 | `--filter=AuditPruneSchedule` + volle Suite + crontab-Check | ⬜ pending |
| T12 | 01-13 | 7 | claude | HOUSE-01, HOUSE-04, HOUSE-06 | `--filter=HouseActions` + volle Suite | ⬜ pending |
| T12a | 01-13 | 7 | gwen | HOUSE-01, HOUSE-04, HOUSE-06 | `--filter=I18nHouseKeys` + volle Suite | ⬜ pending |
| T12b | 01-13 | 7 | gwen | HOUSE-01, HOUSE-04, HOUSE-06 | `--filter=I18nHouseFormKeys`, `--filter=I18nHouseKeys` + volle Suite | ⬜ pending |
| T14 | 01-14 | 7 | claude | AUTH-04 | `--filter=MfaTest` + volle Suite | ⬜ pending |
| T12c | 01-15 | 8 | claude | HOUSE-01, HOUSE-06, I18N-01 | `--filter=HouseResource` + volle Suite | ⬜ pending |
| T12d | 01-15 | 8 | gwen | HOUSE-01, HOUSE-06, I18N-01 | `--filter=HousesTable` + volle Suite | ⬜ pending |
| T13 | 01-16 | 9 | claude | AUTH-03 | `--filter=UserActions` + volle Suite | ⬜ pending |
| T13a | 01-16 | 9 | gwen | AUTH-03 | `--filter=I18nUserKeys` + volle Suite | ⬜ pending |
| T13b | 01-16 | 9 | gwen | AUTH-03 | `--filter=I18nUserFormKeys`, `--filter=I18nUserKeys` + volle Suite | ⬜ pending |
| T13c | 01-17 | 10 | claude | AUTH-03, AUTH-04, I18N-02 | `--filter=UserResource` + volle Suite | ⬜ pending |
| T13d | 01-17 | 10 | gwen | AUTH-03, AUTH-04, I18N-02 | `--filter=UsersTableColumns` + volle Suite | ⬜ pending |
| T13e | 01-17 | 10 | gwen | AUTH-03, AUTH-04, I18N-02 | `--filter=UsersTableActions`, `--filter=UsersTableColumns` + volle Suite | ⬜ pending |
| T99 | 01-18 | 11 | claude | TEST-01, I18N-01, AUTH-01, HOUSE-05 | `--filter=PhaseOneAcceptance` + volle Suite + curl-Check | ⬜ pending |
| checkpoint | 01-18 | 11 | human | TEST-01, I18N-01, AUTH-01, HOUSE-05 | manuell (human-check) | ⬜ pending |
| T10c | 01-19 | 3 | claude | I18N-01, AUTH-01 | `--filter=FilamentOverrides`, `--filter=FilamentLogin` + volle Suite | ⬜ pending |
| T14b | 01-20 | 8 | claude | AUTH-04, I18N-01 | `--filter=MfaTranslations` + volle Suite | ⬜ pending |

### Requirement → Test (Grundlage)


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
- [x] T04-Blatt auf `DB::connectUsing('house_admin', …)` umstellen (D-R5)
- [x] Blätter bzw. Plan-Tasks für T06–T16 geschrieben, jeweils mit Executor gwen|claude (Gwen-Blätter unter `tasks/`, claude-Tasks vollständig im Plan)

---

## Manual-Only Verifications

| Behavior | Requirement | Why Manual | Test Instructions |
|----------|-------------|------------|-------------------|
| Deutsche Login-Optik + eigenes Theme (Kontrast WCAG AA) | AUTH-01 | Optik/Kontrast | `/admin/login` im Browser, Kontrast prüfen |
| Hausumschalter sichtbar im Menü | HOUSE-05 | Platzierung im Layout | Als User mit 2 Häusern einloggen, umschalten |
| Barrierefreiheit (Lighthouse ≥ 95), 2FA mit echter App | AUTH-04, I18N-01 | Externes Gerät/Tool | Plan 01-18 Task 2 (Checkpoint) |

---

## Validation Sign-Off

- [x] All tasks have `<automated>` verify or Wave 0 dependencies
- [x] Sampling continuity: no 3 consecutive tasks without automated verify
- [x] Wave 0 covers all MISSING references
- [x] No watch-mode flags
- [x] Feedback latency < 60s
- [x] `nyquist_compliant: true` set in frontmatter

**Approval:** planner sign-off (Revision 1); `wave_0_complete` wird nach Ausführung von Plan 01-01 Task 1 (T00) auf `true` gesetzt.
