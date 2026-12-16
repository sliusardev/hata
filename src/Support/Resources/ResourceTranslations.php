<?php

namespace Hata\Support\Resources;

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Panels\CurrentPanel;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Support\Admin\Translations\TranslationSlot;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use ReflectionMethod;

/**
 * The groups of translations of a translatable resource's records, for the list's chips, the form's header chips and
 * its language card: what the resource's `getEloquentQuery()` shows of a group is linked, what it hides still takes
 * its language (shown without a link or a title), and a trashed translation is struck through, linked to its
 * read-only form.
 */
final class ResourceTranslations
{
    /**
     * The relation `load()` sets on each record: its `TranslationGroup`.
     */
    public const string RELATION = 'hataTranslationGroup';

    /**
     * Whether a resource shows translations here: a `Translatable` model on a site with more than one content
     * language. No query.
     */
    public static function shown(Resource $resource): bool
    {
        return $resource->isTranslatable() && count(app(ContentLocales::class)->all()) > 1;
    }

    /**
     * Reads the groups of the records, every row of them (trashed ones and those the resource's scope hides too):
     * the key, the group, the language, the title column, and the state and trash columns where the model has them.
     * One query for every record together; one more, for the rows `recordQuery()` shows, when the resource
     * overrides it or the model has a global scope of its own (`scoped()`). A group that names the attributes its
     * `memberFor()` reads (`memberColumns()`) has its rows told apart in memory instead: a row no member owns is
     * hidden, and with `$user` a row of a member the user may not view (`allowedMembers('view')`, remembered for the
     * request) too; a group without `memberColumns()` asks its query over those members (`membersQuery()`). Sets the
     * `RELATION` relation on each record.
     *
     * @param  iterable<Model>  $records
     */
    public static function load(Resource $resource, iterable $records, ?HataUser $user = null): void
    {
        $model = $resource->newModel();
        $column = TranslationGroup::column($model);
        $records = collect($records);
        $groups = $records->map(fn (Model $record): mixed => $record->getAttribute($column))->filter()->unique()->values();
        $rows = collect();
        $hidden = [];

        if ($groups->isNotEmpty()) {
            $columns = array_values(array_filter([
                $model->getKeyName(),
                $column,
                'locale',
                // a group's rows are titled by their members (`slots()` is given the record's member)
                ...($resource instanceof ResourceGroup ? [...array_map(fn (Resource $member): ?string => $member->recordTitleAttribute(), $resource->members()), ...$resource->memberColumns()] : [$resource->recordTitleAttribute()]),
                ...($resource->publishes() ? ['status', 'published_at'] : []),
                ...($resource->trashes() && method_exists($model, 'getDeletedAtColumn') ? [$model->getDeletedAtColumn()] : []),
            ]));

            $rows = $model->newQueryWithoutScopes()
                ->whereIn($model->qualifyColumn($column), $groups->all())
                ->orderBy($model->getQualifiedKeyName())
                ->get(array_map($model->qualifyColumn(...), array_unique($columns)));

            // the members the user may view, by class (null: every member)
            $viewable = $resource instanceof ResourceGroup && $user !== null
                ? array_map(fn (Resource $member): string => $member::class, $resource->allowedMembers('view', $user))
                : null;

            if ($resource instanceof ResourceGroup && $resource->memberColumns() !== []) {
                foreach ($rows as $row) {
                    $member = $resource->memberFor($row);

                    if ($member === null || ($viewable !== null && ! in_array($member::class, $viewable, true))) {
                        $hidden[(string) $row->getKey()] = true;
                    }
                }
            }

            if (self::scoped($resource, $model) && $rows->isNotEmpty()) {
                $query = ($resource instanceof ResourceGroup && $user !== null ? $resource->membersQuery($resource->allowedMembers('view', $user)) : $resource->recordQuery())
                    ->withoutGlobalScope(SoftDeletingScope::class);
                $visible = array_flip(array_map(strval(...), $query->whereKey($rows->modelKeys())->pluck($model->getQualifiedKeyName())->all()));

                foreach ($rows as $row) {
                    if (! isset($visible[(string) $row->getKey()])) {
                        $hidden[(string) $row->getKey()] = true;
                    }
                }
            }
        }

        $byGroup = $rows->groupBy(fn (Model $row): string => (string) $row->getAttribute($column));

        foreach ($records as $record) {
            $record->setRelation(self::RELATION, new TranslationGroup(
                array_values(($byGroup->get((string) $record->getAttribute($column)) ?? collect())->all()),
                $hidden,
            ));
        }
    }

