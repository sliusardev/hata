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
     */
    public function __construct(array &$state, private readonly array $aliases = [])
    {
        $this->state = &$state;
    }

    /**
     * The value at the path, or null where there is none; the whole state for an empty path.
     */
    public function __invoke(string $path = ''): mixed
    {
        if ($path === '') {
            return $this->state;
        }

        $path = StatePath::resolve($path, $this->aliases);

        return array_key_exists($path, $this->state) ? $this->state[$path] : data_get($this->state, $path);
    }
}
