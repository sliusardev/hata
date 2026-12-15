<?php

use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\RowPlace;
use Hata\Forms\Components\TextInput;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;

/**
 * A repeater whose rows hold a title, rich text and an image.
 */
function walkedRepeater(): Repeater
{
    return Repeater::make('f')->schema([
        TextInput::make('title'),
        RichEditor::make('text'),
        MediaFile::make('image')->accept('image'),
    ]);
}

it('stores each row through its sub-fields, the rich text cleaned, without the row key', function () {
    $stored = walkedRepeater()->toStorage([
        ['_key' => 'abc', 'title' => 'Roofs', 'text' => '<p onclick="x">a</p>', 'image' => '12'],
    ]);

    expect($stored)->toHaveCount(1)
        ->and($stored[0])->not->toHaveKey('_key')
        ->and($stored[0]['text'])->toBe('<p>a</p>')
        ->and($stored[0]['title'])->toBe('Roofs')
        ->and($stored[0]['image'])->toBe(12);
});

it('gives every row of the form a new ten-character key', function () {
    $form = walkedRepeater()->toForm([['title' => 'a'], ['title' => 'b']]);

    expect($form)->toHaveCount(2)
        ->and($form[0]['_key'])->toBeString()->toHaveLength(10)
        ->and($form[1]['_key'])->toHaveLength(10)->not->toBe($form[0]['_key'])
        ->and($form[0]['text'])->toBe('');
});

it('reads only the items that are arrays, and nothing from a value that is not a list', function () {
    $field = walkedRepeater();

    expect($field->items('x'))->toBe([])
        ->and($field->items(null))->toBe([])
        ->and($field->items([1, 'a', ['title' => 't']]))->toBe([['title' => 't']])
        ->and($field->toForm([1, 'a', ['title' => 't']]))->toHaveCount(1)
        ->and($field->toStorage('x'))->toBe([]);
});

it('tells the pickers\' files from the images of the rows\' rich text', function () {
    $field = walkedRepeater();
    $value = [['title' => 't', 'text' => '<p>a</p><img src="/x.jpg" data-media-id="7">', 'image' => 3]];

    expect($field->mediaIds($value))->toEqualCanonicalizing([3, 7])
        ->and($field->pickerMediaIds($value))->toBe([3])
        ->and($field->editorImageIds($value))->toBe([7])
        ->and($field->holdsMedia())->toBeTrue()
        ->and($field->holdsRichText())->toBeTrue()
        ->and(Repeater::make('plain')->schema([TextInput::make('a')])->holdsRichText())->toBeFalse();
});

it('empties a deleted file in every row and keeps the other values', function () {
    $stored = walkedRepeater()->withoutMedia([['title' => 'Kept', 'text' => null, 'image' => 3], 'junk'], 3);

    expect($stored)->toBe([['title' => 'Kept', 'text' => null, 'image' => null]]);
});

it('gives the text of its rows to the search index', function () {
    expect(walkedRepeater()->searchText([['title' => 't', 'text' => '<p>a</p>', 'image' => 3], 'junk']))->toBe('t a');
});

it('validates every row with its sub-fields\' rules', function () {
    $rules = walkedRepeater()->minItems(1)->rulesAt('f');

    expect($rules)->toHaveKeys(['f', 'f.*', 'f.*.title', 'f.*.text', 'f.*.image'])
        ->and($rules['f'])->toContain('min:1');
});

it('clones a row with a new key and the same values', function () {
    $row = ['_key' => 'aaaaaaaaaa', 'title' => 't', 'text' => '<p>a</p>', 'image' => 3];
    $copy = walkedRepeater()->cloneItem($row);

    expect($copy['_key'])->toHaveLength(10)->not->toBe('aaaaaaaaaa')
        ->and(Arr::except($copy, '_key'))->toBe(Arr::except($row, '_key'))
        ->and(walkedRepeater()->nestedKeys([$row]))->toBe([]);
});

it('names its rows "Row n" with their first text, or by its itemLabel()', function () {
    $row = ['_key' => 'k', 'title' => '', 'text' => '<p>x</p>', 'image' => null];

    expect(walkedRepeater()->itemHeader($row, 0))->toBe(__('hata::content.form.rows.row', ['number' => 1]).' · x')
        ->and(walkedRepeater()->itemHeader([...$row, 'text' => ''], 0))->toBe(__('hata::content.form.rows.row', ['number' => 1]))
        ->and(walkedRepeater()->itemHeader([...$row, 'title' => 'Roofs'], 1))->toBe(__('hata::content.form.rows.row', ['number' => 2]).' · Roofs')
        ->and(walkedRepeater()->itemLabel(fn (?array $state): string => 'Slide '.($state['title'] ?? ''))->itemHeader([...$row, 'title' => 'A'], 0))->toBe('Slide A')
        ->and(walkedRepeater()->itemLabel('Card')->itemHeader($row, 0))->toBe('Card');
});

it('refuses a list or a tree in a row, and allows rich text', function () {
    expect(fn () => Repeater::make('x')->schema([Repeater::make('inner')]))
        ->toThrow(InvalidArgumentException::class, 'The sub-field [inner] of the repeater [x] cannot be in a row.')
        ->and(fn () => Repeater::make('x')->schema([MenuItems::make('m')]))->toThrow(InvalidArgumentException::class)
        ->and(Repeater::make('x')->schema([RichEditor::make('r')])->subFields)->toHaveCount(1);
});

it('lets a plain repeater sit in a block only', function () {
    expect(Repeater::make('x')->canSitIn(RowPlace::Block))->toBeTrue()
        ->and(Repeater::make('x')->canSitIn(RowPlace::Row))->toBeFalse()
        ->and(Repeater::make('x')->canSitIn(RowPlace::BlockRow))->toBeFalse()
        ->and(RichEditor::make('r')->canSitIn(RowPlace::BlockRow))->toBeTrue()
        ->and(TextInput::make('t')->aside()->problemInRow(RowPlace::Block))->toBe('uses aside() (a block has no side column). Remove aside()')
        ->and(TextInput::make('t')->aside()->problemInRow())->toBe('uses aside() (a row has no side column). Remove aside()');
});

it('gives the default header when an itemLabel() closure gives no text', function () {
    $row = ['_key' => 'k', 'title' => 'Roofs', 'text' => null, 'image' => null];

    expect(walkedRepeater()->itemLabel(fn (?array $state): array => ['x'])->itemHeader($row, 0))->toBe(__('hata::content.form.rows.row', ['number' => 1]).' · Roofs')
        ->and(walkedRepeater()->itemLabel(fn (?array $state): ?string => null)->itemHeader($row, 0))->toBe(__('hata::content.form.rows.row', ['number' => 1]).' · Roofs')
        ->and(walkedRepeater()->itemLabel(fn (?array $state): string => '')->itemHeader($row, 0))->toBe(__('hata::content.form.rows.row', ['number' => 1]).' · Roofs')
        ->and(walkedRepeater()->itemLabel(fn (?array $state): bool => false)->itemHeader($row, 0))->toBe(__('hata::content.form.rows.row', ['number' => 1]).' · Roofs');
});

it('labels a field whose site group has no label line by the headline of its name', function () {
    Lang::addLines(['hata_content.fields.page_sections.blocks.hero.label' => 'Hero'], 'en');

    expect(VendorTranslations::fieldLabel('hata_content.fields.page_sections'))->toBe('Page Sections')
        ->and(VendorTranslations::fieldLabel('hata_content.fields.missing'))->toBe('hata_content.fields.missing');
});
