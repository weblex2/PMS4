<?php

namespace App\Filament\Resources\Articles;

use App\Actions\MasterData\ListArticles as ListArticlesAction;
use App\Actions\MasterData\SaveArticle;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Pages\ListArticles;
use App\Models\House\Article;
use App\Models\House\ArticleGroup;
use App\Models\House\TaxRate;
use App\Support\CurrentHouse;
use App\Support\MasterData\ArticleUnit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ArticleResource extends Resource
{
    use HouseMasterDataAccess;

    protected static ?string $model = Article::class;

    protected static ?string $slug = 'articles';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 60;

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record?->localizedName();
    }

    public static function getModelLabel(): string
    {
        return __('pms.article.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.article.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.articles');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.master_data');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ListArticlesAction::class)->query(auth()->user(), (int) app(CurrentHouse::class)->house?->id)
            ->with(['group', 'taxRate']);
    }

    public static function form(Schema $schema): Schema
    {
        // Optionen nur als Closure: vorher ist das Haus nicht verbunden. Zugeordnete bleiben wählbar.
        return $schema->components([
            TextInput::make('name_de')->label(__('pms.common.name_de'))->required()->maxLength(255),
            TextInput::make('name_en')->label(__('pms.common.name_en'))->required()->maxLength(255),
            Select::make('article_group_id')->label(__('pms.article.fields.group'))->required()
                ->options(fn (?Article $record): array => ArticleGroup::query()
                    ->where('is_active', true)->orWhere('id', $record?->article_group_id)->orderBy('id')->get()
                    ->mapWithKeys(fn (ArticleGroup $group): array => [$group->id => $group->localizedName()])->all()),
            Select::make('unit')->label(__('pms.article.fields.unit'))->required()
                ->options(fn (): array => ArticleUnit::options()),
            Select::make('tax_rate_id')->label(__('pms.article.fields.tax_rate'))->required()
                ->options(fn (?Article $record): array => TaxRate::query()
                    ->where('is_active', true)->orWhere('id', $record?->tax_rate_id)->orderBy('id')->pluck('name', 'id')->all()),
            TextInput::make('revenue_account')->label(__('pms.article.fields.revenue_account'))->maxLength(20),
            Toggle::make('is_active')->label(__('pms.common.active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('pms.article.fields.name'))
                    ->state(fn (Article $record): string => $record->localizedName())
                    ->searchable(['name_de', 'name_en'])
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('name_'.(app()->getLocale() === 'en' ? 'en' : 'de'), $direction)),
                TextColumn::make('group')->label(__('pms.article.fields.group'))
                    ->state(fn (Article $record): string => $record->group->localizedName()),
                TextColumn::make('unit')->label(__('pms.article.fields.unit'))
                    ->formatStateUsing(fn (ArticleUnit $state): string => $state->label()),
                TextColumn::make('taxRate.name')->label(__('pms.article.fields.tax_rate')),
                TextColumn::make('revenue_account')->label(__('pms.article.fields.revenue_account'))->searchable()->placeholder('–'),
                TextColumn::make('is_active')->label(__('pms.common.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('name_de')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('toggleActive')
                    ->label(fn (Article $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize(fn (Article $record): bool => self::canEdit($record))
                    ->action(fn (Article $record, ListArticles $livewire) => app(SaveArticle::class)->handle(
                        auth()->user(), $livewire->boundHouseId, ['is_active' => ! $record->is_active], $record->id,
                    )),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-tag')
            ->emptyStateHeading(__('pms.article.empty.heading'))
            ->emptyStateDescription(__('pms.article.empty.body'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArticles::route('/'),
            'create' => CreateArticle::route('/create'),
            'edit' => EditArticle::route('/{record}/edit'),
        ];
    }
}
