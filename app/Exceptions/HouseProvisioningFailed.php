<?php

namespace App\Exceptions;

use App\Models\House;
use RuntimeException;
use Throwable;

class HouseProvisioningFailed extends RuntimeException
{
    public function __construct(public readonly House $house, ?Throwable $previous = null)
    {
        parent::__construct('Provisioning of the house database failed; the house was set inactive.', 0, $previous);
    }
}
