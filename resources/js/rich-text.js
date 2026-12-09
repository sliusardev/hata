/**
 * The Tiptap editor behind <x-hata::admin.rich-text>. Loaded with import() by the richText Alpine component, so Vite
 * puts Tiptap in its own chunk that only pages with an editor download.
 *
 * Every editor registers only the extensions of its field's buttons (Hata\Support\Content\EditorButtons), so its
 * schema allows exactly what the server keeps for that field (BodySanitizer::clean($html, $buttons)): paragraphs and
 * line breaks always, everything else only with its button. Markup the schema does not know is reduced to its text
 * when it is pasted or loaded (an h1 becomes a paragraph, a table of a field without tables leaves its text), and the
 * keyboard shortcuts of a switched-off button do nothing.
 */

import { Editor, Extension, Node, findParentNode, mergeAttributes } from '@tiptap/core';
import { Fragment } from '@tiptap/pm/model';
import { EditorState, NodeSelection, Plugin, Selection, TextSelection } from '@tiptap/pm/state';
import { TableMap } from '@tiptap/pm/tables';
import StarterKit from '@tiptap/starter-kit';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import TextAlign from '@tiptap/extension-text-align';
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table';
import { CharacterCount } from '@tiptap/extensions';
import { videoFits } from './video-link.js';

const ALLOWED_SCHEME = /^(https?|mailto|tel):/i;
const ANY_SCHEME = /^[a-z][a-z0-9+.-]*:/i;
const MEDIA_ID = /^[1-9][0-9]*$/;

/**
 * Every button, as EditorButtons::ALL: an editor without a list of buttons has them all.
 */
export const ALL_BUTTONS = [
    'bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'code', 'link', 'h2', 'h3', 'h4',
    'alignStart', 'alignCenter', 'alignEnd', 'alignJustify', 'bulletList', 'orderedList', 'blockquote', 'codeBlock',
    'horizontalRule', 'table', 'attachFiles', 'details', 'clearFormatting', 'undo', 'redo', 'video', 'source',
    'fullscreen',
];

/**
 * The `text-align` each alignment button stores (EditorButtons::ALIGNMENTS): logical values, never left/right.
 */
export const ALIGNMENTS = { alignStart: 'start', alignCenter: 'center', alignEnd: 'end', alignJustify: 'justify' };

/**
 * The link addresses the server keeps: http, https, mailto, tel and relative addresses.
 */
export function isAllowedHref(href) {
    const value = String(href ?? '').replace(/[\s\u0000-\u001f]/g, '');

    return value !== '' && (ALLOWED_SCHEME.test(value) || !ANY_SCHEME.test(value));
}

/**
 * The alignments and widths an image figure stores (FixedValueAttributeSanitizer); centred at full width is written
 * as no attribute at all, so a bare figure (and an older body's bare image) means the same.
 */
export const FIGURE_ALIGNMENTS = ['start', 'center', 'end'];

export const FIGURE_WIDTHS = ['25', '50', '75', '100'];

const DEFAULT_ALIGN = 'center';

const DEFAULT_WIDTH = '100';

/**
 * The figure nodes: a library image and a video.
 */
const FIGURES = ['mediaImage', 'videoEmbed'];

/**
 * The figure's own image (an image figure) or the element itself (an older body's bare image).
 */
function figureImage(element) {
    return element.localName === 'img' ? element : element.querySelector(':scope > img[data-media-id]');
}

/**
 * The caption element to read a figure's caption from; an empty one when it has none, so the parser never reads the
 * figure's image as caption text.
 */
function figureCaption(element) {
    return (element.localName === 'figure' && element.querySelector(':scope > figcaption')) || document.createElement('figcaption');
}

/**
 * Editor-only presentation of a figure (an image or a video): the figure is drawn by a node view whose caption is the
 * editable part; a click on the picture selects the whole figure (ProseMirror selects only atoms on a plain click).
 * Enter in a caption leaves it for a new paragraph after the figure; Backspace in an empty caption takes the caption
 * off and selects the figure.
 */
function figureBehaviour(name) {
    return {
        addProseMirrorPlugins() {
            return [
                new Plugin({
                    // A caret that lands in a figure without a caption (a click beside the picture, the arrow keys)
                    // moves on past it, the way it was going, so nothing is ever typed into a hidden caption and the
                    // figure's bar does not open: only a click on the picture selects a figure.
                    appendTransaction: (transactions, oldState, state) => {
                        const { selection } = state;
                        const { $from } = selection;

                        if (!(selection instanceof TextSelection) || !inHiddenCaption($from)) {
                            return null;
                        }

                        const backward = oldState.selection.from >= $from.after();

                        return state.tr.setSelection(caretPast(state.doc, $from, backward ? -1 : 1) ?? caretPast(state.doc, $from, backward ? 1 : -1) ?? NodeSelection.create(state.doc, $from.before()));
                    },
                    props: {
                        handleClickOn: (view, pos, node, nodePos, event) => {
                            if (node.type.name !== name || event.target.closest?.('figcaption')) {
                                return false;
                            }

                            view.dispatch(view.state.tr.setSelection(NodeSelection.create(view.state.doc, nodePos)));

                            return true;
                        },
                    },
                }),
            ];
        },

        addKeyboardShortcuts() {
            const inCaption = () => {
                const { $from, empty } = this.editor.state.selection;

                return empty && $from.parent.type.name === name ? $from : null;
            };

            return {
                Enter: () => {
                    const $from = inCaption();

                    if (!$from) {
                        return false;
                    }

                    const after = $from.after();

                    return this.editor
                        .chain()
                        .insertContentAt(after, { type: 'paragraph' })
                        .command(({ tr }) => {
                            tr.setSelection(TextSelection.create(tr.doc, after + 1));

                            return true;
                        })
                        .run();
                },
                Backspace: () => {
                    const $from = inCaption();

                    if (!$from || $from.parent.content.size > 0) {
                        return false;
                    }

                    return setFigureCaption(this.editor, $from.before(), false);
                },
            };
        },
    };
}

