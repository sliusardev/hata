<?php

namespace Tests\Fixtures\Content;

use Hata\Content\Types\HomeType;
use Hata\Models\Entry;
use Hata\Support\Seo\PageMeta;
use Illuminate\Database\Eloquent\Model;

/**
 * A site's home page type: the Ukrainian home drawn with `home/promo` (chosen in code), its unpublished home with
 * `home/unpublished/coming-soon` in English (`missing` elsewhere: a key the theme lacks), a `promo` variable for the
 * view and its own share title.
 */
class PromoHomeType extends HomeType
{
    public function template(Model $record): ?string
    {
        return $record instanceof Entry && $record->locale === 'uk' ? 'promo' : null;
    }

    public function unpublishedTemplate(string $locale): ?string
    {
        return $locale === 'en' ? 'coming-soon' : 'missing';
    }

    /**
     * @return array<string, mixed>
     */
    public function publicViewData(Model $record): array
    {
        return ['promo' => 'Promo for '.$record->getAttribute('title')];
    }

    public function publicMeta(Model $record, PageMeta $meta): void
    {
        $meta->setOgTitle('Share '.$record->getAttribute('title'));
    }
}
