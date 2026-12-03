<?php

namespace Hata\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where a block is drawn. One row per group of a block type, so every language of the block shows in the same place;
 * written by `SaveBlockPlacement`, removed with the group.
 *
 * `targets` by `visibility`: null for `all`; for `only` and `except` a list of `'home'` and
 * `['group' => <entry group id>, 'children' => <bool>]`; for `types` a list of content type keys.
 *
 * @property int $id
 * @property int $entry_group_id
 * @property string|null $position
 * @property int $order
 * @property string $visibility
 * @property list<string|array{group: int, children: bool}>|null $targets
 * @property bool $fallback
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['entry_group_id', 'position', 'order', 'visibility', 'targets', 'fallback'])]
class BlockPlacement extends Model
{
    /**
     * A position key: lowercase letters and digits in words joined by a hyphen or an underscore (`home_text`,
     * `home-text`), at most 64 characters (`POSITION_MAX`). Wider than a theme key, since a position is never a folder
     * or a namespace and a developer writes it as a PHP array key.
     */
    public const string POSITION_PATTERN = '/^[a-z0-9]+([-_][a-z0-9]+)*$/D';

    public const int POSITION_MAX = 64;

    public const array VISIBILITIES = ['all', 'only', 'except', 'types'];

    /**
     * The target that is the home page, whichever view draws it.
     */
    public const string HOME = 'home';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'targets' => 'array',
            'fallback' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<EntryGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(EntryGroup::class, 'entry_group_id');
    }
}