/**
 * Whether a position is in the caption of a figure whose caption is off.
 */
function inHiddenCaption($pos) {
    return $pos.depth > 0 && FIGURES.includes($pos.parent.type.name) && !$pos.parent.attrs.caption;
}

/**
 * The nearest text position past the figure holding `$pos`, in a direction, skipping other figures without a caption;
 * null when there is none that way.
 */
function caretPast(doc, $pos, direction) {
    let $edge = doc.resolve(direction > 0 ? $pos.after() : $pos.before());

    for (;;) {
        const found = Selection.findFrom($edge, direction, true);

        if (!found || !inHiddenCaption(found.$from)) {
            return found;
        }

        $edge = doc.resolve(direction > 0 ? found.$from.after() : found.$from.before());
    }
}

/**
 * A command that puts the caret in the paragraph after the figure just inserted (one is added when the figure is
 * last or followed by something that is not a text block), so typing goes on below it instead of replacing it.
 */
function caretAfterFigure(type) {
    return ({ tr }) => {
        const { $from } = tr.selection;
        let end = null;

        for (let depth = $from.depth; depth > 0 && end === null; depth--) {
            if ($from.node(depth).type.name === type) {
                end = $from.after(depth);
            }
        }

        if (end === null && $from.nodeBefore?.type.name === type) {
            end = $from.pos;
        }

        if (end === null) {
            return true;
        }

        const next = tr.doc.resolve(end).nodeAfter;

        if (!next || !next.isTextblock || FIGURES.includes(next.type.name)) {
            tr.insert(end, tr.doc.type.schema.nodes.paragraph.create());
        }

        tr.setSelection(TextSelection.create(tr.doc, end + 1));

        return true;
    };
}

/**
 * A figure's view in the editor: the picture part (not editable) and the caption, hidden while the caption is off.
 */
function figureView(node, drawPicture, captionPlaceholder) {
    const dom = document.createElement('figure');
    const picture = drawPicture.create();
    const caption = document.createElement('figcaption');

    picture.contentEditable = 'false';
    caption.dataset.placeholder = captionPlaceholder;
    dom.append(picture, caption);

    const draw = (current) => {
        drawPicture.update(picture, current, dom);
        caption.hidden = !current.attrs.caption && current.content.size === 0;
        caption.classList.toggle('is-empty', current.content.size === 0);
    };

    draw(node);

    return {
        dom,
        contentDOM: caption,
        update: (updated) => {
            if (updated.type !== node.type) {
                return false;
            }

            node = updated;
            draw(updated);

            return true;
        },
        // The picture is drawn here, not by ProseMirror: its changes (an image loading) are not edits.
        ignoreMutation: (mutation) => !caption.contains(mutation.target),
    };
}

/**
 * An image of the media library, in a figure: stored as
 * `<figure data-align data-width data-wrap><img data-media-id alt><figcaption>…</figcaption></figure>`, without
 * `data-align` when centred, `data-wrap="true"` only when the text flows beside a start or end figure, without `data-width` at full width and without `figcaption` when the caption is empty. An older body's
 * bare `<img data-media-id>` is read as a centred, full-width figure. The `src` only shows the file in the editor
 * (from the picker, or from the id => url map for a body that is opened again); the server drops it.
 */
