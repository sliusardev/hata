<?php

use App\Models\User;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PostsType;
use Hata\Content\Types\TagsType;
use Hata\Enums\EntryStatus;
use Hata\Forms\Components\Select;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Lists\ArchiveHandler;

/**
 * The cost of opening a content list (an HTTP request, the second one: the first warms what a process loads once),
 * measured on the content list before it moved onto the resource list (release 6a, Task 3 Step 1) and held since: the
 * list may not cost more, and costs the same for 1 and 20 records.
 */
const CONTENT_LIST_QUERY_BASELINE = ['pages' => 6, 'posts' => 8, 'posts_term' => 9, 'pages_title' => 6];

beforeEach(function () {
    app(ContentTypes::class)->register(new PostsType)->register(new CategoriesType)->register(new TagsType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true], ['code' => 'pl', 'active' => false]],
        'content_default_locale' => 'en',
    ]);

    $this->actingAs(User::factory()->withRole('admin')->create());
});

/**
 * @param  list<string>  $permissions
 */
function contentViewer(array $permissions = []): User
{
    return User::factory()->withPermissions(['admin.access', 'pages.view', ...$permissions])->create(['name' => 'Viewer']);
}

/**
 * @param  array<string, mixed>  $query
 */
function entryList(array $query = [], string $type = 'pages'): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => $type]);
}

function rowOf(Entry $entry, ?int $depth = null): string
{
    return $depth === null ? 'data-test="entry-row-'.$entry->id.'"' : 'data-depth="'.$depth.'" data-depth-of="'.$entry->id.'"';
}

function contentListQueries(string $address): int
{
    test()->get($address)->assertOk();

    $count = 0;
    DB::listen(function () use (&$count): void {
        $count++;
    });

    test()->get($address)->assertOk();

    return $count;
}

/**
 * Pages in a tree, each with a translation, an author and an image; posts filed under a category and a tag.
 */
function seedContentList(int $count): void
{
    $category = Entry::query()->ofType('categories')->first() ?? Entry::factory()->published()->create(['type' => 'categories', 'title' => 'News', 'slug' => 'news', 'path' => 'news']);
    $tag = Entry::query()->ofType('tags')->first() ?? Entry::factory()->published()->create(['type' => 'tags', 'title' => 'Hot', 'slug' => 'hot', 'path' => 'hot']);
    $parent = null;

    foreach (range(1, $count) as $index) {
        $author = User::factory()->create();
        $media = Media::factory()->create();
        $slug = 'page-'.$index.'-'.Str::random(6);
        $page = Entry::factory()->published()->create([
            'type' => 'pages', 'title' => 'Page '.$index, 'slug' => $slug, 'path' => $parent !== null ? $parent->path.'/'.$slug : $slug,
            'parent_id' => $parent?->id, 'author_id' => $author->id, 'image_id' => $media->id,
        ]);
        Entry::factory()->translationOf($page, 'uk')->create();
        $parent = $index % 3 === 0 ? null : $page;

        $post = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Post '.$index, 'slug' => 'post-'.$slug, 'path' => 'post-'.$slug, 'author_id' => $author->id]);
        Entry::factory()->translationOf($post, 'uk')->create(['author_id' => $author->id]);
        $post->terms()->attach([$category->id, $tag->id]);
    }
}

/**
 * The list's queries at each address: a tree of pages, posts with their terms, posts narrowed to a category.
 *
 * @return array{pages: int, posts: int, posts_term: int, pages_title: int}
 */
function contentListCosts(): array
{
    $category = Entry::query()->ofType('categories')->value('id');

    return [
        'pages' => contentListQueries('/admin/content/pages'),
        'posts' => contentListQueries('/admin/content/posts'),
        'posts_term' => contentListQueries('/admin/content/posts?filter[categories]='.$category),
        'pages_title' => contentListQueries('/admin/content/pages?sort=title&dir=asc'),
    ];
}

it('costs no more queries than the content list before the resource list, the same for 1 and 20 records', function () {
    seedContentList(1);
    $few = contentListCosts();
    seedContentList(19);
    $many = contentListCosts();

    foreach (CONTENT_LIST_QUERY_BASELINE as $list => $baseline) {
        expect($few[$list])->toBeLessThanOrEqual($baseline, "{$list} with 1 record")
            ->and($many[$list])->toBeLessThanOrEqual($baseline, "{$list} with 20 records");
    }

    expect($many)->toBe($few);
});

