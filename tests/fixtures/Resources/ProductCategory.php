<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A site's model with translations only: a category of products, a record per language, its place (`position`)
 * shared by the group.
 *
 * @property int $id
 * @property string $name
 * @property int|null $parent_id
 * @property int $position
 * @property string $locale
 * @property string $translation_group
 */
class ProductCategory extends Model
{
    use Translatable;

    protected $table = 'fixture_product_categories';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'parent_id');
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
