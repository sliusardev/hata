<?php

namespace Hata\Forms;

/**
 * `$set` of a field's server-side hooks (Filament 5's `Set`): writes a value into the form's state by a dotted path
 * from the form's root (`$set('slug', Str::slug($state))`, `$set('title.en', '…')`). A key that holds the whole path
 * is written as it is; otherwise the path walks (and makes) the nested arrays. Writes the one state array the hook
 * works on (held by reference): the component's `data` in `afterStateUpdated()`, the state being filled or dehydrated
 * in the other hooks. It never calls a hook (Filament's default, `shouldCallUpdatedHooks: false`), so a hook that sets
 * another field does not run that field's `afterStateUpdated()`.
 */
final class Set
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

    public function __invoke(string $path, mixed $value): mixed
    {
        $path = StatePath::resolve($path, $this->aliases);

        if ($this->base !== '') {
            // through a local reference that ends with the call: the state's item is not left a reference
            $state = &$this->state[$this->base];
            $state = is_array($state) ? $state : [];
        } else {
            $state = &$this->state;
        }

        if (array_key_exists($path, $state)) {
            $state[$path] = $value;
        } else {
            data_set($state, $path, $value);
        }

        return $value;
    }
}
