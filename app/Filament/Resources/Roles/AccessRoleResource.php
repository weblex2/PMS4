<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Pages\RolesMatrix;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Filament\Resources\Roles\Tables\RolesTable;
use App\Models\AccessRole;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Rollen-Vorlagen: ausschließlich für Admins (D-04, D-07). */
class AccessRoleResource extends Resource
{
    protected static ?string $model = AccessRole::class;

    protected static ?string $slug = 'roles';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('pms.role.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.role.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.roles');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.administration');
    }

    public static function canAccess(): bool
    {
        return self::isAdmin();
    }

    public static function canViewAny(): bool
    {
        return self::isAdmin();
    }

    public static function canCreate(): bool
    {
        return self::isAdmin();
    }

    public static function canEdit(Model $record): bool
    {
        return self::isAdmin();
    }

    public static function canDelete(Model $record): bool
    {
        return self::isAdmin();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    private static function isAdmin(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public static function form(Schema $schema): Schema
    {
        return RoleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RolesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'matrix' => RolesMatrix::route('/matrix'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
