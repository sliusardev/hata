<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Concerns\HasPublicAddress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A site's model with flat public pages and nothing else: a dealer, one record for every language, always public.
 *
 * @property int $id
 * @property string $name
 * @property string|null $city
 * @property string|null $slug
 * @property string|null $path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Dealer extends Model
{
    use HasPublicAddress;

    protected $table = 'fixture_dealers';

    protected $guarded = ['id'];
}
