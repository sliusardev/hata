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
     */
    public function __construct(array &$state, private readonly array $aliases = [])
    {
        $this->state = &$state;
    }

    public function __invoke(string $path, mixed $value): mixed
    {
        $path = StatePath::resolve($path, $this->aliases);

        if (array_key_exists($path, $this->state)) {
            $this->state[$path] = $value;
        } else {
            data_set($this->state, $path, $value);
        }

        return $value;
    }
}
