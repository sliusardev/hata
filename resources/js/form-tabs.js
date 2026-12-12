/**
 * The tabs of a form (partials/admin/forms/tabs.blade.php): which tab is open (`open`, set by the bar's buttons in
 * <x-hata::admin.tabs>), with no request. On load it opens the tab the address names (`?<queryKey>=<id>`) when the
 * tabs keep it there, else the active one, and writes a switch back with `history.replaceState`. After a failed save
 * (`record-form-invalid`, dispatched once Livewire has morphed the page) it opens the first tab whose panel carries
 * errors (`data-tab-errors`); nested tabs do the same in their own panel, so the first error ends up shown before
 * `adminForm` scrolls to it. The state lives on this root, which a Livewire morph keeps.
 */
export default function formTabs({ ids, active, queryKey }) {
    return {
        open: active,

        init() {
            if (!queryKey) {
                return;
            }

            const wanted = new URL(window.location.href).searchParams.get(queryKey);

            if (ids.includes(wanted)) {
                this.open = wanted;
            }

            this.$watch('open', (id) => {
                const url = new URL(window.location.href);
                url.searchParams.set(queryKey, id);
                window.history.replaceState(window.history.state, '', url);
            });
        },

        openFirstError() {
            const panel = Array.from(this.$refs.panels?.children ?? []).find((element) => Number(element.dataset.tabErrors) > 0);

            if (panel) {
                this.open = panel.dataset.tabId;
            }
        },
    };
}
