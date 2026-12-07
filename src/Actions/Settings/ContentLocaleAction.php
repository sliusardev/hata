<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\AdminUser;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Gate;

/**
 * What the actions that change the site's content languages share: the permission and the way the list is
 * stored. The list is always written whole, with the default language, so the first change also stores what
 * was derived until then.
 */
abstract class ContentLocaleAction
{
    public function __construct(
        protected readonly SiteSettings $settings,
        protected readonly ContentLocales $locales,
        protected readonly LanguageCatalog $catalog,
    ) {}

    protected function authorize(AdminUser $actor): void
    {
        Gate::forUser($actor)->authorize('settings.edit');
    }

    /**
     * A language's prefix is written only when it differs from its code, so a site that never chose one stores
     * the list as before.
     *
     * @param  list<array{code: string, active: bool, prefix?: string}>  $entries
     * @param  array<string, mixed>  $more  Other settings to store in the same write.
     */
    protected function store(array $entries, string $default, array $more = []): void
    {
        $this->settings->put([
            'content_locales' => array_map(
                fn (array $entry): array => isset($entry['prefix']) && $entry['prefix'] !== $entry['code']
                    ? ['code' => $entry['code'], 'active' => $entry['active'], 'prefix' => $entry['prefix']]
                    : ['code' => $entry['code'], 'active' => $entry['active']],
                $entries,
            ),
            'content_default_locale' => $default,
            ...$more,
        ]);
    }
}
