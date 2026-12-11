<?php

namespace Tests\Fixtures\Resources;

use Hata\Enums\EntryStatus;
use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A site's model with public pages in a tree: a section of the catalogue, a record per language, under its parent
 * section, with the catalogue's items filed under it.
 *
 * @property int $id
 * @property string $name
 * @property int|null $parent_id
 * @property int $position
 * @property string $locale
 * @property string $translation_group
 * @property EntryStatus $status
 * @property Carbon|null $published_at
 * @property Carbon|null $deleted_at
 * @property string|null $slug
 * @property string|null $path
 */
class CatalogSection extends Model
{
    use HasPublicAddress;
    use Publishable;
    use SoftDeletes;
    use Translatable;

    protected $table = 'fixture_catalog_sections';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<CatalogSection, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(CatalogSection::class, 'parent_id');
    }

    /**
     * @return HasMany<CatalogItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CatalogItem::class, 'section_id');
    }
}
