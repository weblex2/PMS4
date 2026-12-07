<?php

use App\Actions\Houses\AccessibleHouses;
use App\Actions\Users\AdminGuard;
use App\Actions\Users\CreateUser;
use App\Actions\Users\SetUserActive;
use App\Actions\Users\SetUserAdminFlag;
use App\Actions\Users\UpdateUser;
use App\Filament\Resources\Houses\HouseResource;
use App\Filament\Resources\Users\Pages\CreateUser as CreateUserPage;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\House;
use App\Models\Audit;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
});

/** Alt-Zuordnung direkt in den Spatie-Tabellen (bestehen bis Plan 14). */
function giveLegacyAdminRole(User $user): void
{
    $roleId = DB::table('roles')->insertGetId(['name' => 'admin', 'guard_name' => 'web']);
    DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => User::class, 'model_id' => $user->id]);
}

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

function updateData(User $user, array $data = []): array
{
    return array_merge([
        'first_name' => $user->first_name, 'name' => $user->name, 'email' => $user->email,
        'locale' => 'de', 'houses' => [],
    ], $data);
}

function newAdminData(): array
{
    return [
        'first_name' => 'Neu', 'name' => 'Admin', 'email' => 'neu@example.test',
        'password' => 'geheim1234', 'password_confirmation' => 'geheim1234', 'is_admin' => true,
    ];
}

it('sets the flag on create and update only when it is passed', function () {
    $actor = User::factory()->admin()->create();

    $user = app(CreateUser::class)->handle($actor, newAdminData());
    expect($user->fresh()->is_admin)->toBeTrue()
        ->and(DB::table('user_house_roles')->where('user_id', $user->id)->count())->toBe(0);

    app(UpdateUser::class)->handle($actor, $user, updateData($user));
    expect($user->fresh()->is_admin)->toBeTrue();

    app(UpdateUser::class)->handle($actor, $user, updateData($user, ['is_admin' => false]));
    expect($user->fresh()->is_admin)->toBeFalse();

    app(UpdateUser::class)->handle($actor, $user, updateData($user, ['is_admin' => true]));
    expect($user->fresh()->is_admin)->toBeTrue();
});

it('denies create for actors who are not an active admin', function (Closure $makeActor) {
    $actor = $makeActor();

    expect(fn () => app(CreateUser::class)->handle($actor, newAdminData()))->toThrow(AuthorizationException::class);
    expect(User::query()->where('email', 'neu@example.test')->exists())->toBeFalse();
})->with([
    'no admin' => [fn () => User::factory()->create()],
    'inactive admin' => [fn () => User::factory()->admin()->inactive()->create()],
]);

it('does not deactivate or demote the last active admin', function (Closure $change) {
    $actor = staleAdmin();
    $last = User::factory()->admin()->create(['name' => 'Letzte']);

    $errors = flagErrors(fn () => $change($actor, $last));

    expect($errors['is_admin'][0])->toBe(__('pms.user.notifications.last_admin.body'))
        ->and($last->fresh()->is_active)->toBeTrue()
        ->and($last->fresh()->is_admin)->toBeTrue()
        ->and($last->fresh()->name)->toBe('Letzte');
})->with([
    'SetUserActive' => [fn (User $a, User $u) => app(SetUserActive::class)->handle($a, $u, false)],
    'UpdateUser deactivate' => [fn (User $a, User $u) => app(UpdateUser::class)
        ->handle($a, $u, updateData($u, ['is_active' => false, 'name' => 'Anders']))],
    'UpdateUser flag removal' => [fn (User $a, User $u) => app(UpdateUser::class)
        ->handle($a, $u, updateData($u, ['is_admin' => false, 'name' => 'Anders']))],
]);

it('locks the admin rows before writing the user on update', function () {
    $actor = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    DB::enableQueryLog();

    app(UpdateUser::class)->handle($actor, $other, updateData($other, ['is_active' => false]));

    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    $lock = $queries->search(fn ($q) => str_ends_with($q, 'for update'));
    $write = $queries->search(fn ($q) => str_starts_with($q, 'update `users`'));
    expect($lock)->not->toBeFalse()->and($lock)->toBeLessThan($write);
});

it('treats a user with only the flag as admin everywhere', function () {
    $user = User::factory()->create();
    $user->forceFill(['is_admin' => true])->save();
    $this->actingAs($user);

    expect(UserResource::canViewAny())->toBeTrue()
        ->and(UserResource::canCreate())->toBeTrue()
        ->and(UserResource::canEdit($user))->toBeTrue()
        ->and(HouseResource::canViewAny())->toBeTrue()
        ->and(HouseResource::canCreate())->toBeTrue();
    $this->get('/admin')->assertOk()
        ->assertSee(__('pms.switcher.none_exist'))
        ->assertSee(__('pms.dashboard.no_house.admin_heading'));

    $house = House::factory()->create();
    expect(app(AccessibleHouses::class)->forUser($user)->modelKeys())->toBe([$house->id])
        ->and(app(AccessibleHouses::class)->canAccess($user, $house))->toBeTrue();
});

