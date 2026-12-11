{{--
    The trail from a list to the page: each step a link, the last one (the page itself) plain.
    Receives $breadcrumbs, a list of ['label' => string, 'url' => string|null]. Makes no query.
--}}
@if (count($breadcrumbs) > 1)
    <nav aria-label="{{ __('hata::content.public.breadcrumbs') }}" class="mb-6 text-sm text-zinc-500 dark:text-zinc-400" data-test="breadcrumbs">
        <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
            @foreach ($breadcrumbs as $crumb)
                <li class="flex items-center gap-x-2">
                    @if (! $loop->first)
                        <span aria-hidden="true">/</span>
                    @endif
                    @if ($crumb['url'] !== null)
                        <a href="{{ $crumb['url'] }}" class="hover:text-zinc-900 hover:underline dark:hover:text-white">{{ $crumb['label'] }}</a>
                    @else
                        <span aria-current="page" class="text-zinc-700 dark:text-zinc-200">{{ $crumb['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
