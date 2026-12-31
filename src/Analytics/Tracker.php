<?php

namespace Hata\Analytics;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use Illuminate\Support\Str;

/**
 * A counter of visits or an advertising pixel, loaded by the visitor's browser once they agree:
 * `Tracker::make('clarity')->label('Microsoft Clarity')->script('https://www.clarity.ms/tag/abc')->start('window.clarity = …')`.
 *
 * `start` is JavaScript run first, `script` the address loaded after it; a closure is read on every public page, so it
 * must cost nothing (config, not a query). With neither, the tracker is off. Immutable: every method gives a changed
 * copy.
 */
final readonly class Tracker implements Entry
{
    use HasChanges;

    /**
     * @param  list<string>  $cookies
     * @param  string|Closure|null  $permission  not used: a tracker is for every visitor
     */
    public function __construct(
        public string $key,
        public string $label,
        public string|Closure|null $script = null,
        public string|Closure|null $start = null,
        public array $cookies = [],
        public int $order = 100,
        public string|Closure|null $permission = null,
        public string|Closure|null $event = null,
    ) {}

    /**
     * A tracker named after its key until `label()` is given.
     */
    public static function make(string $key): self
    {
        return new self($key, Str::headline($key));
    }

    /**
     * Its name in the admin: a translation key or a plain string.
     */
    public function label(string $label): self
    {
        return $this->with(label: $label);
    }

    /**
     * The `https://` address of its script; null, also from the closure, for none.
     *
     * @param  string|(Closure(): ?string)|null  $script
     */
    public function script(string|Closure|null $script): self
    {
        return $this->with(script: $script);
    }

    /**
     * The JavaScript run before its script is loaded, without `<script>` tags; null, also from the closure, for none.
     *
     * @param  string|(Closure(): ?string)|null  $start
     */
    public function start(string|Closure|null $start): self
    {
        return $this->with(start: $start);
    }

    /**
     * How an event of the page (`window.hataTrack(name, data)`) reaches it: a JavaScript `function (name, data) {…}`,
     * run only once the tracker is loaded; null, also from the closure, for a tracker that takes none.
     *
     * @param  string|(Closure(): ?string)|null  $code
     */
    public function event(string|Closure|null $code): self
    {
        return $this->with(event: $code);
    }

    /**
     * The cookies it sets on the site's own domain, removed when a visitor refuses; `*` at the end stands for any ending.
     *
     * @param  list<string>  $cookies
     */
    public function cookies(array $cookies): self
    {
        return $this->with(cookies: $cookies);
    }

    /**
     * Lower is loaded first.
     */
    public function order(int $order): self
    {
        return $this->with(order: $order);
    }

    public function scriptUrl(): ?string
    {
        return self::text($this->script);
    }

    public function startCode(): ?string
    {
        return self::text($this->start);
    }

    public function eventCode(): ?string
    {
        return self::text($this->event);
    }

    public function isOn(): bool
    {
        return $this->scriptUrl() !== null || $this->startCode() !== null;
    }

    private static function text(string|Closure|null $value): ?string
    {
        $text = $value instanceof Closure ? $value() : $value;

        return is_string($text) && trim($text) !== '' ? $text : null;
    }
}
