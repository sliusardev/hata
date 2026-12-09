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
import { Plugin } from '@tiptap/pm/state';
import { TableMap } from '@tiptap/pm/tables';
import StarterKit from '@tiptap/starter-kit';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import TextAlign from '@tiptap/extension-text-align';
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table';
import { CharacterCount } from '@tiptap/extensions';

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
 * An image of the media library: stored as <img data-media-id alt>. The src only shows the file in the editor
 * (from the picker, or from the id => url map for a body that is opened again); the server drops it.
 */
const MediaImage = Node.create({
    name: 'mediaImage',
    group: 'block',
    atom: true,
    draggable: true,
    selectable: true,

    addOptions() {
        return { images: {} };
    },

    addAttributes() {
        return {
            mediaId: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-media-id'),
                renderHTML: (attributes) => ({ 'data-media-id': attributes.mediaId }),
            },
            alt: {
                default: '',
                parseHTML: (element) => element.getAttribute('alt') ?? '',
                renderHTML: (attributes) => ({ alt: attributes.alt ?? '' }),
            },
            src: {
                default: null,
                parseHTML: (element) =>
                    this.options.images[element.getAttribute('data-media-id')] ?? element.getAttribute('src') ?? null,
                renderHTML: (attributes) => (attributes.src ? { src: attributes.src } : {}),
            },
        };
    },

    parseHTML() {
        return [
            {
                tag: 'img[data-media-id]',
                getAttrs: (element) => (MEDIA_ID.test(element.getAttribute('data-media-id') ?? '') ? null : false),
            },
        ];
    },

    renderHTML({ HTMLAttributes }) {
        return ['img', HTMLAttributes];
    },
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
 * @param {{ images?: Record<string, string>, onLinkShortcut?: () => void, buttons?: string[]|null, wordCount?: boolean }} options
 */
export function editorExtensions({ images = {}, onLinkShortcut = () => {}, buttons = null, wordCount = false } = {}) {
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
        extensions.push(MediaImage.configure({ images }));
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
export function createEditor({ element, content, images, buttons = null, wordCount = false, editable, id, labelledBy, onUpdate, onStateChange, onLinkShortcut }) {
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
        extensions: editorExtensions({ images, onLinkShortcut, buttons, wordCount }),
        editorProps: {
            attributes,
            transformPastedHTML: cleanPastedHtml,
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
 * Insert a library image at the selection; a selected image is kept and the new one goes after it.
 */
export function insertImage(chain, state, attributes) {
    const node = { type: 'mediaImage', attrs: attributes };
    const { selection } = state;

    return selection.node?.type.name === 'mediaImage'
        ? chain.insertContentAt(selection.to, node)
        : chain.insertContent(node);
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
