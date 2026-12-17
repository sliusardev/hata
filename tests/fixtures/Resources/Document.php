<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A document of a fixture machine (`Machine::documents()`, a `morphMany`), without a resource.
 *
 * @property int $id
 * @property string $documentable_type
 * @property int $documentable_id
 * @property string $title
 */
class Document extends Model
{
    public $timestamps = false;

    protected $table = 'fixture_documents';

    /**
     * @return MorphTo<Model, $this>
     */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }
}
