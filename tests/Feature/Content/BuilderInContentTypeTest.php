<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Lang;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Content\LandingType;

beforeEach(function () {
    LandingType::$collapsed = true;
    app(ContentTypes::class)->register(new LandingType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

/**
 * The stored blocks of the three kinds.
 *
 * @return list<array{type: string, data: array<string, mixed>}>
 */
function landingBlocks(): array
{
    return [
        ['type' => 'hero', 'data' => ['image' => null, 'title' => 'Welcome', 'text' => 'Roofs for every house', 'button' => null]],
        ['type' => 'text', 'data' => ['text' => '<p>About <strong>us</strong></p>']],
        ['type' => 'faq', 'data' => ['heading' => 'FAQ', 'items' => [['question' => 'How long?', 'answer' => '<p>A week</p>', 'photos' => []]]]],
    ];
}

/**
 * A landing in English holding the three blocks.
 */
function landingEntry(): Entry
{
    return Entry::factory()->published()->create(['type' => 'landings', 'locale' => 'en', 'title' => 'Home', 'slug' => 'home', 'path' => 'home', 'fields' => ['content' => landingBlocks()]]);
}

function landingEdit(Entry $entry): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'landings', 'record' => $entry->id]);
}

it('creates a landing of the three kinds of block, saves it and opens it as saved', function () {
    $form = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'landings'])
        ->set('data.title', 'Home')
        ->set('address.slug', 'home')
        ->rowAction('add', 'fields.content', null, ['type' => 'hero'])
        ->rowAction('add', 'fields.content', null, ['type' => 'text'])
        ->rowAction('add', 'fields.content', null, ['type' => 'faq'])
        ->rowAction('add', 'fields.content.2.items')
        ->set('data.fields.content.0.data.title', 'Welcome')
        ->set('data.fields.content.0.data.text', 'Roofs for every house')
        ->set('data.fields.content.1.data.text', '<p>About <strong>us</strong></p>')
        ->set('data.fields.content.2.data.heading', 'FAQ')
        ->set('data.fields.content.2.data.items.0.question', 'How long?')
        ->set('data.fields.content.2.data.items.0.answer', '<p>A week</p>')
        ->call('save')
        ->assertHasNoErrors();

    $entry = Entry::query()->where('type', 'landings')->sole();

    expect(keysSorted($entry->fields['content']))->toBe(keysSorted(landingBlocks()))
        // `searchable()`: the blocks' text is in the record's search index
        ->and($entry->search_index)->toContain('roofs for every house')->toContain('a week');

    $edit = landingEdit($entry)->assertOk();

    expect(array_column($edit->get('data.fields.content'), 'type'))->toBe(['hero', 'text', 'faq'])
        ->and($edit->get('data.fields.content.2.data.items.0.question'))->toBe('How long?');

    $edit->call('save')->assertHasNoErrors();

    expect(keysSorted($entry->fresh()->fields['content']))->toBe(keysSorted(landingBlocks()));
});

it('offers the kinds in the picker and opens collapsed() blocks folded, a failed save opening the block with the error', function () {
    $edit = landingEdit(landingEntry())
        ->assertSeeHtml('data-test="builder-fields.content-add-hero"')
        ->assertSeeHtml('data-test="builder-fields.content-add-faq"')
        ->assertSeeText('Hero · Welcome')
        ->assertSeeText('Faq · FAQ')
        ->assertDontSeeHtml('data-test="field-fields.content-0-title"')
        ->assertDontSeeHtml('data-test="field-fields.content-1-text"');

    $edit->set('data.fields.content.0.data.title', '')
        ->call('save')
        ->assertHasErrors('data.fields.content.0.data.title')
        ->assertSeeHtml('data-test="field-fields.content-0-title"')
        ->assertSeeHtml('data-test="builder-fields.content-row-0-errors"')
        ->assertDontSeeHtml('data-test="field-fields.content-1-text"');
});

it('draws every block open without collapsed()', function () {
    LandingType::$collapsed = false;

    landingEdit(landingEntry())
        ->assertSeeHtml('data-test="field-fields.content-0-title"')
        ->assertSeeHtml('data-test="field-fields.content-1-text"')
        // a block's repeater starts folded whenever the block is drawn
        ->assertDontSeeHtml('data-test="field-fields.content.2.items-0-question"')
        ->rowAction('collapse', 'fields.content.2.items', 0)
        ->assertSeeHtml('data-test="field-fields.content.2.items-0-question"');
});

