<?php

use Hata\Actions\Action;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Widgets\DashboardWidget;
use Illuminate\Support\Facades\Artisan;
use Tests\Fixtures\Resources\DealerResource;

test('it lists Hata\'s own entries', function () {
    $this->artisan('hata:admin')
        ->expectsOutputToContain('Admin menu')
        ->expectsOutputToContain('view-site')
        ->expectsOutputToContain('recent-changes')
        ->expectsOutputToContain('dashboard')
        ->expectsOutputToContain('content')
        ->expectsOutputToContain('site')
        ->assertSuccessful();
});

test('it reports unmatched modify and remove', function () {
    Hata::dashboard()->remove('nope');
    Hata::dashboard()->modify('missing', fn ($widget) => $widget);

    $this->artisan('hata:admin')
        ->expectsOutputToContain('Unmatched: modify [missing], remove [nope]')
        ->assertSuccessful();
});

test('it reports a broken entry instead of failing', function () {
    Hata::dashboard()->add(new DashboardWidget('broken', 'hata::does.not-exist'));

    $this->artisan('hata:admin')
        ->expectsOutputToContain('Left out:')
        ->expectsOutputToContain('broken')
        ->assertSuccessful();
});

test('it lists a menu item whose route needs a parameter it does not get', function () {
    Hata::menu()->add(new AdminMenuItem('needs-param', 'Needs', 'home', 'admin.content.index', null, 'content'));

    $this->artisan('hata:admin')
        ->expectsOutputToContain('Left out:')
        ->expectsOutputToContain('needs-param')
        ->assertSuccessful();
});

test('it lists the columns of the users list and of a content type a site changed', function () {
    Hata::columns('content.posts')->add(new TableColumn('views', 'Views', fn () => '1', order: 45));
    Hata::columns('content.posts')->remove('author');
    Hata::columns('content.posts')->modify('nope', fn ($column) => $column);
    Hata::recordActions('resources.users')->add(Action::make('profile')->label('Profile')->icon('user')->url(fn ($user) => '/u/'.$user->id));

    $this->artisan('hata:admin')
        ->expectsOutputToContain('List columns [resources.users]')
        ->expectsOutputToContain('created_at')
        ->expectsOutputToContain('List columns [content.posts]')
        ->expectsOutputToContain('views')
        ->expectsOutputToContain('Unmatched: modify [nope]')
        ->expectsOutputToContain('Record actions [resources.users]')
        ->assertSuccessful();
});

test('it lists the public sources and the public view data and head hooks', function () {
    Hata::publicViewData()->on('content.pages')->add('related-pages', fn (array $context): array => ['related' => []]);
    Hata::publicMeta()->on('content.*')->add('page-schema', fn () => null);

    Artisan::call('hata:admin');
    $output = Artisan::output();

    expect($output)
        // the one source of Hata's addresses: content's pages sit at the root
        ->not->toMatch('/^\| content\s+\|.*bases in/m')
        ->toMatch('/^\| resources\s+\| 0\s+\| everyone\s+\| bases in \[en\]: \[\/\]\s+\|$/m')
        ->toMatch('/Public view data \[content\.pages\]\.\s*\n\n\+[-+]+\n\| Key\s.*\n\+[-+]+\n\| related-pages\s+\| 100\s+\| everyone\s+\| closure, order 100 \|$/m')
        ->toMatch('/Public head \[content\.\*\]\.\s*\n\n\+[-+]+\n\| Key\s.*\n\+[-+]+\n\| page-schema\s+\| 100\s+\| everyone\s+\| closure, order 100 \|$/m');
});

test('it lists the public hooks under a resource with public pages only', function () {
    app(Resources::class)->register(new DealerResource);
    Hata::publicViewData()->on('resources.*')->add('nearby', fn (array $context): array => ['nearby' => []]);

    Artisan::call('hata:admin');
    $output = Artisan::output();

    expect($output)
        ->toMatch('/Public view data \[resources\.dealers\]\.\s*\n\n\+[-+]+\n\| Key\s.*\n\+[-+]+\n\| nearby\s+\| 100\s+\| everyone\s+\| closure, order 100 \|$/m')
        ->not->toContain('Public view data [resources.machines]');
});

test('it lists a page guarded by a closure as such', function () {
    $output = (function (): string {
        Artisan::call('hata:admin');

        return Artisan::output();
    })();

    // Positions decides by its own closure (an active block type the user may view, edit or create)
    expect($output)->toMatch('/\| block-positions\s+\| 20\s+\| closure\s+\|/');
});
