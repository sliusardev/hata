<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A crate, a record per language, whose sizes belong to the group of translations.
 *
 * @property int $id
 * @property string $name
 * @property string $locale
 * @property string $translation_group
 */
class Crate extends Model
{
    use SoftDeletes;
    use Translatable;

    protected $table = 'fixture_crates';

    protected $guarded = ['id'];

    /**
     * @return HasMany<CrateSize, $this>
     */
    public function sizes(): HasMany
    {
        return $this->hasMany(CrateSize::class, 'crate_group', 'translation_group');
    }

    /**
     * The sizes keyed by the record, as a relation that cannot be shared.
     *
     * @return HasMany<CrateSize, $this>
     */
    public function ownSizes(): HasMany
    {
        return $this->hasMany(CrateSize::class, 'crate_group');
    }
}
