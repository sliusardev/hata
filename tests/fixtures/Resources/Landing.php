<?php

namespace Tests\Fixtures\Resources;

use Hata\Enums\EntryStatus;
use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A site's model with public pages at the site's root, in a tree: a landing page, a record per language.
 *
 * @property int $id
 * @property string $name
 * @property string $kind
 * @property int|null $parent_id
 * @property string $locale
 * @property string $translation_group
 * @property EntryStatus $status
 * @property Carbon|null $published_at
 * @property Carbon|null $deleted_at
 * @property string|null $slug
 * @property string|null $path
 */
class Landing extends Model
{
    use HasPublicAddress;
    use Publishable;
    use SoftDeletes;
    use Translatable;

    protected $table = 'fixture_landings';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Landing, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Landing::class, 'parent_id');
    }
}
