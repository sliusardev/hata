<?php

use Hata\Models\Entry;
use Hata\Models\ResourceRedirect;
use Hata\Rules\ResourceSlug;
use Hata\Support\Content\ContentTypes;
use Hata\Support\PublicSite\PathPrefix;
use Hata\Support\Resources\ResourcePaths;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\ProductsType;

/**
 * Content's slugs and paths on the resource address engine (`ResourcePaths`, through `HasPublicAddress` on `Entry`):
 * what `EntryPaths` and `EntrySlug` did before release 6b, with the same expectations.
 */
beforeEach(function () {
    app(ContentTypes::class)->register(new ProductsType);
    $this->pages = app(ContentTypes::class)->get('pages');
    $this->paths = app(ResourcePaths::class);
});

/**
 * A page saved without a slug, which the engine makes from the title.
 */
function titledPage(string $title, string $locale = 'en', ?Entry $parent = null): Entry
{
    return Entry::factory()->page()->inLocale($locale)->create(['title' => $title, 'slug' => '', 'parent_id' => $parent?->id]);
}

/**
 * @return list<string> the validation errors of a slug typed for a page
 */
function slugErrors(string $slug, ?Entry $parent = null, ?Entry $ignore = null, string $locale = 'en'): array
{
    $record = $ignore ?? new Entry(['type' => 'pages', 'locale' => $locale]);
    $record->setAttribute('parent_id', $parent?->id);
    $record->setRelation('parent', $parent);
    $rule = new ResourceSlug(app(ContentTypes::class)->get('pages'), $record);

    return Validator::make(['slug' => $slug], ['slug' => [$rule]])->errors()->get('slug');
}

/**
 * A root page with `$count` descendants spread over three levels.
 *
 * @return array{0: Entry, 1: list<Entry>}
 */
function pageTree(int $count): array
{
    $root = Entry::factory()->page()->create(['slug' => 'root']);
    $last = [-1 => $root];
    $all = [];

    for ($i = 0; $i < $count; $i++) {
        $level = $i % 3;
        $all[] = $last[$level] = Entry::factory()->childOf($last[$level - 1])->create();
    }

    return [$root, $all];
}

test('a title becomes the slug and the path, the type\'s key when it gives none', function () {
    $parent = titledPage('Pro nas');

    expect($parent->slug)->toBe('pro-nas')
        ->and($parent->path)->toBe('pro-nas')
        ->and(titledPage('Delivery', parent: $parent)->path)->toBe('pro-nas/delivery')
        ->and(titledPage('!!!')->path)->toBe('pages');
});

test('a taken path gets a number, trashed records included, in the record\'s language only', function () {
    $first = titledPage('Pro nas');

    expect(titledPage('Pro nas')->path)->toBe('pro-nas-2')
        ->and(titledPage('Pro nas', 'uk')->path)->toBe('pro-nas');

    $first->delete();

    $third = titledPage('Pro nas');
    $first->restore();

    // a restored record keeps its own path
    expect($third->path)->toBe('pro-nas-3')
        ->and($first->fresh()->path)->toBe('pro-nas');
});

test('a free slug is never a reserved name at the top and is looked for under the parent', function () {
    expect(titledPage('Admin')->path)->toBe('admin-2');

    $parent = Entry::factory()->page()->create(['slug' => 'info']);

    expect(titledPage('Admin', parent: $parent)->path)->toBe('info/admin')
        ->and(titledPage('Admin', parent: $parent)->path)->toBe('info/admin-2');
});

test('the free slug agrees with the slug rule on what is reserved', function (string $title, string $expected) {
    $page = titledPage($title);

    expect($page->slug)->toBe($expected)
        ->and(slugErrors($page->slug, ignore: $page))->toBe([]);
})->with([
    'a type base' => ['Products', 'products-2'],
    'a route' => ['Admin', 'admin-2'],
    'a language code' => ['En', 'en-2'],
    'a free name' => ['About', 'about'],
]);

test('a post\'s path is held in its own type: a page may sit at the same path', function () {
    $post = Entry::factory()->create(['type' => 'products', 'slug' => 'about']);
    $page = titledPage('About');

    expect($post->path)->toBe('about')
        ->and($page->path)->toBe('about')
        ->and(Entry::factory()->create(['type' => 'products', 'slug' => 'about'])->path)->toBe('about-2');
});

test('the slug rule refuses a bad format', function (string $slug) {
    expect(slugErrors($slug))->not->toBe([]);
})->with(['About', 'a--b', '-a', 'a-', 'a b', 'a/b', 'a trailing newline' => "about\n"]);

test('the slug rule refuses reserved names at the top level', function (string $slug) {
    expect(slugErrors($slug))->not->toBe([]);
})->with(['admin', 'login', 'storage', 'en', 'products']);

test('the slug rule accepts a reserved name below a parent', function () {
    $parent = Entry::factory()->page()->create(['slug' => 'info']);

    expect(slugErrors('admin', $parent))->toBe([])
        ->and(slugErrors('about'))->toBe([]);
});

