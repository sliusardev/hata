<?php

namespace Hata\Content\Pages;

use Closure;
use Hata\Actions\Blocks\ReorderBlockPlacements;
use Hata\Blocks\BlockPositions;
use Hata\Content\BlockListFilters;
use Hata\Content\BlocksCluster;
use Hata\Content\BlocksResource;
use Hata\Content\BlockType;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Notifications\Notification;
use Hata\Pages\Page;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The Positions tab of the Blocks cluster (`<admin>/blocks/positions`, `admin.pages.block-positions`): what is placed
 * where. One card per position of the theme in use (its manifest only, decision 85), the blocks in each in the public
 * order with a drag handle and up and down buttons, then the blocks whose stored position the theme lacks. Hata's own
 * page, open to a user who may open All blocks (`permission()`: any of `view`, `edit`, `create` on an active block
 * type); only blocks of the types the user may list are shown (those of a switched-off type greyed); a group whose
 * records are all in the trash and a type no longer registered are inert (not listed, not renumbered). Its up and down
 * buttons are its own actions (`moveUp`, `moveDown`, and `moveTo` for a drop), authorized per type by
 * `ReorderBlockPlacements`. Two queries whatever the number of blocks: the placements with their groups' types, then
 * the records of the placed groups of registered block types.
 *
 * @phpstan-type Row array{group: int, type: string, typeLabel: string, typeActive: bool, title: string, editUrl: string|null, records: Collection<int, Entry>, published: bool, where: string, fallback: bool}
 *
 * @property-read array{positions: list<array{key: string, label: string, rows: list<Row>, reorderable: bool}>, missing: list<array{key: string, rows: list<Row>}>} $overview
 */
final class BlockPositionsPage extends Page
{
    public function key(): string
    {
        return 'block-positions';
    }

    public function slug(): string
    {
        return 'positions';
    }

    public function cluster(): string
    {
        return BlocksCluster::class;
    }

    public function title(): string
    {
        return (string) __('hata::blocks.tabs.positions');
    }

