<?php

namespace App\Actions\Houses;

use Illuminate\Validation\ValidationException;

/** Was API und MCP bei Häusern nicht annehmen: das Logo (D-07). */
final class RemoteHouseInput
{
    private const FORBIDDEN = ['logo_path', 'logo'];

    /** @param array<string, mixed> $data */
    public static function assertAllowed(array $data): void
    {
        $present = array_intersect(self::FORBIDDEN, array_keys($data));

        if ($present !== []) {
            throw ValidationException::withMessages(array_fill_keys($present, __('validation.prohibited', ['attribute' => 'logo'])));
        }
    }
}
