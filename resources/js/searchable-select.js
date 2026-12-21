/**
 * A search field for a long native select (`<x-hata::admin.searchable-select>`, decision 98). The component lives on
 * an element beside the select, not around it, so the select's own handlers never see its state. The native select stays
 * the one source of truth and keeps its look: a transparent button lies over it and opens a list of its options
 * with a search field; a choice sets `select.value` and dispatches `input` and `change` on it, so `wire:model`,
 * `x-on:change` and the rest behave as they do with the native select. The options are read from the select again
 * whenever Livewire morphs them. Unless forced, a select of `threshold` options or fewer (the empty choice not
 * counted) is left as it is. No request and no query: the filter runs on the options already in the page.
 *
 * With `search` (a form field's name, `Select::getSearchResultsUsing()`) the list is the page's results instead: the
 * select holds only the chosen option, and the list asks `$wire.searchFormSelect(search, term, form)` (`form`: the
 * state root of the form holding the field, the page's `data` or a mounted action's) when it opens and
 * after each pause in typing (`DEBOUNCE` ms), one Livewire call each, the last answer winning. A chosen result the
 * select does not hold yet is added to it as an option, so `wire:model` takes its value.
 */

/** The list's tallest height in px, and the room kept between the list and the window's edge. */
const LIST_MAX = 256;
const EDGE = 8;

/** The pause in typing, in ms, before a server-side search is asked. */
const DEBOUNCE = 250;

/**
 * @param {{searchable: boolean|null, search: string|null, form: string, threshold: number, texts: {search: string, nothingFound: string, searching: string}}} config
 */
