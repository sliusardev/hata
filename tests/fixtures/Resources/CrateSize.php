<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Model;

/**
 * A size of a crate with its price, one for every language.
 *
 * @property int $id
 * @property string $crate_group
 * @property string $label
 * @property string $price
 * @property string|null $sku
 * @property int $position
 */
class CrateSize extends Model
{
    protected $table = 'fixture_crate_sizes';

    public $timestamps = false;

    protected $guarded = ['id'];
}
