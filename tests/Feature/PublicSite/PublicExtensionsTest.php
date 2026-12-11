<?php

use Hata\Enums\EntryStatus;
use Hata\Events\PublicPageResolved;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Resources\Resources;
use Hata\Support\PublicSite\PublicHook;
use Hata\Support\Resources\ResourceRecord;
use Hata\Support\Seo\PageMeta;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;

beforeEach(function () {
    app(Resources::class)->register(new DealerResource);
    app(Resources::class)->register(new CatalogSectionResource);
});

function extensionsPage(): Entry
{
    return Entry::factory()->published()->create(['type' => 'pages', 'title' => 'About', 'slug' => 'about', 'path' => 'about']);
}

it('a module adds a variable to every resource page and to one content type\'s pages', function () {
    Hata::publicViewData()->on('resources.*')->add('stock', fn (array $context): array => ['stock' => 'in stock: '.$context['resource']->key()]);
    Hata::publicViewData()->on('content.pages')->add('related', fn (array $context): array => ['related' => 'related to '.$context['entry']->title]);
    Hata::publicViewData()->on('content.posts')->add(new PublicHook('elsewhere', fn (): array => ['elsewhere' => true]));
    Dealer::create(['name' => 'North', 'slug' => 'north']);
    extensionsPage();

    $this->get('/dealers/north')->assertOk()->assertViewHas('stock', 'in stock: dealers')->assertViewMissing('related');
    $this->get('/dealers')->assertOk()->assertViewHas('stock', 'in stock: dealers');
    $this->get('/about')->assertOk()->assertViewHas('related', 'related to About')->assertViewMissing('stock')->assertViewMissing('elsewhere');
});

it('a module changes the head of one resource', function () {
    Hata::publicMeta()->on('resources.dealers')->add('title', function (PageMeta $meta, array $context): void {
        $meta->setTitle('Dealer '.$context['record']->name);
    });
    Dealer::create(['name' => 'North', 'slug' => 'north']);
    $pumps = CatalogSection::create(['name' => 'Pumps', 'slug' => 'pumps', 'status' => EntryStatus::Published, 'published_at' => now()->subMinute()]);

    $this->get('/dealers/north')->assertOk()->assertSee('<title>Dealer North</title>', escape: false);
    $this->get($pumps->publicUrl())->assertOk()->assertSee('<title>Pumps - '.config('app.name').'</title>', escape: false);
});

it('refuses a Hata variable from a module', function () {
    Hata::publicViewData()->on('content.*')->add('entry', fn (): array => ['entry' => 'mine']);
    extensionsPage();

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/about'))->toThrow(LogicException::class, "may not replace Hata's variable [entry]");
});

it('PublicPageResolved is dispatched for entries and resource records', function () {
    Event::fake([PublicPageResolved::class]);
    $dealer = Dealer::create(['name' => 'North', 'slug' => 'north']);
    $about = extensionsPage();

    $this->get('/dealers/north')->assertOk();
    $this->get('/about')->assertOk();
    $this->get('/dealers')->assertOk();

    Event::assertDispatched(PublicPageResolved::class, fn (PublicPageResolved $event): bool => $event->sourceKey === 'resources'
        && $event->record instanceof ResourceRecord && $event->record->model->is($dealer));
    Event::assertDispatched(PublicPageResolved::class, fn (PublicPageResolved $event): bool => $event->sourceKey === 'content'
        && $event->record instanceof Entry && $event->record->is($about));
    Event::assertDispatched(PublicPageResolved::class, fn (PublicPageResolved $event): bool => $event->record === null
        && $event->list === app(Resources::class)->get('dealers'));
});

it('reads no registry when no hook is added', function () {
    extensionsPage();

    $this->get('/about')->assertOk();

    expect(Hata::publicViewData()->isEmpty())->toBeTrue()
        ->and(Hata::publicMeta()->isEmpty())->toBeTrue();
});

it('refuses a target that is no public page', function () {
    expect(fn () => Hata::publicViewData()->on('users'))->toThrow(LogicException::class, 'is not valid');
});