it('is the resource list, at the content addresses, for a user who may view, edit or create', function (string $permission) {
    $this->actingAs(User::factory()->withPermissions(['admin.access', $permission])->create());
    Entry::factory()->create(['title' => 'About the company']);

    $this->get(route('admin.content.index', 'pages'))->assertOk()->assertSee('About the company')->assertSeeLivewire('hata::admin.resources.index');
})->with(['pages.view', 'pages.edit', 'pages.create']);

it('refuses a guest, a user without the type and an unknown type', function () {
    auth()->logout();
    $this->get(route('admin.content.index', 'pages'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $this->get(route('admin.content.index', 'pages'))->assertForbidden();

    $this->actingAs(contentViewer());
    $this->get('/admin/content/unknown')->assertNotFound();
});

it('counts every tab in one query and lists what each holds', function () {
    $this->actingAs(contentViewer());
    Entry::factory()->published()->count(2)->sequence(['title' => 'Live one'], ['title' => 'Live two'])->create();
    Entry::factory()->draft()->create(['title' => 'Draft one']);
    Entry::factory()->create(['title' => 'Dateless one', 'status' => EntryStatus::Published, 'published_at' => null]);
    Entry::factory()->scheduled()->create(['title' => 'Future one']);
    Entry::factory()->create(['title' => 'Binned one'])->delete();
    Entry::factory()->inLocale('uk')->published()->create(['title' => 'Other language']);

    $list = entryList(['filter' => ['locale' => 'en']]);

    expect($list->get('counts'))->toBe(['all' => 5, 'published' => 2, 'drafts' => 2, 'scheduled' => 1, 'trash' => 1]);

    $list->assertSee(['Live one', 'Draft one', 'Dateless one', 'Future one'])->assertDontSee(['Binned one', 'Other language']);

    $list->set('tab', 'published')->assertSee(['Live one', 'Live two'])->assertDontSee(['Draft one', 'Future one']);
    $list->set('tab', 'drafts')->assertSee(['Draft one', 'Dateless one'])->assertDontSee(['Live one', 'Future one']);
    $list->set('tab', 'scheduled')->assertSee('Future one')->assertDontSee(['Live one', 'Draft one']);
    $list->set('tab', 'trash')->assertSee('Binned one')->assertDontSee(['Live one', 'Draft one']);

    entryList(['tab' => 'nonsense'])->assertSet('tab', 'all')->assertSee('Live one');
});

it('finds Cyrillic titles whatever their case', function (string $term) {
    $this->actingAs(contentViewer());
    Entry::factory()->create(['title' => 'Про компанію']);
    Entry::factory()->create(['title' => 'Контакти']);

    entryList()->set('search', $term)->assertSee('Про компанію')->assertDontSee('Контакти');
})->with(['компанію', 'КОМПАНІЮ', 'пРо КоМ']);

it('lists a hierarchical type in tree order, indented by depth', function () {
    $this->actingAs(contentViewer());
    $about = Entry::factory()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    Entry::factory()->create(['title' => 'About us sibling', 'slug' => 'about-us', 'path' => 'about-us']);
    $team = Entry::factory()->childOf($about)->create(['title' => 'Team', 'slug' => 'team', 'path' => 'about/team']);
    $lead = Entry::factory()->childOf($team)->create(['title' => 'Lead', 'slug' => 'lead', 'path' => 'about/team/lead']);
    Entry::factory()->create(['title' => 'Contacts', 'slug' => 'contacts', 'path' => 'contacts']);

    entryList()
        ->assertSet('sort', '')
        ->assertSeeInOrder(['About', 'Team', 'Lead', 'About us sibling', 'Contacts'])
        ->assertSeeHtml([rowOf($about, 0), rowOf($team, 1), rowOf($lead, 2)])
        ->assertDontSeeHtml('data-test="tree-order"');
});

it('indents only on All without a search or a filter, and keeps the tree order in the other tabs', function () {
    $this->actingAs(contentViewer());
    $about = Entry::factory()->published()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    $team = Entry::factory()->childOf($about)->published()->create(['title' => 'Team', 'slug' => 'team', 'path' => 'about/team']);
    $about->update(['status' => EntryStatus::Draft]);

    entryList()->assertSeeHtml(rowOf($team, 1));
    entryList(['filter' => ['locale' => 'en']])->assertSeeHtml(rowOf($team, 1));
    entryList(['tab' => 'published'])->assertSeeHtml(rowOf($team))->assertDontSeeHtml('data-depth-of="'.$team->id.'"');
    entryList(['q' => 'team'])->assertSeeHtml(rowOf($team))->assertDontSeeHtml('data-depth-of="'.$team->id.'"');
});

it('sorts by title and goes back to the tree order with the Tree order button', function () {
    $this->actingAs(contentViewer());
    Entry::factory()->create(['title' => 'Zebra', 'slug' => 'a-first', 'path' => 'a-first']);
    Entry::factory()->create(['title' => 'Apple', 'slug' => 'z-last', 'path' => 'z-last']);

    entryList()
        ->assertSeeInOrder(['Zebra', 'Apple'])
        ->call('sortBy', 'title')
        ->assertSet('sort', 'title')
        ->assertSeeInOrder(['Apple', 'Zebra'])
        ->assertSeeHtml('data-test="tree-order"')
        ->call('resetSort')
        ->assertSet('sort', '')
        ->assertSeeInOrder(['Zebra', 'Apple'])
        ->call('sortBy', 'password')
        ->assertSet('sort', '');
});

it('lists every language by default, each tree in the site\'s order of languages', function () {
    $this->actingAs(contentViewer());
    Entry::factory()->inLocale('uk')->create(['title' => 'Абетка', 'slug' => 'a', 'path' => 'a']);
    Entry::factory()->create(['title' => 'Zebra', 'slug' => 'z', 'path' => 'z']);
    Entry::factory()->create(['title' => 'Middle', 'slug' => 'm', 'path' => 'm']);

    entryList()
        ->assertSet('filters', [])
        ->assertSeeInOrder(['Middle', 'Zebra', 'Абетка']);
});

it('remembers the chosen language in the session and opens in it', function () {
    $this->actingAs(contentViewer());
    Entry::factory()->create(['title' => 'English page']);
    Entry::factory()->inLocale('uk')->create(['title' => 'Українська сторінка']);

    entryList()->set('filters.locale', 'uk')->assertSee('Українська сторінка')->assertDontSee('English page');
    expect(session('content.pages.locale'))->toBe('uk');

    entryList()->assertSee('Українська сторінка')->assertDontSee('English page')
        ->set('filters.locale', '')->assertSee('English page');

    expect(session('content.pages.locale'))->toBe('');
    entryList()->assertSee(['English page', 'Українська сторінка']);

    // a language that is not the site's lists every language
    entryList(['filter' => ['locale' => 'de']])->assertSee(['English page', 'Українська сторінка']);
});

it('shows the language chips of a row, linking to a translation or to creating it', function () {
    $this->actingAs(contentViewer(['pages.create']));
    $page = Entry::factory()->published()->create(['title' => 'Group page']);
    $uk = Entry::factory()->translationOf($page, 'uk')->create();
    $alone = Entry::factory()->published()->create(['title' => 'Alone']);

    entryList(['filter' => ['locale' => 'en']])
        ->assertSeeHtml('data-test="translations-'.$page->id.'"')
        ->assertSee(route('admin.content.edit', ['resource' => 'pages', 'record' => $uk->id]), false)
        ->assertSee(route('admin.content.create', ['resource' => 'pages', 'from' => $alone->id, 'locale' => 'uk']));

    app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true]], 'content_default_locale' => 'en']);

    entryList()->assertDontSeeHtml('data-test="translations-'.$page->id.'"')->assertDontSeeHtml('data-test="list-filter-locale"');
});

