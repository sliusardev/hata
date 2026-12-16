<?php

namespace Hata\Blocks;

use Hata\Content\ContentType;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Models\Media;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Themes\Themes;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * The blocks a public page draws in the positions of the theme in use (scoped: one instance per request; resolve it
 * per call, never hold it in a controller).
 *
 * What is shown: the published records (published, date reached, not trashed) of the active block types placed in a
 * position the theme declares, in the visitor's language, else the default language's when the placement has
 * `fallback`; ordered by the placement's `order`, then its id; kept when the placement's rule matches the page
 * (`BlockContext`). Drafts never show, for anyone (a block has no preview).
 *
 * Cost per request: ONE query for every position of the theme (the placements joined with their records and groups),
 * run on the first position asked for and remembered; none without a theme, a theme without positions, a page that
 * prints no position, or with every block type off. Drawing adds at most ONE query for the records the drawn blocks'
 * links lead to (`MenuResolver`), one per resource whose records they lead to (a translatable one too), ONE for
 * their files (only when some block uses a file), and ONE for the ancestors of the record shown (only when a rule
 * includes the pages under a target the record is not itself).
 */
final class Blocks
{
    /**
     * How long one failure to draw a block (view and reason) stays logged.
     */
    private const int LOG_SECONDS = 86400;

    /**
     * The candidate blocks of each position, in order, for the language they were read in.
     *
     * @var array<string, list<array{entry: Entry, placement: BlockPlacement}>>|null
     */
    private ?array $positions = null;

    private ?string $locale = null;

    /**
     * @var array<int, BlockPlacement> entry id => its placement
     */
    private array $placements = [];

    /**
     * @var Collection<int, Media>
     */
    private Collection $media;

    private ?MenuResolver $links = null;

    /**
     * @var array<int, array{fields: array<string, mixed>, body: HtmlString}> entry id => what its view gets, built
     *                                                                        when the block is first asked for
     */
    private array $prepared = [];

    /**
     * The blocks whose files and link targets are loaded (entry id => true): every block shown in a declared position
     * on the page, collected on the first ask, so the files and the links cost one query each whatever is printed.
     *
     * @var array<int, true>
     */
    private array $batched = [];

    /**
     * The page context `$prepared` and `$links` were built for (`BlockContext::version()`): `current` flags depend on it.
     */
    private ?int $preparedFor = null;

    /**
     * @var array<string, bool> view => whether it exists
     */
    private array $views = [];

    public function __construct(
        private readonly BlockContext $context,
        private readonly ContentTypes $types,
        private readonly ContentLocales $locales,
        private readonly Themes $themes,
        private readonly BodyRenderer $renderer,
        private readonly BlockView $view,
    ) {
        $this->media = new Collection;
    }

    /**
     * The blocks shown in a position on this page, in order: a theme that draws them itself loops over these and asks
     * `fields()` and `body()` for each. Empty for a position the theme in use does not declare.
     *
     * @return list<Entry>
     */
    public function in(string $position): array
    {
        $blocks = [];

        foreach ($this->candidates()[$position] ?? [] as $candidate) {
            if ($this->shows($candidate['placement'])) {
                $blocks[] = $candidate['entry'];
            }
        }

        return $blocks;
    }

    /**
     * The placement a block of `in()` was drawn by; null for another record.
     */
    public function placement(Entry $block): ?BlockPlacement
    {
        return $this->placements[$block->id] ?? null;
    }

    /**
     * A block's fields, ready to print (see `BlockFields`). The first call reads what every block shown on the page
     * needs, in at most two queries.
     *
     * @return array<string, mixed>
     */
    public function fields(Entry $block): array
    {
        return $this->prepare($block)['fields'];
    }

    /**
     * The fields of the first block shown in a position, ready to print; empty when there is none. For content a
     * theme prints in several places itself (the contacts in its header, its footer and a call button) from one block.
     *
     * @return array<string, mixed>
     */
    public function fieldsIn(string $position): array
    {
        $block = $this->in($position)[0] ?? null;

        return $block === null ? [] : $this->fields($block);
    }

