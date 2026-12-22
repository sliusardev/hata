<?php

namespace Hata\Livewire\Admin;

use Hata\Actions\Settings\SwitchFeature;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Features\Feature;
use Hata\Hata;
use Hata\Notifications\Notification;
use Hata\Pages\Page;
use Hata\Pages\SubNavigationPosition;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * The Features page (`/admin/features`, `admin.pages.features`): the parts of the site that are switched on and off
 * (`Hata::features()`), a card per category. A switch applies at once, without Save; switching off asks first. Each
 * change is `SwitchFeature` and a reload, since the menu may follow a feature. Seen with `features.view`, switched
 * with `features.edit`. The tabs and the search work in the browser. No query of its own.
 */
final class FeaturesPage extends Page
{
    /**
     * More features than this get a search.
     */
    public const int SEARCH_ABOVE = 10;

    /**
     * The category whose tab is open, '' for all; kept over the reload after a switch.
     */
    #[Url(except: '')]
    public string $category = '';

    /**
     * The feature the "switch off" confirmation is about.
     */
    #[Locked]
    public string $turningOff = '';

    public bool $showOffModal = false;

    public function key(): string
    {
        return 'features';
    }

    public function title(): string
    {
        return (string) __('hata::features.title');
    }

    public function navigationIcon(): string
    {
        return 'power';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function navigationSort(): int
    {
        return 32;
    }

    public function permission(): string
    {
        return 'features.view';
    }

    /**
     * No menu item while no feature is declared.
     */
    public function shouldRegisterNavigation(): bool
    {
        return Hata::features()->inspect()['entries'] !== [];
    }

    protected function naturalContentWidth(): string
    {
        // room for the list of categories at the side
        return Hata::features()->getSubNavigationPosition() === SubNavigationPosition::Start ? '5xl' : '3xl';
    }

    /**
     * Switches a feature to the state the click asked for, never to the opposite of what is stored: the page may be out
     * of date. On goes at once; off asks first, as a part of the site goes away.
     */
    public function toggle(string $key, bool $on, SwitchFeature $switchFeature): void
    {
        if (! $on && Hata::features()->has($key) && Hata::features()->active($key)) {
            $this->turningOff = $key;
            $this->showOffModal = true;

            return;
        }

        $this->change($switchFeature, $key, $on);
    }

    public function turnOff(SwitchFeature $switchFeature): void
    {
        $this->showOffModal = false;

        if ($this->turningOff !== '') {
            $this->change($switchFeature, $this->turningOff, false);
        }
    }

    public function render(): View
    {
        $categories = Hata::features()->categories();

        // a tab that is gone (its package was removed) shows everything
        if (! isset($categories[$this->category])) {
            $this->category = '';
        }

        return view('hata::admin.features', [
            'categories' => $categories,
            'open' => $this->category,
            'vertical' => count($categories) > 1 && Hata::features()->getSubNavigationPosition() === SubNavigationPosition::Start,
            'searchable' => array_sum(array_map(fn (array $category): int => count($category['features']), $categories)) > self::SEARCH_ABOVE,
            'editable' => Auth::user()?->can('features.edit') === true,
            'off' => Hata::features()->find($this->turningOff),
        ]);
    }

    /**
     * Stores the change and reloads the page, so the menu is drawn with what follows the feature gone or back.
     */
    private function change(SwitchFeature $switchFeature, string $key, bool $on): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        try {
            $switchFeature->handle($actor, $key, $on);
        } catch (ProtectedActionException $exception) {
            $this->turningOff = '';
            Notification::refused($exception)->send();

            return;
        }

        Notification::make()->title(__($on ? 'hata::features.messages.turned_on' : 'hata::features.messages.turned_off', [
            'feature' => __(Hata::features()->find($key)->label ?? $key),
        ]))->success()->send();

        $this->redirect($this->formUrl().($this->category === '' ? '' : '?'.http_build_query(['category' => $this->category])));
    }
}
