<?php

namespace Hata\Actions\Content;

use Hata\Content\ContentType;
use Hata\Enums\EntryStatus;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\RichEditor;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Models\EntryRedirect;
use Hata\Models\MediaUsage;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\EntryInput;
use Hata\Support\Content\EntryPaths;
use Hata\Support\Media\MediaIds;

/**
 * The writes CreateEntry and UpdateEntry share. Runs inside the caller's transaction.
 *
 * @phpstan-import-type EntryData from EntryInput
 */
class EntryWriter
{
    public function __construct(private readonly BodySanitizer $sanitizer, private readonly EntryPaths $paths) {}

    /**
     * Writes validated input to the record (never its type or language): the body sanitized, the date set to now
     * when publishing without one, per-language field values into `fields` and shared ones into `shared`, then
     * the path (a changed path of a saved record moves its descendants and keeps redirects) and the media usages.
     * A shared field missing from the input (EntryInput without shared fields) keeps the group's value (a new
     * translation takes its group's `shared`); shared values that changed are written to every other record of the
     * group (one `UPDATE`, trashed ones too, their usages and search index following) and the group's anchor row is
     * touched (the sitemap's Last-Modified).
     *
     * @param  EntryData  $input
     */
    public function save(Entry $entry, ContentType $type, EntryGroup $group, array $input): void
    {
        $entry->fill([
            'title' => $input['title'],
            'slug' => $input['slug'],
            'parent_id' => $input['parent']?->id,
            'status' => $input['status'],
            'published_at' => $input['published_at'] ?? ($input['status'] === EntryStatus::Published ? now() : null),
        ]);

        // A part the type has switched off is not written: a stored value stays as it is. A new record still gets its
        // creator, whatever the type shows (a term, a type without authors), as before the parts could be switched off.
        if ($type->supports('author') || ! $entry->exists) {
            $entry->author_id = $input['author_id'];
        }

        if ($type->supports('image')) {
            $entry->image_id = $input['image_id'];
        }

        if ($type->supports('excerpt')) {
            $entry->excerpt = $input['excerpt'];
        }

        if ($type->supports('seo')) {
            $entry->seo_title = $input['seo_title'];
            $entry->seo_description = $input['seo_description'];
        }

        if ($type->supports('body')) {
            $entry->body = $this->sanitizer->clean($input['body'], $type->bodyButtons());
        }

        // A caller that sends no template leaves the stored one alone.
        if (array_key_exists('template', $input)) {
            $entry->template = $input['template'];
        }

        $local = [];

        foreach ($type->localFields() as $field) {
            $local[$field->name] = $field->toStorage($input['fields'][$field->name] ?? null);
        }

        $entry->fields = $local === [] ? null : $local;

        $given = [];

        foreach ($type->sharedFields() as $field) {
            if (array_key_exists($field->name, $input['fields'])) {
                $given[$field->name] = $field->toStorage($input['fields'][$field->name]);
            }
        }

        // a saved record holds its group's values; a new one in a group that has records takes theirs
        $base = $entry->exists ? ($entry->shared ?? []) : ($group->wasRecentlyCreated ? [] : $this->groupShared($group));
        $shared = array_replace($base, $given);
        $entry->shared = $shared === [] ? null : $shared;

        $path = $this->paths->pathFor($type, $input['parent'], $input['slug']);

        if ($entry->exists && $entry->path !== $path) {
            $this->paths->move($entry, $path);
        } else {
            if (! $entry->exists) {
                EntryRedirect::query()->where('type', $entry->type)->where('locale', $entry->locale)->where('path', $path)->delete();
            }

            $entry->path = $path;
            $entry->save();
        }

        $sharedWritten = $given !== [] && ($entry->wasRecentlyCreated || $entry->wasChanged('shared'));

        if ($sharedWritten) {
            $this->writeShared($entry, $group, $type);
        }

        $this->syncUsages($entry, $type, $sharedWritten || $entry->wasRecentlyCreated);
        $this->syncTerms($entry, $type, $input['terms'], $input['new_terms']);
    }

    /**
     * Files the record under the given terms and under those named in `$new`, which are found by name in the
     * record's language or made (a tag typed in the form). No query for a type without taxonomies.
     *
     * @param  list<int>  $ids
     * @param  array<string, list<string>>  $new
     */
    private function syncTerms(Entry $entry, ContentType $type, array $ids, array $new): void
    {
        $taxonomies = app(ContentTypes::class)->taxonomiesOf($type->key());

        if ($taxonomies === []) {
            return;
        }

        foreach ($new as $key => $names) {
            foreach ($names as $name) {
                $ids[] = $this->termNamed($taxonomies[$key], $entry->locale, $name)->id;
            }
        }

        // A term in the trash is not in the form, but its link stays: restoring the term brings the record back
        // under it.
        if ($entry->exists && ! $entry->wasRecentlyCreated) {
            $ids = [...$ids, ...$entry->terms()->onlyTrashed()->pluck('entries.id')->all()];
        }

        $changes = $entry->terms()->sync(array_values(array_unique($ids)));

        // Filing changes the record's term pages and the sitemap, so `updated_at` moves even when nothing else did.
        if (! $entry->wasRecentlyCreated && ($changes['attached'] !== [] || $changes['detached'] !== [])) {
            $entry->touch();
        }
    }

