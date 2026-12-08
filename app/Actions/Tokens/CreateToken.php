<?php

namespace App\Actions\Tokens;

use App\Models\Audit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\NewAccessToken;

/** Nur für die Oberfläche: API und MCP dürfen keine Tokens erstellen (D-03). */
final class CreateToken
{
    public function handle(User $actor, User $user, string $name): NewAccessToken
    {
        if (! $actor->is_active || ! ($actor->is_admin || $actor->is($user))) {
            throw new AuthorizationException;
        }

        Validator::make(
            ['name' => trim($name)],
            ['name' => ['required', 'string', 'max:100']],
            attributes: ['name' => __('pms.api_token.fields.name')],
        )->validate();

        return DB::transaction(function () use ($user, $name) {
            // Ohne Ablaufdatum (D-02).
            $token = $user->createToken(trim($name));

            Audit::record('token_created', $token->accessToken, null, ['name' => trim($name), 'user_id' => $user->id]);

            return $token;
        });
    }
}
