<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A crate of a model without a trash: a delete is for good.
 *
 * @property int $id
 * @property string $translation_group
 */
class OpenCrate extends Model
{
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
}
