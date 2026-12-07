<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

/** Rechte und Rollen eines Benutzers im Haus (UI-SPEC R5); Inhalt folgt in Task 2. */
class EditUserRights extends Page
{
    protected static ?string $slug = 'user-rights/{user}';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return false;
    }
}
