<?php

namespace App\Filament\Resources\NumberSequences;

use App\Actions\Numbering\DeleteNumberSequence;
use App\Actions\Numbering\ListNumberSequences as ListNumberSequencesAction;
use App\Filament\Resources\NumberSequences\Pages\CreateNumberSequence;
use App\Filament\Resources\NumberSequences\Pages\EditNumberSequence;
use App\Filament\Resources\NumberSequences\Pages\ListNumberSequences;
use App\Models\House;
use App\Models\NumberSequence;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Zentrale Nummernkreise, ausschließlich für Admins (D-18). Schreiben nur über die Actions. */
class NumberSequenceResource extends Resource
{
    protected static ?string $model = NumberSequence::class;

    protected static ?string $slug = 'number-sequences';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-hashtag';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'key';

    public static function getModelLabel(): string
    {
        return __('pms.number_sequence.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.number_sequence.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.number_sequences');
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

    public static function getEloquentQuery(): Builder
    {
        return app(ListNumberSequencesAction::class)->query(auth()->user());
    }

    /** @return array<int, string> */
    private static function houseOptions(): array
    {
        return [0 => __('pms.number_sequence.company_wide')] + House::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        // Prüfungen liegen in der Action. Gesperrte Felder werden nicht übertragen.
        $issued = fn (?NumberSequence $record): bool => (bool) $record?->hasIssuedNumbers();
        $field = fn (string $name): string => __('pms.number_sequence.fields.'.$name);

        return $schema->components([
            TextInput::make('key')->label($field('key'))->required()->maxLength(30)->live(onBlur: true)->disabled($issued),
            Select::make('house_id')->label($field('house_id'))->options(fn () => self::houseOptions())
                ->default(0)->required()->selectablePlaceholder(false)->disabled($issued),
            TextInput::make('prefix')->label($field('prefix'))->maxLength(30)->live(onBlur: true)
                ->helperText(__('pms.number_sequence.helper.prefix')),
            TextInput::make('digits')->label($field('digits'))->integer()->default(4)->required()->live(onBlur: true),
            TextInput::make('start_value')->label($field('start_value'))->integer()->default(1)->required()->live(onBlur: true)->disabled($issued),
            Select::make('reset')->label($field('reset'))->options(__('pms.number_sequence.resets'))
                ->default('never')->required()->selectablePlaceholder(false)->disabled($issued),
            Toggle::make('gapless')->label($field('gapless'))
                ->disabled(fn (Get $get): bool => in_array($get('key'), NumberSequence::GAPLESS_KEYS, true)),
            Toggle::make('is_active')->label($field('is_active'))->default(true),
            TextEntry::make('example')->label(__('pms.number_sequence.example'))->state(fn (Get $get): string => strtr(
                (string) $get('prefix'), ['{YEAR}' => now()->format('Y'), '{YY}' => now()->format('y')]
            ).str_pad((string) (int) $get('start_value'), min(12, max(1, (int) $get('digits'))), '0', STR_PAD_LEFT)),
        ]);
    }

    public static function table(Table $table): Table
    {
        $column = fn (string $name): TextColumn => TextColumn::make($name)->label(__('pms.number_sequence.fields.'.$name));

        return $table
            ->columns([
                $column('key')->searchable()->sortable(),
                $column('house_id')->sortable()->formatStateUsing(fn (int $state): string => self::houseOptions()[$state] ?? '#'.$state),
                $column('prefix'),
                $column('reset')->formatStateUsing(fn (string $state): string => __('pms.number_sequence.resets.'.$state)),
                $column('is_active')->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('key')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('delete')
                    ->label(__('pms.number_sequence.actions.delete'))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('pms.number_sequence.modal.heading'))
                    ->modalDescription(__('pms.number_sequence.modal.body'))
                    ->modalSubmitActionLabel(__('pms.number_sequence.actions.delete'))
                    ->modalCancelActionLabel(__('pms.number_sequence.modal.cancel'))
                    ->visible(fn (NumberSequence $record): bool => ! $record->hasIssuedNumbers())
                    ->authorize(fn (NumberSequence $record): bool => self::canDelete($record))
                    ->action(function (NumberSequence $record) {
                        try {
                            app(DeleteNumberSequence::class)->handle(auth()->user(), $record->id);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            return;
                        }
                        Notification::make()->success()->title(__('pms.number_sequence.notifications.deleted'))->send();
                    }),
            ])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNumberSequences::route('/'),
            'create' => CreateNumberSequence::route('/create'),
            'edit' => EditNumberSequence::route('/{record}/edit'),
        ];
    }
}
