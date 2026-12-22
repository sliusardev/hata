<?php

namespace Acme\Reviews\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $review_id
 * @property string $body
 */
class ReviewReply extends Model
{
    protected $table = 'acme_review_replies';

    protected $guarded = ['id'];
}
