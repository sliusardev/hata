<?php

namespace Hata\Features;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use Illuminate\Support\Str;

/**
 * A part of the site its owner may switch off: `Feature::make('quick-order')->label('hata-shop::features.quick_order')`.
 *
 * `$label` and `$description` are translation keys or plain strings; the description says what a visitor will notice.
 * `$default` is the state until somebody switches it. Immutable: every method gives a changed copy.
 */
final readonly class Feature implements Entry
{
    use HasChanges;

    /**
     * Hata's own category, "Site": of every feature that names none.
     */
    public const string DEFAULT_CATEGORY = 'site';

    /**
     * @param  string|Closure|null  $permission  not used: who may switch features is the page's permission
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?string $description = null,
        public string $category = self::DEFAULT_CATEGORY,
        public bool $default = true,
        public int $order = 100,
        public string|Closure|null $permission = null,
    ) {}

    /**
     * A feature that starts on, named after its key until `label()` is given.
     */
    public static function make(string $key): self
    {
        return new self($key, Str::headline($key));
    }

    public function label(string $label): self
    {
        return $this->with(label: $label);
    }

    public function description(string $description): self
    {
        return $this->with(description: $description);
    }

    /**
     * The key of a category declared with `Hata::features()->category()`.
     */
    public function category(string $category): self
    {
        return $this->with(category: $category);
    }

    public function default(bool $on): self
    {
        return $this->with(default: $on);
    }

    /**
     * Its place in its category: lower comes first.
     */
    public function order(int $order): self
    {
        return $this->with(order: $order);
    }
}
