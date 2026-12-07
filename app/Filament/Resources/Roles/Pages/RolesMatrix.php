<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Actions\Rights\SetRolePermission;
use App\Filament\Resources\Roles\AccessRoleResource;
use App\Models\AccessRole;
use App\Support\Rights\PermissionCatalog;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\CheckboxColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;

/** Rechte-Matrix: Zeilen sind Rechte, Spalten Rollen; jede Zelle speichert sofort (D-15). */
class RolesMatrix extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = AccessRoleResource::class;

    protected string $view = 'filament.pages.roles-matrix';

    public static function canAccess(array $parameters = []): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public function getTitle(): string|Htmlable
    {
        return __('pms.rights_matrix.heading');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label(__('pms.role.actions.matrix_back'))->color('gray')
                ->url(AccessRoleResource::getUrl('index')),
        ];
    }

    public function table(Table $table): Table
    {
        $roles = AccessRole::query()->orderBy('name')->get();

        return $table
            ->records(fn (): array => $this->rows())
            ->columns([
                TextColumn::make('permission')->label(__('pms.user_rights.columns.right'))
                    ->state(fn (array $record): string => __("pms.permission.{$record['permission']}.label"))
                    ->description(fn (array $record): string => __("pms.permission.{$record['permission']}.helper"))
                    ->weight(FontWeight::SemiBold)
                    ->wrap(),
                ...$roles->map(fn (AccessRole $role): CheckboxColumn => $this->roleColumn($role))->all(),
            ])
            ->groups([Group::make('area')->titlePrefixedWithLabel(false)])
            ->defaultGroup('area')
            ->groupingSettingsHidden()
            ->paginated(false);
    }

    /**
     * Datensatzschlüssel ohne Punkte, sonst liest Livewire sie als Pfad.
     *
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        $granted = AccessRole::query()->get()
            ->mapWithKeys(fn (AccessRole $role): array => [$role->id => $role->permissionKeys()]);
        $rows = [];

        foreach (PermissionCatalog::grouped() as $group => $permissions) {
            foreach ($permissions as $permission) {
                $row = ['permission' => $permission, 'area' => __("pms.permission.groups.{$group}")];
                foreach ($granted as $id => $keys) {
                    $row["role_{$id}"] = in_array($permission, $keys, true);
                }
                $rows[str_replace('.', '__', $permission)] = $row;
            }
        }

        return $rows;
    }

    private function roleColumn(AccessRole $role): CheckboxColumn
    {
        return CheckboxColumn::make("role_{$role->id}")
            ->label($role->name)
            // Filament gibt Zusatzattribute unescaped aus.
            ->extraInputAttributes(fn (array $record): array => ['aria-label' => e(__('pms.rights_matrix.cell_label', [
                'right' => __("pms.permission.{$record['permission']}.label"),
                'role' => $role->name,
            ]))])
            ->disabled(fn (): bool => ! static::canAccess())
            ->updateStateUsing(fn (array $record, mixed $state): bool => $this->toggle($role, $record['permission'], (bool) $state));
    }

    /** @return bool der Zustand, den die Zelle danach zeigt */
    private function toggle(AccessRole $role, string $permission, bool $granted): bool
    {
        try {
            app(SetRolePermission::class)->handle(auth()->user(), $role, $permission, $granted);
        } catch (AuthorizationException) {
            Notification::make()->danger()
                ->title(__('pms.user_rights.notifications.denied.title'))
                ->body(__('pms.user_rights.notifications.denied.body'))
                ->send();

            return ! $granted;
        }

        Notification::make()->success()->duration(5000)
            ->title(__('pms.rights_matrix.notifications.saved.title'))
            ->body(__('pms.rights_matrix.notifications.saved.body', [
                'right' => __("pms.permission.{$permission}.label"),
                'role' => e($role->name),
                'state' => __('pms.rights_matrix.state.'.($granted ? 'allowed' : 'denied')),
            ]))
            ->send();

        return $granted;
    }
}
