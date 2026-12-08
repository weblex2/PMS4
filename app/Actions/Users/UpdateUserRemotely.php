<?php

namespace App\Actions\Users;

use App\Exceptions\HouseRemovalNeedsConfirmation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;

/** Teiländerung über API/MCP: nicht gesendete Werte bleiben; Passwort und Admin sind gesperrt (D-03). */
final class UpdateUserRemotely
{
    public function __construct(private readonly UpdateUser $update) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, User $user, array $data): User
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        CreateUserRemotely::assertAllowed($data);

        if (($data['confirm_house_removal'] ?? false) !== true) {
            $this->assertNoRightsLost($user, $data);
        }

        $current = $user->only(['first_name', 'name', 'email', 'locale']);

        return $this->update->handle($actor, $user, array_merge($current, Arr::except($data, 'confirm_house_removal')));
    }

    /** Ungültige Hauslisten bleiben hier unbeachtet, die Validierung in UpdateUser lehnt sie ab. */
    private function assertNoRightsLost(User $user, array $data): void
    {
        $houses = $data['houses'] ?? null;

        if (! is_array($houses) || array_filter($houses, fn ($id) => filter_var($id, FILTER_VALIDATE_INT) === false) !== []) {
            return;
        }

        $removed = array_diff($user->houses()->pluck('houses.id')->all(), array_map(intval(...), $houses));
        $affected = array_column(UpdateUser::rightsInHouses($user, $removed), 'house_id');

        if ($affected !== []) {
            throw new HouseRemovalNeedsConfirmation($affected);
        }
    }
}
