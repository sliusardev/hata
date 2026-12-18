<?php

use Hata\Notifications\Notification;
use Hata\Actions\Resources\LinkTranslation;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Panels\Concerns\InteractsWithPanel;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Database\NullsLast;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourceSearch;
use Hata\Support\Resources\SharedDifferences;
use Hata\Support\Resources\TranslationGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The dialog of a resource record's edit form that chooses an existing record as its translation in one language: the
 * resource's records in that language outside the record's group, within its `recordQuery()`, newest first, found by
 * the search index when the model is `Searchable`, else by the title column. A record that already has translations
 * is listed with their languages ("already linked to UK, PL") and, chosen, leaves them alone for this group (decision
 * 63, as in Polylang: only the chosen record moves). A component of its own, so typing in its search renders only the
 * dialog. Opened by the `choose-translation` event (`locale`); when the chosen record has translations, or linking
 * would change its shared values, the dialog says so before a second click; after linking it tells the page with
 * `translations-changed`. Closed, it runs no query.
 */
new class extends Component {
    use InteractsWithPanel;

    /**
     * How many candidates the dialog lists; one more is asked for, to say that there are more.
     */
    public const int LIMIT = 20;

    #[Locked]
    public string $resourceKey = '';

    #[Locked]
    public int $recordId = 0;

    public bool $open = false;

    #[Locked]
    public string $locale = '';

    public string $search = '';

    /**
     * The record's translation group, read when the dialog opens, so the list needs no read of the record.
     */
    #[Locked]
    public string $group = '';

    /**
     * A candidate that has translations or whose shared values linking would change, waiting for a second click.
     */
    #[Locked]
    public int $confirmingId = 0;

    public function mount(string $resourceKey, int $recordId): void
    {
        $this->resourceKey = $resourceKey;
        $this->recordId = $recordId;
    }

    #[Computed]
    public function resource(): Resource
    {
        return app(Resources::class)->find($this->resourceKey) ?? abort(404);
    }

    /**
     * The record the dialog chooses a translation for, within the resource's base query.
     */
    #[Computed]
    public function record(): Model
    {
        return $this->resource->recordQuery()->whereKey($this->recordId)->first() ?? abort(404);
    }

    /**
     * Opens the dialog for a switched-on language the record's group lacks (in the trash too).
     */
    #[On('choose-translation')]
    public function choose(string $locale): void
    {
        $this->authorizeLink();

        $record = $this->record;
        $column = TranslationGroup::column($record);
        $taken = $record->newQueryWithoutScopes()
            ->where($column, $record->getAttribute($column))
            ->where('locale', $locale)
            ->exists();

        abort_if(! app(ContentLocales::class)->isActive($locale) || $taken, 404);

        $this->locale = $locale;
        $this->group = (string) $record->getAttribute($column);
        $this->search = '';
        $this->confirmingId = 0;
        $this->open = true;
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 100);
        $this->confirmingId = 0;
    }

    /**
     * Records of the resource in the chosen language, outside the record's group, within its base query, newest first (by
     * the creation date where the model keeps timestamps, then by the key), a search narrowing them in the same
     * order. One query while the dialog is open.
     *
     * @return Collection<int, Model>
     */
    #[Computed]
    public function candidates(): Collection
    {
        if (! $this->open || $this->locale === '') {
            return collect();
        }

        $model = $this->resource->newModel();
        $query = $this->candidateQuery();
        $term = trim($this->search);

        if ($term !== '') {
            ResourceSearch::narrow($query, $term, $this->resource->recordTitleAttribute());
        }

        if ($this->createdAtColumn !== null) {
            // Rows without a date last on every database (PostgreSQL would put NULLs first in a descending order).
            NullsLast::orderByDesc($query, $model->qualifyColumn($this->createdAtColumn));
        }

        return $query->orderByDesc($model->getQualifiedKeyName())->limit(self::LIMIT + 1)->get();
    }

    /**
     * The languages of the other records in each listed candidate's group (trashed ones counted), by candidate key:
     * one query for the shown candidates, none when the list is empty.
     *
     * @return array<int|string, list<string>>
     */
    #[Computed]
    public function linkedLanguages(): array
    {
        $candidates = $this->candidates->take(self::LIMIT);

        if ($candidates->isEmpty()) {
            return [];
        }

        $model = $this->resource->newModel();
        $column = TranslationGroup::column($model);
        $byGroup = [];

        foreach ($model->newQueryWithoutScopes()->whereIn($column, $candidates->map(fn (Model $candidate): mixed => $candidate->getAttribute($column))->unique()->values()->all())->get([$model->getKeyName(), $column, 'locale']) as $row) {
            $byGroup[(string) $row->getAttribute($column)][] = [$row->getKey(), (string) $row->getAttribute('locale')];
        }

        $languages = [];

        foreach ($candidates as $candidate) {
            $others = array_filter($byGroup[(string) $candidate->getAttribute($column)] ?? [], fn (array $row): bool => $row[0] !== $candidate->getKey());
            $languages[$candidate->getKey()] = array_values(array_map(fn (array $row): string => $row[1], $others));
        }

        return $languages;
    }

    /**
     * The creation date column the candidates are ordered and dated by, or null when the model keeps no timestamps.
     */
    #[Computed]
    public function createdAtColumn(): ?string
    {
        $model = $this->resource->newModel();

        return $model->usesTimestamps() ? $model->getCreatedAtColumn() : null;
    }

    /**
     * The shared values linking the candidate would change, as the confirmation shows them (a file's name and
     * thumbnail, an option's label, a related record's title; `SharedDifferences::forDialog()`).
     *
     * @return list<array{label: string, from: array{text: string, thumb: string|null}, to: array{text: string, thumb: string|null}}>
     */
    public function differences(Model $candidate): array
    {
        return SharedDifferences::forDialog($this->resource, $this->record, $candidate);
    }

    /**
     * Links the record at once, or first names the shared values it would take from the group.
     */
    public function pick(int $id, LinkTranslation $linkTranslation): void
    {
        $this->authorizeLink();

        // Only a candidate of the open dialog: in its switched-on language, alone in its group, within the base query.
        abort_if(! $this->open || $this->locale === '' || ! app(ContentLocales::class)->isActive($this->locale), 404);

        $resource = $this->resource;
        $other = $this->candidateQuery()->whereKey($id)->first() ?? abort(404);

        if ($this->confirmingId !== $id && ($this->groupHasOthers($other) || $resource->sharedDifferences($this->record, $other) !== [])) {
            $this->confirmingId = $id;

            return;
        }

        try {
            $linkTranslation->handle($this->user(), $resource, $this->record, $other);
        } catch (ProtectedActionException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
            $this->confirmingId = 0;
            unset($this->candidates);

            return;
        }

        $this->reset('open', 'search', 'confirmingId');
        unset($this->record, $this->candidates);

        Notification::make()->title(__('hata::resources.translations.linked', ['title' => $resource->getRecordTitle($other)]))->success()->send();

        $this->dispatch('translations-changed');
    }

    /**
     * The records the dialog may link: the resource's base query, in the chosen language, outside the record's group.
     *
     * @return Builder<Model>
     */
    private function candidateQuery(): Builder
    {
        $model = $this->resource->newModel();
        $column = TranslationGroup::column($model);

        return $this->resource->recordQuery()
            ->where($model->qualifyColumn('locale'), $this->locale)
            ->where($model->qualifyColumn($column), '!=', $this->group);
    }

    /**
     * Whether the candidate has other records in its group (trashed ones counted), which linking makes it leave.
     */
    private function groupHasOthers(Model $other): bool
    {
        $column = TranslationGroup::column($other);

        return $other->newQueryWithoutScopes()
            ->where($column, $other->getAttribute($column))
            ->whereKeyNot($other->getKey())
            ->exists();
    }

    private function authorizeLink(): void
    {
        abort_unless($this->resource->isTranslatable() && $this->resource->allows('edit', $this->user(), $this->record), 403);
    }

    private function user(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }
}; ?>

