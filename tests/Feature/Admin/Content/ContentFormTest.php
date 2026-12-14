<?php

use App\Models\User;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PagesType;
use Hata\Content\Types\PostsType;
use Hata\Content\Types\TagsType;
use Hata\Enums\EntryStatus;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Livewire\Admin\ResourceFormPage;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Hata\Support\Toast;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Forms\SubtitleExtension;
use Tests\Fixtures\ProductsType;

/**
 * The entry form is the resource form (`ResourceFormPage`) at content's addresses: what a content type adds to it
 * (terms, author, template, the block placement, the home page), and content's rules on it.
 */
beforeEach(function () {
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [
            ['code' => 'en', 'active' => true],
            ['code' => 'uk', 'active' => true],
            ['code' => 'pl', 'active' => true],
            ['code' => 'de', 'active' => false],
        ],
        'content_default_locale' => 'en',
    ]);
});

function formEditor(): User
{
    return User::factory()->withRole('editor')->create(['name' => 'Olena']);
}

/**
 * @param  array<string, string>  $query
 */
function createForm(array $query = ['locale' => 'en'], string $type = 'pages'): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.create', ['resource' => $type]);
}

function editForm(Entry $entry): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => $entry->type, 'record' => $entry->id]);
}

/**
 * The posts type with a subtitle per language and a gallery for every language, its taxonomies registered.
 */
function postsWithFields(): PostsType
{
    $type = new class extends PostsType
    {
        public static bool $gallery = true;

        public function fields(): array
        {
            return [TextInput::make('subtitle'), ...(self::$gallery ? [Gallery::make('gallery')->shared()] : [])];
        }
    };
    $type::$gallery = true;

    app(ContentTypes::class)->register($type)->register(new CategoriesType)->register(new TagsType);
    seedRolesAndPermissions();

    return $type;
}

test('a post is created through the resource form with its fields, terms, author and template', function () {
    postsWithFields();
    app(SiteSettings::class)->put(['theme' => 'full']);
    $admin = User::factory()->withRole('admin')->create();
    $author = User::factory()->withPermissions(['posts.create'])->create();
    $this->actingAs($admin);
    $photo = Media::factory()->image()->create();
    $news = Entry::factory()->published()->create(['type' => 'categories', 'title' => 'News', 'slug' => 'news', 'path' => 'news']);

    $this->get('/admin/content/posts/create')->assertOk()->assertSeeHtml('data-test="record-form"');

    $form = createForm(type: 'posts');

    expect($form->instance())->toBeInstanceOf(ResourceFormPage::class);

    $form->set('data.title', 'Launch')
        ->set('address.slug', 'launch')
        ->set('data.fields.subtitle', 'Day one')
        ->set('data.shared.gallery', [$photo->id])
        ->set('data.terms_categories.ids', [(string) $news->id])
        ->set('data.terms_tags.new', ['Spring'])
        ->set('data.template', 'gallery')
        ->set('publication.author_id', (string) $author->id)
        ->call('save')
        ->assertHasNoErrors();

    $post = Entry::query()->where('type', 'posts')->sole();
    $tag = Entry::query()->where('type', 'tags')->sole();

    expect($post->fields)->toBe(['subtitle' => 'Day one'])
        ->and($post->shared)->toBe(['gallery' => [$photo->id]])
        ->and($post->author_id)->toBe($author->id)
        ->and($post->template)->toBe('gallery')
        ->and($post->terms()->pluck('entries.id')->sort()->values()->all())->toBe([$news->id, $tag->id])
        ->and($tag->title)->toBe('Spring');
});

test('a page is created with the actor as author and published, and the form keeps its addresses', function () {
    $this->actingAs($editor = formEditor());

    $form = createForm()
        ->assertSet('publication.status', 'published')
        ->set('data.title', 'About us')
        ->set('address.slug', 'about-us')
        ->set('data.excerpt', 'Who we are')
        ->set('data.body', '<p>Hello</p>')
        ->call('save')
        ->assertHasNoErrors();

    $entry = Entry::query()->where('path', 'about-us')->sole();

    $form->assertRedirect(route('admin.content.edit', ['resource' => 'pages', 'record' => $entry->id]));

    expect(route('admin.content.edit', ['resource' => 'pages', 'record' => $entry->id]))->toBe(app(ContentTypes::class)->get('pages')->getUrl('edit', ['record' => $entry->id]))
        ->and(route('admin.content.create', ['resource' => 'pages']))->toBe(app(ContentTypes::class)->get('pages')->getUrl('create'))
        ->and($entry->author_id)->toBe($editor->id)
        ->and($entry->status)->toBe(EntryStatus::Published)
        ->and($entry->body)->toBe('<p>Hello</p>');
});

