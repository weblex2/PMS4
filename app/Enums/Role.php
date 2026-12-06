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
        return __('pms.roles.'.$this->value);
    }
}
