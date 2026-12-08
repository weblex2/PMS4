# Phase 2: API & MCP-Grundlage – Context

**Gathered:** 2026-12-08
**Status:** Ready for planning

<domain>
## Phase Boundary
Versionierte REST-API (`/api/v1`) und MCP-Server für Häuser, Benutzer, Hauswahl sowie Rollen und Benutzerrechte aus Phase 01.1. Zugriff nur mit Token, Rechte des Benutzers.
</domain>

<decisions>
## Implementation Decisions

### Tokens
- **D-01:** Admins erstellen und widerrufen Tokens für jeden Benutzer; zusätzlich verwaltet jeder Benutzer seine eigenen Tokens im Profil
- **D-02:** Tokens laufen nicht ab; Ende nur durch Widerruf

### Umfang der Schreibzugriffe
- **D-03:** API/MCP können, was die Oberfläche kann, AUSSER: Admin-Kennzeichen vergeben/entziehen, Passwörter setzen, Tokens erstellen
- **D-04:** Rollen und Benutzerrechte aus 01.1 sind per API/MCP lesbar und zuweisbar (über `DelegationRules` und die vorhandenen Actions)

### Erreichbarkeit
- **D-05:** MCP und API nur per HTTPS im LAN/Tailscale (`pms.home.noppenberger.org`), nicht öffentlich

### Entscheidungen nach Research (Alex, 2026-12-08)
- **D-06:** Das eigene Profil ist per API/MCP NICHT änderbar (kein Endpunkt, kein Tool; Ausnahme von D-03)
- **D-07:** Das Haus-Logo ist per API/MCP NICHT setzbar oder entfernbar (Ausnahme von D-03)

Hinweis: "01.1 D-07" meint in den Plänen die Entscheidung aus Phase 01.1 (403 ohne Leserecht), nicht D-07 oben.

### Claude's Discretion (Annahmen, Alex kann widersprechen)
- Per API/MCP angelegte Benutzer erhalten ein zufälliges, nirgends ausgegebenes Passwort; Login erst nach Passwortsetzen durch einen Admin in der Oberfläche (folgt aus D-03)
- Tokens deaktivierter Benutzer wirken nicht (401); Token-Klartext wird nur einmal angezeigt
- Anlegen/Ändern von Rollen-Vorlagen gehört nicht zu D-04 (nur lesen und zuweisen)
- Fehlerformat, Rate-Limit-Höhe, OpenAPI-Werkzeug: Research/Planung
</decisions>

<canonical_refs>
## Canonical References
- `.planning/ROADMAP.md` – Phase 2 (Success Criteria)
- `.planning/REQUIREMENTS.md` – API-01..06, MCP-01..03
- `.planning/phases/01-fundament/01-CONTEXT.md` – D-R8, D-R14
- `.planning/phases/01.1-rollen-und-rechte/01.1-CONTEXT.md` – D-07, D-17..D-25
- `.planning/phases/01.1-rollen-und-rechte/01.1-VERIFICATION.md` – Warnungen
- `.planning/phases/01.1-rollen-und-rechte/01.1-LIVE-RUNBOOK.md` – Arbeiten an der laufenden App
</canonical_refs>

<code_context>
## Existing Code Insights
- `app/Actions/**` ist die gemeinsame Fachlogik; `App\Support\Rights\EffectivePermissions`, `App\Actions\Rights\DelegationRules`
- **Pflicht vor der API:** `SetUserActive` und die Actions zum Anlegen/Ändern/Aktivieren von Häusern prüfen Admin nicht selbst (nur Oberfläche) – Prüfung in die Actions
- Seeder hat keinen Weg zum ersten Admin (nur Neuinstallation)
</code_context>

<deferred>
## Deferred Ideas
- Öffentlicher Zugriff (z. B. claude.ai im Browser)
</deferred>
