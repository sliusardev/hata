<?php

use App\Models\User;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Resources\ResourceSource;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;

/*
| A site without content types (`hata.content.types = []`, `hata.content.home = null`): Hata's one public source
| still answers its resources, the home falls to Hata's own, and the admin, the sitemap and robots.txt work.
*/

/**
 * The queries a request makes on `entries`.
 */
function entryQueriesOf(Closure $request): int
{
    $count = 0;

    DB::listen(function (QueryExecuted $query) use (&$count): void {
        $count += preg_match('/["`\s]entries["`\s]/', $query->sql) === 1 ? 1 : 0;
    });

    $request();

    return $count;
}

it('serves the admin, a resource\'s pages, the home, the sitemap and robots.txt', function () {
    // written by this test's application (the other one shares its connection, inside the test's transaction)
    app(Resources::class)->register(new DealerResource);
    Dealer::create(['name' => 'North', 'slug' => 'north']);

    withBootConfig($this, ['hata.content.types' => [], 'hata.content.home' => null], function () {
        app(Resources::class)->register(new DealerResource);
        seedRolesAndPermissions();

        expect(app(ContentTypes::class)->all())->toBe([])
            ->and(array_map(fn ($source): string => $source->key, Hata::publicSources()->all()))->toBe([ResourceSource::KEY]);

        test()->get('/dealers/north')->assertOk()->assertSeeText('North');
        test()->get('/dealers')->assertOk()->assertSeeText('North');
        test()->get('/about')->assertNotFound();

        // no page can be chosen: a stale choice falls to Hata's plain home, with no query on `entries`
        config(['hata.content.home_page' => 5]);

        expect(entryQueriesOf(fn () => test()->get('/')->assertOk()))->toBe(0);

        $sitemap = '';

        // only Last-Modified's one combined query names `entries`: the stale choice reads no home record
        expect(entryQueriesOf(function () use (&$sitemap): void {
            $sitemap = test()->get('/sitemap.xml')->assertOk()->streamedContent();
        }))->toBe(1);

        expect($sitemap)->toContain('<loc>'.url('dealers/north').'</loc>');

        test()->get('/robots.txt')->assertOk()->assertSeeText('Sitemap: '.url('sitemap.xml'));

        test()->actingAs(User::factory()->withRole('super-admin')->create());
        test()->get('/admin')->assertOk();
        test()->get('/admin/settings/site')->assertOk();
        test()->get(app(Resources::class)->get('machines')->getUrl())->assertOk();
    });
});

it('shows Hata\'s introduction at the home while nothing is chosen', function () {
    withBootConfig($this, ['hata.content.types' => [], 'hata.content.home' => null], function () {
        test()->get('/')->assertOk()->assertSee('<meta name="robots" content="noindex">', escape: false);
    });
});
