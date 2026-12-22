<?php

use Hata\Panels\Panel;
use Hata\Widgets\DashboardWidget;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Pages\ToolPage;
use Tests\Fixtures\Panels\RecordingPlugin;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\NoteResource;

beforeEach(function () {
    RecordingPlugin::$log = [];
});

it('adds a plugin\'s lists to the panel\'s own, whichever is given first', function () {
    $hello = new DashboardWidget('hello', 'test-hello-widget');
    $plugin = fn (): RecordingPlugin => new RecordingPlugin(resources: [NoteResource::class], pages: [ToolPage::class], widgets: [$hello]);
    $own = new DashboardWidget('own', 'test-hello-widget');

    $before = (new Panel)->id('shop')->plugins([$plugin()])->resources([MakerResource::class])->pages([ReportsPage::class])->widgets([$own]);
    $after = (new Panel)->id('shop')->resources([MakerResource::class])->pages([ReportsPage::class])->widgets([$own])->plugins([$plugin()]);

    expect($before->getResources())->toBe([NoteResource::class, MakerResource::class])
        ->and($before->getPages())->toBe([ToolPage::class, ReportsPage::class])
        ->and($before->getWidgets())->toBe([$hello, $own])
        ->and($after->getResources())->toEqualCanonicalizing($before->getResources())
        ->and($after->getPages())->toEqualCanonicalizing($before->getPages())
        ->and($after->getWidgets())->toBe([$own, $hello]);
});

it('counts a class or a widget listed twice once', function () {
    $hello = new DashboardWidget('hello', 'test-hello-widget');

    $panel = (new Panel)->id('shop')
        ->resources([NoteResource::class, NoteResource::class])
        ->pages([ToolPage::class])
        ->widgets([$hello])
        ->plugin(new RecordingPlugin(resources: [NoteResource::class], pages: [ToolPage::class], widgets: [$hello]));

    expect($panel->getResources())->toBe([NoteResource::class])
        ->and($panel->getPages())->toBe([ToolPage::class])
        ->and($panel->getWidgets())->toBe([$hello]);
});

it('registers a plugin at once and gives it back by its id', function () {
    $panel = (new Panel)->id('shop');
    $first = new RecordingPlugin('first');
    $second = new RecordingPlugin('second');

    expect($panel->getPlugins())->toBe([]);

    $panel->plugins([$first, $second]);

    expect(RecordingPlugin::$log)->toBe(['first:register:shop', 'second:register:shop'])
        ->and($panel->getPlugins())->toBe(['first' => $first, 'second' => $second])
        ->and($panel->getPlugin('second'))->toBe($second)
        ->and($panel->hasPlugin('first'))->toBeTrue()
        ->and($panel->hasPlugin('third'))->toBeFalse();
});

it('refuses an unknown plugin, naming the panel and the plugins it has', function () {
    $panel = (new Panel)->id('shop');

    expect(fn () => $panel->getPlugin('blog'))->toThrow(InvalidArgumentException::class, 'The panel [shop] has no plugin [blog]; it has: none.');

    $panel->plugins([new RecordingPlugin('first'), new RecordingPlugin('second')]);

    expect(fn () => $panel->getPlugin('blog'))->toThrow(InvalidArgumentException::class, 'it has: first, second.');
});

it('refuses a plugin on a panel without an id, before anything of it is registered', function () {
    expect(fn () => (new Panel)->plugin(new RecordingPlugin))->toThrow(LogicException::class, 'call id() before plugin()')
        ->and(RecordingPlugin::$log)->toBe([]);
});

it('refuses two plugins with one id, and an id that is not lowercase letters, digits and hyphens', function () {
    $panel = (new Panel)->id('shop')->plugin(new RecordingPlugin('taken'));

    expect(fn () => $panel->plugin(new RecordingPlugin('taken')))->toThrow(InvalidArgumentException::class, 'its id [taken] is already the plugin '.RecordingPlugin::class)
        ->and(fn () => $panel->plugin(new RecordingPlugin('My Shop')))->toThrow(InvalidArgumentException::class, 'its id [My Shop] must be lowercase')
        ->and(fn () => $panel->plugin(new RecordingPlugin('')))->toThrow(InvalidArgumentException::class)
        ->and(RecordingPlugin::$log)->toBe(['taken:register:shop']);
});
