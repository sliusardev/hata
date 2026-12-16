/**
 * The menu items editor of a content form (the `MenuItems` field): which items are open for editing, and dragging an
 * item by its handle. The rows are one flat list in the page, each with its level (`data-level`, 1 to maxDepth) and
 * its children right after it; the drag is the shared one (`sortable.js`) with levels on: an item is lifted with its
 * children, the pointer's height choosing the place and its shift to the right or left the level. The move itself is
 * the page's `placeMenuItem` action, so the tree is only ever changed on the server.
 */

import { sortable } from './sortable.js';

/**
 * @param {{name: string, maxDepth: number}} options the field's name and the deepest level an item may sit at
 */
export default function menuItems({ name, maxDepth }) {
    return {
        ...sortable({ row: '[data-menu-row]', title: '[data-menu-title]', leads: '[data-menu-leads]', levels: true, maxDepth }),

        open: {},

        isOpen(id) {
            return this.open[id] === true;
        },

        toggle(id) {
            this.open[id] = !this.open[id];
        },

        /**
         * A new item starts open, since it has nothing filled in yet.
         *
         * @param {{field: string, id: string}} detail
         */
        added(detail) {
            if (detail.field === name) {
                this.open[detail.id] = true;
            }
        },

        /**
         * Shows the label in the row's bar while it is typed (the form sends it only with the next request).
         *
         * @param {InputEvent} event
         */
        retitle(event) {
            const title = event.target.closest('[data-menu-row]')?.querySelector('[data-menu-title]');

            if (title) {
                title.textContent = event.target.value.trim() || title.dataset.fallback;
            }
        },

        /**
         * Puts the item under the nearest item above one level higher, after its children before the marked place.
         */
        sorted({ id, parent, position }) {
            this.$wire.placeMenuItem(name, id, parent, position);
        },
    };
}
