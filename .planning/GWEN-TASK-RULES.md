> **DEAKTIVIERT seit 06.12.2026 (Alex):** Messung ergab ~7 % Ersparnis über Phase 1 bei mehr Laufzeit/Fehlversuchen. `gwen`-Blätter setzt der Claude-Executor direkt um (Test zuerst). Datei bleibt als Referenz.

# Regeln: Aufgaben so schneiden, dass Gwen sie erledigen kann

Gwen = lokales Modell **Qwen3.5-9B** (Garlic LLM auf der PS4, OpenAI-kompatible API `http://192.168.178.131:8080/v1`). **Kein Hermes.** Agent-Harness: siehe unten „Harness“.
Eigenschaften: 65k Kontext (davon ~10k für Harness-Prompt/Tools reservieren), **1 Anfrage gleichzeitig**, Tool-Calls möglich,
schwach bei Architektur, Mehrdatei-Zusammenhängen und unbekannten Paket-APIs (Filament 5 / Livewire 4 sind neuer als ihr Wissen).

Jedes Aufgabenblatt (Vorlage `.planning/MICROTASK-TEMPLATE.md`) bekommt oben die Zeile
`Ausführung: gwen` oder `Ausführung: claude` (mit Begründung, wenn claude).

## Ein Blatt ist `gwen`-tauglich, wenn ALLE Punkte erfüllt sind
1. **Eine Code-Datei** (+ die Test-Datei). Max. **~50 Zeilen** neuer/geänderter Code.
2. **Selbsterklärend:** Blatt + alle unter „Kontext-Dateien“ genannten Dateien zusammen **≤ ~20k Tokens**. Nichts voraussetzen, was nicht im Blatt oder in den Kontext-Dateien steht.
3. **Exakt vorgegeben:** Dateipfad, Namespace, `use`-Imports, Klassen-/Methodensignatur, Rückgabetypen, Fehlerfälle. Bei Paket-APIs (Filament, Livewire, spatie) ein **kurzes Code-Beispiel** der richtigen API ins Blatt schreiben.
4. **Test zuerst und vollständig im Blatt:** fertiger Pest-Test (von Claude geschrieben und geprüft, dass er ohne Implementierung rot ist). Gwen ändert den Test nicht.
5. **Exakte Befehle:** Test im Container: `ssh root@192.168.178.134 'cd /var/www/pms && rtk test php artisan test --filter=<Name>'`.
6. **Keine** Paketinstallation (composer/npm), **keine** Config-/.env-Änderung, **keine** Migration außer der im Blatt genannten, **keine** Architekturentscheidung, kein `git push`.
7. Abhängigkeiten sind bereits erledigt (Blatt nennt sie, Code liegt im Repo).

## Immer `claude` (nicht an Gwen)
- Paketinstallation und Panel-/Framework-Setup (z. B. Filament installieren, Panel-Provider).
- Architekturkern Mehrhaus: `HouseDatabase` create/connect/current, Haus-Migrationen-Runner, Middleware/Umschalter-Logik (T04–T08).
- Sicherheitsrelevantes: Auth, Rechte/Policies, Login-Sperre, Audit-Log-Unveränderlichkeit, GoBD-Rechnungslogik.
- Alles, was mehr als eine Code-Datei gleichzeitig konsistent ändern muss.
- Aufgaben, deren Test schwer vorzuschreiben ist (UI-Optik, Theme).

## Ablauf für `gwen`-Blätter
1. Claude (Planner/Coder) schreibt Blatt + roten Test, committet beides (`Txx: test …`).
2. Gwen setzt um – nacheinander, nie parallel (PS4 = 1 Request).
3. Claude prüft: Test grün, ganze Suite grün, Diff nur in erlaubten Dateien, Code-Review. Dann Commit `Txx: …`.
4. `gwen-task` macht intern bis zu **3 Versuche** und spielt Gwen nach jedem roten Test die Testausgabe zurück (Test 05.12.: typischer Fehler im 1. Versuch, im 2. grün). Endet es mit `GWEN-RESULT: RED` oder Diff außerhalb erlaubter Dateien → Blatt geht zurück an Claude (ggf. weiter zerlegen); kein zweiter gwen-task-Lauf.

## Zerlegungshilfe
Lieber 3 Blätter mit je 1 Methode als 1 Blatt mit Klasse. Typische Gwen-Happen:
Model-Relation + Test, Enum/Value-Object, einzelne Validierungsregel, Factory-State, Seeder-Eintrag,
einfache Filament-Resource-Felder nach Beispiel, Übersetzungsdatei `lang/de/*.php`, Pest-Test zu bestehendem Code.

## Harness
**aider** (Entscheidung Alex 05.12.) auf dem Pi, Aufruf: `~/bin/gwen-task .planning/phases/<phase>/tasks/Txx.md` (auf sauberem Arbeitsbaum).
Das Skript liest „Betroffene Datei(en)“ (editierbar) und „Kontext-Dateien“ (read-only) aus dem Blatt, den Testfilter aus `--filter=…`, kein Auto-Commit.
Ausgabe endet mit `GWEN-RESULT: GREEN` oder `RED`. Änderungen an anderen Dateien → RED.
Blatt-Anforderungen dafür: Pfade in Backticks unter genau diesen Überschriften, Testbefehl mit `--filter=<Name>`.
Bekannte Schwäche: Gwen übersetzt gern Namen (Hello → Hallo) → Pfade/Bezeichner im Blatt englisch und exakt vorgeben.

## Kosten-Nutzen (Messung 06.12., Phase 1 bis Plan 9)
Messwerkzeug: `python3 .planning/tools/token-report.py [<session-id>] --phase <NN> --out .planning/reports/TOKEN-REPORT-<NN>.md` (auf dem Pi; liest die Claude-Code-Session-Logs, Tokens pro Plan und pro Task, Gwen vs. Claude laut `Ausführung:`).
Ergebnis Zwischenstand: Gwen-Task Ø ~1,1k Output / ~32k Gewicht, Claude-Task Ø ~1,9k / ~42k (Gwen bekommt die leichteren Blätter → keine reine Ersparnis).
Größter Block ist der Orchestrator (Hauptsession, Opus) mit ~930k Gewicht – etwa so viel wie alle Executor-Pläne (Sonnet) zusammen. Gwen spart über die ganze Phase grob ~200k.
Folgerungen:
- Gwen nutzen, wo ein Blatt ohnehin klein und eindeutig ist. **Blätter nicht extra für Gwen kleiner schneiden** – das verschiebt Tokens nur in Planung und Prüfung.
- Große Sprachdateien sind grenzwertig (T10e: 3 Versuche + Timeout, Anführungszeichen falsch); bei mehr als ~40 neuen Schlüsseln lieber `claude`.
- Nach jeder Phase `token-report.py` laufen lassen und den Bericht unter `.planning/reports/` ablegen.
