{{--
    The links to the previous and the next page of a public list (a type's, a term's, a resource's).
    Receives $records, a paginator; $previousLabel and $nextLabel (by default "Newer" and "Older", for lists newest
    first). Makes no query.
--}}
@if ($records->previousPageUrl() !== null || $records->hasMorePages())
    <nav class="mt-10 flex items-center justify-between gap-4 text-sm" aria-label="{{ __('hata::content.public.pages') }}" data-test="list-pages">
        <span>
            @if ($records->previousPageUrl() !== null)
                <a href="{{ $records->previousPageUrl() }}" rel="prev" class="rounded-lg border border-zinc-200 px-3 py-1.5 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">← {{ $previousLabel ?? __('hata::content.public.newer') }}</a>
            @endif
        </span>
        <span>
            @if ($records->hasMorePages())
                <a href="{{ $records->nextPageUrl() }}" rel="next" class="rounded-lg border border-zinc-200 px-3 py-1.5 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">{{ $nextLabel ?? __('hata::content.public.older') }} →</a>
            @endif
        </span>
    </nav>
@endif
