# Spike 001 – Belegungsplan in Filament 5

Wegwerf-Probebau, ca. 1,5 h. Ziel: Ist Filament 5 für die interaktiven Teile eines Hostel-PMS (Phase 6 Gruppen-Zimmerbelegung, Phase 8 Kalender/Tagesübersicht) flexibel genug?

## Zum Ansehen
- URL: http://192.168.178.134:8091/admin/belegungsplan (Server `php artisan serve`, läuft in CT 105 aus `/var/www/pms-spike`)
- Login: `noppenbe@gmx.de` / `hotl!ne03` (alternativ `spike@example.test` / `spike1234`)
- Seeder-Reset: `cd /var/www/pms-spike && php artisan migrate:fresh --seed --seeder=SpikeSeeder` (danach beide User neu anlegen)
- Echtes Projekt `/var/www/pms` und DB `pms` blieben unberührt. Spike = Kopie mit SQLite, eigenes `git init`.

Versionen: Filament 5.12.4, Livewire 4.4.11, Laravel 13.45, PHP 8.4. Screenshots in diesem Ordner (`raster-14-31.png`, `nach-konflikt.png`; `modal-slideover.png` stammt aus einem früheren Lauf mit inzwischen behobenem Stil-Artefakt bei einem Balken).

## Aufbau
| Teil | Datei | Zeilen |
|---|---|---|
| Filament Custom Page (Livewire-Methoden, Action/Modal, Daten) | `app/Filament/Pages/Belegungsplan.php` | 113 |
| Blade (Toolbar, Raster-Gerüst, Alpine-Templates) | `resources/views/filament/pages/belegungsplan.blade.php` | 86 |
| Eigenes JS (Alpine-Komponente, Drag/Resize, Optimistic UI) | `resources/js/spike/belegungsplan.js` | 112 |
| Eigenes CSS (Raster, Balken, Sticky) | `resources/css/spike/belegungsplan.css` | 38 |
| Modelle + Migration + Seeder (nur Spike) | – | ~100 |

Datenmodell: `units` (room/bed via parent_id), `groups`, `reservations` (unit_id nullable, start inkl., end exklusiv, status, group_id). Seed: 40 Zimmer / 120 Betten, 250 Reservierungen über 31 Tage, Gruppe „Klasse 7b" (28 Pers., 4 Räume, zugewiesen), „Klasse 9a" (26 Pers., unzugewiesen).

### Technik-Entscheidung
Eigene Pointer-Events + Alpine, **keine JS-Bibliothek**: SortableJS/interact.js kennen keine Zeit-Achse (Tage-Snapping, Resize), FullCalendar Resource-Timeline ist kommerziell. Pointer Events decken Maus und Touch mit einem Code ab (`touch-action:none` auf Balken); das sind ca. 60 Zeilen JS. Asset-Einbindung über `FilamentAsset::register(Css/Js::make(...))` + `php artisan filament:assets` – kein Vite-Build nötig (Filament-Seiten kompilieren eigene Tailwind-Klassen sowieso nicht, daher Plain-CSS).

Architektur: Das Raster ist `wire:ignore` mit `wire:key` auf Start/Tage; Alpine hält den Zustand (Reservierungen als JSON, ca. 20 KB), Livewire wird nur für Persistenz benutzt:
```php
#[Renderless]
public function move(int $id, int $unitId, string $start, string $end): array
{   // ... Validierung
    if (Reservation::overlaps($unitId, $start, $end, $id))
        return ['ok' => false, 'message' => 'Überschneidung: Das Bett ist ...'];
    $r->update([...]); return ['ok' => true];
}
```
```js
async commit(id, orig, nu) {            // optimistisch, Server entscheidet
  Object.assign(r, nu); this.rebuild();
  const out = await this.$wire.move(id, nu.u, nu.s, nu.e);
  if (!out.ok) { Object.assign(r, orig); this.rebuild(); this.toast(out.message); }
}
```
Detail-Modal: Alpine ruft `$wire.mountAction('editReservation', {id})`; die Filament-`Action` (`->slideOver()->fillForm()->schema([...])->action()`) bringt Form, Validierung, Datepicker, Select, Notifications gratis. Nach dem Speichern `$this->dispatch('reservation-saved', data: ...)` → Alpine übernimmt die Zeile.

