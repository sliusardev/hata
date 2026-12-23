{{--
    Details panel of the media library (screen 1, right).
    Expects: $media (the open file, with uploader and usages loaded), $folders (rows of folder + depth).
--}}
@php
    $canEdit = auth()->user()->can('update', $media);
    $locales = (array) config('hata.panel.interface_locales');
    $primaryLocale = \Hata\Models\Media::primaryAltLocale();
    $translationLocales = array_diff_key($locales, [$primaryLocale => true]);
    $primaryAlt = $media->altFor($primaryLocale, fallback: false);
    $translationsFilled = count(array_filter(
        array_keys($translationLocales),
        fn (string $locale): bool => trim($media->altFor($locale, fallback: false)) !== '',
    ));
    $translationErrors = collect(array_keys($translationLocales))
        ->contains(fn (string $locale): bool => $errors->has('details.alt.'.$locale));
    $uploaded = $media->created_at?->tz(config('hata.panel.timezone'))->isoFormat('LL');
    $convertedFrom = $media->convertedFrom();
    $folderPaths = [];
    $stack = [];

    foreach ($folders as $row) {
        $stack = array_slice($stack, 0, $row['depth']);
        $stack[] = $row['folder']->name;
        $folderPaths[$row['folder']->id] = implode(' / ', $stack);
    }
@endphp

<aside
    aria-label="{{ __('hata::media.details.heading') }}"
    class="w-full shrink-0 overflow-hidden rounded-xl border border-zinc-200 bg-white xl:w-80 2xl:w-96 dark:border-white/10 dark:bg-zinc-900"
    wire:key="media-details-{{ $media->id }}"
    data-media-details
    data-test="media-details"