    /**
     * A slot per language of the site for the record's group (`load()` first; no query here). `$current` is the
     * language shown as `this` (the record's own, or a new translation's); `$from` the record a missing language is
     * created from (null: no create links); `$canLink` offers "Choose" and "Unlink". A missing language that is
     * switched off offers neither "Create" nor "Choose": new records are added in the switched-on languages only.
     *
     * @return list<TranslationSlot>
     */
    public static function slots(Resource $resource, Model $record, HataUser $user, ?string $current, ?Model $from, bool $canLink = false): array
    {
        $group = $record->getRelation(self::RELATION);
        $group = $group instanceof TranslationGroup ? $group : new TranslationGroup([], []);
        $canLink = $canLink && $resource->allowsTranslationRegrouping();
        $locales = app(ContentLocales::class);
        $key = $resource->key();
        $editable = $resource->hasPage('edit');
        $canCreate = $from !== null && $resource->allows('create', $user) && $resource->hasPage('create');
        $titleAttribute = $resource->recordTitleAttribute();
        $slots = [];

        foreach ($locales->all() as $language) {
            $code = $language->code;
            $active = $locales->isActive($code);
            $row = $group->in($code);

            if ($code === $current) {
                $slots[] = new TranslationSlot($language, 'this', $active, $row !== null && $titleAttribute !== null ? self::title($row, $titleAttribute) : null, key: $row?->getKey());

                continue;
            }

            if ($row === null) {
                $create = $canCreate && $active;
                $slots[] = new TranslationSlot(
                    $language,
                    'missing',
                    $active,
                    createUrl: $create ? $resource->getUrl('create', ['from' => $from->getKey(), 'locale' => $code]) : null,
                    copyUrl: $create ? $resource->getUrl('create', ['from' => $from->getKey(), 'locale' => $code, 'copy' => 1]) : null,
                    canChoose: $canLink && $active,
                );

                continue;
            }

            $hidden = $group->hides($row);
            $title = $hidden || $titleAttribute === null ? null : self::title($row, $titleAttribute);

            if (method_exists($row, 'trashed') && $row->trashed()) {
                // Its form opens read-only, with Restore (a hidden one has no link).
                $slots[] = new TranslationSlot($language, 'trashed', $active, $title, $editable && ! $hidden ? $resource->getUrl('edit', ['record' => $row->getKey()]) : null, key: $row->getKey());

                continue;
            }

            $slots[] = new TranslationSlot(
                $language,
                $resource->publishes() && method_exists($row, 'state') ? strtolower($row->state()->name) : 'published',
                $active,
                $title ?? ($hidden ? null : '#'.$row->getKey()),
                $editable && ! $hidden ? $resource->getUrl('edit', ['record' => $row->getKey()]) : null,
                canUnlink: $canLink && ! $hidden && $resource->allows('edit', $user, $row),
                key: $hidden ? null : $row->getKey(),
            );
        }

        return $slots;
    }

    private static function title(Model $row, string $attribute): string
    {
        $value = $row->getAttribute($attribute);

        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : '#'.$row->getKey();
    }

    /**
     * Whether some rows of a group may be hidden from the resource's list: it narrows its records with a
     * `getEloquentQuery()` of its own, the current panel narrows it (`Panel::scopeRecordQuery()`), or the model has a
     * global scope other than `SoftDeletingScope` (a tenant scope), which the group's unscoped read ignores.
     */
    private static function scoped(Resource $resource, Model $model): bool
    {
        if (app(CurrentPanel::class)->get()?->scopesRecordQuery() === true) {
            return true;
        }

        // a content type's query only names its type, which every record of its groups has; a group's names its
        // members, which `load()` tells apart in memory when the group says what `memberFor()` reads
        $declaring = new ReflectionMethod($resource, 'getEloquentQuery')->getDeclaringClass()->getName();
        $known = $declaring === ResourceGroup::class ? $resource instanceof ResourceGroup && $resource->memberColumns() !== [] : in_array($declaring, [Resource::class, ContentType::class], true);

        if (! $known) {
            return true;
        }

        return array_diff_key($model->getGlobalScopes(), [SoftDeletingScope::class => true]) !== [];
    }
}
