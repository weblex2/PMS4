<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Role;
use App\Models\House;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
    private static function isOwn(?User $record): bool
    {
        return $record !== null && $record->is(auth()->user());
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('pms.user.sections.access'))->columns(['md' => 2])->schema([
                TextInput::make('first_name')->label(__('pms.user.fields.first_name'))->required()->maxLength(255),
                TextInput::make('name')->label(__('pms.user.fields.name'))->required()->maxLength(255),
                TextInput::make('email')->label(__('pms.user.fields.email'))->email()->required()->maxLength(255),
                TextInput::make('password')->label(__('pms.user.fields.password'))
                    ->password()->revealable()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->minLength(8)
                    ->validationMessages(['min' => __('validation.custom.password.min')])
                    ->confirmed()
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? __('pms.user.helpers.password_edit') : null)
                    ->dehydrated(fn ($state): bool => filled($state)),
                TextInput::make('password_confirmation')->label(__('pms.user.fields.password_confirmation'))
                    ->password()->revealable()->dehydrated(false),
                Toggle::make('is_active')->label(__('pms.user.fields.is_active'))->default(true)
                    ->disabled(fn (?User $record): bool => self::isOwn($record))
                    ->helperText(fn (?User $record): string => self::isOwn($record)
                        ? __('pms.user.helpers.self_deactivate') : __('pms.user.helpers.is_active')),
            ]),
            Section::make(__('pms.user.sections.roles'))->schema([
                CheckboxList::make('roles')->label(__('pms.user.fields.roles'))
                    ->options(collect(Role::cases())->mapWithKeys(fn (Role $r): array => [$r->value => $r->label()])->all())
                    ->required()
                    // Gesperrte Option (eigener Admin) bleibt gültig; Selbstschutz erzwingt die Action.
                    ->in(array_map(fn (Role $r): string => $r->value, Role::cases()))
                    ->validationMessages(['required' => __('validation.custom.roles.min')])
                    ->disableOptionWhen(fn (string $value, ?User $record): bool => self::isOwn($record) && $value === Role::Admin->value)
                    ->helperText(fn (?User $record): string => self::isOwn($record)
                        ? __('pms.user.helpers.self_admin') : __('pms.user.helpers.roles')),
            ]),
            Section::make(__('pms.user.sections.houses'))->schema([
                Select::make('houses')->label(__('pms.user.fields.houses'))
                    ->multiple()->searchable()->preload()
                    ->options(fn (): array => House::query()->orderBy('name')->get()
                        ->mapWithKeys(fn (House $h): array => [
                            $h->id => $h->name.($h->is_active ? '' : ' '.__('pms.common.inactive_suffix')),
                        ])->all())
                    ->helperText(__('pms.user.helpers.houses')),
            ]),
            Section::make(__('pms.user.sections.preferences'))->schema([
                Select::make('locale')->label(__('pms.user.fields.locale'))->required()->default('de')
                    ->options(['de' => __('pms.locale.de'), 'en' => __('pms.locale.en')])
                    ->helperText(__('pms.user.helpers.locale')),
            ]),
        ]);
    }
}
