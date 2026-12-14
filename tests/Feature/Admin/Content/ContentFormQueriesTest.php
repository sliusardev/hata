<?php

use App\Models\User;
use Hata\Content\Types\CategoriesType;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;

/**
 * The cost of opening a record's edit form, measured on the entry form before it moved onto the resource form
 * (release 6a, Task 2 Step 1) and held since: the form may not cost more.
 */
const CONTENT_FORM_QUERY_BASELINE = 12;

beforeEach(function () {
    seedRolesAndPermissions();

    // A taxonomy of the pages, so the form has terms to show.
    app(ContentTypes::class)->register(new class extends CategoriesType
    {
        public function taxonomyOf(): array
        {
            return ['pages'];
        }
    });

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
});

it('opens the edit form of a page with translations, a parent, terms and an author within the baseline', function () {
    $admin = User::factory()->withRole('admin')->create();
    $author = User::factory()->withRole('editor')->create();

    $parent = Entry::factory()->published()->create(['type' => 'pages', 'title' => 'Company', 'slug' => 'company', 'path' => 'company']);
    $page = Entry::factory()->published()->create([
        'type' => 'pages',
        'title' => 'About',
        'slug' => 'about',
        'path' => 'company/about',
        'parent_id' => $parent->id,
        'author_id' => $author->id,
    ]);
    Entry::factory()->published()->create([
        'type' => 'pages',
        'locale' => 'uk',
        'entry_group_id' => $page->entry_group_id,
        'title' => 'Про нас',
        'slug' => 'pro-nas',
        'path' => 'pro-nas',
    ]);
    $news = Entry::factory()->published()->create(['type' => 'categories', 'title' => 'News', 'slug' => 'news', 'path' => 'news']);
    $events = Entry::factory()->published()->create(['type' => 'categories', 'title' => 'Events', 'slug' => 'events', 'path' => 'events']);
    $page->terms()->attach([$news->id, $events->id]);

    $this->actingAs($admin);

    $count = 0;
    DB::listen(function () use (&$count): void {
        $count++;
    });

    $this->get('/admin/content/pages/'.$page->id.'/edit')->assertOk()->assertSee('About');

    expect($count)->toBeLessThanOrEqual(CONTENT_FORM_QUERY_BASELINE);
});
