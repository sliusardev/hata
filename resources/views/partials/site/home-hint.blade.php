{{-- The strip over the home page without a public home record, for a user who may edit the home page. Receives $hint ('fill' or 'unpublished') and $hintUrl (the home page's form in this language). --}}
@if ($hint)
    <x-hata::site.strip test="home-hint" modifier="home-hint">
        <p class="font-semibold">
            {{ $hint === 'fill' ? __('hata::content.public.home.fill') : __('hata::content.public.home.unpublished') }}
        </p>
        @if ($hintUrl ?? null)
            <a href="{{ $hintUrl }}" class="font-medium underline underline-offset-2">{{ __('hata::content.public.home.open') }}</a>
        @endif
    </x-hata::site.strip>
@endif
