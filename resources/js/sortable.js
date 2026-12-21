/**
 * Drag to reorder, for any list whose order the server keeps: the rows of a Repeater, a Builder and a relationship
 * Repeater, the blocks of a position, the menu editor's tree (with levels). The drag itself is `sortable-core.js`, a
 * chunk of its own, imported when the first such list on the page starts, so a page without one never loads it.
 *
 * `sortable(options)` is the part a component spreads into its own data (the menu editor does, with levels on); its
 * `sortInit()` and `sortDestroy()` are called from the component's own `init()` and `destroy()`;
 * `sortableRows()` is the component of a flat list, whose drop calls one of the page's actions with the row (its index
 * or its id) and its index after (`moveTo`), or mounts a runner action with them (a form list's `reorder`), as its up
 * and down buttons do; `sortableTree()` is the component of a module's tree, levels on, whose drop calls the page's action with the
 * item's id, its new parent's and its place among that parent's children.
 *
 * In the markup: the list `x-ref="list"` holding the rows (`options.row`, its direct children, hidden while dragged by
 * `data-[dragging]:hidden`), the templates `x-ref="placeholder"` and `x-ref="ghost"`
 * (`hata::partials.admin.sortable.templates`) and on each row's handle `x-on:pointerdown="dragStart($event)"`
 * (`hata::partials.admin.sortable.handle`). The names are chosen not to hide those of the components around it.
 */

let core = null;
let lists = 0;

const KEYS = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Enter', ' ', 'Escape'];

// a failed import (a deploy replaced the chunk, the network dropped) is forgotten, so the next press tries again
const loadCore = () =>
    (core ??= import('./sortable-core.js').catch((error) => {
        core = null;
        throw error;
    }));

/**
 * @param {{row?: string, title?: string, leads?: string, levels?: boolean, maxDepth?: number}} options the rows' selector,
 *        what names a row in the ghost (its heading) and under it, and for a tree its levels and deepest level
 */
export function sortable(options = {}) {
    return {
        sortOptions: { row: '[data-sort-row]', title: '[data-sort-title]', leads: null, levels: false, maxDepth: 1, ...options },
        sorting: null,
        sorter: null,
        sortPending: false,
        // the id of the list's keyboard instructions (`aria-describedby` of its handles) and what its live region says
        sortHelpId: `hata-sort-help-${++lists}`,
        sortSaid: '',
        sortRequest: null,

        /**
         * Loads the drag. Named apart from Alpine's `init()` so a component with its own keeps both: its `init()` (or
         * `sortableRows`') calls this one.
         */
        sortInit() {
            loadCore()
                .then((module) => {
                    this.sorter = module;
                })
                .catch(() => {});
        },

        sortDestroy() {
            this.sorter?.cancel(this);
        },

        /**
         * @param {PointerEvent} event a press on a row's handle
         */
        dragStart(event) {
            // the list the page drew is the one the last drop was counted against: no new drag until its answer came
            if (this.sortPending) {
                return;
            }

            if (!this.sorter) {
                this.sortInit();

                return;
            }

            this.sorter.start(this, event);
        },

        dragCancel() {
            this.sorter?.cancel(this);
        },

        /**
         * The keyboard on a focused handle (`sortable-core.js`'s `keyPress()`): Enter, Space or an arrow takes the item
         * up, the arrows move the marked place where it would land (up and down by a row, in a tree right and left by
         * a level, mirrored right to left), Enter or Space drops it there, Escape or leaving the handle puts it back.
         * The live region says each step; the move goes to the same server action as a drag. Before the drag's chunk
         * is loaded a key only loads it.
         *
         * @param {KeyboardEvent} event
         */
        dragKey(event) {
            if (!KEYS.includes(event.key) || event.altKey || event.ctrlKey || event.metaKey) {
                return;
            }

            if (!this.sorter) {
                if (event.key !== 'Escape') {
                    event.preventDefault();
                    this.sortInit();
                }

                return;
            }

            this.sorter.keyPress(this, event);
        },

        /**
         * Leaving a handle mid-move puts the item back.
         */
        dragBlur() {
            this.sorter?.keyBlur(this);
        },

        /**
         * Hands a drop's request on and holds the next drag until it is answered (`$wire` calls return a promise).
         *
         * @param {Promise<unknown>|unknown} request
         */
        sortSent(request) {
            this.sortPending = true;
            this.sortRequest = Promise.resolve(request).finally(() => {
                this.sortPending = false;
            });
        },

        /**
         * Puts the focus back on an item's handle once the list is drawn again: the row of `id`, else the row at the
         * index `to` (a list whose rows carry no id). Called after every drop, and by a page that moves an item
         * itself (Positions' undo).
         *
         * @param {{id?: string|null, to?: number}} target
         */
        sortRefocus(target) {
            this.sorter?.refocus(this, target);
        },

        /**
         * The drop: `{id, from, to, parent, position}` (see `sortable-core.js`). The component says what it does, and
         * passes the server's request to `sortSent()`.
         */
        sorted() {},
    };
}

/**
 * A flat list: the drop calls `$wire[action](...args, from, to)`, or with `byId` `$wire[action](...args, id, to)` (the
 * row's `data-id`), for a list whose server side finds the row by its id rather than its place. With `mount` it mounts
 * that action of the component's runner instead: `$wire.mountAction(mount, {item, position: to}, context)`, the item
 * being the row's id (`byId`) or its index (a form list's `reorder` row action).
 *
 * @param {{action?: string, args?: Array, byId?: boolean, mount?: string, context?: Object}} options
 */
export function sortableRows({ action, args = [], byId = false, mount = null, context = {}, ...options }) {
    return {
        ...sortable(options),

        init() {
            this.sortInit();
        },

        destroy() {
            this.sortDestroy();
        },

        sorted({ id, from, to }) {
            const item = byId ? id : from;

            this.sortSent(mount !== null ? this.$wire.mountAction(mount, { item, position: to }, context) : this.$wire[action](...args, item, to));
        },
    };
}

/**
 * A tree, for a module's own nested list (categories, a page tree): the menu editor's drag with levels on, as a
 * component of its own. The rows are one flat list in tree order, each with its level (`data-level`, 1 to `maxDepth`)
 * and its children right after it; an item is lifted with its children, and the drop calls
 * `$wire[action](...args, id, parent, position)`: the item's `data-id`, the id of its new parent (`''` for the top)
 * and its index among that parent's children, counted without the item (the menu editor's `placeMenuItem`).
 *
 * @param {{action: string, args?: Array, maxDepth?: number, row?: string, title?: string, leads?: string}} options
 */
export function sortableTree({ action, args = [], maxDepth = 3, ...options }) {
    return {
        ...sortable({ ...options, levels: true, maxDepth }),

        init() {
            this.sortInit();
        },

        destroy() {
            this.sortDestroy();
        },

        sorted({ id, parent, position }) {
            this.sortSent(this.$wire[action](...args, id, parent, position));
        },
    };
}
