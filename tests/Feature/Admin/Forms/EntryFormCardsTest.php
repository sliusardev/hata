<?php

use App\Models\User;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Support\Admin\Forms\FormCard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Forms\EmptyFillExtension;
use Tests\Fixtures\Forms\SubtitleExtension;

beforeEach(function () {
    seedRolesAndPermissions();
    SubtitleExtension::register();
    SubtitleExtension::$saves = [];
    SubtitleExtension::$fail = false;
    SubtitleExtension::$duplicate = false;
    SubtitleExtension::$invalid = null;
    $this->actingAs(User::factory()->withRole('editor')->create());
});

function subtitleCard(string $key = 'subtitle', array $overrides = []): FormCard
{
    return new FormCard(...['key' => $key, 'extension' => SubtitleExtension::class, ...$overrides]);
}

function cardCreateForm(): Testable
{
    return Livewire::test('hata::admin.resources.create', ['resource' => 'pages']);
}

function cardEditForm(Entry $entry): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $entry->id]);
}

test('without a registered card the form holds no card values and draws no card', function () {
    $html = cardCreateForm()->assertSet('extensions', [])->html();

    expect($html)->not->toContain('data-test="form-card-')->not->toContain('extensions.');
});

test('a card renders below the fields in main and after Hata\'s cards in side', function () {
    Hata::formCards('content.pages')->add(subtitleCard())->add(subtitleCard('aside', ['area' => 'side']));

    $html = cardCreateForm()->assertSet('extensions', ['subtitle' => ['text' => ''], 'aside' => ['text' => '']])->html();

    $main = strpos($html, 'data-test="form-card-subtitle"');
    $side = strpos($html, 'data-test="form-card-aside"');

    expect($main)->toBeInt()->toBeGreaterThan(strpos($html, 'data-test="seo-preview"'))->toBeLessThan(strpos($html, 'wire:model="publication.status"'))
        ->and($side)->toBeInt()->toBeGreaterThan(strpos($html, 'data-test="entry-parent"'))
        ->and($html)->toContain('wire:model="extensions.subtitle.text"')->toContain('wire:model="extensions.aside.text"');
});

test('on create the card saves the new record inside the transaction, then the page redirects', function () {
    Hata::formCards('content.pages')->add(subtitleCard());
    $level = DB::transactionLevel();

    $form = cardCreateForm()
        ->set('data.title', 'About')->set('address.slug', 'about')
        ->set('extensions.subtitle.text', 'Who we are')
        ->set('extensions.subtitle.extra', 'not declared')
        ->call('save')
        ->assertHasNoErrors();

    $entry = Entry::query()->where('path', 'about')->firstOrFail();

    $form->assertRedirect(route('admin.content.edit', ['resource' => 'pages', 'record' => $entry->id]));

    expect(SubtitleExtension::$saves)->toHaveCount(1)
        ->and(SubtitleExtension::$saves[0][0])->toBe($entry->id)
        ->and(SubtitleExtension::$saves[0][1])->toBe(['text' => 'Who we are'])
        ->and(SubtitleExtension::$saves[0][2])->toBeGreaterThan($level)
        ->and(DB::table('entry_subtitles')->where('entry_id', $entry->id)->value('subtitle'))->toBe('Who we are');
});

test('on edit the card is filled from the record, its values persist and the page stays', function () {
    Hata::formCards('content.pages')->add(subtitleCard());
    $entry = Entry::factory()->published()->create(['type' => 'pages', 'title' => 'About', 'slug' => 'about', 'path' => 'about']);
    DB::table('entry_subtitles')->insert(['entry_id' => $entry->id, 'subtitle' => 'Old']);

    cardEditForm($entry)
        ->assertSet('extensions.subtitle.text', 'Old')
        ->set('extensions.subtitle.text', 'New')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertDispatched('record-saved')
        ->assertSet('extensions.subtitle.text', 'New');

    expect(DB::table('entry_subtitles')->where('entry_id', $entry->id)->value('subtitle'))->toBe('New')
        ->and(cardEditForm($entry->fresh())->get('extensions.subtitle.text'))->toBe('New');
});

test('a card invalid, the entry valid writes nothing', function () {
    Hata::formCards('content.pages')->add(subtitleCard());

    cardCreateForm()
        ->set('data.title', 'About')->set('address.slug', 'about')
        ->set('extensions.subtitle.text', '')
        ->call('save')
        ->assertHasErrors(['extensions.subtitle.text'])
        ->assertHasNoErrors('data.title')
        ->assertDispatched('record-form-invalid')
        ->assertNoRedirect();

    expect(Entry::query()->count())->toBe(0)
        ->and(SubtitleExtension::$saves)->toBe([]);
});

test('a card invalid and the entry invalid show both errors and write nothing', function () {
    Hata::formCards('content.pages')->add(subtitleCard());

    $form = cardCreateForm()
        ->set('data.title', '')
        ->set('extensions.subtitle.text', '')
        ->call('save')
        ->assertHasErrors(['extensions.subtitle.text', 'data.title'])
        ->assertNoRedirect();

    expect($form->html())->toContain(__('validation.required', ['attribute' => 'text']))
        ->and(Entry::query()->count())->toBe(0)
        ->and(SubtitleExtension::$saves)->toBe([]);
});

