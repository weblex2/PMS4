---
phase: 03-stammdaten-inventar
plan: 03
subsystem: stammdaten-muster
tags: [filament, house-binding, actions, live]
requires: [03-02]
provides: [HouseGate, BoundToHouse, HouseMasterDataAccess, Ausstattung in der Oberfläche]
key-files:
  created:
    - app/Support/MasterData/HouseGate.php
    - app/Filament/Concerns/BoundToHouse.php
    - app/Filament/Concerns/HouseMasterDataAccess.php
    - app/Models/House/Amenity.php
    - app/Actions/MasterData/ListAmenities.php
    - app/Actions/MasterData/SaveAmenity.php
    - app/Filament/Resources/Amenities/
    - resources/views/errors/409.blade.php
  modified:
    - app/Http/Controllers/SwitchHouseController.php
    - lang/de/pms.php
    - lang/en/pms.php
requirements-completed: []
completed: 2026-12-08
---

# Phase 3 Plan 03: Muster für Haus-Funktionen Summary

Muster steht und ist an der Ausstattung durchgezogen (live unter `/admin/amenities`, Gruppe "Stammdaten").

## Muster für Folgepläne
- **Model:** `App\Models\House\X` mit `UsesHouseConnection` + `Auditable`; Standardwerte in `$attributes`.
- **Actions:** `List*::query($actor, $houseId)` und `Save*::handle($actor, $houseId, $data, ?$id)`; erste Zeile `HouseGate::authorize(...)`. Validierung nur in der Action (`Rule::unique(Model::class, ...)`), Transaktion `DB::connection('house')`.
- **PATCH-Regel:** mit `$id` ändern sich nur gesendete Schlüssel (`sometimes`), keine Defaults; Pivots nur bei vorhandenem Schlüssel synchronisieren (leeres Array leert); feldübergreifende Regeln gegen den zusammengeführten Stand.
- **Filament:** Resource nutzt `HouseMasterDataAccess`, `getEloquentQuery()` über die List-Action; jede Page/RelationManager `BoundToHouse`; Actions bekommen `$this->boundHouseId`; kein `->unique()`, kein Löschen (nur `is_active`), `canCreateAnother` false, zurück zur Übersicht (Panel-Einstellung); Button-Texte nie generisch ("Speichern").
- **Hauswechsel:** alter Tab bekommt 409-Seite mit Link zur Übersicht; Unter-URLs von Haus-Resources leiten beim Wechsel automatisch auf die Übersicht.

## Commits
Präfix `T03-03:`, je Task Test (rot), dann Umsetzung.

## Prüfung
Suite 761 grün, Smoke 200, Admin-Prüfung Exit 0. Keine Migration, daher kein Dump. Kein `npm run build` (409-Seite nutzt nur Klassen der 403-Seite). Oberfläche nicht im Browser angesehen.

## Deviations from Plan
- `HouseMasterDataAccess` überschreibt die `get*AuthorizationResponse()`-Methoden statt `can*`: nur so sperrt Filament 5 auch Löschen zuverlässig; `can*` leiten sich daraus ab.
- `FilamentAccessMethodsTest` nimmt Resources mit diesem Trait aus (Verhalten prüfen `AccessTest` und Architekturtest).
- 409-Seite statt Redirect (wie im Plan), Link-Ziel wird als Exception-Nachricht übergeben.
- Zusätzlich Tabellen-Aktion Aktivieren/Deaktivieren.
- INV-01 nicht als erledigt markiert: Zimmertypen folgen.

## Self-Check: PASSED