const MediaImage = Node.create({
    name: 'mediaImage',
    group: 'block',
    content: 'inline*',
    draggable: true,
    selectable: true,
    isolating: true,
    defining: true,

    addOptions() {
        return { images: {}, captionPlaceholder: '' };
    },

    addAttributes() {
        return {
            mediaId: {
                default: null,
                parseHTML: (element) => figureImage(element)?.getAttribute('data-media-id') ?? null,
                rendered: false,
            },
            alt: {
                default: '',
                parseHTML: (element) => figureImage(element)?.getAttribute('alt') ?? '',
                rendered: false,
            },
            src: {
                default: null,
                parseHTML: (element) => {
                    const image = figureImage(element);

                    return this.options.images[image?.getAttribute('data-media-id')] ?? image?.getAttribute('src') ?? null;
                },
                rendered: false,
            },
            align: {
                default: DEFAULT_ALIGN,
                parseHTML: (element) => {
                    const value = element.localName === 'figure' ? element.getAttribute('data-align') : null;

                    return FIGURE_ALIGNMENTS.includes(value) ? value : DEFAULT_ALIGN;
                },
                rendered: false,
            },
            width: {
                default: DEFAULT_WIDTH,
                parseHTML: (element) => {
                    const value = element.localName === 'figure' ? element.getAttribute('data-width') : null;

                    return FIGURE_WIDTHS.includes(value) ? value : DEFAULT_WIDTH;
                },
                rendered: false,
            },
            // Text flows beside the figure: only with a start or end alignment.
            wrap: {
                default: false,
                parseHTML: (element) =>
                    element.localName === 'figure' && element.getAttribute('data-wrap') === 'true' && ['start', 'end'].includes(element.getAttribute('data-align')),
                rendered: false,
            },
            caption: {
                default: false,
                parseHTML: (element) => element.localName === 'figure' && element.querySelector(':scope > figcaption') !== null,
                rendered: false,
            },
        };
    },

    parseHTML() {
        const validImage = (element) => MEDIA_ID.test(figureImage(element)?.getAttribute('data-media-id') ?? '');

        return [
            {
                tag: 'figure',
                getAttrs: (element) => (!element.hasAttribute('data-embed') && validImage(element) ? null : false),
                contentElement: figureCaption,
            },
            {
                tag: 'img[data-media-id]',
                getAttrs: (element) => (validImage(element) ? null : false),
                contentElement: figureCaption,
            },
        ];
    },

    renderHTML({ node }) {
        const { mediaId, alt, src, align, width, wrap } = node.attrs;
        const figure = {};

        if (align !== DEFAULT_ALIGN) {
            figure['data-align'] = align;
        }

        if (wrap && align !== DEFAULT_ALIGN) {
            figure['data-wrap'] = 'true';
        }

        if (width !== DEFAULT_WIDTH) {
            figure['data-width'] = width;
        }

        const image = ['img', { 'data-media-id': mediaId, alt: alt ?? '', ...(src ? { src } : {}) }];

        return node.content.size > 0 ? ['figure', figure, image, ['figcaption', 0]] : ['figure', figure, image];
    },

    addNodeView() {
        const picture = {
            create: () => document.createElement('img'),
            update: (image, node, figure) => {
                // As stored: no attribute for centred or full width, so the editor draws what the page will.
                if (node.attrs.wrap && node.attrs.align !== DEFAULT_ALIGN) {
                    figure.dataset.wrap = 'true';
                } else {
                    delete figure.dataset.wrap;
                }

                [['align', DEFAULT_ALIGN], ['width', DEFAULT_WIDTH]].forEach(([key, fallback]) => {
                    if (node.attrs[key] === fallback) {
                        delete figure.dataset[key];
                    } else {
                        figure.dataset[key] = node.attrs[key];
                    }
                });
                image.alt = node.attrs.alt ?? '';
                image.dataset.mediaId = node.attrs.mediaId ?? '';

                if (node.attrs.src) {
                    image.getAttribute('src') !== node.attrs.src && image.setAttribute('src', node.attrs.src);
                } else {
                    image.removeAttribute('src');
                }
            },
        };

        return ({ node }) => figureView(node, picture, this.options.captionPlaceholder);
    },

    ...figureBehaviour('mediaImage'),
});

/**
 * A YouTube or Vimeo video, stored as `<figure data-embed data-id data-hash?>` with an optional `figcaption`; never an
 * iframe (BodyRenderer draws the player on the page). In the editor it shows as a quiet 16:9 card with the provider
 * and the video's id: no player and no request to the provider while editing.
 */
const VideoEmbed = Node.create({
    name: 'videoEmbed',
    group: 'block',
    content: 'inline*',
    draggable: true,
    selectable: true,
    isolating: true,
    defining: true,

    addOptions() {
        return { captionPlaceholder: '' };
    },

    addAttributes() {
        return {
            embed: { default: null, parseHTML: (element) => element.getAttribute('data-embed'), rendered: false },
            id: { default: null, parseHTML: (element) => element.getAttribute('data-id'), rendered: false },
            hash: { default: null, parseHTML: (element) => element.getAttribute('data-hash') || null, rendered: false },
            caption: {
                default: false,
                parseHTML: (element) => element.querySelector(':scope > figcaption') !== null,
                rendered: false,
            },
        };
    },

    parseHTML() {
        return [
            {
                tag: 'figure[data-embed]',
                getAttrs: (element) =>
                    videoFits(element.getAttribute('data-embed'), element.getAttribute('data-id'), element.getAttribute('data-hash') || null) ? null : false,
                contentElement: figureCaption,
            },
        ];
    },

    renderHTML({ node }) {
        const { embed, id, hash } = node.attrs;
        const figure = { 'data-embed': embed, 'data-id': id, ...(hash ? { 'data-hash': hash } : {}) };

        return node.content.size > 0 ? ['figure', figure, ['figcaption', 0]] : ['figure', figure];
    },

    addNodeView() {
        const picture = {
            create: () => {
                const card = document.createElement('div');
                card.className = 'rich-text-video';
                card.innerHTML =
                    '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M8 5.5v13a1 1 0 0 0 1.52.85l10.4-6.5a1 1 0 0 0 0-1.7L9.52 4.65A1 1 0 0 0 8 5.5Z"/></svg><span></span>';

                return card;
            },
            update: (card, node, figure) => {
                figure.dataset.embed = node.attrs.embed ?? '';
                card.querySelector('span').textContent = `${node.attrs.embed === 'vimeo' ? 'Vimeo' : 'YouTube'} · ${node.attrs.id}`;
            },
        };

        return ({ node }) => figureView(node, picture, this.options.captionPlaceholder);
    },

    ...figureBehaviour('videoEmbed'),
});

