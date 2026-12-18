<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Enums\SystemRole;
use Hata\Notifications\Notification;

beforeEach(function () {
    seedRolesAndPermissions();

    $this->user = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
    $this->actingAs($this->user);
});

// the titles of the toasts in the stack, in order
const TOAST_TITLES = '[...document.querySelectorAll("[data-test=hata-toasts] [data-test=hata-notification]")].map((toast) => toast.querySelector("p").textContent.trim())';

it('shows a toast with its action after a save that redirects with navigate', function () {
    $page = visit(route('admin.pages.toasts'))->assertNoJavaScriptErrors();

    $page->click('[data-test=toasts-send-and-go]');
    $this->waitUntil($page, 'location.pathname.endsWith("/admin/reports") && '.TOAST_TITLES.'.includes("Saved-And-Moved")');

    $link = '[data-test=hata-toasts] [data-test=hata-notification-action]';
    expect($page->script('document.querySelector("'.$link.'").textContent.trim()'))->toBe('Open-Reports')
        ->and($page->script('document.querySelector("'.$link.'").getAttribute("href")'))->toBe(route('admin.pages.reports'))
        // a plain link: the address may be a download or a page outside the panel
        ->and($page->script('document.querySelector("'.$link.'").hasAttribute("wire:navigate")'))->toBeFalse();

    $page->click('[data-test=hata-toasts] [data-test=hata-notification-close]');
    $this->waitUntil($page, TOAST_TITLES.'.length === 0');

    // it left the session with the save's response: the next page load shows nothing
    $page->navigate(route('admin.pages.toasts'));
    $this->waitUntil($page, 'document.querySelector("[data-test=toasts-page]") !== null');
    usleep(300_000);
    expect($page->script(TOAST_TITLES.'.length'))->toBe(0);
    $page->assertNoJavaScriptErrors();
});

it('shows a toast sent by a GET reached through wire:navigate, once', function () {
    $page = visit(route('admin.pages.reports'))->assertNoJavaScriptErrors();

    $page->script('Livewire.navigate('.json_encode(route('admin.pages.toasts', ['greet' => 1])).')');
    $this->waitUntil($page, TOAST_TITLES.'.includes("Hello-From-Get")');

    // the entry stays in the session (a navigate request may be a prefetch): the next page shows it again, and the
    // stack skips its delivery token
    $page->script('Livewire.navigate('.json_encode(route('admin.pages.reports')).')');
    $this->waitUntil($page, 'location.pathname.endsWith("/admin/reports")');
    usleep(500_000);

    expect($page->script(TOAST_TITLES.'.filter((title) => title === "Hello-From-Get").length'))->toBe(1);
    $page->assertNoJavaScriptErrors();
});

it('skips a delivery token it has shown, but never a notification id', function () {
    $page = visit(route('admin.pages.reports'))->assertNoJavaScriptErrors();

    $page->script(<<<'JS'
        const delivery = { notifications: [{ id: 'one', title: 'Delivered-Once', status: 'info', actions: [] }], tokens: ['01TOKENTOKENTOKENTOKENTOKEN'], icons: {} };
        window.dispatchEvent(new CustomEvent('hata-notify', { detail: delivery }));
        window.dispatchEvent(new CustomEvent('hata-notify', { detail: delivery }));
        window.Hata.notify({ id: 'same', title: 'Shown-Twice', status: 'success' });
        window.Hata.notify({ id: 'same', title: 'Shown-Twice', status: 'success' });
        JS);

    $this->waitUntil($page, TOAST_TITLES.'.filter((title) => title === "Shown-Twice").length === 2');
    expect($page->script(TOAST_TITLES.'.filter((title) => title === "Delivered-Once").length'))->toBe(1);

    // the token is kept for the browser tab: after a full page load a delivery of it (a page that pulls it again)
    // draws nothing
    $page->navigate(route('admin.pages.reports'));
    $page->script(<<<'JS'
        window.dispatchEvent(new CustomEvent('hata-notify', { detail: { notifications: [{ id: 'one', title: 'Delivered-Once', status: 'info', actions: [] }], tokens: ['01TOKENTOKENTOKENTOKENTOKEN'], icons: {} } }));
        window.Hata.notify({ title: 'Marker', status: 'info' });
        JS);
    $this->waitUntil($page, TOAST_TITLES.'.includes("Marker")');
    expect($page->script(TOAST_TITLES.'.includes("Delivered-Once")'))->toBeFalse();
});

it('opens the bell, lists 20 notifications and shows more with their own icons', function () {
    // the three oldest carry an icon, and an action icon, no newer one has: "Show more" brings their SVGs with them
    foreach (range(1, 23) as $number) {
        $notification = Notification::make()->title("Note-{$number}")->body('Body')->info();

        if ($number <= 3) {
            $notification->icon('truck')->actions([Action::make('download')->icon('arrow-down-tray')->url('/exports/'.$number)]);
        }

        $notification->sendToDatabase($this->user);
        $this->travel(1)->seconds();
    }

    $page = visit(route('admin.pages.reports'))->assertNoJavaScriptErrors();
    expect($page->script('document.querySelector("[data-test=hata-bell-badge]").textContent.trim()'))->toBe('23');

    $page->click('[data-test=hata-bell-button]');
    $this->waitUntil($page, 'document.querySelectorAll("[data-test=hata-bell-item]").length === 20');
    expect($page->script('document.querySelector("[data-test=hata-bell-item] p").textContent.trim()'))->toBe('Note-23');

    $page->click('[data-test=hata-bell-more]');
    $this->waitUntil($page, 'document.querySelectorAll("[data-test=hata-bell-item]").length === 23');

    $last = 'document.querySelector("[data-test=hata-bell-item]:last-of-type")';
    expect($page->script($last.'.querySelector("p").textContent.trim()'))->toBe('Note-1')
        // drawn, and not the info icon the newer ones have
        ->and($page->script($last.'.querySelector("[aria-hidden=true] svg") !== null'))->toBeTrue()
        ->and($page->script($last.'.querySelector("[aria-hidden=true]").innerHTML === document.querySelector("[data-test=hata-bell-item] [aria-hidden=true]").innerHTML'))->toBeFalse()
        // the action's icon is drawn too
        ->and($page->script($last.'.querySelector("[data-test=hata-notification-action] [aria-hidden=true] svg") !== null'))->toBeTrue()
        ->and($page->script('document.querySelector("[data-test=hata-bell-more]")'))->toBeNull();

    // marking one read lowers the badge
    $page->click('[data-test=hata-bell-item]:first-of-type [data-test=hata-bell-toggle-read]');
    $this->waitUntil($page, 'document.querySelector("[data-test=hata-bell-badge]")?.textContent.trim() === "22"');
    $page->assertNoJavaScriptErrors();
});
