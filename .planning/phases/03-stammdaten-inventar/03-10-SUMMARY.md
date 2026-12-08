---
phase: 03-stammdaten-inventar
plan: 10
subsystem: stammdaten
tags: [artikel, artikelgruppen, filament, rest, mcp, live]
requires: [03-09]
provides: [ArticleUnit, SaveArticle, SaveArticleGroup]
key-files:
  created:
    - app/Support/MasterData/ArticleUnit.php
    - app/Models/House/{ArticleGroup,Article}.php
    - app/Actions/MasterData/{ListArticleGroups,SaveArticleGroup,ListArticles,SaveArticle}.php
    - app/Filament/Resources/{ArticleGroups,Articles}/
    - app/Http/Controllers/Api/V1/{ArticleGroupController,ArticleController}.php
    - app/Http/Resources/V1/{ArticleGroupResource,ArticleResource}.php
    - app/Mcp/Tools/MasterData/{ListArticleGroups,SaveArticleGroup,ListArticles,SaveArticle}.php
    - tests/Feature/MasterData/ArticlesTest.php
  modified:
    - app/Mcp/Servers/PmsServer.php
    - routes/api.php
    - lang/de/pms.php
    - lang/en/pms.php
    - tests/Feature/Mcp/ParityTest.php
    - tests/Feature/Mcp/HouseUserToolsTest.php
requirements-completed: [MD-04]
completed: 2026-12-08
---

# Phase 3 Plan 10: Artikelstamm Summary

Artikelgruppen (`/admin/article-groups`) und Artikel (`/admin/articles`) sind in Oberfläche, REST (`article-groups`, `articles`) und MCP (`list-`/`save-article-group`, `list-articles`, `save-article`) pflegbar, live.

## Verhalten
- Gruppe und Steuersatz müssen aktiv sein; eine bestehende inaktive Zuordnung bleibt speicherbar.
- Einheit fest (`ArticleUnit`), übersetzt angezeigt. Erlöskonto optional, max. 20 Zeichen. Kein Preis, kein Löschen.

## Prüfung
Volle Suite 850 grün (als www-data), Smoke 200, `03-admin-check.php` Exit 0. Danach nur Import-Sortierung per pint in `PmsServer` und `ParityTest` (Parity erneut grün). Keine Migration, kein Dump. Oberfläche nicht im Browser angesehen, REST/MCP nicht mit echtem Token live aufgerufen.

## Deviations from Plan
- [Rule 3] `HouseUserToolsTest` um die vier Tools ergänzt.

## Commits
Vier Commits mit Präfix `T03-10:` (je Task Test, dann Umsetzung).

## Self-Check: PASSED
