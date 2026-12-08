---
phase: 03-stammdaten-inventar
plan: 05
subsystem: inventar
tags: [filament, actions, units, live]
requires: [03-04]
provides: [Zimmertypen, Zimmer, Units, Unit::bookable]
requirements-completed: []
completed: 2026-12-08
---

# Phase 3 Plan 05: Zimmertypen, Zimmer, Units Summary

Zimmertypen (`/admin/room-types`) und Zimmer samt Betten (`/admin/rooms`) sind live pflegbar.

## Action-Signaturen (App\Actions\Inventory, für 03-06)
- `ListRoomTypes|ListRooms|ListUnits::query(User $actor, int $houseId): Builder` (ListUnits auch mit `units.block`)
- `SaveRoomType::handle(User $actor, int $houseId, array $data, ?int $id = null): RoomType` – code, name_de, name_en, max_occupancy, is_dorm, is_active, amenity_ids
- `SaveRoom::handle(User $actor, int $houseId, array $data, ?int $id = null): Room` – number, floor, room_type_id, gender, is_active
- `AddBed::handle(User $actor, int $houseId, int $roomId, array $data): Unit` – label
- `UpdateUnit::handle(User $actor, int $houseId, int $unitId, array $data): Unit` – label, is_active (nur Betten; bei der room-Unit Validierungsfehler)
- `Unit::query()->bookable()`: Unit und Zimmer aktiv.

## Entscheidungen
- Betten als `BedsRelationManager` (nicht lazy), sichtbar bei Schlafsaal-Typ oder vorhandenen Betten.
- Zugeordnete, inzwischen inaktive Ausstattung bleibt im Formular wählbar.
- Ein inaktiver Zimmertyp wird in der Oberfläche nicht neu angeboten; die Action lehnt ihn nicht ab (nicht spezifiziert).
- Etage: -20 bis 200.

## Prüfung
Volle Suite 781 grün (als root gelaufen, danach chown inkl. storage), nach Pint-Korrektur RoomsTest erneut. Smoke 200, `03-admin-check.php` Exit 0. Keine Migration, kein Dump. Oberfläche nicht im Browser angesehen.

## Deviations from Plan
- Task 2: kein Rot-Lauf; die Umsetzung entstand zusammen mit Task 1, der Test folgte danach. Task 1 test-zuerst.
- `app/Models/House/{Room,Unit}.php` schon im Task-1-Commit (für die Betten-Prüfung), ebenso alle Sprachtexte.
- INV-Anforderungen noch nicht abgehakt: REST/MCP folgt in 03-06.

## Self-Check: PASSED
