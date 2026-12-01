<?php

namespace Hata\Actions\Blocks;

use Hata\Blocks\BlockPositions;
use Hata\Contracts\AdminUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\BlockPlacement;
use Hata\Models\EntryGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class ReorderBlockPlacements
{
    /**
     * The gap between two neighbours after a reorder: 10, 20, 30, …, so a block can still be put between two others by
     * the number in its form.
     */
    public const int STEP = 10;

    /**
     * Moves a block group one place up or down in a position of the theme in use, and renumbers the whole position to
     * `STEP`, `2 × STEP`, … in the public order (`order`, then id), so equal orders stop being ambiguous. At the first
     * or last place the block stays where it is and the position is still renumbered. The position's placements are
     * locked for the transaction; the actor needs `<type>.edit` for the type of every block in the position, those
     * the actor cannot see included.
     *
     * @param  string  $direction  `up` or `down`
     *
     * @throws ProtectedActionException when the theme lacks the position, the group is not placed in it, or the
     *                                  actor may not edit every block of it
     */
    public function handle(AdminUser $actor, string $position, int $groupId, string $direction): void
    {
        $step = match ($direction) {
            'up' => -1,
            'down' => 1,
            default => throw new InvalidArgumentException("Unknown direction [{$direction}]."),
        };

        if (! array_key_exists($position, app(BlockPositions::class)->labels())) {
            throw ProtectedActionException::because('hata::blocks.positions.not_in_theme');
        }

        DB::transaction(function () use ($actor, $position, $groupId, $step): void {
            $placements = BlockPlacement::query()
                ->where('position', $position)
                ->orderBy('order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'entry_group_id', 'order'])
                ->values()
                ->all();

            $index = array_find_key($placements, fn (BlockPlacement $placement): bool => (int) $placement->entry_group_id === $groupId);

            if ($index === null) {
                throw ProtectedActionException::because('hata::blocks.positions.not_in_position');
            }

            $types = EntryGroup::query()
                ->whereKey(array_map(fn (BlockPlacement $placement): int => (int) $placement->entry_group_id, $placements))
                ->distinct()
                ->pluck('type');

            foreach ($types as $type) {
                if (Gate::forUser($actor)->denies("{$type}.edit")) {
                    throw ProtectedActionException::because('hata::blocks.positions.reorder_denied');
                }
            }

            $target = $index + $step;

            if (isset($placements[$target])) {
                [$placements[$index], $placements[$target]] = [$placements[$target], $placements[$index]];
            }

            foreach ($placements as $place => $placement) {
                $order = ($place + 1) * self::STEP;

                if ((int) $placement->order !== $order) {
                    $placement->update(['order' => $order]);
                }
            }
        });
    }
}
