<?php

namespace Hata\Support\Admin;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;

/**
 * One section of the site settings page.
 *
 * `$label` is a translation key or a plain string (rendered with `__()`). `$component` is a Livewire component name
 * or class that renders the section. `$permission` is a gate ability, a `Closure(HataUser): bool`, or null for any
 * admin.
 */
final readonly class SettingsSection implements Entry
{
    use HasChanges;

    /**
     * @param  string|Closure(HataUser): bool|null  $permission
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public string $component,
        public string|Closure|null $permission = 'settings.edit',
        public int $order = 100,
    ) {}
}
