<?php

namespace Hata\Forms;

/**
 * `$get` of a field's server-side hooks (Filament 5's `Get`): reads the form's state by a dotted path from the form's
 * root (`$get('title')`, `$get('title.en')`, `$get('specs.color')`). A key that holds the whole path (a page form's
 * field named `seo.title`) is read as it is; otherwise the path walks the nested arrays. Reads the one state array the
 * hook works on (held by reference), so it sees what an earlier `$set` wrote. Hata's form is flat: a path is always
 * from the root, never relative to a container; only a content type's own field's hook reads the type's fields by the
 * names it declares them (`$get('phone')` is `data.fields.phone`, `StatePath`).
 */
final class Get
{
    /**
     * @var array<array-key, mixed>
     */
    private array $state;

    /**
     * @param  array<array-key, mixed>  $state
     * @param  array<string, string>  $aliases  first segments read under another key (`StatePath`): a content type's
     *                                          own fields by the names it declares them (`$get('phone')`)
     * @param  string  $base  the key of the form's state inside `$state` (a mounted action's index in the component's
     *                        `mountedActionsData`, held whole so no item of it is left a reference)
     */
    public function __construct(array &$state, private readonly array $aliases = [], private readonly string $base = '')
    {
        $this->state = &$state;
    }

    /**
     * The value at the path, or null where there is none; the whole state for an empty path.
     */
    public function __invoke(string $path = ''): mixed
    {
        $state = $this->base === '' ? $this->state : $this->state[$this->base] ?? [];
        $state = is_array($state) ? $state : [];

        if ($path === '') {
            return $state;
        }

        $path = StatePath::resolve($path, $this->aliases);

        return array_key_exists($path, $state) ? $state[$path] : data_get($state, $path);
    }
}
