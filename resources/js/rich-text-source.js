/**
 * The rich text editor's HTML mode (the `source` button): the body as pretty-printed HTML in a CodeMirror editor.
 * Loaded with import() by the richText Alpine component the first time a field is switched to HTML, so CodeMirror is a
 * chunk of its own that a page downloads only then.
 *
 * Nothing typed here is trusted: going back to the visual editor parses the text into the field's schema, and the
 * server cleans whatever is saved with the field's buttons (BodySanitizer).
 */

import { defaultKeymap, history, historyKeymap, indentWithTab } from '@codemirror/commands';
import { LRLanguage, LanguageSupport, syntaxHighlighting } from '@codemirror/language';
import { EditorState } from '@codemirror/state';
import { EditorView, keymap } from '@codemirror/view';
import { classHighlighter } from '@lezer/highlight';
import { parser } from '@lezer/html';

/**
 * Elements that start a line of their own in the pretty-printed HTML.
 */
const BLOCKS = new Set([
    'address', 'article', 'aside', 'blockquote', 'body', 'dd', 'details', 'div', 'dl', 'dt', 'figcaption', 'figure',
    'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'iframe', 'li', 'main', 'nav', 'ol', 'p',
    'pre', 'section', 'summary', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'ul', 'img', 'video', 'audio',
    'script', 'style', 'noscript', 'object', 'embed',
]);

const VOID = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr']);

const INDENT = '  ';

/**
 * HTML highlighting from the Lezer grammar alone: @codemirror/lang-html would bring the CSS and JavaScript languages
 * (for style and script, which a body never keeps) and autocompletion, doubling the chunk.
 */
const htmlLanguage = new LanguageSupport(LRLanguage.define({ name: 'html', parser, languageData: { commentTokens: { block: { open: '<!--', close: '-->' } } } }));

function escapeAttribute(value) {
    return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/ /g, '&nbsp;');
}

function openTag(element) {
    const attributes = [...element.attributes].map(({ name, value }) => (value === '' ? ` ${name}` : ` ${name}="${escapeAttribute(value)}"`));

    return `<${element.localName}${attributes.join('')}>`;
}

/**
 * Whether an element holds only text and inline elements, so it is printed on one line.
 */
function isInline(element) {
    return ![...element.children].some((child) => BLOCKS.has(child.localName));
}

function printElement(element, depth, lines) {
    const pad = INDENT.repeat(depth);
    const name = element.localName;

    if (VOID.has(name)) {
        lines.push(pad + openTag(element));

        return;
    }

    // Code keeps its own lines and spaces; so does anything a browser would print as written.
    if (name === 'pre' || name === 'script' || name === 'style' || name === 'textarea' || isInline(element)) {
        lines.push(pad + openTag(element) + element.innerHTML + `</${name}>`);

        return;
    }

    lines.push(pad + openTag(element));
    printChildren(element, depth + 1, lines);
    lines.push(`${pad}</${name}>`);
}

function printChildren(parent, depth, lines) {
    let inline = '';
    const flush = () => {
        if (inline.trim() !== '') {
            lines.push(INDENT.repeat(depth) + inline.trim());
        }

        inline = '';
    };

    parent.childNodes.forEach((node) => {
        if (node.nodeType === Node.ELEMENT_NODE && BLOCKS.has(node.localName)) {
            flush();
            printElement(node, depth, lines);
        } else if (node.nodeType === Node.ELEMENT_NODE) {
            inline += node.outerHTML;
        } else if (node.nodeType === Node.TEXT_NODE) {
            const holder = document.createElement('div');
            holder.textContent = node.data;
            inline += holder.innerHTML;
        }
    });

    flush();
}

/**
 * The HTML with every block element on a line of its own, nested ones indented by two spaces; the text and the inline
 * markup of a paragraph, a heading, a cell or a caption stay on its line, and code blocks are left as written.
 */
export function prettyHtml(source) {
    if (String(source ?? '').trim() === '') {
        return '';
    }

    const body = new DOMParser().parseFromString(String(source), 'text/html').body;
    const lines = [];

    printChildren(body, 0, lines);

    return lines.join('\n');
}

/**
 * The names of the tags in the HTML that the field cannot hold (not in `allowedTags`), each once, in the order they
 * first appear. The text is parsed into an inert document: nothing in it runs or loads.
 */
export function droppedTags(source, allowedTags) {
    const allowed = new Set(allowedTags);
    const root = new DOMParser().parseFromString(String(source ?? ''), 'text/html').documentElement;
    const found = new Set();

    root.querySelectorAll('*').forEach((element) => {
        const name = element.localName;

        if (!['html', 'head', 'body'].includes(name) && !allowed.has(name)) {
            found.add(name);
        }
    });

    return [...found];
}

/**
 * A CodeMirror editor for HTML in `parent`. `onChange` is called after every edit of the text.
 *
 * @param {{ parent: HTMLElement, text: string, label: string, onChange: () => void }} options
 */
export function createSourceEditor({ parent, text, label, onChange }) {
    const extensions = [
        history(),
        keymap.of([...defaultKeymap, ...historyKeymap, indentWithTab]),
        htmlLanguage,
        syntaxHighlighting(classHighlighter),
        EditorView.lineWrapping,
        EditorState.tabSize.of(2),
        EditorView.contentAttributes.of({ 'aria-label': label, spellcheck: 'false', autocapitalize: 'off', autocorrect: 'off' }),
        EditorView.updateListener.of((update) => update.docChanged && onChange()),
    ];

    const view = new EditorView({ parent, state: EditorState.create({ doc: text, extensions }) });

    return {
        getText: () => view.state.doc.toString(),
        // A new text starts a new undo history: no undo into what the visual editor had.
        setText: (value) => view.setState(EditorState.create({ doc: value, extensions })),
        focus: () => view.focus(),
        destroy: () => view.destroy(),
    };
}
