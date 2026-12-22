<?php

namespace Hata\GlobalFields;

use Closure;
use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;

/**
 * Fields a site or a module adds to the global fields under one key: `$components` gives them, sections and tabs
 * included, and is called at most once per request.
 */
final readonly class GlobalFieldGroup implements Entry
{
    use HasChanges;

    /**
     * @param  Closure(): list<Field|Container>  $components
     * @param  string|Closure|null  $permission  who edits the group, besides the page's own `settings.edit`
     */
    public function __construct(
        public string $key,
        public Closure $components,
        public int $order = 100,
        public string|Closure|null $permission = null,
    ) {}
}
