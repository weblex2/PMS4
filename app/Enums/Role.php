<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Reception = 'reception';
    case Housekeeping = 'housekeeping';
    case Accounting = 'accounting';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Reception => 'Rezeption',
            self::Housekeeping => 'Housekeeping',
            self::Accounting => 'Buchhaltung',
        };
    }
}
