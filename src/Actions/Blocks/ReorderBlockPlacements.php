<?php

namespace Hata\Actions\Blocks;

use Closure;
use Hata\Blocks\BlockPositions;
use Hata\Content\BlockType;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Support\Content\ContentTypes;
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

    public function __construct(private readonly ContentTypes $types) {}

    /**
     * Moves a block group one place up or down in a position of the theme in use, and renumbers the whole position to
     * `STEP`, `2 × STEP`, … in the public order (`order`, then id), so equal orders stop being ambiguous. At the first
     * or last place the block stays where it is and the position is still renumbered. Only the blocks the Positions
     * page lists take part: groups of a registered block type with a record out of the trash. The others (a group
     * whose records are all in the trash, a type no longer registered) are inert: they keep their `order` and need no
     * right. The position's placements are locked for the transaction; the actor needs `<type>.edit` for the type of
     * every block taking part, those of a type the actor cannot list included.
     *
     * @param  string  $direction  `up` or `down`
     * @return array{from: int, to: int, order: list<int>} the block's place before and after, and the groups taking part
     *                                                     in their new order (what an undo checks, `undo()`)
     *
     * @throws ProtectedActionException when the theme lacks the position, the group is not placed in it, or the
     *                                  actor may not edit every block of it
     */
    public function handle(HataUser $actor, string $position, int $groupId, string $direction): array
    {
        $step = match ($direction) {
            'up' => -1,
            'down' => 1,
            default => throw new InvalidArgumentException("Unknown direction [{$direction}]."),
        };

        return $this->reorder($actor, $position, $groupId, fn (int $index): int => $index + $step);
    }

    /**
     * Moves a block group to the place `$index` (counted from 0 among the blocks taking part, those between shifting
     * by one): a drop of a drag on the Positions page. The rules, the renumbering and the refusals are `handle()`'s; at an
     * index outside the position the block stays where it is.
     *
     * @return array{from: int, to: int, order: list<int>} as `handle()`'s
     *
     * @throws ProtectedActionException when the theme lacks the position, the group is not placed in it, or the
     *                                  actor may not edit every block of it
     */
    public function moveTo(HataUser $actor, string $position, int $groupId, int $index): array
    {
        return $this->reorder($actor, $position, $groupId, fn (): int => $index);
    }

    /**
     * Puts a moved block back at `$index`, its place before the move, only while the position is still as that move
     * left it (`$order`, the groups in order that `handle()` or `moveTo()` returned): a move by anyone since, an added,
     * removed or trashed block, refuses the undo. The rules and refusals are `moveTo()`'s.
     *
     * @param  list<int>  $order
     * @return array{from: int, to: int, order: list<int>}
     *
     * @throws ProtectedActionException as `moveTo()`, and `hata::blocks.positions.undo_stale` when the position changed
     */
    public function undo(HataUser $actor, string $position, int $groupId, int $index, array $order): array
    {
        return $this->reorder($actor, $position, $groupId, fn (): int => $index, $order);
    }

    /**
     * @param  Closure(int): int  $target  the place the block goes to, from its current one
     * @param  list<int>|null  $expected  the groups the position must hold, in order, for the move to go on (an undo's)
     * @return array{from: int, to: int, order: list<int>}
     */
    private function reorder(HataUser $actor, string $position, int $groupId, Closure $target, ?array $expected = null): array
    {
        if (! array_key_exists($position, app(BlockPositions::class)->labels())) {
            throw ProtectedActionException::because('hata::blocks.positions.not_in_theme');
        }

        return DB::transaction(function () use ($actor, $position, $groupId, $target, $expected): array {
            $placements = BlockPlacement::query()
                ->where('position', $position)
                ->orderBy('order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'entry_group_id', 'order'])
                ->values()
                ->all();

            $ids = array_map(fn (BlockPlacement $placement): int => (int) $placement->entry_group_id, $placements);
            $types = EntryGroup::query()->whereKey($ids)->pluck('type', 'id')->all();
            $live = array_flip(array_map(intval(...), Entry::query()->whereIn('entry_group_id', $ids)->distinct()->pluck('entry_group_id')->all()));

            // what the Positions page lists: groups of a registered block type with a record out of the trash
            $placements = array_values(array_filter($placements, function (BlockPlacement $placement) use ($types, $live): bool {
                $group = (int) $placement->entry_group_id;

                return isset($live[$group]) && $this->types->find((string) ($types[$group] ?? '')) instanceof BlockType;
            }));

            $index = array_find_key($placements, fn (BlockPlacement $placement): bool => (int) $placement->entry_group_id === $groupId);
            $listed = static fn (array $placements): array => array_values(array_map(fn (BlockPlacement $placement): int => (int) $placement->entry_group_id, $placements));

            if ($index === null) {
                throw ProtectedActionException::because('hata::blocks.positions.not_in_position');
            }

            foreach ($placements as $placement) {
                $type = (string) $types[(int) $placement->entry_group_id];

                if (Gate::forUser($actor)->denies("{$type}.edit")) {
                    throw ProtectedActionException::because('hata::blocks.positions.reorder_denied');
                }
            }

            // an undo goes on only over the position as its move left it (checked after the rights, so an actor who
            // lost them is told that, not that the position changed)
            if ($expected !== null && $listed($placements) !== $expected) {
                throw ProtectedActionException::because('hata::blocks.positions.undo_stale');
            }

            $to = $target($index);

            // a place outside the position (up from the first, down from the last): the block stays where it is
            if (isset($placements[$to])) {
                $moved = array_splice($placements, $index, 1);
                array_splice($placements, $to, 0, $moved);
            } else {
                $to = $index;
            }

            foreach ($placements as $place => $placement) {
                $order = ($place + 1) * self::STEP;

                if ((int) $placement->order !== $order) {
                    $placement->update(['order' => $order]);
                }
            }

            return ['from' => $index, 'to' => $to, 'order' => $listed($placements)];
        });
    }
}
