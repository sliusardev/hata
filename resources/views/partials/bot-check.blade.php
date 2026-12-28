{{--
    The widget of the check for robots (Hata\Security\Turnstile::widget()), inside a <form>. Receives $script and $options.
    Drawn by its own few lines rather than by Cloudflare's scan of the page, which runs once: after wire:navigate the page
    has a new box and the script is there already.
--}}
<div data-hata-bot-check="{{ json_encode($options) }}" style="min-height: 65px" wire:ignore></div>
<noscript>{{ __('hata::security.bot_check.no_script') }}</noscript>
<script>
    (() => {
        const draw = () => document.querySelectorAll('[data-hata-bot-check]').forEach((box) => {
            if (box.hataDrawn) return;
            box.replaceChildren();
            box.hataDrawn = window.turnstile.render(box, {
                ...JSON.parse(box.dataset.hataBotCheck),
                theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                // the wide one needs 300 pixels
                size: box.clientWidth > 0 && box.clientWidth < 300 ? 'compact' : 'flexible',
                callback: (answer) => box.dispatchEvent(new CustomEvent('hata-bot-check', { bubbles: true, detail: answer })),
            }) ?? true;
        });

        // Back may bring the page as it was left, with an answer that was used already
        if (! window.hataBotCheckReset) {
            window.hataBotCheckReset = true;
            window.addEventListener('pageshow', (event) => event.persisted && document.querySelectorAll('[data-hata-bot-check]').forEach((box) => box.hataDrawn && window.turnstile.reset(box.hataDrawn)));
        }

        // once wire:navigate is done with the page: until then it is dark whatever the visitor chose
        if (window.turnstile) return void setTimeout(draw);

        let script = document.querySelector('script[data-hata-bot-check-api]');

        if (! script) {
            script = document.createElement('script');
            script.src = @js($script);
            script.async = true;
            script.dataset.hataBotCheckApi = '';
            document.head.append(script);
        }

        script.addEventListener('load', draw);
    })();
</script>
