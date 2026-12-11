<?php

namespace Hata\Resources\Concerns;

/**
 * The model of a resource with public pages (`Resource::publicAddress()`): its table has the `slug` and `path`
 * columns of `$table->sluggable()` (after `translatable()` when it has one). `path` is the record's address below
 * its base (`extrusion/extruder-70`); a record without one yet has no page. `Resources::register()` refuses a public
 * resource whose model does not use it.
 */
trait HasPublicAddress {}
