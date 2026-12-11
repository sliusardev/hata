<?php

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Blocks\MenuLink;
use Hata\Forms\Components\Link;
use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\PublicResourceRecords;
use Hata\Support\Resources\ResourceSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The dialog of a record form that chooses the record a link leads to (a menu item's, a slide's). One per form, a
 * component of its own so typing in its search renders only the dialog. Opened by the `choose-link-entry` event
 * (`target`: the link's form path, `locale`: the form's language, `kind`: `entry` (the default) or `record`, and for
 * `record` the `resource` to start at). For `entry` it lists live records of the active routable types the user may
 * see; for `record` the live records with an address of a resource with public pages the user may view
 * (`Link::linkableResources()`, a select when there are several); both in that language (a resource without
 * translations: all its records), searched by title, and it answers with the browser event `link-entry-chosen`
 * (`target`, and `group`, or `resource` and `record`), which the link editor of that target applies to its form. The
 * choice is checked again when the form is saved.
 */
new class extends Component {
    /**
     * How many candidates the dialog lists; one more is asked for, to say that there are more.
     */
    public const int LIMIT = 20;

    public bool $open = false;

    #[Locked]
    public string $target = '';

    #[Locked]
    public string $locale = '';

    #[Locked]
    public string $kind = MenuLink::KIND_ENTRY;

    public string $resourceKey = '';

    public string $search = '';

    #[On('choose-link-entry')]
    public function choose(string $target, string $locale, string $kind = MenuLink::KIND_ENTRY, string $resource = ''): void
    {
        abort_if(! app(ContentLocales::class)->has($locale) || preg_match('/^[A-Za-z0-9_.-]{1,200}$/', $target) !== 1, 404);

        $this->target = $target;
        $this->locale = $locale;
        $this->kind = $kind === MenuLink::KIND_RECORD ? MenuLink::KIND_RECORD : MenuLink::KIND_ENTRY;
        $this->resourceKey = isset($this->resources[$resource]) ? $resource : (string) array_key_first($this->resources);
        $this->search = '';
        $this->open = true;
    }

    public function updatedResourceKey(): void
    {
        if (! isset($this->resources[$this->resourceKey])) {
            $this->resourceKey = (string) array_key_first($this->resources);
        }

        $this->search = '';
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 100);
    }

    /**
     * The active routable types the user may list, by key.
     *
     * @return array<string, ContentType>
     */
    #[Computed]
    public function types(): array
    {
        $types = [];

        foreach (app(ContentTypes::class)->routable() as $type) {
            if (Auth::user()?->can('viewAny', [Entry::class, $type->key()])) {
                $types[$type->key()] = $type;
            }
        }

        return $types;
    }

    /**
     * The resources with public pages the user may view, by key, in the order they registered. In memory.
     *
     * @return array<string, Resource>
     */
    #[Computed]
    public function resources(): array
    {
        $user = Auth::user();

        return $user instanceof HataUser
            ? array_filter(Link::linkableResources(), fn (Resource $resource): bool => $resource->allows('view', $user))
            : [];
    }

    /**
     * Live records of those types in the language, by title. One query while the dialog is open.
     *
     * @return Collection<int, Entry>
     */
    #[Computed]
    public function candidates(): Collection
    {
        if (! $this->open || $this->locale === '' || $this->kind !== MenuLink::KIND_ENTRY || $this->types === []) {
            return collect();
        }

        return Entry::query()
            ->whereIn('type', array_keys($this->types))
            ->where('locale', $this->locale)
            ->search($this->search)
            ->orderBy('title')
            ->orderBy('id')
            ->limit(self::LIMIT + 1)
            ->get(['id', 'entry_group_id', 'type', 'locale', 'title', 'path', 'status', 'published_at']);
    }

    /**
     * Live records of the chosen resource with an address, in the language, by title (by key without a title
     * column), a search narrowing them (`ResourceSearch`). One query while the dialog is open.
     *
     * @return Collection<int, Model>
     */
    #[Computed]
    public function records(): Collection
    {
        $resource = $this->resources[$this->resourceKey] ?? null;

        if (! $this->open || $this->locale === '' || $this->kind !== MenuLink::KIND_RECORD || $resource === null) {
            return collect();
        }

        $query = $this->recordQuery($resource);
        $model = $query->getModel();
        $title = $resource->recordTitleAttribute();
        $term = trim($this->search);

        if ($term !== '') {
            ResourceSearch::narrow($query, $term, $title);
        }

        if ($title !== null) {
            $query->orderBy($model->qualifyColumn($title));
        }

        return $query->orderBy($model->getQualifiedKeyName())->limit(self::LIMIT + 1)->get();
    }

    public function pick(int $id): void
    {
        $entry = Entry::query()->whereIn('type', array_keys($this->types))->where('locale', $this->locale)->find($id);

        if (! $this->open || $this->kind !== MenuLink::KIND_ENTRY || $entry === null) {
            return;
        }

        $this->dispatch('link-entry-chosen', target: $this->target, group: $entry->entry_group_id);
        $this->reset('open', 'search');
    }

    public function pickRecord(string $key): void
    {
        $resource = $this->resources[$this->resourceKey] ?? null;

        if (! $this->open || $this->kind !== MenuLink::KIND_RECORD || $resource === null || preg_match('/^[A-Za-z0-9_-]{1,64}$/', $key) !== 1) {
            return;
        }

        $record = $this->recordQuery($resource)->whereKey($key)->first();

        if ($record === null) {
            return;
        }

        $this->dispatch('link-entry-chosen', target: $this->target, resource: $resource->key(), record: $record->getKey());
        $this->reset('open', 'search');
    }

    /**
     * The resource's live records (its `getEloquentQuery()`) with an address, in the dialog's language when it has
     * translations.
     *
     * @return Builder<Model>
     */
    private function recordQuery(Resource $resource): Builder
    {
        $query = PublicResourceRecords::withAddress($resource->getEloquentQuery());

        return $resource->isTranslatable() ? $query->where($query->getModel()->qualifyColumn('locale'), $this->locale) : $query;
    }
}; ?>

