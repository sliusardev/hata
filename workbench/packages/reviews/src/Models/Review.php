<?php

namespace Acme\Reviews\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $author
 * @property int $rating
 * @property bool $approved
 */
class Review extends Model
{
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
