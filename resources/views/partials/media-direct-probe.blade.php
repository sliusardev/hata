{{--
    The probe config for resources/js/media-direct-probe.js. The settings page (the Media tab, and the old shell until
    it goes) needs it for its "Check again" button even when no check is due (then `auto` is false). Handing out an automatic probe is remembered as an attempt, so the
    next one waits DirectServing::RETRY_MINUTES even if its report never comes. A probe image that can't be written is
    reported at most once an hour and the config skipped.
--}}
@php
    $mediaDirectProbe = null;
    $forceMediaDirectProbe = $forceMediaDirectProbe ?? request()->routeIs('admin.settings.edit', 'admin.pages.media-settings');

    if (auth()->user()?->can('settings.edit')
        && \Hata\Support\Media\MediaDisks::publishes((string) config('hata.media.disk'))
        && \Hata\Support\Media\MediaDisks::publicUrl(\Hata\Support\Media\MediaDisks::PUBLIC) !== null) {
        $directServing = app(\Hata\Support\Media\DirectServing::class);

        $due = $directServing->dueForCheck();

        if ($due || $forceMediaDirectProbe) {
            try {
                $probeSize = $directServing->probeSize();
                $mediaDirectProbe = [
                    'url' => $directServing->probeUrl(),
                    'width' => $probeSize['width'],
                    'height' => $probeSize['height'],
                    'report' => route('admin.media.direct-check'),
                    'csrf' => csrf_token(),
                    'auto' => $due,
                ];

                if ($due) {
                    $directServing->markAttempt();
                }
            } catch (\Throwable $exception) {
                if (\Illuminate\Support\Facades\Cache::add('media-direct-probe-failed', true, 3600)) {
                    report($exception);
                }
            }
        }
    }
@endphp

@if ($mediaDirectProbe !== null)
    <script>window.mediaDirectProbe = {{ \Illuminate\Support\Js::from($mediaDirectProbe) }};</script>
@endif
