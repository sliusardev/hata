{{-- A block's type on the Blocks list: the type's label, from the registry. --}}
<span class="text-sm text-zinc-700 dark:text-zinc-300" data-test="block-type-{{ $record->id }}">{{ $record->type()->modelLabel() }}</span>