>
    <div class="flex items-center justify-between border-b border-zinc-200 py-2 ps-4 pe-2 dark:border-white/10">
        <flux:heading size="sm" level="2">{{ __('hata::media.details.heading') }}</flux:heading>
        <flux:button size="sm" variant="ghost" icon="x-mark" x-on:click="$wire.closeDetails(true)" :aria-label="__('hata::media.details.close')" />
    </div>

    <div class="flex aspect-[3/2] items-center justify-center bg-zinc-100 dark:bg-white/5">
        <a
            href="{{ $media->url() }}"
            target="_blank"
            rel="noopener"
            title="{{ __('hata::media.details.open') }}"
            class="flex size-full cursor-zoom-in items-center justify-center focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent"
            data-test="media-details-preview"
        >
            <span class="sr-only">{{ __('hata::media.details.open') }}</span>
            @if ($thumbUrl = $media->thumbUrl())
                <img src="{{ $thumbUrl }}" alt="{{ $media->altFor(app()->getLocale()) }}" class="size-full object-contain" />
            @else
                <span class="flex flex-col items-center gap-2 text-zinc-400 dark:text-zinc-500">
                    <flux:icon :name="$media->kind->icon()" variant="outline" class="size-12" />
                    <span class="text-xs font-semibold tracking-wide text-zinc-500 dark:text-zinc-400">{{ $media->extension() }}</span>
                </span>
            @endif
        </a>
    </div>

    {{-- Not wire:submit (see the page's islands); the guard stands in for its protection against a second submit. --}}
    <form x-data="{ saving: false }" x-on:submit.prevent="if (! saving) { saving = true; $wire.saveDetails().finally(() => { saving = false }) }">
        <div class="space-y-5 p-4">
            <div>
                <div class="text-sm font-semibold break-all text-zinc-800 dark:text-white">{{ $media->name }}</div>
                <dl class="mt-1.5 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-[13px] text-zinc-700 dark:text-zinc-300">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('hata::media.details.type') }}</dt>
                    <dd>{{ $convertedFrom ? __('hata::media.details.type_converted', ['type' => $media->extension(), 'original' => $convertedFrom]) : $media->extension() }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('hata::media.details.size') }}</dt>
                    <dd>{{ implode(' · ', array_filter([$media->humanSize(), $media->width && $media->height ? $media->width.' × '.$media->height : null])) }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('hata::media.details.uploaded') }}</dt>
                    <dd>{{ $media->uploader ? __('hata::media.details.uploaded_by', ['date' => $uploaded, 'name' => $media->uploader->name]) : $uploaded }}</dd>
                </dl>

                @if ($media->savedBytes() !== null)
                    <div class="mt-3 flex items-center gap-2 rounded-lg bg-green-50 px-2.5 py-2 text-[13px] text-green-800 dark:bg-green-400/10 dark:text-green-300">
                        <flux:icon name="check" variant="micro" class="shrink-0" />
                        <span>{{ __('hata::media.details.optimized', [
                            'before' => Hata\Models\Media::formatBytes((int) $media->original_size),
                            'after' => $media->humanSize(),
                            'percent' => $media->savedPercent(),
                        ]) }}</span>
                    </div>
                @elseif (in_array($media->optimize_failure, ['too_large', 'unreadable'], true))
                    <div class="mt-3 flex items-center gap-2 rounded-lg bg-amber-50 px-2.5 py-2 text-[13px] text-amber-800 dark:bg-amber-400/10 dark:text-amber-300">
                        <flux:icon name="exclamation-triangle" variant="micro" class="shrink-0" />
                        <span>{{ $media->optimize_failure === 'too_large' ? __('hata::media.details.not_optimized') : __('hata::media.details.unreadable') }}</span>
                    </div>
                @endif
            </div>

            <flux:select wire:model="details.folder_id" :label="__('hata::media.details.folder')" :disabled="! $canEdit">
                <flux:select.option value="">{{ __('hata::media.index.folders.none') }}</flux:select.option>
                @foreach ($folderPaths as $id => $path)
                    <flux:select.option :value="$id" wire:key="details-folder-{{ $id }}">{{ $path }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="space-y-2">
                <flux:label for="alt-{{ $primaryLocale }}">
                    {{ __('hata::media.details.alt') }}@if (count($locales) > 1) ({{ $locales[$primaryLocale] }})@endif
                </flux:label>
                <flux:textarea
                    id="alt-{{ $primaryLocale }}"
                    wire:model="details.alt.{{ $primaryLocale }}"
                    rows="2"
                    :disabled="! $canEdit"
                />
                <flux:error name="details.alt.{{ $primaryLocale }}" />
                <flux:text size="sm">{{ __('hata::media.details.alt_hint') }}</flux:text>

                @if ($translationLocales !== [])
                    <div
                        x-data="{
                            open: @js($translationErrors),
                            locales: @js(array_keys($translationLocales)),
                            get filled() { return this.locales.filter((locale) => String($wire.details.alt?.[locale] ?? '').trim() !== '').length },
                        }"
                        data-test="alt-translations"
                    >
                        <button
                            type="button"
                            x-on:click="open = ! open"
                            x-bind:aria-expanded="open ? 'true' : 'false'"
                            aria-controls="alt-translations"
                            class="flex w-full items-center gap-1.5 rounded-md py-1 text-start text-sm text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white"
                        >
                            <flux:icon.chevron-right variant="micro" class="transition-transform" x-bind:class="open && 'rotate-90'" />
                            <span>{{ __('hata::media.details.translations') }}</span>
                            <span class="text-zinc-400 dark:text-zinc-500">·</span>
                            <span
                                class="text-zinc-500 dark:text-zinc-400"
                                x-text="@js(__('hata::media.details.translations_filled', ['filled' => '__FILLED__', 'total' => count($translationLocales)])).replace('__FILLED__', filled)"
                            >{{ __('hata::media.details.translations_filled', ['filled' => $translationsFilled, 'total' => count($translationLocales)]) }}</span>
                        </button>

                        <div id="alt-translations" x-show="open" x-cloak class="mt-2 space-y-3 border-s border-zinc-200 ps-3 dark:border-white/10">
                            <flux:text size="sm">{{ __('hata::media.details.translations_hint') }}</flux:text>
                            @foreach ($translationLocales as $locale => $language)
                                <div wire:key="alt-field-{{ $locale }}" class="space-y-1">
                                    <flux:label for="alt-{{ $locale }}">{{ $language }}</flux:label>
                                    <flux:textarea
                                        id="alt-{{ $locale }}"
                                        wire:model="details.alt.{{ $locale }}"
                                        rows="2"
                                        :placeholder="$primaryAlt"
                                        :disabled="! $canEdit"
                                    />
                                    <flux:error name="details.alt.{{ $locale }}" />
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <flux:input wire:model="details.title" :label="__('hata::media.details.title')" :disabled="! $canEdit" />

            <div class="space-y-1.5">
                <flux:label>{{ __('hata::media.details.usage') }}</flux:label>
                @forelse ($usages as $usage)
                    @php($usageUrl = $usage->url(auth()->user()))
                    <div class="text-[13px] text-zinc-700 dark:text-zinc-300" wire:key="usage-{{ $usage->id }}">
                        @if ($usageUrl !== null)
                            <a href="{{ $usageUrl }}" class="underline underline-offset-2 hover:text-zinc-900 dark:hover:text-white" wire:navigate>{{ $usage->label() }}</a>
                        @else
                            {{ $usage->label() }}
                        @endif
                    </div>
                @empty
                    <div><flux:badge size="sm" color="amber">{{ __('hata::media.index.nowhere') }}</flux:badge></div>
                @endforelse
                @if ($media->usages_count > $usages->count())
                    <div class="text-[13px] text-zinc-500" data-test="media-usages-more">{{ trans_choice('hata::media.details.usage_more', $media->usages_count - $usages->count()) }}</div>
                @endif
            </div>

            {{-- copyText() (resources/js/copy-text.js) copies over HTTPS and plain HTTP; only when the browser refuses is the link selected with a hint. --}}
            <div
                class="flex gap-2"
                x-data="{
                    url: @js($media->appUrl()),
                    copy() {
                        copyText(this.url).then((copied) => (copied ? this.copied() : this.selectInstead()));
                    },
                    copied() {
                        window.Hata.notify({ title: @js(__('hata::media.details.copied')), status: 'success' });
                    },
                    selectInstead() {
                        const field = this.$root.querySelector('input');
                        field?.focus();
                        field?.select();
                        window.Hata.notify({ title: @js(__('hata::media.details.copy_failed')), status: 'danger' });
                    },
                }"
            >
                <flux:input size="sm" readonly :value="$media->appUrl()" :aria-label="__('hata::media.details.url')" class="min-w-0 flex-1" x-on:focus="$event.target.select()" />
                <flux:button size="sm" icon="link" x-on:click="copy()" data-test="media-details-copy">{{ __('hata::media.details.copy') }}</flux:button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 border-t border-zinc-200 bg-zinc-50 px-4 py-3 dark:border-white/10 dark:bg-white/5">
            @if ($canEdit)
                <flux:button type="submit" variant="primary" size="sm" x-bind:disabled="saving" data-test="media-details-save">{{ __('hata::common.actions.save') }}</flux:button>
            @endif
            <flux:button size="sm" icon="arrow-top-right-on-square" :href="$media->url()" target="_blank" rel="noopener" :aria-label="__('hata::media.details.open')" :tooltip="__('hata::media.details.open')" data-test="media-details-open" />
            <flux:button size="sm" icon="arrow-down-tray" :href="$media->appUrl().'?download=1'" :aria-label="__('hata::media.details.download')" :tooltip="__('hata::media.details.download')" />
            @if ($canEdit)
                <input
                    type="file"
                    x-ref="replaceInput"
                    accept="{{ collect(Hata\Support\Media\MediaTypes::ALLOWED)->filter(fn (array $type): bool => $type['kind'] === $media->kind)->keys()->map(fn (string $extension): string => '.'.$extension)->implode(',') }}"
                    class="hidden"
                    x-on:change="replaceFile($event.target)"
                />
                <span x-show="replacing" x-cloak role="status" class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('hata::media.replace.working') }}</span>
            @endif
            <flux:spacer />
            <x-hata::admin.row-actions :label="__('hata::media.details.actions')" data-test="media-details-actions">
                @if ($canEdit && $media->offersEditing())
                    <flux:menu.item icon="scissors" :href="route('admin.media.crop', $media)" wire:navigate data-test="media-details-crop">
                        {{ __('hata::media.details.crop') }}
                    </flux:menu.item>
                @endif
                @if ($canEdit)
                    <flux:menu.item icon="arrow-path" x-on:click="$refs.replaceInput.click()" x-bind:disabled="replacing" data-test="media-details-replace">
                        {{ __('hata::media.details.replace') }}
                    </flux:menu.item>
                    @if ($media->original_path)
                        <flux:menu.item icon="arrow-uturn-left" x-on:click="$wire.confirmRestore()" data-test="media-details-restore">
                            {{ __('hata::media.details.restore') }}
                        </flux:menu.item>
                    @endif
                @endif
                @can('delete', $media)
                    @if ($canEdit)
                        <flux:menu.separator />
                    @endif
                    <flux:menu.item variant="danger" icon="trash" x-on:click="$wire.confirmDelete({{ $media->id }})" data-test="media-details-delete">
                        {{ __('hata::common.actions.delete') }}
                    </flux:menu.item>
                @endcan
            </x-hata::admin.row-actions>
        </div>
    </form>
</aside>
