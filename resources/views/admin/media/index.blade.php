@php
    $canManageFolders = auth()->user()->can('manageFolders', Hata\Models\Media::class);
    $canUpload = auth()->user()->can('create', Hata\Models\Media::class);
    $uploaderConfig = $this->uploaderConfig;
@endphp

<x-hata::admin.content
    :width="$this->contentWidth()"
    class="space-y-6"
    x-data="mediaUploader({{ Illuminate\Support\Js::from($uploaderConfig) }})"
    x-on:dragenter.window="dragEnter($event)"
    x-on:dragover.window="dragOver($event)"
    x-on:dragleave.window="dragLeave($event)"
    x-on:drop.window="drop($event)"
    x-on:dragend.window="resetDrag()"
    x-on:keydown.escape.window="mediaDetailsClose.escapeKey($event, $wire)"
    x-init="(() => {
        {{-- Alpine evaluates x-init as `return <expression>`, so statements such as try go inside a function. --}}
        try {
            const stored = localStorage.getItem('media.view');
            if (! new URLSearchParams(window.location.search).has('view') && ['grid', 'list'].includes(stored) && stored !== $wire.view) {
                $wire.set('view', stored);
            }
        } catch (error) {}
        $wire.$watch('view', (value) => { try { localStorage.setItem('media.view', value) } catch (error) {} });
    })()"