<div>
    <flux:modal wire:model.self="open" class="w-full max-w-lg" data-test="link-entry-modal">
        <div class="space-y-5">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('hata::content.form.link.choose_title') }}</flux:heading>
                <flux:text>{{ __('hata::content.form.link.choose_description', ['language' => app(Hata\Support\Localization\ContentLocales::class)->language($locale !== '' ? $locale : 'en')->native]) }}</flux:text>
            </div>

            @if ($kind === Hata\Blocks\MenuLink::KIND_RECORD && count($this->resources) > 1)
                <flux:select wire:model.live="resourceKey" :label="__('hata::content.form.link.resource')" data-test="link-record-resource">
                    @foreach ($this->resources as $key => $linkable)
                        <flux:select.option :value="$key">{{ $linkable->pluralModelLabel() }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('hata::content.form.link.search')" clearable data-test="link-entry-search" />

            @php
                $isRecord = $kind === Hata\Blocks\MenuLink::KIND_RECORD;
                $linkResource = $isRecord ? ($this->resources[$resourceKey] ?? null) : null;
                $found = $isRecord ? $this->records : $this->candidates;
            @endphp

            <div class="max-h-80 space-y-1 overflow-y-auto" wire:loading.class="opacity-60">
                @forelse ($found->take($this::LIMIT) as $candidate)
                    @if ($isRecord)
                        @php
                            $candidateState = $linkResource->publishes() && method_exists($candidate, 'state') ? $candidate->state() : Hata\Enums\EntryState::Published;
                            $candidateUrl = $linkResource->getPublicUrl($candidate, $locale);
                        @endphp
                        <button type="button" wire:key="link-record-{{ $resourceKey }}-{{ $candidate->getKey() }}" wire:click="pickRecord(@js((string) $candidate->getKey()))" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-start hover:bg-zinc-100 dark:hover:bg-white/10" data-test="link-record-{{ $candidate->getKey() }}">
                            <span @class(['size-2 shrink-0 rounded-full', 'bg-green-500' => $candidateState === Hata\Enums\EntryState::Published, 'bg-amber-400' => $candidateState !== Hata\Enums\EntryState::Published]) title="{{ __('hata::content.list.state.'.strtolower($candidateState->name)) }}"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $linkResource->getRecordTitle($candidate) }}</span>
                                @if ($candidateUrl !== null)
                                    <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">{{ parse_url($candidateUrl, PHP_URL_PATH) ?: '/' }}</span>
                                @endif
                            </span>
                            <flux:badge size="sm" class="shrink-0">{{ $linkResource->modelLabel() }}</flux:badge>
                        </button>
                    @else
                        @php($candidateState = $candidate->state())
                        <button type="button" wire:key="link-entry-{{ $candidate->id }}" wire:click="pick({{ $candidate->id }})" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-start hover:bg-zinc-100 dark:hover:bg-white/10" data-test="link-entry-{{ $candidate->id }}">
                            <span @class(['size-2 shrink-0 rounded-full', 'bg-green-500' => $candidateState === Hata\Enums\EntryState::Published, 'bg-amber-400' => $candidateState !== Hata\Enums\EntryState::Published]) title="{{ __('hata::content.list.state.'.strtolower($candidateState->name)) }}"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $candidate->title }}</span>
                                <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">/{{ $candidate->path }}</span>
                            </span>
                            <flux:badge size="sm" class="shrink-0">{{ $this->types[$candidate->type]->label() }}</flux:badge>
                        </button>
                    @endif
                @empty
                    <flux:text class="px-3 py-6 text-center text-sm">{{ $search === '' ? __('hata::content.form.link.none') : __('hata::content.form.link.not_found') }}</flux:text>
                @endforelse
            </div>

            @if ($found->count() > $this::LIMIT)
                <flux:text class="text-xs" data-test="link-entry-more">{{ __('hata::content.form.link.more', ['count' => $this::LIMIT]) }}</flux:text>
            @endif

            <div class="flex justify-end">
                <flux:modal.close>
                    <flux:button variant="outline">{{ __('hata::common.actions.cancel') }}</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
