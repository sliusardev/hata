<?php

namespace Hata\Support\Resources;

use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\PublicSite\PublicRecord;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A record of a public resource as the public site sees it (ResourceSource): the site's model (`$model`, any Eloquent
 * model with `HasPublicAddress`, which need not implement PublicRecord itself), its resource, and whether it is public,
 * decided once by the lookup (`ResourceSource::isPublic()`). The router, LookUpContent and the controller treat it as
 * they treat a content entry.
 */
final readonly class ResourceRecord implements PublicRecord
{
    public function __construct(
        public Resource $resource,
        public Model $model,
        private bool $public,
    ) {}

    public function isPublic(): bool
    {
        return $this->public;
    }

    /**
     * @throws LogicException when the record has no address in that language
     */
    public function publicUrl(?string $locale = null): string
    {
        return app(Resources::class)->publicUrl($this->resource, $this->model, $locale);
    }

    public function publicLocale(): ?string
    {
        return $this->resource->isTranslatable() ? (string) $this->model->getAttribute('locale') : null;
    }
}
