<?php

namespace Hata\Inbox;

use Hata\Models\InboxForm;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;

/**
 * The language a visitor reads in. A form's address has none of its own, so it is told by the page the form is on.
 */
final class VisitorLanguage
{
    public function __construct(private readonly ContentLocales $locales) {}

    /**
     * On this site the language of the page's address (without a prefix, the default one), elsewhere the browser's first
     * language that the site has on; null when there is none.
     */
    public function of(Request $request): ?string
    {
        $referer = (string) $request->headers->get('Referer');
        $active = $this->locales->activeCodes();

        if (InboxForm::hostOf($referer) !== InboxForm::hostOf($request->getHost())) {
            // Symfony answers with an underscore (`pt_BR`), and with the first one when none fits
            $wanted = array_map(fn (string $code): string => strtolower(explode('_', $code)[0]), $request->getLanguages());
            $preferred = $request->getPreferredLanguage($active);
            $code = array_find($active, fn (string $code): bool => str_replace('-', '_', $code) === $preferred);

            return $code !== null && in_array(strtolower(explode('-', $code)[0]), $wanted, true) ? $code : null;
        }

        $path = (string) parse_url($referer, PHP_URL_PATH);
        $base = $request->getBaseUrl();
        $path = $base !== '' && str_starts_with($path, $base.'/') ? substr($path, strlen($base)) : $path;
        $code = $this->locales->codeForPrefix(explode('/', trim($path, '/'))[0]);

        return $this->locales->isActive($code) ? $code : $this->locales->defaultCode();
    }
}
