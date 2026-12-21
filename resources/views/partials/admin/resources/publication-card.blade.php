{{--
    The Publication card of a publishing resource's form (a `Publishable` model; Hata\Livewire\Admin\ResourceFormPage),
    first in the side column, as content's: the status and the date (`publication`), the date in the site's display
    timezone. Only a user who may edit changes them; one who may only create saves a draft, and is told so. The hints
    under the date (scheduled, dated on save) follow the form in the browser (`adminForm`). With an author
    (`Resource::authoredInForm()`), the author select (`publication.author_id`, `authorOptions`: one query), which only
    a user who may edit changes. Collapsible and kept folded or open in the browser, open at first
    (`Resource::collapsibleSideCards()`). Receives $card and $readOnly, and $inModal: true in the header's flyout
    (`Resource::publicationPlacement()` `modal`, partials/admin/resources/side-modal), drawn there without its frame or
    folding, its heading the flyout's.
--}}
@php
    $inModal ??= false;
    $publicationUser = auth()->user();
    $mayPublish = $publicationUser instanceof Hata\Contracts\HataUser && $this->resource->allows('edit', $publicationUser, $this->record);
    $publicationTimezone = (string) config('hata.panel.timezone');
@endphp

<x-hata::admin.collapsible-card
    :heading="__('hata::resources.form.publication.title')"
    :collapsible="! $inModal && $this->resource->collapsibleSideCards()"
    :store-key="$this->collapseStoreKey('publication')"
    :error-keys="array_values(array_filter($errors->keys(), fn (string $errorKey): bool => str_starts_with($errorKey, 'publication.')))"
    :class="$inModal ? null : $card.' p-5'"
    wire:key="publication-card"
    data-test="publication-card"
>
<div class="space-y-5">

    <div>
        <flux:select wire:model="publication.status" :label="__('hata::resources.form.publication.status')" :disabled="$readOnly || ! $mayPublish" data-test="publication-status">
            <flux:select.option value="draft">{{ __('hata::resources.form.publication.draft') }}</flux:select.option>
            <flux:select.option value="published">{{ __('hata::resources.form.publication.published') }}</flux:select.option>
        </flux:select>
        @if (! $mayPublish && ! $readOnly)
            <flux:text class="mt-2 text-xs" data-test="status-locked">{{ __('hata::resources.form.publication.draft_only') }}</flux:text>
        @endif
    </div>

    <div>
        <flux:input type="datetime-local" wire:model="publication.published_at" :label="__('hata::resources.form.publication.date')" :disabled="$readOnly || ! $mayPublish" data-test="publication-date" />
        <flux:text class="mt-2 text-xs">{{ __('hata::resources.form.publication.timezone', ['timezone' => str_replace('_', ' ', $publicationTimezone)]) }}</flux:text>
        @unless ($readOnly)
            <flux:text class="mt-1 text-xs text-sky-700! dark:text-sky-300!" x-show="isScheduled()" x-cloak data-test="scheduled-hint">{{ __('hata::resources.form.publication.scheduled_hint') }}</flux:text>
            <flux:text class="mt-1 text-xs" x-show="publishesNow()" x-cloak>{{ __('hata::resources.form.publication.now_hint') }}</flux:text>
        @endunless
    </div>

    @if ($this->resource->authoredInForm())
        <div>
            <x-hata::admin.searchable-select>
                <flux:select wire:model="publication.author_id" :label="__('hata::content.form.author')" :disabled="$readOnly || ! $mayPublish" data-test="publication-author">
                    <flux:select.option value="">{{ __('hata::content.form.no_author') }}</flux:select.option>
                    @foreach ($this->authorOptions as $authorId => $authorName)
                        <flux:select.option :value="(string) $authorId" wire:key="author-{{ $authorId }}">{{ $authorName }}</flux:select.option>
                    @endforeach
                </flux:select>
            </x-hata::admin.searchable-select>
            <flux:error name="publication.author_id" />
        </div>
    @endif
</div>
</x-hata::admin.collapsible-card>
