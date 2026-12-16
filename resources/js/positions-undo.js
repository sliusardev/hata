/**
 * The bar of the Positions page that offers to undo the last move (`BlockPositionsPage::undoMove()`): it hides itself
 * after a while, held while the pointer or the focus is on it; Ctrl or Cmd+Z on the page (outside a text field) undoes
 * as its button does; after the undo the focus goes back to the moved block's handle, through its list's
 * `sortRefocus()`.
 *
 * @param {{position: string, group: number, from: number, timeout?: number}} options
 */
export default function positionsUndo({ position, group, from, timeout = 20000 }) {
    return {
        shown: true,
        held: false,
        timer: null,

        init() {
            this.countDown();
        },

        destroy() {
            clearTimeout(this.timer);
        },

        countDown() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => {
                if (!this.held) {
                    this.shown = false;
                }
            }, timeout);
        },

        hold(on) {
            this.held = on;

            if (!on) {
                this.countDown();
            }
        },

        /**
         * @param {KeyboardEvent} event a key anywhere on the page
         */
        shortcut(event) {
            const undoKey = (event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && event.key.toLowerCase() === 'z';

            if (!undoKey || !this.shown || event.target.closest?.('input, textarea, select, [contenteditable]:not([contenteditable="false"])')) {
                return;
            }

            event.preventDefault();
            this.undo();
        },

        undo() {
            this.shown = false;

            Promise.resolve(this.$wire.undoMove()).then(() => {
                requestAnimationFrame(() => {
                    const list = document.querySelector(`[data-test="position-rows-${position}"]`);

                    if (list) {
                        window.Alpine.$data(list).sortRefocus?.({ id: String(group), to: from });
                    }
                });
            });
        },
    };
}
