<?php

namespace Hata\Blocks;

use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\PublicResourceRecords;
use Hata\Support\Resources\TranslationGroup;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns stored links (`MenuLink`: a menu's items, a slide's link) into what a public page prints, in the visitor's
 * language: `load()` reads every content record the links lead to in ONE query, and the records of each resource in
 * one query (a translatable resource: one more, for the translations in the language), then `link()` and `items()`
 * answer without queries. A link leads nowhere, and is left out (an item with its children), when its record has no
 * public translation in the language (for everyone, editors included), its type is off or not routable, its list
 * does not exist in the language, its URL is not one a link may hold, or its resource has no public pages or no
 * address for the record in the language. Labels and addresses are returned as plain strings, for the views to
 * escape.
 */
final class MenuResolver
{
    /**
     * The public record of each group loaded, in the language.
     *
     * @var array<int, Entry>
     */
    private array $targets = [];

    /**
     * The groups already asked for.
     *
     * @var array<int, true>
     */
    private array $loaded = [];

    /**
     * The address and title of each resource record loaded (`MenuLink::recordKey()`), null for one that leads nowhere
     * in the language.
     *
     * @var array<string, array{url: string, title: string, resource: string, key: int|string}|null>
     */
    private array $records = [];

    /**
     * The chosen home page's group, when the home page is a chosen record.
     */
    private ?int $homeGroup = null;

    public function __construct(
        private readonly string $locale,
        private readonly BlockContext $context,
        private readonly ContentTypes $types,
        private readonly ContentLocales $locales,
    ) {
        if ($context->isHome() && $context->record() !== null) {
            $this->homeGroup = $context->record()->entry_group_id;
        }
    }

    /**
     * Reads what the links lead to and was not asked for before: the content records (`loadGroups()`) and the
     * resources' records (`loadRecords()`).
     *
     * @param  list<MenuLink>  $links
     */
    public function load(array $links): void
    {
        $this->loadGroups(MenuLink::groups($links));

        foreach (MenuLink::records($links) as $resource => $keys) {
            $this->loadRecords($resource, $keys);
        }
    }

    /**
     * Reads the public records of the groups in the language, of active routable types, and the chosen home page's
     * group (so a link to it leads to the home address): one query for all the groups not asked for before, none
     * when there are none.
     *
     * @param  list<int>  $groups
     */
    private function loadGroups(array $groups): void
    {
        $groups = array_values(array_filter(array_unique($groups), fn (int $group): bool => ! isset($this->loaded[$group])));

        if ($groups === []) {
            return;
        }

        foreach ($groups as $group) {
            $this->loaded[$group] = true;
        }

        $routable = array_map(fn ($type): string => $type->key(), $this->types->routable());
        // Task 3: the `home_page` setting and its config key are gone, so this is always null (no chosen page); the
        // `homeGroup` case goes
        $homeId = config('hata.content.home_page');
        $askHome = is_int($homeId) && $this->homeGroup === null;

        $rows = Entry::withTrashed()
            ->select(['id', 'entry_group_id', 'type', 'locale', 'title', 'path', 'status', 'published_at', 'deleted_at'])
            ->where(fn ($query) => $query
                ->whereIn('entry_group_id', $groups)
                ->where('locale', $this->locale)
                ->whereIn('type', $routable === [] ? [''] : $routable)
                ->whereNull('deleted_at')
                ->public())
            ->when($askHome, fn ($query) => $query->orWhere('id', $homeId))
            ->get();

        foreach ($rows as $row) {
            if ($askHome && $row->id === $homeId) {
                $this->homeGroup = $row->entry_group_id;
            }

            if (isset($this->loaded[$row->entry_group_id]) && $row->locale === $this->locale && in_array($row->type, $routable, true) && $row->isPublic()
                && $row->type()->publicBase($row->locale) !== null) {
                $this->targets[$row->entry_group_id] = $row;
            }
        }
    }

    /**
     * Reads the public records of a resource with public pages the links name, in the language, with an address
     * (`getPublicEloquentQuery()`): ONE query for the keys not asked for before. A translatable resource's link names
     * one translation, and its target is the public record of its group in the language: still ONE query, the linked
     * rows joined on the group column (`translationGroupColumn()`) to the public query of the language. None for a key no resource with public
     * pages has. Each record's address is the resource's `getPublicUrl()` in the language, its title
     * `getRecordTitle()`.
     *
     * @param  list<int|string>  $keys
     */
    private function loadRecords(string $key, array $keys): void
    {
        $keys = array_values(array_filter($keys, fn (int|string $record): bool => ! array_key_exists(MenuLink::recordKey($key, $record), $this->records)));

        if ($keys === []) {
            return;
        }

        foreach ($keys as $record) {
            $this->records[MenuLink::recordKey($key, $record)] = null;
        }

        $resource = app(Resources::class)->find($key);

        if ($resource === null || ! $resource->hasPublicPages()) {
            return;
        }

        $model = $resource->newModel();
        $public = PublicResourceRecords::withAddress($resource->getPublicEloquentQuery());

        // a key that cannot be the model's (letters for a numeric key) finds nothing, and never reaches the database,
        // which may refuse to compare it (PostgreSQL)
        if (in_array($model->getKeyType(), ['int', 'integer'], true)) {
            $keys = array_values(array_filter($keys, is_int(...)));
        }

        if ($keys === []) {
            return;
        }

        if (! $resource->isTranslatable()) {
            foreach ($public->whereKey($keys)->get() as $row) {
                $this->keepRecord($resource, (string) $row->getKey(), $row);
            }

            return;
        }

        // One query: the linked rows (any state: only their groups are read) joined to the public query of the
        // language, kept whole as a subquery so its own conditions apply to the target side alone and stay unambiguous;
        // `withAddress()` made it select the model's own columns only, so a join of its own repeats no column name.
        $link = 'hata_link';
        $target = 'hata_target';
        $group = TranslationGroup::column($model);
        $rows = $model->newQueryWithoutScopes()
            ->from($model->getTable(), $link)
            ->joinSub($public->where($model->qualifyColumn('locale'), $this->locale), $target, "{$target}.{$group}", '=', "{$link}.{$group}")
            ->whereIn("{$link}.{$model->getKeyName()}", $keys)
            ->select(["{$target}.*", "{$link}.{$model->getKeyName()} as hata_link_key"])
            ->setEagerLoads($public->getEagerLoads())
            ->get();

        foreach ($rows as $row) {
            $this->keepRecord($resource, (string) $row->getAttribute('hata_link_key'), $row);
        }
    }