>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('hata::media.index.title') }}</flux:heading>
            <flux:subheading>{{ __('hata::media.index.description') }}</flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-hata::admin.content-width-toggle />
            @if ($canUpload)
                <flux:button variant="primary" icon="arrow-up-tray" x-on:click="$refs.uploadInput.click()" data-test="media-upload">
                    {{ __('hata::media.upload.button') }}
                </flux:button>
                <input
                    type="file"
                    multiple
                    x-ref="uploadInput"
                    accept="{{ collect($uploaderConfig['accept'])->map(fn (string $extension): string => '.'.$extension)->implode(',') }}"
                    class="hidden"
                    x-on:change="pick($event.target)"
                />
            @endif
        </div>
    </div>

    @if (auth()->user()->can('settings.edit') && \Hata\Support\Media\MediaDisks::publishes((string) config('hata.media.disk')) && in_array(app(\Hata\Support\Media\DirectServing::class)->state(), ['link_missing', 'unreachable'], true))
        <flux:callout icon="exclamation-triangle" variant="warning" data-test="direct-warning">
            <flux:callout.text>
                {{ __('hata::media.index.direct_warning') }}
                @if (Route::has('admin.pages.media-settings'))
                    <flux:link :href="route('admin.pages.media-settings')" wire:navigate>{{ __('hata::media.index.direct_warning_link') }}</flux:link>
                @endif
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('hata::media.index.search')"
            :aria-label="__('hata::media.index.search')"
            clearable
            class="lg:max-w-xs"
        />

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 lg:flex">
            <flux:select wire:model.live="type" :aria-label="__('hata::media.index.filters.type')" class="lg:w-44">
                <flux:select.option value="">{{ __('hata::media.index.filters.all_types') }}</flux:select.option>
                @foreach (Hata\Enums\MediaKind::cases() as $kind)
                    <flux:select.option :value="$kind->value">{{ __('hata::media.index.types.'.$kind->value) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="month" :aria-label="__('hata::media.index.filters.month')" class="lg:w-48">
                <flux:select.option value="">{{ __('hata::media.index.filters.any_date') }}</flux:select.option>
                @foreach ($this->months as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            {{-- Not wire:model: a select would send the boolean back as a string. --}}
            <flux:select wire:change="$set('unused', $event.target.value === '1')" :aria-label="__('hata::media.index.filters.usage')" class="lg:w-56">
                <flux:select.option value="0" :selected="! $unused">{{ __('hata::media.index.filters.all_files') }}</flux:select.option>
                <flux:select.option value="1" :selected="$unused">{{ __('hata::media.index.filters.unused') }}</flux:select.option>
            </flux:select>
        </div>

        <flux:spacer class="max-lg:hidden" />

        @if ($view === 'grid' && $this->media->isNotEmpty())
            <flux:button
                icon="check-circle"
                :variant="$selecting ? 'filled' : 'outline'"
                wire:click="toggleSelecting"
                :aria-pressed="$selecting ? 'true' : 'false'"
                class="self-start lg:self-auto"
                :tooltip="__('hata::media.bulk.select_keys')"
                data-test="media-select-several"
            >
                {{ $selecting ? __('hata::media.bulk.done_selecting') : __('hata::media.bulk.select_several') }}
            </flux:button>
        @endif

        <flux:button.group :aria-label="__('hata::media.index.views.label')" class="self-start lg:self-auto">
            <flux:button
                icon="squares-2x2"
                :variant="$view === 'grid' ? 'filled' : 'outline'"
                wire:click="$set('view', 'grid')"
                :aria-label="__('hata::media.index.views.grid')"
                :aria-pressed="$view === 'grid' ? 'true' : 'false'"
            />
            <flux:button
                icon="list-bullet"
                :variant="$view === 'list' ? 'filled' : 'outline'"
                wire:click="$set('view', 'list')"
                :aria-label="__('hata::media.index.views.list')"
                :aria-pressed="$view === 'list' ? 'true' : 'false'"
            />
        </flux:button.group>
    </div>

    <div class="flex flex-col gap-6 md:flex-row md:items-start">
        @include('hata::partials.admin.media.folder-tree', [
            'folder' => $folder,
            'folders' => $this->folders,
            'totals' => $this->totals,
            'canManageFolders' => $canManageFolders,
            'expandId' => $expandFolderId,
        ])

        <div class="flex min-w-0 flex-1 flex-col gap-6 xl:flex-row xl:items-start">
        <div class="min-w-0 flex-1 space-y-4" data-media-drag-labels="{{ json_encode($this->dragLabels) }}">
            <div class="flex min-h-8 items-center gap-2 text-sm">
                @include('hata::partials.admin.media.breadcrumb', ['folder' => $folder, 'crumbs' => $this->breadcrumb, 'rootValue' => 'null'])
                <flux:text size="sm" variant="subtle">· {{ trans_choice('hata::media.index.file_count', $this->media->total()) }}</flux:text>

                @if ($this->currentFolder && $canManageFolders)
                    @include('hata::partials.admin.media.folder-menu', ['folderId' => $this->currentFolder->id, 'testId' => 'media-folder-actions'])
                @endif
            </div>

            {{-- Islands: the grid's hot actions render only these (see renderOnly()); every other action renders them with the page.
                 Nothing inside an island may use wire:click, wire:submit or wire:model.live (see triggerImplicitIslandRender()). --}}
            @island(name: 'bulk', always: true)
                @if ($selected !== [])
                    @include('hata::partials.admin.media.bulk-bar', [
                        'count' => count($selected),
                        'canMove' => auth()->user()->can('manageFolders', Hata\Models\Media::class),
                        'folders' => $this->folderList,
                    ])
                @endif
            @endisland

            @if ($canUpload)
                @include('hata::partials.admin.media.upload-tiles')
            @endif

            @php $subfolders = $this->subfolders; @endphp
            @if ($subfolders->isNotEmpty())
                @include('hata::partials.admin.media.subfolders', ['subfolders' => $subfolders, 'canMove' => $canManageFolders])
            @endif

            @island(name: 'files', always: true)
                @php $canMoveFiles = auth()->user()->can('manageFolders', Hata\Models\Media::class); @endphp
                @if ($this->media->isEmpty() && $this->hasSubfolders)
                    <flux:text size="sm" variant="subtle" data-test="media-no-files">{{ __('hata::media.index.subfolders.no_files') }}</flux:text>
                @elseif ($this->media->isEmpty())
                    <x-hata::admin.empty-state
                        icon="photo"
                        :heading="$this->totals['all'] > 0 ? __('hata::media.index.no_results.title') : __('hata::media.index.empty.title')"
                        :description="$this->totals['all'] > 0 ? __('hata::media.index.no_results.description') : __('hata::media.index.empty.description')"
                    />
                @elseif ($view === 'list')
                    <div wire:key="media-list" data-media-area x-on:click="mediaDetailsClose.emptyClick($event, $wire)">
                    @include('hata::partials.admin.media.list', [
                        'media' => $this->media,
                        'selectedId' => $selectedId,
                        'selected' => $selected,
                        'sortBy' => $sortBy,
                        'sortDirection' => $sortDirection,
                        'canMove' => $canMoveFiles,
                    ])
                    </div>
                @else
                    @include('hata::partials.admin.media.grid', [
                        'media' => $this->media,
                        'selectedId' => $selectedId,
                        'selected' => $selected,
                        'selecting' => $selecting,
                        'gridStep' => $this::GRID_STEP,
                        'canShowMore' => $gridLimit < $this::GRID_MAX,
                        'canMove' => $canMoveFiles,
                    ])
                @endif
            @endisland

            {{-- The page links are wire: actions (Flux's), so they stay outside the islands. --}}
            @if ($view === 'list' && $this->media->hasPages())
                <flux:pagination :paginator="$this->media" class="shrink-0" />
            @endif
        </div>

        @island(name: 'details', always: true)
            @if ($this->selectedMedia)
                @include('hata::partials.admin.media.details', [
                    'media' => $this->selectedMedia,
                    'usages' => $this->selectedUsages,
                    'folders' => $this->folderList,
                ])
            @endif
        @endisland
        </div>
    </div>

    @include('hata::partials.admin.media.dialogs')

    @if ($canUpload)
        @include('hata::partials.admin.media.upload-queue', [
            'imageMb' => (int) config('hata.media.limits.image_mb'),
            'documentMb' => (int) config('hata.media.limits.document_mb'),
        ])
    @endif
</x-hata::admin.content>
