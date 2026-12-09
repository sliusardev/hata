/**
 * Alpine component of <x-hata::admin.rich-text>: the toolbar state and its menus (text style, alignment, insert), the
 * table bar, the link form, the image bar (alignment, width, caption, alt text, replace, remove), the video form and
 * bar, the word count, fullscreen and the HTML mode around a Tiptap editor. Tiptap itself
 * (./rich-text.js) is imported on init, so it is a separate chunk. The editor registers only the extensions of the
 * field's buttons; the toolbar (drawn by the Blade component) shows only those buttons.
 *
 * The editor writes its HTML into the bound Livewire property without a request ($wire.set(name, html, false)),
 * 300 ms after the last change, and again synchronously whenever the component starts any Livewire action while an
 * edit is still unwritten (an action interceptor runs before Livewire collects the property updates), so a save
 * right after typing carries the latest text and an untouched body is never sent back. An empty document is handed over as ''. The editor never reads the property back after init:
 * a server round trip does not reset it.
 *
 * In the HTML mode (the `source` button) the body is pretty-printed HTML in a code editor (CodeMirror, from
 * ./rich-text-source.js, imported the first time the mode is opened; a plain textarea stands in while it loads). Its text
 * is written to the property the same way, so Save in the HTML mode saves that text (the server cleans it with the
 * field's buttons). Going back lists the tags the field cannot hold, to go back to the HTML or remove them; the text then
 * replaces the editor's content, with a new undo history.
 *
 * The editor instance is kept in the closure, not in Alpine's reactive data: ProseMirror breaks behind a Proxy.
 */

const SYNC_DELAY = 300;

const COUNT_DELAY = 150;

/**
 * The marks and blocks whose button shows whether the selection has them.
 */
const MARKS = ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'code', 'bulletList', 'orderedList', 'blockquote', 'link', 'codeBlock'];

const ALIGNMENTS = ['start', 'center', 'end', 'justify'];

/**
 * The table bar's state while the selection is outside a table (see tableState() in ./rich-text.js).
 */
const NO_TABLE = { active: false, headerRow: false, canMerge: false, canSplit: false, canDeleteRow: false, canDeleteColumn: false };

/**
 * The table bar's commands, as Tiptap names them.
 */
const TABLE_COMMANDS = ['addRowBefore', 'addRowAfter', 'deleteRow', 'addColumnBefore', 'addColumnAfter', 'deleteColumn', 'toggleHeaderRow', 'mergeCells', 'splitCell', 'deleteTable'];

/**
 * @param {{
 *   model: string, target: string, id: string, images?: Record<string, string>, readonly?: boolean, locale?: string,
 *   labelledBy?: string|null, buttons?: string[]|null, wordCount?: boolean, captionPlaceholder?: string,
 *   counts?: { locale: string, words: Record<string, string>, characters: Record<string, string> }|null,
 *   summaryPlaceholder?: string, allowedTags?: string[], sourceLabel?: string,
 * }} config
 */
