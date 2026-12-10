<?php

namespace App\Actions\I18n;

use App\Models\Language;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;

/** Alle Sprachen (aktive und deaktivierte) für Sprachwahl und Pflege; jeder aktive Benutzer darf lesen. */
final class ListLanguages
{
    /** @return Collection<int, Language> */
    public function handle(User $actor): Collection
    {
        if (! $actor->is_active) {
            throw new AuthorizationException;
        }

        return Language::query()->orderBy('id')->get();
    }
}
