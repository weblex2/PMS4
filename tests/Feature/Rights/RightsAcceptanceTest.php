<?php

use App\Actions\Rights\CreateRole;
use App\Actions\Rights\SetRolePermission;
use App\Actions\Rights\SetUserHouseRight;
use App\Actions\Rights\SyncUserHouseRoles;
use App\Actions\Users\SetUserAdminFlag;
use App\Filament\Resources\Roles\Pages\RolesMatrix;
use App\Models\AccessRole;
use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Abnahme-Checks der Phase 01.1 (UI-SPEC „Acceptance Checks“ 1, 2, 3, 6, 12).

beforeEach(function () {
    $this->house = House::factory()->create();
    $this->admin = User::factory()->admin()->create();
});

/** Menüeinträge aus dem gerenderten Dashboard. */
function rightsMenu(User $user): array
{
    $html = test()->actingAs($user)->get('/admin')->assertOk()->getContent();
    preg_match_all('/<span[^>]*class="[^"]*fi-sidebar-item-label[^"]*"[^>]*>(.*?)<\/span>/s', $html, $matches);

    return array_values(array_unique(array_map(fn (string $m) => trim(html_entity_decode(strip_tags($m))), $matches[1])));
}

/** Benutzer im Testhaus mit einer eigenen Rolle, die genau diese Rechte gibt. */
function memberWith(array $permissions): User
{
    $role = AccessRole::factory()->withPermissions($permissions)->create();

    return User::factory()->withRoleIn(test()->house, $role)->create();
}

it('shows admins the whole administration menu', function () {
    expect(rightsMenu($this->admin))->toEqualCanonicalizing(['Dashboard', 'Häuser', 'Benutzer', 'Rollen', 'Benutzerrechte', 'Nummernkreise', 'Sprachen', 'Übersetzungen']);
});

it('shows a user without rights only the dashboard', function () {
    expect(rightsMenu(memberWith([])))->toBe(['Dashboard']);
});

it('shows a user with only users.view the user rights and no other administration', function () {
    expect(rightsMenu(memberWith(['users.view'])))->toEqualCanonicalizing(['Dashboard', 'Benutzerrechte']);
});

it('forbids direct calls to the administration for non-admins', function (array $permissions) {
    $this->actingAs(memberWith($permissions));

    foreach (['/admin/roles', '/admin/roles/create', '/admin/roles/matrix', '/admin/houses', '/admin/users'] as $url) {
        $this->get($url)->assertForbidden();
    }
})->with([
    'no rights' => [[]],
    'all user rights' => [['users.view', 'users.rights.manage', 'users.roles.assign', 'audit.view']],
]);

it('forbids the user rights pages without users.view in the house', function () {
    $target = memberWith([]);
    $this->actingAs(memberWith(['audit.view']));

    $this->get('/admin/user-rights')->assertForbidden();
    $this->get("/admin/user-rights/{$target->id}?house={$this->house->id}")->assertForbidden();
});

it('applies a matrix change on the next request and keeps exceptions', function () {
    $reception = startRole('Rezeption');
    $plain = User::factory()->withRoleIn($this->house, $reception)->create();
    $excepted = User::factory()->withRoleIn($this->house, $reception)->create();
    app(SetUserHouseRight::class)->handle($this->admin, $excepted, $this->house->id, 'users.view', 'allow');

    $this->actingAs($plain)->get('/admin/user-rights')->assertOk();

    $this->actingAs($this->admin);
    Livewire::test(RolesMatrix::class)->call('updateTableColumnState', "role_{$reception->id}", 'users__view', false);

    $this->actingAs($plain)->get('/admin/user-rights')->assertForbidden();
    $this->actingAs($excepted)->get('/admin/user-rights')->assertOk();
    expect(DB::table('user_house_permissions')->where('user_id', $excepted->id)->value('effect'))->toBe('allow');
});

it('answers 403 when the right is revoked during a running session', function () {
    $viewer = memberWith(['users.view']);
    $target = memberWith([]);
    $url = "/admin/user-rights/{$target->id}?house={$this->house->id}";

    $this->actingAs($viewer)->get($url)->assertOk();

    app(SetUserHouseRight::class)->handle($this->admin, $viewer, $this->house->id, 'users.view', 'deny');

    $this->get($url)->assertForbidden();
    $this->get('/admin/user-rights')->assertForbidden();
});

it('writes one audit row with the acting user on the central connection', function (string $case) {
    $this->actingAs($this->admin);
    $role = AccessRole::factory()->create();
    $target = memberWith([]);
    $last = (int) Audit::query()->max('id');

    [$event, $subject] = match ($case) {
        'role' => ['created', app(CreateRole::class)->handle($this->admin, ['name' => 'Teamleitung'])],
        'right of role' => ['role_permission_set', tap($role, fn () => app(SetRolePermission::class)
            ->handle($this->admin, $role, 'audit.view', true))],
        'right of user' => ['right_set', tap($target, fn () => app(SetUserHouseRight::class)
            ->handle($this->admin, $target, $this->house->id, 'audit.view', 'allow'))],
        'assignment' => ['role_assigned', tap($target, fn () => app(SyncUserHouseRoles::class)
            ->handle($this->admin, $target, $this->house->id, [...$target->rolesInHouse($this->house->id)->pluck('access_roles.id'), $role->id]))],
        'admin flag' => ['updated', app(SetUserAdminFlag::class)->handle($this->admin, $target, true)],
    };

    $rows = Audit::on(config('database.default'))->where('id', '>', $last)->get();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->event)->toBe($event)
        ->and($rows[0]->auditable_type)->toBe($subject->getMorphClass())
        ->and((int) $rows[0]->auditable_id)->toBe($subject->id)
        ->and($rows[0]->user_id)->toBe($this->admin->id)
        ->and($rows[0]->created_at)->not->toBeNull();
})->with(['role', 'right of role', 'right of user', 'assignment', 'admin flag']);
