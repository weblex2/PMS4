<?php

namespace App\Support\MasterData;

/** Feste Mengeneinheiten für Artikel (D-22). */
enum ArticleUnit: string
{
    case Piece = 'piece';
    case Night = 'night';
    case Person = 'person';
    case PersonNight = 'person_night';
    case Day = 'day';
    case Hour = 'hour';
    case Flat = 'flat';

    public function label(): string
    {
        return __('pms.article.units.'.$this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $unit) => $unit->label(), self::cases()));
    }
}
