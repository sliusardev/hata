{{--
    The Publication card of a publishing resource's form (a `Publishable` model; Hata\Livewire\Admin\ResourceFormPage),
    first in the side column, as content's: the status and the date (`publication`), the date in the site's display
    timezone. Only a user who may edit changes them; one who may only create saves a draft, and is told so. The hints
    under the date (scheduled, dated on save) follow the form in the browser (`adminForm`). Receives $card and
    $readOnly; reads nothing.
--}}
@php
    $publicationUser = auth()->user();
    $mayPublish = $publicationUser instanceof Hata\Contracts\HataUser && $this->resource->allows('edit', $publicationUser, $this->record);
    $publicationTimezone = (string) config('hata.panel.timezone');
@endphp

<div class="{{ $card }} space-y-5 p-5" data-test="publication-card">
    <flux:heading level="2">{{ __('hata::resources.form.publication.title') }}</flux:heading>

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
</div>