export default function searchableSelect({ searchable = null, search = null, form = 'data', threshold = 7, texts = {} } = {}) {
    return {
        texts,
        results: [],
        loading: false,
        timer: null,
        asked: 0,
        select: null,
        active: false,
        open: false,
        disabled: false,
        options: [],
        value: '',
        name: '',
        invalid: false,
        describedBy: null,
        term: '',
        highlighted: 0,
        box: {},
        panel: {},
        watcher: null,
        resizer: null,
        reposition: null,
        outside: null,
        forwardFocus: null,
        syncValue: null,
        unhook: null,

        init() {
            this.reposition = () => this.placePanel();
            // A press outside closes the list; one inside (its padding, "Nothing found", the button) does not.
            this.outside = (event) => this.$root.contains(event.target) || this.close(false);
            this.forwardFocus = () => this.active && this.$refs.trigger?.focus();
            this.syncValue = () => {
                if (this.select) {
                    this.value = this.select.value;
                }
            };
            // Livewire sets a value from the server without an event: read it again after each morph.
            const off = window.Livewire?.hook?.('morphed', () => this.syncValue());
            this.unhook = typeof off === 'function' ? off : null;
            this.watcher = new MutationObserver((mutations) => {
                if (mutations.some((mutation) => ! this.$root.contains(mutation.target))) {
                    this.read();
                }
            });
            this.watcher.observe(this.$root.parentElement, {
                childList: true,
                subtree: true,
                characterData: true,
                attributes: true,
                attributeFilter: ['disabled', 'tabindex', 'aria-hidden', 'value', 'aria-invalid', 'aria-describedby'],
            });
            this.read();
        },

        destroy() {
            clearTimeout(this.timer);
            this.watcher?.disconnect();
            this.resizer?.disconnect();
            this.unhook?.();
            this.select?.removeEventListener('focus', this.forwardFocus);
            this.select?.removeEventListener('change', this.syncValue);
            this.close(false);
        },

        /** Reads the select's options and state, and turns the search on or off by their count. */
        read() {
            const select = this.$root.parentElement.querySelector('select');

            if (select !== this.select) {
                this.select?.removeEventListener('focus', this.forwardFocus);
                this.select?.removeEventListener('change', this.syncValue);
                this.select = select;
                select?.addEventListener('focus', this.forwardFocus);
                select?.addEventListener('change', this.syncValue);

                if (this.resizer && select) {
                    this.resizer.disconnect();
                    this.resizer.observe(this.$root.parentElement);
                    this.resizer.observe(select);
                }
            }

            if (! select) {
                return;
            }

            // A disabled empty option is Flux's placeholder ("Choose…"), never a choice. Only the markup's line breaks
            // are trimmed: a parent page's label keeps its leading no-break spaces, which show its depth.
            this.options = Array.from(select.options)
                .filter((option) => ! (option.disabled && option.value === ''))
                .map((option) => ({ value: option.value, label: option.textContent.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, ''), disabled: option.disabled }));
            this.disabled = select.disabled;
            this.name = select.labels?.[0]?.textContent.trim() || select.getAttribute('aria-label') || '';
            this.value = select.value;
            // The select is hidden from assistive technology while the button stands in for it: the button says
            // what the select would (its error and its hint).
            this.invalid = select.getAttribute('aria-invalid') === 'true';
            this.describedBy = select.getAttribute('aria-describedby');

            const count = this.options.filter((option) => option.value !== '').length;
            const active = searchable === true || (searchable === null && count > threshold);

            if (active !== this.active) {
                this.active = active;
                this.resizer?.disconnect();
                this.resizer = null;

                if (active) {
                    this.resizer = new ResizeObserver(() => this.placeTrigger());
                    this.resizer.observe(this.$root.parentElement);
                    this.resizer.observe(select);
                } else {
                    this.close(false);
                }
            }

            // Livewire's morph puts the select's own attributes back; the button stands in for it while active.
            if (active && select.getAttribute('tabindex') !== '-1') {
                select.setAttribute('tabindex', '-1');
                select.setAttribute('aria-hidden', 'true');
            } else if (! active && select.getAttribute('tabindex') === '-1') {
                select.removeAttribute('tabindex');
                select.removeAttribute('aria-hidden');
            }

            if (active) {
                this.placeTrigger();
            }
        },

        /** Lays the button over the select. */
        placeTrigger() {
            if (! this.select) {
                return;
            }

            const root = this.$root.parentElement.getBoundingClientRect();
            const rect = this.select.getBoundingClientRect();

            this.box = {
                top: `${rect.top - root.top}px`,
                left: `${rect.left - root.left}px`,
                width: `${rect.width}px`,
                height: `${rect.height}px`,
                borderRadius: getComputedStyle(this.select).borderRadius,
            };
        },

        /** Puts the list under the button, or above it when the room below is short; never past the window. */
        placePanel() {
            const rect = this.$refs.trigger.getBoundingClientRect();
            // On a phone the keyboard shrinks the visual viewport, not the window: measure the room in what is seen.
            const viewport = window.visualViewport;
            const bottom = viewport ? viewport.offsetTop + viewport.height : window.innerHeight;
            const below = bottom - rect.bottom - EDGE;
            const above = rect.top - EDGE;
            const up = below < 200 && above > below;
            const width = Math.min(Math.max(rect.width, 224), window.innerWidth - EDGE * 2);

            this.panel = {
                top: up ? 'auto' : `${rect.bottom + 4}px`,
                bottom: up ? `${window.innerHeight - rect.top + 4}px` : 'auto',
                left: `${Math.max(EDGE, Math.min(rect.left, window.innerWidth - width - EDGE))}px`,
                width: `${width}px`,
                '--list-max': `${Math.max(96, Math.min(LIST_MAX, (up ? above : below) - 56))}px`,
            };
        },

        get filtered() {
            if (search !== null) {
                // The empty choice (the placeholder, "None") stays first while nothing is typed.
                const empty = this.term.trim() === '' ? this.options.filter((option) => option.value === '') : [];

                return [...empty, ...this.results];
            }

            const term = this.term.trim().toLocaleLowerCase();

            return term === '' ? this.options : this.options.filter((option) => option.label.toLocaleLowerCase().includes(term));
        },

        get chosenLabel() {
            return this.options.find((option) => option.value === this.value)?.label ?? '';
        },

        show(term = '') {
            if (this.disabled || this.open) {
                return;
            }

            this.value = this.select.value;
            this.term = term;

            if (search !== null) {
                this.results = [];
                this.ask();
            }

            this.highlighted = Math.max(0, this.filtered.findIndex((option) => option.value === this.value));
            this.open = true;
            this.placePanel();
            this.$refs.panel.showPopover();
            window.addEventListener('scroll', this.reposition, true);
            window.addEventListener('resize', this.reposition);
            window.visualViewport?.addEventListener('resize', this.reposition);
            document.addEventListener('pointerdown', this.outside, true);
            this.$nextTick(() => {
                this.$refs.search.focus();
                this.reveal();
            });
        },

        close(focusTrigger = true) {
            if (! this.open) {
                return;
            }

            clearTimeout(this.timer);
            this.asked++;
            this.loading = false;

            this.open = false;
            this.$refs.panel?.hidePopover();
            window.removeEventListener('scroll', this.reposition, true);
            window.removeEventListener('resize', this.reposition);
            window.visualViewport?.removeEventListener('resize', this.reposition);
            document.removeEventListener('pointerdown', this.outside, true);

            if (focusTrigger) {
                this.$refs.trigger.focus();
            }
        },

        /** Asks the page for the results of the term now; an answer to an older question is dropped. */
        ask() {
            clearTimeout(this.timer);
            const asked = ++this.asked;
            this.loading = true;

            this.$wire.searchFormSelect(search, this.term, form).then((results) => {
                if (asked === this.asked) {
                    this.results = (Array.isArray(results) ? results : []).map((result) => ({ value: String(result.value), label: String(result.label), disabled: false }));
                    this.loading = false;
                    this.move(0);
                }
            }, () => {
                if (asked === this.asked) {
                    this.loading = false;
                }
            });
        },

        onInput() {
            this.move(0);

            if (search !== null) {
                clearTimeout(this.timer);
                this.loading = true;
                this.timer = setTimeout(() => this.ask(), DEBOUNCE);
            }
        },

        choose(option) {
            if (! option || option.disabled) {
                return;
            }

            // A server-side result the select does not hold yet becomes its option, so the value can be set.
            if (! Array.from(this.select.options).some((held) => held.value === option.value)) {
                this.select.add(new Option(option.label, option.value));
            }

            this.select.value = option.value;
            this.value = option.value;
            this.select.dispatchEvent(new Event('input', { bubbles: true }));
            this.select.dispatchEvent(new Event('change', { bubbles: true }));
            this.close();
        },

        move(index) {
            this.highlighted = Math.max(0, Math.min(index, this.filtered.length - 1));
            this.reveal();
        },

        reveal() {
            this.$nextTick(() => this.$refs.list.querySelector('[data-highlighted]')?.scrollIntoView({ block: 'nearest' }));
        },

        /** The button's keys: the arrows, Enter and Space open the list, a letter opens it searching for that letter. */
        onTriggerKey(event) {
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) {
                event.preventDefault();
                this.show();
            } else if (event.key.length === 1 && ! event.ctrlKey && ! event.metaKey && ! event.altKey) {
                event.preventDefault();
                this.show(event.key);
            }
        },

        onSearchKey(event) {
            const keys = {
                ArrowDown: () => this.move(this.highlighted + 1),
                ArrowUp: () => this.move(this.highlighted - 1),
                Home: () => this.move(0),
                End: () => this.move(this.filtered.length - 1),
                Enter: () => this.choose(this.filtered[this.highlighted]),
                Escape: () => this.close(),
            };

            if (event.key === 'Tab') {
                this.close(false);
            } else if (keys[event.key]) {
                // Escape stays here, so a dialog around the select keeps open.
                event.preventDefault();
                event.stopPropagation();
                keys[event.key]();
            }
        },

        onFocusOut(event) {
            // Only focus moving to another element closes the list (Tab, a click on another field); a press that
            // leaves focus nowhere (Safari on a button) is the pointerdown handler's to judge.
            if (event.relatedTarget && ! this.$root.contains(event.relatedTarget)) {
                this.close(false);
            }
        },
    };
}
