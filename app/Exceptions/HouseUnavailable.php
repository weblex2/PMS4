<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

/** Die Datenbank des Hauses ist nicht erreichbar. */
class HouseUnavailable extends ServiceUnavailableHttpException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(message: 'House database unavailable', previous: $previous);
    }
}
