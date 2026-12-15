<?php

namespace Hata\Forms;

/**
 * How `$get('name')` and `$set('name', …)` find a value in the form's state, in the browser (`visibleJs()`,
 * `afterStateUpdatedJs()`) and on the server (`Get`, `Set`): a dotted path from the form's root, except that a
 * component may carry aliases for the first segment. A content type's own fields carry them (`['phone' => 'fields',
 * 'price' => 'shared']`): the type names its fields as it declares them (`$get('phone')`) while the form keeps them in
 * the JSON column that stores them (`data.fields.phone`). A name without an alias (`title`, `fields.phone`) reads the
 * root as before. Code only.
 */
final class StatePath
{
    /**
     * The path from the form's root: the first segment's alias put before it, if it has one.
     *
     * @param  array<string, string>  $aliases
     */
    public static function resolve(string $path, array $aliases): string
    {
        if ($aliases === []) {
            return $path;
        }

        $head = explode('.', $path, 2)[0];

        return isset($aliases[$head]) ? $aliases[$head].'.'.$path : $path;
    }

    /**
     * The JavaScript arrow function that turns a `$get`/`$set` path into the keys under `$wire.data`, as an array:
     * the path's segments, with the first segment's alias put before them.
     *
     * @param  array<string, string>  $aliases
     */
    public static function jsKeys(array $aliases): string
    {
        if ($aliases === []) {
            return "(path) => String(path).split('.')";
        }

        $map = json_encode($aliases, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return "(path) => { const keys = String(path).split('.'); const aliases = {$map}; return Object.hasOwn(aliases, keys[0]) ? [aliases[keys[0]], ...keys] : keys; }";
    }

    /**
     * The JavaScript `$get`: the value at the path in `$wire.data` (one property read per segment, no request).
     *
     * @param  array<string, string>  $aliases
     */
    public static function jsGet(array $aliases): string
    {
        if ($aliases === []) {
            return "(path) => String(path).split('.').reduce((value, key) => value?.[key], \$wire.data)";
        }

        return '(path) => ('.self::jsKeys($aliases).')(path).reduce((value, key) => value?.[key], $wire.data)';
    }
}
