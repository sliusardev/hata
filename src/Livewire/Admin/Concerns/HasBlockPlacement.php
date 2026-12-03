<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Actions\Blocks\SaveBlockPlacement;
use Hata\Exceptions\FormCardFailed;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Support\Content\BlockType;
use Hata\Support\Content\ContentType;
use Hata\Support\Content\ContentTypes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * The Placement card of a block's form: where the block's group is drawn (`block_placements`, one row per group, so
 * the same for every language). The card's values are `placement` (position, order, visibility, the chosen content
 * types, fallback) and the locked list `placementTargets` (the pages of `only`/`except`: `'home'` and
 * `['group' => <id>, 'children' => <bool>]`), changed only by the actions below, which take an index or a group id
 * from the browser, never a property path. Read-only forms, and a creator without the type's `edit`, change nothing.
 * The placement is saved with the record, inside its transaction (`savePlacement()`), through `SaveBlockPlacement`.
 */
trait HasBlockPlacement
{
    /**
     * `position` (string, '' for not placed), `order`, `visibility`, `types` (content type keys) and `fallback`, bound
     * to the card's inputs: the browser may send anything, so `savePlacement()` checks each value's kind.
     *
     * @var array<string, mixed>
     */
    public array $placement = ['position' => '', 'order' => 0, 'visibility' => 'all', 'types' => [], 'fallback' => false];

    /**
     * @var list<string|array{group: int, children: bool}>
     */
    #[Locked]
    public array $placementTargets = [];

    /**
     * The card's values as they were read from the stored placement (or last saved by this form), as a signature; ''
     * while the group has none. An untouched card is not written again on Save, so a reorder on the Positions page or
     * a change made in another translation's form is never undone by saving this record's text.
     */
    #[Locked]
    public string $placementLoaded = '';

    /**
     * Whether the form is a block type's, which has the Placement card.
     */
    public function hasPlacement(): bool
    {
        return $this->contentType instanceof BlockType;
    }

    /**
     * Whether the actor may change the placement here: a block's form that may be changed, by an actor with the
     * type's `edit` (what `SaveBlockPlacement` checks).
     */
    public function placementEditable(): bool
    {
        return $this->hasPlacement() && ! $this->readOnly() && $this->abilities['edit'];
    }

    /**
     * Fills the card from the group's placement (a saved block's, or a new translation's source's); a block that was
     * never placed keeps the defaults. One query, only on a block's form.
     */
    protected function mountPlacement(?EntryGroup $group): void
    {
        $placement = $this->hasPlacement() ? $group?->placement : null;

        if ($placement === null) {
            return;
        }

        $targets = $placement->targets ?? [];

        $this->placement = [
            'position' => $placement->position ?? '',
            'order' => $placement->order,
            'visibility' => $placement->visibility,
            'types' => $placement->visibility === 'types' ? array_values(array_filter($targets, is_string(...))) : [],
            'fallback' => $placement->fallback,
        ];

        $this->placementTargets = in_array($placement->visibility, ['only', 'except'], true) ? $targets : [];
        $this->placementLoaded = $this->placementSignature();
    }

    private function placementSignature(): string
    {
        return hash('xxh128', (string) json_encode([$this->placement, $this->placementTargets]));
    }

    /**
     * Adds a record's group (from the record picker) to the pages, once.
     */
    public function addPlacementTarget(int $group): void
    {
        if (! $this->placementEditable() || $group < 1 || count($this->placementTargets) >= SaveBlockPlacement::MAX_TARGETS) {
            return;
        }

        foreach ($this->placementTargets as $target) {
            if (is_array($target) && $target['group'] === $group) {
                return;
            }
        }

        $this->placementTargets[] = ['group' => $group, 'children' => false];
    }

    /**
     * Adds the home page to the pages, once.
     */
    public function addPlacementHome(): void
    {
        if (! $this->placementEditable() || in_array(BlockPlacement::HOME, $this->placementTargets, true)) {
            return;
        }

        $this->placementTargets[] = BlockPlacement::HOME;
    }

    public function removePlacementTarget(int $index): void
    {
        if (! $this->placementEditable() || ! array_key_exists($index, $this->placementTargets)) {
            return;
        }

        $targets = $this->placementTargets;
        unset($targets[$index]);

        $this->placementTargets = array_values($targets);
    }