    private function keepRecord(Resource $resource, string $record, Model $row): void
    {
        $url = $resource->getPublicUrl($row, $this->locale);

        if ($url !== null) {
            $this->records[MenuLink::recordKey($resource->key(), $record)] = ['url' => $url, 'title' => $resource->getRecordTitle($row), 'resource' => $resource->key(), 'key' => $row->getKey()];
        }
    }

    /**
     * A link ready to print, or null when it leads nowhere: its address, its label (`$label` when given, else the
     * target's title, the type's name, a translated "Home", or the URL itself) and whether it leads to the page shown.
     *
     * @return array{url: string, label: string, current: bool}|null
     */
    public function link(mixed $stored, ?string $label = null): ?array
    {
        $link = MenuLink::from($stored);
        $label = is_string($label) && trim($label) !== '' ? trim($label) : null;

        return match ($link?->kind) {
            MenuLink::KIND_ENTRY => $this->entryLink((int) $link->group, $label),
            MenuLink::KIND_HOME => [
                'url' => $this->locales->route('home', [], $this->locale),
                'label' => $label ?? __('hata::blocks.public.home'),
                'current' => $this->context->isHome(),
            ],
            MenuLink::KIND_LIST => $this->listLink((string) $link->type, $label),
            MenuLink::KIND_URL => $this->urlLink((string) $link->url, $label),
            MenuLink::KIND_RECORD => $this->recordLink((string) $link->targetKey(), $label),
            default => null,
        };
    }

    /**
     * A menu's tree ready to print: each item's `label`, `url`, `current` (it is the page shown), `active` (it is the
     * page shown or leads to it through its children) and `children` (the same shape), without the items that lead
     * nowhere and their children.
     *
     * @return list<array{label: string, url: string, current: bool, active: bool, children: list<mixed>}>
     */
    public function items(mixed $tree): array
    {
        $items = [];

        foreach (is_array($tree) ? $tree : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = $item['label'] ?? null;
            $link = $this->link($item['link'] ?? null, is_string($label) ? $label : null);

            if ($link === null) {
                continue;
            }

            $children = $this->items($item['children'] ?? null);

            $items[] = [
                'label' => $link['label'],
                'url' => $link['url'],
                'current' => $link['current'],
                'active' => $link['current'] || in_array(true, array_column($children, 'active'), true),
                'children' => $children,
            ];
        }

        return $items;
    }

    /**
     * @return array{url: string, label: string, current: bool}|null
     */
    private function entryLink(int $group, ?string $label): ?array
    {
        $target = $this->targets[$group] ?? null;

        if ($target === null) {
            return null;
        }

        $shown = $this->context->record();

        return [
            'url' => $group === $this->homeGroup ? $this->locales->route('home', [], $this->locale) : $target->url(),
            'label' => $label ?? $target->title,
            'current' => $shown !== null && $shown->entry_group_id === $group,
        ];
    }

    /**
     * @return array{url: string, label: string, current: bool}|null
     */
    private function listLink(string $key, ?string $label): ?array
    {
        $type = $this->types->find($key);

        if ($type === null || ! $this->types->isActive($key) || ! $type->hasList($this->locale)) {
            return null;
        }

        return [
            'url' => (string) $type->listUrl($this->locale),
            'label' => $label ?? $type->pluralModelLabel(),
            'current' => $this->context->kind() === BlockContext::LIST && $this->context->typeKey() === $key,
        ];
    }

    /**
     * A resource record's link; `current` on the page of the record it leads to (`BlockContext`).
     *
     * @return array{url: string, label: string, current: bool}|null
     */
    private function recordLink(string $key, ?string $label): ?array
    {
        $target = $this->records[$key] ?? null;

        if ($target === null) {
            return null;
        }

        return [
            'url' => $target['url'],
            'label' => $label ?? $target['title'],
            'current' => $this->context->isResourceRecord($target['resource'], $target['key']),
        ];
    }

    /**
     * @return array{url: string, label: string, current: bool}|null
     */
    private function urlLink(string $url, ?string $label): ?array
    {
        if (! MenuLink::isAllowedUrl($url)) {
            return null;
        }

        return [
            'url' => $url,
            'label' => $label ?? $url,
            'current' => false,
        ];
    }
}