test('the slug rule refuses a taken sibling, trashed or not, and lets the record keep its own', function () {
    $page = Entry::factory()->page()->create(['slug' => 'about']);

    expect(slugErrors('about'))->toBe([__('hata::resources.form.slug.taken')])
        ->and(slugErrors('about', null, $page))->toBe([])
        ->and(slugErrors('about', null, null, 'uk'))->toBe([]);

    $page->delete();

    expect(slugErrors('about'))->toBe([__('hata::resources.form.slug.taken_trashed')]);
});

test('the slug rule refuses a path over 255 characters', function () {
    $parent = Entry::factory()->page()->create(['slug' => 'info']);
    Entry::withoutEvents(fn () => $parent->forceFill(['path' => str_repeat('a', 250)])->saveQuietly());

    expect(slugErrors(str_repeat('b', 256)))->not->toBe([])
        ->and(slugErrors('bbbbb', $parent))->not->toBe([])
        ->and(slugErrors('bbbb', $parent))->toBe([]);
});

test('the slug rule messages are translated', function () {
    expect(slugErrors('About')[0])->toBe(__('hata::resources.form.slug.format'))
        ->and(slugErrors('admin')[0])->toBe(__('hata::resources.form.slug.reserved'));
});

test('moving a page rewrites every descendant and keeps the old paths as redirects', function () {
    [$root, $descendants] = pageTree(50);
    $old = Entry::query()->whereKey(collect($descendants)->pluck('id'))->pluck('path', 'id');
    $descendants[0]->delete();
    $other = Entry::factory()->page()->inLocale('uk')->create(['slug' => 'root']);
    $product = Entry::factory()->create(['type' => 'products', 'slug' => 'root']);

    $root->update(['slug' => 'moved']);

    expect($root->fresh()->path)->toBe('moved')
        ->and(Entry::withTrashed()->ofType('pages')->where('path', 'like', 'root%')->where('locale', 'en')->count())->toBe(0)
        ->and($other->fresh()->path)->toBe('root')
        ->and($product->fresh()->path)->toBe('root')
        ->and(ResourceRedirect::count())->toBe(51);

    foreach ($descendants as $descendant) {
        $path = Entry::withTrashed()->find($descendant->id)->path;

        expect($path)->toBe('moved'.substr($old[$descendant->id], 4));
        expect(ResourceRedirect::where('path', $old[$descendant->id])->value('record_key'))->toBe($descendant->id);
    }

    expect(ResourceRedirect::where('path', 'root')->first())
        ->record_key->toBe($root->id)
        ->resource->toBe('pages')
        ->locale->toBe('en');
});

test('moving costs the same number of queries whatever the number of descendants', function () {
    $count = function (int $descendants): int {
        [$root] = pageTree($descendants);

        DB::enableQueryLog();
        $root->update(['slug' => 'moved-'.$descendants]);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        return $queries;
    };

    $small = $count(2);

    expect($count(50))->toBe($small);
});

test('a save that changes no slug, parent or language asks nothing about the address', function () {
    $page = Entry::factory()->page()->create(['slug' => 'about']);

    DB::enableQueryLog();
    $page->update(['title' => 'About us']);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->filter(fn (string $sql): bool => str_contains($sql, 'resource_redirects') || str_starts_with(strtolower($sql), 'select'))->all())->toBe([]);
});

test('moving onto a path held by a redirect removes that redirect', function () {
    $first = Entry::factory()->page()->create(['slug' => 'old']);
    $second = Entry::factory()->page()->create(['slug' => 'x']);

    $first->update(['slug' => 'new']);

    expect(ResourceRedirect::where('path', 'old')->exists())->toBeTrue();

    $second->update(['slug' => 'old']);

    expect(ResourceRedirect::where('path', 'old')->exists())->toBeFalse()
        ->and(ResourceRedirect::where('path', 'x')->value('record_key'))->toBe($second->id)
        ->and($second->fresh()->path)->toBe('old');
});

test('moving a page back drops its own redirect and moving on again records the path once', function () {
    $page = Entry::factory()->page()->create(['slug' => 'a']);

    $page->update(['slug' => 'b']);
    $page->update(['slug' => 'a']);

    expect(ResourceRedirect::pluck('path')->all())->toBe(['b']);

    $page->update(['slug' => 'b']);

    expect(ResourceRedirect::pluck('path')->all())->toBe(['a']);
});

test('saving the same slug stores no redirect', function () {
    $page = Entry::factory()->page()->create(['slug' => 'a']);

    $page->update(['slug' => 'a']);

    expect(ResourceRedirect::count())->toBe(0);
});

test('a redirect row that already exists for an old path is pointed at the record that left it', function () {
    $gone = Entry::factory()->page()->create(['slug' => 'a']);
    $gone->update(['slug' => 'b']);

    $holder = Entry::factory()->page()->create(['slug' => 'a']);
    $holder->update(['slug' => 'c']);

    expect(ResourceRedirect::where('path', 'a')->count())->toBe(1)
        ->and(ResourceRedirect::where('path', 'a')->value('record_key'))->toBe($holder->id);
});

