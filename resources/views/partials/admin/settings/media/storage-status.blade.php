{{--
    Site settings → Media (a Placeholder of MediaSettingsPage, under "Where new files are stored"): while the saved
    storage is this server, whether the web server serves the files itself, with "Create the storage link" or "Check
    again" (the probe's result refreshes it, `media-direct-checked`); and how many files are not where new ones go,
    linked to the move page.
--}}
@php
    $otherDisk = $this->filesOnOtherDisk;
    $publishes = Hata\Support\Media\MediaDisks::publishes((string) config('hata.media.disk'));
    $directState = $publishes ? $this->directState : null;
@endphp
<div class="space-y-4">
    @if ($publishes)
        <div class="flex flex-wrap items-center gap-3" x-data="{ checking: false }" x-on:media-direct-checked.window="$wire.$refresh()" data-test="direct-status-{{ $directState }}">
            <flux:text @class(['max-w-prose', 'text-amber-600 dark:text-amber-400' => in_array($directState, ['link_missing', 'unreachable'], true)])>{{ __('hata::site_settings.media.storage.direct.'.$directState, ['url' => app(Hata\Support\Media\DirectServing::class)->probeUrl()]) }}</flux:text>

            @if ($directState === 'link_missing')
                <flux:button type="button" size="sm" wire:click="createStorageLink" data-test="create-storage-link">{{ __('hata::site_settings.media.storage.direct.create_link') }}</flux:button>
            @elseif ($directState !== 'direct')
                <flux:button type="button" size="sm" x-bind:disabled="checking" x-on:click="checking = true; Promise.resolve(window.checkMediaDirect?.(true)).finally(() => checking = false)" data-test="check-direct">{{ __('hata::site_settings.media.storage.direct.check_again') }}</flux:button>
            @endif
        </div>
    @endif

    @if ($otherDisk > 0)
        <flux:callout icon="information-circle" variant="secondary" data-test="files-on-other-disk">
            <flux:callout.text>
                {{ trans_choice('hata::site_settings.media.storage.other_disk', $otherDisk, ['count' => $otherDisk]) }}
                @if (Route::has('admin.pages.media-move') && auth()->user()?->can('moveToDisk', Hata\Models\Media::class))
                    <flux:link :href="route('admin.pages.media-move')" wire:navigate data-test="move-files-link">{{ __('hata::site_settings.media.storage.move_link', ['storage' => __('hata::site_settings.media.storage.'.config('hata.media.disk'))]) }}</flux:link>
                @endif
            </flux:callout.text>
        </flux:callout>
    @endif
</div>
