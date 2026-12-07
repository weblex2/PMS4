<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Mindestens ein aktiver Administrator bleibt (D-09). */
final class AdminGuard
{
    /**
     * Nur innerhalb einer Transaktion und als erster sperrender Zugriff auf users aufrufen.
     * Gesperrt werden alle aktiven Admins samt Ziel in fester Reihenfolge; würde jede Transaktion
     * nur die jeweils andere Zeile sperren, könnten sich zwei Admins gleichzeitig deaktivieren.
     */
    public static function assertNotLastActiveAdmin(User $target): void
    {
        $admins = User::query()
            ->where('is_admin', true)
            ->where('is_active', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($admins->reject(fn ($id) => (int) $id === (int) $target->getKey())->isEmpty()) {
            throw ValidationException::withMessages(['is_admin' => __('pms.user.notifications.last_admin.body')]);
        }
    }
}
