/**
 * Drag to reorder, for any list whose order the server keeps: the rows of a Repeater, a Builder and a relationship
 * Repeater, the blocks of a position, the menu editor's tree (with levels). The drag itself is `sortable-core.js`, a
 * chunk of its own, imported when the first such list on the page starts, so a page without one never loads it.
 *
 * `sortable(options)` is the part a component spreads into its own data (the menu editor does, with levels on); its
 * `sortInit()` and `sortDestroy()` are called from the component's own `init()` and `destroy()`;
 * `sortableRows()` is the component of a flat list, whose drop calls one of the page's actions with the row (its index
 * or its id) and its index after (`moveRowTo`, `moveChildRow`, `moveTo`), the same actions its up and down buttons
 * call; `sortableTree()` is the component of a module's tree, levels on, whose drop calls the page's action with the
 * item's id, its new parent's and its place among that parent's children.
 *
 * In the markup: the list `x-ref="list"` holding the rows (`options.row`, its direct children, hidden while dragged by
 * `data-[dragging]:hidden`), the templates `x-ref="placeholder"` and `x-ref="ghost"`
 * (`hata::partials.admin.sortable.templates`) and on each row's handle `x-on:pointerdown="dragStart($event)"`
 * (`hata::partials.admin.sortable.handle`). The names are chosen not to hide those of the components around it.
 */

let core = null;
let lists = 0;

/**
 * A line of the live region's `data-*` texts (`hata::partials.admin.sortable.templates`), its `:name`s filled in.
 */
const said = (live, line, values = {}) =>
    Object.entries(values).reduce((text, [name, value]) => text.replaceAll(`:${name}`, String(value)), live?.dataset[line] ?? '');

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
         * The keyboard on a focused handle: an arrow takes the item up (when it is not yet) and moves the marked place
         * where it would land, up and down by a row and, in a tree, right and left by a level (mirrored right to
         * left); Enter or Space drops it there, Escape puts it back, leaving the handle drops nothing. The live region
         * says each step; the move goes to the same server action as a drag.
         *
         * @param {KeyboardEvent} event
         */
        dragKey(event) {
            const keys = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Enter', ' ', 'Escape'];

            if (!keys.includes(event.key) || event.altKey || event.ctrlKey || event.metaKey) {
                return;
            }

            const live = this.$refs.sortLive;
            const grabbed = this.sorting?.keyboard === true;

            if (event.key === 'Escape') {
                if (grabbed) {
                    event.preventDefault();
                    this.sorter.cancel(this);
                    this.sortSaid = said(live, 'cancelled');
                }

                return;
            }

            if ((event.key === 'Enter' || event.key === ' ') && !grabbed) {
                return;
            }

            event.preventDefault();

            if (this.sortPending || !this.sorter) {
                this.sortInit();

                return;
            }

            if (event.key === 'Enter' || event.key === ' ') {
                const target = { id: this.sorting.id ?? null, to: this.sorting.slot };
                const dropped = this.sorter.keyDrop(this);

                this.sortSaid = dropped === null ? said(live, 'cancelled') : this.sortLine(live, dropped, true);

                if (dropped !== null) {
                    Promise.resolve(this.sortRequest).finally(() => this.$nextTick(() => this.sortRefocus(target)));
                }

                return;
            }

            const fresh = !grabbed;
            let state = this.sorter.keyGrab(this, event.currentTarget);

            if (state === null) {
                return;
            }

            const rtl = getComputedStyle(this.$refs.list).direction === 'rtl';
            const step = {
                ArrowUp: [-1, 0],
                ArrowDown: [1, 0],
                ArrowLeft: [0, rtl ? 1 : -1],
                ArrowRight: [0, rtl ? -1 : 1],
            }[event.key];

            state = this.sorter.keyStep(this, ...step) ?? state;
            this.sortSaid = (fresh ? said(live, 'grabbed', { title: state.title }) + ' ' : '') + this.sortLine(live, state, false);
        },

        /**
         * What the live region says of a keyboard move: where the item would land, or where it went.
         */
        sortLine(live, state, done) {
            if (!this.sortOptions.levels) {
                return said(live, done ? 'moved' : 'position', state);
            }

            if (state.parent === null) {
                return said(live, done ? 'movedTop' : 'positionTop', state);
            }

            return said(live, done ? 'movedUnder' : 'positionUnder', state);
        },

        /**
         * Leaving a handle mid-move puts the item back.
         */
        dragBlur() {
            if (this.sorting?.keyboard) {
                this.sorter.cancel(this);
                this.sortSaid = said(this.$refs.sortLive, 'cancelled');
            }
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
         * Puts the focus back on the moved item's handle once the list is drawn again: the row of that id, else the row
         * at the index it went to (a list whose rows carry no id).
         */
        sortRefocus({ id, to }) {
            const rows = [...(this.$refs.list?.querySelectorAll(`:scope > ${this.sortOptions.row}`) ?? [])];
            const row = (id ? rows.find((each) => each.dataset.id === id) : null) ?? rows[to];

            row?.querySelector('[data-sort-handle]')?.focus();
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
 * row's `data-id`), for a list whose server side finds the row by its id rather than its place.
 *
 * @param {{action: string, args?: Array, byId?: boolean}} options
 */
export function sortableRows({ action, args = [], byId = false, ...options }) {
    return {
        ...sortable(options),

        init() {
            this.sortInit();
        },

        destroy() {
            this.sortDestroy();
        },

        sorted({ id, from, to }) {
            this.sortSent(this.$wire[action](...args, byId ? id : from, to));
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
