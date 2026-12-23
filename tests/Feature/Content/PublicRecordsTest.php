<?php

use Hata\Blocks\MenuLink;
use Hata\Blocks\MenuResolver;
use Hata\Content\Types\PagesType;
use Hata\Content\Types\PostsType;
use Hata\Content\Types\TagsType;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\PublicRecords;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\ProductsType;

beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    app(ContentTypes::class)->register(new ProductsType);
});

function countQueries(Closure $work): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

test('records() gives a flat type newest first, public only, in the page\'s language, and a second call asks nothing', function () {
    $image = Media::factory()->image(800, 600)->create();
    $old = Entry::factory()->published()->create(['type' => 'products', 'slug' => 'old', 'path' => 'old', 'published_at' => now()->subDays(9)]);
    $new = Entry::factory()->published()->create(['type' => 'products', 'slug' => 'new', 'path' => 'new', 'published_at' => now()->subDay(), 'image_id' => $image->id]);
    Entry::factory()->draft()->create(['type' => 'products', 'slug' => 'draft', 'path' => 'draft']);
    Entry::factory()->scheduled()->create(['type' => 'products', 'slug' => 'later', 'path' => 'later']);
    Entry::factory()->published()->inLocale('uk')->create(['type' => 'products', 'slug' => 'inshe', 'path' => 'inshe']);

    $queries = countQueries(function () use ($new, $old) {
        expect(records('products')->modelKeys())->toBe([$new->id, $old->id])
            ->and(records('products')->first()->relationLoaded('image'))->toBeTrue();
    });

    // the records and their images
    expect($queries)->toBe(2)
        ->and(records('products', limit: 1)->modelKeys())->toBe([$new->id]);
});

test('records() lists a hierarchical type by address and narrows it by template and to the top', function () {
    $section = Entry::factory()->page()->published()->create(['slug' => 'b-section', 'path' => 'b-section', 'template' => 'section']);
    $first = Entry::factory()->page()->published()->create(['slug' => 'a-section', 'path' => 'a-section', 'template' => 'section']);
    $nested = Entry::factory()->page()->published()->childOf($section)->create(['slug' => 'inner', 'template' => 'section']);
    Entry::factory()->page()->published()->create(['slug' => 'plain', 'path' => 'plain']);

    expect(records('pages', template: 'section')->modelKeys())->toBe([$first->id, $section->id, $nested->id])
        ->and(records('pages', template: 'section', top: true)->modelKeys())->toBe([$first->id, $section->id])
        ->and(records('pages', template: 'missing'))->toBeEmpty();
});

test('records() is empty for a type that is switched off or not registered', function () {
    Entry::factory()->published()->create(['type' => 'products', 'slug' => 'chair', 'path' => 'chair']);
    app(SiteSettings::class)->put(['content_disabled_types' => ['products']]);

    expect(records('products'))->toBeEmpty()
        ->and(records('nothing'))->toBeEmpty()
        ->and(content_type('products'))->toBeNull()
        ->and(list_url('products'))->toBeNull();
});

test('a record gives its public subpages by address and its public parent, each asked once', function () {
    $section = Entry::factory()->page()->published()->create(['slug' => 'catalog', 'path' => 'catalog']);
    $second = Entry::factory()->page()->published()->childOf($section)->create(['slug' => 'b-item']);
    $first = Entry::factory()->page()->published()->childOf($section)->create(['slug' => 'a-item']);
    Entry::factory()->page()->draft()->childOf($section)->create(['slug' => 'hidden']);
    Entry::factory()->page()->published()->childOf($first)->create(['slug' => 'deeper']);

    $queries = countQueries(function () use ($section, $first, $second) {
        expect($section->subpages()->modelKeys())->toBe([$first->id, $second->id])
            ->and($section->subpages()->first()->relationLoaded('image'))->toBeTrue()
            ->and($first->parentPage()?->id)->toBe($section->id)
            ->and($first->parentPage()?->id)->toBe($section->id);
    });

    // the subpages (none has an image) and the parent
    expect($queries)->toBe(2)
        ->and($section->parentPage())->toBeNull();
});

test('a record under a draft has no parent to show, and a flat type has no subpages', function () {
    $draft = Entry::factory()->page()->draft()->create(['slug' => 'soon', 'path' => 'soon']);
    $child = Entry::factory()->page()->published()->childOf($draft)->create(['slug' => 'ready']);
    $product = Entry::factory()->published()->create(['type' => 'products', 'slug' => 'chair', 'path' => 'chair']);

    expect($child->parentPage())->toBeNull()
        ->and($product->subpages())->toBeEmpty();
});

test('a list never holds more than the cap', function () {
    expect(PublicRecords::MAX)->toBe(200);

    Entry::factory()->published()->count(3)->sequence(fn ($sequence) => ['slug' => "p{$sequence->index}", 'path' => "p{$sequence->index}"])->create(['type' => 'products']);

    expect(records('products', limit: 0))->toHaveCount(1)
        ->and(records('products', limit: 5000))->toHaveCount(3);
});

test('home_url() and list_url() are the addresses in the page\'s language', function () {
    expect(home_url())->toBe(url('/'))
        ->and(list_url('products'))->toBe(url('/products'))
        ->and(content_type('products')?->key())->toBe('products');
});

test('a type\'s own public query leaves its records out of lists, subpages, parents, menus and term pages', function () {
    app(ContentTypes::class)->register(new class extends PagesType
    {
        public function key(): string
        {
            return 'docs';
        }

        public function base(string $locale): ?string
        {
            return 'docs';
        }

        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()->where('title', '!=', 'Secret');
        }
    });
    app(ContentTypes::class)->register(new class extends PostsType
    {
        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()->where('title', '!=', 'Secret');
        }
    })->register(new TagsType);
    $section = Entry::factory()->published()->create(['type' => 'docs', 'title' => 'Section', 'slug' => 'section', 'path' => 'section']);
    $open = Entry::factory()->published()->childOf($section)->create(['type' => 'docs', 'title' => 'Open', 'slug' => 'open']);
    $secret = Entry::factory()->published()->childOf($section)->create(['type' => 'docs', 'title' => 'Secret', 'slug' => 'secret']);
    $under = Entry::factory()->published()->childOf($secret)->create(['type' => 'docs', 'title' => 'Under', 'slug' => 'under']);
    $post = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Secret', 'slug' => 'post', 'path' => 'post']);
    $tag = Entry::factory()->published()->create(['type' => 'tags', 'title' => 'News', 'slug' => 'news', 'path' => 'news']);
    $post->terms()->attach($tag->id);

    $links = app()->makeWith(MenuResolver::class, ['locale' => 'en']);
    $entry = fn (Entry $record): array => ['kind' => MenuLink::KIND_ENTRY, 'group' => $record->entry_group_id];
    $links->load(array_filter([MenuLink::from($entry($open)), MenuLink::from($entry($secret))]));

    expect(records('docs')->modelKeys())->toBe([$section->id, $open->id, $under->id])
        ->and($section->subpages()->modelKeys())->toBe([$open->id])
        ->and($under->parentPage())->toBeNull()
        ->and($open->parentPage()?->id)->toBe($section->id)
        ->and($links->link($entry($open))['url'] ?? null)->toBe(url('/docs/section/open'))
        ->and($links->link($entry($secret)))->toBeNull()
        ->and($tag->type()->getPublicRecordsQuery($tag)?->count())->toBe(0);
});
