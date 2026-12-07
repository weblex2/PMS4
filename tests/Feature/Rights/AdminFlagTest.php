<?php

use App\Actions\Users\AdminGuard;
use App\Actions\Users\SetUserAdminFlag;
use App\Models\Audit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function flagErrors(callable $fn): array
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

/** Akteur, dessen Modell noch „aktiver Admin“ sagt, während die DB ihn schon deaktiviert hat (Wettlauf). */
function staleAdmin(): User
{
    $actor = User::factory()->admin()->create();
    DB::table('users')->where('id', $actor->id)->update(['is_active' => false]);

    return $actor;
}

it('sets and removes the flag of another user', function () {
    $actor = User::factory()->admin()->create();
    $user = User::factory()->create();

    app(SetUserAdminFlag::class)->handle($actor, $user, true);
    expect($user->fresh()->is_admin)->toBeTrue();

    app(SetUserAdminFlag::class)->handle($actor, $user, false);
    expect($user->fresh()->is_admin)->toBeFalse();
});

it('keeps the last active admin', function () {
    $actor = staleAdmin();
    $last = User::factory()->admin()->create();

    $errors = flagErrors(fn () => app(SetUserAdminFlag::class)->handle($actor, $last, false));

    expect($errors['is_admin'][0])->toBe(__('pms.user.notifications.last_admin.body'))
        ->and($last->fresh()->is_admin)->toBeTrue();
});

it('rejects changing the own flag', function () {
    $actor = User::factory()->admin()->create();
    User::factory()->admin()->create();

    $errors = flagErrors(fn () => app(SetUserAdminFlag::class)->handle($actor, $actor, false));

    expect($errors['is_admin'][0])->toBe(__('pms.user.helpers.self_is_admin'))
        ->and($actor->fresh()->is_admin)->toBeTrue();
});

it('denies actors who are not an active admin', function (Closure $makeActor) {
    $user = User::factory()->create();

    expect(fn () => app(SetUserAdminFlag::class)->handle($makeActor(), $user, true))
        ->toThrow(AuthorizationException::class);
    expect($user->fresh()->is_admin)->toBeFalse();
})->with([
    'no admin' => [fn () => User::factory()->create()],
    'inactive admin' => [fn () => User::factory()->admin()->inactive()->create()],
]);

it('locks all active admin rows in id order including the target', function () {
    $target = User::factory()->admin()->create();
    User::factory()->admin()->create();
    DB::enableQueryLog();

    DB::transaction(fn () => AdminGuard::assertNotLastActiveAdmin($target));

    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect($queries)->toHaveCount(1)
        ->and($queries[0]['query'])->toContain('`is_admin` = ?')->toContain('`is_active` = ?')
        ->toContain('order by `id` asc')->toEndWith('for update')
        ->not->toContain('!=')->not->toContain('<>')->not->toContain('not in')
        ->and($queries[0]['bindings'])->toBe([true, true]);
});

it('audits the flag change with old, new and acting user', function () {
    $actor = User::factory()->admin()->create();
    $user = User::factory()->create();
    $this->actingAs($actor);

    app(SetUserAdminFlag::class)->handle($actor, $user, true);

    $audit = Audit::query()->where('event', 'updated')->where('auditable_id', $user->id)->latest('id')->firstOrFail();
    expect((bool) $audit->old_values['is_admin'])->toBeFalse()
        ->and((bool) $audit->new_values['is_admin'])->toBeTrue()
        ->and($audit->user_id)->toBe($actor->id);
});
