<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\AdminUser;
use Hata\Exceptions\ContentLocaleException;

class SetContentLocalePrefix extends ContentLocaleAction
{
    /**
     * Choose the first segment of a language's addresses: its code, or one of the prefixes the catalogue allows
     * it (`ua` for Ukrainian). The code keeps its meaning everywhere else; only the addresses change. Choosing the
     * code again removes the stored prefix.
     *
     * @throws ContentLocaleException
     */
    public function handle(AdminUser $actor, string $code, string $prefix): void
    {
        $this->authorize($actor);

        if (! $this->locales->has($code)) {
            throw ContentLocaleException::notAdded();
        }

        if ($prefix !== $code && ! in_array($prefix, $this->catalog->variantsOf($code), true)) {
            throw ContentLocaleException::notAVariant();
        }

        $entries = array_map(
            fn (array $entry): array => $entry['code'] === $code ? [...$entry, 'prefix' => $prefix] : $entry,
            $this->locales->entries(),
        );

        $this->store($entries, $this->locales->defaultCode());
    }
}
