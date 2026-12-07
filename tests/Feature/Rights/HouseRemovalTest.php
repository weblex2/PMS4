<?php

use App\Actions\Users\UpdateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
});

/** Benutzer mit Rolle und Ausnahme in Haus A, Rolle in Haus B. */
function removalSetup(): array
{
    [$a, $b] = [House::factory()->create(['name' => 'Alpha']), House::factory()->create(['name' => 'Beta'])];
    $user = User::factory()
        ->withRoleIn($a, startRole('Rezeption'))
        ->withRoleIn($b, startRole('Buchhaltung'))
        ->create(['first_name' => 'Rita', 'name' => 'Muster']);
    addException($user, $a, 'audit.view', 'allow');

    return [$user, $a, $b];
}

function addException(User $user, House $house, string $permission, string $effect): void
{
    DB::table('user_house_permissions')->insert([
        'user_id' => $user->id, 'house_id' => $house->id, 'permission' => $permission, 'effect' => $effect,
    ]);
}

function rightsRows(User $user, House $house): int
{
    $where = ['user_id' => $user->id, 'house_id' => $house->id];

    return DB::table('user_house_roles')->where($where)->count()
        + DB::table('user_house_permissions')->where($where)->count();
}

function removalData(User $user, array $houses): array
{
    return [
        'first_name' => $user->first_name, 'name' => $user->name, 'email' => $user->email,
        'locale' => 'de', 'houses' => $houses,
    ];
}

function removalAudits(): int
{
    return Audit::query()->where('event', 'rights_removed')->count();
}

it('deletes the rights of the removed house only and audits the old values', function () {
    [$user, $a, $b] = removalSetup();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    app(UpdateUser::class)->handle($admin, $user, removalData($user, [$b->id]));

    $audit = Audit::query()->where('event', 'rights_removed')->sole();
    expect(rightsRows($user, $a))->toBe(0)
        ->and(rightsRows($user, $b))->toBe(1)
        ->and($audit->auditable_id)->toBe($user->id)
        ->and($audit->user_id)->toBe($admin->id)
        ->and($audit->old_values)->toEqual([
            'house_id' => $a->id,
            'role_ids' => [startRole('Rezeption')->id],
            'permissions' => ['audit.view' => 'allow'],
        ])
        ->and($audit->new_values)->toBeNull();
});

it('does not revive rights when the house is assigned again', function () {
    [$user, $a, $b] = removalSetup();
    $admin = User::factory()->admin()->create();

    app(UpdateUser::class)->handle($admin, $user, removalData($user, [$b->id]));
    app(UpdateUser::class)->handle($admin, $user, removalData($user, [$a->id, $b->id]));

    expect(rightsRows($user, $a))->toBe(0)->and(removalAudits())->toBe(1);
});

it('refuses actors that are not active admins', function (string $kind) {
    [$user, $a] = removalSetup();
    $actor = $kind === 'inactive admin'
        ? User::factory()->admin()->inactive()->create()
        : User::factory()->withRoleIn($a, startRole('Rezeption'))->create();

    expect(fn () => app(UpdateUser::class)->handle($actor, $user, removalData($user, [])))
        ->toThrow(AuthorizationException::class)
        ->and(rightsRows($user, $a))->toBe(2)
        ->and(removalAudits())->toBe(0);
})->with(['inactive admin', 'non-admin']);

it('asks for confirmation before removing a house with data', function () {
    [$user, $a, $b] = removalSetup();
    $this->actingAs(User::factory()->admin()->create());

    // call('save') entspricht dem Absenden des Formulars, auch per Enter.
    $page = Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['houses' => [$b->id]])
        ->call('save')
        ->assertActionMounted('confirmHouseRemoval')
        ->assertNotNotified('Benutzer gespeichert');

    // Modal-Inhalte rendert Filament als Partial: Texte an der Action prüfen.
    $modal = $page->instance()->getMountedAction();
    expect($modal->getModalHeading())->toBe('Zuordnung entfernen')
        ->and($modal->getModalDescription())->toBe('Rollen und Ausnahmen von „Rita Muster“ in „Alpha“ werden gelöscht. Die Änderung wird im Audit-Log protokolliert.')
        ->and($modal->getModalSubmitActionLabel())->toBe('Haus entfernen')
        ->and($modal->getModalCancelActionLabel())->toBe('Zuordnung behalten')
        ->and(rightsRows($user, $a))->toBe(2)
        ->and($user->hasHouse($a))->toBeTrue();

    $page->callMountedAction()->assertNotified('Benutzer gespeichert');

    expect(rightsRows($user, $a))->toBe(0)
        ->and($user->hasHouse($a))->toBeFalse()
        ->and(removalAudits())->toBe(1);
});

it('names several affected houses comma separated', function () {
    [$user] = removalSetup();
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['houses' => []])
        ->call('save');

    expect($page->instance()->getMountedAction()->getModalDescription())->toContain('in „Alpha, Beta“');
});

it('asks again after the confirmation was dismissed', function () {
    [$user, $a, $b] = removalSetup();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['houses' => [$b->id]])
        ->call('save')
        ->call('unmountAction')
        ->call('save')
        ->assertActionMounted('confirmHouseRemoval');

    expect(rightsRows($user, $a))->toBe(2);
});

it('saves without confirmation when the removed house has no data', function () {
    $house = House::factory()->create();
    $user = User::factory()->create();
    $user->houses()->attach($house->id);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['houses' => []])
        ->call('save')
        ->assertActionNotMounted('confirmHouseRemoval')
        ->assertNotified('Benutzer gespeichert');

    expect($user->hasHouse($house))->toBeFalse()->and(removalAudits())->toBe(0);
});