/**
 * A table as the server keeps it (EditorButtons, `table`): `table > tbody > tr > (th|td)`, spans above 1 only. Tiptap
 * writes a `colgroup` and a `min-width` style for column resizing, which is off here; the stored HTML has neither, so
 * a body saved and opened again gives the same HTML. In the editor the table is still drawn in Tiptap's scrolling
 * wrapper.
 */
const StoredTable = Table.extend({
    renderHTML({ HTMLAttributes }) {
        return ['table', mergeAttributes(this.options.HTMLAttributes, HTMLAttributes), ['tbody', 0]];
    },
});

/**
 * Cells keep only their spans: no column widths (no resizing) and no cell alignment (the server drops a cell's
 * style), neither read from pasted HTML nor written.
 */
const storedCell = (cell) =>
    cell.extend({
        addAttributes() {
            return {
                ...this.parent?.(),
                colwidth: { default: null, parseHTML: () => null, rendered: false },
                align: { default: null, parseHTML: () => null, rendered: false },
            };
        },
    });

/**
 * A collapsible section, stored as `<details open?><summary>…</summary><div data-type="details-content">…</div></details>`
 * (the only `div` the server keeps, EditorButtons `details`). In the editor it is always drawn open, as a box with its
 * title line on top, so the content can be edited; `open` (shown open on the page) is kept as loaded. A section can hold
 * anything the body can, other sections too.
 */
const Details = Node.create({
    name: 'details',
    group: 'block',
    content: 'detailsSummary detailsContent',
    defining: true,
    isolating: true,
    allowGapCursor: false,

    addAttributes() {
        return {
            open: {
                default: false,
                parseHTML: (element) => element.hasAttribute('open'),
                renderHTML: ({ open }) => (open ? { open: '' } : {}),
            },
        };
    },

    parseHTML() {
        return [{ tag: 'details' }];
    },

    renderHTML({ HTMLAttributes }) {
        return ['details', HTMLAttributes, 0];
    },

    addNodeView() {
        return () => {
            const dom = document.createElement('div');
            dom.className = 'rich-text-details';

            return { dom, contentDOM: dom };
        };
    },

    addCommands() {
        return {
            // The selected blocks become the content of a new section, with the caret in its (empty) title.
            setDetails:
                () =>
                ({ state, chain }) => {
                    const { $from, $to } = state.selection;
                    const range = $from.blockRange($to);

                    if (!range) {
                        return false;
                    }

                    const slice = state.doc.slice(range.start, range.end);

                    if (!state.schema.nodes.detailsContent.contentMatch.matchFragment(slice.content)?.validEnd) {
                        return false;
                    }

                    return chain()
                        .insertContentAt(
                            { from: range.start, to: range.end },
                            { type: this.name, content: [{ type: 'detailsSummary' }, { type: 'detailsContent', content: slice.toJSON()?.content ?? [] }] },
                        )
                        .setTextSelection(range.start + 2)
                        .run();
                },

            // The section goes, its title becoming a paragraph followed by its content.
            unsetDetails:
                () =>
                ({ state, chain }) => {
                    const details = findParentNode((node) => node.type.name === this.name)(state.selection);

                    if (!details) {
                        return false;
                    }

                    const [summary, content] = [details.node.child(0), details.node.child(1)];
                    const title = state.schema.nodes.paragraph.create(null, summary.content);
                    const blocks = [...(title.content.size > 0 ? [title.toJSON()] : []), ...(content.content.toJSON() ?? [])];

                    return chain()
                        .insertContentAt({ from: details.pos, to: details.pos + details.node.nodeSize }, blocks.length > 0 ? blocks : [{ type: 'paragraph' }])
                        .setTextSelection(details.pos + 1)
                        .run();
                },
        };
    },

    addKeyboardShortcuts() {
        const inSummary = () => {
            const { $from, empty } = this.editor.state.selection;

            return empty && $from.parent.type.name === 'detailsSummary' ? $from : null;
        };

        return {
            // Enter in the title goes on in the content (always shown in the editor).
            Enter: () => {
                const $from = inSummary();

                if (!$from) {
                    return false;
                }

                // The first valid place in the content: its first text, the first cell of a table or a figure itself.
                return this.editor.commands.command(({ tr, dispatch }) => {
                    if (dispatch) {
                        tr.setSelection(Selection.near(tr.doc.resolve($from.after() + 1), 1)).scrollIntoView();
                    }

                    return true;
                });
            },
            // Backspace at the start of the title takes the section away and keeps its text.
            Backspace: () => {
                const $from = inSummary();

                return $from !== null && $from.parentOffset === 0 ? this.editor.commands.unsetDetails() : false;
            },
        };
    },
});

