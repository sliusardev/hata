<?php

use App\Models\User;
use Hata\Models\Entry;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Fixtures\Content\PromoHomeType;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
    ]);
});

function homeTemplatesTheme(string $key): void
{
    app(SiteSettings::class)->put(['theme' => $key]);
}

/**
 * A theme in a temporary themes folder with the given views (path inside the theme => markup).
 *
 * @param  array<string, string>  $views
 */
function homeViewsTheme(array $views): void
{
    useThemesFolder(['own' => "<?php\n\nreturn ['name' => 'Own'];\n"]);

    foreach ($views as $path => $markup) {
        $file = config('hata.themes.path').'/own/'.$path;
        File::ensureDirectoryExists(dirname($file));
        File::put($file, $markup);
    }

    homeTemplatesTheme('own');
}

function homeTemplatesEditor(): User
{
    return User::factory()->withPermissions(['admin.access', 'home.view', 'home.edit'])->create();
}

describe('the home form\'s Template select', function () {
    beforeEach(function () {
        $this->useHomeType();
        homeTemplatesTheme('full');
        $this->actingAs(homeTemplatesEditor());
    });

    it('lists the files of the theme\'s home/ folder, labelled from the key, and not the manifest\'s templates', function () {
        $uk = homeRecord('uk', ['title' => 'Вітаємо']);

        expect(app(ThemeViews::class)->homeTemplates(app(Themes::class)->current()))->toBe(['promo' => 'Promo', 'winter-sale' => 'Winter sale']);

        Livewire::test('hata::admin.resources.edit', ['resource' => 'home', 'record' => $uk->id])
            ->assertSeeHtml('data-test="field-template"')
            ->assertSee('Promo')
            ->assertSee('Winter sale')
            ->assertDontSee('Landing page')
            ->assertDontSee('Coming soon');
    });

    it('stores a listed template and refuses the general templates, the unpublished folder and paths', function (string $value) {
        $uk = homeRecord('uk', ['title' => 'Вітаємо']);

        Livewire::test('hata::admin.resources.edit', ['resource' => 'home', 'record' => $uk->id])
            ->set('data.template', $value)
            ->call('save')
            ->assertHasErrors('data.template');

        expect($uk->fresh()->template)->toBeNull();

        Livewire::test('hata::admin.resources.edit', ['resource' => 'home', 'record' => $uk->id])
            ->set('data.template', 'winter-sale')
            ->call('save')
            ->assertHasNoErrors();

        expect($uk->fresh()->template)->toBe('winter-sale');
    })->with(['wide', 'unpublished', 'unpublished/default', '../home', 'home/promo', 'Promo']);

    it('leaves out names that are not keys, subfolders and other files', function () {
        homeViewsTheme([
            'home/sale.blade.php' => 'x',
            'home/Bad_Name.blade.php' => 'x',
            'home/notes.txt' => 'x',
            'home/unpublished.blade.php' => 'x',
            'home/nested/inner.blade.php' => 'x',
        ]);

        expect(app(ThemeViews::class)->homeTemplates(app(Themes::class)->current()))->toBe(['sale' => 'Sale']);
    });
});

it('draws home.blade.php when a stored template is not a home template key', function (string $stored) {
    $this->useHomeType();
    homeTemplatesTheme('full');
    // a value written around the form (an old row, another writer): the draw-time check stands alone
    $uk = homeRecord('uk', ['title' => 'Вітаємо']);
    Entry::query()->whereKey($uk->id)->update(['template' => $stored]);

    $this->get('/')->assertOk()->assertSee('THEME full: home')->assertDontSee('THEME full: home/');
})->with(['../home', 'unpublished', 'unpublished/default', 'home/promo', 'Promo', 'wide']);

describe('the home that is not published in the language', function () {
    beforeEach(fn () => homeTemplatesTheme('full'));

    it('draws the type\'s unpublished template per language, else home/unpublished/default', function () {
        $this->useHomeType(PromoHomeType::class);
        homeRecord('uk', ['title' => 'Вітаємо', 'status' => 'draft', 'published_at' => null]);

        // en has no record (another language has one): its key `coming-soon`
        $this->get('/en/')->assertOk()->assertSee('THEME full: home/unpublished/coming-soon');

        // uk's record is a draft: its key `missing` has no file, so the default
        $this->get('/')->assertOk()->assertSee('THEME full: home/unpublished/default')->assertDontSee('Вітаємо');

        Entry::query()->ofType('home')->update(['status' => 'published', 'published_at' => now()->addDay()]);

        $this->get('/')->assertOk()->assertSee('THEME full: home/unpublished/default');
    });

    it('draws one template for every language without a key, and hands it the editor\'s hint', function () {
        $this->useHomeType();
        homeRecord('uk', ['title' => 'Вітаємо', 'status' => 'draft', 'published_at' => null]);

        $this->get('/')->assertOk()->assertSee('THEME full: home/unpublished/default')->assertSee('<p data-test="unpublished-hint"></p>', escape: false);
        $this->get('/en/')->assertOk()->assertSee('THEME full: home/unpublished/default');

        $this->actingAs(homeTemplatesEditor())->get('/')->assertOk()
            ->assertSee('<p data-test="unpublished-hint">unpublished</p>', escape: false);
    });

    it('falls back to the theme home, then Hata\'s plain home', function () {
        $this->useHomeType(PromoHomeType::class);
        homeRecord('uk', ['status' => 'draft', 'published_at' => null]);

        homeViewsTheme(['home/unpublished/coming-soon.blade.php' => '<p>OWN coming soon</p>', 'home.blade.php' => '<p>OWN home {{ $record === null ? "none" : "record" }}</p>']);

        $this->get('/en/')->assertOk()->assertSee('OWN coming soon');
        $this->get('/')->assertOk()->assertSee('OWN home none');

        homeViewsTheme(['home/promo.blade.php' => 'x']);

        $this->get('/')->assertOk()->assertSee('data-test="home-plain"', escape: false);
    });

    it('leaves Hata\'s introduction and the theme home without any home record as they were', function () {
        $this->useHomeType();

        $this->get('/')->assertOk()->assertSee('THEME full: home')->assertDontSee('THEME full: home/unpublished');

        homeViewsTheme(['home/unpublished/default.blade.php' => '<p>OWN default</p>']);

        $this->get('/')->assertOk()->assertSee('data-test="hata-intro"', escape: false)->assertDontSee('OWN default');
    });

    it('costs the same one entries query', function () {
        $this->useHomeType(PromoHomeType::class);
        homeRecord('uk', ['status' => 'draft', 'published_at' => null]);
        $count = 0;
        DB::listen(function (QueryExecuted $query) use (&$count): void {
            $count += str_contains($query->sql, 'entries') ? 1 : 0;
        });

        $this->get('/en/')->assertOk()->assertSee('THEME full: home/unpublished/coming-soon');

        expect($count)->toBe(1);
    });
});
