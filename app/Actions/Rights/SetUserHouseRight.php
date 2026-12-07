<?php

namespace App\Actions\Rights;

use App\Models\User;
use App\Support\Rights\PermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Persönliche Ausnahme je Haus: allow, deny oder null (wie Rolle). */
final class SetUserHouseRight
{
    public function __construct(private readonly DelegationRules $rules) {}

    public function handle(User $actor, User $target, int $houseId, string $permission, ?string $effect): void
    {
        PermissionCatalog::assertKnown($permission);
        if (! in_array($effect, [null, 'allow', 'deny'], true)) {
            throw new InvalidArgumentException("Unknown effect: {$effect}");
        }

        DB::transaction(function () use ($actor, $target, $houseId, $permission, $effect) {
            [$actor, $target] = $this->rules->lock($actor, $target);

            if ($this->rules->rightsBlocker($actor, $target, $houseId) !== null) {
                throw new AuthorizationException;
            }

            $key = ['user_id' => $target->id, 'house_id' => $houseId, 'permission' => $permission];
            $old = DB::table('user_house_permissions')->where($key)->value('effect');
            if ($old === $effect) {
                return;
            }

            if ($effect === null) {
                DB::table('user_house_permissions')->where($key)->delete();
            } elseif ($old === null) {
                DB::table('user_house_permissions')->insert($key + ['effect' => $effect, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('user_house_permissions')->where($key)->update(['effect' => $effect, 'updated_at' => now()]);
            }

            $values = ['house_id' => $houseId, 'permission' => $permission];
            $target->recordAudit(
                $effect === null ? 'right_cleared' : 'right_set',
                $values + ['effect' => $old],
                $values + ['effect' => $effect],
            );
        });
    }
}
