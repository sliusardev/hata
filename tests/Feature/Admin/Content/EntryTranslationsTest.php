<?php

use App\Models\User;
use Hata\Actions\Resources\LinkTranslation;
use Hata\Actions\Resources\UnlinkTranslation;
use Hata\Content\Types\PagesType;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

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

function translator(): User
{
    return User::factory()->withRole('editor')->create();
}

function translationForm(Entry $entry): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => $entry->type, 'record' => $entry->id]);
}

function translationPicker(Entry $entry): Testable
{
    return Livewire::test('hata::resource-translation-picker', ['resourceKey' => $entry->type, 'recordId' => $entry->id]);
}

function pagesType(): PagesType
{
    /** @var PagesType */
    return app(ContentTypes::class)->get('pages');
}

test('a page that already has translations is offered and, after a confirm, leaves them for this group', function () {
    $this->actingAs(translator());
    $page = Entry::factory()->create(['title' => 'About']);
    $contacts = Entry::factory()->create(['title' => 'Contacts']);
    $kontakty = Entry::factory()->translationOf($contacts, 'uk')->create(['title' => 'Контакти']);
    $kontaktPl = Entry::factory()->translationOf($contacts, 'pl')->create(['title' => 'Kontakt']);

    translationPicker($page)
        ->call('choose', 'uk')
        ->assertSeeHtml('data-test="link-candidate-'.$kontakty->id.'"')
        ->assertSee(__('hata::resources.translations.linked_to', ['languages' => 'EN, PL']))
        ->call('pick', $kontakty->id)
        ->assertSeeHtml('data-test="link-leaves"')
        ->assertNotDispatched('translations-changed')
        ->call('pick', $kontakty->id)
        ->assertDispatched('translations-changed');

    expect($kontakty->fresh()->entry_group_id)->toBe($page->entry_group_id)
        ->and($kontaktPl->fresh()->entry_group_id)->toBe($contacts->entry_group_id);
});

test('an existing record is chosen as the translation in its language', function () {
    $this->actingAs(translator());
    $page = Entry::factory()->create(['title' => 'About']);
    $ukrainian = Entry::factory()->inLocale('uk')->create(['title' => 'Про нас']);
    $other = Entry::factory()->inLocale('uk')->create(['title' => 'Контакти']);
    $english = Entry::factory()->create(['title' => 'Contacts']);
    Entry::factory()->inLocale('uk')->create(['title' => 'У кошику', 'deleted_at' => now()]);
    $emptied = $ukrainian->entry_group_id;

    translationPicker($page)
        ->assertDontSeeHtml('data-test="link-candidate-'.$ukrainian->id.'"')
        ->call('choose', 'uk')
        ->assertSet('open', true)
        ->assertSeeHtml('data-test="link-candidate-'.$ukrainian->id.'"')
        ->assertSeeHtml('data-test="link-candidate-'.$other->id.'"')
        ->assertDontSeeHtml('data-test="link-candidate-'.$english->id.'"')
        ->assertDontSee('У кошику')
        ->set('search', 'про')
        ->assertDontSeeHtml('data-test="link-candidate-'.$other->id.'"')
        ->call('pick', $ukrainian->id)
        ->assertSet('open', false)
        ->assertDispatched('translations-changed');

    expect($ukrainian->fresh()->entry_group_id)->toBe($page->entry_group_id)
        ->and(EntryGroup::query()->whereKey($emptied)->exists())->toBeFalse()
        ->and($ukrainian->fresh()->updated_at->eq($ukrainian->updated_at))->toBeTrue();

    translationForm($page)
        ->assertSeeHtml('data-test="translation-choose-pl"')
        ->assertSeeHtml('data-test="translation-unlink-uk"')
        ->dispatch('translations-changed')
        ->assertSee('Про нас');
});

test('the picker lists twenty records and says when there are more', function () {
    $this->actingAs(translator());
    $page = Entry::factory()->create();
    Entry::factory()->inLocale('uk')->count(20)->create();

    $picker = translationPicker($page)->call('choose', 'uk')->assertDontSeeHtml('data-test="link-more"');

    Entry::factory()->inLocale('uk')->create();

    $picker->set('search', '')->call('choose', 'uk')->assertSeeHtml('data-test="link-more"');
});

