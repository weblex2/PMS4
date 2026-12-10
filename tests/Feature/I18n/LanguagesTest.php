<?php

use App\Actions\I18n\ListLanguages;
use App\Actions\I18n\SaveLanguage;
use App\Models\Audit;
use App\Models\Language;
use App\Models\User;
use App\Support\I18n\Languages;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    app()->setLocale('de');
    Languages::forget();
    $this->admin = User::factory()->admin()->create();
});

function langSave(User $actor, array $data, ?int $id = null): Language
{
    return app(SaveLanguage::class)->handle($actor, $data, $id);
}

function langId(string $code): int
{
    return Language::query()->where('code', $code)->value('id');
}

it('creates a language with audit and shows it at once', function () {
    expect(Languages::activeCodes())->toBe(['de', 'en']);

    $fr = langSave($this->admin, ['code' => 'fr', 'name' => 'Français']);

    expect($fr->is_active)->toBeTrue()
        ->and(Languages::activeCodes())->toBe(['de', 'en', 'fr'])
        ->and(Audit::query()->where('auditable_type', $fr->getMorphClass())->where('auditable_id', $fr->id)->pluck('event')->all())->toBe(['created']);
});

it('rejects bad and duplicate codes', function (string $code) {
    langSave($this->admin, ['code' => $code, 'name' => 'X']);
})->with(['FR', 'fra', 'fr-CH', 'fr_ch', 'de'])->throws(ValidationException::class);

it('accepts a region code', function () {
    expect(langSave($this->admin, ['code' => 'pt_BR', 'name' => 'Português (Brasil)'])->code)->toBe('pt_BR');
});

it('does not allow changing the code', function () {
    langSave($this->admin, ['code' => 'es'], langId('en'));
})->throws(ValidationException::class);

it('never deactivates german, but english', function () {
    expect(fn () => langSave($this->admin, ['is_active' => false], langId('de')))->toThrow(ValidationException::class);

    langSave($this->admin, ['is_active' => false], langId('en'));

    expect(Languages::activeCodes())->toBe(['de'])
        ->and(Language::query()->where('code', 'de')->value('is_active'))->toBeTrue();
});

it('keeps is_active when only the name is sent', function () {
    $fr = langSave($this->admin, ['code' => 'fr', 'name' => 'Francais', 'is_active' => false]);
    expect(Languages::activeCodes())->not->toContain('fr');

    langSave($this->admin, ['name' => 'Français'], $fr->id);
    expect($fr->fresh()->is_active)->toBeFalse()->and($fr->fresh()->name)->toBe('Français');

    langSave($this->admin, ['is_active' => true], $fr->id);
    expect(Languages::activeCodes())->toContain('fr');
});

it('labels languages from the language file, else by name', function () {
    langSave($this->admin, ['code' => 'fr', 'name' => 'Français']);

    expect(Languages::active())->toBe(['de' => 'Deutsch', 'en' => 'English', 'fr' => 'Français']);
});

it('falls back to de and en when the database fails', function () {
    app()->instance(Languages::class, new class extends Languages
    {
        protected function fetch(): array
        {
            throw new QueryException('mariadb', 'select 1', [], new RuntimeException('down'));
        }
    });

    expect(Languages::activeCodes())->toBe(['de', 'en']);
});

it('needs translations.manage to save, any active user to list', function () {
    $user = User::factory()->create();
    $inactive = User::factory()->inactive()->create();

    expect(fn () => langSave($user, ['code' => 'fr', 'name' => 'Français']))->toThrow(AuthorizationException::class)
        ->and(Language::query()->where('code', 'fr')->exists())->toBeFalse()
        ->and(app(ListLanguages::class)->handle($user)->pluck('code')->all())->toBe(['de', 'en'])
        ->and(fn () => app(ListLanguages::class)->handle($inactive))->toThrow(AuthorizationException::class);
});
