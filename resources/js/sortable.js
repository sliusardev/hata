/**
 * Drag to reorder, for any list whose order the server keeps: the rows of a Repeater, a Builder and a relationship
 * Repeater, the blocks of a position, the menu editor's tree (with levels). The drag itself is `sortable-core.js`, a
 * chunk of its own, imported when the first such list on the page starts, so a page without one never loads it.
 *
 * `sortable(options)` is the part a component spreads into its own data (the menu editor does, with levels on);
 * `sortableRows()` is the component of a flat list, whose drop calls one of the page's actions with the row's index
 * before and after (`moveRowTo`, `moveChildRow`, `moveTo`), the same actions its up and down buttons call.
 *
 * In the markup: the list `x-ref="list"` holding the rows (`options.row`, its direct children, hidden while dragged by
 * `data-[dragging]:hidden`), the templates `x-ref="placeholder"` and `x-ref="ghost"`
 * (`hata::partials.admin.sortable.templates`) and on each row's handle `x-on:pointerdown="dragStart($event)"`
 * (`hata::partials.admin.sortable.handle`). The names are chosen not to hide those of the components around it.
 */

let core = null;

const loadCore = () => (core ??= import('./sortable-core.js'));

/**
 * @param {{row?: string, title?: string, leads?: string, levels?: boolean, maxDepth?: number}} options the rows' selector,
 *        what names a row in the ghost (its heading) and under it, and for a tree its levels and deepest level
 */
export function sortable(options = {}) {
    return {
        sortOptions: { row: '[data-sort-row]', title: '[data-sort-title]', leads: null, levels: false, maxDepth: 1, ...options },
        sorting: null,
        sorter: null,

        init() {
            loadCore().then((module) => {
                this.sorter = module;
            });
        },

        destroy() {
            this.sorter?.cancel(this);
        },

        /**
         * @param {PointerEvent} event a press on a row's handle
         */
        dragStart(event) {
            this.sorter?.start(this, event);
        },

        dragCancel() {
            this.sorter?.cancel(this);
        },

        /**
         * The drop: `{id, from, to, parent, position}` (see `sortable-core.js`). The component says what it does.
         */
        sorted() {},
    };
}

/**
 * A flat list: the drop calls `$wire[action](...args, from, to)`, or with `byId` `$wire[action](...args, id, to)` (the
 * row's `data-id`), for a list whose server side finds the row by its id rather than its place.
 *
 * @param {{action: string, args?: Array, byId?: boolean}} options
 */
export function sortableRows({ action, args = [], byId = false, ...options }) {
    return {
        ...sortable(options),

        sorted({ id, from, to }) {
            this.$wire[action](...args, byId ? id : from, to);
        },
    };
}