/**
 * A section's title: one line of text, with a placeholder while it is empty.
 */
const DetailsSummary = Node.create({
    name: 'detailsSummary',
    content: 'text*',
    defining: true,
    isolating: true,
    selectable: false,

    addOptions() {
        return { placeholder: '' };
    },

    parseHTML() {
        return [{ tag: 'summary' }];
    },

    renderHTML() {
        return ['summary', 0];
    },

    addNodeView() {
        return ({ node }) => {
            const dom = document.createElement('div');
            dom.className = 'rich-text-summary';
            dom.dataset.placeholder = this.options.placeholder;
            dom.classList.toggle('is-empty', node.content.size === 0);

            return {
                dom,
                contentDOM: dom,
                update: (updated) => {
                    if (updated.type !== node.type) {
                        return false;
                    }

                    dom.classList.toggle('is-empty', updated.content.size === 0);

                    return true;
                },
                ignoreMutation: (mutation) => mutation.type === 'attributes' && mutation.target === dom,
            };
        };
    },
});

/**
 * A section's content: any blocks. Enter in an empty last paragraph leaves the section for a paragraph after it.
 */
const DetailsContent = Node.create({
    name: 'detailsContent',
    content: 'block+',
    defining: true,
    selectable: false,

    parseHTML() {
        return [{ tag: 'div[data-type="details-content"]' }];
    },

    renderHTML() {
        return ['div', { 'data-type': 'details-content' }, 0];
    },

    addKeyboardShortcuts() {
        return {
            Enter: () => {
                const { state, view } = this.editor;
                const { $from, empty } = state.selection;

                if (!empty || $from.depth < 3 || $from.node(-1).type.name !== this.name) {
                    return false;
                }

                const content = $from.node(-1);
                const last = $from.index(-1) === content.childCount - 1;

                if (!last || content.childCount < 2 || $from.parent.type.name !== 'paragraph' || $from.parent.content.size > 0) {
                    return false;
                }

                const tr = state.tr.delete($from.before(), $from.after());
                const after = tr.mapping.map($from.after(-2));

                tr.insert(after, state.schema.nodes.paragraph.create());
                tr.setSelection(TextSelection.create(tr.doc, after + 1));
                view.dispatch(tr.scrollIntoView());

                return true;
            },
        };
    },
});

/**
 * Ctrl/Cmd+K opens the link form of the component.
 */
const LinkShortcut = Extension.create({
    name: 'richTextLinkShortcut',

    addOptions() {
        return { onLinkShortcut: () => {} };
    },

    addKeyboardShortcuts() {
        return {
            'Mod-k': () => {
                this.options.onLinkShortcut();

                return true;
            },
        };
    },
});

/**
 * Text alignment on paragraphs and headings, stored as `style="text-align: start|center|end|justify"`. Tiptap's own
 * shortcuts set left and right; here the same keys set start and end, and only for the field's alignments.
 */
const LogicalTextAlign = TextAlign.extend({
    addKeyboardShortcuts() {
        const keys = { 'Mod-Shift-l': 'start', 'Mod-Shift-e': 'center', 'Mod-Shift-r': 'end', 'Mod-Shift-j': 'justify' };

        return Object.fromEntries(
            Object.entries(keys)
                .filter(([, alignment]) => this.options.alignments.includes(alignment))
                .map(([key, alignment]) => [key, () => this.editor.commands.setTextAlign(alignment)]),
        );
    },
});

/**
 * Ctrl/Cmd+Shift+V pastes the clipboard's plain text: the key only marks the paste that follows (the browser still
 * fires it), and that paste then takes the text, without the formatting.
 */
const PlainTextPaste = Extension.create({
    name: 'richTextPlainPaste',

    addProseMirrorPlugins() {
        let plainUntil = 0;

        return [
            new Plugin({
                props: {
                    handleKeyDown: (view, event) => {
                        if ((event.ctrlKey || event.metaKey) && event.shiftKey && event.key.toLowerCase() === 'v') {
                            plainUntil = Date.now() + 1000;
                        }

                        return false;
                    },
                    handlePaste: (view, event) => {
                        if (Date.now() > plainUntil) {
                            return false;
                        }

                        plainUntil = 0;
                        const text = event.clipboardData?.getData('text/plain') ?? '';

                        return text === '' ? false : view.pasteText(text, event);
                    },
                },
            }),
        ];
    },
});

/**
 * Pasted HTML keeps only the attributes the server keeps, so a pasted link or list looks the way it will be stored:
 * a link keeps href and target="_blank", a numbered list loses start and type.
 */
