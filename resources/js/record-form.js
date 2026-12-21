import { optionPath } from './address-prefix.js';

/**
 * What every admin record form does in the browser, whatever its fields: the "unsaved" mark and the leave-page
 * warning (a dialog for a navigation inside the admin, the browser's own for a reload or a closed tab), Ctrl/Cmd+S
 * and scrolling to the first error after a refused save. Used by the
 * resource and page forms (`adminForm` below).
 *
 * `values($wire)` gives what the form holds, to compare with what it opened with. Rich text editors are left out of
 * it by the caller: their HTML differs from the stored one (image src), so they count as changed only once an editor
 * reports an edit (the `rich-text:changed` event sets `editorChanged`). A page about to leave after a save or a
 * delete sets its `finished` property, and the warning stays quiet.
 */
export default function recordForm({ readonly, leaveModal, values }) {
    return {
        editorChanged: false,
        pendingUrl: null,
        leaving: false,
        // What the form held when it was opened or last saved. Reactive, so the "unsaved" mark follows a save.
        initial: null,

        init() {
            this.initial = this.snapshot();
        },

        snapshot() {
            return JSON.stringify(values(this.$wire));
        },

        isDirty() {
            if (readonly || this.$wire.finished) {
                return false;
            }

            return this.editorChanged || this.snapshot() !== this.initial;
        },

        /**
         * The form was stored without leaving the page: what it holds now is the saved state.
         */
        markSaved() {
            this.editorChanged = false;
            this.$nextTick(() => {
                this.initial = this.snapshot();
            });
        },

        shortcutHint(text) {
            const mac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);

            return text.replace(':key', mac ? '⌘' : 'Ctrl');
        },

        onKeydown(event) {
            if (readonly || !(event.ctrlKey || event.metaKey) || event.altKey || event.key?.toLowerCase() !== 's') {
                return;
            }

            event.preventDefault();

            // Not while a dialog (a media picker, a confirmation, a field's search) is open over the form; a side
            // flyout of the form's own (`data-record-side`: a side card or section in a dialog, which the form's Save
            // saves) does not count.
            if (Array.from(document.querySelectorAll('dialog[open]')).some((dialog) => !(this.$refs.form?.contains(dialog) && dialog.closest('[data-record-side]')))) {
                return;
            }

            this.$refs.form.requestSubmit();
        },

        /**
         * After a failed save: bring the first field with an error into view (after Livewire has morphed the page).
         */
        scrollToError() {
            requestAnimationFrame(() => {
                // An error in a tab that stayed closed is skipped for one that is shown.
                const errors = Array.from(this.$root.querySelectorAll('[data-flux-error]:not(.hidden)'));
                const error = errors.find((element) => element.checkVisibility?.() ?? true) ?? errors[0];

                if (!error) {
                    return;
                }

                const field = error.closest('[data-flux-field]') ?? error.parentElement ?? error;
                field.scrollIntoView({ block: 'center', behavior: 'smooth' });
                field.querySelector('input:not([type=hidden]), textarea, select')?.focus({ preventScroll: true });
            });
        },

        onNavigate(event) {
            if (!this.leaving && !event.detail.history && this.isDirty()) {
                event.preventDefault();
                this.pendingUrl = event.detail.url.toString();
                this.$flux.modal(leaveModal).show();
            }
        },

        onUnload(event) {
            if (!this.leaving && this.isDirty()) {
                event.preventDefault();
                event.returnValue = '';
            }
        },

        leave() {
            this.leaving = true;
            this.$flux.modal(leaveModal).close();
            window.Livewire.navigate(this.pendingUrl);
        },
    };
}

/**
 * Alpine component of a form on the core `Hata\Forms\Form`: a resource's form
 * (resources/views/partials/admin/resources/form.blade.php) and a Hata page's (partials/admin/forms/form.blade.php).
 * Its values are `data` (without the rich text fields) and, on a resource's form, the rows of its `HasMany` fields
 * (`children`) and the registered cards' `extensions`. Saving without leaving the page gets `record-saved` from the
 * server, with the record's new title on a resource's form and none on a page's; "Save and go" in the leave dialog
 * saves, and once the form is stored the server sends `form-leave` with the address to go to (the one it checked), and
 * the browser navigates there itself: a server redirect would land on the page Livewire prefetched before the save,
 * and the save's toast, shown here, stays through the navigation in the persisted toast stack.
 *
 * On a publishing resource's form (`publishing`: the saved state, the site's time when the page was rendered and the
 * Save labels) its `publication` counts as a value too, and Save is labelled by what it will do (`saveLabel()`), as
 * the entry form does: Publish or Schedule a record that is not that yet, Save draft for a draft (new or saved),
 * else Save. The header's button and the sticky bar's show the same label.
 */
