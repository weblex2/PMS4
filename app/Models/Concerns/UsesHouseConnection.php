<?php

namespace App\Models\Concerns;

/** Modelle der Haus-DB (Verbindung `house`, Datenbank pro Haus). */
trait UsesHouseConnection
{
    public function getConnectionName(): ?string
    {
        return 'house';
    }
}
