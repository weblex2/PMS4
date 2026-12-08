<?php

namespace App\Mcp\Tools;

/** Blendet Admin-Tools aus. Nur Komfort: das Recht prüfen die Actions selbst. */
trait AdminOnly
{
    public function shouldRegister(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }
}
