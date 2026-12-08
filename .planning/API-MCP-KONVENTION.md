# API- und MCP-Konvention (verbindlich ab Phase 3, MCP-03)

Jede neue Funktion kommt in dieser Reihenfolge:

1. **Action** (`app/Actions/**`): Fachlogik UND Rechteprüfung. Controller und Tools prüfen nur die Eingabeform.
2. **REST:** Controller in `app/Http/Controllers/Api/V1` + Resource, Route in `routes/api.php` (`v1`-Gruppe). IDs als Zahlen ohne Modellbindung.
3. **MCP:** Tool erbt `App\Mcp\Tools\PmsTool` (implementiert `execute()`, keine eigene Fehlerbehandlung), dieselbe Action und Resource, Eintrag in `PmsServer::$tools`. Reine Admin-Tools zusätzlich `AdminOnly` (nur Ausblenden).
4. **Parität:** Zeile in `tests/Feature/Mcp/ParityTest.php`. Ohne sie ist die Suite rot.
5. **Tests** für REST und MCP: je Recht ein Erlaubt- und ein Verboten-Fall.

## Hausgebundene Funktionen

Ausschliesslich über `App\Support\Api\EnterHouse` (Zugangsprüfung, DB-Verbindung, `CurrentHouse`). Keine eigene Prüfung, kein eigenes Verbinden, keine Session.

- REST: Route in der Gruppe mit `ResolveApiHouse` (Kopfzeile `X-House-Id`).
- MCP: Tool erbt `App\Mcp\Tools\HouseTool`, Argument `house_id`, erste Zeile in `execute()` ist `$this->enterHouse($request)`.

## Nicht per API/MCP

- D-03: Admin-Kennzeichen vergeben/entziehen, Passwörter setzen, Tokens erstellen
- D-06: eigenes Profil ändern
- D-07: Haus-Logo setzen oder entfernen
- Rollen-Vorlagen anlegen/ändern (nur lesen und zuweisen)
