<?php

use App\Models\User;
use Hata\Content\ContentType;
use Hata\Forms\Components\RichEditor;
use Hata\Support\Content\ContentTypes;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
});

it('renders only the enabled buttons', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'media.view'])->create());

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'alignCenter\']" />')
        ->assertSeeHtml('data-test="rich-text-bold"')
        ->assertSeeHtml('data-test="rich-text-align"')
        ->assertSeeHtml('data-test="rich-text-align-center"')
        ->assertDontSeeHtml('data-test="rich-text-align-start"')
        ->assertDontSeeHtml('data-test="rich-text-italic"')
        ->assertDontSeeHtml('data-test="rich-text-table"')
        ->assertDontSeeHtml('data-test="rich-text-block"')
        ->assertDontSeeHtml('data-test="rich-text-image"')
        ->assertDontSeeHtml('data-test="rich-text-link-form"')
        ->assertDontSeeHtml('data-test="rich-text-fullscreen"');
});

it('turns the insert menu into a plain button with one item and leaves out a toolbar with no buttons', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'horizontalRule\']" />')
        ->assertSeeHtml('data-test="rich-text-horizontalRule"')
        ->assertDontSeeHtml('data-test="rich-text-insert"');

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'horizontalRule\', \'codeBlock\']" />')
        ->assertSeeHtml('data-test="rich-text-insert"')
        ->assertSeeHtml('data-test="rich-text-codeBlock"');

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[]" />')
        ->assertDontSeeHtml('role="toolbar"');
});

it('offers the table bar only with the table button', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'table\']" />')
        ->assertSeeHtml('data-test="rich-text-table-bar"')
        ->assertSeeHtml('data-test="rich-text-table"')
        ->assertSeeHtml('data-test="rich-text-table-mergeCells"');

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'horizontalRule\']" />')
        ->assertDontSeeHtml('data-test="rich-text-table-bar"')
        ->assertDontSeeHtml('data-test="rich-text-table"');
});

it('puts subscript, superscript and inline code in the more formatting menu', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = (string) $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'strike\', \'superscript\', \'code\']" />');
    $menu = str($html)->after('data-test="rich-text-more-menu"')->before('</div>');

    expect($html)->toContain('data-test="rich-text-more"')
        ->and(strpos($html, 'data-test="rich-text-strike"'))->toBeLessThan(strpos($html, 'data-test="rich-text-more"'))
        ->and((string) $menu)->toContain('data-test="rich-text-superscript"')
        ->toContain('data-test="rich-text-code"')
        ->not->toContain('data-test="rich-text-subscript"');

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'italic\']" />')
        ->assertDontSeeHtml('data-test="rich-text-more"');
});

it('hides the word count when switched off', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" />')
        ->assertSeeHtml('data-test="rich-text-count"');

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :word-count="false" />')
        ->assertDontSeeHtml('data-test="rich-text-count"');
});

it('passes the type\'s body buttons to the entry form', function () {
    app(ContentTypes::class)->register(new class extends ContentType
    {
        public function key(): string
        {
            return 'short-notes';
        }

        public function navigationIcon(): string
        {
            return 'document';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'short-notes';
        }

        public function bodyEditor(RichEditor $editor): RichEditor
        {
            return $editor->toolbarButtons(['bold', 'h3'])->wordCount(false);
        }
    });
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'short-notes'])
        ->assertSeeHtml('data-test="rich-text-bold"')
        ->assertSeeHtml('data-test="rich-text-block-h3"')
        ->assertDontSeeHtml('data-test="rich-text-block-h2"')
        ->assertDontSeeHtml('data-test="rich-text-italic"')
        ->assertDontSeeHtml('data-test="rich-text-count"');
});

it('labels every button in both languages', function (string $locale) {
    app()->setLocale($locale);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'media.view'])->create());

    $html = (string) $this->blade('<x-hata::admin.rich-text wire:model="data.body" />');

    expect($html)->not->toContain('hata::');

    foreach (['bold', 'more_formatting', 'table.insert', 'table.add_row_before', 'table.merge_cells', 'table.delete_table', 'subscript', 'superscript', 'code', 'code_block', 'horizontal_rule', 'clear_formatting', 'insert', 'fullscreen', 'align.menu', 'align.justify', 'heading_4', 'details.insert', 'source.toggle', 'source.back', 'source.continue'] as $key) {
        expect($html)->toContain(e(__('hata::content.editor.'.$key)));
    }
})->with(['en', 'uk']);

it('offers the image bar with Break and Wrap only with attachFiles', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'media.view'])->create());

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'attachFiles\']" />')
        ->assertSeeHtml('data-test="rich-text-image-bar"')
        ->assertSeeHtml('data-test="rich-text-image-break"')
        ->assertSeeHtml('data-test="rich-text-image-wrap"')
        ->assertSeeHtml('data-test="rich-text-image-align-start"')
        ->assertSeeHtml('data-test="rich-text-image-width-25"')
        ->assertSeeHtml('data-test="rich-text-image-caption"')
        ->assertSeeHtml('data-test="rich-text-image-replace"')
        ->assertSeeHtml('data-test="rich-text-alt"')
        // Wrap is off while the image is centred, and the bars need the focus in the editor's box.
        ->assertSeeHtml('x-bind:disabled="!ready || imageAlign === \'center\'"')
        ->assertSeeHtml('x-show="imageSelected && hasFocus && !source"')
        ->assertSee(__('hata::content.editor.figure.break'))
        ->assertDontSeeHtml('data-test="rich-text-video"');

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'video\']" />')
        ->assertDontSeeHtml('data-test="rich-text-image-bar"')
        ->assertDontSeeHtml('data-test="rich-text-image-wrap"')
        ->assertSeeHtml('data-test="rich-text-video"')
        ->assertSeeHtml('data-test="rich-text-video-bar"')
        ->assertSeeHtml('data-test="rich-text-video-form"');
});

it('offers no replace without media.view', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'attachFiles\']" />')
        ->assertSeeHtml('data-test="rich-text-image-bar"')
        ->assertDontSeeHtml('data-test="rich-text-image-replace"');
});
