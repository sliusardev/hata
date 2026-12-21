<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Enums\SystemRole;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Livewire\Livewire;
use Tests\Fixtures\Forms\SubtitleExtension;

beforeEach(function () {
    app(ContentTypes::class)->register(new TextBlock);
    seedRolesAndPermissions();
    SubtitleExtension::register();

    app(SiteSettings::class)->put(['theme' => 'blocks']);

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());

    $this->page = Entry::factory()->published()->create(['type' => 'pages', 'title' => 'About', 'slug' => 'about', 'path' => 'about']);
    $this->block = Entry::factory()->published()->create(['type' => 'text', 'title' => 'Notice', 'slug' => 'notice', 'path' => 'notice']);
});

/**
 * A column, a row action and a form card under one key, aimed at one target.
 */
function extendTarget(string $target, string $key): void
{
    Hata::columns($target)->add(new TableColumn(key: $key, label: 'Column '.$key, value: fn (): string => 'value-'.$key));
    Hata::recordActions($target)->add(Action::make($key)->label('Action '.$key)->icon('eye')->url(fn (): string => 'https://example.test/'.$key));
    Hata::formCards($target)->add(new FormCard(key: $key, extension: SubtitleExtension::class));
}

/**
 * The list a type's records are on: the content list, or All blocks narrowed to it for a block type.
 */
function listHtml(string $type): string
{
    return $type === 'pages'
        ? Livewire::test('hata::admin.resources.index', ['resource' => $type])->html()
        : Livewire::withQueryParams(['filter' => ['type' => $type]])->test('hata::admin.resources.index', ['resource' => 'blocks'])->html();
}

function formHtml(Entry $entry): string
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => $entry->type, 'record' => $entry->id])->html();
}

it('resolves a block type through content.@blocks, never content.@records', function () {
    expect(app(TableColumns::class)->chain('content.text'))->toBe(['content.*', 'content.@blocks', 'content.text'])
        ->and(app(TableColumns::class)->chain('content.pages'))->toBe(['content.*', 'content.@records', 'content.pages']);
});

it('keeps what is registered for content.@records off the lists and forms of block types', function () {
    extendTarget('content.@records', 'ordinary');

    expect(listHtml('pages'))->toContain('Column ordinary')->toContain('Action ordinary')
        ->and(formHtml($this->page))->toContain('data-test="form-card-ordinary"')
        ->and(listHtml('text'))->not->toContain('Column ordinary')->not->toContain('Action ordinary')
        ->and(formHtml($this->block))->not->toContain('data-test="form-card-ordinary"');
});

it('shows what is registered for content.@blocks on block types only', function () {
    extendTarget('content.@blocks', 'blocky');

    expect(listHtml('text'))->toContain('Column blocky')->toContain('Action blocky')
        ->and(formHtml($this->block))->toContain('data-test="form-card-blocky"')
        ->and(listHtml('pages'))->not->toContain('Column blocky')->not->toContain('Action blocky')
        ->and(formHtml($this->page))->not->toContain('data-test="form-card-blocky"');
});

it('still reaches block types from content.*', function () {
    extendTarget('content.*', 'everywhere');

    expect(listHtml('text'))->toContain('Column everywhere')
        ->and(formHtml($this->block))->toContain('data-test="form-card-everywhere"');
});

it('keeps what is registered for one block type on its forms, off the Blocks list', function () {
    extendTarget('content.text', 'texty');

    expect(listHtml('text'))->not->toContain('Column texty')->not->toContain('Action texty')
        ->and(formHtml($this->block))->toContain('data-test="form-card-texty"');
});
