<?php

namespace App\Actions\Tokens;

use App\Models\Audit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/** Widerruf löscht die Zeile; die Spur bleibt im Audit. */
final class RevokeToken
{
    public function handle(User $actor, PersonalAccessToken $token): void
    {
        $isOwner = $token->tokenable_type === $actor->getMorphClass() && (int) $token->tokenable_id === $actor->id;

        if (! $actor->is_active || ! ($actor->is_admin || $isOwner)) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($token) {
            Audit::record('token_revoked', $token, ['name' => $token->name, 'user_id' => (int) $token->tokenable_id], null);

            $token->delete();
        });
    }
}
