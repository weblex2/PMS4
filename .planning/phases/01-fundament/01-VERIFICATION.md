---
phase: 01-fundament
verified: 2026-12-07T12:00:00Z
status: passed
score: 8/8 must-haves verified
overrides_applied: 0
deferred:
  - truth: "AUTH-05/06 Rechte-Matrix und feingranulare Rechte"
    addressed_in: "Phase 01.1"
    evidence: "Roadmap Phase 01.1, Requirements AUTH-05, AUTH-06"
---

# Phase 1: Fundament - Verifikationsbericht

**Ziel:** Anmeldung, Rollen und Häuser, eigene DB je Haus, Audit-Log, sichere Tests, DE/EN.
**Status:** passed (Erstverifikation)

## Success Criteria

| # | Kriterium | Status | Nachweis |
|---|-----------|--------|----------|
| 1 | Login nur für aktive Benutzer, deutsch | VERIFIED | `User::canAccessPanel` = `is_active`; FilamentLoginTest in grüner Suite; `/admin/login` 200 |
| 2 | Vier Rollen, Benutzerverwaltung, 2FA optional/aus | VERIFIED | 4 Rollen in `pms`; UserResource admin-only über Actions; `isRequired: false` |
| 3 | Haus anlegen erzeugt DB mit Migrationen | VERIFIED | HouseObserver -> ProvisionHouseDatabase; Prod: `pms_house_1/2` mit `audits`, `migrations` |
| 4 | Hausumschalter, nur zugeordnete Häuser | VERIFIED | AccessibleHouses in Middleware, SwitchHouse, View; Admin sieht alle aktiven (D-R8) |
| 5 | Audit mit Benutzer/Zeit, `audit:prune` | VERIFIED (siehe Hinweis 1) | Trait `Auditable` schreibt auf die Verbindung des Modells; Prune zentral und je Haus; Schedule 03:15, Cron vorhanden |
| 6 | Tests grün, nur Test-DBs | VERIFIED | Selbst ausgeführt: 279 passed (2640 Assertions); phpunit.xml `pms_test`; Cleanup-Guard auf Präfix `pms_test_`; keine Reste |
| 7 | Fachlogik in Actions | VERIFIED (siehe Hinweis 2) | Resources/Pages/Tables rufen Actions auf; Gate im PhaseOneAcceptanceTest |
| 8 | Sprache pro Benutzer DE/EN, Standard DE | VERIFIED | `SetLocale`, EditProfile, `lang/{de,en}`; Paritätstests grün |

## Artefakte und Verdrahtung
Actions, Services, Middleware (persistent im Panel), Observer, Commands und Resources gelesen: substanziell und verdrahtet. Keine TBD/FIXME/XXX/TODO in den geprüften Verzeichnissen.

## Requirements
TEST-01, I18N-01/02, AUTH-01 bis 04, HOUSE-01 bis 06, AUDIT-01/02: erfüllt.

## Hinweise (keine Gaps)
1. Phase 1 hat noch keine Modelle in der Haus-DB. House und User werden nach D-R3 **zentral** auditiert; die Haus-DB-Variante ist nur mit der Test-Fixture belegt, die Haus-`audits` in Prod sind leer. Ab Phase 3 müssen Haus-Modelle `UsesHouseConnection` und `Auditable` nutzen.
2. Die Profilseite (Name, E-Mail, Sprache, Passwort, 2FA) speichert über Filaments Basisklasse, nicht über eine Action. Vor API/MCP-Zugriff aufs Profil nachziehen.
3. Änderungen an 2FA erzeugen keinen Audit-Eintrag (Attribute sind versteckt).
4. REQUIREMENTS.md: Tabelle führt TEST-01, AUTH-02, HOUSE-01, HOUSE-03 noch als "In Progress"; AUTH-05/06 stehen dort noch unter Phase 11. ROADMAP: 01-18 noch nicht abgehakt.

## Zurückgestellt (bekannt)
`audit:prune` rechnet `now()->subYears(10)` statt ab Kalenderjahresende (§147 AO); Archiv/Legal Hold unentschieden.

## Menschliche Prüfung
Erledigt: Alex hat die Sichtprüfung am 2026-12-07 freigegeben ("Sichtprüfung ist ok"). Optionale Lighthouse-Werte wurden nicht gemeldet. Nichts offen.

_Verifier: Claude (gsd-verifier)_
