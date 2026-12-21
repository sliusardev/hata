<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Hata;
use Hata\Widgets\WidgetEntry;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Tests\Fixtures\Widgets\ServiceNoticeWidget;

beforeEach(function () {
    ServiceNoticeWidget::forget();
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());
});

it('draws its heading, message, colour, icon and links as a callout, a link in a new tab when asked', function () {
    ServiceNoticeWidget::$tone = 'warning';
    ServiceNoticeWidget::$links = [
        Action::make('readMore')->label('Read-More')->url('https://example.com/guide', shouldOpenInNewTab: true)->icon('arrow-top-right-on-square'),
        Action::make('settingsLink')->label('Settings-Link')->url('/admin/settings'),
    ];

    $html = Livewire::test(ServiceNoticeWidget::class)->html();

    expect($html)->toContain('data-test="notice"')
        ->and($html)->toContain('Service-Heading')
        ->and($html)->toContain('Service-Message')
        ->and($html)->toContain('var(--color-amber-50)')
        ->and($html)->toContain('data-flux-icon')
        ->and($html)->toMatch('/<a[^>]*href="https:\/\/example.com\/guide"[^>]*target="_blank"[^>]*rel="noopener"/')
        ->and($html)->toMatch('/<a[^>]*href="\/admin\/settings"[^>]*wire:navigate/')
        ->and($html)->not->toContain('notice-dismiss')
        // a notice is no card
        ->and($html)->not->toContain('data-flux-card');
});

it('gives each colour its own icon by default', function (string $color, string $icon) {
    ServiceNoticeWidget::$tone = $color;

    expect((new ServiceNoticeWidget)->icon())->toBe($icon);
})->with([
    ['info', 'information-circle'],
    ['success', 'check-circle'],
    ['warning', 'exclamation-triangle'],
    ['danger', 'x-circle'],
    ['gray', 'bell'],
]);

it('escapes a string message and prints an Htmlable one as markup', function () {
    ServiceNoticeWidget::$text = '<b>Plain</b>';
    expect(Livewire::test(ServiceNoticeWidget::class)->html())->toContain('&lt;b&gt;Plain&lt;/b&gt;')->not->toContain('<b>Plain</b>');

    ServiceNoticeWidget::$text = new HtmlString('<b>Bold</b>');
    expect(Livewire::test(ServiceNoticeWidget::class)->html())->toContain('<b>Bold</b>');
});

it('refuses a colour it does not know, naming it', function () {
    ServiceNoticeWidget::$tone = 'purple';

    Livewire::test(ServiceNoticeWidget::class);
})->throws(Exception::class, 'The notice ['.ServiceNoticeWidget::class.'] has the colour [purple]: use one of info, success, warning, danger, gray.');

it('refuses a link without an address, naming it', function () {
    ServiceNoticeWidget::$links = [Action::make('deadLink')->label('Dead-Link')];

    Livewire::test(ServiceNoticeWidget::class);
})->throws(Exception::class, 'has the link [deadLink] without an address');

it('refuses an action that runs something instead of linking', function () {
    ServiceNoticeWidget::$links = [Action::make('runIt')->url('/x')->requiresConfirmation()];

    Livewire::test(ServiceNoticeWidget::class);
})->throws(Exception::class, 'has the action [runIt] that runs something');

it('leaves out a link the site hides', function () {
    ServiceNoticeWidget::$links = [
        Action::make('shown')->label('Shown-Link')->url('/a'),
        Action::make('hiddenOne')->label('Hidden-Link')->url('/b')->hidden(),
        Action::make('notVisible')->label('Invisible-Link')->url('/c')->visible(fn (): bool => false),
    ];

    expect(Livewire::test(ServiceNoticeWidget::class)->html())->toContain('Shown-Link')
        ->not->toContain('Hidden-Link')
        ->not->toContain('Invisible-Link');
});

it('does not read the address of a link the site hides', function () {
    ServiceNoticeWidget::$links = [
        Action::make('shown')->label('Shown-Link')->url('/a'),
        Action::make('notYet')->label('Not-Yet-Link')->url(fn (): string => '')->hidden(),
    ];

    expect(Livewire::test(ServiceNoticeWidget::class)->html())->toContain('Shown-Link')->not->toContain('Not-Yet-Link');
});

it('draws nothing for an empty message, and its cell is not drawn in a grid', function () {
    ServiceNoticeWidget::$text = '';

    $html = Livewire::test(ServiceNoticeWidget::class)->html();

    expect($html)->toContain('data-hata-hidden')
        ->not->toContain('data-test="notice"')
        ->not->toContain('Service-Heading');
});

it('draws the close button of a dismissible notice, remembered under its key and a hash of its text', function () {
    ServiceNoticeWidget::$dismissible = true;

    $first = Livewire::test(ServiceNoticeWidget::class)->html();
    ServiceNoticeWidget::$text = 'Service-Message-Changed';
    $changed = Livewire::test(ServiceNoticeWidget::class)->html();

    preg_match('/data-notice-key="([^"]+)"/', $first, $key);
    preg_match('/data-notice-key="([^"]+)"/', $changed, $changedKey);

    expect($first)->toContain('data-test="notice-dismiss"')
        ->and($first)->toContain('localStorage.getItem(n.dataset.noticeKey)')
        ->and($key[1])->toStartWith('hata.notice.service-notice.')
        ->and($changedKey[1])->toStartWith('hata.notice.service-notice.')
        ->and($changedKey[1])->not->toBe($key[1]);
});

it('is drawn with the page, over a list, as any widget', function () {
    Hata::widgets('resources.users')->add(WidgetEntry::make(ServiceNoticeWidget::class));

    expect($this->get(route('admin.users.index'))->assertOk()->getContent())->toContain('Service-Message');
});
