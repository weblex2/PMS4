---
created: 2026-12-06
title: Granulare Diskussion c_code / c_check + Ersatz für eval()
area: planning
target: discuss-phase vor Phase 3 (Stammdaten/Nummernkreise) und vor jeder Phase, die Codegruppen/Schalter nutzt
---

## Auftrag (Alex, 06.12.2026)
In GSD **sehr granular** diskutieren — nicht pauschal übernehmen:

1. **c_code / c_check**: Jede Codegruppe bzw. jeder Schalter einzeln: Zweck, wo genutzt, Werte/Format (aus Quellcode, D-R15), Zielform im Neubau
   (eigene Tabelle/Enum/Setting/Config/entfällt), Phase-Zuordnung. Kodierte Logik in Textfeldern (`CONTROL`, `RUSERxx`, `TYPE42..49`) auflösen.
2. **eval()**: Alle eval()-Stellen inventarisieren (was wird ausgewertet, woher kommt der String). Für jede einen sicheren Ersatz festlegen,
   z. B. feste Strategy-/Rule-Klassen, Enum + match, `symfony/expression-language` (sandboxed, nur Whitelist) oder deklarative Regeln (JSON-Schema).
   Kein eval() und keine frei ausführbaren DB-Formeln im Neubau.

## Vorbereitung
Inventar (Haiku-Agent, nur lesen): `.planning/legacy/11-ccode-ccheck-eval-inventar.md`.
Konfigurationswerte nur gezielt bei Alex anfragen, wenn im Quellcode nicht ersichtlich.

## Stand 08.12.2026
Für Phase 3 geklärt (D-10, D-13..D-17). Auftrag gilt weiter für spätere Phasen (D-17).
