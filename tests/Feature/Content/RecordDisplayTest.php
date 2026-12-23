<?php

use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PostsType;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
});

/**
 * The posts type with a field of every kind a record page prints.
 */
function postsWithEveryField(): PostsType
{
    return new class extends PostsType
    {
        public function fields(): array
        {
            return [
                TextInput::make('maker'),
                Textarea::make('notes'),
                RichEditor::make('summary'),
                Toggle::make('in_stock'),
                Select::make('size')->options(['s' => 'Small', 'l' => 'Large']),
                DatePicker::make('released_on'),
                ColorPicker::make('shade'),
                Gallery::make('photos'),
                TextInput::make('empty'),
            ];
        }
    };
}

it('says when a post was published and gives a page or a term no date', function () {
    app(ContentTypes::class)->register(new PostsType)->register(new CategoriesType);
    config(['hata.panel.timezone' => 'Europe/Kyiv']);

    $post = Entry::factory()->published()->create(['type' => 'posts', 'published_at' => '2026-03-04 23:30:00']);
    $page = Entry::factory()->published()->create();
    $term = Entry::factory()->published()->create(['type' => 'categories']);
    $undated = Entry::factory()->create(['type' => 'posts', 'status' => 'draft', 'published_at' => null]);

    expect($post->publishedOn())->toBe('March 5, 2026')
        ->and($page->publishedOn())->toBeNull()
        ->and($term->publishedOn())->toBeNull()
        ->and($undated->publishedOn())->toBeNull();
});

it('leads a breadcrumb trail through the type\'s list when it has one', function () {
    app(ContentTypes::class)->register(new PostsType);

    $post = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'News', 'slug' => 'news', 'path' => 'news']);
    $postUk = Entry::factory()->published()->translationOf($post, 'uk')->create(['title' => 'Новина', 'slug' => 'novyna', 'path' => 'novyna']);
    $page = Entry::factory()->published()->create(['title' => 'About us']);

    expect($post->breadcrumbs())->toBe([['label' => 'Posts', 'url' => url('/posts')], ['label' => 'News', 'url' => null]])
        ->and($postUk->breadcrumbs()[0]['url'])->toBe(url('/uk/posts'))
        ->and($page->breadcrumbs())->toBe([['label' => 'About us', 'url' => null]])
        ->and(app(ContentTypes::class)->get('pages')->listUrl('en'))->toBeNull();
});

it('hands a record\'s fields over as rows a view prints without knowing the field classes', function () {
    app(ContentTypes::class)->register(postsWithEveryField());

    $post = Entry::factory()->published()->create(['type' => 'posts', 'fields' => [
        'maker' => 'Waiz',
        'notes' => "Line one\nLine two",
        'summary' => '<p>Rich <strong>text</strong></p>',
        'in_stock' => true,
        'size' => 'l',
        'released_on' => '2026-03-05',
        'shade' => '#0B5FAE',
        'photos' => [1, 2],
        'empty' => '',
    ]]);

    $rows = collect($post->displayFields())->keyBy('name');

    expect($rows->keys()->all())->toBe(['maker', 'notes', 'summary', 'in_stock', 'size', 'released_on', 'shade'])
        ->and($rows['maker'])->toBe(['name' => 'maker', 'label' => 'Maker', 'kind' => 'text', 'value' => 'Waiz'])
        ->and($rows['notes'])->toMatchArray(['kind' => 'multiline', 'value' => "Line one\nLine two"])
        ->and($rows['summary']['kind'])->toBe('html')
        ->and($rows['summary']['value'])->toBeInstanceOf(HtmlString::class)
        ->and((string) $rows['summary']['value'])->toContain('<strong>text</strong>')
        ->and($rows['in_stock'])->toMatchArray(['label' => 'In stock', 'kind' => 'text', 'value' => __('hata::content.public.yes')])
        ->and($rows['size'])->toMatchArray(['kind' => 'text', 'value' => 'Large'])
        ->and($rows['released_on'])->toMatchArray(['kind' => 'date', 'value' => 'March 5, 2026', 'iso' => '2026-03-05'])
        ->and($rows['shade'])->toMatchArray(['kind' => 'color', 'value' => '#0b5fae']);
});

it('prints a malformed stored date as it is', function () {
    app(ContentTypes::class)->register(postsWithEveryField());

    $post = Entry::factory()->published()->create(['type' => 'posts', 'fields' => ['released_on' => 'soon']]);

    expect($post->displayFields()[0])->toMatchArray(['kind' => 'date', 'value' => 'soon', 'iso' => 'soon']);
});

it('gives the language switcher its links: this page\'s translation, else that language\'s home', function () {
    $about = Entry::factory()->published()->create(['title' => 'About us', 'slug' => 'about-us', 'path' => 'about-us']);
    Entry::factory()->published()->translationOf($about, 'uk')->create(['title' => 'Про нас', 'slug' => 'pro-nas', 'path' => 'pro-nas']);
    Entry::factory()->published()->create(['title' => 'Alone', 'slug' => 'alone', 'path' => 'alone']);

    $this->get('/about-us')->assertOk();

    expect(app(ContentLocales::class)->switcher())->toBe([
        ['code' => 'en', 'name' => 'English', 'hreflang' => 'en', 'url' => url('/about-us'), 'current' => true],
        ['code' => 'uk', 'name' => 'Українська', 'hreflang' => 'uk', 'url' => url('/uk/pro-nas'), 'current' => false],
    ]);

    $this->get('/alone')->assertOk();

    expect(app(ContentLocales::class)->switcher()[1]['url'])->toBe(url('/uk'));
});

it('hands over every field of a record ready to print, its files and links in one query each', function () {
    app(ContentTypes::class)->register(new class extends PostsType
    {
        public function fields(): array
        {
            return [
                TextInput::make('maker'),
                MediaFile::make('cover')->accept('image')->shared(),
                Gallery::make('photos'),
                Repeater::make('steps')->schema([TextInput::make('text'), MediaFile::make('picture')->accept('image'), Link::make('link')]),
            ];
        }
    });
    [$cover, $photo, $picture] = Media::factory()->count(3)->create()->all();
    $page = Entry::factory()->published()->create(['title' => 'Delivery']);
    $post = Entry::factory()->published()->create([
        'type' => 'posts',
        'shared' => ['cover' => $cover->id],
        'fields' => [
            'maker' => 'Mill',
            'photos' => [$photo->id, 999999],
            'steps' => [['text' => 'Pour', 'picture' => $picture->id, 'link' => ['kind' => 'entry', 'group' => $page->entry_group_id]], ['text' => 'Stir', 'picture' => null, 'link' => null]],
        ],
    ]);
    DB::enableQueryLog();

    $fields = $post->publicFields();

    expect(DB::getQueryLog())->toHaveCount(2)
        ->and($fields['maker'])->toBe('Mill')
        ->and($fields['cover']->id)->toBe($cover->id)
        ->and(array_column($fields['photos'], 'id'))->toBe([$photo->id])
        ->and($fields['steps'][0]['picture']->id)->toBe($picture->id)
        ->and($fields['steps'][0]['link'])->toBe(['url' => $page->url(), 'label' => 'Delivery', 'current' => false])
        ->and($fields['steps'][1])->toBe(['text' => 'Stir', 'picture' => null, 'link' => null]);
});
