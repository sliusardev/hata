<?php

namespace Hata\Actions\Blocks;

use Hata\Contracts\AdminUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\BlockPlacement;
use Hata\Models\EntryGroup;
use Hata\Support\Content\BlockType;
use Hata\Support\Content\ContentType;
use Hata\Support\Content\ContentTypes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidationValidator;

class SaveBlockPlacement
{
    /**
     * The most targets one placement holds: they are checked in one query.
     */
    public const int MAX_TARGETS = 500;

    public function __construct(private readonly ContentTypes $types) {}

    /**
     * Stores where a block group is drawn, creating its placement or replacing every value of it. `position` null
     * (or empty) leaves the block unplaced; `targets` is ignored for `all`, and is required otherwise: for `only` and
     * `except` a list of `'home'` and `['group' => <id>, 'children' => <bool>]` naming groups of registered routable
     * types, for `types` a list of registered routable type keys (a type switched off keeps its place in a rule). Targets are stored normalized and without repeats.
     *
     * @param  array<string, mixed>  $data  `position`, `order`, `visibility`, `targets`, `fallback`.
     *
     * @throws ProtectedActionException when the group is not of a block type
     * @throws ValidationException
     */
    public function handle(AdminUser $actor, EntryGroup $group, array $data): BlockPlacement
    {
        Gate::forUser($actor)->authorize("{$group->type}.edit");

        if (! $this->types->find($group->type) instanceof BlockType) {
            throw ProtectedActionException::because('hata::blocks.placement.not_a_block');
        }

        $this->validate($data);

        $visibility = (string) $data['visibility'];
        $position = $data['position'] ?? null;

        $values = [
            'position' => $position === '' ? null : $position,
            'order' => (int) ($data['order'] ?? 0),
            'visibility' => $visibility,
            'targets' => $this->targets($visibility, $data['targets'] ?? null),
            'fallback' => (bool) ($data['fallback'] ?? false),
        ];

        return DB::transaction(function () use ($group, $values): BlockPlacement {
            // The group's row is the lock: two first saves would otherwise both insert.
            EntryGroup::query()->whereKey($group->id)->lockForUpdate()->firstOrFail();

            $placement = BlockPlacement::query()->updateOrCreate(['entry_group_id' => $group->id], $values);
            $group->setRelation('placement', $placement);

            return $placement;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function validate(array $data): void
    {
        $validator = Validator::make(
            $data,
            [
                'position' => ['nullable', 'string', 'max:'.BlockPlacement::POSITION_MAX, 'regex:'.BlockPlacement::POSITION_PATTERN],
                'order' => ['nullable', 'integer', 'min:0', 'max:1000000'],
                'visibility' => ['required', 'string', Rule::in(BlockPlacement::VISIBILITIES)],
                'targets' => [
                    Rule::requiredIf(fn (): bool => in_array($data['visibility'] ?? null, ['only', 'except', 'types'], true)),
                    'nullable',
                    'array',
                    'list',
                    'max:'.self::MAX_TARGETS,
                ],
                'fallback' => ['nullable', 'boolean'],
            ],
            ['position.regex' => __('hata::blocks.placement.position_invalid')],
            [
                'position' => __('hata::blocks.placement.position'),
                'order' => __('hata::blocks.placement.order'),
                'visibility' => __('hata::blocks.placement.visibility'),
                'targets' => __('hata::blocks.placement.targets'),
                'fallback' => __('hata::blocks.placement.fallback'),
            ],
        );

        $validator->after(function (ValidationValidator $validator) use ($data): void {
            if ($validator->errors()->hasAny(['visibility', 'targets'])) {
                return;
            }

            $targets = $data['targets'] ?? [];

            match ($data['visibility']) {
                'only', 'except' => $this->checkPages($validator, $targets),
                'types' => $this->checkTypes($validator, $targets),
                default => null,
            };
        });

        $validator->validate();
    }

    /**
     * Each target is the home page or a group of a registered routable type, the groups checked in one query.
     *
     * @param  list<mixed>  $targets
     */
    private function checkPages(ValidationValidator $validator, array $targets): void
    {
        $groups = [];

        foreach ($targets as $index => $target) {
            if ($target === BlockPlacement::HOME) {
                continue;
            }

            if (! is_array($target) || array_diff(array_keys($target), ['group', 'children']) !== []) {
                $validator->errors()->add("targets.{$index}", __('hata::blocks.placement.target_invalid'));

                continue;
            }

            if (array_key_exists('children', $target) && ! is_bool($target['children'])) {
                $validator->errors()->add("targets.{$index}.children", __('hata::blocks.placement.target_invalid'));
            }

            $id = $target['group'] ?? null;

            if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
                $validator->errors()->add("targets.{$index}.group", __('hata::blocks.placement.target_missing'));

                continue;
            }

            $groups[$index] = (int) $id;
        }

        if ($groups === []) {
            return;
        }

        $found = EntryGroup::query()
            ->whereKey(array_values(array_unique($groups)))
            ->whereIn('type', $this->routableKeys())
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        foreach ($groups as $index => $id) {
            if (! in_array($id, $found, true)) {
                $validator->errors()->add("targets.{$index}.group", __('hata::blocks.placement.target_missing'));
            }
        }
    }

    /**
     * @param  list<mixed>  $targets
     */
    private function checkTypes(ValidationValidator $validator, array $targets): void
    {
        $keys = $this->routableKeys();

        foreach ($targets as $index => $target) {
            if (! is_string($target) || ! in_array($target, $keys, true)) {
                $validator->errors()->add("targets.{$index}", __('hata::blocks.placement.type_invalid'));
            }
        }
    }

    /**
     * The validated targets in their stored shape, repeats dropped (the last one of a group wins).
     *
     * @return list<string|array{group: int, children: bool}>|null
     */
    private function targets(string $visibility, mixed $targets): ?array
    {
        if ($visibility === 'all' || ! is_array($targets)) {
            return null;
        }

        if ($visibility === 'types') {
            return array_values(array_unique(array_map(strval(...), $targets)));
        }

        $stored = [];

        foreach ($targets as $target) {
            if ($target === BlockPlacement::HOME) {
                $stored[BlockPlacement::HOME] = BlockPlacement::HOME;
            } else {
                $group = (int) $target['group'];
                $stored['group:'.$group] = ['group' => $group, 'children' => (bool) ($target['children'] ?? false)];
            }
        }

        return array_values($stored);
    }

    /**
     * @return list<string>
     */
    private function routableKeys(): array
    {
        return array_map(fn (ContentType $type): string => $type->key(), $this->types->registeredRoutable());
    }
}