it('does not treat a user with only the spatie role as admin', function () {
    $user = User::factory()->create();
    giveLegacyAdminRole($user);
    $this->actingAs($user);

    expect(UserResource::canViewAny())->toBeFalse()
        ->and(HouseResource::canViewAny())->toBeFalse();
    $this->get('/admin')->assertOk()
        ->assertSee(__('pms.switcher.none_assigned'))
        ->assertDontSee(__('pms.dashboard.no_house.admin_heading'));

    $house = House::factory()->create();
    expect(app(AccessibleHouses::class)->forUser($user))->toBeEmpty()
        ->and(app(AccessibleHouses::class)->canAccess($user, $house))->toBeFalse();
});

it('lets an admin set and remove the flag of another user in the form', function () {
    $user = User::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    foreach ([true, false] as $value) {
        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['is_admin' => $value])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($user->fresh()->is_admin)->toBe($value);
    }
});

it('creates an admin without any role in the form', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateUserPage::class)
        ->fillForm(['first_name' => 'Neu', 'name' => 'Admin', 'email' => 'neu@example.test',
            'password' => 'geheim1234', 'password_confirmation' => 'geheim1234', 'is_admin' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::query()->where('email', 'neu@example.test')->firstOrFail()->is_admin)->toBeTrue();
});

it('ignores a manipulated own flag', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->assertFormFieldIsDisabled('is_admin')
        ->set('data.is_admin', false)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($admin->fresh()->is_admin)->toBeTrue();
});

it('shows a danger notification when the form would remove the last admin', function (array $change) {
    $actor = staleAdmin();
    $last = User::factory()->admin()->create(['name' => 'Letzte']);
    $this->actingAs($actor);

    Livewire::test(EditUser::class, ['record' => $last->getRouteKey()])
        ->fillForm($change + ['name' => 'Anders'])
        ->call('save')
        ->assertNotified(__('pms.user.notifications.last_admin.title'))
        ->assertNotNotified(__('pms.user.notifications.saved.title'));

    expect($last->fresh()->is_admin)->toBeTrue()
        ->and($last->fresh()->is_active)->toBeTrue()
        ->and($last->fresh()->name)->toBe('Letzte');
})->with(['flag' => [['is_admin' => false]], 'active' => [['is_active' => false]]]);

it('shows a danger notification when the table would deactivate the last admin', function () {
    $actor = staleAdmin();
    $last = User::factory()->admin()->create();
    $this->actingAs($actor);

    Livewire::test(ListUsers::class)
        ->callTableAction('deactivate', $last)
        ->assertNotified(__('pms.user.notifications.last_admin.title'));

    expect($last->fresh()->is_active)->toBeTrue();
});

it('has an administrator column and ternary filter', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    $this->actingAs($admin);

    Livewire::test(ListUsers::class)
        ->assertTableColumnStateSet('is_admin', true, $admin)
        ->assertTableColumnStateSet('is_admin', false, $user)
        ->filterTable('is_admin', true)
        ->assertCanSeeTableRecords([$admin])
        ->assertCanNotSeeTableRecords([$user])
        ->filterTable('is_admin', false)
        ->assertCanSeeTableRecords([$user])
        ->assertCanNotSeeTableRecords([$admin]);
});

// Bestandsadmins haben bis Plan 14 noch Alt-Zeilen in den Spatie-Tabellen.
it('lists and saves a user who still has the legacy spatie admin role', function () {
    $admin = User::factory()->admin()->create();
    giveLegacyAdminRole($admin);
    $this->actingAs($admin);

    $this->get('/admin/users')->assertOk();
    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($admin->fresh()->is_admin)->toBeTrue();
});

it('writes is_admin only in SetUserAdminFlag', function () {
    $writers = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = file_get_contents($file->getPathname());
        if (preg_match('/->is_admin\s*=(?!=)|(?:fill|forceFill|create|forceCreate|update|insert|upsert|setAttribute)\s*\(\s*\[?[^\])]*[\'"]is_admin[\'"]/i', $source)) {
            $writers[] = $file->getFilename();
        }
    }

    expect($writers)->toBe(['SetUserAdminFlag.php'])
        ->and((new User)->isFillable('is_admin'))->toBeFalse();
});
