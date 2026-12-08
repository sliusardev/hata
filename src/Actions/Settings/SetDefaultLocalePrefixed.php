<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\HataUser;

class SetDefaultLocalePrefixed extends ContentLocaleAction
{
    /**
     * Switch whether the default language's addresses carry its prefix too (`/en/about` instead of `/about`).
     * The list is stored with it, so the first change also stores what was derived until then.
     */
    public function handle(HataUser $actor, bool $on): void
    {
        $this->authorize($actor);

        $this->store($this->locales->entries(), $this->locales->defaultCode(), ['content_prefix_default' => $on]);
    }
}
