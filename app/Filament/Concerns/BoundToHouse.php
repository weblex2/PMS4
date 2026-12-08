<?php

namespace App\Filament\Concerns;

use App\Support\CurrentHouse;
use Livewire\Attributes\Locked;

/**
 * Pflicht für jede Page und jeden RelationManager mit Daten aus der Haus-DB:
 * das Haus kommt aus der Session, ein alter Tab würde sonst ins neue Haus schreiben.
 */
trait BoundToHouse
{
    #[Locked]
    public ?int $boundHouseId = null;

    public function mountBoundToHouse(): void
    {
        $this->boundHouseId = app(CurrentHouse::class)->house?->id;
    }

    /** Läuft vor jeder Aktion. Abbruch statt Redirect: ein Redirect würde die Aktion nicht sicher stoppen. */
    public function hydrateBoundToHouse(): void
    {
        abort_unless(
            $this->boundHouseId === app(CurrentHouse::class)->house?->id,
            409,
            // Nachricht = Ziel des Links auf der Fehlerseite.
            method_exists($this, 'getResource') ? static::getResource()::getUrl('index') : '',
        );
    }
}
