<?php

namespace Hata\Support\Auth;

use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;

/**
 * The languages of the sign-in pages and their letters: the admin's, and those of the site that have the lines
 * (`hata::auth`: Hata's own, or the site's in `lang/vendor/hata/<code>/auth.php`). A buyer reads them in the shop's
 * language though the admin has none such.
 */
final class SignInLanguages
{
    /**
     * Fortify's routes of these pages and of what they send.
     */
    private const array ROUTES = ['login', 'login.*', 'register', 'register.*', 'password.*', 'two-factor.login', 'two-factor.login.*', 'verification.*', 'passkey.login*'];

    public function __construct(private readonly ContentLocales $locales) {}

    public function serves(Request $request): bool
    {
        return $request->routeIs(...self::ROUTES);
    }

    public function has(string $code): bool
    {
        return array_key_exists($code, (array) config('hata.panel.interface_locales'))
            || ($this->locales->isActive($code) && Lang::hasForLocale('hata::auth', $code));
    }
}