export function adminForm({ readonly, leaveModal, editorModels, publishing = null, address = null }) {
    // The slug suggestion waits for the title to rest 400 ms; a later one, or a slug typed meanwhile, wins.
    let slugTimer = null;
    let slugTicket = 0;

    // The site's clock runs on from the time the page was rendered, as in the entry form.
    const clockOffset = publishing ? new Date(publishing.nowLocal).getTime() - Date.now() : 0;
    const pad = (number) => String(number).padStart(2, '0');
    const siteNow = () => {
        const now = new Date(Date.now() + clockOffset);

        return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
    };

    return {
        ...recordForm({
            readonly,
            leaveModal,
            values: (wire) => {
                const data = JSON.parse(JSON.stringify(wire.data ?? {}));

                editorModels.forEach((name) => delete data[name]);

                return [data, wire.children ?? {}, wire.extensions ?? {}, wire.publication ?? null, wire.address ?? null];
            },
        }),

        savedState: publishing?.savedState ?? null,

        // The Address card's host (its tooltip) and the paths of the parents chosen in a search dialog.
        host: address?.host ?? '',
        addressPaths: address?.known ?? {},

        /**
         * The path in front of the slug, following the parent fields without a request, as the entry form does: the
         * first parent field holding a record (the tree's, then the `under()` one's) gives its path, read from its
         * option (`data-path`) or, for a dialog's choice or a parent the select does not list, from what the server
         * or the dialog said; none gives the root.
         */
        addressPrefix() {
            if (!address) {
                return '';
            }

            for (const name of address.parents) {
                const id = String(this.$wire.data?.[name] ?? '');

                if (id === '') {
                    continue;
                }

                const path = optionPath(this.$root.querySelector(`[data-address-parent="${CSS.escape(name)}"]`), id) || this.addressPaths[name]?.[id];

                return address.root + (path ? `${path}/` : '');
            }

            return address.root;
        },

        /**
         * While a new record's slug follows its title (`$wire.address.follows`), the slug the title gives, 400 ms
         * after it stops changing (`slugFromTitle()`: no query, nothing rendered). Called by a title field's
         * `afterStateUpdatedJs('followSlug($state)')`; a form without an Address card or a read-only one ignores it.
         */
        followSlug(title) {
            if (readonly || !address?.isNew || !this.$wire.address?.follows) {
                return;
            }

            clearTimeout(slugTimer);
            slugTimer = setTimeout(async () => {
                const mine = ++slugTicket;
                const slug = await this.$wire.slugFromTitle(String(title ?? ''));

                if (mine === slugTicket && this.$wire.address?.follows && typeof slug === 'string') {
                    // `auto` tells the server the slug is the title's, to be made free on Save
                    this.$wire.$set('address.auto', slug, false);
                    this.$wire.$set('address.slug', slug, false);
                }
            }, 400);
        },

        /**
         * Typing a slug takes it over from the title; emptying it lets it follow the title again (a new record only:
         * a saved record's slug never follows).
         */
        onSlugInput(event) {
            if (readonly || !address?.isNew) {
                return;
            }

            const follows = String(event.target.value ?? '').trim() === '';

            slugTicket++;
            this.$wire.$set('address.follows', follows, false);
        },

        /**
         * The search result preview of the SEO section (`<x-hata::admin.seo-preview>`): the address as a search engine
         * shows it (host › path), the title (`titleField`, else `fallbackTitle` and the site name) and the description
         * (`descriptionField`, else `fallbackDescription`). Read from the form's state in the browser, no request.
         */
        seoAddress() {
            const path = (this.addressPrefix() || '/') + String(this.$wire.address?.slug ?? '');

            return (this.host + path).replace(/\/+$/, '').split('/').filter((part) => part !== '').join(' › ');
        },

        seoValue(name) {
            return String(String(name).split('.').reduce((value, key) => value?.[key], this.$wire.data) ?? '').trim();
        },

        onAddressParent({ name, id, path } = {}) {
            if (!address || typeof name !== 'string' || typeof id !== 'string') {
                return;
            }

            this.addressPaths = { ...this.addressPaths, [name]: { ...(this.addressPaths[name] ?? {}), [id]: String(path ?? '') } };
        },

        isScheduled() {
            const date = String(this.$wire.publication?.published_at ?? '');

            return this.$wire.publication?.status === 'published' && date !== '' && date > siteNow();
        },

        publishesNow() {
            return this.$wire.publication?.status === 'published' && String(this.$wire.publication?.published_at ?? '') === '';
        },

        /**
         * The state the Publication card's values give (`draft`, `scheduled` or `published`): what the header's
         * Publication button shows when the card is in a flyout (`publicationPlacement()` `modal`), following the
         * card without a request.
         */
        publicationSummary() {
            if (this.$wire.publication?.status !== 'published') {
                return 'draft';
            }

            return this.isScheduled() ? 'scheduled' : 'published';
        },

        saveLabel() {
            const labels = publishing?.saveLabels;

            if (!labels) {
                return '';
            }

            if (this.$wire.publication?.status === 'published') {
                if (this.isScheduled()) {
                    return this.savedState === 'scheduled' ? labels.save : labels.schedule;
                }

                return this.savedState === 'published' ? labels.save : labels.publish;
            }

            return labels.draft;
        },

        onSaved({ title, state } = {}) {
            if (typeof title === 'string') {
                document.title = title;
            }

            if (typeof state === 'string') {
                this.savedState = state;
            }

            this.markSaved();
        },

        saveAndGo() {
            this.$flux.modal(leaveModal).close();
            this.$wire.saveAndGo(this.pendingUrl);
        },

        onLeave({ url } = {}) {
            if (typeof url !== 'string' || url === '') {
                return;
            }

            this.leaving = true;
            window.Livewire.navigate(url);
        },
    };
}