test('the statement of a move names the table with the connection\'s prefix and keeps to the type and language', function () {
    DB::connection()->setTablePrefix('kit_');

    try {
        // Nothing runs (the tables are not really prefixed here); the statement is what is checked.
        $rows = ResourcePaths::narrow(Entry::query()->withoutGlobalScopes(), [$this->pages])->where('entries.locale', 'en');
        $statements = collect(DB::pretend(fn () => PathPrefix::replace($rows, 'old', 'new')));
    } finally {
        DB::connection()->setTablePrefix('');
    }

    // one spelling for every grammar: MySQL's backticks, PostgreSQL's `::text` cast before `like`
    $query = str_replace(['`', '::text'], ['"', ''], $statements[0]['query']);

    expect($statements)->toHaveCount(1)
        ->and($query)->toStartWith('UPDATE "kit_entries" SET')
        ->toContain('"kit_entries"."type" = \'pages\'', '"kit_entries"."locale" = \'en\'', '"kit_entries"."path" like \'old/%\'');
});

test('moving a page gives its descendants a new updated_at', function () {
    [$root, $descendants] = pageTree(2);
    $before = $descendants[0]->fresh()->updated_at;

    $this->travel(1)->hour();
    $root->update(['slug' => 'moved']);

    expect($descendants[0]->fresh()->updated_at->gt($before))->toBeTrue();
});

test('a block type\'s record gets an internal slug, unique in its type and language, with nothing reserved', function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    $first = Entry::factory()->create(['type' => 'banners', 'title' => 'Login', 'slug' => '']);
    $second = Entry::factory()->create(['type' => 'banners', 'title' => 'Login', 'slug' => '']);

    expect($first->path)->toBe('login')
        ->and($second->path)->toBe('login-2')
        ->and(Entry::factory()->inLocale('uk')->create(['type' => 'banners', 'title' => 'Login', 'slug' => ''])->path)->toBe('login')
        ->and(ResourceRedirect::count())->toBe(0);

    $first->update(['title' => 'Other']);

    expect($first->fresh()->path)->toBe('login');
});

/**
 * A second tree type, `docs` at `/docs`, sharing `entries` with the pages.
 */
function registerDocsType(): void
{
    app(ContentTypes::class)->register(new class extends ProductsType
    {
        public function key(): string
        {
            return 'docs';
        }

        public function hierarchical(): bool
        {
            return true;
        }

        public function base(string $locale): ?string
        {
            return 'docs';
        }
    });
}

test('a parent of another type on the shared table is refused, on a plain save and in the save lock', function () {
    registerDocsType();
    $page = Entry::factory()->page()->create(['slug' => 'about']);
    $docs = app(ContentTypes::class)->get('docs');
    $refused = fn (Closure $save) => expect($save)->toThrow(fn (ValidationException $exception) => expect($exception->errors())
        ->toBe(['parent_id' => [__('hata::resources.form.address.parent_type')]]));

    // an import or a crafted payload: the page's moves would never rewrite the child's path
    $refused(fn () => Entry::factory()->create(['type' => 'docs', 'slug' => 'intro', 'parent_id' => $page->id]));
    $refused(fn () => $this->paths->lockForSave($docs, new Entry(['type' => 'docs', 'locale' => 'en', 'parent_id' => $page->id])));

    $guide = Entry::factory()->create(['type' => 'docs', 'slug' => 'guide']);
    $guide->parent_id = $page->id;
    $refused(fn () => $guide->save());

    expect(Entry::query()->where('type', 'docs')->pluck('path')->all())->toBe(['guide'])
        ->and(Entry::factory()->create(['type' => 'docs', 'slug' => 'intro', 'parent_id' => $guide->id])->path)->toBe('guide/intro');
});

test('PathPrefix::replace() moves the trashed rows below too, whatever global scopes the query carries', function () {
    $root = Entry::factory()->page()->create(['slug' => 'old']);
    $trashed = Entry::factory()->childOf($root)->create(['slug' => 'gone']);
    $trashed->delete();

    expect(PathPrefix::replace(Entry::query()->where('type', 'pages')->where('locale', 'en'), 'old', 'new'))->toBe(1)
        ->and(Entry::withTrashed()->find($trashed->id)->path)->toBe('new/gone');
});

test('an entry of a type no content type has keeps the path it is given, and without one is refused by name', function () {
    $kept = Entry::factory()->create(['type' => 'retired', 'slug' => 'old', 'path' => 'old']);

    expect($kept->fresh()->path)->toBe('old')
        ->and(fn () => Entry::factory()->create(['type' => 'retired', 'slug' => 'new', 'path' => '']))
        ->toThrow(InvalidArgumentException::class, '[retired]');
});