test('the new form opens in the requested language and refuses one that is not on the site', function () {
    $this->actingAs(formEditor());

    $this->get(route('admin.content.create', ['resource' => 'pages', 'locale' => 'uk']))->assertOk();
    $this->get(route('admin.content.create', ['resource' => 'pages', 'locale' => 'xx']))->assertNotFound();
    $this->get(route('admin.content.create', ['resource' => 'pages']))->assertOk()->assertSee(__('hata::content.types.pages.new'));

    createForm(['locale' => 'pl'])->assertSet('locale', 'pl');
});

test('editing changes the title, the parent and the slug, and errors stay on their fields', function () {
    $this->actingAs(formEditor());
    $company = Entry::factory()->create(['slug' => 'company', 'path' => 'company']);
    $page = Entry::factory()->create(['title' => 'Team', 'slug' => 'team', 'path' => 'team']);
    Entry::factory()->create(['slug' => 'taken', 'path' => 'company/taken', 'parent_id' => $company->id]);

    editForm($page)
        ->set('data.title', 'Our people')
        ->set('data.parent_id', (string) $company->id)
        ->set('address.slug', 'taken')
        ->call('save')
        ->assertHasErrors('address.slug')
        ->set('address.slug', 'people')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNoRedirect();

    expect($page->fresh())
        ->title->toBe('Our people')
        ->parent_id->toBe($company->id)
        ->path->toBe('company/people');

    createForm()->set('data.title', '')->call('save')->assertHasErrors('data.title');
});

test('the parent offers the tree of the language without the record and what is below it, and a tampered one is a field error', function () {
    $this->actingAs(formEditor());
    $about = Entry::factory()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    $team = Entry::factory()->childOf($about)->create(['title' => 'Team', 'slug' => 'team', 'path' => 'about/team']);
    $lead = Entry::factory()->childOf($team)->create(['title' => 'Lead', 'slug' => 'lead', 'path' => 'about/team/lead']);
    $contacts = Entry::factory()->create(['title' => 'Contacts', 'slug' => 'contacts', 'path' => 'contacts']);
    $foreign = Entry::factory()->inLocale('uk')->create(['title' => 'Ukrainian only']);

    $page = editForm($team)->instance();
    $options = array_keys($page->relatedOptions($page->form->field('parent_id')));

    expect($options)->toContain($about->id, $contacts->id)->not->toContain($team->id, $lead->id, $foreign->id);

    editForm($team)->set('data.parent_id', (string) $foreign->id)->call('save')->assertHasErrors('data.parent_id');
    editForm($about)->set('data.parent_id', (string) $lead->id)->call('save')->assertHasErrors('data.parent_id');
});

test('a translation is filled from its source, takes the parent\'s translation and joins the group', function () {
    $this->actingAs(formEditor());
    $parent = Entry::factory()->create(['slug' => 'company', 'path' => 'company']);
    $parentUk = Entry::factory()->translationOf($parent, 'uk')->create(['slug' => 'kompaniia', 'path' => 'kompaniia']);
    $source = Entry::factory()->childOf($parent)->published()->create([
        'title' => 'Our history', 'slug' => 'history', 'path' => 'company/history', 'excerpt' => 'Since 1990',
    ]);

    createForm(['from' => (string) $source->id, 'locale' => 'uk', 'copy' => '1'])
        ->assertSet('locale', 'uk')
        ->assertSet('data.title', 'Our history')
        ->assertSet('data.excerpt', 'Since 1990')
        ->assertSet('data.parent_id', (string) $parentUk->id)
        ->set('data.title', 'Наша історія')
        ->set('address.slug', 'nasha-istoriia')
        ->call('save')
        ->assertHasNoErrors();

    expect(Entry::query()->where('locale', 'uk')->where('title', 'Наша історія')->sole())
        ->entry_group_id->toBe($source->entry_group_id)
        ->path->toBe('kompaniia/nasha-istoriia');
});

