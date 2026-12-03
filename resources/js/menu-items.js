/**
 * The menu items editor of a content form (the `MenuItems` field): which items are open for editing, and dragging an
 * item by its handle. The rows are one flat list in the page, each with its level (`data-level`, 1 to maxDepth) and
 * its children right after it; a drag lifts an item with its children out of the list (a copy of its bar follows the
 * pointer, a dashed place shows where it will land), the pointer's height choosing the place and its shift to the
 * right or left the level, as far as the neighbours and the depth limit allow. The move itself is the
 * page's `placeMenuItem` action, so the tree is only ever changed on the server.
 */

/** How far a level is indented, in px: the rows' `margin-inline-start` per level (1.75rem). */
const INDENT = 28;

/** How far the pointer travels before a press on the handle becomes a drag, in px. */
const THRESHOLD = 5;

/** How close to the window's edge a drag scrolls the page, and by how much per move, in px. */
const SCROLL_EDGE = 70;
const SCROLL_STEP = 14;

const levelOf = (row) => Number(row.dataset.level);

/**
 * @param {{name: string, maxDepth: number}} options the field's name and the deepest level an item may sit at
 */
export default function menuItems({ name, maxDepth }) {
    return {
        open: {},
        drag: null,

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
         * A press on a row's handle: a drag begins once the pointer has travelled a little.
         *
         * @param {PointerEvent} event
         */
        start(event) {
            if (this.drag || (event.pointerType === 'mouse' && event.button !== 0)) {
                return;
            }

            const rows = [...this.$refs.list.querySelectorAll(':scope > [data-menu-row]')];
            const row = event.currentTarget.closest('[data-menu-row]');
            const index = rows.indexOf(row);
            const level = levelOf(row);
            const block = [row];
            let height = 1;

            for (let i = index + 1; i < rows.length && levelOf(rows[i]) > level; i++) {
                block.push(rows[i]);
                height = Math.max(height, levelOf(rows[i]) - level + 1);
            }

            const rect = row.getBoundingClientRect();

            this.drag = {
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
                ghost: null,
                placeholder: null,
                onMove: (moved) => this.move(moved),
                onUp: () => this.drop(),
                onCancel: () => this.cancel(),
            };

            window.addEventListener('pointermove', this.drag.onMove);
            window.addEventListener('pointerup', this.drag.onUp);
            window.addEventListener('pointercancel', this.drag.onCancel);
            event.preventDefault();
        },

        /**
         * Lifts the item out of the list: its rows are hidden, a copy of its bar follows the pointer, and a dashed
         * place of the same height stays where it was, so nothing jumps.
         */
        lift() {
            const drag = this.drag;
            const first = drag.block[0].getBoundingClientRect();
            const last = drag.block[drag.block.length - 1].getBoundingClientRect();

            drag.placeholder = this.$refs.placeholder.content.firstElementChild.cloneNode(true);
            drag.placeholder.style.height = `${last.bottom - first.top}px`;

            drag.ghost = this.$refs.ghost.content.firstElementChild.cloneNode(true);
            drag.ghost.setAttribute('x-ignore', '');
            drag.ghost.style.width = `${drag.width}px`;
            drag.ghost.querySelector('[data-ghost-title]').textContent = drag.row.querySelector('[data-menu-title]')?.textContent ?? '';
            drag.ghost.querySelector('[data-ghost-leads]').textContent = drag.row.querySelector('[data-menu-leads]')?.textContent ?? '';

            const count = drag.ghost.querySelector('[data-ghost-count]');
            count.textContent = `+${drag.block.length - 1}`;
            count.hidden = drag.block.length === 1;

            drag.row.before(drag.placeholder);
            drag.block.forEach((row) => row.setAttribute('data-dragging', ''));
            document.body.append(drag.ghost);
            document.body.style.userSelect = 'none';
            document.body.style.cursor = 'grabbing';
            drag.active = true;
        },

        /**
         * @param {PointerEvent} event
         */
        move(event) {
            const drag = this.drag;

            if (!drag) {
                return;
            }

            if (!drag.active) {
                if (Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY) < THRESHOLD) {
                    return;
                }

                this.lift();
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
            const deepest = previous ? Math.min(levelOf(previous) + 1, maxDepth - drag.height + 1) : 1;
            const shallowest = next ? levelOf(next) : 1;

            // a place the item cannot take (too deep for its children): the last place it could stays marked
            if (shallowest > deepest) {
                return;
            }

            const direction = getComputedStyle(this.$refs.list).direction === 'rtl' ? -1 : 1;
            const wanted = drag.level + Math.round(((event.clientX - drag.startX) * direction) / INDENT);

            drag.slot = slot;
            drag.depth = Math.min(Math.max(wanted, shallowest), deepest);
            drag.placeholder.style.marginInlineStart = `${(drag.depth - 1) * INDENT}px`;

            if (next) {
                if (drag.placeholder.nextElementSibling !== next) {
                    next.before(drag.placeholder);
                }
            } else if (previous && drag.placeholder.previousElementSibling !== previous) {
                previous.after(drag.placeholder);
            }
        },

        /**
         * Ends the drag and asks the page to put the item where its place was marked: under the nearest item above
         * that sits one level higher, after its children that come before the place.
         */
        drop() {
            const drag = this.drag;

            this.cancel();

            if (!drag?.active || (drag.slot === drag.from && drag.depth === drag.level)) {
                return;
            }

            let parent = '';
            let position = 0;

            for (let i = drag.slot - 1; i >= 0; i--) {
                const level = levelOf(drag.rest[i]);

                if (level === drag.depth) {
                    position++;
                } else if (level < drag.depth) {
                    parent = drag.rest[i].dataset.id;
                    break;
                }
            }

            this.$wire.placeMenuItem(name, drag.id, parent, position);
        },

        /**
         * Puts the list back as the page drew it: the copy and the marked place are removed before anything is sent,
         * so the server's answer finds its own markup.
         */
        cancel() {
            const drag = this.drag;

            if (!drag) {
                return;
            }

            window.removeEventListener('pointermove', drag.onMove);
            window.removeEventListener('pointerup', drag.onUp);
            window.removeEventListener('pointercancel', drag.onCancel);
            drag.ghost?.remove();
            drag.placeholder?.remove();
            drag.block.forEach((row) => row.removeAttribute('data-dragging'));
            document.body.style.userSelect = '';
            document.body.style.cursor = '';
            this.drag = null;
        },
    };
}