    /**
     * Switches "with pages under it" of a record target.
     */
    public function togglePlacementChildren(int $index): void
    {
        $target = $this->placementTargets[$index] ?? null;

        if (! $this->placementEditable() || ! is_array($target)) {
            return;
        }

        $this->placementTargets[$index] = ['group' => $target['group'], 'children' => ! $target['children']];
    }

    /**
     * The groups the pages name, for the titles (`linkTitles`).
     *
     * @return list<int>
     */
    protected function placementGroupIds(): array
    {
        if (! $this->hasPlacement()) {
            return [];
        }

        return array_values(array_map(
            fn (array $target): int => $target['group'],
            array_filter($this->placementTargets, is_array(...)),
        ));
    }

    /**
     * Saves the card into the saved record's group. Called inside the record's transaction, after the record is
     * written; a refusal is a `FormCardFailed` carrying the messages under the card's inputs (`placement.*`), so the
     * record is rolled back with it. Pages whose group is gone, or of a type no longer registered with addresses, are
     * dropped (one query); a type that is switched off keeps its pages and its place in the rule.
     *
     * @throws FormCardFailed
     */
    protected function savePlacement(Entry $saved): void
    {
        if (! $this->placementEditable()) {
            return;
        }

        // The values are the browser's to set: whatever is not of the expected kind goes to the action as it is
        // refused there, or is left out (a list of types that is not one).
        $visibility = is_string($this->placement['visibility'] ?? null) ? $this->placement['visibility'] : '';
        $position = $this->placement['position'] ?? null;
        $order = $this->placement['order'] ?? 0;
        $routable = array_map(fn (ContentType $type): string => $type->key(), app(ContentTypes::class)->registeredRoutable());
        $targets = null;

        if (in_array($visibility, ['only', 'except'], true)) {
            $groupIds = $this->placementGroupIds();
            $existing = $groupIds === [] ? [] : EntryGroup::query()->whereKey($groupIds)->whereIn('type', $routable)->pluck('id')->map(intval(...))->all();
            $kept = array_values(array_filter(
                $this->placementTargets,
                fn (string|array $target): bool => ! is_array($target) || in_array($target['group'], $existing, true),
            ));

            // The card shows what is sent, so the action's row numbers are the card's.
            $this->placementTargets = $kept;
            $targets = $kept;
        } elseif ($visibility === 'types') {
            $types = is_array($this->placement['types'] ?? null) ? $this->placement['types'] : [];
            $targets = array_values(array_intersect(array_filter($types, is_string(...)), $routable));
        }

        // the card as it was loaded, with no page gone since: the stored placement stays as it is now, whoever
        // changed it meanwhile
        if ($this->placementLoaded !== '' && $this->placementLoaded === $this->placementSignature()) {
            return;
        }

        try {
            app(SaveBlockPlacement::class)->handle(Auth::user(), $saved->group, [
                'position' => $position === '' ? null : $position,
                'order' => $order === '' ? 0 : $order,
                'visibility' => $visibility,
                'targets' => $targets,
                'fallback' => (bool) ($this->placement['fallback'] ?? false),
            ]);
        } catch (ValidationException $exception) {
            throw new FormCardFailed(null, ValidationException::withMessages($this->placementErrors($exception->errors(), $visibility)));
        }

        $this->placementLoaded = $this->placementSignature();
    }

    /**
     * The action's messages keyed by the card's inputs: `targets` and its rows go under the pages (`placement.targets`,
     * `placement.targets.<row>`) or the content types (`placement.types`), the rest under `placement.<key>`.
     *
     * @param  array<string, array<int, string>>  $errors
     * @return array<string, array<int, string>>
     */
    private function placementErrors(array $errors, string $visibility): array
    {
        $mapped = [];

        foreach ($errors as $key => $messages) {
            if (preg_match('/^targets\.(\d+)/', $key, $row) === 1) {
                $key = $visibility === 'types' ? 'types' : 'targets.'.$row[1];
            } elseif ($key === 'targets' && $visibility === 'types') {
                $key = 'types';
            }

            $mapped['placement.'.$key] = [...($mapped['placement.'.$key] ?? []), ...$messages];
        }

        return $mapped;
    }
}
