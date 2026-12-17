<?php

namespace Hata\Widgets\StatsOverviewWidget;

use Hata\Widgets\Sparkline;
use Hata\Widgets\WidgetColor;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;
use Stringable;

/**
 * One tile of a `StatsOverviewWidget` (Filament's names): a label, a value, and optionally a line under it with an
 * icon, a colour, an icon by the label, a sparkline, a link and attributes of its own.
 *
 * Colours are `WidgetColor::NAMES`; another one throws when it is set. `color()` colours the description and the
 * sparkline, `descriptionColor()` and `chartColor()` each one alone.
 */
final class Stat
{
    private ?string $description = null;

    private ?string $descriptionIcon = null;

    private string $descriptionIconPosition = 'after';

    private ?string $descriptionColor = null;

    private ?string $color = null;

    private ?string $icon = null;

    /**
     * @var array<array-key, int|float>|null
     */
    private ?array $chart = null;

    private ?string $chartColor = null;

    private ?string $url = null;

    private bool $shouldOpenUrlInNewTab = false;

    /**
     * @var array<string, mixed>
     */
    private array $extraAttributes = [];

    private function __construct(
        private readonly string $label,
        private readonly string|int|float|Htmlable $value,
    ) {}

    public static function make(string $label, string|int|float|Htmlable $value): self
    {
        return new self($label, $value);
    }

    public function description(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * A Flux icon by the description, `'before'` or `'after'` it.
     *
     * @throws InvalidArgumentException for another position
     */
    public function descriptionIcon(?string $icon, string $position = 'after'): self
    {
        if (! in_array($position, ['before', 'after'], true)) {
            throw new InvalidArgumentException("The stat's description icon goes [before] or [after] the description, not [{$position}].");
        }

        $this->descriptionIcon = $icon;
        $this->descriptionIconPosition = $position;

        return $this;
    }

    public function descriptionColor(?string $color): self
    {
        $this->descriptionColor = WidgetColor::check($color);

        return $this;
    }

    public function color(?string $color): self
    {
        $this->color = WidgetColor::check($color);

        return $this;
    }

    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * The sparkline's points, in order (the keys are not read); fewer than two draw nothing.
     *
     * @param  array<array-key, int|float>|null  $points
     */
    public function chart(?array $points): self
    {
        $this->chart = $points;

        return $this;
    }

    public function chartColor(?string $color): self
    {
        $this->chartColor = WidgetColor::check($color);

        return $this;
    }

    public function url(?string $url, bool $shouldOpenInNewTab = false): self
    {
        $this->url = $url;
        $this->shouldOpenUrlInNewTab = $shouldOpenInNewTab;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $attributes  attributes of the tile's element
     */
    public function extraAttributes(array $attributes): self
    {
        $this->extraAttributes = [...$this->extraAttributes, ...$attributes];

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getValue(): string|int|float|Htmlable
    {
        return $this->value;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getDescriptionIcon(): ?string
    {
        return $this->descriptionIcon;
    }

    public function getDescriptionIconPosition(): string
    {
        return $this->descriptionIconPosition;
    }

    /**
     * The classes of the description: its own colour, else the stat's, else gray.
     */
    public function descriptionClasses(): string
    {
        return WidgetColor::text($this->descriptionColor ?? $this->color ?? 'gray');
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    /**
     * The sparkline's polyline in a 100 × 24 box (`Sparkline::path()`), or null for none.
     */
    public function chartPath(): ?string
    {
        return $this->chart === null ? null : Sparkline::path($this->chart);
    }

    /**
     * The classes of the sparkline: its own colour, else the stat's, else gray (Filament's).
     */
    public function chartClasses(): string
    {
        return WidgetColor::graphic($this->chartColor ?? $this->color ?? 'gray');
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function shouldOpenUrlInNewTab(): bool
    {
        return $this->shouldOpenUrlInNewTab;
    }

    /**
     * The tile's attributes under its own (`extraAttributeBag()`, whose values win): its test hook and, with a url,
     * what makes it a link, in a new tab or by Livewire's navigation in the admin. Escaped by the bag's `merge()`.
     *
     * @return array<string, string|bool>
     */
    public function defaultAttributes(): array
    {
        return ['data-test' => 'stat', ...match (true) {
            $this->url === null => [],
            $this->shouldOpenUrlInNewTab => ['href' => $this->url, 'target' => '_blank', 'rel' => 'noopener'],
            default => ['href' => $this->url, 'wire:navigate' => true],
        }];
    }

    /**
     * The tile's own attributes, their values escaped (a bag only escapes `"`), so one taken from a record cannot leave
     * its attribute; an `Htmlable` value is the site's own markup and goes in as it is, never escaped twice.
     */
    public function extraAttributeBag(): ComponentAttributeBag
    {
        return new ComponentAttributeBag(array_map(
            fn (mixed $value): mixed => match (true) {
                $value instanceof Htmlable => $value->toHtml(),
                is_string($value) || $value instanceof Stringable => e((string) $value),
                default => $value,
            },
            $this->extraAttributes,
        ));
    }
}