## Was funktioniert hat (headless Chromium gegen den Pi, automatisiert getestet)
- Raster 40 Zimmer / 120 Betten, aufklappbar, 14/31 Tage, Wochenenden grau, heute türkis, Summenzeile „Frei (Betten)" (sticky), Zimmerzeile mit Belegung n/Kapazität.
- Drag auf anderes Bett + anderes Datum: OK. Resize rechts/links: OK. Überschneidung → Server lehnt ab, Balken springt zurück (Stil identisch zum Vorzustand verifiziert), rote Filament-Notification.
- Klick (<5 px Bewegung) öffnet Filament-Slide-over mit Formular; Speichern prüft ebenfalls Überschneidung.
- Gruppen: Klick auf Gruppe hebt deren Balken hervor, Rest wird abgedunkelt; „Automatisch verteilen" (Greedy: Räume mit den meisten freien Betten zuerst, kein Mischen mit Einzelgästen) verteilte 26 Personen in einem Request.

## Messwerte (CT 105, 2 GB, `php artisan serve` mit 4 Workern, kein OPcache im CLI-Server, SQLite)
| Messung | Wert |
|---|---|
| Seitenaufruf 31 Tage (Navigation bis Raster sichtbar, inkl. Assets) | TTFB 176 ms, DOMContentLoaded ~1,0 s, Load ~1,05 s; Playwright-Gesamt 1,5 s |
| + „aufklappen" (120 Bettzeilen, 224 sichtbare Balken, ~3230 DOM-Knoten) | gesamt 2,0 s (31 Tage), 1,5 s (14 Tage) |
| HTML-Größe der Seite | 273 KB (unkomprimiert) |
| Verschieben, Roundtrip | 250–333 ms Server-Antwort; UI reagiert sofort (optimistisch, 0 ms gefühlt) |
| Livewire-Request `move` (renderless) | 1,45 KB hoch / 1,4 KB runter |
| Livewire-Request Modal öffnen (`mountAction`) | 1,45 KB hoch / **37 KB runter** (ganze Seite wird neu gerendert, obwohl `wire:ignore`) |
| RAM Server | PHP-Worker ~78 MB RSS; Container insgesamt 371 MB used |
| Vendor | 152 MB (Filament+Livewire) |

Hinweis: Latenz je Move hauptsächlich Boot von Laravel+Filament pro Request (nicht SQL). Mit php-fpm + OPcache erwartbar deutlich schneller; nicht gemessen.

## Wo Filament half / wo es störte
Half:
- Panel, Login, Navigation, Layout, Theme/Farbe (`Color::generatePalette('#115E59')`, `->font('Inter')`, `->darkMode(false)`) in ~5 Zeilen – passt zur UI-SPEC.
- Modal/Slide-over, Formulare, Validierung, Datepicker, Select mit Suche, Notifications, Auth: genau die CRUD-nahen Teile, die man nicht selbst bauen will. `Action`-Mount aus beliebigem JS per `$wire.mountAction(name, args)` ist elegant.
- `Width::Full` per `getMaxContentWidth()` löst die Layout-Breite sauber.
- Asset-Registrierung unkompliziert.

Störte / Reibung:
- Jede Filament-Action (Modal öffnen) rendert die Page-Komponente komplett neu: 37 KB pro Aktion. Mit `wire:ignore` geht der Zustand nicht kaputt, aber bei größeren Raster-Seiten (mehr Zeilen) wächst das. Abhilfe: Raster als Kind-Komponente oder Modal-Aktionen in eigener Page-Komponente; nicht ausprobiert.
- Tailwind-Klassen in eigenen Blades werden nicht kompiliert (Filament liefert fertiges CSS) → eigenes CSS oder eigenes Theme/Vite-Build nötig. Der Spike nutzt Plain-CSS.
- Sticky-Header/-Spalten in einem scrollenden Container innerhalb des Filament-Layouts brauchen manuelle Höhenberechnung (`calc(100vh - 17rem)`); Filaments eigene sticky Topbar ist kein Problem (z-index passte).
- Alpine-Getter sind nicht gecached → abgeleitete Daten müssen explizit gebaut werden (`rebuild()`); Stolperstein, kein Filament-Problem.
- Alpine `:style` + manuelles Inline-Style beim Draggen kollidiert (Bug im Spike gefunden/behoben: Original-Style vor Drag sichern und danach wiederherstellen).
- Filament 5 / Livewire 4: Doku und Beispiele spärlich; API (Schemas, `->schema()` statt `->form()`, `Filament\Support\Enums\Width`) musste im Quelltext nachgelesen werden.

