<?php

namespace App\Filament\Resources\ArticleGroups;

use App\Actions\MasterData\ListArticleGroups as ListArticleGroupsAction;
use App\Actions\MasterData\SaveArticleGroup;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\ArticleGroups\Pages\CreateArticleGroup;
use App\Filament\Resources\ArticleGroups\Pages\EditArticleGroup;
use App\Filament\Resources\ArticleGroups\Pages\ListArticleGroups;
use App\Models\House\ArticleGroup;
use App\Support\CurrentHouse;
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

class ArticleGroupResource extends Resource
{
    use HouseMasterDataAccess;

    protected static ?string $model = ArticleGroup::class;

    protected static ?string $slug = 'article-groups';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    protected static ?int $navigationSort = 55;

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record?->localizedName();
    }

    public static function getModelLabel(): string
    {
        return __('pms.article_group.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.article_group.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.article_groups');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.master_data');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ListArticleGroupsAction::class)->query(auth()->user(), (int) app(CurrentHouse::class)->house?->id);
    }

    public static function form(Schema $schema): Schema
    {
        // Eindeutigkeit prüft die Action, nicht Filament.
        return $schema->components([
            TextInput::make('name_de')->label(__('pms.common.name_de'))->required()->maxLength(255),
            TextInput::make('name_en')->label(__('pms.common.name_en'))->required()->maxLength(255),
            Toggle::make('is_active')->label(__('pms.common.active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('pms.article_group.fields.name'))
                    ->state(fn (ArticleGroup $record): string => $record->localizedName())
                    ->searchable(['name_de', 'name_en'])
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('name_'.(app()->getLocale() === 'en' ? 'en' : 'de'), $direction)),
                TextColumn::make('is_active')->label(__('pms.common.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('name_de')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('toggleActive')
                    ->label(fn (ArticleGroup $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize(fn (ArticleGroup $record): bool => self::canEdit($record))
                    ->action(fn (ArticleGroup $record, ListArticleGroups $livewire) => app(SaveArticleGroup::class)->handle(
                        auth()->user(), $livewire->boundHouseId, ['is_active' => ! $record->is_active], $record->id,
                    )),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-folder')
            ->emptyStateHeading(__('pms.article_group.empty.heading'))
            ->emptyStateDescription(__('pms.article_group.empty.body'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArticleGroups::route('/'),
            'create' => CreateArticleGroup::route('/create'),
            'edit' => EditArticleGroup::route('/{record}/edit'),
        ];
    }
}