    /**
     * A block's body with its images' addresses (empty for a type without a body).
     */
    public function body(Entry $block): HtmlString
    {
        return $this->prepare($block)['body'];
    }

    /**
     * The blocks of a position drawn one after another, each through the first view that exists of
     * `theme::blocks.<type>.<position>` (the theme's look of the type in this position), `theme::blocks.<type>` (its
     * look anywhere else) and `hata::blocks.<type>`, with `block`, `fields`, `body`, `position` and `menuDepth` (the
     * levels the theme draws a menu in the position, its manifest's `menuDepth`, null for no limit). Empty when nothing shows: no
     * wrapper of its own. A theme view that throws is logged once a day and the block is drawn with Hata's view; a
     * block that Hata cannot draw either (no view, or its view throws) prints nothing and is logged once a day. The
     * page around it is never harmed.
     */
    public function render(string $position): HtmlString
    {
        $html = '';
        $menuDepth = null;
        $blocks = $this->in($position);

        if ($blocks !== []) {
            $menuDepth = $this->themes->inUse()?->manifest()->menuDepthOf($position);
        }

        foreach ($blocks as $block) {
            $html .= $this->draw($block, $position, $menuDepth);
        }

        return new HtmlString($html);
    }

    /**
     * The keys of the positions the theme in use declares; none without a theme.
     *
     * @return list<string>
     */
    public function declared(): array
    {
        $theme = $this->themes->inUse();

        return $theme === null ? [] : array_map(strval(...), array_keys($theme->manifest()->positions));
    }

    /**
     * One block drawn, trimmed: a view that prints nothing (a menu whose items all lead nowhere, a slider without
     * slides) leaves an empty string, so a theme's `:empty` rule matches its wrapper.
     */
    private function draw(Entry $block, string $position, ?int $menuDepth): string
    {
        $themeView = 'theme::blocks.'.$block->type;
        $hataView = 'hata::blocks.'.$block->type;

        try {
            $data = ['block' => $block, 'fields' => $this->fields($block), 'body' => $this->body($block), 'position' => $position, 'menuDepth' => $menuDepth];

            // the theme's view of the type in this position, then its view of the type anywhere
            foreach ([$themeView.'.'.$position, $themeView] as $view) {
                if (! $this->exists($view)) {
                    continue;
                }

                try {
                    return trim($this->view->render($view, $data));
                } catch (Throwable $e) {
                    $this->themes->renderFailed($view, $e);
                }
            }

            if (! $this->exists($hataView)) {
                $this->failed($hataView, 'no view', "Block type \"{$block->type}\" has no view: neither {$themeView} nor {$hataView} exists.");

                return '';
            }

            return trim($this->view->render($hataView, $data));
        } catch (Throwable $e) {
            $reason = trim((string) preg_replace('/\s+/', ' ', $e->getMessage())) ?: $e::class;
            $this->failed($hataView, $reason, "Block \"{$block->id}\" of type \"{$block->type}\" could not be drawn: {$reason}");

            return '';
        }
    }

    private function exists(string $view): bool
    {
        if (str_starts_with($view, 'theme::') && $this->themes->inUse() === null) {
            return false;
        }

        return $this->views[$view] ??= view()->exists($view);
    }

    /**
     * Whether a placement's rule matches the page. On an error page only the blocks for every page show; on a page
     * that set no context (a module's own page drawn in the theme's layout) the blocks for every page and those for
     * every page except some targets show, since such a page is none of the targets.
     */
    private function shows(BlockPlacement $placement): bool
    {
        $kind = $this->context->kind();

        if ($placement->visibility === 'all') {
            return true;
        }

        if ($kind === BlockContext::ERROR) {
            return false;
        }

        if ($kind === BlockContext::NONE) {
            return $placement->visibility === 'except';
        }

        $targets = $placement->targets ?? [];

        return match ($placement->visibility) {
            'only' => $this->matchesTargets($targets),
            'except' => ! $this->matchesTargets($targets),
            'types' => $this->matchesTypes($targets),
            default => false,
        };
    }