function cleanPastedHtml(html) {
    const document = new DOMParser().parseFromString(html, 'text/html');

    document.body.querySelectorAll('a').forEach((link) => {
        const target = link.getAttribute('target');

        [...link.attributes].forEach(({ name }) => name !== 'href' && link.removeAttribute(name));

        if (target === '_blank') {
            link.setAttribute('target', '_blank');
        }
    });

    document.body.querySelectorAll('ol').forEach((list) => {
        list.removeAttribute('start');
        list.removeAttribute('type');
    });

    // Word and web pages align with left/right; the editor stores the logical start/end.
    document.body.querySelectorAll('[style]').forEach((element) => {
        const logical = { left: 'start', right: 'end' }[element.style.textAlign];

        if (logical) {
            element.style.textAlign = logical;
        }
    });

    return document.body.innerHTML;
}

/**
 * The extensions of one editor: only those of its buttons (every button by default), so the schema and the keyboard
 * shortcuts match what the server keeps for the field. Exported on its own so the schema can be inspected without a
 * page.
 *
 * @param {{ images?: Record<string, string>, onLinkShortcut?: () => void, buttons?: string[]|null, wordCount?: boolean, captionPlaceholder?: string, summaryPlaceholder?: string }} options
 */
export function editorExtensions({ images = {}, onLinkShortcut = () => {}, buttons = null, wordCount = false, captionPlaceholder = '', summaryPlaceholder = '' } = {}) {
    const enabled = new Set(buttons ?? ALL_BUTTONS);
    const off = (...names) => (names.some((name) => enabled.has(name)) ? undefined : false);
    const levels = [2, 3, 4].filter((level) => enabled.has(`h${level}`));
    const alignments = Object.entries(ALIGNMENTS)
        .filter(([button]) => enabled.has(button))
        .map(([, alignment]) => alignment);

    const extensions = [
        StarterKit.configure({
            bold: off('bold'),
            italic: off('italic'),
            underline: off('underline'),
            strike: off('strike'),
            code: off('code'),
            heading: levels.length > 0 ? { levels } : false,
            bulletList: off('bulletList'),
            orderedList: off('orderedList'),
            listItem: off('bulletList', 'orderedList'),
            listKeymap: off('bulletList', 'orderedList'),
            blockquote: off('blockquote'),
            codeBlock: off('codeBlock'),
            horizontalRule: off('horizontalRule'),
            link: enabled.has('link')
                ? {
                      openOnClick: false,
                      autolink: true,
                      defaultProtocol: 'https',
                      HTMLAttributes: { target: null, rel: null, class: null },
                      isAllowedUri: (url) => isAllowedHref(url),
                  }
                : false,
        }),
        PlainTextPaste,
    ];

    if (enabled.has('subscript')) {
        extensions.push(Subscript);
    }

    if (enabled.has('superscript')) {
        extensions.push(Superscript);
    }

    if (alignments.length > 0) {
        extensions.push(LogicalTextAlign.configure({ types: levels.length > 0 ? ['heading', 'paragraph'] : ['paragraph'], alignments }));
    }

    if (enabled.has('table')) {
        extensions.push(StoredTable.configure({ resizable: false }), TableRow, storedCell(TableHeader), storedCell(TableCell));
    }

    if (enabled.has('attachFiles')) {
        extensions.push(MediaImage.configure({ images, captionPlaceholder }));
    }

    if (enabled.has('video')) {
        extensions.push(VideoEmbed.configure({ captionPlaceholder }));
    }

    if (enabled.has('details')) {
        extensions.push(Details, DetailsSummary.configure({ placeholder: summaryPlaceholder }), DetailsContent);
    }

    if (enabled.has('link')) {
        extensions.push(LinkShortcut.configure({ onLinkShortcut }));
    }

    if (wordCount) {
        extensions.push(CharacterCount);
    }

    return extensions;
}

/**
 * The words and characters of the document (needs the CharacterCount extension, see editorExtensions()).
 */
export function countText(editor) {
    const storage = editor.storage.characterCount;

    return storage ? { words: storage.words(), characters: storage.characters() } : null;
}

/**
 * The table bar's state: whether the selection is in a table, whether that table's first row is a header row, and
 * which of the bar's commands can run there (merging needs several selected cells, splitting a merged cell).
 */
export function tableState(editor) {
    const table = findParentNode((node) => node.type.name === 'table')(editor.state.selection);

    if (!table) {
        return { active: false, headerRow: false, canMerge: false, canSplit: false, canDeleteRow: false, canDeleteColumn: false };
    }

    const firstRow = table.node.firstChild;
    const map = TableMap.get(table.node);
    const can = editor.can();
    let headerRow = firstRow !== null && firstRow.childCount > 0;

    firstRow?.forEach((cell) => {
        headerRow &&= cell.type.name === 'tableHeader';
    });

    return {
        active: true,
        headerRow,
        canMerge: can.mergeCells(),
        canSplit: can.splitCell(),
        // The last row or column goes with the whole table (its own button).
        canDeleteRow: map.height > 1 && can.deleteRow(),
        canDeleteColumn: map.width > 1 && can.deleteColumn(),
    };
}

