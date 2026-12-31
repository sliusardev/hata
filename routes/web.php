<?php

use Hata\Hata;
use Hata\Http\Controllers\ContentController;
use Hata\Http\Controllers\CorrectEmailController;
use Hata\Http\Controllers\ExportController;
use Hata\Http\Controllers\HomeController;
use Hata\Http\Controllers\InboxController;
use Hata\Http\Controllers\MediaController;
use Hata\Http\Controllers\PaymentController;
use Hata\Http\Controllers\PaymentNoticeController;
use Hata\Http\Controllers\PaymentTestController;
use Hata\Http\Controllers\RobotsController;
use Hata\Http\Controllers\SitemapController;
use Hata\Http\Controllers\StaticMediaFallbackController;
use Hata\Http\Controllers\ThemeAssetController;
use Hata\Http\Middleware\LookUpContent;
use Hata\Inbox\FormsPath;
use Hata\Panels\Panels;
use Hata\Payments\PaymentsPath;
use Hata\Security\Impersonation;
use Hata\Support\Content\ContentRouter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Public pages, in every content language: the default one at these addresses, the others under /<code>/.
*/
Route::localized(function () {
    Route::get('/', HomeController::class)->name('home');
});

/*
| The sitemap: every public address of every active language. No "web" middleware, like the media files: no session,
| cookies or locale, so a crawler's request is cacheable by a proxy.
*/
if (config('hata.seo.sitemap')) {
    Route::get('sitemap.xml', SitemapController::class)->withoutMiddleware('web')->name('sitemap');
}

/*
| robots.txt: allows everything and names the sitemap. Like the sitemap, without the "web" middleware.
*/
if (config('hata.seo.robots')) {
    Route::get('robots.txt', RobotsController::class)->withoutMiddleware('web')->name('robots');
}

/*
| The files of exported lists (`Hata\Exports`): signed addresses for their own user, checked again by the controller.
*/
Route::middleware(['auth', 'verified', 'signed'])->group(function () {
    Route::get('exports/{token}', [ExportController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('exports.show');
    Route::get('exports/files/{file}', [ExportController::class, 'file'])->where('file', '[0-9A-Za-z]{26}\.(xlsx|csv)')->name('exports.file');
});

/*
| Back from being signed in as another user (`Hata\Security\Impersonation`); 404 for anybody else.
*/
Route::post('impersonation/leave', function (Impersonation $impersonation) {
    abort_unless($impersonation->active(), 404);
    $impersonation->leave();

    return redirect()->route('dashboard');
})->middleware('auth')->name('impersonation.leave');

/*
| Fortify's notice page also corrects a mistyped address, before it was confirmed.
*/
Route::post('email/verify/address', CorrectEmailController::class)->middleware(['auth', 'throttle:hata-correct-email'])->name('verification.address');

/*
| Fortify's "home" path. Sends the user to the first panel, in config order, they may enter (the admin for an admin),
| and everyone else where the site says (`Hata::homeUsing()`), else to their account's profile page, so nobody lands on
| a 403 page.
*/
Route::get('dashboard', function (Request $request, Panels $panels) {
    $panel = $panels->firstFor($request->user());

    return $panel !== null
        ? redirect()->to($panel->route('dashboard'))
        : redirect()->to(Hata::homeOf($request->user(), $request));
})->middleware('auth')->name('dashboard');

/*
| Public media library files. No auth: the URLs are embedded in site content.
| No "web" middleware either: a page may request dozens of files, and none of them
| needs a session, cookies, CSRF or a locale.
*/
Route::get('media/{key}/{name}', MediaController::class)
    ->where('key', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')
    ->where('name', '[^/]+')
    ->withoutMiddleware('web')
    ->name('media.show');

/*
| The static address of a locally stored image, for when the `public/storage` link is missing and the web server
| does not answer it itself. It must not depend on the link's state.
*/
Route::get('storage/media/{path}', StaticMediaFallbackController::class)
    ->where('path', '.+')
    ->withoutMiddleware('web')
    ->name('media.static');

/*
| A file of a theme's `assets/`, for when the `public/themes/<key>` link is missing and the web server does not answer
| the address itself. Without the "web" middleware, like the media files: no session, cookies or query. The controller
| decides the key and the path (only regular files inside `assets/`, no dot files, no PHP).
*/
Route::get('themes/{key}/{path}', ThemeAssetController::class)
    ->where('path', '.+')
    ->withoutMiddleware('web')
    ->name('theme.asset');

/*
| The public forms: an address for the `action` of any HTML form, on this site or another. Without the "web" middleware:
| no session, no cookies, no CSRF token. The GET of the address answers 405 here, or the content wildcard below would
| make it a 404.
*/
Route::prefix(FormsPath::resolve())->controller(InboxController::class)->withoutMiddleware('web')->group(function () {
    Route::post('{code}', 'store')->name('form.receive');
    Route::options('{code}', 'options')->name('form.options');
    Route::get('{code}', 'show')->name('form.show');
    Route::get('{code}/thanks', 'thanks')->name('form.thanks');
});

/*
| Online payments: the page of one payment, where the buyer comes back to, and the services' notices. The notices are
| without the "web" middleware, as a service has no session and no CSRF token. The test provider's page is absent in
| production.
*/
Route::prefix(PaymentsPath::resolve())->name('payments.')->group(function () {
    Route::controller(PaymentController::class)->where(['token' => '[A-Za-z0-9]{26}'])->group(function () {
        Route::get('{token}', 'show')->name('show');
        Route::post('{token}', 'start')->name('start');
        Route::get('{token}/return', 'return')->name('return');
        // some services send the buyer back by POST: from their site, so with no CSRF token and no session cookie, and a
        // new session here would replace the buyer's own
        Route::post('{token}/return', 'returnByPost')->withoutMiddleware('web')->name('return.post');
    });

    Route::post('notify/{gatewayKey}', PaymentNoticeController::class)->where('gatewayKey', '[0-9a-z]{26}')->withoutMiddleware('web')->name('notify');

    if (! app()->isProduction()) {
        Route::controller(PaymentTestController::class)->where(['reference' => '[0-9a-z]{26}'])->group(function () {
            Route::get('test/{reference}', 'show')->name('test');
            Route::post('test/{reference}', 'answer');
        });
    }
});

/*
| Where a password manager enrolls and manages passkeys: the account's Security page (`account.security`, a page of
| the Account cluster, registered by routes/admin.php).
*/
Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('account.security'),
        'manage' => route('account.security'),
    ]);
})->name('well-known.passkeys');

require __DIR__.'/admin.php';

/*
| Content records (pages, later posts) at their public addresses. A fallback in both copies, so every other route
| (admin, Fortify, media, Livewire, the home page) wins; ContentRouter resolves the path from code-defined bases.
| Only slug-shaped paths match, so anything else (`/favicon.ico`, `/.env`) stays the router's 404, with no session
| and one query for a redirect. LookUpContent (ordered before the session) answers a slug-shaped address with nothing at it with 404,
| also without a session.
*/
Route::localized(function () {
    Route::get('{path}', ContentController::class)
        ->where('path', ContentRouter::PATH_PATTERN)
        ->middleware(LookUpContent::class)
        ->fallback()
        ->name('content');
});