test('a chosen record leaves its former translations, which stay linked to each other', function () {
    $actor = translator();
    $page = Entry::factory()->create();
    $ukrainian = Entry::factory()->inLocale('uk')->create();
    $polish = Entry::factory()->translationOf($ukrainian, 'pl')->create();
    $formerEnglish = Entry::factory()->translationOf($ukrainian, 'en')->create();
    $former = $ukrainian->entry_group_id;

    app(LinkTranslation::class)->handle($actor, pagesType(), $page, $ukrainian);

    expect($ukrainian->fresh()->entry_group_id)->toBe($page->entry_group_id)
        ->and($polish->fresh()->entry_group_id)->toBe($former)
        ->and($formerEnglish->fresh()->entry_group_id)->toBe($former);
});

test('records that cannot be linked are refused', function () {
    $actor = translator();
    $page = Entry::factory()->create();
    $translation = Entry::factory()->translationOf($page, 'uk')->create();
    $sameLanguage = Entry::factory()->create();
    $second = Entry::factory()->inLocale('uk')->create();
    $trashed = Entry::factory()->inLocale('pl')->create(['deleted_at' => now()]);
    $link = fn (Entry $other) => fn () => app(LinkTranslation::class)->handle($actor, pagesType(), $page, $other);

    expect($link($translation))->toThrow(ProtectedActionException::class)
        ->and($link($trashed))->toThrow(ProtectedActionException::class)
        ->and($link($sameLanguage))->toThrow(ProtectedActionException::class)
        ->and($link($second))->toThrow(ProtectedActionException::class)
        ->and($second->fresh()->entry_group_id)->not->toBe($page->entry_group_id);
});

test('choosing a translation needs edit, and only for a language the record lacks', function () {
    $page = Entry::factory()->create();
    Entry::factory()->translationOf($page, 'uk')->create();
    $polish = Entry::factory()->inLocale('pl')->create();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view', 'pages.create'])->create());
    translationPicker($page)->call('choose', 'pl')->assertForbidden();
    translationPicker($page)->call('pick', $polish->id)->assertForbidden();

    $this->actingAs(translator());
    translationPicker($page)->call('choose', 'uk')->assertNotFound();
    translationPicker($page)->call('choose', 'fr')->assertNotFound();
    translationPicker($page)->call('pick', 999)->assertNotFound();
});

test('a translation is unlinked after a confirmation and keeps the shared values', function () {
    $this->actingAs(translator());
    $page = Entry::factory()->create(['shared' => ['price' => 10]]);
    $ukrainian = Entry::factory()->translationOf($page, 'uk')->create(['title' => 'Про нас', 'shared' => ['price' => 10]]);
    $polish = Entry::factory()->translationOf($page, 'pl')->create();

    translationForm($page)
        ->call('confirmUnlink', $ukrainian->id)
        ->assertSet('showUnlinkModal', true)
        ->assertSee(__('hata::resources.translations.unlink_confirm', ['title' => 'Про нас']))
        ->call('unlink')
        ->assertSet('showUnlinkModal', false)
        ->assertSeeHtml('data-test="translation-choose-uk"');

    $ukrainian->refresh();

    expect($ukrainian->entry_group_id)->not->toBe($page->entry_group_id)
        ->and($ukrainian->shared)->toBe(['price' => 10])
        ->and($polish->fresh()->entry_group_id)->toBe($page->entry_group_id);
});

test('the record itself can leave its translations', function () {
    $this->actingAs(translator());
    $page = Entry::factory()->create();
    $ukrainian = Entry::factory()->translationOf($page, 'uk')->create();
    $polish = Entry::factory()->translationOf($page, 'pl')->create();
    $group = $page->entry_group_id;

    translationForm($page)
        ->assertSeeHtml('data-test="unlink-translation"')
        ->call('confirmUnlink', $page->id)
        ->call('unlink')
        ->assertDontSeeHtml('data-test="translation-unlink-uk"');

    expect($page->fresh()->entry_group_id)->not->toBe($group)
        ->and($ukrainian->fresh()->entry_group_id)->toBe($group)
        ->and($polish->fresh()->entry_group_id)->toBe($group);
});

test('unlinking refuses a record without translations, one in the trash and an actor without edit', function () {
    $actor = translator();
    $alone = Entry::factory()->create();
    $page = Entry::factory()->create();
    $trashed = Entry::factory()->translationOf($page, 'uk')->create(['deleted_at' => now()]);

    expect(fn () => app(UnlinkTranslation::class)->handle($actor, pagesType(), $alone))->toThrow(ProtectedActionException::class, __('hata::resources.translations.alone'))
        ->and(fn () => app(UnlinkTranslation::class)->handle($actor, pagesType(), $trashed))->toThrow(ProtectedActionException::class, __('hata::resources.translations.trashed'));

    $this->actingAs($actor);
    translationForm($page)->call('confirmUnlink', $trashed->id)->assertNotFound();
    translationForm($page)->call('confirmUnlink', $alone->id)->assertNotFound();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view'])->create());
    translationForm($page)->call('confirmUnlink', $page->id)->assertNotFound();
});

