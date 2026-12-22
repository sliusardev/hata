{{--
    The banner that asks before trackers load; a theme draws its own as consent.blade.php. Receives $text and
    $privacyUrl (null for none). It is printed in a <template> and shown by resources/js/consent.js, which needs the
    attributes data-hata-consent-accept and data-hata-consent-refuse on two buttons. Both answers look the same on purpose.
    It carries its own style, since a theme brings its own CSS; the --hata-consent-* variables, set on :root, change it.
    Without them it follows the page's color-scheme.
--}}
<style>
    .hata-consent {
        --_ink: var(--hata-consent-ink, #18181b);
        --_paper: var(--hata-consent-paper, #fff);
        --_line: var(--hata-consent-line, #d4d4d8);
        position: fixed; inset: auto 0 0; z-index: 2147482000; box-sizing: border-box; max-height: 100vh; overflow: auto;
        padding: 16px max(16px, env(safe-area-inset-right)) max(16px, env(safe-area-inset-bottom)) max(16px, env(safe-area-inset-left));
        border-top: 1px solid var(--_line); background: var(--_paper); color: var(--_ink);
        font: 15px/1.5 var(--hata-consent-font, inherit); text-align: start;
    }
    @supports (color: light-dark(#000, #fff)) {
        .hata-consent {
            --_ink: var(--hata-consent-ink, light-dark(#18181b, #f4f4f5));
            --_paper: var(--hata-consent-paper, light-dark(#fff, #18181b));
            --_line: var(--hata-consent-line, light-dark(#d4d4d8, #52525b));
        }
    }
    .hata-consent__inner { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px 24px; max-width: 72rem; margin: 0 auto; }
    .hata-consent__text { flex: 999 1 20rem; margin: 0; color: inherit; font-size: inherit; }
    .hata-consent__text a { color: inherit; text-decoration: underline; }
    .hata-consent__answers { display: flex; flex: 1 0 min(20rem, 100%); gap: 12px; }
    .hata-consent__button {
        flex: 1 1 0; min-height: 44px; margin: 0; padding: 8px 16px; cursor: pointer;
        border: 1px solid var(--hata-consent-button, var(--_ink)); border-radius: var(--hata-consent-radius, 8px);
        background: var(--hata-consent-button, var(--_ink)); color: var(--hata-consent-button-ink, var(--_paper));
        font: inherit; font-weight: 600;
    }
    .hata-consent__button:hover { opacity: .88; }
    .hata-consent :is(a, button):focus-visible { outline: 2px solid var(--_ink); outline-offset: 2px; }
    @media print { .hata-consent { display: none; } }
</style>
<div class="hata-consent__inner">
    <p class="hata-consent__text">
        {{ $text }}
        @if ($privacyUrl !== null)
            <a href="{{ $privacyUrl }}">{{ __('hata::analytics.privacy') }}</a>
        @endif
    </p>
    <div class="hata-consent__answers">
        <button type="button" class="hata-consent__button" data-hata-consent-refuse>{{ __('hata::analytics.refuse') }}</button>
        <button type="button" class="hata-consent__button" data-hata-consent-accept>{{ __('hata::analytics.accept') }}</button>
    </div>
</div>
