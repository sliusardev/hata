/**
 * The drag of the reorderable lists (`sortable.js`), in its own chunk: loaded by the first list on a page. Built from
 * the menu editor's drag, which runs on it with levels on.
 *
 * A press on a row's handle becomes a drag once the pointer has travelled a little. The row (with levels, the item
 * with its children: the rows after it that sit deeper) is lifted out of the list: its rows are hidden, a copy of its
 * bar (its heading only, never its editors) follows the pointer, and a dashed place of the same height shows where it
 * will land; the pointer's height chooses the place and, with levels, its shift to the right or left the level, as far
 * as the neighbours and the depth limit allow. Near the window's edge the page scrolls; Escape puts everything back.
 * The browser never reorders the list itself: the drop is handed to the component (`sorted()`), which asks the server,
 * and the list is put back as the page drew it before the request goes, so the answer finds its own markup.
 *
 * The host is the Alpine component: its refs `list` (the rows, `options.row` as its direct children), `placeholder`
 * and `ghost` (templates; in the ghost `[data-ghost-title]`, and optionally `[data-ghost-leads]` and
 * `[data-ghost-count]`), and its state `sorting`.
 */

/**
 * How far a level is indented when the list sets nothing: 1.75rem. A list with levels may set `--sort-indent` (any
 * length, `cqi` too), its rows indented by `calc((level - 1) * var(--sort-indent))`: the drag measures it once, when
 * it lifts a row, so the dashed place and the pointer's shift per level are the step the rows are drawn with.
 */
const INDENT = 'var(--sort-indent, 1.75rem)';

/** How far the pointer travels before a press on the handle becomes a drag, in px. */
const THRESHOLD = 5;

/** How close to the window's edge a drag scrolls the page, and by how much per move, in px. */
const SCROLL_EDGE = 70;
const SCROLL_STEP = 14;

const levelOf = (row) => Number(row.dataset.level ?? 1);

/**
 * A line of the live region's `data-*` texts (`hata::partials.admin.sortable.templates`), its `:name`s filled in.
 */
const said = (live, line, values = {}) =>
    Object.entries(values).reduce((text, [name, value]) => text.replaceAll(`:${name}`, String(value)), live?.dataset[line] ?? '');

/**
 * The lists with an item taken up by the keyboard, by their element (Alpine hands each call a new proxy of the
 * component, so the element is what stays the same): a Livewire morph of their component puts the item back.
 */
const grabbed = new Map();
let watchesMorphs = false;

function watchMorphs() {
    if (watchesMorphs || !window.Livewire?.hook) {
        return;
    }

    watchesMorphs = true;
    window.Livewire.hook('morphed', ({ component }) => {
        grabbed.forEach((host, element) => {
            if (component?.el?.contains(element)) {
                cancel(host);
                host.sortSaid = said(host.$refs.sortLive, 'cancelled');
            }
        });
    });
}

/**
 * What the ghost names a row by: its heading (`options.title`), else the value of its first field (a relationship
 * row has no heading).
 */
function titleOf(row, selector) {
    const heading = row.querySelector(selector);

    if (heading) {
        return heading.textContent.trim();
    }

    const input = row.querySelector('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), select, textarea');

    if (input instanceof HTMLSelectElement) {
        return input.selectedOptions[0]?.text.trim() ?? '';
    }

    return input?.value.trim() ?? '';
}

/**
 * @param {object} host the Alpine component
 * @param {PointerEvent} event a press on a row's handle
 */
