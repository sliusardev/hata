<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Content\FaqsBlockType;

beforeEach(function () {
    app(ContentTypes::class)->register(new FaqsBlockType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

/**
 * The create form of a FAQ block with three rows, their questions and answers set.
 */
function faqForm(): Testable
{
    return Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'faqs'])
        ->set('data.title', 'Questions')
        ->set('address.slug', 'questions')
        ->rowAction('add', 'fields.rows')
        ->rowAction('add', 'fields.rows')
        ->rowAction('add', 'fields.rows')
        ->set('data.fields.rows.0.question', 'One?')
        ->set('data.fields.rows.0.text', '<p>First <strong>answer</strong></p>')
        ->set('data.fields.rows.1.question', 'Two?')
        ->set('data.fields.rows.1.text', '<p>Second answer</p>')
        ->set('data.fields.rows.2.question', 'Three?')
        ->set('data.fields.rows.2.text', '<p>Third answer</p>');
}

/**
 * The `wire:key` of the wrapper of a row's editor in the rendered form, and the property its editor binds.
 *
 * @return array{key: string, model: string}|null
 */
function editorOfRow(string $html, int $index): ?array
{
    if (preg_match('/<div wire:key="(data\.fields\.rows-[a-z0-9]+-'.$index.'-text)" data-test="field-fields\.rows-'.$index.'-text">.*?model\\\\u0022:\\\\u0022([^\\\\]+)\\\\u0022/s', $html, $match) !== 1) {
        return null;
    }

    return ['key' => $match[1], 'model' => $match[2]];
}

it('allows rich text in a row: its images are the editor\'s, not the pickers\'', function () {
    $form = Form::make([Repeater::make('rows')->schema([TextInput::make('title'), RichEditor::make('text')])], FormPlace::Page);
    $state = ['rows' => [['_key' => 'k', 'title' => 'a', 'text' => '<p>x</p><img src="/i.jpg" data-media-id="9">']]];

    expect($form->editorImageIds($state))->toBe([9])
        ->and($form->mediaIds($state))->toBe([])
        ->and($form->richTextNames())->toBe(['rows'])
        ->and($form->editorNames())->toBe([]);
});

it('binds each row\'s editor to its row\'s place, made anew only for the rows that moved', function () {
    $form = faqForm();
    $before = array_map(fn (int $index): ?array => editorOfRow($form->html(), $index), [0, 1, 2]);

    expect($before[0]['model'])->toBe('data.fields.rows.0.text')
        ->and($before[1]['model'])->toBe('data.fields.rows.1.text');

    $form->rowAction('reorder', 'fields.rows', 0, ['position' => 1]);
    $after = array_map(fn (int $index): ?array => editorOfRow($form->html(), $index), [0, 1, 2]);

    // the moved rows' editors have new keys (Livewire mounts them anew) and bind their new place; the third stays
    expect($after[0]['model'])->toBe('data.fields.rows.0.text')
        ->and($after[1]['model'])->toBe('data.fields.rows.1.text')
        ->and($after[0]['key'])->not->toBe($before[0]['key'])->not->toBe($before[1]['key'])
        ->and($after[1]['key'])->not->toBe($before[1]['key'])->not->toBe($before[0]['key'])
        ->and($after[2]['key'])->toBe($before[2]['key'])
        ->and($form->get('data.fields.rows.0.text'))->toBe('<p>Second answer</p>')
        ->and($form->get('data.fields.rows.1.text'))->toBe('<p>First <strong>answer</strong></p>');

    $form->call('save')->assertHasNoErrors();

    expect(keysSorted(Entry::query()->where('type', 'faqs')->firstOrFail()->fields['rows']))->toBe(keysSorted([
        ['question' => 'Two?', 'text' => '<p>Second answer</p>'],
        ['question' => 'One?', 'text' => '<p>First <strong>answer</strong></p>'],
        ['question' => 'Three?', 'text' => '<p>Third answer</p>'],
    ]));
});

it('makes the editors below a removed row anew at their new place', function () {
    $form = faqForm();
    $third = editorOfRow($form->html(), 2);

    $form->rowAction('delete', 'fields.rows', 0);
    $html = $form->html();

    expect(editorOfRow($html, 1)['model'])->toBe('data.fields.rows.1.text')
        ->and(editorOfRow($html, 1)['key'])->not->toBe($third['key'])
        ->and(editorOfRow($html, 2))->toBeNull()
        ->and($form->get('data.fields.rows.1.text'))->toBe('<p>Third answer</p>');
});

it('mounts no editor in a folded row', function () {
    faqForm()
        ->rowAction('collapse', 'fields.rows', 1)
        ->assertSeeHtml('data-test="field-fields.rows-0-text"')
        ->assertDontSeeHtml('data-test="field-fields.rows-1-text"')
        ->assertSeeText('Row 2 · Two?')
        ->assertSeeHtml('data-test="field-fields.rows-2-text"');
});

it('opens a folded row whose fields fail validation, and marks its header', function () {
    $form = faqForm()
        ->set('data.fields.rows.1.question', '')
        ->rowAction('collapse', 'fields.rows', 1)
        ->rowAction('collapse', 'fields.rows', 2)
        ->call('save')
        ->assertHasErrors('data.fields.rows.1.question')
        ->assertSeeHtml('data-test="field-fields.rows-1-text"')
        ->assertSeeHtml('data-test="repeater-fields.rows-row-1-errors"')
        ->assertDontSeeHtml('data-test="field-fields.rows-2-text"');

    expect($form->get('foldedRows'))->toBe([$form->get('data.fields.rows.2._key') => true]);

    // folded again, it stays folded (its header keeps the mark) until the next save fails, with the same errors
    $form->rowAction('collapse', 'fields.rows', 1)
        ->assertDontSeeHtml('data-test="field-fields.rows-1-text"')
        ->assertSeeHtml('data-test="repeater-fields.rows-row-1-errors"')
        ->rowAction('collapse', 'fields.rows', 2)
        ->assertSeeHtml('data-test="field-fields.rows-2-text"')
        ->call('save')
        ->assertHasErrors('data.fields.rows.1.question')
        ->assertSeeHtml('data-test="field-fields.rows-1-text"');
});

it('duplicates a row with its rich text', function () {
    $form = faqForm()->rowAction('clone', 'fields.rows', 0);

    expect(array_column($form->get('data.fields.rows'), 'text'))->toBe([
        '<p>First <strong>answer</strong></p>', '<p>First <strong>answer</strong></p>', '<p>Second answer</p>', '<p>Third answer</p>',
    ])
        ->and(editorOfRow($form->html(), 1)['model'])->toBe('data.fields.rows.1.text');
});

it('opens a record whose stored rows hold what is no row, and keeps the valid rows on save', function () {
    $entry = Entry::factory()->published()->create(['type' => 'faqs', 'locale' => 'en', 'title' => 'Questions', 'slug' => 'questions', 'path' => 'questions', 'fields' => [
        'rows' => ['junk', null, ['question' => 'Kept?', 'text' => '<p>Yes</p>']],
    ]]);

    $form = Livewire::test('hata::admin.resources.edit', ['resource' => 'faqs', 'record' => $entry->id])
        ->assertOk()
        ->assertSeeText('Row 1 · Kept?');

    expect($form->get('data.fields.rows'))->toHaveCount(1);

    $form->call('save')->assertHasNoErrors();

    expect(keysSorted($entry->fresh()->fields['rows']))->toBe(keysSorted([['question' => 'Kept?', 'text' => '<p>Yes</p>']]));
});
