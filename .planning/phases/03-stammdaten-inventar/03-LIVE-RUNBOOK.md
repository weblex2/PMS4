# Phase 03: Live-Runbook (verbindlich für alle Pläne)

Es gilt `../01.1-rollen-und-rechte/01.1-LIVE-RUNBOOK.md` (Grundregeln, Testlauf 2, Smoke 3, Admin-Prüfung 3b, Restore 5) mit den folgenden Änderungen. `S=root@192.168.178.134`. Die App ist LIVE.

## A. Haus-DBs
Der Satz "Haus-DBs nicht anfassen" ist für Phase 3 ersetzt: Haus-DBs werden ausschließlich per `runuser -u www-data -- php artisan house:migrate` geändert (nur additiv). Das normale `migrate` sieht `database/migrations/house` nicht.

**Reihenfolge:** Code, der neue Tabellen benutzt, wird erst gespeichert, wenn die Migration live gelaufen und geprüft ist. Testdateien und Migrationsdateien dürfen vorher entstehen.

## B. Dumps vor JEDER Migration (zentral oder Haus)
1. Admin-Vorabprüfung (01.1, 4.1: mindestens 1 aktiver Admin mit `is_admin=1`).
2. Dump von `pms` UND jeder Haus-DB. Liste: `mariadb -N -e "show databases like 'pms\_house\_%'"`. Je DB: `umask 077; mariadb-dump --single-transaction --routines --triggers <db> > /root/backups/<db>-pre-03-<schritt>-<zeit>.sql`, letzte Zeile enthält "Dump completed". Fehlt ein Dump: abbrechen.
3. Jede Datei nach `/home/pi/backups/pms/` kopieren (`chmod 600`, `sha256sum` beidseitig vergleichen). Nie in git.
4. Restore-Probe: `grep -cE "^(USE |CREATE DATABASE)" <datei>` = 0. `pms`-Dump nach `pms_test`; jeden Haus-Dump in eine neue DB `pms_test_house_restore<id>`. Tabellen- und Zeilenzahlen vergleichen. Danach volle Testsuite (räumt `pms_test` und `pms_test_house_*` auf).

## C. Migrieren
- Zentral: `php artisan migrate:status` zeigt genau die im Plan genannten Migrationen, dann `php artisan migrate --force`.
- Haus: zuerst `house:migrate 1`, prüfen, dann `house:migrate` (alle). Exit 1 oder Abweichung: anhalten, Restore, Alex informieren. MariaDB-DDL ist nicht transaktional: bei Teilfehler die in diesem Schritt neu angelegten Tabellen gezielt entfernen und den Haus-Dump einspielen.
- Danach Smoke-Test und Admin-Prüfung (`.planning/ops/01.1-admin-check.php`, ab Plan 03-04 `.planning/ops/03-admin-check.php`).

## D. Am Ende jedes Plans
Volle Suite (01.1 Abschnitt 2), `chown -R www-data:www-data app config database lang resources routes tests storage bootstrap/cache`, Smoke, Admin-Prüfung. Bei neuen Blade-Klassen `npm run build`. Nicht pushen, nie `config:cache`, nie `migrate:fresh|rollback|db:wipe` gegen `pms` oder `pms_house_*`. SUMMARY mit Live-Schritt nennt: voller Restore ungetestet.
