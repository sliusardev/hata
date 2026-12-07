<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\Searchable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A site's model for the resources' tests: a maker of machines.
 *
 * @property int $id
 * @property string $name
 * @property string|null $country
 * @property string|null $search_index
 */
class Maker extends Model
{
    use Searchable;

    protected $table = 'fixture_makers';

    /**
     * @return HasMany<Machine, $this>
     */
    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class);
    }
}
