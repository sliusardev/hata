<?php

use Hata\Hata;

if (! function_exists('hata_feature')) {
    /**
     * Whether a feature of the site is on (`Hata::features()->active()`); in a view, `@hataFeature('cart')`.
     */
    function hata_feature(string $key): bool
    {
        return Hata::features()->active($key);
    }
}
