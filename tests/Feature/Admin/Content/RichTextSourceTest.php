<?php

use App\Models\User;
use Hata\Content\ContentType;
use Hata\Forms\Components\RichEditor;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\EditorButtons;
use Livewire\Livewire;

/**
 * The editor's HTML mode (`source`): what the page offers, and what a save in that mode stores. The mode's own
 * behaviour (CodeMirror, the dropped-tags notice) runs in the browser.
 */
beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * HTML as the HTML mode writes it to the property: pretty-printed, with a table the type may not hold.
 */
function htmlModeText(): string
{
    return <<<'HTML'
<h2>Prices</h2>
<table>
  <tbody>
    <tr>
      <th>
        <p>Plan</p>
      </th>
    </tr>
    <tr>
      <td>
        <p>Basic</p>
      </td>
    </tr>
  </tbody>
</table>
<details>
  <summary>More</summary>
  <div data-type="details-content">
    <p>Inside <span style="color: red">red</span></p>
  </div>
</details>
HTML;
}

/**
 * The config the component hands to the richText Alpine component (@js() prints it as JSON.parse('…')).
 *
 * @return array<string, mixed>
 */
function htmlModeConfig(string $html): array
{
    preg_match("/x-data=\"richText\\(JSON\\.parse\\('(.*?)'\\)\\)\"/s", $html, $matches);

    return json_decode(json_decode('"'.$matches[1].'"', flags: JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
}

it('saves the source text when saved in HTML mode', function () {
    app(ContentTypes::class)->register(new class extends ContentType
    {
        public function key(): string
        {
            return 'html-notes';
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
            return 'html-notes';
        }

        public function bodyEditor(RichEditor $editor): RichEditor
        {
            return $editor->disableToolbarButtons(['table']);
        }
    });
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'html-notes'])
        ->set('data.title', 'Prices')
        ->set('address.slug', 'prices')
        ->set('data.body', htmlModeText())
        ->call('save')
        ->assertHasNoErrors();

    $body = (string) Entry::query()->where('type', 'html-notes')->sole()->body;

    expect($body)->toContain('<h2>Prices</h2>', 'Plan', 'Basic', '<summary>More</summary>', '<div data-type="details-content">', 'Inside red')
        ->not->toContain('<table', '<th', '<td', '<span', 'style=');
});

it('keeps the table of a type with every button when saved in HTML mode', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'pages'])
        ->set('data.title', 'Prices')
        ->set('address.slug', 'prices')
        ->set('data.body', htmlModeText())
        ->call('save')
        ->assertHasNoErrors();

    expect((string) Entry::query()->where('path', 'prices')->sole()->body)->toContain('<table>', '<th>', '<td>', '<details>');
});

it('offers the source button only when enabled', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" />')
        ->assertSeeHtml('data-test="rich-text-source"')
        ->assertSeeHtml('data-test="rich-text-source-area"')
        ->assertSeeHtml('data-test="rich-text-source-dropped"')
        ->assertSee(__('hata::content.editor.source.back'))
        ->assertSee(__('hata::content.editor.source.continue'));

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'fullscreen\']" />')
        ->assertSeeHtml('data-test="rich-text-fullscreen"')
        ->assertDontSeeHtml('data-test="rich-text-source"')
        ->assertDontSeeHtml('data-test="rich-text-source-area"');

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :readonly="true" />')
        ->assertDontSeeHtml('data-test="rich-text-source"');
});

it('hands the HTML mode the tags the server keeps for the field', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = (string) $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'details\', \'source\']" />');

    $config = htmlModeConfig($html);

    expect($config['allowedTags'])->toBe(array_keys(EditorButtons::tagsFor(['bold', 'details', 'source'])))
        ->and($config['allowedTags'])->toContain('details', 'summary', 'div', 'strong')
        ->not->toContain('table');

    expect(htmlModeConfig((string) $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\']" />'))['allowedTags'])->toBe([]);
});

it('offers a collapsible section in the insert menu only with details', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $menu = str((string) $this->blade('<x-hata::admin.rich-text wire:model="data.body" />'))->after('data-test="rich-text-insert-menu"')->before('</div>');

    expect((string) $menu)->toContain('data-test="rich-text-details"')
        ->toContain(e(__('hata::content.editor.details.insert')));

    $this->blade('<x-hata::admin.rich-text wire:model="data.body" :buttons="[\'bold\', \'table\', \'codeBlock\']" />')
        ->assertDontSeeHtml('data-test="rich-text-details"');
});
