# Phase 1: Fundament – Kontext & Entscheidungen

Stand: 2026-12-05, Entscheidungen von Alex (Discuss-Phase 1)

## Entscheidungen
1. **Rollen:** Admin, Rezeption, Housekeeping, Buchhaltung (spatie/laravel-permission).
2. **Login:** E-Mail + Passwort. 2FA optional pro Benutzer, Default AUS (auch für Admins).
3. **Häuser / Mandanten:** Benutzer können mehreren Häusern zugeordnet sein, Hauswechsel im Menü.
   **Jedes Haus hat eine eigene Datenbank** (Multi-DB-Tenancy).
   - Zentrale DB `pms` (landlord): users, roles, houses (inkl. DB-Name), house_user, Sessions, Jobs.
   - Haus-DB `pms_house_<id>` (tenant): alle Fachdaten (Inventar, Preise, Reservierungen, Gäste, Folios, Rechnungen, Audit-Log).
   - Umsetzung: Paket stancl/tenancy (Multi-DB-Modus) oder eigene Lösung mit dynamischer Connection `tenant`; Entscheidung im Plan.
   - Folgen: Migrationen getrennt (`database/migrations` zentral, `database/migrations/tenant`), Haus anlegen = DB anlegen + migrieren; DB-User `pms` braucht CREATE-Recht; hausübergreifende Berichte nur per Aggregation über mehrere DBs.
4. **Audit-Log:** Änderungen an Reservierungen, Rechnungen, Stammdaten mit Benutzer + Zeitpunkt, Aufbewahrung 10 Jahre (GoBD). Liegt in der jeweiligen Haus-DB.
5. **Stammdaten Haus:** Name, Adresse, Steuernummer/USt-ID, Logo, Währung EUR, Zeitzone Europe/Berlin, Check-in-/Check-out-Zeiten.

## Nicht Teil von Phase 1
Inventar, Preise, Reservierungen (ab Phase 2).
