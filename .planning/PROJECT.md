# PMS – Property Management System für Hotels & Hostels

## Vision
Webbasiertes PMS für Hotels und Hostels (inkl. Gruppenbuchungen), mehrhausfähig.

## Entscheidungen (freigegeben von Alex, 2026-12-05)
- Stack: Laravel 13, PHP 8.4, MariaDB 10.11, Pest
- UI: Filament + Livewire
- Mehrere Häuser in einer Datenbank (property_id auf allen Fachtabellen)
- Buchbare Einheit einheitlich `units` (Zimmer oder Bett)
- MVP = M1–M8 inkl. Meldeschein und City-Tax; Channel-Manager/Online-Buchung später
- Oberfläche Deutsch, Englisch später
- GoBD: Rechnungen unveränderlich, Korrektur nur per Stornorechnung

## Arbeitsweise
- Micro-Tasks ≤ ~80 Zeilen, Abnahme per Pest-Test (siehe MICROTASK-TEMPLATE.md), Ausführung Qwen 3.5, Review coder-opus
- Anforderungsquelle: REQUIREMENTS-CATALOG.md
