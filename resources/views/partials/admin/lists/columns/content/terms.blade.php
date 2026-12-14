@php($terms = $record->terms->where('type', $taxonomy))
<div class="max-w-28 truncate text-sm text-zinc-600 dark:text-zinc-300" data-test="entry-terms-{{ $taxonomy }}-{{ $record->id }}" @if ($terms->isNotEmpty()) title="{{ $terms->pluck('title')->implode(', ') }}" @endif>
    @if ($terms->isEmpty())
        <span class="text-zinc-400">—</span>
    @else
        {{ $terms->pluck('title')->implode(', ') }}
    @endif
</div>
