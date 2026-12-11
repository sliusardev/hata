<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record filed under a catalogue section, that keeps its section from being deleted (a restriction).
 *
 * @property int $id
 * @property string $name
 * @property int|null $section_id
 * @property string $locale
 * @property string|null $slug
 * @property string|null $path
 */
class CatalogKit extends Model
{
    use HasPublicAddress;
    use Translatable;

    protected $table = 'fixture_catalog_kits';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<CatalogSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(CatalogSection::class, 'section_id');
    }
}
