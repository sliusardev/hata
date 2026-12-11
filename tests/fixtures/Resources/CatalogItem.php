<?php

namespace Tests\Fixtures\Resources;

use Hata\Contracts\UsesMedia;
use Hata\Enums\EntryStatus;
use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\Concerns\Translatable;
use Hata\Resources\Concerns\UsesMediaAsResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A site's model with public pages under another resource's: an item of the catalogue, a record per language, filed
 * under a section, with a cost that is never public.
 *
 * @property int $id
 * @property string $name
 * @property int|null $section_id
 * @property string|null $summary
 * @property string|null $secret_cost
 * @property int|null $photo_id
 * @property int|null $drawing_id
 * @property list<int>|null $gallery
 * @property string $locale
 * @property string $translation_group
 * @property EntryStatus $status
 * @property Carbon|null $published_at
 * @property Carbon|null $deleted_at
 * @property string|null $slug
 * @property string|null $path
 */
class CatalogItem extends Model implements UsesMedia
{
    use HasPublicAddress;
    use Publishable;
    use SoftDeletes;
    use Translatable;
    use UsesMediaAsResource;

    protected $table = 'fixture_catalog_items';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['gallery' => 'array'];
    }

    /**
     * @return BelongsTo<CatalogSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(CatalogSection::class, 'section_id');
    }
}
