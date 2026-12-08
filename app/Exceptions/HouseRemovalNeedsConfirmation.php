<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Der Hausentzug würde Rollen oder Ausnahmen löschen und ist nicht bestätigt. */
class HouseRemovalNeedsConfirmation extends ConflictHttpException
{
    /** @param list<int> $houseIds */
    public function __construct(public readonly array $houseIds)
    {
        parent::__construct('Removing these houses deletes roles or exceptions; confirm_house_removal is required.');
    }
}
