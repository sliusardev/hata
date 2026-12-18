{{--
    Before the page is painted: the folded or open state each persisted card (<x-hata::admin.collapsible-card> with a
    `storeKey`) keeps in localStorage, applied to its body, button and chevron (which follows `aria-expanded`), so a kept
    state never flashes the server's default. A card holding an error stays open. Alpine reads the same keys when it
    starts. No request.
--}}
<script>
    (() => {
        for (const card of document.querySelectorAll('[data-collapse-key]:not([data-errored])')) {
            let kept = null;
            try { kept = localStorage.getItem(card.dataset.collapseKey) } catch (error) { return }
            if (kept === null) { continue }
            const open = kept === '1';
            const body = document.getElementById(card.dataset.collapseBody);
            if (body) { body.style.display = open ? '' : 'none' }
            card.querySelector('[data-test="card-toggle"]')?.setAttribute('aria-expanded', open ? 'true' : 'false');
            card.dataset.collapsed = open ? 'false' : 'true';
        }
    })();
</script>
