{{--
    Hata's view of a Contacts block, used when the theme in use has no blocks/contacts view. One tel: link per phone
    line (the address keeps digits and a leading +), a mailto: link, the address and the hours with their line breaks,
    and the map link. Variables: $block, $fields, $body, $position.
--}}
@php
    $phones = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($fields['phones'] ?? '')) ?: [])));
    $email = trim((string) ($fields['email'] ?? ''));
    $address = trim((string) ($fields['address'] ?? ''));
    $hours = trim((string) ($fields['hours'] ?? ''));
    $map = trim((string) ($fields['map_url'] ?? ''));
    $map = preg_match('~^https?://~i', $map) === 1 && Hata\Blocks\MenuLink::isAllowedUrl($map) ? $map : '';
@endphp
<div class="hata-block hata-block-contacts">
    @if ($phones !== [])
        <ul class="hata-block-phones">
            @foreach ($phones as $phone)
                @php($dial = (str_starts_with($phone, '+') ? '+' : '').preg_replace('/\D+/', '', $phone))
                <li>@if ($dial !== '' && $dial !== '+')<a href="tel:{{ $dial }}">{{ $phone }}</a>@else{{ $phone }}@endif</li>
            @endforeach
        </ul>
    @endif

    @if ($email !== '')
        <p class="hata-block-email"><a href="mailto:{{ $email }}">{{ $email }}</a></p>
    @endif

    @if ($address !== '')
        <address class="hata-block-address">{!! nl2br(e($address)) !!}</address>
    @endif

    @if ($hours !== '')
        <p class="hata-block-hours">{!! nl2br(e($hours)) !!}</p>
    @endif

    @if ($map !== '')
        <p class="hata-block-map"><a href="{{ $map }}" rel="noopener">{{ __('hata::blocks.public.map') }}</a></p>
    @endif
</div>
