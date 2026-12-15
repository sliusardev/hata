<?php

namespace Hata\Blocks;

use Hata\Models\Entry;
use Hata\Resources\Resource;
use Illuminate\Support\Facades\DB;

/**
 * What public page this request draws, for the placement rules of the blocks (`Blocks`): a record (a content record,
 * or a resource's, which also names the record for a menu's `current`), the home page, a list at a base (a content
 * type's or a resource's), a term, an error page, or nothing set (any other public view). Set by the code that draws
 * the page (`ResourcePage`, `HomeController`, `ThemeErrorPages`) before the view renders. Bound `scoped`, so resolve
 * it per call (`app()`), never hold it in a controller.
 */
final class BlockContext
{
    public const string NONE = 'none';

    public const string RECORD = 'record';

    public const string HOME = 'home';

    public const string LIST = 'list';

    public const string TERM = 'term';

    public const string ERROR = 'error';

    private string $kind = self::NONE;

    private ?Entry $record = null;

    private ?string $type = null;

    /**
     * The resource's record shown, as `MenuLink::recordKey()`; null on any other page.
     */
    private ?string $resourceRecord = null;

    /**
     * @var list<int>|null
     */
    private ?array $ancestorGroups = null;

    /**
     * Bumped by every change of the page set, so what was built for another page (`Blocks`) can tell.
     */
    private int $version = 0;

    /**
     * A record's page (a preview included: it matches as the record it previews).
     */
    public function forRecord(Entry $entry): void
    {
        $this->set(self::RECORD, $entry, $entry->type);
    }

    /**
     * The home page, whichever view draws it; `$record` is the home record (`HomeType`) of the visitor's language
     * when there is one, public or not, so a rule naming its group or type matches here too.
     */
    public function forHome(?Entry $record): void
    {
        $this->set(self::HOME, $record, $record?->type);
    }

    /**
     * The list at a base: a content type's or a resource's (its key is the type a placement rule names).
     */
    public function forList(Resource $resource): void
    {
        $this->set(self::LIST, null, $resource->key());
    }

    /**
     * A term's page.
     */
    public function forTerm(Entry $term): void
    {
        $this->set(self::TERM, $term, $term->type);
    }

    /**
     * A resource's record page (`ResourcePage`): a record page whose type is the resource's key (no content record,
     * so a rule naming content's pages never matches it), and a menu's link to the record is `current` there.
     */
    public function forResourceRecord(string $resource, int|string $key): void
    {
        $this->set(self::RECORD, null, $resource);
        $this->resourceRecord = MenuLink::recordKey($resource, $key);
    }

    /**
     * Whether the page shown is that resource's record.
     */
    public function isResourceRecord(string $resource, int|string $key): bool
    {
        return $this->resourceRecord === MenuLink::recordKey($resource, $key);
    }

    /**
     * An error page (404, 500, …): only the blocks for every page show.
     */
    public function forError(): void
    {
        $this->set(self::ERROR, null, null);
    }

    /**
     * One of the constants: what page this is.
     */
    public function kind(): string
    {
        return $this->kind;
    }

    /**
     * The record shown: the record, the term, or the home record; null on a list, an error page, a home with no home
     * record in the language, and with no context.
     */
    public function record(): ?Entry
    {
        return $this->record;
    }

    /**
     * The key of the type shown: the record's, the term's (its taxonomy) or the list's; null otherwise.
     */
    public function typeKey(): ?string
    {
        return $this->type;
    }

    /**
     * A number that changes whenever the page is set again (an error page drawn after a failed render, say).
     */
    public function version(): int
    {
        return $this->version;
    }

    public function isHome(): bool
    {
        return $this->kind === self::HOME;
    }

    /**
     * The groups of the records above the record shown (its parent, the parent's parent, …), for a rule that includes
     * the pages under a target. Read from the record's path: one query, only for a record that has a parent, and
     * remembered for the request.
     *
     * @return list<int>
     */
    public function ancestorGroups(): array
    {
        if ($this->ancestorGroups !== null) {
            return $this->ancestorGroups;
        }

        $record = $this->record;

        if ($record === null || ! str_contains($record->path, '/')) {
            return $this->ancestorGroups = [];
        }

        $paths = [];
        $segments = explode('/', $record->path);
        array_pop($segments);

        foreach ($segments as $segment) {
            $paths[] = $paths === [] ? $segment : end($paths).'/'.$segment;
        }

        return $this->ancestorGroups = array_values(array_map(intval(...), DB::table('entries')
            ->where('type', $record->type)
            ->where('locale', $record->locale)
            ->whereIn('path', $paths)
            ->whereNull('deleted_at')
            ->pluck('entry_group_id')
            ->all()));
    }

    private function set(string $kind, ?Entry $record, ?string $type): void
    {
        $this->kind = $kind;
        $this->record = $record;
        $this->type = $type;
        $this->resourceRecord = null;
        $this->ancestorGroups = null;
        $this->version++;
    }
}
