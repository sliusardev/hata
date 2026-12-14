<?php

use App\Models\User;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PostsType;
use Hata\Content\Types\TagsType;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;

/**
 * The cost of opening a content list (an HTTP request, the second one: the first warms what a process loads once),
 * measured on the content list before it moved onto the resource list (release 6a, Task 3 Step 1) and held since: the
 * list may not cost more, and costs the same for 1 and 20 records.
 */
const CONTENT_LIST_QUERY_BASELINE = ['pages' => 6, 'posts' => 8, 'posts_term' => 9];

beforeEach(function () {
    app(ContentTypes::class)->register(new PostsType)->register(new CategoriesType)->register(new TagsType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->actingAs(User::factory()->withRole('admin')->create());
});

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
        Entry::factory()->translationOf($post, 'uk')->create();
        $post->terms()->attach([$category->id, $tag->id]);
    }
}

/**
 * The list's queries at each address: a tree of pages, posts with their terms, posts narrowed to a category.
 *
 * @return array{pages: int, posts: int, posts_term: int}
 */
function contentListCosts(): array
{
    $category = Entry::query()->ofType('categories')->value('id');

    return [
        'pages' => contentListQueries('/admin/content/pages'),
        'posts' => contentListQueries('/admin/content/posts'),
        'posts_term' => contentListQueries('/admin/content/posts?term[categories]='.$category),
    ];
}

it('costs no more queries than the content list before the resource list', function () {
    seedContentList(1);
    $few = contentListCosts();
    seedContentList(19);
    $many = contentListCosts();

    foreach (CONTENT_LIST_QUERY_BASELINE as $list => $baseline) {
        expect($few[$list])->toBeLessThanOrEqual($baseline, "{$list} with 1 record")
            ->and($many[$list])->toBeLessThanOrEqual($baseline, "{$list} with 20 records");
    }
});
