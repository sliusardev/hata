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
        ->call('addRow', 'fields.content', 'hero')
        ->call('addRow', 'fields.content', 'text')
        ->call('addRow', 'fields.content', 'faq')
        ->call('addRow', 'fields.content.2.items')
        ->set('data.fields.content.0.data.title', 'Welcome')
        ->set('data.fields.content.0.data.text', 'Roofs for every house')
        ->set('data.fields.content.1.data.text', '<p>About <strong>us</strong></p>')
        ->set('data.fields.content.2.data.heading', 'FAQ')
        ->set('data.fields.content.2.data.items.0.question', 'How long?')
        ->set('data.fields.content.2.data.items.0.answer', '<p>A week</p>')
        ->call('save')
        ->assertHasNoErrors();

    $entry = Entry::query()->where('type', 'landings')->sole();

    expect($entry->fields['content'])->toBe(landingBlocks())
        // `searchable()`: the blocks' text is in the record's search index
        ->and($entry->search_index)->toContain('roofs for every house')->toContain('a week');

    $edit = landingEdit($entry)->assertOk();

    expect(array_column($edit->get('data.fields.content'), 'type'))->toBe(['hero', 'text', 'faq'])
        ->and($edit->get('data.fields.content.2.data.items.0.question'))->toBe('How long?');

    $edit->call('save')->assertHasNoErrors();

    expect($entry->fresh()->fields['content'])->toBe(landingBlocks());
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
        ->call('toggleRow', 'fields.content.2.items', 0)
        ->assertSeeHtml('data-test="field-fields.content.2.items-0-question"');
});

it('gives a new translation a copy of the blocks, its own to change', function () {
    $source = landingEntry();

    $copy = Livewire::withQueryParams(['locale' => 'uk', 'from' => (string) $source->id, 'copy' => '1'])
        ->test('hata::admin.resources.create', ['resource' => 'landings']);

    expect(array_column($copy->get('data.fields.content'), 'type'))->toBe(['hero', 'text', 'faq']);

    $copy->set('address.slug', 'holovna')
        ->set('data.fields.content.0.data.title', 'Вітаємо')
        ->call('removeRow', 'fields.content', 1)
        ->call('save')
        ->assertHasNoErrors();

    $translation = Entry::query()->where('type', 'landings')->where('locale', 'uk')->sole();

    expect(array_column($translation->fields['content'], 'type'))->toBe(['hero', 'faq'])
        ->and($translation->fields['content'][0]['data']['title'])->toBe('Вітаємо')
        ->and($source->fresh()->fields['content'])->toBe(landingBlocks());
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
        ->call('toggleRow', 'fields.content', 2)
        ->call('toggleRow', 'fields.content.2.items', 0)
        ->assertSeeText('Title of the list')
        ->assertSeeText('Asked');
});
