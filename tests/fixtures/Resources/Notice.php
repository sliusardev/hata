<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Model;

/**
 * A site's model with flat public pages at the root in English (below a base in Ukrainian), a record per language: a notice.
 *
 * @property int $id
 * @property string $name
 * @property string $locale
 * @property string|null $slug
 * @property string|null $path
 */
class Notice extends Model
{
    use HasPublicAddress;
    use Translatable;

    protected $table = 'fixture_notices';

    protected $guarded = ['id'];
}
