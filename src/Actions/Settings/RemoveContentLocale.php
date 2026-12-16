<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ContentLocaleException;
use Hata\Models\Entry;
use Hata\Resources\Resources;

class RemoveContentLocale extends ContentLocaleAction
{
    /**
     * Take a language off the site's list. Not the default one, nor one that has content records or records of a
     * translatable resource (those in the trash count too; one query per such resource): switching it off is how such
     * a language is hidden.
     *
     * @throws ContentLocaleException
     */
    public function handle(HataUser $actor, string $code): void
    {
        $this->authorize($actor);

        if (! $this->locales->has($code)) {
            throw ContentLocaleException::notAdded();
        }

        if ($code === $this->locales->defaultCode()) {
            throw ContentLocaleException::isDefault();
        }

        $records = Entry::withTrashed()->where('locale', $code)->count();

        if ($records > 0) {
            throw ContentLocaleException::hasContent($records);
        }

        foreach (app(Resources::class)->all() as $resource) {
            // a group's records are its members'
            if (! $resource->isTranslatable() || $resource->isGroup()) {
                continue;
            }

            $records = $resource->newModel()->newQueryWithoutScopes()->where('locale', $code)->count();

            if ($records > 0) {
                throw ContentLocaleException::resourceHasRecords($resource->pluralModelLabel(), $records);
            }
        }

        $this->store(
            array_values(array_filter($this->locales->entries(), fn (array $entry): bool => $entry['code'] !== $code)),
            $this->locales->defaultCode(),
        );
    }
}
