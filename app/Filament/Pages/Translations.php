<?php

namespace App\Filament\Pages;

use App\Actions\I18n\ListTranslations;
use App\Actions\I18n\ResetTranslation;
use App\Actions\I18n\SaveTranslation;
use App\Support\I18n\Languages;
use App\Support\Rights\GlobalPermission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\ArrayRecord;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/** Oberflächentexte pflegen (I18N-03). Kein Anlegen neuer Schlüssel, kein Löschen; leerer Wert = Dateiwert. */
class Translations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'translations';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 60;

    protected string $view = 'filament.pages.translations';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && GlobalPermission::can($user, 'translations.manage');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.administration');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.translations');
    }

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.translations');
    }

    public function table(Table $table): Table
    {
        $languages = Languages::active();

        $columns = [
            TextColumn::make('area')->label(__('pms.translations.fields.namespace')),
            TextColumn::make('key')->label(__('pms.translations.fields.key'))->wrap(),
            TextColumn::make('changed')->label(__('pms.translations.columns.changed'))->badge()->color('warning'),
        ];
        foreach ($languages as $code => $label) {
            $columns[] = TextInputColumn::make('locale_'.$code)->label($label)
                ->placeholder(fn (array $record): ?string => $record['file'][$code] ?? $record['fallback'])
                ->tooltip(fn (array $record): string => __('pms.translations.helpers.file_value', [
                    'value' => $record['file'][$code] ?? '–',
                ]))
                ->updateStateUsing(fn (?string $state, array $record) => $this->saveValue($record, $code, $state));
        }

        return $table
            ->records(fn (?string $search, array $filters, int $page, int $recordsPerPage): LengthAwarePaginator => $this->rows($search, $filters, $page, $recordsPerPage))
            ->columns($columns)
            ->searchable()
            ->filters([
                SelectFilter::make('missing')->label(__('pms.translations.filters.missing'))->options($languages),
            ])
            ->paginated([50])
            ->defaultPaginationPageOption(50)
            ->recordActions([
                Action::make('resetToFile')->label(__('pms.translations.actions.reset'))->color('gray')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->visible(fn (array $record): bool => $record['changed'] !== [])
                    ->schema(fn (array $record): array => [
                        Select::make('locale')->label(__('pms.translations.fields.locale'))->required()
                            ->options(array_intersect_key($languages, array_flip($record['changed']))),
                    ])
                    ->requiresConfirmation()
                    ->modalSubmitActionLabel(__('pms.translations.actions.reset'))
                    ->modalCancelActionLabel(__('pms.translations.actions.keep'))
                    ->action(function (array $record, array $data): void {
                        app(ResetTranslation::class)->handle(auth()->user(), [...$record['id'], 'locale' => $data['locale']]);
                        Notification::make()->success()->title(__('pms.translations.notifications.reset'))->send();
                    }),
            ])
            ->emptyStateHeading(__('pms.translations.empty.heading'));
    }

    /** @param array<string, mixed> $filters */
    private function rows(?string $search, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $entries = app(ListTranslations::class)->handle(auth()->user(), [
            'search' => $search,
            'missing' => $filters['missing']['value'] ?? null,
            'locales' => Languages::activeCodes(),
        ]);

        $rows = array_map(function (array $e): array {
            $row = [
                ArrayRecord::getKeyName() => $e['namespace'].'|'.$e['group'].'|'.$e['key'],
                'id' => ['namespace' => $e['namespace'], 'group' => $e['group'], 'key' => $e['key']],
                'area' => $e['namespace'] === '*' ? $e['group'] : $e['namespace'].'::'.$e['group'],
                'key' => $e['key'],
                'fallback' => $e['values']['de']['effective'] ?? null,
                'changed' => [],
                'file' => [],
            ];
            foreach ($e['values'] as $code => $v) {
                $row['locale_'.$code] = $v['effective'];
                $row['file'][$code] = $v['file'];
                if ($v['status'] === 'db') {
                    $row['changed'][] = $code;
                }
            }

            return $row;
        }, $entries);

        return new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage),
            total: count($rows),
            perPage: $perPage,
            currentPage: $page,
        );
    }

    /** @return mixed Fehler-Array für die Zelle, sonst der gespeicherte Wert */
    private function saveValue(array $record, string $code, ?string $state): mixed
    {
        try {
            app(SaveTranslation::class)->handle(auth()->user(), [...$record['id'], 'locale' => $code, 'value' => $state]);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            Notification::make()->danger()->title(__('pms.translations.notifications.failed'))->body($message)->send();

            return ['error' => $message];
        }

        Notification::make()->success()->title(__('pms.translations.notifications.saved'))->send();

        return $state;
    }
}
