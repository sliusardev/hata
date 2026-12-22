<?php

use Hata\GlobalFields\GlobalFieldValues;

if (! function_exists('global_field')) {
    /**
     * A field of the whole site (Site settings → Global fields, declared with `Hata::globalFields()`), ready to print in the
     * page's language: `global_field('phones')`. `$default` when it is empty or no such field is declared.
     */
    function global_field(string $name, mixed $default = null): mixed
    {
        return app(GlobalFieldValues::class)->get($name) ?? $default;
    }
}
