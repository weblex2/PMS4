<?php

use App\Models\House;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function schemaRole(string $name): int
{
    return DB::table('access_roles')->insertGetId(['name' => $name]);
}

function schemaAssign(User $user, House $house, int $roleId): void
{
    DB::table('user_house_roles')->insert(['user_id' => $user->id, 'house_id' => $house->id, 'role_id' => $roleId]);
}

it('removes roles and exceptions only for the detached house', function () {
    $user = User::factory()->create();
    [$first, $second] = House::factory()->count(2)->create();
    $user->houses()->attach([$first->id, $second->id]);
    $role = schemaRole('Nachtdienst');

    foreach ([$first, $second] as $house) {
        schemaAssign($user, $house, $role);
        DB::table('user_house_permissions')->insert([
            'user_id' => $user->id, 'house_id' => $house->id, 'permission' => 'users.view', 'effect' => 'deny',
        ]);
    }

    $user->houses()->detach($first->id);

    foreach (['user_house_roles', 'user_house_permissions'] as $table) {
        expect(DB::table($table)->pluck('house_id')->all())->toBe([$second->id]);
    }
});

it('rejects rights rows without house membership', function () {
    $user = User::factory()->create();
    $house = House::factory()->create();

    expect(fn () => schemaAssign($user, $house, schemaRole('Nachtdienst')))->toThrow(QueryException::class);
    expect(fn () => DB::table('user_house_permissions')->insert([
        'user_id' => $user->id, 'house_id' => $house->id, 'permission' => 'users.view', 'effect' => 'allow',
    ]))->toThrow(QueryException::class);
});

it('refuses to delete an assigned role', function () {
    $user = User::factory()->create();
    $house = House::factory()->create();
    $user->houses()->attach($house->id);
    $role = schemaRole('Nachtdienst');
    schemaAssign($user, $house, $role);

    expect(fn () => DB::table('access_roles')->where('id', $role)->delete())->toThrow(QueryException::class);
});

it('removes permissions and grants in both directions with a free role', function () {
    $free = schemaRole('Frei');
    $other = schemaRole('Andere');
    DB::table('access_role_permissions')->insert(['role_id' => $free, 'permission' => 'users.view']);
    DB::table('access_role_grants')->insert([
        ['role_id' => $free, 'target_role_id' => $other, 'kind' => 'rights'],
        ['role_id' => $other, 'target_role_id' => $free, 'kind' => 'assign'],
    ]);

    DB::table('access_roles')->where('id', $free)->delete();

    expect(DB::table('access_role_permissions')->where('role_id', $free)->count())->toBe(0)
        ->and(DB::table('access_role_grants')->count())->toBe(0);
});

it('defaults new users to no admin', function () {
    $user = User::factory()->create();

    expect((int) DB::table('users')->where('id', $user->id)->value('is_admin'))->toBe(0);
});
