{{--
    Hata's view of a Slider block, used when the theme in use has no blocks/slider view: the slides as a plain list,
    no script (a theme brings its own slider). Each slide: its image (a Media record or null), title, text and link
    (url and label, or null). A slide with none of them (a row added and left empty, or one whose file is gone and
    which has nothing else) is skipped, and with no slide left nothing is printed. Variables: $block, $fields, $body,
    $position.
--}}
@php
    $slides = array_filter(
        $fields['slides'] ?? [],
        fn (array $slide): bool => ($slide['image'] ?? null) !== null || filled($slide['title'] ?? null) || filled($slide['text'] ?? null) || ($slide['link'] ?? null) !== null,
    );
@endphp
@if ($slides !== [])
    <div class="hata-block hata-block-slider">
        <ul class="hata-block-slides">
            @foreach ($slides as $slide)
                <li class="hata-block-slide">
                    @if ($slide['image'])
                        <img class="hata-block-slide-image" src="{{ $slide['image']->url() }}" alt="{{ $slide['image']->altFor(app()->getLocale()) }}" @if ($slide['image']->width && $slide['image']->height) width="{{ $slide['image']->width }}" height="{{ $slide['image']->height }}" @endif loading="lazy" decoding="async" />
                    @endif

                    @if (filled($slide['title']))
                        <p class="hata-block-slide-title">{{ $slide['title'] }}</p>
                    @endif

                    @if (filled($slide['text']))
                        <p class="hata-block-slide-text">{!! nl2br(e($slide['text'])) !!}</p>
                    @endif

                    @if ($slide['link'])
                        <a class="hata-block-slide-link" href="{{ $slide['link']['url'] }}">{{ $slide['link']['label'] }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
