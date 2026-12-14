{{--
    The card of a related list on a resource's edit page (Hata\Forms\Components\Relationships\HasManyRepeater::asList()). Receives $field,
    $list (Hata\Livewire\Admin\ResourceFormPage::relatedList()) and $card (the classes of the form's cards).

    The related resource's plural label, its record count and Add (when the user may create), then a table of the
    related records with the related resource's first columns, their cells drawn as its list draws them, the first
    linked to the record's edit page, paged under the field's own page name. Nothing here is part of the form.
--}}
@php
    $relation = $field->relation;
    $records = $list['records'];
    $visibleFrom = fn ($column) => match ($column->visibleFrom) { 'md' => 'max-md:hidden', 'lg' => 'max-lg:hidden', 'xl' => 'max-xl:hidden', '2xl' => 'max-2xl:hidden', default => '' };
@endphp

<div class="{{ $card }}" wire:key="related-{{ $relation }}" data-test="related-{{ $relation }}">
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5">
        <div class="min-w-0">
            <flux:heading level="2">{{ $list['resource']->pluralModelLabel() }}</flux:heading>
            @if ($records->total() > 0)
                <flux:text class="mt-0.5 text-sm tabular-nums">{{ trans_choice('hata::resources.list.count', $records->total()) }}</flux:text>
            @endif
        </div>

        @if ($list['createUrl'] !== null)
            <flux:button size="sm" icon="plus" :href="$list['createUrl']" wire:navigate data-test="related-{{ $relation }}-add">{{ __('hata::resources.related.add') }}</flux:button>
        @endif
    </div>

    @if ($records->isEmpty())
        <div class="p-5">
            <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-6 text-center dark:border-zinc-600" data-test="related-{{ $relation }}-empty">
                <flux:text class="text-sm">{{ __('hata::resources.related.empty') }}</flux:text>
            </div>
        </div>
    @else
        <div class="px-5 pt-2">
            <flux:table :paginate="$records" pagination:class="pb-3">
                <flux:table.columns>
                    @foreach ($list['columns'] as $column)
                        <flux:table.column :align="$column->align" :class="$visibleFrom($column)">{{ \Hata\Support\Translation\VendorTranslations::label($column->label) }}</flux:table.column>
                    @endforeach
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($records as $record)
                        <flux:table.row :key="'related-'.$relation.'-'.$record->getKey()" data-test="related-{{ $relation }}-row-{{ $record->getKey() }}">
                            @foreach ($list['columns'] as $column)
                                @include('hata::partials.admin.lists.column-cell', ['column' => $column, 'record' => $record, 'context' => $list['context'], 'cellUrl' => $loop->first ? $list['rowUrl']($record) : null, 'cellPlaceholder' => '—'])
                            @endforeach
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>
    @endif
</div>
