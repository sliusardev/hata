<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

/*
| The widget's own script, with Cloudflare's replaced by a stand-in the page has before it: nothing leaves the machine.
*/
beforeEach(function () {
    config(['hata.security.turnstile' => ['site_key' => 'site-key', 'secret' => 'secret-key']]);

    Route::get('widget-check', fn () => Blade::render(<<<'BLADE'
        <!DOCTYPE html>
        <html lang="en">
        <body>
            <script>
                window.drawn = [];
                window.resets = [];
                window.turnstile = {
                    render: (box) => drawn.push(box.closest('form').id),
                    reset: (id) => resets.push(id),
                };
            </script>
            <form id="open">{{ app(Hata\Contracts\BotCheck::class)->widget('order') }}</form>
            <dialog id="later" style="max-height: 200px; overflow: auto"><form id="closed"><div style="height: 2000px"></div>{{ app(Hata\Contracts\BotCheck::class)->widget('order') }}</form></dialog>
        </body>
        </html>
        BLADE));
});

it('draws a widget once its form or dialog is on screen, however far down in it', function () {
    $page = visit('/widget-check')->assertPresent('#open');
    $this->waitUntil($page, 'drawn.length === 1');
    expect($page->script('drawn'))->toBe(['open']);

    $page->script('document.getElementById("later").showModal()');
    $this->waitUntil($page, 'drawn.length === 2');
    expect($page->script('drawn'))->toBe(['open', 'closed']);
});

it('asks for a new answer when the page tells it, only inside what told', function () {
    $page = visit('/widget-check')->assertPresent('#open');
    $this->waitUntil($page, 'drawn.length === 1');
    $page->script('document.getElementById("later").showModal()');
    $this->waitUntil($page, 'drawn.length === 2');

    $page->script('document.getElementById("closed").dispatchEvent(new CustomEvent("hata-bot-check-reset", { bubbles: true }))');

    // a render's number is its id: the second is the dialog's
    expect($page->script('resets'))->toBe([2]);
});

it('leaves a box alone that left the page while the script was on its way', function () {
    Route::get('widget-late', fn () => Blade::render(<<<'BLADE'
        <!DOCTYPE html>
        <html lang="en">
        <body>
            {{-- stands for a script asked for and not here yet --}}
            <script type="text/plain" data-hata-bot-check-api></script>
            <form id="gone">{{ app(Hata\Contracts\BotCheck::class)->widget('order') }}</form>
            <form id="stays">{{ app(Hata\Contracts\BotCheck::class)->widget('order') }}</form>
        </body>
        </html>
        BLADE));

    $page = visit('/widget-late')->assertPresent('#stays');
    // a frame or two, for the observer to have asked for the script
    $page->script('new Promise((done) => setTimeout(done, 500))');
    $page->script(<<<'JS'
        () => {
            document.getElementById('gone').remove();
            window.drawn = [];
            window.turnstile = { render: (box) => drawn.push(box.closest('form')?.id ?? 'gone') };
            document.querySelector('script[data-hata-bot-check-api]').dispatchEvent(new Event('load'));
        }
    JS);

    expect($page->script('drawn'))->toBe(['stays']);
});
