{{--
    Hata's view of a Contacts block, used when the theme in use has no blocks/contacts view. The fields arrive checked
    (ContactsBlock::present): each phone with its label and tel: link, the e-mail and the map link only when valid, the
    address and the hours with their line breaks. Variables: $block, $fields, $body, $position.
--}}
<div class="hata-block hata-block-contacts">
    @if ($fields['phones'] !== [])
        <ul class="hata-block-phones">
            @foreach ($fields['phones'] as $phone)
                <li>@if ($phone['href'] !== null)<a href="{{ $phone['href'] }}">{{ $phone['label'] }}</a>@else{{ $phone['label'] }}@endif</li>
            @endforeach
        </ul>
    @endif

    @if ($fields['email'] !== null)
        <p class="hata-block-email"><a href="mailto:{{ $fields['email'] }}">{{ $fields['email'] }}</a></p>
    @endif

    @if ($fields['address'] !== null)
        <address class="hata-block-address">{!! nl2br(e($fields['address'])) !!}</address>
    @endif

    @if ($fields['hours'] !== null)
        <p class="hata-block-hours">{!! nl2br(e($fields['hours'])) !!}</p>
    @endif

    @if ($fields['map_url'] !== null)
        <p class="hata-block-map"><a href="{{ $fields['map_url'] }}" rel="noopener">{{ __('hata::blocks.public.map') }}</a></p>
    @endif
</div>