export function start(host, event) {
    if (host.sorting || (event.pointerType === 'mouse' && event.button !== 0)) {
        return;
    }

    const options = host.sortOptions;
    const rows = [...host.$refs.list.querySelectorAll(`:scope > ${options.row}`)];
    const row = event.currentTarget.closest(options.row);
    const index = rows.indexOf(row);

    if (index < 0) {
        return;
    }

    const level = options.levels ? levelOf(row) : 1;
    const block = [row];
    let height = 1;

    if (options.levels) {
        for (let i = index + 1; i < rows.length && levelOf(rows[i]) > level; i++) {
            block.push(rows[i]);
            height = Math.max(height, levelOf(rows[i]) - level + 1);
        }
    }

    const rect = row.getBoundingClientRect();

    host.sorting = {
        id: row.dataset.id,
        row,
        level,
        height,
        block,
        rest: rows.filter((other) => !block.includes(other)),
        from: index,
        startX: event.clientX,
        startY: event.clientY,
        left: rect.left,
        grabY: event.clientY - rect.top,
        width: rect.width,
        active: false,
        slot: index,
        depth: level,
        step: 28,
        ghost: null,
        placeholder: null,
        onMove: (moved) => move(host, moved),
        onUp: () => drop(host),
        onCancel: () => cancel(host),
        onKey: (key) => key.key === 'Escape' && cancel(host),
    };

    window.addEventListener('pointermove', host.sorting.onMove);
    window.addEventListener('pointerup', host.sorting.onUp);
    window.addEventListener('pointercancel', host.sorting.onCancel);
    window.addEventListener('keydown', host.sorting.onKey);
    event.preventDefault();
}

/**
 * Lifts the row out of the list: its rows are hidden, a copy of its bar follows the pointer, and a dashed place of the
 * same height stays where it was, so nothing jumps.
 */
function lift(host) {
    const drag = host.sorting;
    const options = host.sortOptions;
    const first = drag.block[0].getBoundingClientRect();
    const last = drag.block[drag.block.length - 1].getBoundingClientRect();

    drag.placeholder = host.$refs.placeholder.content.firstElementChild.cloneNode(true);
    drag.placeholder.style.height = `${last.bottom - first.top}px`;

    drag.ghost = host.$refs.ghost.content.firstElementChild.cloneNode(true);
    drag.ghost.setAttribute('x-ignore', '');
    drag.ghost.style.width = `${drag.width}px`;
    drag.ghost.querySelector('[data-ghost-title]').textContent = titleOf(drag.row, options.title);

    const leads = drag.ghost.querySelector('[data-ghost-leads]');

    if (leads) {
        leads.textContent = (options.leads && drag.row.querySelector(options.leads)?.textContent) ?? '';
    }

    const count = drag.ghost.querySelector('[data-ghost-count]');

    if (count) {
        count.textContent = `+${drag.block.length - 1}`;
        count.hidden = drag.block.length === 1;
    }

    drag.row.before(drag.placeholder);

    if (options.levels) {
        drag.placeholder.style.marginInlineStart = INDENT;
        drag.step = parseFloat(getComputedStyle(drag.placeholder).marginInlineStart) || 28;
        drag.placeholder.style.marginInlineStart = `${(drag.level - 1) * drag.step}px`;
    }
    drag.block.forEach((row) => row.setAttribute('data-dragging', ''));
    document.body.append(drag.ghost);
    document.body.style.userSelect = 'none';
    document.body.style.cursor = 'grabbing';
    drag.active = true;
}

/**
 * @param {PointerEvent} event
 */
function move(host, event) {
    const drag = host.sorting;
    const options = host.sortOptions;

    if (!drag) {
        return;
    }

    if (!drag.active) {
        if (Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY) < THRESHOLD) {
            return;
        }

        lift(host);
    }

    drag.ghost.style.left = `${drag.left + event.clientX - drag.startX}px`;
    drag.ghost.style.top = `${event.clientY - drag.grabY}px`;

    if (event.clientY < SCROLL_EDGE) {
        window.scrollBy(0, -SCROLL_STEP);
    } else if (event.clientY > window.innerHeight - SCROLL_EDGE) {
        window.scrollBy(0, SCROLL_STEP);
    }

    let slot = drag.rest.length;

    for (let i = 0; i < drag.rest.length; i++) {
        const rect = drag.rest[i].getBoundingClientRect();

        if (event.clientY < rect.top + rect.height / 2) {
            slot = i;
            break;
        }
    }

    const previous = drag.rest[slot - 1];
    const next = drag.rest[slot];

    if (options.levels) {
        const { deepest, shallowest } = levelsAt(host, slot);

        // a place the item cannot take (too deep for its children): the last place it could stays marked
        if (shallowest > deepest) {
            return;
        }

        const direction = getComputedStyle(host.$refs.list).direction === 'rtl' ? -1 : 1;
        const wanted = drag.level + Math.round(((event.clientX - drag.startX) * direction) / drag.step);

        drag.depth = Math.min(Math.max(wanted, shallowest), deepest);
        drag.placeholder.style.marginInlineStart = `${(drag.depth - 1) * drag.step}px`;
    }

    drag.slot = slot;

    if (next) {
        if (drag.placeholder.nextElementSibling !== next) {
            next.before(drag.placeholder);
        }
    } else if (previous && drag.placeholder.previousElementSibling !== previous) {
        previous.after(drag.placeholder);
    }
}