    public function navigationIcon(): string
    {
        return 'squares-2x2';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    /**
     * All blocks' rule: open while a block type is active and the user may view, edit or create one of them (the
     * group's members, asked once per request). A closure, not a gate: without an active block type it is closed to a
     * super admin too.
     *
     * @return Closure(HataUser): bool
     */
    public function permission(): Closure
    {
        return function (HataUser $user): bool {
            $blocks = app(Resources::class)->find(BlocksResource::KEY);

            return $blocks !== null && $blocks->isAvailable() && array_any(['view', 'edit', 'create'], fn (string $action): bool => $blocks->allows($action, $user));
        };
    }

    public function render(): View
    {
        return view('hata::admin.blocks.positions');
    }

    /**
     * The cards read best at 5xl, as before the cluster.
     */
    protected function naturalContentWidth(): string
    {
        return '5xl';
    }

    /**
     * All blocks, narrowed to the blocks placed nowhere.
     */
    public function unplacedUrl(): string
    {
        return BlocksResource::url(['filter' => ['position' => BlockListFilters::POSITION_NONE]]);
    }

    /**
     * The last move this page made, while it may be undone: the position, the block group, its place before the move
     * and the groups of the position in the order the move left them (`ReorderBlockPlacements::undo()` checks them).
     * Locked: the browser cannot write it.
     *
     * @var array{position: string, group: int, from: int, order: list<int>}|null
     */
    #[Locked]
    public ?array $lastMove = null;

    public function moveUp(string $position, int $group): void
    {
        $this->move($position, $group, 'up');
    }

    public function moveDown(string $position, int $group): void
    {
        $this->move($position, $group, 'down');
    }

    /**
     * Puts the block group at the place `$index` of the position (counted from 0): a drop of a drag. The same rules as
     * the up and down buttons (`ReorderBlockPlacements`).
     */
    public function moveTo(string $position, int $group, int $index): void
    {
        $this->move($position, $group, $index);
    }

    /**
     * Whether the theme in use declares positions; without them the page explains where they come from.
     */
    #[Computed]
    public function hasPositions(): bool
    {
        return app(BlockPositions::class)->labels() !== [];
    }

    #[Computed]
    public function managesThemes(): bool
    {
        return Gate::forUser($this->actor())->allows('themes.manage');
    }

    /**
     * @return list<Language>
     */
    #[Computed]
    public function languages(): array
    {
        return app(ContentLocales::class)->all();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function activeCodes(): array
    {
        return app(ContentLocales::class)->activeCodes();
    }

    /**
     * The page's data: the theme's positions in the manifest's order with their rows, and the stored positions the
     * theme lacks with theirs.
     *
     * @return array{positions: list<array{key: string, label: string, rows: list<Row>, reorderable: bool}>, missing: list<array{key: string, rows: list<Row>}>}
     */
    #[Computed]
    public function overview(): array
    {
        $actor = $this->actor();
        $types = app(ContentTypes::class);
        $labels = app(BlockPositions::class)->labels();
        $viewable = $this->viewableTypes();

        $placements = BlockPlacement::query()
            ->join('entry_groups', 'entry_groups.id', '=', 'block_placements.entry_group_id')
            ->whereNotNull('block_placements.position')
            ->orderBy('block_placements.order')
            ->orderBy('block_placements.id')
            ->get(['block_placements.*', 'entry_groups.type as group_type']);

        // what the page can list and what a reorder renumbers: groups of a registered block type with a record out of
        // the trash; the rest (all records trashed, a type no longer registered) is inert, as `ReorderBlockPlacements`
        $blockTypes = array_filter($types->all(), fn (mixed $type): bool => $type instanceof BlockType);
        $placements = $placements->filter(fn (BlockPlacement $placement): bool => isset($blockTypes[(string) $placement->getAttribute('group_type')]));

        $records = $placements->isEmpty() ? collect() : Entry::query()
            ->whereIn('entry_group_id', $placements->pluck('entry_group_id')->all())
            ->orderBy('id')
            ->get(['id', 'entry_group_id', 'type', 'locale', 'title', 'status', 'published_at'])
            ->groupBy('entry_group_id');

        $placements = $placements->filter(fn (BlockPlacement $placement): bool => $records->has($placement->entry_group_id));

        $rows = [];
        $editable = [];

        foreach ($placements as $placement) {
            $type = (string) $placement->getAttribute('group_type');
            $position = (string) $placement->position;

            // a block of a type the user may not list is not shown, but still takes part in a reorder
            $editable[$position][$type] ??= Gate::forUser($actor)->allows("{$type}.edit");

            if (isset($viewable[$type])) {
                $rows[$position][] = $this->row($placement, $viewable[$type], $records->get($placement->entry_group_id));
            }
        }

        $positions = [];

        foreach ($labels as $key => $label) {
            $positions[] = [
                // a numeric key ('2024') is an int array key
                'key' => (string) $key,
                'label' => $label,
                'rows' => $rows[$key] ?? [],
                'reorderable' => ! in_array(false, $editable[$key] ?? [], true),
            ];
        }

        $missing = [];

        foreach ($rows as $key => $positionRows) {
            if (! array_key_exists($key, $labels)) {
                $missing[] = ['key' => (string) $key, 'rows' => $positionRows];
            }
        }

        return ['positions' => $positions, 'missing' => $missing];
    }

    /**
     * One block's row: its title and edit link in the first site language it exists in, its records in the site's
     * language order for the language codes, and a short account of where it shows.
     *
     * @param  Collection<int, Entry>  $records
     * @return Row
     */
    private function row(BlockPlacement $placement, BlockType $type, Collection $records): array
    {
        $active = app(ContentTypes::class)->isActive($type->key());
        $rank = array_flip(app(ContentLocales::class)->codes());
        $records = $records->sortBy(fn (Entry $record): int => $rank[$record->locale] ?? PHP_INT_MAX)->values();
        $first = $records->firstOrFail();

        return [
            'group' => (int) $placement->entry_group_id,
            'type' => $type->key(),
            'typeLabel' => $type->modelLabel(),
            'typeActive' => $active,
            'title' => $first->title,
            // a type that is off has no admin pages
            'editUrl' => $active ? $type->getUrl('edit', ['record' => $first->id]) : null,
            'records' => $records,
            'published' => $records->contains(fn (Entry $record): bool => $record->isPublic()),
            'where' => $this->where($placement),
            'fallback' => $placement->fallback,
        ];
    }

    /**
     * "Everywhere", "Only on 3 pages", "Everywhere except 1 page" or "On types: Pages, Posts".
     */
    private function where(BlockPlacement $placement): string
    {
        $targets = $placement->targets ?? [];

        return match ($placement->visibility) {
            'only' => trans_choice('hata::blocks.positions.where.only', count($targets)),
            'except' => trans_choice('hata::blocks.positions.where.except', count($targets)),
            'types' => __('hata::blocks.positions.where.types', ['types' => implode(', ', array_map(
                fn (string $key): string => app(ContentTypes::class)->find($key)?->pluralModelLabel() ?? $key,
                array_filter($targets, is_string(...)),
            ))]),
            default => __('hata::blocks.positions.where.all'),
        };
    }

    /**
     * Puts the last moved block back where it was, through the same action and rules, while its position is as the
     * move left it; refused with a toast when anyone changed the position since. Only the last move is undone.
     */
    public function undoMove(): void
    {
        $move = $this->lastMove;
        $this->lastMove = null;

        if ($move === null) {
            return;
        }

        try {
            app(ReorderBlockPlacements::class)->undo($this->actor(), $move['position'], $move['group'], $move['from'], $move['order']);
            Notification::make()->title(__('hata::blocks.positions.undone'))->success()->send();
        } catch (ProtectedActionException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }

        unset($this->overview);
    }

    /**
     * @param  'up'|'down'|int  $to  a step, or the place a drop chose
     */
    private function move(string $position, int $group, string|int $to): void
    {
        $reorder = app(ReorderBlockPlacements::class);
        $this->lastMove = null;

        try {
            $moved = is_int($to) ? $reorder->moveTo($this->actor(), $position, $group, $to) : $reorder->handle($this->actor(), $position, $group, $to);

            if ($moved['from'] !== $moved['to']) {
                $this->lastMove = ['position' => $position, 'group' => $group, 'from' => $moved['from'], 'order' => $moved['order']];
            }
        } catch (ProtectedActionException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }

        unset($this->overview);
    }

    /**
     * The registered block types the user may list, switched-off ones included (their blocks are listed greyed).
     *
     * @return array<string, BlockType>
     */
    private function viewableTypes(): array
    {
        $actor = $this->actor();

        return array_filter(
            app(ContentTypes::class)->all(),
            fn (mixed $type): bool => $type instanceof BlockType && Gate::forUser($actor)->allows('viewAny', [Entry::class, $type->key()]),
        );
    }

    private function actor(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }
}
