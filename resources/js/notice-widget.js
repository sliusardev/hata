/**
 * A dismissible notice (Hata\Widgets\NoticeWidget, partials/admin/widgets/notice). The browser remembers a dismissal
 * in localStorage under the notice's key (`data-notice-key`: the widget's key and a hash of its text); a remembered
 * notice carries `data-hata-hidden`, which hides it, its grid cell, and a grid or widget area left empty
 * (resources/css/app.css). The inline script of the view sets it before the first paint; this component sets it on
 * start and on dismissal, and puts it back into every Livewire morph of the notice (a reactive dashboard filter, a poll), which would
 * otherwise drop an attribute the server never wrote.
 */
export function isDismissed(key) {
    try {
        return Boolean(key) && localStorage.getItem(key) !== null;
    } catch {
        return false;
    }
}

export default function hataNotice() {
    let stop = null;

    return {
        init() {
            // the inline script hides it before the first paint; a notice added later (a morph, a navigation) is hidden here
            if (isDismissed(this.$root.dataset.noticeKey)) {
                this.$root.setAttribute('data-hata-hidden', '');
            }

            stop = window.Livewire?.hook('morph', ({ el, toEl }) => {
                if (el === this.$root && isDismissed(toEl.dataset.noticeKey)) {
                    toEl.setAttribute('data-hata-hidden', '');
                }
            });
        },

        destroy() {
            stop?.();
        },

        dismiss() {
            try {
                localStorage.setItem(this.$root.dataset.noticeKey, '1');
            } catch {
                // private mode: hidden for this page only
            }

            this.$root.setAttribute('data-hata-hidden', '');
        },
    };
}
