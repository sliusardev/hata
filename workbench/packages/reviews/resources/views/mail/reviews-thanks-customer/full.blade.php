<x-hata::mail.frame :heading="$subject">
    <p style="margin:0;white-space:pre-line;">{{ $intro }}</p>
    @isset($review)
        <x-hata::mail.panel>
            <x-hata::mail.rows :rows="[__('acme-reviews::outgoing.author') => $review->author, __('acme-reviews::outgoing.rating') => $review->rating]" />
        </x-hata::mail.panel>
    @endisset
    @if ($url !== null)
        <x-hata::mail.button :url="$url">{{ __('hata::inbox.mail.open') }}</x-hata::mail.button>
    @endif
    @if ($outro !== '')
        <p style="margin:16px 0 0;white-space:pre-line;">{{ $outro }}</p>
    @endif
</x-hata::mail.frame>