test('a form left open does not undo a language change made elsewhere', function () {
    $this->actingAs($actor = translator());
    $page = Entry::factory()->create(['slug' => 'about', 'path' => 'about']);
    $stale = translationForm($page);

    translationForm($page)->set('locale', 'uk')->call('save')->assertHasNoErrors();

    $stale->set('data.title', 'A fixed typo')->call('save')->assertHasNoErrors();

    expect($page->fresh())->locale->toBe('uk')->title->toBe('A fixed typo');
});

test('a new translation is not offered a language its group has in the trash', function () {
    $this->actingAs(translator());
    $page = Entry::factory()->create();
    Entry::factory()->translationOf($page, 'pl')->create(['deleted_at' => now()]);

    Livewire::withQueryParams(['from' => (string) $page->id, 'locale' => 'uk'])
        ->test('hata::admin.resources.create', ['resource' => 'pages'])
        ->assertDontSee('Polski (PL)')
        ->set('locale', 'pl')
        ->assertForbidden();
});

test('a page can be dated before 1970 and after 2038', function (string $date) {
    $this->actingAs(translator());
    $page = Entry::factory()->create();

    translationForm($page)->set('publication.status', 'published')->set('publication.published_at', $date.'T10:00')->call('save')->assertHasNoErrors();

    expect($page->fresh()->published_at->format('Y-m-d'))->toBe($date);
})->with(['1965-05-01', '2040-02-03']);

test('a save is refused when its parent left the language or moved under the record meanwhile', function () {
    $paths = app(ResourcePaths::class);
    $pages = pagesType();
    $page = Entry::factory()->create(['slug' => 'team']);
    $parent = Entry::factory()->create(['slug' => 'company']);
    $refused = fn (Closure $save, string $field) => expect($save)
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey($field));
    // the page being filed under the parent, and a new page under it
    $choose = function () use ($page, $parent): Entry {
        $page->parent_id = $parent->id;
        $page->setRelation('parent', $parent);

        return $page;
    };
    $new = fn (): Entry => new Entry(['type' => 'pages', 'locale' => 'en', 'parent_id' => $parent->id]);

    $paths->lockForSave($pages, $choose());

    // The parent took another language after it was validated.
    Entry::query()->whereKey($parent->id)->update(['locale' => 'uk']);
    $refused(fn () => $paths->lockForSave($pages, $choose()), 'parent_id');
    $refused(fn () => $paths->lockForSave($pages, $new()), 'parent_id');

    // The parent was moved under the record itself.
    Entry::query()->whereKey($parent->id)->update(['locale' => 'en', 'path' => 'team/company']);
    $refused(fn () => $paths->lockForSave($pages, $choose()), 'parent_id');

    // The parent went to the trash.
    Entry::query()->whereKey($parent->id)->update(['path' => 'company', 'deleted_at' => now()]);
    $refused(fn () => $paths->lockForSave($pages, $choose()), 'parent_id');

    // The record itself was moved by another request.
    Entry::query()->whereKey($parent->id)->update(['deleted_at' => null]);
    Entry::query()->whereKey($page->id)->update(['path' => 'our-team']);
    $refused(fn () => $paths->lockForSave($pages, $page), 'slug');
});

test('linking decides from the stored records, not from the loaded ones', function () {
    $actor = translator();
    $page = Entry::factory()->create();
    $ukrainian = Entry::factory()->inLocale('uk')->create();

    // Meanwhile the chosen record took the page's own language.
    Entry::query()->whereKey($ukrainian->id)->update(['locale' => 'en']);

    expect(fn () => app(LinkTranslation::class)->handle($actor, pagesType(), $page, $ukrainian))
        ->toThrow(ProtectedActionException::class)
        ->and($ukrainian->fresh()->entry_group_id)->not->toBe($page->entry_group_id);
});

test('unlinking keeps the shared values as they are stored now', function () {
    $actor = translator();
    $page = Entry::factory()->create();
    $ukrainian = Entry::factory()->translationOf($page, 'uk')->create();

    // Another translation saved a shared value after this one was loaded: the save wrote it to every record.
    Entry::query()->whereKey([$page->id, $ukrainian->id])->update(['shared' => ['price' => 25]]);

    app(UnlinkTranslation::class)->handle($actor, pagesType(), $ukrainian);

    expect($ukrainian->fresh()->shared)->toBe(['price' => 25]);
});