## Bedienbarkeit
- Desktop: gut, Drag flüssig mit Maus, Resize-Griffe 9 px (etwas klein, aber gängig). Kein Auto-Scroll am Rand während des Ziehens (nicht gebaut), kein Mehrfachauswahl-Drag für Gruppen (Bonus: nur „Gruppe hervorheben" und Auto-Verteilen).
- Tablet/Touch: **nicht real getestet** (nur Pointer-Events-Design). Erwartbare Punkte: `touch-action:none` auf Balken blockiert das Scrollen, wenn man auf einem Balken beginnt (Raster scrollt nur über freie Flächen); Long-Press-Drag-Modus und größere Resize-Griffe (CSS für `pointer:coarse` ist drin: 18 px, Zeilenhöhe 38 px) sind sinnvolle Nacharbeit.

## Nicht gebaut / bekannte Lücken (Spike)
Kein Auto-Scroll beim Ziehen, kein Undo, keine Gruppen-Mehrfachverschiebung, Zimmer-Zeile zeigt nur Aggregat (kein Drag auf zugeklappte Zimmer), keine Bettenart/Geschlecht/Zimmersperren-Regeln, kein Virtualisieren (bei >300 Betten oder 90 Tagen nötig), Rechtegebung/Mandanten nicht berührt, keine Tests.

## Fazit und Empfehlung
**(a) Filament + eigene Seiten tragen das**, mit einer Auflage: Die Planungsansicht wird als eigene Filament-Custom-Page mit Alpine-Komponente gebaut, Livewire nur als dünne Persistenzschicht (renderless Methoden), Modals/Formulare weiter über Filament-Actions.

Begründung:
- Alle drei Kernrisiken (Drag/Resize, serverseitige Konfliktprüfung mit Rollback, Modal-Bearbeitung) liefen im Spike in wenigen Stunden; das Eigene (JS ~110 Zeilen, CSS ~40) ist unabhängig von Filament und würde bei (b) oder (c) genauso entstehen. Mit (c) (Inertia + Vue/React) müsste man dagegen Auth, Layout, Formulare, Tabellen, Notifications und Modals neu bauen oder zukaufen; der Gewinn ist für den Planer selbst nahe null.
- (b) bleibt als Fallback: Der Planer kann mit minimalem Aufwand aus dem Panel herausgelöst werden (die Alpine-Komponente ist Filament-frei, nur Toast und `mountAction` sind Filament-spezifisch).

Risiken:
1. Re-Render der Page bei jeder Filament-Action (37 KB, hier ok); bei größeren Häusern Raster in Kind-Komponente oder Island auslagern.
2. Skalierung: 120 Betten × 31 Tage laufen gut (3,2 k DOM-Knoten). 300+ Betten oder 90 Tage → Zeilen-Virtualisierung oder Zimmer standardmäßig zugeklappt; Reservierungsfenster serverseitig laden.
3. Touch-Bedienung muss real getestet werden (Scroll vs. Drag-Konflikt).
4. Filament 5/Livewire 4 sind neu; Minor-Updates können Internals (Action-Mount, Modal-Markup) verändern; Planner-Logik daher von Filament entkoppelt halten.
5. Eigenes CSS statt Tailwind-Klassen, sonst eigener Theme-Build (`filament:theme`) nötig.

## Aufwandsschätzung echte Umsetzung (1 Entwickler)
| Paket | Aufwand |
|---|---|
| Phase 8 Raster (Tage-Ansicht, 14/31, Sticky, Summenzeile, Filter, Zimmer-Typen) | 3–4 PT |
| Drag/Resize inkl. Auto-Scroll, Touch/Long-Press, Undo, Tastatur, Konfliktregeln (Zimmersperren, Geschlecht, Mindestaufenthalt) | 4–5 PT |
| Detail-Slide-over, Bearbeiten, Neuanlage per Klick auf freie Zelle, Storno | 2–3 PT |
| Phase 6 Gruppen: Gruppenmodell, Kontingent, Zuweisung per Greedy + manuelle Korrektur, Mehrfachverschiebung, Hervorhebung | 4–6 PT |
| Performance (Fenster-Laden, Index, ggf. Virtualisierung), Tests (Feature + Browser/Pest), UI-Feinschliff | 3–4 PT |
| Summe | **ca. 16–22 PT** |