it('draws the title, the home badge, the state, the author and the date of each row', function () {
    $this->actingAs(contentViewer());
    $home = Entry::factory()->page()->published()->create(['title' => 'Home', 'slug' => 'home', 'path' => 'home', 'author_id' => auth()->id()]);
    $draft = Entry::factory()->draft()->create(['title' => 'A draft']);
    config(['hata.content.home_page' => $home->id]);

    entryList()
        ->assertSee(route('admin.content.edit', ['resource' => 'pages', 'record' => $home->id]), false)
        ->assertSeeHtml('data-test="home-page-badge-'.$home->id.'"')
        ->assertDontSeeHtml('data-test="home-page-badge-'.$draft->id.'"')
        ->assertSeeHtml('data-test="entry-state-'.$draft->id.'" data-state="draft"')
        ->assertSee('Viewer')
        ->assertSee(__('hata::content.list.columns.updated'));
});

it('offers what the actor may do in the row menu, View on site included', function () {
    $page = Entry::factory()->published()->create(['title' => 'Public page']);

    $this->actingAs(contentViewer());
    entryList()
        ->assertSee($page->url(), false)
        ->assertDontSeeHtml("confirmRowAction('delete', {$page->id})")
        ->assertDontSeeHtml('data-test="create-record"');

    $this->actingAs(contentViewer(['pages.edit', 'pages.delete', 'pages.create']));
    entryList()->assertSeeHtml("confirmRowAction('delete', {$page->id})")->assertSeeHtml('data-test="create-record"');
});