test('opening a translation the group already has goes to its edit page, also when it is in the trash', function () {
    $this->actingAs(formEditor());
    $source = Entry::factory()->create();
    $existing = Entry::factory()->translationOf($source, 'uk')->create();
    $trashed = Entry::factory()->translationOf($source, 'pl')->create(['deleted_at' => now()]);

    $this->get(route('admin.content.create', ['resource' => 'pages', 'from' => $source->id, 'locale' => 'uk']))
        ->assertRedirect(route('admin.content.edit', ['resource' => 'pages', 'record' => $existing->id]));
    $this->get(route('admin.content.create', ['resource' => 'pages', 'from' => $source->id, 'locale' => 'pl']))
        ->assertRedirect(route('admin.content.edit', ['resource' => 'pages', 'record' => $trashed->id]));
    $this->get(route('admin.content.create', ['resource' => 'pages', 'from' => 999999, 'locale' => 'uk']))->assertNotFound();
});

test('the language card offers Choose, Create and Copy for a language the group lacks', function () {
    $this->actingAs(formEditor());
    $page = Entry::factory()->published()->create(['title' => 'Home']);
    $uk = Entry::factory()->translationOf($page, 'uk')->create(['title' => 'Головна']);

    editForm($page)
        ->assertSeeHtml('data-test="translations-card"')
        ->assertSeeHtml('data-test="translation-choose-pl"')
        ->assertSeeHtml('data-test="translation-create-pl"')
        ->assertSeeHtml('data-test="translation-create-copy-pl"')
        ->assertDontSeeHtml('data-test="translation-create-uk"')
        ->assertSee('Головна')
        ->assertSee(route('admin.content.edit', ['resource' => 'pages', 'record' => $uk->id]), false);
});

test('with view only the form is read-only and refuses saving', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view'])->create());
    $page = Entry::factory()->create(['title' => 'Read me']);

    $this->get(route('admin.content.edit', ['resource' => 'pages', 'record' => $page->id]))
        ->assertOk()
        ->assertSee('Read me')
        ->assertDontSeeHtml('data-test="save-record"')
        ->assertSeeHtml('data-readonly="true"');

    editForm($page)->set('data.title', 'Changed')->call('save')->assertForbidden();

    expect($page->fresh()->title)->toBe('Read me');
});

test('a creator without edit saves drafts only, as the author', function () {
    $creator = User::factory()->withPermissions(['admin.access', 'pages.view', 'pages.create'])->create();
    $this->actingAs($creator);

    createForm()->assertSeeHtml('data-test="status-locked"')
        ->set('data.title', 'Draft')->set('address.slug', 'draft')->set('publication.status', 'published')
        ->call('save')
        ->assertHasErrors('publication.status');

    createForm()->set('data.title', 'Draft')->set('address.slug', 'draft')->set('publication.status', 'draft')->call('save')->assertHasNoErrors();

    expect(Entry::query()->where('slug', 'draft')->sole()->author_id)->toBe($creator->id);
});

test('a trashed entry opens read-only and is restored with edit', function () {
    $this->actingAs(formEditor());
    $page = Entry::factory()->create(['title' => 'Old', 'slug' => 'old', 'path' => 'old', 'deleted_at' => now()->subDays(2)]);

    $this->get(route('admin.content.edit', ['resource' => 'pages', 'record' => $page->id]))
        ->assertOk()
        ->assertSeeHtml('data-test="trashed-callout"')
        ->assertSeeHtml('data-readonly="true"')
        ->assertDontSeeHtml('data-test="save-record"')
        ->assertSeeHtml('data-test="restore-record"');

    editForm($page)->set('data.title', 'New')->call('save')->assertForbidden();
    editForm($page)->call('restore');

    expect($page->fresh()->trashed())->toBeFalse()->and($page->fresh()->title)->toBe('Old');
});

test('moving to the trash takes the subpages along and returns to the list', function () {
    $this->actingAs(formEditor());
    $page = Entry::factory()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    Entry::factory()->childOf($page)->count(2)->sequence(['slug' => 'a', 'path' => 'about/a'], ['slug' => 'b', 'path' => 'about/b'])->create();

    editForm($page)
        ->call('confirmDelete')
        ->assertSet('showDeleteModal', true)
        ->call('delete')
        ->assertRedirect(route('admin.content.index', ['resource' => 'pages']));

    expect(Entry::onlyTrashed()->count())->toBe(3)
        ->and(session(Toast::SESSION_KEY)['text'])->toBe(trans_choice('hata::resources.messages.trashed_with_descendants', 2, ['title' => 'About']));
});

