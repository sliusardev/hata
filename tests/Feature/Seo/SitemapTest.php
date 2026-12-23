<?php

use App\Models\User;
use Hata\Actions\Resources\LinkTranslation;
use Hata\Actions\Settings\SetContentTypeActive;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PostsType;
use Hata\Content\Types\TagsType;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\ProductsType;

beforeEach(function () {
    app(ContentTypes::class)->register(new PostsType)->register(new CategoriesType)->register(new TagsType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [
            ['code' => 'en', 'active' => true],
            ['code' => 'uk', 'active' => true],
            ['code' => 'de', 'active' => true],
            ['code' => 'fr', 'active' => false],
        ],
        'content_default_locale' => 'en',
    ]);
});

/**
 * The sitemap's body.
 */
function sitemap(): string
{
    return test()->get('/sitemap.xml')->assertOk()->streamedContent();
}

/**
 * @return list<string> every <loc>
 */
function sitemapLocs(string $xml): array
{
    preg_match_all('#<loc>([^<]+)</loc>#', $xml, $matches);

    return $matches[1];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function sitemapEntry(string $type, string $slug, string $locale = 'en', array $attributes = [], string $state = 'published'): Entry
{
    return Entry::factory()->{$state}()->create(['type' => $type, 'locale' => $locale, 'slug' => $slug, 'path' => $slug, ...$attributes]);
}

it('answers with the headers of a cacheable xml file and no cookie', function () {
    $response = $this->get('/sitemap.xml')->assertOk()->assertCookieMissing((string) config('session.cookie'));

    expect($response->headers->get('Content-Type'))->toBe('application/xml; charset=utf-8')
        ->and($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=3600');
});

it('lists the home of every active language with alternates between them, once a home record exists', function () {
    // A home record in English only: the other languages' homes are the plain home, still listed.
    $this->useHomeType();
    homeRecord('en');

    $xml = sitemap();

    expect(sitemapLocs($xml))->toBe([url('/'), url('/uk'), url('/de')])
        ->and($xml)->toContain('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">')
        ->and($xml)->toContain('<xhtml:link rel="alternate" hreflang="uk" href="'.url('/uk').'"/>')
        ->and($xml)->toContain('<xhtml:link rel="alternate" hreflang="en" href="'.url('/').'"/>')
        ->and($xml)->not->toContain('/fr')
        ->and($xml)->not->toContain(url('/home'));
});

it('lists a page with its translation as two urls with mutual alternates', function () {
    $about = sitemapEntry('pages', 'about');
    sitemapEntry('pages', 'pro-nas', 'uk', ['entry_group_id' => $about->entry_group_id]);

    $xml = sitemap();

    expect(sitemapLocs($xml))->toContain(url('/about'), url('/uk/pro-nas'))
        ->and(substr_count($xml, '<xhtml:link rel="alternate" hreflang="en" href="'.url('/about').'"/>'))->toBe(2)
        ->and(substr_count($xml, '<xhtml:link rel="alternate" hreflang="uk" href="'.url('/uk/pro-nas').'"/>'))->toBe(2)
        ->and($xml)->toContain('<lastmod>'.$about->updated_at->utc()->toAtomString().'</lastmod>');
});

it('leaves out whatever is not public', function () {
    $draft = sitemapEntry('pages', 'draft', state: 'draft');
    $scheduled = sitemapEntry('pages', 'scheduled', state: 'scheduled');
    $trashed = sitemapEntry('pages', 'trashed');
    $trashed->delete();
    sitemapEntry('pages', 'francais', 'fr');
    sitemapEntry('pages', 'live');

    $locs = sitemapLocs(sitemap());

    expect($locs)->toContain(url('/live'))->not->toContain(url('/draft'), url('/scheduled'), url('/trashed'), url('/fr/francais'));
});

it('leaves out a switched-off type, its list and the terms that only it filed', function () {
    $post = sitemapEntry('posts', 'hello');
    $tag = sitemapEntry('tags', 'news');
    DB::table('entry_terms')->insert(['entry_id' => $post->id, 'term_id' => $tag->id]);

    expect(sitemapLocs(sitemap()))->toContain(url('/posts/hello'), url('/posts'), url('/tags/news'));

    app(SetContentTypeActive::class)->handle(User::factory()->withRole('admin')->create(), 'posts', false);

    expect(sitemapLocs(sitemap()))->not->toContain(url('/posts/hello'), url('/posts'), url('/tags/news'));
});

it('lists a term only while a public record of an active type is filed under it', function () {
    $draft = sitemapEntry('posts', 'unseen', state: 'draft');
    $live = sitemapEntry('posts', 'seen');
    $onlyDraft = sitemapEntry('tags', 'only-draft');
    $withLive = sitemapEntry('tags', 'with-live');
    sitemapEntry('tags', 'empty');
    DB::table('entry_terms')->insert([
        ['entry_id' => $draft->id, 'term_id' => $onlyDraft->id],
        ['entry_id' => $live->id, 'term_id' => $withLive->id],
    ]);

    expect(sitemapLocs(sitemap()))->toContain(url('/tags/with-live'))->not->toContain(url('/tags/only-draft'), url('/tags/empty'));
});

it('lists a type list with its newest record and skips it without public records', function () {
    expect(sitemapLocs(sitemap()))->not->toContain(url('/posts'));

    $this->travelTo(now()->subDays(3));
    sitemapEntry('posts', 'old');
    $this->travelTo(now()->addDays(2));
    $new = sitemapEntry('posts', 'new');
    $this->travelBack();

    $xml = sitemap();

    expect(sitemapLocs($xml))->toContain(url('/posts'))
        ->and($xml)->toMatch('#<loc>'.preg_quote(url('/posts'), '#').'</loc><lastmod>'.preg_quote($new->updated_at->utc()->toAtomString(), '#').'</lastmod>#');
});

it('leaves the homes out while no home record exists, since the introduction is not indexed', function () {
    sitemapEntry('pages', 'about');

    expect(sitemapLocs(sitemap()))->toBe([url('/about')]);

    $this->useHomeType();

    expect(sitemapLocs(sitemap()))->toBe([url('/about')]);
});

it('lists the homes while no home record exists when the stored theme has a home of its own', function () {
    sitemapEntry('pages', 'about');
    app(SiteSettings::class)->put(['theme' => 'full']);

    expect(sitemapLocs(sitemap()))->toContain(url('/'), url('/uk'), url('/de'), url('/about'));

    // `partial` has no home: the introduction is drawn, so the homes stay out
    app(SiteSettings::class)->put(['theme' => 'partial']);

    expect(sitemapLocs(sitemap()))->toBe([url('/about')]);
});

it('dates a home by its record where public, else by the newest public record of its language', function () {
    $this->useHomeType();
    $this->travelTo(now()->subDays(2));
    $page = sitemapEntry('pages', 'pro-nas', 'uk');
    $this->travelBack();
    $home = homeRecord('en');
    homeRecord('uk', ['status' => 'draft', 'published_at' => null]);
    $this->travelTo(now()->addHour());
    $home->touch();
    $this->travelBack();

    $xml = sitemap();

    expect(sitemapLocs($xml))->toContain(url('/'), url('/uk'), url('/de'), url('/uk/pro-nas'))->not->toContain(url('/home'), url('/uk/home'))
        ->and($xml)->toMatch('#<loc>'.preg_quote(url('/'), '#').'</loc><lastmod>'.preg_quote($home->fresh()->updated_at->utc()->toAtomString(), '#').'</lastmod>#')
        ->and($xml)->toMatch('#<loc>'.preg_quote(url('/uk'), '#').'</loc><lastmod>'.preg_quote($page->updated_at->utc()->toAtomString(), '#').'</lastmod>#')
        ->and($xml)->toMatch('#<loc>'.preg_quote(url('/de'), '#').'</loc><xhtml:link#');
});

it('answers 304 with no body and one query when nothing changed', function () {
    sitemapEntry('pages', 'about');

    $lastModified = $this->get('/sitemap.xml')->headers->get('Last-Modified');
    expect($lastModified)->not->toBeNull();

    DB::enableQueryLog();
    $response = $this->get('/sitemap.xml', ['If-Modified-Since' => $lastModified]);
    $queries = count(DB::getQueryLog());

    expect($response->getStatusCode())->toBe(304)
        ->and($response->getContent())->toBeIn(['', false])
        ->and($queries)->toBeLessThanOrEqual(1);
});

it('moves Last-Modified when a scheduled record goes live without a write', function () {
    $this->travelTo(now()->subDays(2));
    sitemapEntry('pages', 'old');
    $this->travelTo(now()->addDay());
    $soon = sitemapEntry('pages', 'soon', attributes: ['published_at' => now()->addDays(3)]);
    $this->travelBack();

    $before = $this->get('/sitemap.xml')->headers->get('Last-Modified');

    $this->travelTo($soon->published_at->addMinute());
    $after = $this->get('/sitemap.xml')->headers->get('Last-Modified');

    expect(strtotime($after))->toBeGreaterThan(strtotime($before))
        ->and(strtotime($after))->toBe($soon->published_at->getTimestamp());
});

/**
 * The Last-Modified header of the sitemap, as a timestamp.
 */
function sitemapLastModified(): int
{
    return (int) strtotime((string) test()->get('/sitemap.xml')->headers->get('Last-Modified'));
}

it('moves Last-Modified when a record is filed under an existing term', function () {
    $post = sitemapEntry('posts', 'open-day', attributes: ['title' => 'Open day']);
    $news = sitemapEntry('categories', 'news', attributes: ['title' => 'News']);
    $admin = User::factory()->withRole('admin')->create();

    // A first save stores the record the way the form does, so the second one changes nothing but its terms.
    $this->actingAs($admin);
    Livewire::test('hata::admin.resources.edit', ['resource' => 'posts', 'record' => $post->id])->call('save')->assertHasNoErrors();

    $before = sitemapLastModified();
    $this->travelTo(now()->addHour());

    Livewire::test('hata::admin.resources.edit', ['resource' => 'posts', 'record' => $post->id])
        ->set('data.terms_categories.ids', [(string) $news->id])
        ->call('save')
        ->assertHasNoErrors();

    expect(sitemapLastModified())->toBeGreaterThan($before);
});

it('moves Last-Modified when a translation is linked', function () {
    $en = sitemapEntry('pages', 'about');
    $uk = sitemapEntry('pages', 'pro-nas', 'uk');
    $admin = User::factory()->withRole('admin')->create();

    $before = sitemapLastModified();
    $this->travelTo(now()->addHour());

    app(LinkTranslation::class)->handle($admin, $en->type(), $en, $uk);

    expect(sitemapLastModified())->toBeGreaterThan($before)
        ->and($uk->fresh()->updated_at->getTimestamp())->toBeLessThan($before + 1);
});

it('keeps Last-Modified when a setting the sitemap does not read is saved', function () {
    sitemapEntry('pages', 'about');

    $before = sitemapLastModified();

    // The media probe rewrites its stored-only settings every 30 minutes to a day.
    $this->travelTo(now()->addHour());
    app(SiteSettings::class)->putStoredOnly(['media_direct_state' => 'ok', 'media_direct_checked_at' => now()->getTimestamp()]);

    expect(sitemapLastModified())->toBe($before);
});

it('moves Last-Modified when the home record is edited', function () {
    $this->useHomeType();
    $home = homeRecord('en');

    $before = sitemapLastModified();
    $this->travelTo(now()->addHour());
    $home->update(['title' => 'Welcome back']);

    expect(sitemapLastModified())->toBeGreaterThan($before);
});

/**
 * A taxonomy `topics` of the products.
 */
function sitemapTopics(bool $inSitemap = true): TagsType
{
    return new class($inSitemap) extends TagsType
    {
        public function __construct(private bool $listed) {}

        public function key(): string
        {
            return 'topics';
        }

        public function base(string $locale): ?string
        {
            return 'topics';
        }

        public function taxonomyOf(): array
        {
            return ['products'];
        }

        public function inSitemap(): bool
        {
            return $this->listed;
        }
    };
}

it('leaves out the list of a type without a public list, and keeps its records', function () {
    app(ContentTypes::class)->register($type = new class extends ProductsType
    {
        public function hasPublicList(): bool
        {
            return false;
        }
    });
    sitemapEntry('products', 'drill');

    $this->get('/products')->assertNotFound();

    expect(sitemapLocs(sitemap()))->toContain(url('/products/drill'))->not->toContain(url('/products'))
        ->and($type->hasList('en'))->toBeFalse()
        ->and($type->listUrl('en'))->toBeNull()
        ->and(list_url('products'))->toBeNull();
});

it('leaves out a type that is not in the sitemap, and keeps the terms its records are filed under', function () {
    app(ContentTypes::class)->register(new class extends ProductsType
    {
        public function inSitemap(): bool
        {
            return false;
        }
    })->register(sitemapTopics());
    $post = sitemapEntry('products', 'hello');
    $tag = sitemapEntry('topics', 'news');
    DB::table('entry_terms')->insert(['entry_id' => $post->id, 'term_id' => $tag->id]);

    expect(sitemapLocs(sitemap()))->toContain(url('/topics/news'))->not->toContain(url('/products/hello'), url('/products'));
});

it('leaves out a taxonomy that is not in the sitemap', function () {
    app(ContentTypes::class)->register(new ProductsType)->register(sitemapTopics(inSitemap: false));
    $post = sitemapEntry('products', 'hello');
    $tag = sitemapEntry('topics', 'news');
    DB::table('entry_terms')->insert(['entry_id' => $post->id, 'term_id' => $tag->id]);

    expect(sitemapLocs(sitemap()))->toContain(url('/products/hello'))->not->toContain(url('/topics/news'));
});

it('lists only what a type\'s own public query leaves open, with no query more', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        sitemap();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    app(ContentTypes::class)->register(new class extends ProductsType
    {
        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()->where('title', '!=', 'Secret');
        }
    })->register(sitemapTopics());
    $secret = sitemapEntry('products', 'secret', attributes: ['title' => 'Secret']);
    $open = sitemapEntry('products', 'open', attributes: ['title' => 'Open']);
    sitemapEntry('products', 'taiemnyi', 'uk', ['title' => 'Secret', 'entry_group_id' => $open->entry_group_id]);
    $hidden = sitemapEntry('topics', 'only-secret');
    $shown = sitemapEntry('topics', 'with-open');
    DB::table('entry_terms')->insert([
        ['entry_id' => $secret->id, 'term_id' => $hidden->id],
        ['entry_id' => $open->id, 'term_id' => $shown->id],
    ]);

    $this->get('/products/secret')->assertNotFound();
    $xml = sitemap();

    expect(sitemapLocs($xml))->toContain(url('/products/open'), url('/topics/with-open'), url('/products'))
        ->not->toContain(url('/products/secret'), url('/uk/products/taiemnyi'), url('/uk/products'), url('/topics/only-secret'))
        ->and($xml)->not->toContain('taiemnyi')
        // Last-Modified, the records, the lists' dates and the terms, as for types that narrow nothing
        ->and($count())->toBe(4);
});
