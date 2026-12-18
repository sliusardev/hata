<?php

namespace Hata\Livewire\Admin\Settings;

use Hata\Actions\Settings\SetContentTypeActive;
use Hata\Content\ContentType;
use Hata\Content\Types\HomeType;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Entry;
use Hata\Notifications\Notification;
use Hata\Pages\SettingsPage;
use Hata\Support\Content\ContentTypes;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The Content types tab of Site settings (`/admin/settings/content-types`, `admin.pages.content-types-settings`): every
 * registered content type with a switch, in two lists (the types whose records are pages of the site, then the block
 * types). A change applies at once, without Save: switching a type on stores it, switching one off asks first (its
 * pages leave the site, nothing is deleted). Each change is `SetContentTypeActive`, followed by a reload so the
 * sidebar shows the type's item gone or back. A page of the settings cluster with a view of its own and no form.
 *
 * Cost: on the page's own requests, one grouped query for the record counts (the trash included).
 *
 * @property-read list<array{type: ContentType, active: bool, count: int, taxonomies: list<string>}> $contentTypeRows
 */
final class ContentTypesSettingsPage extends SettingsPage
{
    /**
     * The content type the "switch off" confirmation is about.
     */
    #[Locked]
    public string $contentTypeOff = '';

    public bool $showContentTypeModal = false;

    public function title(): string
    {
        return (string) __('hata::site_settings.content.heading');
    }

    public function navigationIcon(): string
    {
        return 'squares-2x2';
    }

    public function navigationSort(): int
    {
        return 30;
    }

    /**
     * Every registered content type except taxonomies (they go on and off with the type they classify, and are named
     * under it) and the home page's (on while `hata.content.home` names it), whether it is on and how many records it holds.
     *
     * @return list<array{type: ContentType, active: bool, count: int, taxonomies: list<string>}>
     */
    #[Computed]
    public function contentTypeRows(): array
    {
        $types = app(ContentTypes::class);
        $counts = Entry::withTrashed()->toBase()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');

        return array_values(array_map(fn (ContentType $type): array => [
            'type' => $type,
            'active' => $types->isActive($type->key()),
            'count' => (int) ($counts[$type->key()] ?? 0),
            'taxonomies' => array_values(array_map(fn (ContentType $taxonomy): string => $taxonomy->pluralModelLabel(), $types->taxonomiesOf($type->key()))),
        ], array_filter($types->all(), fn (ContentType $type): bool => ! $type->isTaxonomy() && ! $type instanceof HomeType)));
    }

    /**
     * Switches a type on at once; switching one off asks first, as its pages leave the site.
     */
    public function toggleContentType(string $key, SetContentTypeActive $setContentTypeActive): void
    {
        if (app(ContentTypes::class)->isActive($key)) {
            $this->contentTypeOff = $key;
            $this->showContentTypeModal = true;

            return;
        }

        $this->changeContentType($setContentTypeActive, $key, true);
    }

    public function turnOffContentType(SetContentTypeActive $setContentTypeActive): void
    {
        $this->showContentTypeModal = false;

        if ($this->contentTypeOff !== '') {
            $this->changeContentType($setContentTypeActive, $this->contentTypeOff, false);
        }
    }

    public function render(): View
    {
        return view('hata::admin.settings.content-types');
    }

    /**
     * Stores the change and reloads the page, so the sidebar is rendered with the type's item gone or back.
     */
    private function changeContentType(SetContentTypeActive $setContentTypeActive, string $key, bool $active): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        try {
            $setContentTypeActive->handle($actor, $key, $active);
        } catch (ProtectedActionException $exception) {
            $this->contentTypeOff = '';
            unset($this->contentTypeRows);
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title(__($active ? 'hata::site_settings.content.messages.turned_on' : 'hata::site_settings.content.messages.turned_off', [
            'type' => app(ContentTypes::class)->get($key)->pluralModelLabel(),
        ]))->success()->send();

        $this->redirectRoute('admin.pages.content-types-settings');
    }
}