/**
 * Ends the drag and hands the move to the component's `sorted()`: `{id, from, to}`, `to` being the row's index once
 * moved; with levels also `parent` (the id of the nearest row above one level higher, '' for the top) and `position`
 * (its index among that parent's children).
 */
function drop(host) {
    const drag = host.sorting;
    // a Livewire answer that came during the drag (a poll, another field's update) may have morphed the list: its
    // rows, and so the indexes counted, are no longer the ones on screen, and the drop is dropped
    const intact = drag?.active && drag.row.isConnected && drag.placeholder?.isConnected && drag.rest.every((row) => row.isConnected);

    cancel(host);

    if (!intact || (drag.slot === drag.from && drag.depth === drag.level)) {
        return;
    }

    host.sorted({ id: drag.id, from: drag.from, to: drag.slot, ...placeOf(host, drag) });
    refocusAfter(host, { id: drag.id ?? null, to: drag.slot });
}

/**
 * Once the drop's request is answered and the list drawn again, the focus goes back to the moved item's handle.
 */
function refocusAfter(host, target) {
    Promise.resolve(host.sortRequest).finally(() => host.$nextTick(() => refocus(host, target)));
}

/**
 * Puts the focus on an item's handle: the row of `id`, else the row at the index `to`.
 *
 * @param {{id?: string|null, to?: number}} target
 */
export function refocus(host, { id = null, to = -1 } = {}) {
    const rows = [...(host.$refs.list?.querySelectorAll(`:scope > ${host.sortOptions.row}`) ?? [])];
    const row = (id ? rows.find((each) => each.dataset.id === String(id)) : null) ?? rows[to];

    row?.querySelector('[data-sort-handle]')?.focus();
}

/**
 * The keyboard on a focused handle (`sortable.js`'s `dragKey()`): Enter or Space on an idle handle takes the item up
 * (what a screen reader's browse mode sends), and so does the first arrow, which also moves it; the arrows move the
 * marked place, Enter or Space drops it, Escape puts it back. Says each step in the list's live region.
 *
 * @param {KeyboardEvent} event
 */
export function keyPress(host, event) {
    const live = host.$refs.sortLive;
    const held = host.sorting?.keyboard === true;

    if (event.key === 'Escape') {
        if (held) {
            event.preventDefault();
            cancel(host);
            host.sortSaid = said(live, 'cancelled');
        }

        return;
    }

    event.preventDefault();

    // the list the page drew is the one the last drop was counted against: no new move until its answer came
    if (host.sortPending) {
        return;
    }

    const drops = event.key === 'Enter' || event.key === ' ';

    if (drops && held) {
        const target = { id: host.sorting.id ?? null, to: host.sorting.slot };
        const dropped = keyDrop(host);

        host.sortSaid = dropped === null ? said(live, 'cancelled') : lineOf(host, live, dropped, true);

        if (dropped !== null) {
            refocusAfter(host, target);
        }

        return;
    }

    let state = keyGrab(host, event.currentTarget);

    if (state === null) {
        return;
    }

    const grabbedLine = held ? '' : said(live, 'grabbed', { title: state.title }) + ' ';

    if (!drops) {
        const rtl = getComputedStyle(host.$refs.list).direction === 'rtl';
        const step = {
            ArrowUp: [-1, 0],
            ArrowDown: [1, 0],
            ArrowLeft: [0, rtl ? 1 : -1],
            ArrowRight: [0, rtl ? -1 : 1],
        }[event.key];

        state = keyStep(host, ...step) ?? state;
    }

    host.sortSaid = grabbedLine + lineOf(host, live, state, false);
}

/**
 * Leaving a handle mid-move puts the item back.
 */
export function keyBlur(host) {
    if (host.sorting?.keyboard) {
        cancel(host);
        host.sortSaid = said(host.$refs.sortLive, 'cancelled');
    }
}

