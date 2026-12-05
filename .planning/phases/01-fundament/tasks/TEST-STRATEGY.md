# Phase 1 – Tests mit Haus-Datenbanken

## Festlegung
1. **Eigene zentrale Test-DB `pms_test`.** Tests laufen nie gegen `pms`. `phpunit.xml`:
   ```xml
   <env name="DB_CONNECTION" value="mariadb"/>
   <env name="DB_DATABASE" value="pms_test"/>
   <env name="PMS_HOUSE_DB_PREFIX" value="pms_test_house_"/>
   ```
   (SQLite scheidet aus: `CREATE DATABASE` und Verbindungswechsel müssen echt auf MariaDB getestet werden.)
2. **Präfix für Haus-DBs ist konfigurierbar** (`config('pms.house_db_prefix')`, eingeführt in T01).
   Produktion: `pms_house_`, Tests: `pms_test_house_`. Ein Test kann so nie eine echte Haus-DB anlegen oder löschen.
3. **Zentrale DB:** `RefreshDatabase` (Trait in `tests/Pest.php` für `Feature`).
4. **Haus-DBs (ab T04):** `RefreshDatabase` greift nicht, weil `CREATE DATABASE` implizit committet.
   Aufräumen per Helper in `tests/Pest.php`, der nach jedem Test alle DBs mit Test-Präfix löscht:
   ```php
   function dropTestHouseDatabases(): void
   {
       $prefix = config('pms.house_db_prefix');
       if (! str_starts_with($prefix, 'pms_test_')) {
           throw new RuntimeException('Refusing to drop non-test databases');
       }
       foreach (DB::select('SHOW DATABASES LIKE ?', [str_replace('_', '\_', $prefix).'%']) as $row) {
           DB::statement('DROP DATABASE `'.array_values((array) $row)[0].'`');
       }
   }
   // in Tests mit Haus-DB: afterEach(fn () => dropTestHouseDatabases());
   ```
   Die Prüfung auf `pms_test_` verhindert, dass ein falsch konfigurierter Lauf Produktiv-DBs löscht.
5. **Kein paralleles Testen** (`--parallel`) in Phase 1, sonst kollidieren die Haus-DB-Namen.

## Zusätzliche Rechte (bei Übernahme in CT 105, als root)
```sql
CREATE DATABASE IF NOT EXISTS pms_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `pms\_test`.* TO 'pms'@'localhost';
GRANT ALL PRIVILEGES ON `pms\_test\_house\_%`.* TO 'pms'@'localhost';
FLUSH PRIVILEGES;
```
Weiterhin kein `GRANT OPTION`, keine globalen Rechte.

## Setup-Schritt vor T01 (coder-opus, kein Qwen-Task)
`phpunit.xml` anpassen, `tests/Pest.php` mit `RefreshDatabase` + Helper, Rechte setzen, `php artisan test` grün.
