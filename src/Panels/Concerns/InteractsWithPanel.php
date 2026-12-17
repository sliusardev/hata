<?php

namespace Hata\Panels\Concerns;

use Hata\Panels\CurrentPanel;
use Hata\Panels\Panels;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

/**
 * The panel of one of the engine's Livewire components (a resource's list and form, a `Hata\Pages\Page`): the panel
 * id is taken once, when the component mounts (the route default `panel` its panel's routes carry; else the current
 * panel; else the admin), and kept locked, so the browser cannot move the component into another panel. On every
 * request of the component, its first one and each update, the hook puts the request in that panel (`CurrentPanel`)
 * and answers 403 unless the user may enter it (the gate `hata.panel`). `ServePanel` is a persistent middleware, so it
 * sets the panel on Livewire's update route too, from the page's original address; the locked id still decides,
 * whatever that address says. A `boot` hook, not `mount` and `hydrate`: it runs before the component's own `mount()`, so that
 * already sees the panel; another trait's `boot` hook that authorizes calls `applyPanel()` first. No query.
 */
trait InteractsWithPanel
{
    #[Locked]
    public string $panelId = '';

    /**
     * Whether `applyPanel()` ran in this request (a private property: never sent to the browser).
     */
    private bool $panelApplied = false;

    public function bootInteractsWithPanel(): void
    {
        $this->applyPanel();
    }

    /**
     * Puts the request in the component's panel and refuses a user who may not enter it; once per request, so another
     * trait's `boot` hook that authorizes (`GuardsPage`) calls it first, whatever the order of the traits.
     */
    protected function applyPanel(): void
    {
        if ($this->panelApplied || ! $this->servedInPanel()) {
            return;
        }

        $this->panelApplied = true;

        if ($this->panelId === '') {
            $route = request()->route('panel');
            $this->panelId = is_string($route) && $route !== '' ? $route : (app(CurrentPanel::class)->get()?->getId() ?? 'admin');
        }

        // a panel gone since the component was drawn (a snapshot from before a deploy) is not there
        $panel = app(Panels::class)->find($this->panelId) ?? abort(404);
        app(CurrentPanel::class)->set($panel);

        abort_unless(Gate::allows('hata.panel', $panel), 403);
    }

    /**
     * Whether the component is served in a panel: always, unless the component says otherwise (a page of a cluster
     * with a path of its own is outside every panel).
     */
    protected function servedInPanel(): bool
    {
        return true;
    }
}
