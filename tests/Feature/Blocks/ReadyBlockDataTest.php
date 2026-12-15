<?php

use Hata\Blocks\Blocks;
use Hata\Content\BlockType;
use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;

beforeEach(function () {
    seedRolesAndPermissions();

    app(ContentTypes::class)
        ->register(new TextBlock)
        ->register(new ContactsBlock)
        ->register(new SliderBlock)
        ->register(new MenuBlock);

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
        'theme' => 'blocks',
    ]);
});

/**
 * A published block placed for every page.
 *
 * @param  array<string, mixed>  $fields
 */
function readyBlock(string $type, string $position, array $fields = [], string $title = 'Block'): Entry
{
    $block = Entry::factory()->published()->create(['type' => $type, 'title' => $title, 'fields' => $fields]);

    if ($type === 'contacts') {
        $block->update(['shared' => array_intersect_key($fields, array_flip(['phones', 'email', 'map_url']))]);
    }

    BlockPlacement::query()->create([
        'entry_group_id' => $block->entry_group_id,
        'position' => $position,
        'order' => 0,
        'visibility' => 'all',
        'targets' => null,
        'fallback' => false,
    ]);

    return $block;
}

function readyPage(): Entry
{
    return Entry::factory()->published()->create(['title' => 'About us', 'slug' => 'about-us', 'path' => 'about-us']);
}

it('hands a contacts block over checked: phones with tel links, an e-mail and a map link only when valid', function () {
    readyPage();
    readyBlock('contacts', 'footer', [
        'phones' => "+38 (056) 732-44-22\n\n call the office \n(050) 320 26 60",
        'email' => ' office@example.com ',
        'address' => " 10 Example Street\nKyiv ",
        'hours' => '   ',
        'map_url' => 'javascript:alert(1)',
    ]);

    $this->get('/about-us')->assertOk();

    expect(block_fields('footer'))->toBe([
        'phones' => [
            ['label' => '+38 (056) 732-44-22', 'href' => 'tel:+380567324422'],
            ['label' => 'call the office', 'href' => null],
            ['label' => '(050) 320 26 60', 'href' => 'tel:0503202660'],
        ],
        'email' => 'office@example.com',
        'address' => "10 Example Street\nKyiv",
        'hours' => null,
        'map_url' => null,
    ]);
});

it('drops an e-mail that is not one and keeps a web map address', function () {
    readyPage();
    readyBlock('contacts', 'footer', ['email' => 'not an e-mail', 'map_url' => 'https://maps.example.com/place']);

    $this->get('/about-us')->assertOk();

    expect(block_fields('footer'))
        ->toMatchArray(['phones' => [], 'email' => null, 'map_url' => 'https://maps.example.com/place']);
});

it('draws checked contacts with Hata\'s own view', function () {
    readyPage();
    readyBlock('contacts', 'footer', ['phones' => "+380 44 000 00 00\nask for Olena", 'email' => 'broken']);

    $html = $this->get('/about-us')->assertOk()->getContent();

    expect($html)->toContain('<a href="tel:+380440000000">+380 44 000 00 00</a>')
        ->and($html)->toContain('<li>ask for Olena</li>')
        ->and($html)->not->toContain('mailto:');
});

it('drops the slides that have nothing to show', function () {
    readyPage();
    $image = Media::factory()->image()->create();
    readyBlock('slider', 'header', ['slides' => [
        ['image' => null, 'title' => null, 'text' => '', 'link' => null],
        ['image' => $image->id, 'title' => null, 'text' => null, 'link' => null],
        ['image' => 999999, 'title' => null, 'text' => null, 'link' => ['kind' => 'entry', 'group' => 999999]],
        ['image' => null, 'title' => 'Only words', 'text' => null, 'link' => null],
    ]]);

    $this->get('/about-us')->assertOk();

    $slides = block_fields('header')['slides'];

    expect($slides)->toHaveCount(2)
        ->and($slides[0]['image']->id)->toBe($image->id)
        ->and($slides[1]['title'])->toBe('Only words');
});

it('marks a menu item as active when it is the page shown or leads to it through its children', function () {
    $about = readyPage();
    $team = Entry::factory()->published()->create(['title' => 'Team', 'slug' => 'team', 'path' => 'team']);
    readyBlock('menu', 'header', ['items' => [
        ['id' => 'a', 'label' => 'Company', 'link' => ['kind' => 'url', 'url' => '/company'], 'children' => [
            ['id' => 'b', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => []],
            ['id' => 'c', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $team->entry_group_id], 'children' => []],
        ]],
        ['id' => 'd', 'label' => 'Elsewhere', 'link' => ['kind' => 'url', 'url' => '/elsewhere'], 'children' => []],
    ]]);

    $this->get('/about-us')->assertOk();

    $items = block_fields('header')['items'];

    expect([$items[0]['current'], $items[0]['active']])->toBe([false, true])
        ->and([$items[0]['children'][0]['current'], $items[0]['children'][0]['active']])->toBe([true, true])
        ->and($items[0]['children'][1]['active'])->toBeFalse()
        ->and($items[1]['active'])->toBeFalse();
});

it('gives the fields of the first block of a position, and none for an empty position', function () {
    readyPage();
    readyBlock('contacts', 'footer', ['email' => 'first@example.com']);
    readyBlock('contacts', 'footer', ['email' => 'second@example.com'])->group->placement()->update(['order' => 5]);

    $this->get('/about-us')->assertOk();

    expect(block_fields('sidebar'))->toBe([])
        ->and(app(Blocks::class)->fieldsIn('footer')['email'])->toBe('first@example.com');
});

it('draws a block with the theme\'s view of its type in that position before its view of the type', function () {
    readyPage();
    readyBlock('text', 'sidebar', title: 'In the sidebar');
    readyBlock('text', 'footer', title: 'In the footer');

    $html = $this->get('/about-us')->assertOk()->getContent();

    expect($html)->toContain('SIDEBAR text: In the sidebar')
        ->and($html)->toContain('THEME text: In the footer')
        ->and($html)->not->toContain('THEME text: In the sidebar');
});

it('hands a block type\'s builder over as its blocks of a declared kind, each with its fields ready to print, files in one query', function () {
    app(ContentTypes::class)->register(new class extends BlockType
    {
        public function key(): string
        {
            return 'sections';
        }

        public function navigationIcon(): string
        {
            return 'rectangle-group';
        }

        public function fields(): array
        {
            return [Builder::make('content')->blocks([
                Block::make('hero')->schema([MediaFile::make('image')->accept('image'), TextInput::make('title')]),
                Block::make('faq')->schema([Repeater::make('items')->schema([TextInput::make('question'), RichEditor::make('answer')])]),
            ])];
        }
    });
    $image = Media::factory()->image()->create();
    readyPage();
    readyBlock('sections', 'footer', ['content' => [
        ['type' => 'hero', 'data' => ['image' => $image->id, 'title' => 'Hi']],
        ['type' => 'gone', 'data' => ['title' => 'Removed kind']],
        ['type' => 'faq', 'data' => ['items' => [['question' => 'Why?', 'answer' => '<p>Because</p>']]]],
    ]]);

    $this->get('/about-us')->assertOk();
    $content = block_fields('footer')['content'];

    expect(array_column($content, 'type'))->toBe(['hero', 'faq'])
        ->and($content[0]['data']['image']?->is($image))->toBeTrue()
        ->and($content[0]['data']['title'])->toBe('Hi')
        ->and($content[1]['data']['items'][0]['question'])->toBe('Why?')
        ->and((string) $content[1]['data']['items'][0]['answer'])->toBe('<p>Because</p>');
});
