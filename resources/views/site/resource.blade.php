{{--
    A record of a resource with public pages on the public site: its title.
    Receives $record (the site's model), $resource (its Resource) and $preview (shown only to an editor: a draft, a
    scheduled record, or a page of a language that is switched off).
--}}
@extends('hata::layouts.site', [
    // Kept for a site whose overridden layouts/site still prints the old variables (the 0.3 line).
    'pageTitle' => app(Hata\Support\Seo\PageMeta::class)->title(),
    'noindex' => $preview,
])

@section('content')
    <article>
        <h1 class="text-3xl font-semibold leading-tight tracking-tight text-zinc-900 dark:text-white sm:text-4xl">{{ $resource->getRecordTitle($record) }}</h1>
    </article>
@endsection