it('runs a row action registered on content.* on a content list', function () {
    $page = Entry::factory()->published()->create(['title' => 'Public page']);
    ArchiveHandler::$calls = [];
    Hata::rowActions('content.*')->add(new RowAction('mark', 'Mark', 'star', handler: ArchiveHandler::class));

    entryList()->assertSeeHtml("confirmRowAction('mark', {$page->id})")->call('runRowAction', 'mark', $page->id);
    $post = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'A post', 'slug' => 'a-post', 'path' => 'a-post']);
    entryList([], 'posts')->assertSeeHtml("confirmRowAction('mark', {$post->id})");

    expect(ArchiveHandler::$calls)->toBe([[Entry::class, $page->id, false]]);
});

it('moves a row to the trash with the pages under it, saying so first', function () {
    $parent = Entry::factory()->create(['title' => 'Parent', 'slug' => 'parent', 'path' => 'parent']);
    $child = Entry::factory()->childOf($parent)->create(['slug' => 'child', 'path' => 'parent/child']);
    $translation = Entry::factory()->translationOf($parent, 'uk')->create(['slug' => 'parent', 'path' => 'parent']);

    $this->actingAs(contentViewer());
    entryList()->call('confirmRowAction', 'delete', $parent->id)->assertForbidden();

    $this->actingAs(contentViewer(['pages.delete']));
    entryList()
        ->call('confirmRowAction', 'delete', $parent->id)
        ->assertSet('showDeleteModal', true)
        ->assertSeeHtml('data-test="delete-descendants"')
        ->assertSee(trans_choice('hata::resources.trash.with_descendants', 1))
        ->call('deleteRecord', $parent->id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === trans_choice('hata::resources.messages.trashed_with_descendants', 1, ['title' => 'Parent']));

    expect(Entry::withTrashed()->find($parent->id)->trashed())->toBeTrue()
        ->and(Entry::withTrashed()->find($child->id)->trashed())->toBeTrue()
        ->and($translation->fresh()->trashed())->toBeFalse()
        ->and(Entry::withTrashed()->find($child->id)->deleted_at->equalTo(Entry::withTrashed()->find($parent->id)->deleted_at))->toBeTrue();
});