/**
 * What the live region says of a keyboard move: where the item would land, or where it went.
 */
function lineOf(host, live, state, done) {
    if (!host.sortOptions.levels) {
        return said(live, done ? 'moved' : 'position', state);
    }

    if (state.parent === null) {
        return said(live, done ? 'movedTop' : 'positionTop', state);
    }

    return said(live, done ? 'movedUnder' : 'positionUnder', state);
}

/**
 * The levels the lifted item may take at a slot of the rest: never deeper than one under the row above, nor than its
 * children leave room for, never shallower than the row below.
 */
function levelsAt(host, slot) {
    const drag = host.sorting;
    const previous = drag.rest[slot - 1];
    const next = drag.rest[slot];

    return {
        deepest: previous ? Math.min(levelOf(previous) + 1, host.sortOptions.maxDepth - drag.height + 1) : 1,
        shallowest: next ? levelOf(next) : 1,
    };
}

/**
 * Where the lifted item lands: with levels its parent (the nearest row above one level higher, '' for the top), that
 * row (null for the top) and its index among the parent's children; without levels, the top.
 */
function placeOf(host, drag) {
    let parent = '';
    let parentRow = null;
    let position = 0;

    if (host.sortOptions.levels) {
        for (let i = drag.slot - 1; i >= 0; i--) {
            const level = levelOf(drag.rest[i]);

            if (level === drag.depth) {
                position++;
            } else if (level < drag.depth) {
                parent = drag.rest[i].dataset.id;
                parentRow = drag.rest[i];
                break;
            }
        }
    }

    return { parent, parentRow, position };
}

/**
 * A move by the keyboard, on the focused handle (`sortable.js`'s `dragKey()`): the item is taken up where it is,
 * stays in sight (so the focus stays on its handle) with a thin marked place where it would land; `keyStep()` moves
 * that place by a row or a level within the same rules as a drag, `keyDrop()` hands the move on as a drop does and
 * Escape (`cancel()`) puts everything back. Returns what to announce (`keyState()`), or null when the row is not one
 * of the list's.
 *
 * @param {HTMLElement} handle the focused handle
 */
export function keyGrab(host, handle) {
    // a pointer drag holds the list: the keys say nothing of it
    if (host.sorting && !host.sorting.keyboard) {
        return null;
    }

    if (host.sorting) {
        return keyState(host);
    }

    const options = host.sortOptions;
    const rows = [...host.$refs.list.querySelectorAll(`:scope > ${options.row}`)];
    const row = handle.closest(options.row);
    const index = rows.indexOf(row);

    if (index < 0) {
        return null;
    }

    const level = options.levels ? levelOf(row) : 1;
    const block = [row];
    let height = 1;

    if (options.levels) {
        for (let i = index + 1; i < rows.length && levelOf(rows[i]) > level; i++) {
            block.push(rows[i]);
            height = Math.max(height, levelOf(rows[i]) - level + 1);
        }
    }

    host.sorting = {
        id: row.dataset.id,
        row,
        level,
        height,
        block,
        rest: rows.filter((other) => !block.includes(other)),
        from: index,
        active: true,
        keyboard: true,
        slot: index,
        depth: level,
        step: 28,
        ghost: null,
        placeholder: host.$refs.placeholder.content.firstElementChild.cloneNode(true),
        onMove: null,
        onUp: null,
        onCancel: null,
        onKey: null,
    };

    const drag = host.sorting;

    // a thin mark of where it would land; the step of a level measured as a drag measures it
    drag.placeholder.style.height = '0.375rem';
    drag.placeholder.style.marginInlineStart = INDENT;
    host.$refs.list.append(drag.placeholder);
    drag.step = parseFloat(getComputedStyle(drag.placeholder).marginInlineStart) || 28;
    drag.placeholder.remove();
    block.forEach((each) => each.setAttribute('data-sort-grabbed', ''));
    grabbed.set(host.$el, host);
    watchMorphs();

    return keyState(host);
}

/**
 * Moves the marked place by `rows` (up is -1) and `levels` (deeper is 1), skipping places the item cannot take.
 * Returns what to announce, or null when nothing moved.
 */
