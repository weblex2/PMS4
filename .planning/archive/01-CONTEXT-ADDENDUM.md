## Datenbank pro Haus – Entscheidung (Entwurf)
Eigene schlanke Lösung statt stancl/tenancy. stancl/tenancy v3 ist offiziell nur bis Laravel 12 freigegeben, v4 ist noch nicht stabil. Unser Bedarf ist klein: Wechsel einer Verbindung `house` per Middleware (`config()` + `DB::purge('house')`), Migrationen in `database/migrations/house` und ein Artisan-Befehl zum Anlegen der Datenbank eines Hauses. Das sind rund 150 Zeilen ohne fremde Abhängigkeit.

## Rechte für den DB-Benutzer pms (SQL, als root ausführen)
```sql
GRANT ALL PRIVILEGES ON `pms`.* TO 'pms'@'localhost';
GRANT ALL PRIVILEGES ON `pms\_house\_%`.* TO 'pms'@'localhost';
FLUSH PRIVILEGES;
```
Damit darf `pms` nur Datenbanken mit dem Namen `pms_house_*` anlegen und löschen, keine anderen und keine globalen Rechte.
