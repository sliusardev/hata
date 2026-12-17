<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\Searchable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A site's model for the resources' tests: a maker of machines.
 *
 * @property int $id
 * @property string $name
 * @property string|null $country
 * @property int|null $parent_id
 * @property string|null $search_index
 */
class Maker extends Model
{
    use Searchable;

    protected $table = 'fixture_makers';

    /**
     * The maker this one is a brand of.
     *
     * @return BelongsTo<Maker, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'parent_id');
    }

    /**
     * The makers that are this one's brands (a self-relation).
     *
     * @return HasMany<Maker, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Maker::class, 'parent_id');
    }

    /**
     * @return HasMany<Machine, $this>
     */
    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class);
    }
}
