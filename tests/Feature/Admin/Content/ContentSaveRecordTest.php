<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Content\ContentType;
use Hata\Models\Entry;
use Hata\Resources\NewTranslation;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Validation\ValidationException;

/**
 * A content record saved through `SaveRecord` from code: the author kept when the publication leaves it out, and a
 * path or a language another save took after the checks coming out as the form's errors, not as a failure.
 */
beforeEach(function () {
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->admin = User::factory()->withRole('admin')->create();
});

function contentPagesType(): ContentType
{
    return app(ContentTypes::class)->get('pages');
}

/**
 * Runs `$race` once, from the first `saving` of an entry: after the save's checks, before its write, as another save
 * would in a race.
 */
function entryRace(Closure $race): void
{
    $done = false;
    // booted first, so the race runs after the model's own `saving` hooks (the address engine's checks)
    new Entry;

    Entry::saving(function () use (&$done, $race): void {
        if ($done) {
            return;
        }

        $done = true;
        $race();
    });
}

/**
 * @return array<string, list<string>>
 */
function contentSaveErrors(Closure $save): array
{
    try {
        $save();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

test('a save from code without author_id keeps the record\'s author; a new record is the actor\'s', function () {
    $author = User::factory()->withRole('editor')->create();
    $page = Entry::factory()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about', 'author_id' => $author->id]);

    app(SaveRecord::class)->handle($this->admin, contentPagesType(), $page, ['title' => 'About us'], publication: ['status' => 'published']);

    expect($page->fresh())->author_id->toBe($author->id)->title->toBe('About us');

    $new = app(SaveRecord::class)->handle($this->admin, contentPagesType(), null, ['title' => 'Contacts'], publication: ['status' => 'published']);

    expect($new->fresh()->author_id)->toBe($this->admin->id);

    // given, it is written: an editor clearing the author
    app(SaveRecord::class)->handle($this->admin, contentPagesType(), $page->fresh(), ['title' => 'About us'], publication: ['status' => 'published', 'author_id' => null]);

    expect($page->fresh()->author_id)->toBeNull();
});

test('a path another save took after the checks is the address card\'s "taken" error', function () {
    // written around the engine, as a save that has passed its own checks writes
    entryRace(fn () => Entry::factory()->createQuietly(['title' => 'Other', 'slug' => 'about', 'path' => 'about']));

    expect(contentSaveErrors(fn () => app(SaveRecord::class)->handle($this->admin, contentPagesType(), null, ['title' => 'About'])))
        ->toBe(['address.slug' => [__('hata::resources.form.slug.taken')]])
        ->and(Entry::query()->count())->toBe(0);
});

test('a rename into a path another save took after the checks is the "taken" error', function () {
    $page = Entry::factory()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    entryRace(fn () => Entry::factory()->createQuietly(['title' => 'Other', 'slug' => 'team', 'path' => 'team']));

    expect(contentSaveErrors(fn () => app(SaveRecord::class)->handle($this->admin, contentPagesType(), $page, ['title' => 'About'], address: ['slug' => 'team'])))
        ->toBe(['address.slug' => [__('hata::resources.form.slug.taken')]])
        ->and($page->fresh()->path)->toBe('about');
});

test('a translation of a language another save took after the check is the language\'s "taken" error', function () {
    $source = Entry::factory()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    entryRace(fn () => Entry::factory()->translationOf($source, 'uk')->create(['slug' => 'pro-nas', 'path' => 'pro-nas']));

    expect(contentSaveErrors(fn () => app(SaveRecord::class)->handle($this->admin, contentPagesType(), null, ['title' => 'Про компанію'], translation: new NewTranslation('uk', $source))))
        ->toBe(['locale' => [__('hata::resources.translations.taken')]])
        ->and(Entry::query()->pluck('locale')->all())->toBe(['en']);
});

test('a language move into a language another save took after the check is the language\'s "taken" error', function () {
    $page = Entry::factory()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    entryRace(fn () => Entry::factory()->translationOf($page, 'uk')->create(['slug' => 'pro-nas', 'path' => 'pro-nas']));

    expect(contentSaveErrors(fn () => app(SaveRecord::class)->handle($this->admin, contentPagesType(), $page, ['title' => 'About'], translation: new NewTranslation('uk'))))
        ->toBe(['locale' => [__('hata::resources.translations.taken')]])
        ->and($page->fresh()->locale)->toBe('en');
});