it('gives a new translation a copy of the blocks, its own to change', function () {
    $source = landingEntry();

    $copy = Livewire::withQueryParams(['locale' => 'uk', 'from' => (string) $source->id, 'copy' => '1'])
        ->test('hata::admin.resources.create', ['resource' => 'landings']);

    expect(array_column($copy->get('data.fields.content'), 'type'))->toBe(['hero', 'text', 'faq']);

    $copy->set('address.slug', 'holovna')
        ->set('data.fields.content.0.data.title', 'Вітаємо')
        ->rowAction('delete', 'fields.content', 1)
        ->call('save')
        ->assertHasNoErrors();

    $translation = Entry::query()->where('type', 'landings')->where('locale', 'uk')->sole();

    expect(array_column($translation->fields['content'], 'type'))->toBe(['hero', 'faq'])
        ->and($translation->fields['content'][0]['data']['title'])->toBe('Вітаємо')
        ->and(keysSorted($source->fresh()->fields['content']))->toBe(keysSorted(landingBlocks()));
});

/**
 * Every row key of the form's blocks, the nested rows' after their block's.
 *
 * @return list<string>
 */
function landingKeys(Testable $form): array
{
    $keys = [];

    foreach ($form->get('data.fields.content') as $block) {
        $keys = [...$keys, $block['_key'], ...array_column($block['data']['items'] ?? [], '_key')];
    }

    return $keys;
}

it('keeps every key, fold and open editor across a save that stays on the page', function () {
    $edit = landingEdit(landingEntry())
        ->rowAction('collapse', 'fields.content', 1)
        ->rowAction('collapse', 'fields.content', 2)
        ->rowAction('collapse', 'fields.content.2.items', 0)
        ->assertSeeHtml('data-test="field-fields.content-1-text"');

    $keys = landingKeys($edit);
    $folded = $edit->get('foldedRows');

    $edit->set('data.fields.content.1.data.text', '<p>About <em>us</em></p>')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="field-fields.content-1-text"')
        ->assertSeeHtml('data-test="field-fields.content.2.items-0-question"')
        ->assertDontSeeHtml('data-test="field-fields.content-0-title"');

    expect(landingKeys($edit))->toBe($keys)
        ->and($edit->get('foldedRows'))->toBe($folded)
        ->and(array_keys($folded))->toBe([$keys[0]]);
});

it('opens a new translation\'s copied blocks and nested rows folded, as the source opens', function (bool $collapsed) {
    LandingType::$collapsed = $collapsed;
    $source = landingEntry();

    $copy = Livewire::withQueryParams(['locale' => 'uk', 'from' => (string) $source->id, 'copy' => '1'])
        ->test('hata::admin.resources.create', ['resource' => 'landings'])
        ->assertSeeText('Hero · Welcome')
        ->assertDontSeeHtml('data-test="field-fields.content.2.items-0-question"');

    $collapsed
        ? $copy->assertDontSeeHtml('data-test="field-fields.content-0-title"')->assertDontSeeHtml('data-test="field-fields.content-2-heading"')
        : $copy->assertSeeHtml('data-test="field-fields.content-2-heading"');
})->with(['collapsed()' => true, 'open blocks' => false]);

it('folds and unfolds the blocks of a read-only form as an editable one does, and refuses every other row action', function () {
    $entry = landingEntry();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'landings.view'])->create());

    $view = landingEdit($entry)
        ->assertSeeHtml('data-test="builder-fields.content-toggle-0"')
        ->assertDontSeeHtml('data-test="field-fields.content-0-title"')
        ->assertDontSeeHtml('data-test="builder-fields.content-add"');
    $data = $view->get('data');

    $view->rowAction('collapse', 'fields.content', 0)
        ->assertSeeHtml('data-test="field-fields.content-0-title"')
        ->rowAction('collapse', 'fields.content', 2)
        ->assertDontSeeHtml('data-test="field-fields.content.2.items-0-question"');

    // a read-only form only folds
    landingEdit($entry)->rowAction('add', 'fields.content', null, ['type' => 'text'])->assertNotFound();
    landingEdit($entry)->rowAction('delete', 'fields.content', 0)->assertNotFound();
    landingEdit($entry)->rowAction('reorder', 'fields.content', 0, ['position' => 1])->assertNotFound();
    landingEdit($entry)->rowAction('clone', 'fields.content', 0)->assertNotFound();

    expect($view->get('data'))->toBe($data)
        ->and(array_keys($view->get('foldedRows')))->toBe([$data['fields']['content'][1]['_key'], $data['fields']['content'][2]['data']['items'][0]['_key']]);
});

it('names the builder, its blocks and their fields under the site\'s content field lines', function () {
    Lang::addLines([
        'hata_content.fields.content.label' => 'Sections',
        'hata_content.fields.content.blocks.faq.label' => 'Questions',
        'hata_content.fields.content.blocks.faq.fields.heading' => 'Title of the list',
        'hata_content.fields.content.blocks.faq.fields.items.fields.question' => 'Asked',
    ], 'en');

    landingEdit(landingEntry())
        ->assertSeeText('Sections')
        ->assertSeeText('Questions · FAQ')
        ->rowAction('collapse', 'fields.content', 2)
        ->rowAction('collapse', 'fields.content.2.items', 0)
        ->assertSeeText('Title of the list')
        ->assertSeeText('Asked');
});
