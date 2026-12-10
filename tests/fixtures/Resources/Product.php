<?php

namespace Tests\Fixtures\Resources;

use Hata\Contracts\UsesMedia;
use Hata\Enums\EntryStatus;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Concerns\Translatable;
use Hata\Resources\Concerns\UsesMediaAsResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A site's model with translations, publishing and a trash: a product, a record per language, its `code` shared by
 * the group, its slug unique within a language, its category the one of its own language, and its specs as rows.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $code
 * @property int|null $category_id
 * @property int|null $photo_id
 * @property string|null $summary
 * @property string|null $search_index
 * @property string $locale
 * @property string $translation_group
 * @property EntryStatus $status
 * @property Carbon|null $published_at
 * @property Carbon|null $deleted_at
 */
class Product extends Model implements UsesMedia
{
    use Publishable;
    use Searchable;
    use SoftDeletes;
    use Translatable;
    use UsesMediaAsResource;

    protected $table = 'fixture_products';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * @return HasMany<ProductSpec, $this>
     */
    public function specs(): HasMany
    {
        return $this->hasMany(ProductSpec::class);
    }
}
