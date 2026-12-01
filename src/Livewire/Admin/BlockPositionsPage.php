<?php

namespace Hata\Livewire\Admin;

use Flux\Flux;
use Hata\Actions\Blocks\ReorderBlockPlacements;
use Hata\Blocks\BlockPositions;
use Hata\Contracts\AdminUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Support\Content\BlockType;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The Positions page (`/admin/blocks/positions`): what is placed where. One card per position of the theme in use (its
 * manifest only, decision 85), the blocks in each in the public order with up and down buttons, then the blocks whose
 * stored position the theme lacks. Open to a user who may list a block type; only blocks of the types the user may list
 * are shown; a group whose records are all in the trash and a type no longer registered are inert (not listed, not
 * renumbered). Two queries whatever the number of blocks: the placements with their groups' types, then the records
 * of the placed groups of registered block types. A class rather than logic in the SFC: PHPStan doesn't analyse SFC
 * files (decision 32).
 *
 * @phpstan-type Row array{group: int, type: string, typeLabel: string, typeActive: bool, title: string, editUrl: string|null, records: Collection<int, Entry>, published: bool, where: string, fallback: bool}
 *
 * @property-read array{positions: list<array{key: string, label: string, rows: list<Row>, reorderable: bool}>, missing: list<array{key: string, rows: list<Row>}>, lists: list<array{label: string, url: string}>} $overview
 */
abstract class BlockPositionsPage extends Component
{
    public function mount(): void
    {
        $this->authorizePage();
    }

    public function moveUp(string $position, int $group): void
    {
        $this->move($position, $group, 'up');
    }

    public function moveDown(string $position, int $group): void
    {
        $this->move($position, $group, 'down');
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
     * The page's data: the theme's positions in the manifest's order with their rows, the stored positions the theme
     * lacks with theirs, and the lists of the active block types the user may open (where unplaced blocks are).
     *
     * @return array{positions: list<array{key: string, label: string, rows: list<Row>, reorderable: bool}>, missing: list<array{key: string, rows: list<Row>}>, lists: list<array{label: string, url: string}>}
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

        $lists = [];

        foreach ($viewable as $key => $type) {
            if ($types->isActive($key)) {
                $lists[] = ['label' => $type->pluralLabel(), 'url' => route('admin.content.index', ['type' => $key])];
            }
        }

        return ['positions' => $positions, 'missing' => $missing, 'lists' => $lists];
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
            'typeLabel' => $type->label(),
            'typeActive' => $active,
            'title' => $first->title,
            // a type that is off has no admin pages
            'editUrl' => $active ? route('admin.content.edit', ['type' => $type->key(), 'entry' => $first->id]) : null,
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
                fn (string $key): string => app(ContentTypes::class)->find($key)?->pluralLabel() ?? $key,
                array_filter($targets, is_string(...)),
            ))]),
            default => __('hata::blocks.positions.where.all'),
        };
    }

    private function move(string $position, int $group, string $direction): void
    {
        $this->authorizePage();

        try {
            app(ReorderBlockPlacements::class)->handle($this->actor(), $position, $group, $direction === 'up' ? 'up' : 'down');
        } catch (ProtectedActionException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());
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

    private function authorizePage(): void
    {
        abort_if($this->viewableTypes() === [], 403);
    }

    private function actor(): AdminUser
    {
        $user = Auth::user();

        abort_unless($user instanceof AdminUser, 403);

        return $user;
    }
}
