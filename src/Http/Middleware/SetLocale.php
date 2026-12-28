<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Support\Auth\SignInLanguages;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function __construct(private readonly ContentLocales $locales, private readonly SignInLanguages $signIn) {}

    /**
     * Apply the interface language. A signed-in user gets their own, else the site's default. A guest gets the
     * language of the site they last saw (when the interface is translated into it and it is still on), else
     * the site's default. The sign-in pages also speak the site's languages the admin has not (`SignInLanguages`).
     *
     * On public pages SetContentLocale runs after this and sets the language of the address.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $signingIn = $this->signIn->serves($request);

        app()->setLocale(
            ($user !== null ? $this->known($user->locale, $signingIn) : $this->lastSiteLanguage($request, $signingIn))
                ?? $this->locales->interfaceDefault(),
        );

        return $next($request);
    }

    private function known(mixed $locale, bool $signingIn): ?string
    {
        return is_string($locale) && (array_key_exists($locale, (array) config('hata.panel.interface_locales')) || ($signingIn && $this->signIn->has($locale)))
            ? $locale : null;
    }

    private function lastSiteLanguage(Request $request, bool $signingIn): ?string
    {
        $locale = $this->known($request->hasSession() ? $request->session()->get(ContentLocales::SESSION_KEY) : null, $signingIn);

        return $locale !== null && $this->locales->isActive($locale) ? $locale : null;
    }
}