/**
 * The figure (an image or a video) the image or video bar works on: the selected one, or the one whose caption holds
 * the caret. Null when there is none.
 *
 * @returns {{ type: 'mediaImage'|'videoEmbed', pos: number, attrs: Record<string, any>, selected: boolean }|null}
 */
export function figureState(editor) {
    const { selection } = editor.state;

    if (selection.node && FIGURES.includes(selection.node.type.name)) {
        return { type: selection.node.type.name, pos: selection.from, attrs: selection.node.attrs, selected: true };
    }

    const { $from } = selection;

    if ($from.depth > 0 && FIGURES.includes($from.parent.type.name) && $from.parent.attrs.caption) {
        return { type: $from.parent.type.name, pos: $from.before(), attrs: $from.parent.attrs, selected: false };
    }

    return null;
}

/**
 * Change attributes of the figure at `pos`; a selected figure stays selected.
 */
export function updateFigure(editor, pos, attributes, { focus = true } = {}) {
    const chain = focus ? editor.chain().focus() : editor.chain();

    return chain
        .command(({ tr }) => {
            const node = tr.doc.nodeAt(pos);

            if (!node || !FIGURES.includes(node.type.name)) {
                return false;
            }

            const selected = tr.selection.node === node;

            tr.setNodeMarkup(pos, undefined, { ...node.attrs, ...attributes });

            if (selected) {
                tr.setSelection(NodeSelection.create(tr.doc, pos));
            }

            return true;
        })
        .run();
}

/**
 * Show or take off the caption of the figure at `pos`. Shown, the caret goes into it; taken off, its text goes with it
 * and the figure is selected.
 */
export function setFigureCaption(editor, pos, on) {
    return editor
        .chain()
        .focus()
        .command(({ tr }) => {
            const node = tr.doc.nodeAt(pos);

            if (!node || !FIGURES.includes(node.type.name)) {
                return false;
            }

            if (on) {
                tr.setNodeMarkup(pos, undefined, { ...node.attrs, caption: true });
                tr.setSelection(TextSelection.create(tr.doc, pos + 1 + node.content.size));
            } else {
                tr.replaceWith(pos + 1, pos + 1 + node.content.size, Fragment.empty);
                tr.setNodeMarkup(pos, undefined, { ...node.attrs, caption: false });
                tr.setSelection(NodeSelection.create(tr.doc, pos));
            }

            return true;
        })
        .run();
}

/**
 * Delete the figure at `pos`.
 */
export function removeFigure(editor, pos) {
    return editor
        .chain()
        .focus()
        .command(({ tr }) => {
            const node = tr.doc.nodeAt(pos);

            if (!node || !FIGURES.includes(node.type.name)) {
                return false;
            }

            tr.delete(pos, pos + node.nodeSize);

            return true;
        })
        .run();
}

/**
 * Insert a video at the selection, or put another video in the place of the figure at `replaceAt` (its caption kept).
 */
export function insertVideo(editor, { embed, id, hash }, replaceAt = null) {
    const attrs = { embed, id, hash: hash ?? null };

    if (replaceAt !== null && editor.state.doc.nodeAt(replaceAt)?.type.name === 'videoEmbed') {
        return updateFigure(editor, replaceAt, attrs);
    }

    const { selection } = editor.state;
    const node = { type: 'videoEmbed', attrs };
    const figure = figureState(editor);
    const chain = editor.chain().focus();

    return (figure ? chain.insertContentAt(figure.pos + editor.state.doc.nodeAt(figure.pos).nodeSize, node) : selection.empty ? chain.insertContent(node) : chain.insertContentAt(selection.to, node))
        .command(caretAfterFigure('videoEmbed'))
        .run();
}

export { parseVideoLink, videoLinkOf } from './video-link.js';

/**
 * Remove the marks of the selection and turn its blocks (headings, lists, quotes, code blocks) into plain paragraphs,
 * aligned to the start.
 */
export function clearFormatting(editor, chain) {
    chain.unsetAllMarks().clearNodes();

    if (editor.extensionManager.extensions.some((extension) => extension.name === 'textAlign')) {
        chain.unsetTextAlign();
    }

    return chain;
}

/**
 * @param {{
 *   element: HTMLElement,
 *   content: string,
 *   images: Record<string, string>,
 *   buttons: string[]|null,
 *   wordCount: boolean,
 *   editable: boolean,
 *   id: string,
 *   labelledBy: string|null,
 *   onUpdate: () => void,
 *   onStateChange: (transaction: import('@tiptap/pm/state').Transaction|null) => void,
 *   onLinkShortcut: () => void,
 * }} options
 */
