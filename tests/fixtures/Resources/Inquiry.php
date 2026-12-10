<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A site's model with none of the three: an inquiry about a product (which has a record per language).
 *
 * @property int $id
 * @property string $name
 * @property int|null $product_id
 * @property string|null $message
 */
class Inquiry extends Model
{
    protected $table = 'fixture_inquiries';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
