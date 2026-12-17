<?php

namespace Hata\Widgets\NoticeWidget;

use Hata\Support\Translation\VendorTranslations;

/**
 * A link at the end of a notice (`NoticeWidget::getActions()`), in Filament's style: a label (a translation key or
 * text), where it leads (required: a notice refuses a link without `url()`), in this tab by Livewire's navigation or in
 * a new one, and an optional Flux icon.
 */
final class NoticeAction
{
    private ?string $url = null;

    private bool $shouldOpenUrlInNewTab = false;

    private ?string $icon = null;

    private function __construct(private readonly string $label) {}

    public static function make(string $label): self
    {
        return new self($label);
    }

    public function url(?string $url, bool $shouldOpenInNewTab = false): self
    {
        $this->url = $url;
        $this->shouldOpenUrlInNewTab = $shouldOpenInNewTab;

        return $this;
    }

    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function getLabel(): string
    {
        return VendorTranslations::label($this->label);
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function shouldOpenUrlInNewTab(): bool
    {
        return $this->shouldOpenUrlInNewTab;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }
}