export function createEditor({ element, content, images, buttons = null, wordCount = false, captionPlaceholder = '', summaryPlaceholder = '', editable, id, labelledBy, onUpdate, onStateChange, onLinkShortcut }) {
    const attributes = { id, class: 'rich-text-content', 'aria-multiline': 'true', role: 'textbox' };

    if (labelledBy) {
        attributes['aria-labelledby'] = labelledBy;
    }

    if (!editable) {
        attributes['aria-readonly'] = 'true';
    }

    return new Editor({
        element,
        content,
        editable,
        extensions: editorExtensions({ images, onLinkShortcut, buttons, wordCount, captionPlaceholder, summaryPlaceholder }),
        editorProps: {
            attributes,
            transformPastedHTML: cleanPastedHtml,
        },
        // A body that starts with a figure opens with the caret in its hidden caption: it starts in the first text
        // after it instead (a selection change only, not an edit).
        onCreate: ({ editor: created }) => {
            const { selection, doc } = created.state;

            if (selection instanceof TextSelection && inHiddenCaption(selection.$from)) {
                const start = caretPast(doc, selection.$from, 1) ?? NodeSelection.create(doc, selection.$from.before());

                created.view.dispatch(created.state.tr.setSelection(start).setMeta('addToHistory', false));
            }
        },
        onUpdate: (event) => isContentEdit(event) && onUpdate(),
        onTransaction: ({ transaction }) => onStateChange(transaction),
        onFocus: () => onStateChange(null),
        onBlur: () => onStateChange(null),
    });
}

/**
 * Whether an `update` of the editor is an edit: the root transaction itself changed the document. A focus or click
 * only moves the selection, but the starter kit's trailing node plugin then appends a transaction that adds an
 * empty paragraph after a body ending with an image, heading, list, quote, code block or rule; Tiptap emits
 * `update` for that appended change, which is not an edit and must neither be written back nor mark the form dirty.
 */
export function isContentEdit({ transaction }) {
    return Boolean(transaction?.docChanged);
}

/**
 * Insert a link with nothing selected: the address becomes the link's text. Only the stored mark is removed
 * afterwards (unsetLink() would extend over the link just inserted and strip it), so the next character typed is
 * plain text.
 */
export function insertLinkText(chain, href, attributes) {
    return chain.insertContent({ type: 'text', text: href, marks: [{ type: 'link', attrs: attributes }] }).unsetMark('link');
}

/**
 * Insert a library image at the selection; with a figure selected (or the caret in its caption) the figure is kept
 * and the image goes after it.
 */
export function insertImage(chain, state, attributes) {
    const node = { type: 'mediaImage', attrs: attributes };
    const { selection } = state;

    const { $from } = selection;
    const inserted =
        selection.node && FIGURES.includes(selection.node.type.name)
            ? chain.insertContentAt(selection.to, node)
            : $from.depth > 0 && FIGURES.includes($from.parent.type.name)
              ? chain.insertContentAt($from.after(), node)
              : chain.insertContent(node);

    return inserted.command(caretAfterFigure('mediaImage'));
}

const FILE_EXTENSION = /^(html?|php|aspx?|jsp|cgi|pdf|jpe?g|png|gif|webp|svg|avif|txt|rtf|docx?|xlsx?|pptx?|odt|ods|csv|xml|json|js|css|md|zip|rar|mp3|mp4)$/i;

const HOST_LABEL = /^[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?$/u;

/**
 * Whether a host (without port) looks like a web host: dot-separated labels ending in letters that are not a file
 * extension ("example.com", but not "page.html").
 */
function looksLikeHost(host) {
    const labels = host.split('.');
    const last = labels[labels.length - 1];

    return labels.length > 1 && labels.every((label) => HOST_LABEL.test(label)) && /^\p{L}{2,}$/u.test(last) && !FILE_EXTENSION.test(last);
}

/**
 * A typed address made usable: an email gets mailto:, something that starts with www. or looks like a host
 * ("example.com", "example.com/page", also with a port: "example.com:8080/x") gets https://. Everything else is kept
 * as typed: "/page", "#part", "?q=1", any scheme ("mailto:", "tel:", "https:"), and relative file links such as
 * "page.html" or "docs/index.php".
 */
export function normalizeHref(value) {
    const href = String(value ?? '').trim();

    if (href === '' || /^[/#?.]/.test(href)) {
        return href;
    }

    // "example.com:8080/x" matches the scheme pattern ("example.com:"), but a host followed by a port is a host.
    const withPort = /^([^\s/?#:@]+):\d{1,5}(?:[/?#]|$)/u.exec(href);

    if (withPort && looksLikeHost(withPort[1])) {
        return `https://${href}`;
    }

    if (ANY_SCHEME.test(href)) {
        return href;
    }

    if (/^[^\s@/:]+@[^\s@/:]+\.[^\s@/:]+$/u.test(href)) {
        return `mailto:${href}`;
    }

    if (/^www\./i.test(href)) {
        return `https://${href}`;
    }

    return looksLikeHost(href.split(/[/?#]/, 1)[0]) ? `https://${href}` : href;
}

/**
 * Put the text of the HTML mode into the editor (markup the field's schema does not know is dropped, its text kept)
 * and start a new undo history, so undo never goes back across a switch of modes.
 */
export function replaceContent(editor, html) {
    editor.commands.setContent(html, { emitUpdate: false });
    editor.view.updateState(EditorState.create({ doc: editor.state.doc, schema: editor.state.schema, plugins: editor.state.plugins, selection: Selection.atStart(editor.state.doc) }));
}
