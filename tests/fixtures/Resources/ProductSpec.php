<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a product's specifications, kept in the order of `position`: rows of each translation.
 *
 * @property int $id
 * @property int $product_id
 * @property string $name
 * @property string $value
 * @property int $position
 */
class ProductSpec extends Model
{
    protected $table = 'fixture_product_specs';

    protected $guarded = ['id'];

    public $timestamps = false;

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
