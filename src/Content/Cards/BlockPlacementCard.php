<?php

namespace Hata\Content\Cards;

use Hata\Actions\Blocks\SaveBlockPlacement;
use Hata\Content\ContentType;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\Forms\FormExtension;
use Hata\Support\Content\ContentTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The Placement card of a block's form (`content.@blocks`, in the side column): where the block's group is drawn
 * (`block_placements`, one row per group, so the same for every language). Its values are `position` ('' for not
 * placed), `order`, `visibility`, `types` (content type keys), `fallback`, `targets` (the pages of `only`/`except`:
 * `'home'` and `['group' => <id>, 'children' => <bool>]`, changed in the browser) and `loaded`, the signature of the
 * values as read from the stored placement: an untouched card is not written again on Save, so a reorder on the
 * Positions page or a change made in another translation's form is never undone by saving this record's text. Saved
 * through `SaveBlockPlacement` inside the record's transaction, by an actor with the type's `edit` (a creator's card is
 * shown and not saved).
 */
final class BlockPlacementCard extends FormExtension
{
    public const string KEY = 'placement';

    public static function card(): FormCard
    {
        return new FormCard(self::KEY, self::class, order: 10, area: 'side-top', holdsLinks: true, heading: 'hata::blocks.placement.card', icon: 'rectangle-group', description: 'hata::blocks.placement.shared_hint');
    }

    /**
     * The group's placement (a saved block's, or a new translation's source's: one query); defaults for a block never
     * placed.
     */
    public function fill(?Model $record, FormContext $context): array
    {
        $group = ($record ?? $context->source)?->getAttribute('entry_group_id');
        $placement = $group !== null ? BlockPlacement::query()->where('entry_group_id', $group)->first() : null;

        if ($placement === null) {
            $values = ['position' => '', 'order' => 0, 'visibility' => 'all', 'types' => [], 'fallback' => false, 'targets' => []];

            return [...$values, 'loaded' => $record === null ? self::signature($values) : ''];
        }

        $targets = $placement->targets ?? [];
        $values = [
            'position' => $placement->position ?? '',
            'order' => $placement->order,
            'visibility' => $placement->visibility,
            'types' => $placement->visibility === 'types' ? array_values(array_filter($targets, is_string(...))) : [],
            'fallback' => (bool) $placement->fallback,
            'targets' => in_array($placement->visibility, ['only', 'except'], true) ? $targets : [],
        ];

        return [...$values, 'loaded' => self::signature($values)];
    }

    public function rules(FormContext $context): array
    {
        return [
            'position' => ['nullable', 'string', 'max:64'],
            'order' => ['nullable'],
            'visibility' => ['nullable', 'string'],
            'types' => ['nullable', 'array'],
            'fallback' => ['nullable', 'boolean'],
            'targets' => ['nullable', 'array', 'max:'.SaveBlockPlacement::MAX_TARGETS],
            'loaded' => ['nullable', 'string'],
        ];
    }

    public function view(): string
    {
        return 'hata::partials.admin.content.placement-card';
    }

    /**
     * Whether the actor may change the placement: the type's `edit` (what `SaveBlockPlacement` checks).
     */
    public static function editable(FormContext $context): bool
    {
        return $context->actor !== null && $context->resource !== null && $context->resource->allows('edit', $context->actor);
    }

    /**
     * Pages whose group is gone, or of a type no longer registered with addresses, are dropped (one query); a type
     * that is switched off keeps its pages and its place in the rule.
     *
     * @throws ValidationException keyed by the card's fields
     */
    public function save(Model $record, array $values, FormContext $context): void
    {
        if (! $record instanceof Entry || ! self::editable($context) || $context->actor === null) {
            return;
        }

        $visibility = is_string($values['visibility']) ? $values['visibility'] : '';
        $routable = array_map(fn (ContentType $type): string => $type->key(), app(ContentTypes::class)->registeredRoutable());
        $targets = null;
        $current = [...$values, 'targets' => self::targets($values['targets'])];

        if (in_array($visibility, ['only', 'except'], true)) {
            $groupIds = self::groups($current['targets']);
            $existing = $groupIds === [] ? [] : EntryGroup::query()->whereKey($groupIds)->whereIn('type', $routable)->pluck('id')->map(intval(...))->all();
            $targets = array_values(array_filter($current['targets'], fn (string|array $target): bool => ! is_array($target) || in_array($target['group'], $existing, true)));
        } elseif ($visibility === 'types') {
            $targets = array_values(array_intersect(array_filter(is_array($values['types']) ? $values['types'] : [], is_string(...)), $routable));
        }

        // the card as it was loaded: the stored placement stays as it is now, whoever changed it meanwhile
        $loaded = is_string($values['loaded']) ? $values['loaded'] : '';

        if ($loaded !== '' && $loaded === self::signature(array_diff_key($current, ['loaded' => true]))) {
            return;
        }

        $group = EntryGroup::query()->findOrFail($record->entry_group_id);

        try {
            app(SaveBlockPlacement::class)->handle($context->actor, $group, [
                'position' => $values['position'] === '' ? null : $values['position'],
                'order' => $values['order'] === '' || $values['order'] === null ? 0 : $values['order'],
                'visibility' => $visibility,
                'targets' => $targets,
                'fallback' => (bool) $values['fallback'],
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(self::errors($exception->errors(), $visibility));
        }
    }

    /**
     * The groups the pages name.
     *
     * @param  list<string|array{group: int, children: bool}>  $targets
     * @return list<int>
     */
    public static function groups(array $targets): array
    {
        return array_values(array_map(fn (array $target): int => $target['group'], array_filter($targets, is_array(...))));
    }

    /**
     * The pages as the browser sent them, each of the kind the card keeps (`'home'`, or a group with `children`).
     *
     * @return list<string|array{group: int, children: bool}>
     */
    public static function targets(mixed $targets): array
    {
        $kept = [];

        foreach (is_array($targets) ? $targets : [] as $target) {
            if ($target === BlockPlacement::HOME) {
                $kept[] = BlockPlacement::HOME;
            } elseif (is_array($target) && is_numeric($target['group'] ?? null)) {
                $kept[] = ['group' => (int) $target['group'], 'children' => (bool) ($target['children'] ?? false)];
            }
        }

        return $kept;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function signature(array $values): string
    {
        $values = [
            'position' => (string) ($values['position'] ?? ''),
            'order' => (int) ($values['order'] ?? 0),
            'visibility' => (string) ($values['visibility'] ?? ''),
            'types' => array_values((array) ($values['types'] ?? [])),
            'fallback' => (bool) ($values['fallback'] ?? false),
            'targets' => self::targets($values['targets'] ?? []),
        ];

        return hash('xxh128', (string) json_encode($values));
    }

    /**
     * The action's messages keyed by the card's inputs: `targets` and its rows go under the pages (`targets`,
     * `targets.<row>`) or the content types (`types`), the rest under their own key.
     *
     * @param  array<string, array<int, string>>  $errors
     * @return array<string, array<int, string>>
     */
    private static function errors(array $errors, string $visibility): array
    {
        $mapped = [];

        foreach ($errors as $key => $messages) {
            if (preg_match('/^targets\.(\d+)/', $key, $row) === 1) {
                $key = $visibility === 'types' ? 'types' : 'targets.'.$row[1];
            } elseif ($key === 'targets' && $visibility === 'types') {
                $key = 'types';
            }

            $mapped[$key] = [...($mapped[$key] ?? []), ...$messages];
        }

        return $mapped;
    }
}