it('keeps the home page from the row and the bulk delete', function () {
    $home = Entry::factory()->page()->published()->create(['title' => 'Home', 'slug' => 'home', 'path' => 'home']);
    $other = Entry::factory()->create(['title' => 'Other', 'slug' => 'other', 'path' => 'other']);
    config(['hata.content.home_page' => $home->id]);

    entryList()->call('deleteRecord', $home->id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger');

    entryList()->set('selected', [(string) $home->id, (string) $other->id])->call('confirmBulkAction', 'delete')->call('runPendingBulkAction');

    expect($home->fresh()->trashed())->toBeFalse()->and(Entry::withTrashed()->find($other->id)->trashed())->toBeTrue();
});

it('restores a row with its trashed parents, and the pages that went with it', function () {
    $parent = Entry::factory()->create(['title' => 'Parent', 'slug' => 'parent', 'path' => 'parent']);
    $child = Entry::factory()->childOf($parent)->create(['title' => 'Child', 'slug' => 'child', 'path' => 'parent/child']);
    $grandchild = Entry::factory()->childOf($child)->create(['title' => 'Grandchild', 'slug' => 'g', 'path' => 'parent/child/g']);
    $admin = auth()->user();
    app(DeleteRecord::class)->handle($admin, app(Resources::class)->find('pages'), $parent);

    $this->actingAs(contentViewer(['pages.delete']));
    entryList(['tab' => 'trash'])->call('confirmRowAction', 'restore', $child->id)->assertForbidden();

    $this->actingAs(contentViewer(['pages.edit']));
    entryList(['tab' => 'trash'])->call('confirmRowAction', 'restore', $child->id);

    expect($parent->fresh()->trashed())->toBeFalse()
        ->and($child->fresh()->trashed())->toBeFalse()
        ->and($grandchild->fresh()->trashed())->toBeFalse();
});

it('deletes a trashed row for good with the pages under it, saying how many', function () {
    $parent = Entry::factory()->create(['title' => 'Old parent', 'slug' => 'old', 'path' => 'old']);
    Entry::factory()->childOf($parent)->count(2)->sequence(['slug' => 'a', 'path' => 'old/a'], ['slug' => 'b', 'path' => 'old/b'])->create();
    app(DeleteRecord::class)->handle(auth()->user(), app(Resources::class)->find('pages'), $parent);

    $this->actingAs(contentViewer(['pages.edit']));
    entryList(['tab' => 'trash'])->call('confirmRowAction', 'force-delete', $parent->id)->assertForbidden();

    $this->actingAs(contentViewer(['pages.delete']));
    entryList(['tab' => 'trash'])
        ->call('confirmRowAction', 'force-delete', $parent->id)
        ->assertSet('showRowActionModal', true)
        ->assertSee(trans_choice('hata::resources.trash.with_descendants', 2))
        ->call('runPendingRowAction');

    expect(Entry::withTrashed()->count())->toBe(0)
        ->and(DB::table('entry_groups')->count())->toBe(0);

    entryList()->call('confirmRowAction', 'force-delete', Entry::factory()->create()->id)->assertNotFound();
});

it('empties the trash of the language shown, with pages.delete', function () {
    $english = Entry::factory()->create();
    $ukrainian = Entry::factory()->inLocale('uk')->create();
    $live = Entry::factory()->create();
    $english->delete();
    $ukrainian->delete();

    $this->actingAs(contentViewer(['pages.edit']));
    entryList(['tab' => 'trash'])->assertDontSeeHtml('data-test="empty-trash"');

    $this->actingAs(contentViewer(['pages.delete']));
    entryList(['tab' => 'trash', 'filter' => ['locale' => 'uk']])
        ->assertSeeHtml('data-test="empty-trash"')
        ->call('confirmEmptyTrash')
        ->assertSee(trans_choice('hata::resources.trash.empty_confirm', 1))
        ->call('emptyTrash');

    expect(Entry::withTrashed()->pluck('id')->sort()->values()->all())->toBe([$english->id, $live->id]);
});

it('publishes and unpublishes picked rows, never those in the trash', function () {
    $first = Entry::factory()->draft()->create();
    $second = Entry::factory()->draft()->create();
    $binned = Entry::factory()->draft()->create(['deleted_at' => now()]);

    $this->actingAs(contentViewer(['pages.delete']));
    entryList()->assertDontSeeHtml('data-test="bulk-action-publish"');

    $this->actingAs(contentViewer(['pages.edit']));
    entryList()
        ->set('selected', [(string) $first->id, (string) $second->id, (string) $binned->id])
        ->call('confirmBulkAction', 'publish')
        ->assertSet('selected', []);

    expect($first->fresh()->isPublic())->toBeTrue()
        ->and($second->fresh()->isPublic())->toBeTrue()
        ->and(Entry::withTrashed()->find($binned->id)->status)->toBe(EntryStatus::Draft);

    entryList()->set('selected', [(string) $first->id])->call('confirmBulkAction', 'unpublish');

    expect($first->fresh()->status)->toBe(EntryStatus::Draft);

    entryList()->call('confirmRowAction', 'publish', $first->id);

    expect($first->fresh()->isPublic())->toBeTrue();
});

it('narrows posts by a term of their taxonomy', function () {
    $news = Entry::factory()->published()->create(['type' => 'categories', 'title' => 'News', 'slug' => 'news', 'path' => 'news']);
    $filed = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Filed post', 'slug' => 'filed', 'path' => 'filed']);
    Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Loose post', 'slug' => 'loose', 'path' => 'loose']);
    $filed->terms()->attach($news->id);

    entryList([], 'posts')
        ->assertSeeHtml(['data-test="list-filter-categories"', 'data-test="list-filter-tags"'])
        ->assertSee(['Filed post', 'Loose post', 'Categories', 'Tags']);

    entryList(['filter' => ['categories' => (string) $news->id]], 'posts')->assertSee('Filed post')->assertDontSee('Loose post');
    entryList(['filter' => ['categories' => '999999']], 'posts')->assertSee(['Filed post', 'Loose post']);
    entryList()->assertDontSeeHtml('data-test="list-filter-categories"');
});

it('sends a block type\'s list to the Blocks page', function () {
    app(ContentTypes::class)->register(new TextBlock);

    $this->get(route('admin.content.index', 'text'))->assertRedirect(route('admin.blocks', ['type' => 'text']));
});

it('prunes the trash when the list opens, at most once an hour', function () {
    $this->withoutDefer();
    $old = Entry::factory()->create();
    $old->delete();
    Entry::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(31)]);

    entryList();
    expect(Entry::withTrashed()->find($old->id))->toBeNull();

    $again = Entry::factory()->create();
    $again->delete();
    Entry::withTrashed()->whereKey($again->id)->update(['deleted_at' => now()->subDays(31)]);

    entryList();
    expect(Entry::withTrashed()->find($again->id))->not->toBeNull();

    Cache::flush();
    entryList();
    expect(Entry::withTrashed()->find($again->id))->toBeNull();
});

