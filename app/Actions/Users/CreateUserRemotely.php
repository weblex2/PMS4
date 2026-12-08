<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Benutzer anlegen über API/MCP: ohne Passwortvorgabe und ohne Admin-Kennzeichen (D-03). */
final class CreateUserRemotely
{
    private const FORBIDDEN = ['password', 'password_confirmation', 'is_admin'];

    public function __construct(private readonly CreateUser $create) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data): User
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        self::assertAllowed($data);

        // Nirgends ausgegeben: Anmelden geht erst, wenn ein Admin in der Oberfläche ein Passwort setzt.
        $password = Str::password(40);

        return $this->create->handle($actor, ['password' => $password, 'password_confirmation' => $password] + $data);
    }

    /** @param array<string, mixed> $data */
    public static function assertAllowed(array $data): void
    {
        $present = array_intersect(self::FORBIDDEN, array_keys($data));

        if ($present !== []) {
            throw ValidationException::withMessages(collect($present)->mapWithKeys(
                fn (string $field) => [$field => __('validation.prohibited', ['attribute' => $field])]
            )->all());
        }
    }
}
