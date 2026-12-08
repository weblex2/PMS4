<?php

namespace App\Filament\Pages;

use App\Actions\Tokens\CreateToken;
use App\Actions\Tokens\RevokeToken;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Locked;

/** API-Tokens: eigene aus dem Profil, fremde (?user=ID) nur für Admins (D-01). */
class ApiTokens extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'api-tokens';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.api-tokens';

    #[Locked]
    public int $userId = 0;

    /** Privat: Livewire speichert den Klartext nicht, er steht nur in diesem einen Render. */
    private ?string $plainTextToken = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_active;
    }

    public function mount(): void
    {
        $requested = request()->query('user');

        if ($requested !== null) {
            abort_unless((bool) auth()->user()?->is_admin, 403);
        }

        $this->userId = $requested === null ? (int) auth()->id() : (int) filter_var($requested, FILTER_VALIDATE_INT);
        $this->authorizeTarget();
        $this->target();
    }

    public function hydrate(): void
    {
        $this->authorizeTarget();
    }

    public function getTitle(): string|Htmlable
    {
        return __('pms.api_token.heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('pms.api_token.subheading', ['name' => $this->target()->getFilamentName()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label(__('pms.api_token.actions.create'))
                ->modalHeading(__('pms.api_token.actions.create'))
                ->modalSubmitAction(fn (Action $action) => $action->label(__('pms.api_token.actions.submit')))
                ->schema([
                    TextInput::make('name')->label(__('pms.api_token.fields.name'))->required()->maxLength(100),
                ])
                // Kein Redirect: der Klartext müsste sonst in die Session.
                ->action(function (array $data): void {
                    $this->plainTextToken = app(CreateToken::class)
                        ->handle(auth()->user(), $this->target(), $data['name'])
                        ->plainTextToken;
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->target()->tokens()->getQuery())
            ->columns([
                TextColumn::make('name')->label(__('pms.api_token.columns.name')),
                TextColumn::make('created_at')->label(__('pms.api_token.columns.created_at'))->isoDateTime('L LT'),
                TextColumn::make('last_used_at')->label(__('pms.api_token.columns.last_used_at'))->isoDateTime('L LT')
                    ->placeholder(__('pms.api_token.columns.never')),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('revoke')->label(__('pms.api_token.actions.revoke'))->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('pms.api_token.modal.heading'))
                    ->modalDescription(fn (PersonalAccessToken $record): string => __('pms.api_token.modal.body', ['name' => $record->name]))
                    ->modalSubmitActionLabel(__('pms.api_token.modal.confirm'))
                    ->modalCancelActionLabel(__('pms.api_token.modal.cancel'))
                    ->action(function (PersonalAccessToken $record): void {
                        app(RevokeToken::class)->handle(auth()->user(), $record);
                        Notification::make()->success()->title(__('pms.api_token.notifications.revoked'))->send();
                    }),
            ])
            ->emptyStateHeading(__('pms.api_token.empty.heading'))
            ->emptyStateDescription(__('pms.api_token.empty.body'));
    }

    protected function getViewData(): array
    {
        return ['plainTextToken' => $this->plainTextToken];
    }

    /** Beim Aufruf und bei jeder Folgeanfrage. */
    private function authorizeTarget(): void
    {
        $actor = auth()->user();

        abort_unless($actor?->is_active && ($actor->is_admin || $actor->id === $this->userId), 403);
    }

    private function target(): User
    {
        return User::query()->findOrFail($this->userId);
    }
}
