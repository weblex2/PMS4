# Token-Bericht Phase 03

Session: `d3d91d66-3ae1-4079-8658-78481c9ff454.jsonl`

Gewicht = input + 1.25·cache_write + 0.1·cache_read + 5·output (relativ, ohne Modellfaktor).

## Orchestrator (Hauptsession)

| Session | Modell | Output | Cache-Read | Cache-Write | Gewicht |
|---|---|---|---|---|---|
| main | sonnet-5-5 | 67,662 | 23,639,699 | 1,034,973 | 3,996,282 |

## Pro Plan (gsd-executor)

| Plan | Modell | Output | Cache-Read | Cache-Write | Gewicht |
|---|---|---|---|---|---|
| 03-01 | sonnet-5-5 | 10,521 | 1,041,693 | 90,937 | 270,476 |
| 03-02 | sonnet-5-5 | 10,122 | 584,975 | 57,625 | 181,159 |
| 03-03 | sonnet-5-5 | 23,484 | 1,270,335 | 94,404 | 362,488 |
| 03-04 | sonnet-5-5 | 12,411 | 905,610 | 72,474 | 243,234 |
| 03-05 | sonnet-5-5 | 24,640 | 975,282 | 74,367 | 313,715 |
| 03-06 | sonnet-5-5 | 15,820 | 890,436 | 71,306 | 257,302 |
| 03-07 | sonnet-5-5 | 23,424 | 1,188,447 | 108,748 | 371,930 |
| 03-08 | sonnet-5-5 | 721 | 84,699 | 44,630 | 67,868 |
| 03-08 | sonnet-5-5 | 32,071 | 1,066,164 | 97,915 | 389,391 |
| 03-09 | sonnet-5-5 | 17,149 | 1,268,878 | 85,771 | 319,879 |
| 03-10 | sonnet-5-5 | 19,668 | 1,150,464 | 169,706 | 425,551 |
| 03-11 | sonnet-5-5 | 17,156 | 694,448 | 144,762 | 336,201 |
| 03-12 | sonnet-5-5 | 32,915 | 1,574,430 | 111,349 | 461,238 |
| 03-13 | sonnet-5-5 | 8,615 | 604,390 | 74,273 | 196,373 |

## Pro Task

| Plan / Task | Modell | Ausführung | Output | Cache-Read | Cache-Write | Gewicht |
|---|---|---|---|---|---|---|
| 03-01 / (setup) | sonnet-5-5 | claude | 10,521 | 1,041,693 | 90,937 | 270,476 |
| 03-02 / (setup) | sonnet-5-5 | claude | 10,122 | 584,975 | 57,625 | 181,159 |
| 03-03 / (setup) | sonnet-5-5 | claude | 23,484 | 1,270,335 | 94,404 | 362,488 |
| 03-04 / (setup) | sonnet-5-5 | claude | 12,411 | 905,610 | 72,474 | 243,234 |
| 03-05 / (setup) | sonnet-5-5 | claude | 24,640 | 975,282 | 74,367 | 313,715 |
| 03-06 / (setup) | sonnet-5-5 | claude | 15,820 | 890,436 | 71,306 | 257,302 |
| 03-07 / (setup) | sonnet-5-5 | claude | 23,424 | 1,188,447 | 108,748 | 371,930 |
| 03-08 / (setup) | sonnet-5-5 | claude | 32,792 | 1,150,863 | 142,545 | 457,260 |
| 03-09 / (setup) | sonnet-5-5 | claude | 17,149 | 1,268,878 | 85,771 | 319,879 |
| 03-10 / (setup) | sonnet-5-5 | claude | 19,668 | 1,150,464 | 169,706 | 425,551 |
| 03-11 / (setup) | sonnet-5-5 | claude | 17,156 | 694,448 | 144,762 | 336,201 |
| 03-12 / (setup) | sonnet-5-5 | claude | 32,915 | 1,574,430 | 111,349 | 461,238 |
| 03-13 / (setup) | sonnet-5-5 | claude | 8,615 | 604,390 | 74,273 | 196,373 |

## Gwen vs. Claude (Mittel pro Task, ohne Setup/Abschluss)

| Ausführung | Tasks | Ø Output | Ø Gewicht |
|---|---|---|---|

Hinweis: Gwen bekommt nur einfache Blätter – der Vergleich zeigt die Kosten, nicht die Ersparnis durch Gwen.

## Andere Subagents

| Agent | Modell | Output | Cache-Read | Cache-Write | Gewicht |
|---|---|---|---|---|---|
| gsd-planner: Revise phase 2 plans | sonnet-5-5 | 19,370 | 642,856 | 101,594 | 288,144 |
| gsd-plan-checker: Check phase 2 plans | sonnet-5-5 | 10,173 | 386,427 | 132,731 | 255,433 |
| gsd-verifier: Verify phase 01.1 goal | sonnet-5-5 | 8,959 | 698,600 | 134,720 | 283,073 |
| gsd-planner: Plan phase 2 | sonnet-5-5 | 36,199 | 746,450 | 162,443 | 458,712 |
| gsd-verifier: Close plan 02-09 and verify | sonnet-5-5 | 8,539 | 565,981 | 79,428 | 198,598 |
| gsd-plan-checker: Check phase 3 plans | sonnet-5-5 | 7,833 | 177,605 | 113,147 | 198,367 |
| gsd-planner: Revise phase 3 plans | sonnet-5-5 | 21,416 | 613,217 | 92,798 | 284,415 |
| gsd-planner: Plan phase 3 | sonnet-5-5 | 43,271 | 852,659 | 157,047 | 497,950 |
| gsd-phase-researcher: Research phase 3 | sonnet-5-5 | 19,770 | 487,611 | 125,001 | 303,876 |
| gsd-phase-researcher: Research phase 2 | sonnet-5-5 | 17,977 | 1,156,173 | 152,322 | 395,929 |
