<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record filed under a catalogue section, deleted with its section (a cascade).
 *
 * @property int $id
 * @property string $name
 * @property int|null $section_id
 * @property int|null $parent_id
 * @property string $locale
 * @property string|null $slug
 * @property string|null $path
 */
class CatalogPart extends Model
{
    use HasPublicAddress;
    use Translatable;

    protected $table = 'fixture_catalog_parts';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<CatalogSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(CatalogSection::class, 'section_id');
    }

    /**
     * The part this one sits in, for a resource that nests parts in a tree of their own.
     *
     * @return BelongsTo<CatalogPart, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(CatalogPart::class, 'parent_id');
    }
}
