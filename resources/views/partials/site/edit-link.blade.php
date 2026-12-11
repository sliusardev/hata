{{--
    The small Edit link beside a public page's title, for an editor on a page that is not a preview (a preview has it
    in its strip). Receives $editUrl (null: nothing) and $preview. Makes no query.
--}}
@if ($editUrl !== null && ! $preview)
    <a href="{{ $editUrl }}" class="mt-2 shrink-0 rounded-md border border-zinc-200 px-2 py-1 text-xs text-zinc-600 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">{{ __('hata::content.public.edit') }}</a>
@endif