test('the chosen home page cannot be trashed, and the form says why', function () {
    $this->actingAs(formEditor());
    $home = Entry::factory()->published()->create(['title' => 'Welcome', 'slug' => 'welcome', 'path' => 'welcome']);
    $homeUk = Entry::factory()->published()->translationOf($home, 'uk')->create(['slug' => 'vitayemo', 'path' => 'vitayemo']);
    $other = Entry::factory()->published()->create(['slug' => 'contacts', 'path' => 'contacts']);
    config(['hata.content.home_page' => $home->id]);

    editForm($home)
        ->assertSeeHtml('data-test="home-page-badge"')
        ->call('confirmDelete')
        ->assertSeeHtml('data-test="delete-denial"')
        ->assertSee(__('hata::content.form.home_locked'))
        ->call('delete');

    editForm($homeUk)->assertSeeHtml('data-test="home-page-badge"');
    editForm($other)->assertDontSeeHtml('data-test="home-page-badge"')->assertDontSeeHtml('data-test="delete-denial"');

    expect($home->fresh()->trashed())->toBeFalse();
});

test('a record of another type is 404', function () {
    app(ContentTypes::class)->register(new ProductsType);
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $page = Entry::factory()->create();

    $this->get('/admin/content/products/'.$page->id.'/edit')->assertNotFound();
});

test('a form card registered on content.* shows on the entry form, and one on resources.* does not', function () {
    $this->actingAs(formEditor());
    SubtitleExtension::register();
    Hata::formCards('content.*')->add(new FormCard(key: 'everywhere', extension: SubtitleExtension::class));
    Hata::formCards('resources.*')->add(new FormCard(key: 'sites', extension: SubtitleExtension::class));

    createForm()->assertSeeHtml('data-test="form-card-everywhere"')->assertDontSeeHtml('data-test="form-card-sites"');
});

test('a type with fields stores the local and the shared values in their columns', function () {
    app(ContentTypes::class)->register(new ProductsType);
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $cover = Media::factory()->create();

    createForm(type: 'products')
        ->assertSee(__('hata::content.form.shared.title'))
        ->set('data.title', 'Chair')
        ->set('address.slug', 'chair')
        ->set('data.fields.subtitle', 'Oak')
        ->set('data.shared.price', '120')
        ->set('data.fields.featured', true)
        ->set('data.fields.cover', $cover->id)
        ->call('save')
        ->assertHasNoErrors();

    $entry = Entry::query()->where('type', 'products')->sole();

    expect($entry->fields)->toMatchArray(['subtitle' => 'Oak', 'featured' => true, 'cover' => $cover->id])
        ->and($entry->fields)->not->toHaveKey('price')
        ->and($entry->shared)->toBe(['price' => 120]);

    createForm(type: 'products')->set('data.title', 'Table')->set('address.slug', 'table')->set('data.shared.price', 'cheap')
        ->call('save')
        ->assertHasErrors('data.shared.price');
});

test('a field removed from the type\'s code keeps its shared value, through a save and a translation by a translator', function () {
    $type = postsWithFields();
    $photo = Media::factory()->image()->create();
    $post = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'Launch', 'slug' => 'launch', 'path' => 'launch', 'shared' => ['gallery' => [$photo->id]]]);

    // the class no longer declares the gallery
    $type::$gallery = false;

    $this->actingAs(User::factory()->withRole('admin')->create());
    editForm($post)->set('data.title', 'Launched')->call('save')->assertHasNoErrors();

    expect($post->fresh()->shared)->toBe(['gallery' => [$photo->id]]);

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'posts.view', 'posts.create'])->create());
    createForm(['from' => (string) $post->id, 'locale' => 'uk', 'copy' => '1'], 'posts')
        ->set('data.title', 'Запуск')
        ->set('address.slug', 'zapusk')
        ->set('publication.status', 'draft')
        ->call('save')
        ->assertHasNoErrors();

    expect(Entry::query()->where('locale', 'uk')->sole()->shared)->toBe(['gallery' => [$photo->id]])
        ->and($post->fresh()->shared)->toBe(['gallery' => [$photo->id]]);
});

