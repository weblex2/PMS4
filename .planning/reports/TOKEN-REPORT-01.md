# Token-Bericht Phase 01 (Zwischenstand nach Plan 9/20, 06.12. 21:30)

Session: `bcf67af6-58e1-4e64-bbea-f1b006c3496c.jsonl`

Gewicht = input + 1.25·cache_write + 0.1·cache_read + 5·output (relativ, ohne Modellfaktor).

## Orchestrator (Hauptsession)

| Session | Modell | Output | Cache-Read | Cache-Write | Gewicht |
|---|---|---|---|---|---|
| main | opus-5-5 | 40,711 | 6,296,447 | 146,190 | 1,016,063 |

## Pro Plan (gsd-executor)

| Plan | Modell | Output | Cache-Read | Cache-Write | Gewicht |
|---|---|---|---|---|---|
| 01-01 | sonnet-5-5 | 8,215 | 957,041 | 71,572 | 226,276 |
| 01-02 | sonnet-5-5 | 5,242 | 791,701 | 45,290 | 162,023 |
| 01-03 | sonnet-5-5 | 3,800 | 545,331 | 40,495 | 124,174 |
| 01-04 | sonnet-5-5 | 9,643 | 1,331,977 | 65,104 | 262,833 |
| 01-05 | sonnet-5-5 | 8,413 | 752,996 | 46,705 | 175,774 |
| 01-06 | sonnet-5-5 | 4,355 | 886,255 | 49,092 | 171,798 |
| 01-07 | sonnet-5-5 | 10,918 | 1,328,299 | 127,000 | 346,212 |
| 01-08 | sonnet-5-5 | 8,232 | 763,114 | 47,718 | 177,147 |
| 01-19 | sonnet-5-5 | 6,417 | 636,618 | 46,142 | 153,448 |

## Pro Task

| Plan / Task | Modell | Ausführung | Output | Cache-Read | Cache-Write | Gewicht |
|---|---|---|---|---|---|---|
| 01-01 / (abschluss) | sonnet-5-5 | claude | 2,130 | 280,617 | 2,553 | 41,911 |
| 01-01 / (setup) | sonnet-5-5 | claude | 202 | 0 | 41,517 | 52,908 |
| 01-01 / T00 | sonnet-5-5 | claude | 3,845 | 407,778 | 24,307 | 90,401 |
| 01-01 / T04 | sonnet-5-5 | claude | 1,272 | 132,512 | 2,026 | 22,148 |
| 01-01 / T05 | sonnet-5-5 | claude | 766 | 136,134 | 1,169 | 18,909 |
| 01-02 / (abschluss) | sonnet-5-5 | claude | 2,056 | 120,402 | 2,841 | 25,875 |
| 01-02 / (setup) | sonnet-5-5 | claude | 889 | 163,240 | 37,311 | 67,416 |
| 01-02 / T03a | sonnet-5-5 | gwen | 198 | 54,515 | 461 | 7,020 |
| 01-02 / T03b | sonnet-5-5 | gwen | 1,441 | 336,750 | 3,210 | 44,904 |
| 01-02 / T03c | sonnet-5-5 | gwen | 658 | 116,794 | 1,467 | 16,807 |
| 01-03 / (abschluss) | sonnet-5-5 | claude | 1,465 | 112,155 | 1,950 | 20,982 |
| 01-03 / (setup) | sonnet-5-5 | claude | 211 | 17,204 | 24,412 | 33,292 |
| 01-03 / T15a | sonnet-5-5 | gwen | 1,393 | 251,355 | 12,788 | 48,096 |
| 01-03 / T15b | sonnet-5-5 | gwen | 731 | 164,617 | 1,345 | 21,804 |
| 01-04 / (abschluss) | sonnet-5-5 | claude | 2,798 | 399,723 | 4,453 | 59,539 |
| 01-04 / (setup) | sonnet-5-5 | claude | 140 | 17,204 | 24,538 | 33,095 |
| 01-04 / T10 | sonnet-5-5 | claude | 3,394 | 550,941 | 28,333 | 107,498 |
| 01-04 / T10b | sonnet-5-5 | claude | 3,311 | 364,109 | 7,780 | 62,701 |
| 01-05 / (abschluss) | sonnet-5-5 | claude | 2,090 | 250,187 | 2,712 | 38,867 |
| 01-05 / (setup) | sonnet-5-5 | claude | 2,675 | 214,955 | 37,145 | 81,312 |
| 01-05 / T06 | sonnet-5-5 | claude | 458 | 54,349 | 2,263 | 10,556 |
| 01-05 / T07 | sonnet-5-5 | claude | 3,190 | 233,505 | 4,585 | 45,040 |
| 01-06 / (abschluss) | sonnet-5-5 | claude | 1,525 | 194,154 | 2,493 | 30,163 |
| 01-06 / (setup) | sonnet-5-5 | claude | 211 | 17,204 | 24,379 | 33,251 |
| 01-06 / T09a | sonnet-5-5 | gwen | 792 | 186,970 | 2,761 | 26,114 |
| 01-06 / T10a | sonnet-5-5 | gwen | 897 | 254,860 | 13,517 | 46,877 |
| 01-06 / T10d | sonnet-5-5 | gwen | 930 | 233,067 | 5,942 | 35,392 |
| 01-07 / (abschluss) | sonnet-5-5 | claude | 2,010 | 165,773 | 2,465 | 29,713 |
| 01-07 / (setup) | sonnet-5-5 | claude | 140 | 17,204 | 24,353 | 32,864 |
| 01-07 / T10e | sonnet-5-5 | gwen | 3,763 | 460,109 | 81,550 | 166,781 |
| 01-07 / T10f | sonnet-5-5 | claude | 5,005 | 685,213 | 18,632 | 116,854 |
| 01-08 / (abschluss) | sonnet-5-5 | claude | 1,686 | 126,607 | 1,822 | 23,372 |
| 01-08 / (setup) | sonnet-5-5 | claude | 2,559 | 217,764 | 39,210 | 83,594 |
| 01-08 / T15 | sonnet-5-5 | claude | 3,223 | 295,436 | 4,435 | 51,212 |
| 01-08 / T15c | sonnet-5-5 | claude | 764 | 123,307 | 2,251 | 18,968 |
| 01-19 / (abschluss) | sonnet-5-5 | claude | 791 | 125,124 | 1,261 | 18,048 |
| 01-19 / (setup) | sonnet-5-5 | claude | 4,401 | 390,056 | 42,936 | 114,697 |
| 01-19 / T10 | sonnet-5-5 | claude | 891 | 61,298 | 787 | 11,571 |
| 01-19 / T10c | sonnet-5-5 | claude | 334 | 60,140 | 1,158 | 9,134 |

## Gwen vs. Claude (Mittel pro Task, ohne Setup/Abschluss)

| Ausführung | Tasks | Ø Output | Ø Gewicht |
|---|---|---|---|
| gwen | 9 | 1,200 | 45,977 |
| claude | 12 | 2,204 | 47,083 |

Hinweis: Gwen bekommt nur einfache Blätter – der Vergleich zeigt die Kosten, nicht die Ersparnis durch Gwen.

## Andere Subagents

| Agent | Modell | Output | Cache-Read | Cache-Write | Gewicht |
|---|---|---|---|---|---|
| general-purpose: c_code/c_check/eval inventory | haiku-5-5 | 69,361 | 1,520,499 | 156,555 | 694,587 |
| general-purpose: PMS legacy synthesis | sonnet-5-5 | 32,550 | 3,103,948 | 253,795 | 790,425 |