export function keyStep(host, rows, levels) {
    const drag = host.sorting;

    if (!drag?.keyboard) {
        return null;
    }

    let slot = drag.slot;
    let depth = drag.depth;

    if (rows !== 0) {
        // the item's own place in the rest is its slot: moving down past one row is the slot after it
        for (let next = slot + rows; next >= 0 && next <= drag.rest.length; next += rows) {
            if (!host.sortOptions.levels) {
                slot = next;
                break;
            }

            const { deepest, shallowest } = levelsAt(host, next);

            if (shallowest <= deepest) {
                slot = next;
                depth = Math.min(Math.max(depth, shallowest), deepest);
                break;
            }
        }
    }

    if (levels !== 0 && host.sortOptions.levels) {
        const { deepest, shallowest } = levelsAt(host, slot);

        depth = Math.min(Math.max(depth + levels, shallowest), deepest);
    }

    if (slot === drag.slot && depth === drag.depth) {
        return null;
    }

    drag.slot = slot;
    drag.depth = depth;
    showKeyPlace(host);

    return keyState(host);
}

function showKeyPlace(host) {
    const drag = host.sorting;
    const moved = drag.slot !== drag.from || drag.depth !== drag.level;

    if (!moved) {
        drag.placeholder.remove();

        return;
    }

    drag.placeholder.style.marginInlineStart = `${(drag.depth - 1) * drag.step}px`;

    const next = drag.rest[drag.slot];
    const previous = drag.rest[drag.slot - 1];

    if (next) {
        next.before(drag.placeholder);
    } else if (previous) {
        // the last place: after the previous row's item and its children, which may be the moved block itself
        (drag.block.includes(previous.nextElementSibling) ? drag.block[drag.block.length - 1] : previous).after(drag.placeholder);
    }

    drag.placeholder.scrollIntoView({ block: 'nearest' });
}

/**
 * What a keyboard move announces: the item's title, its place (1-based) among the rows it lands in and their number,
 * its level, and the title of its parent (null for the top).
 */
export function keyState(host) {
    const drag = host.sorting;
    const { parentRow, position } = placeOf(host, drag);
    const options = host.sortOptions;
    let count = drag.rest.length + 1;

    if (options.levels) {
        count = drag.rest.filter((row, i) => levelOf(row) === drag.depth && placeOf(host, { ...drag, slot: i + 1, depth: drag.depth }).parentRow === parentRow).length + 1;
    }

    return {
        title: titleOf(drag.row, options.title),
        position: options.levels ? position + 1 : drag.slot + 1,
        count,
        level: drag.depth,
        parent: parentRow ? titleOf(parentRow, options.title) : null,
        moved: drag.slot !== drag.from || drag.depth !== drag.level,
    };
}

/**
 * Ends a keyboard move: hands it on as a drop (`sorted()`) when the item goes elsewhere. Returns what to announce, or
 * null when it stays (or the list was redrawn meanwhile).
 */
export function keyDrop(host) {
    const drag = host.sorting;

    if (!drag?.keyboard) {
        return null;
    }

    const intact = drag.row.isConnected && drag.rest.every((row) => row.isConnected);
    const state = keyState(host);

    cancel(host);

    if (!intact || !state.moved) {
        return null;
    }

    host.sorted({ id: drag.id, from: drag.from, to: drag.slot, ...placeOf(host, drag) });

    return state;
}

/**
 * Puts the list back as the page drew it: the copy and the marked place are removed before anything is sent, so the
 * server's answer finds its own markup.
 */
export function cancel(host) {
    const drag = host.sorting;

    if (!drag) {
        return;
    }

    if (!drag.keyboard) {
        window.removeEventListener('pointermove', drag.onMove);
        window.removeEventListener('pointerup', drag.onUp);
        window.removeEventListener('pointercancel', drag.onCancel);
        window.removeEventListener('keydown', drag.onKey);
    }

    drag.ghost?.remove();
    drag.placeholder?.remove();
    drag.block.forEach((row) => {
        row.removeAttribute('data-dragging');
        row.removeAttribute('data-sort-grabbed');
    });
    document.body.style.userSelect = '';
    document.body.style.cursor = '';
    grabbed.delete(host.$el);
    host.sorting = null;
}