it('reads only the columns a row needs, never the body, the excerpt, the SEO texts or the search index', function () {
    Entry::factory()->published()->create(['title' => 'Heavy', 'body' => '<p>'.str_repeat('Long body ', 50).'</p>']);

    $record = entryList()->instance()->records->first();
    $expected = app(Resources::class)->get('pages')->getTableSelect();

    expect(array_keys($record->getAttributes()))->toEqualCanonicalizing($expected)
        ->and($record->getAttributes())->not->toHaveKeys(['body', 'search_index', 'excerpt', 'seo_title', 'seo_description']);
});

it('opens a flat type newest published first, by the Date column', function () {
    $this->travelTo('2026-03-04 10:00:00');
    Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Old news', 'slug' => 'old', 'path' => 'old', 'published_at' => '2026-01-01 08:00:00']);
    Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Fresh news', 'slug' => 'fresh', 'path' => 'fresh', 'published_at' => '2026-03-01 08:00:00']);
    Entry::query()->where('slug', 'old')->update(['updated_at' => '2026-03-04 09:00:00']);

    entryList([], 'posts')
        ->assertSee([__('hata::content.list.columns.date'), __('hata::content.list.columns.updated')])
        ->assertSeeInOrder(['Fresh news', 'Old news'])
        ->call('sortBy', 'updated_at')
        ->assertSeeInOrder(['Old news', 'Fresh news']);
});

it('keeps the home page out of the trash when a page above it is trashed, from the row, the bulk bar and the form', function () {
    $parent = Entry::factory()->page()->published()->create(['title' => 'Parent', 'slug' => 'parent', 'path' => 'parent']);
    $home = Entry::factory()->page()->published()->childOf($parent)->create(['title' => 'Home', 'slug' => 'home', 'path' => 'parent/home']);
    config(['hata.content.home_page' => $home->id]);

    entryList()
        ->call('confirmRowAction', 'delete', $parent->id)
        ->assertSeeHtml('data-test="delete-denial"')
        ->call('deleteRecord', $parent->id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === __('hata::content.form.home_locked'));

    entryList()->set('selected', [(string) $parent->id])->call('confirmBulkAction', 'delete')->call('runPendingBulkAction');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $parent->id])
        ->call('confirmDelete')
        ->assertSeeHtml('data-test="delete-denial"')
        ->call('delete');

    expect($parent->fresh()->trashed())->toBeFalse()->and($home->fresh()->trashed())->toBeFalse();
});

