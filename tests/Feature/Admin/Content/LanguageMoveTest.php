<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Models\Entry;
use Hata\Models\ResourceRedirect;
use Hata\Resources\NewTranslation;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * A saved record moves to another language on Save (decision 63), through the resource form's language card and
 * `SaveRecord`.
 */
beforeEach(function () {
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [
            ['code' => 'en', 'active' => true],
            ['code' => 'uk', 'active' => true],
            ['code' => 'pl', 'active' => true],
        ],
        'content_default_locale' => 'en',
    ]);
});

function languageMover(): User
{
    return User::factory()->withRole('editor')->create();
}

function moveForm(Entry $entry): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => $entry->type, 'record' => $entry->id]);
}

/**
 * The record saved as it is, in another language.
 */
function moveThroughSave(User $actor, Entry $entry, string $locale): Entry
{
    /** @var Entry */
    return app(SaveRecord::class)->handle($actor, app(ContentTypes::class)->get($entry->type), $entry, ['title' => $entry->title], translation: new NewTranslation($locale));
}

test('a saved record moves to a free language on Save, and its old address leads to the new one', function () {
    $this->actingAs(languageMover());
    $page = Entry::factory()->published()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);

    $form = moveForm($page)
        ->assertSeeHtml('data-test="record-locale-move"')
        ->set('locale', 'uk')
        ->assertSet('locale', 'uk')
        ->assertSeeHtml('data-test="locale-move-hint"');

    expect($page->fresh()->locale)->toBe('en');

    $form->call('save')->assertHasNoErrors();

    expect($page->fresh())->locale->toBe('uk')->path->toBe('about')
        ->and(ResourceRedirect::query()->where(['resource' => 'pages', 'locale' => 'en', 'path' => 'about'])->value('record_key'))->toBe($page->id);

    auth()->logout();

    $this->get('/about')->assertRedirect(url('/uk/about'));
    $this->get('/uk/about')->assertOk()->assertSee('About');
});

test('in its new language the record goes under the parent\'s translation, or to the top with a free slug', function () {
    $this->actingAs(languageMover());
    $company = Entry::factory()->create(['slug' => 'company', 'path' => 'company']);
    $kompaniia = Entry::factory()->translationOf($company, 'uk')->create(['slug' => 'kompaniia', 'path' => 'kompaniia']);
    $team = Entry::factory()->childOf($company)->create(['slug' => 'team', 'path' => 'company/team']);
    $taken = Entry::factory()->inLocale('pl')->create(['slug' => 'team', 'path' => 'team']);

    moveForm($team)->set('locale', 'uk')->assertSet('data.parent_id', (string) $kompaniia->id)->call('save')->assertHasNoErrors();

    expect($team->fresh())->locale->toBe('uk')->path->toBe('kompaniia/team')->parent_id->toBe($kompaniia->id);

    moveForm($team->fresh())->set('locale', 'pl')->assertSet('data.parent_id', '')->set('address.slug', 'team-2')->call('save')->assertHasNoErrors();

    expect($team->fresh())->locale->toBe('pl')->path->toBe('team-2')->parent_id->toBeNull()
        ->and($taken->fresh()->path)->toBe('team');
});

test('a language the group already has is not offered, in the trash either, and the save refuses it', function () {
    $this->actingAs($actor = languageMover());
    $page = Entry::factory()->create();
    Entry::factory()->translationOf($page, 'uk')->create();
    Entry::factory()->translationOf($page, 'pl')->create(['deleted_at' => now()]);

    moveForm($page)
        ->assertDontSeeHtml('data-test="locale-move-uk"')
        ->assertDontSeeHtml('data-test="locale-move-pl"')
        ->set('locale', 'uk')
        ->assertSet('locale', 'en');

    expect(fn () => moveThroughSave($actor, $page, 'pl'))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey('locale'))
        ->and(fn () => moveThroughSave($actor, $page, 'fr'))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey('locale'))
        ->and($page->fresh()->locale)->toBe('en');
});

test('a page with pages under it in its language keeps its language', function () {
    $this->actingAs($actor = languageMover());
    $parent = Entry::factory()->create(['slug' => 'parent', 'path' => 'parent']);
    Entry::factory()->childOf($parent)->create(['slug' => 'child', 'path' => 'parent/child', 'deleted_at' => now()]);

    expect(fn () => moveThroughSave($actor, $parent, 'uk'))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors()['locale'])->toBe([__('hata::resources.translations.move_has_children')]))
        ->and($parent->fresh()->locale)->toBe('en');
});

test('moving a saved record needs edit and a record out of the trash', function () {
    $page = Entry::factory()->create();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view', 'pages.create'])->create());
    moveForm($page)->assertDontSeeHtml('data-test="record-locale-move"');

    $this->actingAs(languageMover());
    $page->delete();
    moveForm($page)->assertDontSeeHtml('data-test="record-locale-move"');

    expect($page->fresh()->locale)->toBe('en');
});
