<?php

namespace Acme\Reviews\Models;

use Hata\Channels\HasDeliveries;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $author
 * @property int $rating
 * @property bool $approved
 * @property string|null $email
 * @property string|null $locale
 */
class Review extends Model
{
    use HasDeliveries;

    protected $table = 'acme_reviews';

    protected $guarded = ['id'];

    /**
     * @return HasMany<ReviewReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(ReviewReply::class);
    }

    protected function casts(): array
    {
        return ['approved' => 'boolean'];
    }
}
