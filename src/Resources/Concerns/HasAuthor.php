<?php

namespace Hata\Resources\Concerns;

use Hata\Contracts\HataUser;
use Hata\Hata;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Gives a resource's model an author: its `author_id` column (`$table->authored()` in the migration, a nullable key of
 * the site's users, emptied when the user is deleted) names the user who wrote the record (`author()`).
 *
 * @phpstan-require-extends Model
 */
trait HasAuthor
{
    /**
     * @return BelongsTo<Authenticatable&HataUser, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Hata::userModel(), 'author_id');
    }
}
