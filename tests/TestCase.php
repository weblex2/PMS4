<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /** Läuft vor RefreshDatabase: nie eine andere DB als pms_test anfassen. */
    protected function setUpTraits()
    {
        $database = DB::connection()->getDatabaseName();

        if ($database !== 'pms_test') {
            // Keine Exception: danach liefen noch Aufräum-Hooks.
            fwrite(STDERR, "Abbruch: Tests nur gegen pms_test, verbunden wäre '{$database}'.\n");
            exit(1);
        }

        return parent::setUpTraits();
    }
}
