<?php

use App\Actions\MasterData\SaveArticle;
use App\Actions\MasterData\SaveArticleGroup;
use App\Filament\Resources\ArticleGroups\Pages\CreateArticleGroup;
use App\Filament\Resources\ArticleGroups\Pages\EditArticleGroup;
use App\Filament\Resources\ArticleGroups\Pages\ListArticleGroups;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Pages\ListArticles;
use App\Models\House\Article;
use App\Models\House\ArticleGroup;
use App\Models\House\TaxRate;
use App\Models\User;
use App\Support\MasterData\ArticleUnit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();
    $this->actingAs($this->actor);
    $this->save = fn (array $data, ?int $id = null) => app(SaveArticle::class)->handle($this->actor, $this->house->id, $data, $id);
    $this->group = ArticleGroup::where('name_de', 'Logis')->firstOrFail();
    $this->tax = TaxRate::where('name', '7 %')->firstOrFail();
    $this->data = [
        'name_de' => 'Handtuch', 'name_en' => 'Towel', 'article_group_id' => $this->group->id,
        'tax_rate_id' => $this->tax->id, 'unit' => 'piece',
    ];
});

function articleErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

it('requires names, group, tax rate and a unit from the fixed list', function () {
    expect(articleErrors(fn () => ($this->save)([])))->toBe(['name_de', 'name_en', 'article_group_id', 'unit', 'tax_rate_id'])
        ->and(articleErrors(fn () => ($this->save)([...$this->data, 'unit' => 'kg'])))->toBe(['unit'])
        ->and(articleErrors(fn () => ($this->save)([...$this->data, 'article_group_id' => 999999, 'tax_rate_id' => 999999])))
        ->toBe(['article_group_id', 'tax_rate_id'])
        ->and(articleErrors(fn () => ($this->save)([...$this->data, 'revenue_account' => str_repeat('1', 21)])))->toBe(['revenue_account']);

    expect(($this->save)([...$this->data, 'revenue_account' => '  '])->fresh()->revenue_account)->toBeNull()
        ->and(array_column(ArticleUnit::cases(), 'value'))
        ->toBe(['piece', 'night', 'person', 'person_night', 'day', 'hour', 'flat'])
        ->and(ArticleUnit::PersonNight->label())->toBe('Person/Nacht');
});

it('keeps an inactive assignment but refuses a new one', function () {
    $article = ($this->save)($this->data);
    $this->group->update(['is_active' => false]);
    $this->tax->update(['is_active' => false]);

    expect(articleErrors(fn () => ($this->save)($this->data, $article->id)))->toBe([])
        ->and(articleErrors(fn () => ($this->save)($this->data)))->toBe(['article_group_id', 'tax_rate_id']);
});

it('keeps article group names unique and requires both', function () {
    $save = fn (array $data) => app(SaveArticleGroup::class)->handle($this->actor, $this->house->id, $data);

    expect(articleErrors(fn () => $save([])))->toBe(['name_de', 'name_en'])
        ->and(articleErrors(fn () => $save(['name_de' => 'Logis', 'name_en' => 'x'])))->toBe(['name_de']);
});

it('creates and edits articles in the panel and returns to the list', function () {
    Livewire::test(CreateArticle::class)->fillForm($this->data)
        ->call('create')->assertHasNoFormErrors()->assertRedirect(ListArticles::getUrl());

    $article = Article::firstOrFail();

    Livewire::test(EditArticle::class, ['record' => $article->id])
        ->assertFormSet(['unit' => 'piece'])
        ->fillForm(['unit' => 'night', 'revenue_account' => '8400'])
        ->call('save')->assertHasNoFormErrors()->assertRedirect(ListArticles::getUrl());

    expect($article->fresh()->unit)->toBe(ArticleUnit::Night)->and($article->fresh()->revenue_account)->toBe('8400');

    Livewire::test(ListArticles::class)->assertCanSeeTableRecords(Article::all())->assertSee('Nacht');
});

it('creates and edits article groups in the panel and returns to the list', function () {
    Livewire::test(CreateArticleGroup::class)->fillForm(['name_de' => 'Shop', 'name_en' => 'Shop'])
        ->call('create')->assertHasNoFormErrors()->assertRedirect(ListArticleGroups::getUrl());

    Livewire::test(EditArticleGroup::class, ['record' => ArticleGroup::where('name_de', 'Shop')->value('id')])
        ->fillForm(['name_en' => 'Store'])
        ->call('save')->assertHasNoFormErrors()->assertRedirect(ListArticleGroups::getUrl());

    Livewire::test(ListArticleGroups::class)->assertCanSeeTableRecords(ArticleGroup::all());
});

it('refuses saving without the manage right', function () {
    $this->actor = $this->viewer;

    ($this->save)($this->data);
})->throws(AuthorizationException::class);