    /**
     * @param  array<array-key, mixed>  $targets
     */
    private function matchesTargets(array $targets): bool
    {
        $record = $this->context->record();
        $under = [];

        foreach ($targets as $target) {
            if ($target === BlockPlacement::HOME) {
                if ($this->context->isHome()) {
                    return true;
                }

                continue;
            }

            if ($record === null || ! is_array($target) || ! isset($target['group'])) {
                continue;
            }

            $group = (int) $target['group'];

            if ($group === $record->entry_group_id) {
                return true;
            }

            if (($target['children'] ?? false) === true) {
                $under[] = $group;
            }
        }

        return $under !== [] && array_intersect($under, $this->context->ancestorGroups()) !== [];
    }

    /**
     * A type's records, its list, and the term pages of its taxonomies (and of a taxonomy named itself).
     *
     * @param  array<array-key, mixed>  $keys
     */
    private function matchesTypes(array $keys): bool
    {
        $type = $this->context->typeKey();

        if ($type === null) {
            return false;
        }

        if (in_array($type, $keys, true)) {
            return true;
        }

        return $this->context->kind() === BlockContext::TERM
            && array_intersect($this->types->find($type)?->taxonomyOf() ?? [], $keys) !== [];
    }

    /**
     * Every position's candidates: one query, the first time, for the language of the request.
     *
     * @return array<string, list<array{entry: Entry, placement: BlockPlacement}>>
     */
    private function candidates(): array
    {
        $locale = $this->locales->current()->code;

        if ($this->positions !== null && $this->locale === $locale) {
            return $this->positions;
        }

        // another language: the blocks, their placements, what was built from them and the links are all its own
        $this->locale = $locale;
        $this->positions = [];
        $this->placements = [];
        $this->forgetPrepared();
        $declared = $this->declared();
        $types = array_map(fn (ContentType $type): string => $type->key(), $this->types->blocks());

        if ($declared === [] || $types === []) {
            return $this->positions;
        }

        $default = $this->locales->defaultCode();

        try {
            $rows = $this->placed($declared, $types, $locale, $default);
        } catch (Throwable $e) {
            // the database is away or not migrated: the page (an error page above all) is drawn without blocks
            $reason = trim((string) preg_replace('/\s+/', ' ', $e->getMessage())) ?: $e::class;
            $this->failed('positions', $e::class, "The blocks could not be read: {$reason}");

            return $this->positions;
        }

        /** @var array<int, array{entry: Entry, placement: BlockPlacement}> $chosen group => its record in the language, else the default's */
        $chosen = [];

        foreach ($rows as $row) {
            $attributes = $row->getAttributes();
            $placement = (new BlockPlacement)->newFromBuilder([
                'id' => $attributes['hata_placement_id'],
                'entry_group_id' => $attributes['entry_group_id'],
                'position' => $attributes['hata_position'],
                'order' => $attributes['hata_order'],
                'visibility' => $attributes['hata_visibility'],
                'targets' => $attributes['hata_targets'],
                'fallback' => $attributes['hata_fallback'],
            ]);
            $group = (new EntryGroup)->newFromBuilder([
                'id' => $attributes['entry_group_id'],
                'type' => $attributes['type'],
            ]);

            $row->setRawAttributes(array_filter($attributes, fn (string $key): bool => ! str_starts_with($key, 'hata_'), ARRAY_FILTER_USE_KEY), true);
            $row->setRelation('group', $group);

            $groupId = (int) $row->entry_group_id;

            if (! isset($chosen[$groupId]) || $row->locale === $locale) {
                $chosen[$groupId] = ['entry' => $row, 'placement' => $placement];
            }
        }

        // the rows came in the placements' order; a group's two languages share one placement, so one slot each
        foreach ($chosen as $candidate) {
            $this->placements[$candidate['entry']->id] = $candidate['placement'];
            $this->positions[(string) $candidate['placement']->position][] = $candidate;
        }

        return $this->positions;
    }