it('offers the terms of the language the list shows', function () {
    $news = Entry::factory()->published()->create(['type' => 'categories', 'title' => 'News', 'slug' => 'news', 'path' => 'news']);
    Entry::factory()->published()->translationOf($news, 'uk')->create(['title' => 'Новини', 'slug' => 'novyny', 'path' => 'novyny']);

    expect(entryList([], 'posts')->instance()->listFilterOptions['categories'])->toContain('News (EN)', 'Новини (UK)')
        ->and(entryList(['filter' => ['locale' => 'uk']], 'posts')->instance()->listFilterOptions['categories'])->toBe([
            (string) Entry::query()->where('slug', 'novyny')->value('id') => 'Новини',
        ]);
});

it('counts a bulk restore and delete for good by what each run took', function () {
    $parent = Entry::factory()->create(['title' => 'Parent', 'slug' => 'parent', 'path' => 'parent']);
    $child = Entry::factory()->childOf($parent)->create(['title' => 'Child', 'slug' => 'child', 'path' => 'parent/child']);
    $pages = app(Resources::class)->get('pages');
    app(DeleteRecord::class)->handle(auth()->user(), $pages, $parent);

    entryList(['tab' => 'trash'])
        ->set('selected', [(string) $child->id, (string) $parent->id])
        ->call('confirmBulkAction', 'restore')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === trans_choice('hata::resources.trash.restored_many', 2));

    app(DeleteRecord::class)->handle(auth()->user(), $pages, $parent->fresh());

    entryList(['tab' => 'trash'])
        ->set('selected', [(string) $child->id, (string) $parent->id])
        ->call('confirmBulkAction', 'force-delete')
        ->call('runPendingBulkAction')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === trans_choice('hata::resources.trash.deleted_many', 2));

    expect(Entry::withTrashed()->count())->toBe(0);
});

it('labels a content type\'s column over a Select of its form', function () {
    app(ContentTypes::class)->register(new class extends PostsType
    {
        public function key(): string
        {
            return 'moods';
        }

        public function base(string $locale): ?string
        {
            return 'moods';
        }

        public function fields(): array
        {
            return [Select::make('mood')->options(['calm' => 'Calm mood'])];
        }

        public function table(): array
        {
            return [...parent::table(), TextColumn::make('fields.mood')];
        }
    });

    $column = app(TableColumns::class)->resolve('content.moods')->find('fields.mood');
    $entry = (new Entry)->setAttribute('fields', ['mood' => 'calm']);

    expect(($column->value)($entry, new ListContext('content.moods', null)))->toBe('Calm mood');
});

it('opens and sorts the list of a type whose table leaves out the Date column', function () {
    app(ContentTypes::class)->register(new class extends PostsType
    {
        public function key(): string
        {
            return 'notes';
        }

        public function base(string $locale): ?string
        {
            return 'notes';
        }

        public function table(): array
        {
            return array_values(array_filter(parent::table(), fn ($column): bool => $column->name !== 'date'));
        }
    });
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view'])->create());
    $this->travelTo('2026-03-04 10:00:00');
    Entry::factory()->published()->create(['type' => 'notes', 'title' => 'Old note', 'slug' => 'old', 'path' => 'old', 'published_at' => '2026-01-01 08:00:00']);
    Entry::factory()->published()->create(['type' => 'notes', 'title' => 'New note', 'slug' => 'new', 'path' => 'new', 'published_at' => '2026-03-01 08:00:00']);

    entryList([], 'notes')
        ->assertOk()
        ->assertSeeInOrder(['New note', 'Old note'])
        ->assertDontSee(__('hata::content.list.columns.date'))
        ->call('sortBy', 'title')
        ->assertSeeInOrder(['New note', 'Old note'])
        ->call('sortBy', 'title')
        ->assertSeeInOrder(['Old note', 'New note']);
});

it('shows each record\'s address under its title, in the trash too', function () {
    $post = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Anniversary', 'slug' => 'anniversary', 'path' => 'anniversary']);
    Entry::factory()->translationOf($post, 'uk')->create(['slug' => 'richnytsia', 'path' => 'richnytsia']);
    $binned = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Binned', 'slug' => 'binned', 'path' => 'binned']);
    $binned->delete();

    entryList(type: 'posts')
        ->assertSeeHtml('>/posts/anniversary</span>')
        ->assertSeeHtml('>/uk/posts/richnytsia</span>')
        ->set('tab', 'trash')
        ->assertSeeHtml('>/posts/binned</span>');
});
