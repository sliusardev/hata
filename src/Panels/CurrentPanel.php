<?php

namespace Hata\Panels;

/**
 * The panel the request is in: set by `ServePanel` on a panel's routes and by `InteractsWithPanel` on its Livewire requests, null outside the panels (the public site,
 * the account pages, sign-in). Scoped: forgotten with the other scoped instances after every request.
 */
final class CurrentPanel
{
    private ?Panel $panel = null;

    /**
     * Puts the request in the panel, booting the panel the first time one is used (`Panels::boot()`).
     */
    public function set(Panel $panel): void
    {
        $this->panel = $panel;

        app(Panels::class)->boot($panel);
    }

    public function get(): ?Panel
    {
        return $this->panel;
    }

    public function clear(): void
    {
        $this->panel = null;
    }
}