    /**
     * The public block records placed in the given positions, in the language or (where the placement allows the
     * fallback) the default one, in the placements' order, each row carrying its placement under `hata_*` names (its
     * shared values are its own `shared`).
     *
     * @param  list<string>  $declared
     * @param  list<string>  $types
     * @return EloquentCollection<int, Entry>
     */
    private function placed(array $declared, array $types, string $locale, string $default): EloquentCollection
    {
        return Entry::query()
            ->join('block_placements', 'block_placements.entry_group_id', '=', 'entries.entry_group_id')
            ->whereIn('block_placements.position', $declared)
            ->whereIn('entries.type', $types)
            ->where(fn ($query) => $query
                ->where('entries.locale', $locale)
                ->when($default !== $locale, fn ($query) => $query->orWhere(fn ($fallback) => $fallback
                    ->where('entries.locale', $default)
                    ->where('block_placements.fallback', true))))
            ->public()
            ->orderBy('block_placements.order')
            ->orderBy('block_placements.id')
            ->get([
                'entries.*',
                'block_placements.id as hata_placement_id',
                'block_placements.position as hata_position',
                'block_placements.order as hata_order',
                'block_placements.visibility as hata_visibility',
                'block_placements.targets as hata_targets',
                'block_placements.fallback as hata_fallback',
            ]);
    }

    /**
     * What a block's view gets, built on its first ask. The first ask loads for every block shown in the theme's
     * positions on this page (the block asked for included, whatever it is) the files in one query and the records
     * their links lead to in one query, each only when needed; the fields and body of a block are then built only for
     * a block that is asked for, so a block in a position this page does not print costs no PHP work beyond its ids.
     *
     * @return array{fields: array<string, mixed>, body: HtmlString}
     */
    private function prepare(Entry $block): array
    {
        // the candidates of the request's language first: a new language forgets what was built for the old one
        $this->candidates();

        if ($this->preparedFor !== $this->context->version()) {
            $this->forgetPrepared();
            $this->preparedFor = $this->context->version();
        }

        if (isset($this->prepared[$block->id])) {
            return $this->prepared[$block->id];
        }

        $links = $this->links ??= new MenuResolver($this->locales->current()->code, $this->context, $this->types, $this->locales);

        if (! isset($this->batched[$block->id])) {
            $this->batch($block, $links);
        }

        $fields = new BlockFields($this->media, $links, $this->renderer);

        return $this->prepared[$block->id] = ['fields' => $fields->of($block), 'body' => $fields->body($block)];
    }

    /**
     * Loads the files and link targets of the block and of every block shown on the page not loaded yet: at most one
     * query for the files, one for the links' records and one per linked resource.
     */
    private function batch(Entry $block, MenuResolver $resolver): void
    {
        $blocks = [$block->id => $block];

        foreach ($this->declared() as $position) {
            foreach ($this->in($position) as $shown) {
                if (! isset($this->batched[$shown->id])) {
                    $blocks[$shown->id] = $shown;
                }
            }
        }

        $mediaIds = [];
        $links = [];

        foreach ($blocks as $id => $each) {
            $this->batched[$id] = true;
            $mediaIds = [...$mediaIds, ...BlockFields::mediaIds($each)];
            $links = [...$links, ...BlockFields::links($each)];
        }

        $mediaIds = array_values(array_diff(array_unique($mediaIds), $this->media->keys()->all()));

        if ($mediaIds !== []) {
            $this->media = $this->media->union(Media::query()->whereKey($mediaIds)->get()->keyBy('id'));
        }

        $resolver->load($links);
    }

    /**
     * Forgets what was built for another language or page context: the views' data and the links (whose language,
     * `current` flags and home page group were those of the old one). Files are kept: they are the same in every
     * language and are only ever added to.
     */
    private function forgetPrepared(): void
    {
        $this->prepared = [];
        $this->batched = [];
        $this->links = null;
    }

    /**
     * Log a failure to draw a block once a day per view and reason (the failure path only; a healthy request writes
     * nothing).
     */
    private function failed(string $view, string $reason, string $message): void
    {
        $key = 'hata.block_failed.'.md5($view.' '.$reason);

        try {
            if (Cache::get($key) === true) {
                return;
            }

            Cache::put($key, true, self::LOG_SECONDS);
        } catch (Throwable) {
            // logged again later, at worst
        }

        Log::warning($message);
    }
}
