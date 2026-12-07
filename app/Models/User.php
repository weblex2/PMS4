<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['first_name', 'name', 'email', 'password', 'is_active', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    /** Entspricht den DB-Defaults, damit frisch erzeugte Modelle ohne Reload stimmen. */
    protected $attributes = [
        'is_active' => true,
        'locale' => 'de',
        'is_admin' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_admin' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->is_active;
    }

    /** `name` ist der Nachname; angezeigt wird „Vorname Nachname“. */
    public function getFilamentName(): string
    {
        return trim($this->first_name.' '.$this->name);
    }

    public function houses(): BelongsToMany
    {
        return $this->belongsToMany(House::class)->withTimestamps();
    }

    /** Rollenvorlagen im Haus. Nicht `roles`: die gleichnamige Alttabelle gehört noch Spatie. */
    public function rolesInHouse(int $houseId): BelongsToMany
    {
        return $this->belongsToMany(AccessRole::class, 'user_house_roles', 'user_id', 'role_id')
            ->withPivotValue('house_id', $houseId);
    }

    /** Anzahl persönlicher Ausnahmen (erlaubt oder entzogen) im Haus. */
    public function exceptionCountInHouse(int $houseId): int
    {
        return DB::table('user_house_permissions')->where('user_id', $this->id)->where('house_id', $houseId)->count();
    }

    public function hasHouse(House|int $house): bool
    {
        $id = $house instanceof House ? $house->id : $house;

        return $this->houses()->whereKey($id)->exists();
    }
}