test('the placement card saves a block\'s placement, and an untouched new block gets none', function () {
    app(ContentTypes::class)->register(new TextBlock);
    seedRolesAndPermissions();
    app(SiteSettings::class)->put(['theme' => 'full']);
    $this->actingAs(User::factory()->withRole('admin')->create());

    createForm(type: 'text')->set('data.title', 'Untouched')->call('save')->assertHasNoErrors();

    createForm(type: 'text')
        ->assertSeeHtml('data-test="form-card-placement"')
        ->set('data.title', 'Note')
        ->set('extensions.placement.position', 'sidebar')
        ->set('extensions.placement.visibility', 'all')
        ->call('save')
        ->assertHasNoErrors();

    $note = Entry::query()->where('title', 'Note')->sole();

    expect(BlockPlacement::query()->count())->toBe(1)
        ->and(BlockPlacement::query()->sole())
        ->entry_group_id->toBe($note->entry_group_id)
        ->position->toBe('sidebar');
});

test('the pages type is a resource of the content kind at content\'s addresses', function () {
    $pages = app(ContentTypes::class)->get('pages');

    expect($pages)->toBeInstanceOf(PagesType::class)
        ->and($pages->getUrl())->toBe(route('admin.content.index', ['resource' => 'pages']))
        ->and($pages->getUrl('edit', ['record' => 5]))->toBe(url('/admin/content/pages/5/edit'));
});

test('a new page\'s slug follows its title in the browser, and one still following is made free on Save', function () {
    $this->actingAs(formEditor());
    Entry::factory()->published()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);

    $form = createForm()
        ->assertSet('address.follows', true)
        ->assertSeeHtml('data-test="resource-slug-follows"')
        ->assertSeeHtml('followSlug($state)')
        ->assertSeeHtml('$wire.$watch(&#039;data.title&#039;');

    // what the browser asks while the title is typed: the slug the title gives, nothing read, nothing rendered
    DB::enableQueryLog();
    expect($form->instance()->slugFromTitle('About'))->toBe('about');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($queries)->toBe(0);

    // the browser sets the slug and `auto` together: still the title's, it is made free on Save
    $form->set('data.title', 'About')->set('address.auto', 'about')->set('address.slug', 'about')->call('save')->assertHasNoErrors();

    expect(Entry::query()->where('title', 'About')->latest('id')->first()->slug)->toBe('about-2');

    // a slug typed over it is kept as typed (and refused when taken)
    createForm()->set('data.title', 'About')->set('address.follows', false)->set('address.slug', 'about')->call('save')->assertHasErrors('address.slug');

    // a saved page's slug never follows
    editForm(Entry::query()->where('slug', 'about')->first())->assertSet('address.follows', false)->assertDontSeeHtml('data-test="resource-slug-follows"');
});

test('a new page\'s slug is transliterated in its own language: KMU 2010 for Ukrainian, Laravel\'s rules for others', function () {
    $this->actingAs(formEditor());

    $uk = createForm(['locale' => 'uk'])->set('data.title', 'Жовта хата');
    expect($uk->instance()->slugFromTitle('Жовта хата'))->toBe('zhovta-khata')
        ->and(createForm()->instance()->slugFromTitle('Жовта хата'))->toBe(Str::slug('Жовта хата'));

    // a slug still following the title is made on Save in the record's language
    $uk->set('address.auto', 'zhovta-khata')->set('address.slug', 'zhovta-khata')->call('save')->assertHasNoErrors();

    expect(Entry::query()->where('title', 'Жовта хата')->sole()->slug)->toBe('zhovta-khata');
});

test('the SEO section draws the search preview, read in the browser', function () {
    $this->actingAs(formEditor());

    createForm()->assertSeeHtml('data-test="seo-preview"')->assertSeeHtml('seoAddress()')->assertSeeHtml('seoValue(&#039;seo_title&#039;)');
});

test('a page\'s address sits right under its title in the main column, with its full address once saved', function () {
    $this->actingAs(formEditor());
    $about = Entry::factory()->published()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);

    foreach ([createForm()->html(), editForm($about)->html()] as $html) {
        $title = strpos($html, 'data-test="field-title"');
        $address = strpos($html, 'data-test="resource-address"');

        expect($title)->toBeInt()
            ->and($address)->toBeGreaterThan($title)
            ->and($address)->toBeLessThan(strpos($html, 'data-test="field-', $title + 1))
            ->and($address)->toBeLessThan(strpos($html, 'data-test="form-side"'));
    }

    editForm($about)->assertSeeHtml('data-test="resource-address-url"')->assertSee($about->url());
});
