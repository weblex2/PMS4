<?php

namespace App\Filament\Pages;

use App\Actions\Rights\DelegationRules;
use App\Actions\Rights\SetUserHouseRight;
use App\Actions\Rights\SyncUserHouseRoles;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use App\Support\Rights\PermissionCatalog;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

/**
 * Rechte und Rollen eines Benutzers im Haus (UI-SPEC R5, D-14).
 * Alle Formularwerte sind untrusted; geprüft wird in den Actions.
 */
class EditUserRights extends Page
{
    protected static ?string $slug = 'user-rights/{user}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.edit-user-rights';

    #[Locked]
    public int $houseId = 0;

    #[Locked]
    public int $userId = 0;

    /** @var array<string, mixed> */
    public array $rolesData = [];

    /** @var array<string, mixed> Feldname (ohne Punkte) => role|allow|deny */
    public array $rightsData = [];

    /** @var list<string> Stand beim Laden bzw. letzten Speichern */
    #[Locked]
    public array $loadedRoles = [];

    /** @var array<string, string> */
    #[Locked]
    public array $loadedRights = [];

    /** @var array<string, array{effect: ?string, roles: list<string>, allowed: bool}>|null */
    private ?array $explained = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) $user?->is_active
            && ($user->is_admin || UserRights::viewableHouses($user)->isNotEmpty());
    }

    public function mount(string $user): void
    {
        $this->houseId = (int) filter_var(request()->query('house'), FILTER_VALIDATE_INT);
        $this->userId = (int) filter_var($user, FILTER_VALIDATE_INT);
        $this->authorizeTarget();

        $this->fillRoles();
        $this->fillRights();
    }

    public function hydrate(): void
    {
        $this->authorizeTarget();
    }

    public function getTitle(): string|Htmlable
    {
        return __('pms.user_rights.edit_heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('pms.user_rights.edit_subheading', [
            'name' => $this->target()->getFilamentName(),
            'house' => House::query()->findOrFail($this->houseId)->name,
        ]);
    }

    public function rolesForm(Schema $schema): Schema
    {
        $options = AccessRole::query()->orderBy('name')->pluck('name', 'id')->all();
        $assignable = $this->assignableRoleIds();
        $locked = array_diff(array_keys($options), $assignable);

        return $schema->statePath('rolesData')->components([
            Section::make(__('pms.user_rights.sections.roles'))
                ->description(__('pms.user_rights.helpers.roles'))
                ->schema([
                    CheckboxList::make('roles')
                        ->hiddenLabel()
                        ->options($options)
                        ->descriptions(array_fill_keys($locked, __('pms.user_rights.helpers.role_locked')))
                        ->disableOptionWhen(fn (string $value): bool => ! in_array((int) $value, $assignable, true))
                        ->disabled($assignable === [])
                        ->live(),
                ]),
        ]);
    }

    public function rightsForm(Schema $schema): Schema
    {
        $disabled = $this->rightsBlocker() !== null;
        $sections = [];

        foreach (PermissionCatalog::grouped() as $group => $permissions) {
            $sections[] = Section::make(__("pms.permission.groups.{$group}"))
                ->schema(array_map(fn (string $key): Group => $this->rightRow($key, $disabled), $permissions));
        }

        return $schema->statePath('rightsData')->components($sections);
    }

    private function rightRow(string $key, bool $disabled): Group
    {
        $stored = fn (): array => $this->explained()[$key];

        return Group::make([
            ToggleButtons::make($this->field($key))
                ->label(__("pms.permission.{$key}.label"))
                ->helperText(__("pms.permission.{$key}.helper"))
                ->options([
                    'role' => __('pms.user_rights.option.role'),
                    'allow' => __('pms.user_rights.option.allow'),
                    'deny' => __('pms.user_rights.option.deny'),
                ])
                ->required()
                ->inline()
                ->grouped()
                ->disabled($disabled)
                ->extraAttributes(['class' => 'max-lg:[&_.fi-btn]:min-h-11'])
                ->live(),
            Text::make(fn (): string => $this->resultLabel($key))
                ->badge()
                ->color(fn (): string => $this->result($key) ? 'success' : 'gray')
                ->icon(fn (): ?string => $this->result($key) ? 'heroicon-m-check' : null),
            Text::make(__('pms.user_rights.badges.exception'))
                ->badge()
                ->color('warning')
                ->visible(fn (): bool => $stored()['effect'] !== null),
            Text::make(fn (): string => $this->origin($stored())),
        ]);
    }

    /** Ergebnis der aktuellen Auswahl (live); die Herkunft zeigt dagegen den gespeicherten Stand. */
    public function resultLabel(string $permission): string
    {
        return __('pms.user_rights.result.'.($this->result($permission) ? 'allowed' : 'denied'));
    }

    private function result(string $permission): bool
    {
        return match ($this->rightsData[$this->field($permission)] ?? null) {
            'allow' => true,
            'deny' => false,
            default => ($this->explained()[$permission]['roles'] ?? []) !== [],
        };
    }

    /** @param  array{effect: ?string, roles: list<string>}  $right */
    private function origin(array $right): string
    {
        $roles = ['roles' => implode(', ', $right['roles'])];

        return match (true) {
            $right['effect'] === 'deny' && $right['roles'] !== [] => __('pms.user_rights.origin.deny_over', $roles),
            $right['effect'] === 'deny' => __('pms.user_rights.origin.deny'),
            $right['effect'] === 'allow' => __('pms.user_rights.origin.allow'),
            $right['roles'] !== [] => __('pms.user_rights.origin.role', $roles),
            default => __('pms.user_rights.origin.none'),
        };
    }

    public function saveRoles(): void
    {
        $this->authorizeTarget();
        $target = $this->target();

        try {
            $selected = $this->rolesData['roles'] ?? [];
            if (! is_array($selected)) {
                throw new AuthorizationException;
            }

            // Deaktivierte Optionen kommen nicht zuverlässig mit: vorhandene, nicht zuweisbare Rollen bleiben.
            $keep = array_diff(
                app(EffectivePermissions::class)->roleIds($target, $this->houseId),
                $this->assignableRoleIds(),
            );

            app(SyncUserHouseRoles::class)->handle(auth()->user(), $target, $this->houseId, [...array_values($selected), ...$keep]);
        } catch (AuthorizationException) {
            $this->deny();

            return;
        }

        $this->explained = null;
        $this->fillRoles();
        $this->notifySaved('roles_saved');

        if ($this->rightsData == $this->loadedRights) {
            $this->backToList();
        }
    }

    public function saveRights(): void
    {
        $this->authorizeTarget();
        $target = $this->target();

        try {
            if ($this->rightsBlocker() !== null || array_diff_key($this->rightsData, $this->loadedRights) !== []) {
                throw new AuthorizationException;
            }

            // Erst alles prüfen, dann schreiben.
            foreach ($this->rightsData as $value) {
                if (! in_array($value, ['role', 'allow', 'deny'], true)) {
                    throw new AuthorizationException;
                }
            }

            foreach (PermissionCatalog::keys() as $key) {
                $field = $this->field($key);
                $value = $this->rightsData[$field] ?? $this->loadedRights[$field];

                if ($value !== $this->loadedRights[$field]) {
                    app(SetUserHouseRight::class)->handle(
                        auth()->user(), $target, $this->houseId, $key, $value === 'role' ? null : $value,
                    );
                }
            }
        } catch (AuthorizationException) {
            $this->deny();

            return;
        }

        $this->explained = null;
        $this->fillRights();
        $this->notifySaved('rights_saved');

        if ($this->sorted($this->rolesData['roles'] ?? []) === $this->sorted($this->loadedRoles)) {
            $this->backToList();
        }
    }

    /** Ungespeicherte Änderungen im anderen Abschnitt sollen nicht verloren gehen. */
    private function backToList(): void
    {
        $this->redirect(UserRights::getUrl(['house' => $this->houseId]));
    }

    protected function getViewData(): array
    {
        $actor = auth()->user();
        $isAdminTarget = $this->target()->is_admin;
        $isSelf = $actor->id === $this->userId;
        $blocker = $this->rightsBlocker();

        // Reihenfolge wie in der Tabelle der UI-SPEC.
        $callouts = match (true) {
            $isAdminTarget => ['admin'],
            $isSelf => ['self'],
            in_array($blocker, ['no_roles', 'not_manageable'], true) => [$blocker],
            ! $actor->is_admin && $blocker === null => ['escalation'],
            default => [],
        };

        return [
            'isAdminTarget' => $isAdminTarget,
            'callouts' => $callouts,
            'canSaveRoles' => $this->assignableRoleIds() !== [],
            'canSaveRights' => $blocker === null,
            'rolesDirty' => $this->sorted($this->rolesData['roles'] ?? []) !== $this->sorted($this->loadedRoles),
            'rightsDirty' => $this->rightsData != $this->loadedRights,
        ];
    }

    /** Haus und Ziel prüfen: beim Aufruf, bei jeder Folgeanfrage und vor jedem Speichern (D-07). */
    private function authorizeTarget(): void
    {
        $actor = auth()->user();

        abort_unless($actor && UserRights::viewableHouses($actor)->contains('id', $this->houseId), 403);

        $target = User::query()->find($this->userId);

        abort_unless($target && $target->hasHouse($this->houseId) && ($actor->is_admin || ! $target->is_admin), 403);
    }

    private function target(): User
    {
        return User::query()->findOrFail($this->userId);
    }

    private function rightsBlocker(): ?string
    {
        return app(DelegationRules::class)->rightsBlocker(auth()->user(), $this->target(), $this->houseId);
    }

    /** @return list<int> */
    private function assignableRoleIds(): array
    {
        return app(DelegationRules::class)->assignableRoleIds(auth()->user(), $this->target(), $this->houseId);
    }

    /** @return array<string, array{effect: ?string, roles: list<string>, allowed: bool}> */
    private function explained(): array
    {
        return $this->explained ??= app(EffectivePermissions::class)->explain($this->target(), $this->houseId);
    }

    private function fillRoles(): void
    {
        $this->loadedRoles = array_map('strval', app(EffectivePermissions::class)->roleIds($this->target(), $this->houseId));
        $this->rolesData = ['roles' => $this->loadedRoles];
    }

    private function fillRights(): void
    {
        $this->loadedRights = [];
        foreach ($this->explained() as $key => $right) {
            $this->loadedRights[$this->field($key)] = $right['effect'] ?? 'role';
        }
        $this->rightsData = $this->loadedRights;
    }

    /** Feldnamen ohne Punkte, sonst liest Livewire sie als Pfad. */
    private function field(string $permission): string
    {
        return str_replace('.', '__', $permission);
    }

    /** @return list<string> */
    private function sorted(mixed $ids): array
    {
        $ids = array_map('strval', array_filter((array) $ids, 'is_scalar'));
        sort($ids);

        return $ids;
    }

    /** Einheitliche Meldung ohne Rechteinhalte; das Formular zeigt wieder den gespeicherten Stand. */
    private function deny(): void
    {
        $this->explained = null;
        $this->fillRoles();
        $this->fillRights();

        Notification::make()->danger()
            ->title(__('pms.user_rights.notifications.denied.title'))
            ->body(__('pms.user_rights.notifications.denied.body'))
            ->send();
    }

    private function notifySaved(string $key): void
    {
        Notification::make()->success()
            ->title(__("pms.user_rights.notifications.{$key}.title"))
            ->body(__('pms.user_rights.notifications.saved.body'))
            ->send();
    }
}
