<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A site's translatable model with a trash whose table (made by the test that uses it) has no unique index on its
 * group and language, as a site's hand-written columns may lack: a leaflet.
 *
 * @property int $id
 * @property string $title
 * @property string $locale
 * @property string $translation_group
 */
class Leaflet extends Model
{
    use SoftDeletes;
    use Translatable;

    protected $table = 'fixture_leaflets';

    protected $guarded = ['id'];
}
