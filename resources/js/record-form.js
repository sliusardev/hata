/**
 * What every admin record form does in the browser, whatever its fields: the "unsaved" mark and the leave-page
 * warning (a dialog for a navigation inside the admin, the browser's own for a reload or a closed tab), Ctrl/Cmd+S
 * and scrolling to the first error after a refused save. Used by the entry form (`entryForm`, entry-form.js) and the
 * resource form (`resourceForm` below).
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

            // Not while a dialog (a media picker, a confirmation) is open over the form.
            if (document.querySelector('dialog[open]')) {
                return;
            }

            this.$refs.form.requestSubmit();
        },

        /**
         * After a failed save: bring the first field with an error into view (after Livewire has morphed the page).
         */
        scrollToError() {
            requestAnimationFrame(() => {
                const error = this.$root.querySelector('[data-flux-error]:not(.hidden)');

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
 * Alpine component of a resource's form (resources/views/partials/admin/resources/form.blade.php): its values are
 * `data` (without the rich text fields), the rows of its `HasMany` fields (`children`) and the registered cards'
 * `extensions`. Saving a stored record does not
 * leave the page (the server answers with `record-saved`); "Save and go" in the leave dialog saves, and the server
 * goes on to the page the user was leaving for once the record is stored.
 */
export function resourceForm({ readonly, leaveModal, editorModels }) {
    return {
        ...recordForm({
            readonly,
            leaveModal,
            values: (wire) => {
                const data = JSON.parse(JSON.stringify(wire.data ?? {}));

                editorModels.forEach((name) => delete data[name]);

                return [data, wire.children ?? {}, wire.extensions ?? {}];
            },
        }),

        onSaved({ title }) {
            document.title = title;
            this.markSaved();
        },

        saveAndGo() {
            this.$flux.modal(leaveModal).close();
            this.$wire.saveAndGo(this.pendingUrl);
        },
    };
}