export default function richText({ model, target, id, images = {}, readonly = false, locale = '', labelledBy = null, buttons = null, wordCount = false, captionPlaceholder = '', counts = null, summaryPlaceholder = '', allowedTags = [], sourceLabel = '' }) {
    let editor = null;
    let module = null;
    let timer = null;
    let countTimer = null;
    let pending = false;
    let stopIntercepting = null;
    let destroyed = false;
    let selectedImagePos = null;
    let videoReplaceAt = null;
    let pageOverflow = null;
    let sourceModule = null;
    let code = null;
    // The HTML mode's text as it was opened: going back without a change leaves the editor as it was.
    let sourceStart = '';
    const marks = buttons === null ? MARKS : MARKS.filter((name) => buttons.includes(name));
    const aligns = buttons === null || buttons.some((name) => name.startsWith('align'));
    const tables = buttons === null || buttons.includes('table');
    const plurals = counts ? new Intl.PluralRules(counts.locale) : null;
    const numbers = counts ? new Intl.NumberFormat(counts.locale) : null;

    return {
        ready: false,
        failed: false,
        active: Object.fromEntries(MARKS.map((name) => [name, false])),
        block: 'paragraph',
        align: null,
        table: { ...NO_TABLE },
        menu: null,
        fullscreen: false,
        countText: '',
        canUndo: false,
        canRedo: false,
        linkOpen: false,
        linkHref: '',
        linkNewTab: false,
        linkInvalid: false,
        // Whether the focus is anywhere in the box (the text, a bar, the alt field): the figure bars show only then.
        hasFocus: false,
        imageSelected: false,
        imageAlt: '',
        imageAlign: 'center',
        imageWrap: false,
        imageWidth: '100',
        figureCaption: false,
        videoSelected: false,
        videoOpen: false,
        videoUrl: '',
        videoInvalid: false,
        videoChanging: false,
        // The HTML mode: on, CodeMirror ready (the textarea stands in until then), the tags going back would drop.
        source: false,
        codeReady: false,
        dropped: [],

        async init() {
            try {
                module = await import('./rich-text.js');
            } catch {
                this.failed = true;

                return;
            }

            if (destroyed) {
                return;
            }

            const value = this.$wire.get(model);

            editor = module.createEditor({
                element: this.$refs.content,
                content: typeof value === 'string' ? value : '',
                images,
                buttons,
                wordCount,
                captionPlaceholder,
                summaryPlaceholder,
                editable: !readonly,
                id,
                labelledBy,
                onUpdate: () => this.queueSync(),
                onStateChange: (transaction) => this.refresh(transaction),
                onLinkShortcut: () => this.openLink(),
            });

            if (!readonly) {
                stopIntercepting = this.$wire.$intercept(() => this.sync());
            }

            this.ready = true;
            this.refresh(null);
            this.updateCount();
        },

        destroy() {
            destroyed = true;
            clearTimeout(timer);
            clearTimeout(countTimer);

            if (this.fullscreen) {
                this.toggleFullscreen();
            }

            stopIntercepting?.();
            code?.destroy();
            code = null;
            editor?.destroy();
            editor = null;
        },

        /**
         * Called for edits only (a focus or click that makes the editor append an empty paragraph is not one, see
         * isContentEdit()). The first edit after a write tells the page through the bubbling `rich-text:changed`
         * event, so a form can count the editor as changed without comparing HTML.
         */
        queueSync() {
            if (!pending) {
                this.$el.dispatchEvent(new CustomEvent('rich-text:changed', { bubbles: true, detail: { model } }));
            }

            pending = true;
            clearTimeout(timer);
            timer = setTimeout(() => this.sync(), SYNC_DELAY);
        },

        /**
         * Write the editor's HTML into the bound property now, without a request, if an edit is unwritten.
         */
        sync() {
            clearTimeout(timer);
            timer = null;

            if (!editor || readonly || !pending) {
                return;
            }

            pending = false;

            if (this.source) {
                const text = this.sourceText();

                this.$wire.set(model, text.trim() === '' ? '' : text, false);

                return;
            }

            this.$wire.set(model, editor.isEmpty ? '' : editor.getHTML(), false);
        },

        /**
         * The HTML mode's text: CodeMirror's, or the textarea's while CodeMirror loads.
         */
        sourceText() {
            return code ? code.getText() : (this.$refs.sourceText?.value ?? '');
        },

        /**
         * Switch to the HTML mode, or back to the visual editor.
         */
        async toggleSource() {
            if (!editor || readonly) {
                return;
            }

            if (this.source) {
                this.leaveSource();

                return;
            }

            this.menu = null;
            this.linkOpen = false;
            this.videoOpen = false;
            this.dropped = [];

            const html = editor.isEmpty ? '' : editor.getHTML();

            sourceStart = sourceModule ? sourceModule.prettyHtml(html) : html;
            this.$refs.sourceText.value = sourceStart;
            this.source = true;

            if (code) {
                code.setText(sourceStart);
                this.$nextTick(() => code.focus());

                return;
            }

            this.$nextTick(() => this.$refs.sourceText.focus());

            try {
                sourceModule ??= await import('./rich-text-source.js');
            } catch {
                // The textarea stays: the mode still works without the code editor.
                return;
            }

            if (destroyed || !this.source || code) {
                return;
            }

            // Pretty-printed now that the printer is here, unless something was typed meanwhile.
            const typed = this.$refs.sourceText.value !== sourceStart;
            const text = typed ? this.$refs.sourceText.value : sourceModule.prettyHtml(html);

            if (!typed) {
                sourceStart = text;
            }

            code = sourceModule.createSourceEditor({
                parent: this.$refs.source,
                text,
                label: sourceLabel,
                onChange: () => this.onSourceInput(),
            });
            this.codeReady = true;
            this.$nextTick(() => code.focus());
        },

        onSourceInput() {
            this.dropped = [];
            this.queueSync();
        },

        /**
         * Back to the visual editor; first, the tags it would drop are listed for the editor to decide.
         */
        leaveSource(force = false) {
            const text = this.sourceText();

            if (text !== sourceStart) {
                const dropped = sourceModule ? sourceModule.droppedTags(text, allowedTags) : [];

                if (dropped.length > 0 && !force) {
                    this.dropped = dropped;

                    return;
                }

                this.source = false;
                module.replaceContent(editor, text);
                // The editor's HTML (without what it dropped) is what the property holds from now on.
                pending = true;
                this.sync();
                this.refresh(null);
                this.updateCount();
            }

            this.dropped = [];
            this.source = false;
            this.$nextTick(() => editor?.commands.focus());
        },

        /**
         * The dropped-tags notice: stay in the HTML to fix it.
         */
        backToSource() {
            this.dropped = [];
            this.$nextTick(() => (code ? code.focus() : this.$refs.sourceText.focus()));
        },

        /**
         * Toolbar state from the editor: active marks and blocks, undo/redo, the selected image. A transaction that
         * changed neither the document, the selection nor the stored marks changes nothing here; undo/redo only
         * change with the document. Only values that differ are assigned, so Alpine re-renders only those.
         */
        refresh(transaction) {
            if (!editor || (transaction && !transaction.docChanged && !transaction.selectionSet && !transaction.storedMarksSet)) {
                return;
            }

            marks.forEach((name) => {
                const isActive = editor.isActive(name);

                if (this.active[name] !== isActive) {
                    this.active[name] = isActive;
                }
            });

            const level = [2, 3, 4].find((candidate) => editor.isActive('heading', { level: candidate }));
            const block = level ? `h${level}` : 'paragraph';

            if (this.block !== block) {
                this.block = block;
            }

            const align = aligns ? (ALIGNMENTS.find((candidate) => editor.isActive({ textAlign: candidate })) ?? null) : null;

            if (this.align !== align) {
                this.align = align;
            }

            if (tables) {
                const table = module.tableState(editor);

                Object.entries(table).forEach(([key, value]) => {
                    if (this.table[key] !== value) {
                        this.table[key] = value;
                    }
                });
            }

            if (transaction?.docChanged && wordCount) {
                clearTimeout(countTimer);
                countTimer = setTimeout(() => this.updateCount(), COUNT_DELAY);
            }

            if (!transaction || transaction.docChanged) {
                const canUndo = editor.can().undo();
                const canRedo = editor.can().redo();

                if (this.canUndo !== canUndo) {
                    this.canUndo = canUndo;
                }

                if (this.canRedo !== canRedo) {
                    this.canRedo = canRedo;
                }
            }

            const figure = module.figureState(editor);
            const image = figure?.type === 'mediaImage' ? figure : null;
            const video = figure?.type === 'videoEmbed';

            if (this.imageSelected !== (image !== null)) {
                this.imageSelected = image !== null;
            }

            if (this.videoSelected !== video) {
                this.videoSelected = video;
            }

            // The alt field is filled when another image is selected, not on its own edits (keeps the caret).
            if (image && selectedImagePos !== image.pos) {
                this.imageAlt = image.attrs.alt ?? '';
            }

            selectedImagePos = image ? image.pos : null;

            if (image) {
                if (this.imageAlign !== image.attrs.align) {
                    this.imageAlign = image.attrs.align;
                }

                const wrap = Boolean(image.attrs.wrap) && image.attrs.align !== 'center';

                if (this.imageWrap !== wrap) {
                    this.imageWrap = wrap;
                }

                if (this.imageWidth !== image.attrs.width) {
                    this.imageWidth = image.attrs.width;
                }
            }

            const caption = Boolean(figure?.attrs.caption);

            if (this.figureCaption !== caption) {
                this.figureCaption = caption;
            }
        },

        command(name) {
            if (!editor) {
                return;
            }

            const chain = editor.chain().focus();
            const commands = {
                bold: () => chain.toggleBold(),
                italic: () => chain.toggleItalic(),
                underline: () => chain.toggleUnderline(),
                strike: () => chain.toggleStrike(),
                subscript: () => chain.toggleSubscript(),
                superscript: () => chain.toggleSuperscript(),
                code: () => chain.toggleCode(),
                bulletList: () => chain.toggleBulletList(),
                orderedList: () => chain.toggleOrderedList(),
                blockquote: () => chain.toggleBlockquote(),
                codeBlock: () => chain.toggleCodeBlock(),
                horizontalRule: () => chain.setHorizontalRule(),
                // A table goes in with a header row; never inside another table.
                table: () => (this.table.active ? null : chain.insertTable({ rows: 3, cols: 3, withHeaderRow: true })),
                ...Object.fromEntries(TABLE_COMMANDS.map((name) => [name, () => chain[name]()])),
                details: () => chain.setDetails(),
                clearFormatting: () => module.clearFormatting(editor, chain),
                undo: () => chain.undo(),
                redo: () => chain.redo(),
            };

            commands[name]?.()?.run();
        },

        setBlock(value) {
            if (!editor) {
                return;
            }

            const level = { h2: 2, h3: 3, h4: 4 }[value];
            const chain = editor.chain().focus();

            (level ? chain.setHeading({ level }) : chain.setParagraph()).run();
            this.menu = null;
        },

        /**
         * Align the selected paragraphs and headings; the alignment they already have is taken off again.
         */
        setAlign(value) {
            if (!editor) {
                return;
            }

            const chain = editor.chain().focus();

            (this.align === value ? chain.unsetTextAlign() : chain.setTextAlign(value)).run();
            this.menu = null;
        },

        /**
         * Run an item of a menu (the insert menu) and close it.
         */
        menuCommand(name) {
            this.command(name);
            this.menu = null;
        },

        /**
         * Open a toolbar menu, or close it when it is the one open. Opened from the keyboard, the focus moves to its
         * first item; with the mouse it stays in the text (the buttons keep it with mousedown.prevent).
         */
        openMenu(name, event = null) {
            if (this.menu === name) {
                this.menu = null;

                return;
            }

            this.menu = name;

            if (event?.detail === 0) {
                this.$nextTick(() => this.$refs[`${name}Menu`]?.querySelector('button:not([disabled])')?.focus());
            }
        },

        /**
         * Close the open menu; from the keyboard the focus goes back to its button.
         */
        closeMenu(refocus = false) {
            const name = this.menu;
            this.menu = null;

            if (refocus && name) {
                this.$refs[`${name}Button`]?.focus();
            }
        },

        /**
         * Fill the whole window with the editor, or go back. The page behind does not scroll meanwhile; the content
         * and the Livewire property are not touched.
         */
        toggleFullscreen() {
            this.fullscreen = !this.fullscreen;
            this.menu = null;

            const root = document.documentElement;

            if (this.fullscreen) {
                pageOverflow = root.style.overflow;
                root.style.overflow = 'hidden';
            } else {
                root.style.overflow = pageOverflow ?? '';
                pageOverflow = null;
            }

            if (!destroyed) {
                this.source ? (code ? code.focus() : this.$refs.sourceText?.focus()) : editor?.commands.focus();
            }
        },

        /**
         * Escape closes the open menu first, then leaves fullscreen.
         */
        onEscape(event) {
            if (this.menu) {
                event.stopPropagation();
                this.closeMenu(!this.$refs.content.contains(document.activeElement));
            } else if (this.fullscreen) {
                event.stopPropagation();
                this.toggleFullscreen();
            }
        },

        /**
         * The line under the editor: "245 words · 1,532 characters", in the interface language's plural forms.
         */
        updateCount() {
            countTimer = null;

            if (!editor || !counts) {
                return;
            }

            const count = module.countText(editor);

            if (!count) {
                return;
            }

            const text = ['words', 'characters']
                .map((kind) => {
                    const forms = counts[kind];
                    const form = forms[plurals.select(count[kind])] ?? forms.other;

                    return form.replace('{count}', numbers.format(count[kind]));
                })
                .join(' · ');

            if (this.countText !== text) {
                this.countText = text;
            }
        },

        openLink() {
            if (!editor || readonly) {
                return;
            }

            const attributes = editor.getAttributes('link');
            this.linkHref = attributes.href ?? '';
            this.linkNewTab = attributes.target === '_blank';
            this.linkInvalid = false;
            this.videoOpen = false;
            this.linkOpen = true;
            this.$nextTick(() => this.$refs.linkInput?.focus());
        },

        closeLink() {
            this.linkOpen = false;
            editor?.commands.focus();
        },

        applyLink() {
            if (!editor) {
                return;
            }

            const href = module.normalizeHref(this.linkHref);

            if (href === '') {
                this.removeLink();

                return;
            }

            if (!module.isAllowedHref(href)) {
                this.linkInvalid = true;

                return;
            }

            const attributes = { href, target: this.linkNewTab ? '_blank' : null };

            if (editor.state.selection.empty && !editor.isActive('link')) {
                // Nothing selected: the address becomes the link's text, and typing after it is plain text again.
                module.insertLinkText(editor.chain().focus(), href, attributes).run();
            } else {
                editor.chain().focus().extendMarkRange('link').setLink(attributes).run();
            }

            this.linkOpen = false;
        },

        removeLink() {
            editor?.chain().focus().extendMarkRange('link').unsetLink().run();
            this.linkOpen = false;
        },

        /**
         * The record's language changed while the form is open (a new record's can).
         */
        setLocale(code) {
            locale = code;
        },

        /**
         * Ask the page's detached media picker for an image; only this editor reacts to the answer.
         */
        openImagePicker() {
            window.dispatchEvent(new CustomEvent('media-picker:open', { detail: { target, locale } }));
        },

        onPicked(detail) {
            const replacing = detail?.target === `${target}:replace`;

            if (!editor || readonly || !editor.schema.nodes.mediaImage || (detail?.target !== target && !replacing) || !detail.id || !detail.url) {
                return;
            }

            const figure = replacing ? module.figureState(editor) : null;

            if (figure?.type === 'mediaImage') {
                selectedImagePos = null;
                module.updateFigure(editor, figure.pos, { mediaId: String(detail.id), alt: detail.alt ?? '', src: detail.url });

                return;
            }

            module
                .insertImage(editor.chain().focus(), editor.state, {
                    mediaId: String(detail.id),
                    alt: detail.alt ?? '',
                    src: detail.url,
                })
                .run();
        },

        /**
         * Ask the media picker for another file for the selected image; its alignment, width and caption stay.
         */
        replaceImage() {
            window.dispatchEvent(new CustomEvent('media-picker:open', { detail: { target: `${target}:replace`, locale } }));
        },

        updateAlt() {
            if (!editor || !this.imageSelected) {
                return;
            }

            const figure = module.figureState(editor);

            if (figure?.type === 'mediaImage') {
                module.updateFigure(editor, figure.pos, { alt: this.imageAlt }, { focus: false });
            }
        },

        /**
         * Image bar: alignment and width of the selected image.
         */
        setImage(attributes) {
            const figure = editor ? module.figureState(editor) : null;

            if (figure?.type !== 'mediaImage') {
                return;
            }

            // A centred image has nothing to wrap text around.
            const wrap = attributes.align === 'center' ? { wrap: false } : {};

            module.updateFigure(editor, figure.pos, { ...attributes, ...wrap });
        },

        /**
         * Image bar: wrap (text flows beside a start or end image) or break (the image on a line of its own).
         */
        setWrap(on) {
            const figure = editor ? module.figureState(editor) : null;

            if (figure?.type === 'mediaImage' && (!on || figure.attrs.align !== 'center')) {
                module.updateFigure(editor, figure.pos, { wrap: on });
            }
        },

        toggleCaption() {
            const figure = editor ? module.figureState(editor) : null;

            if (figure) {
                module.setFigureCaption(editor, figure.pos, !figure.attrs.caption);
            }
        },

        removeFigure() {
            const figure = editor ? module.figureState(editor) : null;

            if (figure) {
                module.removeFigure(editor, figure.pos);
            }
        },

        /**
         * The video form: empty to insert a video, or with the selected video's link to change it.
         */
        openVideo(change = false) {
            if (!editor || readonly) {
                return;
            }

            const figure = change ? module.figureState(editor) : null;
            const video = figure?.type === 'videoEmbed' ? figure : null;

            videoReplaceAt = video ? video.pos : null;
            this.videoChanging = video !== null;
            this.videoUrl = video ? module.videoLinkOf(video.attrs) : '';
            this.videoInvalid = false;
            this.linkOpen = false;
            this.videoOpen = true;
            this.$nextTick(() => {
                this.$refs.videoInput?.focus();
                this.$refs.videoInput?.select();
            });
        },

        closeVideo() {
            this.videoOpen = false;
            videoReplaceAt = null;
            editor?.commands.focus();
        },

        applyVideo() {
            if (!editor) {
                return;
            }

            const video = module.parseVideoLink(this.videoUrl);

            if (!video) {
                this.videoInvalid = true;
                this.$refs.videoInput?.focus();

                return;
            }

            module.insertVideo(editor, video, videoReplaceAt);
            this.videoOpen = false;
            videoReplaceAt = null;
        },
    };
}