test('an exception in a card\'s save rolls the record back', function () {
    Hata::formCards('content.pages')->add(subtitleCard());
    SubtitleExtension::$fail = true;

    $form = cardCreateForm()
        ->set('data.title', 'About')->set('address.slug', 'about')
        ->set('extensions.subtitle.text', 'Who we are');

    expect(fn () => $form->call('save'))->toThrow(RuntimeException::class, 'The subtitle could not be saved.');

    expect(Entry::query()->count())->toBe(0)
        ->and(DB::table('entry_subtitles')->count())->toBe(0);
});

test('a card hidden by its permission neither renders nor saves, even when its values are posted', function () {
    Hata::formCards('content.pages')
        ->add(subtitleCard('secret', ['permission' => fn (): bool => false]))
        ->add(subtitleCard('admins', ['permission' => 'users.delete']));

    $form = cardCreateForm()->assertSet('extensions', []);

    expect($form->html())->not->toContain('form-card-secret')->not->toContain('extensions.secret')->not->toContain('form-card-admins');

    $form->set('data.title', 'About')->set('address.slug', 'about')
        ->set('extensions.secret.text', 'forged')
        ->set('extensions.admins.text', 'forged')
        ->call('save')
        ->assertHasNoErrors();

    expect(Entry::query()->count())->toBe(1)
        ->and(SubtitleExtension::$saves)->toBe([])
        ->and(DB::table('entry_subtitles')->count())->toBe(0);
});

test('a card whose extension is not a FormExtension, or whose area is unknown, is a registration mistake', function () {
    Hata::formCards('content.pages')->add(new FormCard('broken', stdClass::class));

    expect(fn () => cardCreateForm())->toThrow('The form card [broken] is left out: its extension [stdClass] is not a class extending');

    // the card itself refuses an unknown area, before it reaches the registry
    expect(fn () => subtitleCard('broken', ['area' => 'footer']))->toThrow(InvalidArgumentException::class, 'The form card [broken] has the area [footer]: a form card is in top, main, side-top, side or modal.');
});

test('a unique violation in a card\'s own table on create rolls back and surfaces as itself, never as a taken slug', function () {
    Hata::formCards('content.pages')->add(subtitleCard());
    SubtitleExtension::$duplicate = true;

    $form = cardCreateForm()
        ->set('data.title', 'About')->set('address.slug', 'about')
        ->set('extensions.subtitle.text', 'Who we are');

    expect(fn () => $form->call('save'))->toThrow(UniqueConstraintViolationException::class);

    expect(Entry::query()->count())->toBe(0)
        ->and(DB::table('entry_subtitles')->count())->toBe(0);
});

test('a unique violation in a card\'s own table on edit rolls the record back and surfaces as itself', function () {
    Hata::formCards('content.pages')->add(subtitleCard());
    $entry = Entry::factory()->published()->create(['type' => 'pages', 'title' => 'About', 'slug' => 'about', 'path' => 'about']);
    SubtitleExtension::$duplicate = true;

    $form = cardEditForm($entry)
        ->set('data.title', 'Changed')
        ->set('extensions.subtitle.text', 'Who we are');

    expect(fn () => $form->call('save'))->toThrow(UniqueConstraintViolationException::class);

    expect($entry->fresh()->title)->toBe('About')
        ->and(DB::table('entry_subtitles')->count())->toBe(0);
});

test('an exception in a card\'s save on edit rolls the record back', function () {
    Hata::formCards('content.pages')->add(subtitleCard());
    $entry = Entry::factory()->published()->create(['type' => 'pages', 'title' => 'About', 'slug' => 'about', 'path' => 'about']);
    SubtitleExtension::$fail = true;

    $form = cardEditForm($entry)->set('data.title', 'Changed')->set('extensions.subtitle.text', 'Who we are');

    expect(fn () => $form->call('save'))->toThrow(RuntimeException::class, 'The subtitle could not be saved.');

    expect($entry->fresh()->title)->toBe('About')
        ->and(DB::table('entry_subtitles')->count())->toBe(0);
});

test('a ValidationException from a card\'s save on edit is shown under the card and writes nothing', function () {
    Hata::formCards('content.pages')->add(subtitleCard());
    $entry = Entry::factory()->published()->create(['type' => 'pages', 'title' => 'About', 'slug' => 'about', 'path' => 'about']);
    SubtitleExtension::$invalid = ['text' => 'This subtitle is used elsewhere.', 'sku' => 'The SKU is taken.'];

    $form = cardEditForm($entry)
        ->set('data.title', 'Changed')
        ->set('extensions.subtitle.text', 'Who we are')
        ->call('save')
        ->assertHasErrors(['extensions.subtitle.text', 'extensions.subtitle.sku'])
        ->assertHasNoErrors(['address.slug', 'form.text', 'form.sku'])
        ->assertDispatched('record-form-invalid')
        ->assertNotDispatched('record-saved');

    expect($form->html())->toContain('This subtitle is used elsewhere.')
        ->and($entry->fresh()->title)->toBe('About')
        ->and(DB::table('entry_subtitles')->count())->toBe(0);
});

test('a card whose fill() names no field still holds every field its rules name', function () {
    Hata::formCards('content.pages')->add(subtitleCard('empty', ['extension' => EmptyFillExtension::class]));

    cardCreateForm()->assertSet('extensions', ['empty' => ['text' => null]]);
});
