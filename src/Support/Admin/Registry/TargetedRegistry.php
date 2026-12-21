<?php

namespace Hata\Support\Admin\Registry;

use Closure;
use Hata\Content\BlockType;
use Hata\Support\Content\ContentTypes;

/**
 * A registry whose entries are aimed at a list or a form: the profile and registration forms (`profile`, `register`,
 * for form cards), every content list (`content.*`), the lists of records (`content.@records`), of taxonomies
 * (`content.@taxonomies`) or of block types (`content.@blocks`), one content type (`content.posts`), every resource
 * (`resources.*`), one resource (`resources.machines`; Hata's users are `resources.users`), every Hata page's table
 * (`pages.*`), one page's (`pages.reports`) or, for the columns and row actions only, a table widget's
 * (`widgets.latest-orders`).
 *
 * `add()`, `remove()` and `modify()` are recorded per target, in call order, and nothing is decided until a list asks
 * for its own registry: `resolve()` replays the calls of the target's chain (`content.*`, then its group, then the
 * type; `resources.*`, then the resource; `pages.*`, then the page; `relations.*`, then the manager) into a fresh registry, adds first, then the modifications, then the
 * removals, each from the widest target to the narrowest. So a narrower target overrides a wider one's entry of the
 * same key, and removes or changes it for itself only, whatever order the providers booted in.
 *
 * A target that is not one of the valid ones is a registration mistake: thrown in the local and testing
 * environments, skipped and logged once per process elsewhere.
 *
 * @template TRegistry of Registry
 */
abstract class TargetedRegistry
{
    use ReportsMistakes {
        report as protected;
    }

    /**
     * The targets that are not under `content`. Add a target here to open it to every targeted registry.
     */
    public const PLAIN_TARGETS = ['profile', 'register'];

    /**
     * @var list<array{string, string, mixed}>
     */
    private array $operations = [];

    /**
     * @var array<string, TRegistry>
     */
    private array $resolved = [];

    /**
     * @return TRegistry
     */
    abstract protected function newRegistry(): Registry;

    /**
     * What the registry holds, for messages: "list column", ….
     */
    abstract public function name(): string;

    /**
     * Starts a call aimed at one or several targets.
     *
     * @param  string|list<string>  $targets
     */
    public function on(string|array $targets): TargetScope
    {
        $valid = [];

        foreach ((array) $targets as $target) {
            $problem = $this->targetProblem($target);

            if ($problem === null) {
                $valid[] = $target;
            } else {
                $this->report("The {$this->name()} target [{$target}] is not valid: {$problem}");
            }
        }

        return new TargetScope($this, $valid);
    }

    /**
     * What is wrong with a target, as the end of the sentence "The <name> target [<target>] is not valid: ", or null
     * when the registry takes it.
     */
    protected function targetProblem(string $target): ?string
    {
        if (str_starts_with($target, 'widgets.') && ! $this->readsWidgetTargets()) {
            return $this->widgetTargetProblem() ?? "use {$this->validTargets()}.";
        }

        return $this->validTarget($target) ? null : "use {$this->validTargets()}.";
    }

    /**
     * Why a table widget's target (`widgets.<key>`) is refused, for a registry that does not read it, or null for the
     * plain "use …" of an unknown target.
     */
    protected function widgetTargetProblem(): ?string
    {
        return null;
    }

    /**
     * Whether a table widget's target (`widgets.<key>`) is read from this registry: the columns' and the row actions'
     * only; the others refuse it.
     */
    protected function readsWidgetTargets(): bool
    {
        return false;
    }

    /**
     * Whether a relation manager's targets (`relations.*`, `relations.<resource key>.<relationship>`) are read from this
     * registry: the list registries' (columns, filters, row and bulk actions, tabs); the form cards and the page widgets
     * refuse them (a manager has neither).
     */
    protected function readsRelationTargets(): bool
    {
        return true;
    }

    /**
     * The targets the registry accepts, for the message of a mistake.
     */
    protected function validTargets(): string
    {
        return implode(', ', [...static::PLAIN_TARGETS, 'content.*', 'content.@records', 'content.@taxonomies', 'content.@blocks', 'content.<type key>', 'resources.*', 'resources.<resource key>', 'pages.*', 'pages.<page key>', ...($this->readsRelationTargets() ? ['relations.*', 'relations.<resource key>.<relationship>'] : []), ...($this->readsWidgetTargets() ? ['widgets.<widget key>'] : [])]);
    }

    /**
     * The entry `TargetScope::add()` makes from a key and a closure, for a registry whose entries are a closure; the
     * others take entries only (a registration mistake, null).
     */
    public function entryFrom(string $key, ?Closure $callback): ?Entry
    {
        $this->report("The {$this->name()} [{$key}] is left out: add() takes an entry here, not a key and a closure.");

        return null;
    }

    /**
     * Whether no call was made on any target: a reader skips the registry at no cost.
     */
    public function isEmpty(): bool
    {
        return $this->operations === [];
    }

