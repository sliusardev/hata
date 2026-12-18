<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\ViewOnSite;
use Illuminate\Database\Eloquent\Model;

/**
 * View on site (Hata's, `viewOnSite`): the record's public page in a new tab (`Resource::getPublicUrl()`), for a
 * public record (to a user who may edit it when the resource narrows its public query); in a switched-off language
 * it is drawn disabled with a note. Not in a trash.
 */
class ViewOnSiteAction extends Action
{
    use ActsOnResourceRecords;

    public static function getDefaultName(): ?string
    {
        return 'viewOnSite';
    }

    protected function setUp(): void
    {
        $this->icon('arrow-top-right-on-square')
            ->url(fn (Model $record, ?ListContext $context): string => (string) self::ownerOf($context, $record, $this->resource)?->getPublicUrl($record), shouldOpenInNewTab: true)
            ->visible(self::outsideTrash())
            ->disabled(fn (Model $record, ?ListContext $context): bool => ! $this->languageOn($context, $record))
            ->tooltip(fn (Model $record, ?ListContext $context): ?string => $this->languageOn($context, $record) ? null : 'hata::content.form.language_off')
            ->guard(function (Model $record, HataUser $user, ?ListContext $context): bool {
                $owner = self::ownerOf($context, $record, $this->resource);

                return $owner !== null
                    && ($owner === ($context->resource ?? $this->resource) || ViewOnSite::offeredBy($owner))
                    && ViewOnSite::rowAllows($owner, $record, $user)
                    && (string) $owner->getPublicUrl($record) !== '';
            });
    }

    private function languageOn(?ListContext $context, Model $record): bool
    {
        $owner = self::ownerOf($context, $record, $this->resource);

        return $owner === null || ViewOnSite::rowLanguageOn($owner, $record);
    }
}
