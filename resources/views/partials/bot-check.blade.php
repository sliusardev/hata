{{--
    The widget of the check for robots (Hata\Security\Turnstile::widget()), inside a <form>. Receives $script and $options.
    Drawn by its own few lines rather than by Cloudflare's scan of the page, which runs once: after wire:navigate the page
    has a new box and the script is there already.
--}}
<div data-hata-bot-check="{{ json_encode($options) }}" style="min-height: 65px" wire:ignore></div>
<noscript>{{ __('hata::security.bot_check.no_script') }}</noscript>
<script>
    (() => {
        const draw = (box) => {
            // wire:navigate, or a form redrawn, may have taken the box away while the script was on its way
            if (box.hataDrawn || ! box.isConnected) return;
            box.replaceChildren();
            box.hataDrawn = window.turnstile.render(box, {
                ...JSON.parse(box.dataset.hataBotCheck),
                theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                // the wide one needs 300 pixels
                size: box.clientWidth > 0 && box.clientWidth < 300 ? 'compact' : 'flexible',
                callback: (answer) => box.dispatchEvent(new CustomEvent('hata-bot-check', { bubbles: true, detail: answer })),
            }) ?? true;
        };

        // Cloudflare's script is asked for once a box is there to be seen
        const load = (box) => {
            // once wire:navigate is done with the page: until then it is dark whatever the visitor chose
            if (window.turnstile) return void setTimeout(() => draw(box));

            let script = document.querySelector('script[data-hata-bot-check-api]');

            if (! script) {
                script = document.createElement('script');
                script.src = @js($script);
                script.async = true;
                script.dataset.hataBotCheckApi = '';
                document.head.append(script);
            }

            script.addEventListener('load', () => draw(box));
        };

        if (! window.hataBotCheckReset) {
            window.hataBotCheckReset = true;

            const reset = (place) => place.querySelectorAll('[data-hata-bot-check]').forEach((box) => box.hataDrawn && window.turnstile.reset(box.hataDrawn));

            // Back may bring the page as it was left, with an answer that was used already
            window.addEventListener('pageshow', (event) => event.persisted && reset(document));
            // a form sent without a new page says that its answer is used up
            document.addEventListener('hata-bot-check-reset', (event) => reset(event.target));
        }

        // a box in a closed dialog, or far down the page, waits. The dialog or the form is watched: a box low in a dialog's
        // own scroll would be drawn only as the buyer reaches the button.
        document.querySelectorAll('[data-hata-bot-check]').forEach((box) => {
            if (box.hataWatched) return;
            box.hataWatched = true;
            if (! window.IntersectionObserver) return load(box);

            new IntersectionObserver((entries, observer) => {
                if (! entries.some((entry) => entry.isIntersecting)) return;
                observer.disconnect();
                load(box);
            }, { rootMargin: '200px' }).observe(box.closest('dialog') ?? box.closest('form') ?? box);
        });
    })();
</script>
