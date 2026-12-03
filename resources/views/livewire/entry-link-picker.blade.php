<?php

use Hata\Models\Entry;
use Hata\Support\Content\ContentType;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The dialog of a record form that chooses the record a link leads to (a menu item's, a slide's). One per form, a
 * component of its own so typing in its search renders only the dialog. Opened by the `choose-link-entry` event
 * (`target`: the link's form path, `locale`: the form's language); it lists live records of the active routable
 * types the user may see, in that language, searched by title, and answers with the browser event
 * `link-entry-chosen` (`target`, `group`), which the link editor of that target applies to its form. The group is
 * checked again when the form is saved.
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

    public string $search = '';

    #[On('choose-link-entry')]
    public function choose(string $target, string $locale): void
    {
        abort_if(! app(ContentLocales::class)->has($locale) || preg_match('/^[A-Za-z0-9_.-]{1,200}$/', $target) !== 1, 404);

        $this->target = $target;
        $this->locale = $locale;
        $this->search = '';
        $this->open = true;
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
     * Live records of those types in the language, by title. One query while the dialog is open.
     *
     * @return Collection<int, Entry>
     */
    #[Computed]
    public function candidates(): Collection
    {
        if (! $this->open || $this->locale === '' || $this->types === []) {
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

    public function pick(int $id): void
    {
        $entry = Entry::query()->whereIn('type', array_keys($this->types))->where('locale', $this->locale)->find($id);

        if (! $this->open || $entry === null) {
            return;
        }

        $this->dispatch('link-entry-chosen', target: $this->target, group: $entry->entry_group_id);
        $this->reset('open', 'search');
    }
}; ?>

<div>
    <flux:modal wire:model.self="open" class="w-full max-w-lg" data-test="link-entry-modal">
        <div class="space-y-5">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('hata::content.form.link.choose_title') }}</flux:heading>
                <flux:text>{{ __('hata::content.form.link.choose_description', ['language' => app(Hata\Support\Localization\ContentLocales::class)->language($locale !== '' ? $locale : 'en')->native]) }}</flux:text>
            </div>

            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('hata::content.form.link.search')" clearable data-test="link-entry-search" />

            <div class="max-h-80 space-y-1 overflow-y-auto" wire:loading.class="opacity-60">
                @forelse ($this->candidates->take($this::LIMIT) as $candidate)
                    @php($candidateState = $candidate->state())
                    <button type="button" wire:key="link-entry-{{ $candidate->id }}" wire:click="pick({{ $candidate->id }})" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-start hover:bg-zinc-100 dark:hover:bg-white/10" data-test="link-entry-{{ $candidate->id }}">
                        <span @class(['size-2 shrink-0 rounded-full', 'bg-green-500' => $candidateState === Hata\Enums\EntryState::Published, 'bg-amber-400' => $candidateState !== Hata\Enums\EntryState::Published]) title="{{ __('hata::content.list.state.'.strtolower($candidateState->name)) }}"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $candidate->title }}</span>
                            <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">/{{ $candidate->path }}</span>
                        </span>
                        <flux:badge size="sm" class="shrink-0">{{ $this->types[$candidate->type]->label() }}</flux:badge>
                    </button>
                @empty
                    <flux:text class="px-3 py-6 text-center text-sm">{{ $search === '' ? __('hata::content.form.link.none') : __('hata::content.form.link.not_found') }}</flux:text>
                @endforelse
            </div>

            @if ($this->candidates->count() > $this::LIMIT)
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
