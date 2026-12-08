<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\Users\Whoami;
use Laravel\Mcp\Server;

/** Zweite Hülle um dieselben Actions wie REST und Oberfläche. */
class PmsServer extends Server
{
    protected string $name = 'PMS';

    protected string $version = '1.0.0';

    protected string $instructions = 'Property management system for hotels and hostels. All tools act with the rights of the token user.';

    public int $defaultPaginationLength = 50;

    protected array $tools = [
        Whoami::class,
    ];
}