    /**
     * @internal Called by TargetScope.
     */
    public function record(string $target, string $operation, mixed $payload): void
    {
        $this->operations[] = [$target, $operation, $payload];
        $this->resolved = [];
    }

    /**
     * The registry a list of this target reads: a fresh one, memoized until the next call. `$own` are the entries the
     * list declares itself (a widget's `table()`, a page's `getHeaderWidgets()`): added first, so the calls of the
     * target change, remove or replace them as they do any entry; a registry with own entries is not memoized.
     *
     * @param  list<Entry>  $own
     * @return TRegistry
     */
    public function resolve(string $target, array $own = []): Registry
    {
        if ($own === [] && isset($this->resolved[$target])) {
            return $this->resolved[$target];
        }

        $registry = $this->build($this->chain($target), $own);

        if ($own !== []) {
            return $registry;
        }

        return $this->resolved[$target] = $registry;
    }

    /**
     * A fresh registry of the calls aimed at exactly these targets, from the first to the last, none of their wider
     * ones: what a relation manager takes from its related resource (`resources.machines`, never `resources.*`).
     *
     * `$own` are the entries the list declares itself, added first as in `resolve()`.
     *
     * @param  list<string>  $links
     * @param  list<Entry>  $own
     * @return TRegistry
     */
    public function resolveLinks(array $links, array $own = []): Registry
    {
        return $this->build($links, $own);
    }

    /**
     * Replays the calls of the targets, in the order of `$links`, into a fresh registry holding `$own` first.
     *
     * @param  list<string>  $links
     * @param  list<Entry>  $own
     * @return TRegistry
     */
    private function build(array $links, array $own): Registry
    {
        $registry = $this->newRegistry();

        foreach ($own as $entry) {
            $registry->add($entry);
        }

        foreach (['add', 'modify', 'remove'] as $operation) {
            foreach ($links as $link) {
                foreach ($this->operations as [$on, $kind, $payload]) {
                    if ($on !== $link || $kind !== $operation) {
                        continue;
                    }

                    if ($payload instanceof DeferredEntries) {
                        foreach ($payload->entries() as $entry) {
                            $registry->add($entry);
                        }

                        continue;
                    }

                    match ($operation) {
                        'add' => $registry->add($payload),
                        'modify' => $registry->modify($payload[0], $payload[1]),
                        'remove' => $registry->remove($payload),
                    };
                }
            }
        }

        return $registry;
    }

    /**
     * Every target that received a call, for `hata:admin`.
     *
     * @return list<string>
     */
    public function targets(): array
    {
        return array_values(array_unique(array_map(fn (array $operation): string => $operation[0], $this->operations)));
    }

    /**
     * The targets whose calls apply to a target, from the widest to the narrowest: `content.posts` is
     * `content.*`, `content.@records`, `content.posts`; a taxonomy's group is `content.@taxonomies`, a block type's
     * `content.@blocks`; `resources.machines` is `resources.*`, `resources.machines`; `pages.reports` is `pages.*`,
     * `pages.reports`; `relations.machines.parts` is `relations.*`, `relations.machines.parts`. Reads the content types, so
     * call it when a list opens.
     *
     * @return list<string>
     */
    public function chain(string $target): array
    {
        if (str_starts_with($target, 'resources.') && $target !== 'resources.*') {
            return ['resources.*', $target];
        }

        if (str_starts_with($target, 'pages.') && $target !== 'pages.*') {
            return ['pages.*', $target];
        }

        if (str_starts_with($target, 'relations.') && $target !== 'relations.*') {
            return ['relations.*', $target];
        }

        if (! str_starts_with($target, 'content.') || $target === 'content.*') {
            return [$target];
        }

        if (str_starts_with($target, 'content.@')) {
            return ['content.*', $target];
        }

        $type = app(ContentTypes::class)->find(substr($target, 8));
        $group = match (true) {
            $type instanceof BlockType => 'content.@blocks',
            $type !== null && $type->isTaxonomy() => 'content.@taxonomies',
            default => 'content.@records',
        };

        return ['content.*', $group, $target];
    }

    protected function validTarget(string $target): bool
    {
        if (in_array($target, static::PLAIN_TARGETS, true)) {
            return true;
        }

        return in_array($target, ['content.*', 'content.@records', 'content.@taxonomies', 'content.@blocks'], true)
            || preg_match('/\Acontent\.[a-z0-9_-]+\z/', $target) === 1
            || $target === 'resources.*'
            || preg_match('/\Aresources\.[a-z0-9-]+\z/', $target) === 1
            || $target === 'pages.*'
            || preg_match('/\Apages\.[a-z0-9]+(-[a-z0-9]+)*\z/', $target) === 1
            || ($this->readsRelationTargets() && ($target === 'relations.*' || preg_match('/\Arelations\.[a-z0-9_-]+\.[A-Za-z_][A-Za-z0-9_]*\z/', $target) === 1))
            || ($this->readsWidgetTargets() && preg_match('/\Awidgets\.[a-z0-9]+(-[a-z0-9]+)*\z/', $target) === 1);
    }
}
