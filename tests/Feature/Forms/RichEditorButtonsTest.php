<?php

use App\Models\User;
use Hata\Actions\Content\CreateEntry;
use Hata\Content\ContentType;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\RichEditor;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\EditorButtons;

it('enables every button by default', function () {
    expect(RichEditor::make('body')->allowedButtons())->toBe(EditorButtons::ALL)
        ->and(RichEditor::make('body')->hasWordCount())->toBeTrue();
});

it('keeps only the listed buttons', function () {
    expect(RichEditor::make('body')->toolbarButtons(['bold', 'table'])->allowedButtons())->toBe(['bold', 'table']);
});

it('lists the buttons in the order of all buttons, each once', function () {
    expect(RichEditor::make('body')->toolbarButtons(['table', 'bold', 'table'])->allowedButtons())->toBe(['bold', 'table']);
});

it('reads Filament 4\'s nested groups as one list', function () {
    $editor = RichEditor::make('body')->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], 'table']);

    expect($editor->allowedButtons())->toBe(['bold', 'italic', 'link', 'h2', 'h3', 'table'])
        ->and(RichEditor::make('body')->disableToolbarButtons([['table'], ['video']])->allowedButtons())
        ->not->toContain('table', 'video');
});

it('refuses an unknown name inside a group', function () {
    expect(fn () => RichEditor::make('body')->toolbarButtons([['bold', 'tabel']]))->toThrow(function (InvalidArgumentException $e) {
        expect($e->getMessage())->toContain('[tabel]');
    });
});

it('removes disabled buttons', function () {
    $buttons = RichEditor::make('body')->disableToolbarButtons(['table', 'video'])->allowedButtons();

    expect($buttons)->not->toContain('table')
        ->and($buttons)->not->toContain('video')
        ->and($buttons)->toHaveCount(count(EditorButtons::ALL) - 2);
});

it('refuses an unknown button name', function (Closure $call) {
    expect(fn () => $call(RichEditor::make('body')))->toThrow(function (InvalidArgumentException $e) {
        expect($e->getMessage())->toContain('tabel', 'table');
    });
})->with([
    'toolbarButtons' => [fn (RichEditor $editor) => $editor->toolbarButtons(['bold', 'tabel'])],
    'disableToolbarButtons' => [fn (RichEditor $editor) => $editor->disableToolbarButtons(['tabel'])],
]);

it('switches the word count off', function () {
    expect(RichEditor::make('body')->wordCount(false)->hasWordCount())->toBeFalse()
        ->and(RichEditor::make('body')->wordCount(false)->wordCount()->hasWordCount())->toBeTrue();
});

it('places every button in exactly one toolbar group', function () {
    $placed = array_merge(...array_values(EditorButtons::GROUPS));

    expect($placed)->toHaveCount(count(EditorButtons::ALL))
        ->and(array_values(array_diff(EditorButtons::ALL, $placed)))->toBe([]);
});

it('cleans with the field\'s own buttons', function () {
    $field = RichEditor::make('notes')->disableToolbarButtons(['table']);

    $stored = $field->toStorage('<table><tbody><tr><td>a</td></tr></tbody></table>');

    expect($stored)->toContain('a')
        ->and($stored)->not->toContain('<table');
});

it('cleans a record\'s body with the buttons its type gives the body editor', function () {
    seedRolesAndPermissions();
    app(ContentTypes::class)->register(new class extends ContentType
    {
        public function key(): string
        {
            return 'plain-notes';
        }

        public function icon(): string
        {
            return 'document';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'plain-notes';
        }

        public function bodyEditor(RichEditor $editor): RichEditor
        {
            return $editor->disableToolbarButtons(['table', 'h2']);
        }
    });

    $type = app(ContentTypes::class)->get('plain-notes');
    $entry = app(CreateEntry::class)->handle(User::factory()->withRole(SystemRole::SuperAdmin->value)->create(), $type, 'en', [
        'title' => 'First', 'slug' => 'first', 'parent_id' => null, 'author_id' => null, 'image_id' => null,
        'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
        'seo_description' => null, 'body' => '<h2>T</h2><table><tbody><tr><td>cell</td></tr></tbody></table><h3>U</h3>', 'fields' => [],
    ]);

    expect($type->bodyButtons())->not->toContain('table', 'h2')
        ->and($entry->body)->toBe('<p>T</p>cell<h3>U</h3>');
});

it('gives the body editor every button unless the type trims it', function () {
    expect(app(ContentTypes::class)->get('pages')->bodyButtons())->toBe(EditorButtons::ALL);
});
