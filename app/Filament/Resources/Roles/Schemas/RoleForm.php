<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Models\AccessRole;
use App\Support\Rights\PermissionCatalog;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class RoleForm
{
    /**
     * Rechte nach Bereich, so wie das Formular sie hält (`permissions.<bereich>`).
     *
     * @param  list<string>  $permissions
     * @return array<string, list<string>>
     */
    public static function groupPermissions(array $permissions): array
    {
        return array_map(
            fn (array $keys): array => array_values(array_intersect($keys, $permissions)),
            PermissionCatalog::grouped(),
        );
    }

    /**
     * Formulardaten in die flache Liste der Actions übersetzen.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toActionData(array $data): array
    {
        $data['permissions'] = array_merge([], ...array_values($data['permissions'] ?? []));

        return $data;
    }

    /** @return array<int, string> */
    private static function roleOptions(): array
    {
        return AccessRole::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('pms.role.sections.name'))->columns(['md' => 2])->schema([
                TextInput::make('name')->label(__('pms.role.fields.name'))->required()->trim()->maxLength(50)
                    ->validationMessages(['max' => __('validation.custom.role.name.max')])
                    ->helperText(__('pms.role.helpers.name')),
                Select::make('copy_from')->label(__('pms.role.fields.copy_from'))
                    ->options(fn (): array => self::roleOptions())
                    ->visibleOn('create')
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $keys = AccessRole::query()->find($state)?->permissionKeys() ?? [];
                        foreach (self::groupPermissions($keys) as $group => $selected) {
                            $set("permissions.{$group}", $selected);
                        }
                    })
                    ->helperText(__('pms.role.helpers.copy_from')),
            ]),
            Section::make(__('pms.role.sections.rights'))->columns(['md' => 2])->schema(
                collect(PermissionCatalog::grouped())->map(
                    fn (array $keys, string $group): CheckboxList => CheckboxList::make("permissions.{$group}")
                        ->label(__("pms.permission.groups.{$group}"))
                        ->options(collect($keys)->mapWithKeys(fn (string $key): array => [$key => __("pms.permission.{$key}.label")])->all())
                        ->descriptions(collect($keys)->mapWithKeys(fn (string $key): array => [$key => __("pms.permission.{$key}.helper")])->all())
                        ->default([]),
                )->values()->all(),
            ),
            Section::make(__('pms.role.sections.delegation'))
                ->description(__('pms.role.sections.delegation_description'))
                ->columns(['md' => 2])
                ->schema([
                    Select::make('grants_rights')->label(__('pms.role.fields.grants_rights'))
                        ->multiple()->searchable()->preload()
                        ->options(fn (): array => self::roleOptions())
                        ->helperText(__('pms.role.helpers.grants_rights')),
                    Select::make('grants_assign')->label(__('pms.role.fields.grants_assign'))
                        ->multiple()->searchable()->preload()
                        ->options(fn (): array => self::roleOptions())
                        ->helperText(__('pms.role.helpers.grants_assign')),
                ]),
        ]);
    }
}
