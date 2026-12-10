# Phase 3: Stammdaten & Inventar – Context

**Gathered:** 2026-12-08
**Status:** Ready for planning

<domain>
## Phase Boundary
Pro Haus pflegbar: Zimmertypen, Zimmer, buchbare Units, Sperren, Steuersätze, Verpflegungsarten, Gästekategorien, Artikel; dazu Nummernkreise (zentral). Alles auch per REST und MCP (D-R14). Keine Preise, keine Reservierungen.
</domain>

<decisions>
## Implementation Decisions

### Inventar
- **D-01:** Schlafsaal ist gleichzeitig bettweise UND als ganzer Saal buchbar. Phase 3 legt die Struktur an (Beziehung Saal/Betten); die Belegungsprüfung (Saal belegt = alle Betten, ein belegtes Bett sperrt den Saal) gehört zu den Reservierungen
- **D-02:** Geschlechtsbeschränkung je Zimmer fest: gemischt / nur Frauen / nur Männer (erweitert INV-05)
- **D-03:** Zwei Sperrarten: "defekt" (nicht verkaufbar) und "außer Betrieb" (zählt nicht zur Auslastung), mit Zeitraum und Grund als Freitext
- **D-04:** Zimmertypen frei anlegbar; Ausstattung als Häkchen aus pflegbarer Liste
- **D-05:** Zimmer werden einzeln angelegt; keine Sammel-Anlage

### Nummernkreise
- **D-06:** Vorbelegt: Rechnung, Storno, Reservierung, Gast, Debitor; weitere anlegbar
- **D-07:** Je Kreis fortlaufend oder jährlich neu; Jahr im Präfix möglich (`R2027-0001`)
- **D-08:** Rechnung/Storno lückenlos (Nummer erst beim Festschreiben); andere Kreise dürfen Lücken haben. Hinweis an Alex: mit Steuerberater bestätigen

### Artikel, Steuer, Verpflegung, Gäste
- **D-09:** Je Artikel freies Feld Erlöskonto, kein fester Kontenrahmen
- **D-10:** Steuersätze je Haus mit "gültig ab"; 0/7/19 % vorbelegt; keine Formeln, kein eval
- **D-11:** Verpflegungsarten und Gästekategorien vorbelegt (Roadmap), frei änderbar und erweiterbar
- **D-12:** Artikelname Deutsch und Englisch
- **D-13:** HP/VP bestehen aus Bausteinen (HP = Frühstück + Abend, VP = Frühstück + Mittag + Abend), änderbar
- **D-14:** Verknüpfung Zimmertyp/Verpflegungsart/Gästekategorie → Artikel kommt erst in Phase 4
- **D-15:** Gästekategorien mit optionalem Alter von/bis
- **D-16:** Steuer-/Fiskalrecht nur Deutschland
- **D-17:** Übrige Alt-Codegruppen (Kassentasten, Buchungsarten, Garantie-/Ratencodes, Farbcodes, Gutscheine) erst in der Phase, die sie braucht

### Rechte
- **D-18:** Neue Rechte "Stammdaten ansehen", "Stammdaten ändern", "Zimmer sperren", frei an Rollen vergebbar; Nummernkreise nur Admin

- **D-19:** Startrollen erhalten die neuen Rechte: Rezeption "ansehen" + "sperren"; Buchhaltung "ansehen" + "ändern"; Housekeeping "ansehen" + "sperren"
- **D-20:** Nummernkreise Gast und Debitor firmenweit; Rechnung, Storno und Reservierung je Haus (alles änderbar)
- **D-21:** Sperrzeitraum wie bei Buchungen: "10. bis 12." = Nächte 10 und 11, am 12. wieder frei
- **D-22:** Artikelgruppen als pflegbare Liste; Mengeneinheit als feste Auswahl
- **D-23:** Neue Steuerwerte mit "gültig ab" in der Vergangenheit sind erlaubt (Nachträge); bestehende Rechnungen ändern sich nicht
- **D-24:** Steuerwerte (auch mit "gültig ab" in der Vergangenheit) sind änderbar und löschbar, solange damit nichts abgerechnet ist; der einzige Wert eines Satzes bleibt unlöschbar. Bis es Rechnungen gibt (Phase 10), gilt "nicht abgerechnet" immer; Phase 10 muss die Sperre ab Verwendung ergänzen (Alex 10.12.2026)

### Weiterhin gültig
- Nach dem Speichern zurück zur Übersicht (Wunsch Alex 08.12.)
- Jede Funktion auch als REST-Endpunkt und MCP-Tool (`.planning/API-MCP-KONVENTION.md`)
</decisions>

<canonical_refs>
## Canonical References
- `.planning/ROADMAP.md` Phase 3; `.planning/REQUIREMENTS.md` INV-01..05, MD-01..04, NUM-01
- `.planning/phases/01-fundament/01-CONTEXT.md` – D-R10, D-R13, D-R14, D-R15, D-R16
- `.planning/API-MCP-KONVENTION.md`
- `.planning/legacy/10-synthese.md`, `11-ccode-ccheck-eval-inventar.md` (nur Funktionsvorlage)
- `.planning/phases/01.1-rollen-und-rechte/01.1-LIVE-RUNBOOK.md` (die App ist live; auch Haus-DBs werden migriert)
</canonical_refs>

<deferred>
## Deferred Ideas
- Sammel-Anlage von Zimmern
- Artikel-Verknüpfungen und Preise (Phase 4)
</deferred>
