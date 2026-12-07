<?php

namespace App\Filament\Pages;

use App\Actions\Rights\DelegationRules;
use App\Models\House;
use App\Models\User;
use App\Support\CurrentHouse;
use App\Support\Rights\EffectivePermissions;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** Benutzer eines Hauses mit Rollen und Ausnahmen (UI-SPEC R4). Keine Stammdaten. */
class UserRights extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'user-rights';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.user-rights';

    /** Untypisiert: kommt aus der URL und wird erst in houseId() geprüft. */
    #[Url(as: 'house')]
    public $houseId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user?->is_active) {
            return false;
        }

        $house = app(CurrentHouse::class)->house;

        return $user->is_admin
            || ($house !== null && app(EffectivePermissions::class)->can($user, $house->id, 'users.view'));
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    /** @return Collection<int, House> Häuser, deren Benutzer der Akteur ansehen darf (D-19, D-07). */
    public static function viewableHouses(User $actor): Collection
    {
        $permissions = app(EffectivePermissions::class);

        return app(DelegationRules::class)->housesFor($actor)->toBase()
            ->filter(fn (House $house): bool => $permissions->can($actor, $house->id, 'users.view'))
            ->values();
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.administration');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.user_rights');
    }

    public function getTitle(): string|Htmlable
    {
        return __('pms.user_rights.heading');
    }

    public function mount(): void
    {
        if ($this->houseId === null) {
            $houses = static::viewableHouses(auth()->user());
            $current = app(CurrentHouse::class)->house?->id;
            $this->houseId = $houses->contains('id', $current) ? $current : $houses->first()?->id;
        }
    }

    public function updatedHouseId(): void
    {
        $this->resetPage();
    }

    /** @return array<int, string> */
    public function houseOptions(): array
    {
        return static::viewableHouses(auth()->user())->pluck('name', 'id')->all();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->usersQuery())
            ->columns([
                TextColumn::make('full_name')->label(__('pms.user_rights.columns.name'))
                    ->state(fn (User $record): string => $record->getFilamentName())
                    ->searchable(['first_name', 'name'])
                    ->sortable(['name', 'first_name'])
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('house_roles')->label(__('pms.user_rights.columns.roles'))->badge()->color('gray')
                    ->state(fn (User $record): array => $record->is_admin
                        ? [__('pms.admin.label')]
                        : $record->rolesInHouse($this->houseId())->orderBy('name')->pluck('name')->all()),
                TextColumn::make('exceptions')->label(__('pms.user_rights.columns.exceptions'))
                    ->state(function (User $record): string {
                        $count = $record->exceptionCountInHouse($this->houseId());

                        return $count === 0
                            ? __('pms.user_rights.none')
                            : __('pms.user_rights.exceptions_count', ['count' => $count]);
                    }),
            ])
            ->defaultSort('full_name')
            ->paginationPageOptions([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->recordActions([
                Action::make('open')->label(__('pms.user_rights.actions.open'))
                    ->url(fn (User $record): string => EditUserRights::getUrl(['user' => $record->id, 'house' => $this->houseId()])),
            ])
            ->emptyStateHeading(__('pms.user_rights.empty.heading'))
            ->emptyStateDescription(__('pms.user_rights.empty.body'));
    }

    private function usersQuery(): Builder
    {
        $houseId = $this->houseId();

        return User::query()
            ->whereHas('houses', fn (Builder $query) => $query->whereKey($houseId))
            ->when(! auth()->user()->is_admin, fn (Builder $query) => $query->where('is_admin', false));
    }

    /** Die gewählte Haus-ID ist untrusted und wird bei jedem Abfrageaufbau geprüft. */
    private function houseId(): int
    {
        $id = filter_var($this->houseId, FILTER_VALIDATE_INT);

        abort_unless($id !== false && static::viewableHouses(auth()->user())->contains('id', $id), 403);

        return $id;
    }
}