@php
    $resource = $this->resource;
    $chosenLanguage = $locale !== '' ? app(Hata\Support\Localization\ContentLocales::class)->language($locale) : null;
    $createdAt = $this->createdAtColumn;
    $timezone = (string) config('hata.panel.timezone');
@endphp

<div>
    <flux:modal wire:model.self="open" class="w-full max-w-lg" data-test="link-modal">
        <div class="space-y-5">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('hata::resources.translations.choose_title', ['language' => $chosenLanguage?->native ?? '']) }}</flux:heading>
                <flux:text>{{ __('hata::resources.translations.choose_description') }}</flux:text>
            </div>

            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('hata::resources.translations.search')" clearable data-test="link-search" />

            <div class="max-h-80 space-y-1 overflow-y-auto" wire:loading.class="opacity-60">
                @forelse ($this->candidates->take($this::LIMIT) as $candidate)
                    @php
                        $candidateKey = $candidate->getKey();
                        $published = ! $resource->publishes() || $candidate->state() === Hata\Enums\EntryState::Published;
                        $created = $createdAt !== null ? $candidate->getAttribute($createdAt) : null;
                        $linkedTo = mb_strtoupper(implode(', ', $this->linkedLanguages[$candidateKey] ?? []));
                    @endphp
                    <div wire:key="link-candidate-{{ $candidateKey }}">
                        <button type="button" wire:click="pick({{ $candidateKey }})" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-start hover:bg-zinc-100 dark:hover:bg-white/10" data-test="link-candidate-{{ $candidateKey }}">
                            @if ($resource->publishes())
                                <span @class(['size-2 shrink-0 rounded-full', 'bg-green-500' => $published, 'bg-amber-400' => ! $published]) title="{{ __('hata::content.list.state.'.strtolower($candidate->state()->name)) }}"></span>
                            @endif
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-zinc-900 dark:text-white" title="{{ $resource->getRecordTitle($candidate) }}">{{ $resource->getRecordTitle($candidate) }}</span>
                                @if ($created instanceof DateTimeInterface || $linkedTo !== '')
                                    <span class="flex flex-wrap gap-x-2 text-xs text-zinc-500 dark:text-zinc-400">
                                        @if ($created instanceof DateTimeInterface)
                                            <time datetime="{{ $created->format(DATE_ATOM) }}" class="tabular-nums" data-test="link-candidate-date">{{ Illuminate\Support\Facades\Date::instance($created)->tz($timezone)->locale(app()->getLocale())->isoFormat('ll') }}</time>
                                        @endif
                                        @if ($linkedTo !== '')
                                            <span data-test="link-candidate-linked">{{ __('hata::resources.translations.linked_to', ['languages' => $linkedTo]) }}</span>
                                        @endif
                                    </span>
                                @endif
                            </span>
                            <flux:icon.link variant="micro" class="shrink-0 text-zinc-400" />
                        </button>

                        @if ($confirmingId === $candidateKey)
                            <div class="mx-3 mb-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200" data-test="link-confirm">
                                @php($differences = $this->differences($candidate))
                                @if ($linkedTo !== '')
                                    <p data-test="link-leaves">{{ __('hata::resources.translations.leaves', ['languages' => $linkedTo]) }}</p>
                                @endif
                                @if ($differences !== [])
                                <p @class(['mt-2' => $linkedTo !== ''])>{{ __('hata::resources.translations.differences') }}</p>
                                <ul class="mt-2 space-y-1" data-test="link-differences">
                                    @foreach ($differences as $difference)
                                        <li class="flex flex-wrap items-center gap-x-1.5 gap-y-1">
                                            <span class="font-medium">{{ $difference['label'] }}:</span>
                                            @foreach (['from', 'to'] as $side)
                                                @if ($side === 'to')
                                                    <span aria-hidden="true">→</span>
                                                @endif
                                                <span @class(['inline-flex min-w-0 items-center gap-1.5', 'line-through opacity-70' => $side === 'from', 'font-medium' => $side === 'to']) data-test="link-difference-{{ $side }}">
                                                    @if ($difference[$side]['thumb'] !== null)
                                                        <img src="{{ $difference[$side]['thumb'] }}" alt="" class="size-6 shrink-0 rounded object-cover" />
                                                    @endif
                                                    <span class="break-words">{{ $difference[$side]['text'] }}</span>
                                                </span>
                                            @endforeach
                                        </li>
                                    @endforeach
                                </ul>
                                @endif
                                <div class="mt-3 flex gap-2">
                                    <flux:button size="xs" variant="primary" wire:click="pick({{ $candidateKey }})" data-test="link-confirm-button">{{ __('hata::resources.translations.link') }}</flux:button>
                                </div>
                            </div>
                        @endif
                    </div>
                @empty
                    @if ($search !== '')
                        <flux:text class="px-3 py-6 text-center text-sm" data-test="link-empty">{{ __('hata::resources.translations.not_found') }}</flux:text>
                    @else
                        <div class="flex flex-col items-center gap-2 px-3 py-6 text-center" data-test="link-empty">
                            <flux:icon.language class="size-6 text-zinc-400 dark:text-zinc-500" />
                            <flux:text class="text-sm">{{ __('hata::resources.translations.choose_none', ['language' => $chosenLanguage?->native ?? '']) }}</flux:text>
                        </div>
                    @endif
                @endforelse
            </div>

            @if ($this->candidates->count() > $this::LIMIT)
                <flux:text class="text-xs" data-test="link-more">{{ __('hata::resources.translations.more', ['count' => $this::LIMIT]) }}</flux:text>
            @endif

            <div class="flex justify-end">
                <flux:modal.close>
                    <flux:button variant="outline">{{ __('hata::common.actions.cancel') }}</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
