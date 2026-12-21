<?php

namespace Hata\Forms;

/**
 * How `$get('name')` and `$set('name', …)` find a value in the form's state, in the browser (`visibleJs()`,
 * `afterStateUpdatedJs()`) and on the server (`Get`, `Set`): a dotted path from the form's root, except that a
 * component may carry aliases for the first segment. A content type's own fields carry them (`['phone' => 'fields',
 * 'price' => 'shared']`): the type names its fields as it declares them (`$get('phone')`) while the form keeps them in
 * the JSON column that stores them (`data.fields.phone`). A name without an alias (`title`, `fields.phone`) reads the
 * root as before. The state lives under the form's root (`Form::getStatePath()`: `data`, or an action's
 * `mountedActionsData.0`). Code only.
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
     * The JavaScript `$get`: the value at the path in the form's state on `$wire` (one property read per segment, no
     * request). `$root` is the component property the form binds to (`Form::getStatePath()`): `data`, or an action's
     * `mountedActionsData.0`.
     *
     * @param  array<string, string>  $aliases
     */
    public static function jsGet(array $aliases, string $root = Form::STATE_PATH): string
    {
        $keys = $aliases === [] ? "String(path).split('.')" : '('.self::jsKeys($aliases).')(path)';

        return '(path) => '.$keys.'.reduce((value, key) => value?.[key], '.self::jsRoot($root).')';
    }

    /**
     * The JavaScript expression of the form's state on `$wire`: `$wire.data`, `$wire.mountedActionsData?.[0]`. The root
     * is code's (a property name and indexes), never the browser's.
     */
    public static function jsRoot(string $root = Form::STATE_PATH): string
    {
        $expression = '$wire';

        foreach (explode('.', $root) as $index => $segment) {
            $expression .= match (true) {
                ctype_digit($segment) => '?.['.$segment.']',
                $index === 0 && preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $segment) === 1 => '.'.$segment,
                default => '?.['.json_encode($segment, JSON_THROW_ON_ERROR | JSON_HEX_QUOT | JSON_HEX_APOS).']',
            };
        }

        return $expression;
    }
}
