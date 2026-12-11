<?php

namespace Hata\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An old path of a resource record with public pages that now lives at another one: `resource` is the resource's
 * key, `record_key` the record's, `locale` null for a resource without translations.
 *
 * @property int $id
 * @property string $resource
 * @property string|null $locale
 * @property string $path
 * @property int $record_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['resource', 'locale', 'path', 'record_key'])]
class ResourceRedirect extends Model {}