    /**
     * The live term of the taxonomy with that name in the language (whatever the case), else a new one: published,
     * in a group of its own, with a free slug.
     */
    private function termNamed(ContentType $taxonomy, string $locale, string $name): Entry
    {
        $wanted = mb_strtolower($name);

        $existing = Entry::query()
            ->ofType($taxonomy->key())
            ->where('locale', $locale)
            ->search($name)
            ->get()
            ->first(fn (Entry $term): bool => mb_strtolower($term->title) === $wanted);

        if ($existing !== null) {
            return $existing;
        }

        $slug = $this->paths->suggest($taxonomy, $locale, null, $name);
        $slug = $slug !== '' ? $slug : $this->paths->suggest($taxonomy, $locale, null, $taxonomy->key());

        $group = EntryGroup::query()->create(['type' => $taxonomy->key()]);

        return Entry::query()->create([
            'entry_group_id' => $group->id,
            'type' => $taxonomy->key(),
            'locale' => $locale,
            'title' => $name,
            'slug' => $slug,
            'path' => $this->paths->pathFor($taxonomy, null, $slug),
            'status' => EntryStatus::Published,
            'published_at' => now(),
        ]);
    }

    /**
     * The shared values of the group's records (the same on each): one query.
     *
     * @return array<string, mixed>
     */
    private function groupShared(EntryGroup $group): array
    {
        $shared = Entry::withTrashed()->where('entry_group_id', $group->id)->orderBy('id')->first(['id', 'shared'])?->shared;

        return is_array($shared) ? $shared : [];
    }

    /**
     * Writes the record's shared values to the other records of its group, trashed ones too, in one `UPDATE` (not an
     * edit of theirs: their `updated_at` stays), touches the group's anchor row, and brings their usages and search
     * index along where a shared field holds media or is searched.
     */
    private function writeShared(Entry $entry, EntryGroup $group, ContentType $type): void
    {
        $siblings = fn () => Entry::withTrashed()->where('entry_group_id', $group->id)->whereKeyNot($entry->id);
        $siblings()->toBase()->update(['shared' => $entry->getAttributes()['shared'] ?? null]);
        $group->touch();

        $media = array_filter($type->sharedFields(), fn (Field $field): bool => $field->holdsMedia()) !== [];
        $searched = array_filter($type->searchableFields(), fn (Field $field): bool => $field->isShared) !== [];

        if (! $media && ! $searched) {
            return;
        }

        foreach ($siblings()->get() as $translation) {
            if ($media) {
                $this->syncSharedUsages($translation, $type);
            }

            if ($searched) {
                $translation->refreshSearchIndex();
            }
        }
    }

    /**
     * Records which files the record uses (`image`, `body`, `fields.<name>`) and, with `$shared`, through its shared
     * fields (`shared.<name>`). A new record with no files costs no query.
     */
    private function syncUsages(Entry $entry, ContentType $type, bool $shared): void
    {
        $sync = function (Entry $usable, string $field, array $ids): void {
            if ($ids !== [] || ! $usable->wasRecentlyCreated) {
                MediaUsage::sync($usable, $field, $ids);
            }
        };

        $sync($entry, 'image', $entry->image_id === null ? [] : [$entry->image_id]);
        $sync($entry, 'body', MediaIds::existing($this->sanitizer->mediaIds($entry->body)));

        foreach ($type->localFields() as $field) {
            if ($field->holdsMedia()) {
                $sync($entry, "fields.{$field->name}", $this->fieldMediaIds($field, $entry->fields[$field->name] ?? null));
            }
        }

        if ($shared) {
            $this->syncSharedUsages($entry, $type);
        }
    }

    /**
     * Records which files the record uses through the type's shared fields (`shared.<name>`): each record of a group
     * holds its own usage of a shared file. A new record with no files costs no query.
     */
    public function syncSharedUsages(Entry $entry, ContentType $type): void
    {
        foreach ($type->sharedFields() as $field) {
            if (! $field->holdsMedia()) {
                continue;
            }

            $ids = $this->fieldMediaIds($field, $entry->shared[$field->name] ?? null);

            if ($ids !== [] || ! $entry->wasRecentlyCreated) {
                MediaUsage::sync($entry, "shared.{$field->name}", $ids);
            }
        }
    }

    /**
     * The files a field's stored value uses. A file field's ids were validated (MediaSelection); a rich text field's
     * images, like the body's, may name a file deleted meanwhile, so only existing ones count.
     *
     * @return list<int>
     */
    private function fieldMediaIds(Field $field, mixed $stored): array
    {
        $ids = $field->mediaIds($stored);

        return $field instanceof RichEditor ? MediaIds::existing($ids) : $ids;
    }
}
