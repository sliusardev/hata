{{--
    The trackers of a public page, printed at the end of @hataHead: what may load, the banner and one script that asks
    and loads (resources/js/consent.js). Nothing at all without a tracker. The same for every visitor.
--}}
@php($analytics = app(Hata\Analytics\SiteAnalytics::class))
@php($trackers = $analytics->trackers())
@if ($trackers !== [])
    @php($data = $analytics->data($trackers))
    <script type="application/json" data-hata-trackers>{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
    @if ($data['ask'])
        <template data-hata-consent-banner>{!! $analytics->banner() !!}</template>
    @endif
    {{-- an event sent before the module runs waits here --}}
    <script>window.hataTrack=window.hataTrack||function(n,d){(window.hataTrack.q=window.hataTrack.q||[]).push([n,d])};</script>
    @hataAssets(['resources/js/consent.js'])
@endif
