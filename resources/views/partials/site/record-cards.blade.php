{{--
    A page of public records as cards (a type's list, a term's page, a resource's list and the records under a
    resource's record), with the links to the other pages.
    Receives $records, a paginator of records with their image loaded: content entries, or, with $recordsResource
    (their Resource), a resource's records with their publicImage. Optional $previousLabel and $nextLabel name the
    page links (by default "Newer" and "Older"). Makes no query.
--}}
@if ($records->isEmpty())
    <p class="mt-8 text-zinc-500 dark:text-zinc-400" data-test="list-empty">{{ __('hata::content.public.list_empty') }}</p>
@else
    <ul class="mt-8 grid gap-8 sm:grid-cols-2" data-test="record-cards">
        @foreach ($records as $record)
            @if (isset($recordsResource))
                @include('hata::partials.site.card', ['url' => $record->publicUrl(), 'title' => $recordsResource->getRecordTitle($record), 'image' => $record->publicImage])
            @else
                @include('hata::partials.site.card', [
                    'url' => $record->url(),
                    'title' => $record->title,
                    'image' => $record->type()->supports('image') ? $record->image : null,
                    'date' => $record->published_at,
                    'text' => $record->type()->supports('excerpt') ? $record->excerpt : null,
                ])
            @endif
        @endforeach
    </ul>

    @include('hata::partials.site.pagination', ['records' => $records])
@endif
