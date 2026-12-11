{{--
    A record of a resource with public pages on the public site: the trail to it, its title, picture and description,
    the fields its resource makes public, its children in the tree and the records filed under it.
    Receives $record (the site's model), $resource (its Resource), $fields (rows from DisplayFields), $breadcrumbs,
    $ancestors, $children (with their publicImage), $records (a paginator, or null) and $recordsResource, $image (a
    Media or null), $preview, $languageOff and $editUrl (null without the resource's edit). Makes no query.
--}}
@extends('hata::layouts.site', [
    // Kept for a site whose overridden layouts/site still prints the old variables (the 0.3 line).
    'pageTitle' => app(Hata\Support\Seo\PageMeta::class)->title(),
    'noindex' => app(Hata\Support\Seo\PageMeta::class)->isNoindex(),
])

@section('strip')
    @include('hata::partials.site.preview-strip', [
        'state' => method_exists($record, 'state') ? $record->state() : null,
        'publishedAt' => $record->getAttribute('published_at'),
    ])
@endsection

@section('content')
    <article>
        @include('hata::partials.site.breadcrumbs')

        <header class="flex items-start justify-between gap-4">
            <h1 class="text-3xl font-semibold leading-tight tracking-tight text-zinc-900 dark:text-white sm:text-4xl">{{ $resource->getRecordTitle($record) }}</h1>

            @if ($editUrl !== null && ! $preview)
                <a href="{{ $editUrl }}" class="mt-2 shrink-0 rounded-md border border-zinc-200 px-2 py-1 text-xs text-zinc-600 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">{{ __('hata::content.public.edit') }}</a>
            @endif
        </header>

        @if ($image !== null)
            <img
                src="{{ $image->url() }}"
                @if ($image->width !== null && $image->height !== null)
                    width="{{ $image->width }}"
                    height="{{ $image->height }}"
                @endif
                alt="{{ $image->altFor(app()->getLocale()) }}"
                class="mt-8 h-auto w-full rounded-xl"
            >
        @endif

        @if ($fields !== [])
            <dl class="mt-8 space-y-6" data-test="resource-fields">
                @foreach ($fields as $field)
                    <div data-test="field-{{ $field['name'] }}">
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">{{ $field['label'] }}</dt>
                        <dd class="mt-1 text-zinc-800 dark:text-zinc-200">
                            @include('hata::partials.site.field-value', ['field' => $field])
                        </dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if ($children->isNotEmpty())
            <section class="mt-12" data-test="resource-children">
                <h2 class="text-xl font-semibold text-zinc-900 dark:text-white">{{ $resource->pluralModelLabel() }}</h2>
                <ul class="mt-6 grid gap-8 sm:grid-cols-2">
                    @foreach ($children as $child)
                        @include('hata::partials.site.card', ['url' => $child->publicUrl(), 'title' => $resource->getRecordTitle($child), 'image' => $child->publicImage])
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($records !== null && $recordsResource !== null && $records->isNotEmpty())
            <section class="mt-12" data-test="resource-records">
                <h2 class="text-xl font-semibold text-zinc-900 dark:text-white">{{ $recordsResource->pluralModelLabel() }}</h2>

                @include('hata::partials.site.record-cards', ['records' => $records, 'previousLabel' => __('hata::content.public.previous'), 'nextLabel' => __('hata::content.public.next')])
            </section>
        @endif
    </article>
@endsection
