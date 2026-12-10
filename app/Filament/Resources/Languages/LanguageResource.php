<?php

namespace App\Filament\Resources\Languages;

use App\Actions\I18n\SaveLanguage;
use App\Filament\Resources\Languages\Pages\CreateLanguage;
use App\Filament\Resources\Languages\Pages\EditLanguage;
use App\Filament\Resources\Languages\Pages\ListLanguages;
use App\Models\Language;
use App\Support\Rights\GlobalPermission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Sprachen-Verwaltung (I18N-04, D-02). Zentral, ohne Hausbezug; kein Löschen, nur is_active. */
class LanguageResource extends Resource
{
    protected static ?string $model = Language::class;

    protected static ?string $slug = 'languages';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-language';

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('pms.languages.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.languages.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.languages');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.administration');
    }

    private static function allowed(): bool
    {
        $user = auth()->user();

        return $user !== null && GlobalPermission::can($user, 'translations.manage');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::allowed();
    }

    public static function canAccess(): bool
    {
        return self::allowed();
    }

    public static function canViewAny(): bool
    {
        return self::allowed();
    }

    public static function canCreate(): bool
    {
        return self::allowed();
    }

    public static function canEdit(Model $record): bool
    {
        return self::allowed();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return Language::query();
    }

    public static function form(Schema $schema): Schema
    {
        // Format, Eindeutigkeit und "Deutsch bleibt aktiv" prüft SaveLanguage.
        return $schema->components([
            TextInput::make('code')->label(__('pms.languages.fields.code'))->required()->maxLength(5)
                ->helperText(__('pms.languages.helpers.code'))
                ->disabled(fn (string $operation): bool => $operation === 'edit')
                ->dehydrated(fn (string $operation): bool => $operation === 'create'),
            TextInput::make('name')->label(__('pms.languages.fields.name'))->required()->maxLength(100),
            Toggle::make('is_active')->label(__('pms.languages.fields.is_active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('pms.languages.fields.code'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('pms.languages.fields.name'))->searchable()->sortable(),
                TextColumn::make('is_active')->label(__('pms.common.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('id')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('toggleActive')
                    ->label(fn (Language $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize(fn (Language $record): bool => self::canEdit($record))
                    ->hidden(fn (Language $record): bool => $record->code === 'de')
                    ->action(fn (Language $record) => app(SaveLanguage::class)->handle(
                        auth()->user(), ['is_active' => ! $record->is_active], $record->id,
                    )),
            ])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLanguages::route('/'),
            'create' => CreateLanguage::route('/create'),
            'edit' => EditLanguage::route('/{record}/edit'),
        ];
    }
}
