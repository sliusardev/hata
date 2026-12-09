# Editor release — design

Date: 2026-12-09. Release after v0.9.0 (v0.10.0). Owner's list approved 2026-12-08; per-field buttons chosen 2026-12-09.

## Intent

The people who write on client sites (editors, not developers) should be able to lay out a whole article in Hata's
rich text editor — tables, aligned text, captioned images, videos, code, collapsible sections — without asking a
developer, and a developer should be able to see and fix the HTML when needed. A site developer decides, per field,
which of these tools an editor gets, so a short "Product description" field stays a few buttons while the page body
gets everything.

## Goals

1. New editor features (each one a toolbar button an editor can use):
   - tables: insert (3×3 with a header row), add/delete row and column, toggle header row, merge/split cells,
     delete table;
   - text alignment: start, center, end, justify (paragraphs and headings);
   - image (from the media library, as today) with a caption, alignment (start/center/end) and width
     (25/50/75/100 %);
   - video embeds: YouTube (played from youtube-nocookie.com) and Vimeo, from a pasted link; no other hosts;
   - horizontal rule; inline code; code block (plain, no highlighting, no language picker);
   - collapsible section (`<details>` with `<summary>`);
   - clear formatting; paste as plain text (Ctrl/Cmd+Shift+V, plus the browser's own);
   - word and character count under the editor; fullscreen mode (Esc leaves it);
   - subscript and superscript;
   - HTML source mode like WordPress's "Text" tab: the body as pretty-printed HTML in a code editor (CodeMirror,
     loaded only when the mode is first opened); switching back to the visual editor lists the tags it will drop.
     The server sanitizer still applies to whatever is saved.
2. Per-field buttons with Filament's names: `RichEditor::make('body')->toolbarButtons([...])` (groups as nested
   arrays, as in Filament 4) and `->disableToolbarButtons([...])`. The default is every button. A content type
   chooses its body editor's buttons the same way (see Design → Content types).
3. The server accepts, per field, only the HTML its buttons can make: a field without `table` gets its tables
   stripped by the sanitizer on save.
4. The public site prints every new element correctly and looks right with the built-in `site.css` and with no theme
   CSS at all (tables scroll sideways on a phone, videos keep 16:9, figures respect width and alignment).

## Non-goals

- Text colour and highlight (themes own colours).
- Syntax highlighting, code languages.
- Embeds from hosts other than YouTube and Vimeo; raw `<iframe>`.
- A "Custom HTML" block with unfiltered HTML (later, behind its own permission).
- Searchable selects (separate project, right after this one).
- Headings other than h2–h4 (h1 stays the page title).
- Column resizing in tables, table cell background colours.
- Changing how images are stored (still `data-media-id`, URL resolved on render).

## Anti-goals (a failure even if it works)

- The admin page gets heavier for everyone: the editor's chunk must still load only on pages with an editor, and
  CodeMirror only when HTML mode is opened.
- The public page gets slower: rendering a body with no images, embeds or tables must stay a pass-through (no DOM
  parse), and no new queries per page.
- An `<iframe>`, `style` with anything but text alignment, `on*` attribute or `javascript:` URL ever reaches storage.
- A toolbar that wraps into two or three messy rows.
- Flux Pro components.

## Constraints

- Tiptap 3.34 (pinned, same version for every `@tiptap/*` package); symfony/html-sanitizer allowlist in
  `BodySanitizer`; `BodyRenderer` resolves images at render time.
- Performance first: state the editor chunk size before/after and the render cost.
- Every new translation key in `en` and `uk`; specs updated in the same commit (content.md editor section,
  resources.md `RichEditor`, themes.md variables/markup contract for the new elements, blocks.md if TextBlock is
  affected); a new decision (95) in docs/decisions.md and CLAUDE.md.
- `dist/` rebuilt and committed; the demo's assets republished after each build.
- UI first: each feature is shown to the owner in the browser before its tests are written.
- No compatibility shims (no real site yet).

## Approaches

1. **One bigger editor chunk, CodeMirror lazy** — all new Tiptap extensions go into the existing `rich-text.js`
   chunk (they are small: table ~25 KB min, details, text-align, sub/sup, character-count a few KB each);
   CodeMirror (~150 KB) is its own chunk imported on the first switch to HTML mode. Simple, one schema everywhere,
   the per-field buttons only hide buttons and narrow the sanitizer.
2. **A chunk per feature, imported only when the field enables it** — the smallest download per page, but the
   schema then differs per field, and pasting content from one field into another silently drops nodes; many tiny
   requests; more code.
3. **Server-rendered toolbar only, schema fixed** — same as 1 but the sanitizer stays global (one allowlist); simplest,
   but a field without `table` would still accept tables pasted or typed in HTML mode, which defeats goal 3.

**Chosen: 1** (my call; the owner chose per-field buttons, not the bundling), with one refinement from the builder
check: the code of every extension ships in the one chunk, but each editor instance *registers* only the extensions
its field enables. So a field without `table` drops a pasted table in the editor itself (its text stays) exactly as
the server would, and what the editor shows is what gets saved.

## Design

### Button names (Filament 4 where the meaning is the same)

`bold`, `italic`, `underline`, `strike`, `subscript`, `superscript`, `code`, `link`, `h2`, `h3`, `h4`,
`alignStart`, `alignCenter`, `alignEnd`, `alignJustify`, `bulletList`, `orderedList`, `blockquote`, `codeBlock`,
`horizontalRule`, `table`, `attachFiles` (image from the media library — Filament's name for putting an image in the
text), `details`, `clearFormatting`, `undo`, `redo`. Hata's own: `video` (YouTube/Vimeo), `source` (HTML mode),
`fullscreen`. The word/character count is not a button: it is on by default and off with `->wordCount(false)`.

`toolbarButtons()` with an unknown name throws at once (like Hata's other registration mistakes), listing the valid
names. `h2`/`h3`/`h4` decide which levels the block select offers; with none of them the select is hidden.

`toolbarButtons()` takes a flat list: it decides *which* buttons a field has; Hata's fixed layout below decides
*where* they go (no custom order or groups — keeps every toolbar tidy; my call). The image bar (alignment, width,
caption, alt) comes with `attachFiles`; the table bar with `table`; the alignment buttons apply to text only.

### Toolbar layout (my call; shown to the owner before tests)

One row on a normal width, wrapping only on a phone:

```
[Абзац ▾] | B I U S  x₂ x²  <> | • 1. ❝ | ≡▾ | 🔗 🖼 ▶ | ＋▾ | ⌫ |          ⟨/⟩ ⛶ ↶ ↷
```

- `≡▾` alignment: one button showing the current alignment, a small menu with four choices.
- `＋▾` insert menu: table, horizontal rule, code block, collapsible section (only the enabled ones; the menu
  disappears when empty; with a single item it becomes a plain button).
- `⌫` clear formatting.
- Right side: HTML mode, fullscreen, undo, redo.
- Inside a table a second, contextual bar appears under the toolbar: add row above/below, add column before/after,
  delete row, delete column, header row on/off, merge cells, split cell, delete table.
- On an image a small bar appears: alignment (start/center/end), width (25/50/75/100 %), caption on/off, alt text,
  replace, remove.
- Menus are the editor's own small popovers (Alpine), not `flux:dropdown`, because the toolbar lives in
  `wire:ignore` and must not take the focus from ProseMirror (`mousedown.prevent`, as today).

### Stored HTML (what the sanitizer allows, per enabled button)

| Button | Stored markup |
|---|---|
| alignment | `style="text-align: center"` on `p`, `h2`–`h4` — the only allowed `style` value (`start`/`center`/`end`/`justify`), checked by an attribute sanitizer like `MediaIdAttributeSanitizer` |
| subscript / superscript | `sub`, `sup` |
| code / codeBlock | `code`; `pre > code` (no class) |
| horizontalRule | `hr` |
| table | `table > tbody > tr > (th\|td)` with `colspan`, `rowspan` (positive integers ≤ 100); no `colwidth`, no `style` |
| details | `details[open?] > summary + div[data-type="details-content"]` (Tiptap's markup) |
| attachFiles | as today `img[data-media-id][alt]`, now inside `figure[data-align][data-width][data-wrap] > img + figcaption?` (`data-wrap="true"` only with start/end: text flows beside it); a bare `img` stays valid (old bodies) |
| video | `figure[data-embed="youtube\|vimeo"][data-id]` with no children but an optional `figcaption`; the id is checked against `^[A-Za-z0-9_-]{6,20}$` (YouTube) / `^\d{6,12}$` (Vimeo). No `iframe` is ever stored. |

The sanitizer is built per allowed-button set and memoised per request (a few sets at most). `BodySanitizer::clean()`
gets the set (`clean($html, $buttons)`); the default set is everything. Removing a button from a field later strips
that markup from a body the next time it is saved — documented.

### Rendering (BodyRenderer)

- Still a pass-through when the body has no `<img`, no `data-embed` and no `<table` (string checks, no parse).
- `figure[data-embed]` → `<figure class="hata-embed" data-embed=…><iframe src="https://www.youtube-nocookie.com/embed/ID"
  …>` (or `https://player.vimeo.com/video/ID?dnt=1`), `loading="lazy"`, `allowfullscreen`, a `title` from the caption
  or "Video", `referrerpolicy="strict-origin-when-cross-origin"`, wrapped for 16:9.
- `table` → wrapped in `<div class="hata-table">` (horizontal scroll).
- Images as today; the figure keeps `data-align`/`data-width`/`data-wrap`.
- `site.css` `.prose` styles: figures (width, alignment, caption), embeds (16:9), tables (borders, header, scroll),
  `details`/`summary`, `sub`/`sup`, code, `hr`, aligned text. Themes get the same classes and data attributes,
  documented in themes.md (a theme can style them or rely on site.css).
- No new queries: embeds need none; images as today (one query for all the body's images).

### HTML mode (`source`)

- A button swaps the visual editor for a code editor holding `editor.getHTML()` pretty-printed (block elements on
  their own lines, two-space indent). CodeMirror 6 with the HTML language, imported with `import()` on the first open
  (its own chunk); a plain `<textarea>` is shown while it loads.
- Switching back: the HTML is parsed (`DOMParser`), the tag names not in the editor's schema (or not enabled for this
  field) are listed in a warning callout ("These will be removed: iframe, span, font") with "Go back to HTML" and
  "Remove and continue"; continuing sets the content into Tiptap, which drops them.
- Saving while in HTML mode saves the HTML-mode text (the sanitizer cleans it on the server).
- Undo history: switching modes starts a new history step; no undo across modes.

### Content types and other places with a body

- `ContentType::bodyEditor(RichEditor $editor): RichEditor` — a type returns the editor it wants
  (`return $editor->disableToolbarButtons(['table', 'video']);`); the default returns it unchanged. Used by the entry
  form, `EntryFormPage`'s save (the sanitizer set) and blocks (TextBlock and any block type with a body).
- Theme settings and resource forms use `RichEditor` fields directly.

### Word count and fullscreen

- Tiptap's `CharacterCount` (characters and words), shown right-aligned under the editor in small grey text
  ("245 слів · 1 532 символи"), updated as the editor's state changes (no requests).
- Fullscreen: the editor's wrapper becomes `fixed inset-0 z-50` with the toolbar sticky; Esc or the button leaves it;
  the page behind does not scroll; the Livewire state is untouched.

### Performance budget

- State the gzip size of the editor chunk before and after (target: +40 KB gzip at most for everything but
  CodeMirror) and of the CodeMirror chunk.
- Public render: a body with none of the new elements costs what it costs today.

## Settled after the builder check (my calls)

- **Where the button set comes from on save:** always re-derived on the server from the definition, never from the
  request. `RichEditor::toStorage()` cleans with its own set (resources, theme settings, any field);
  `EntryFormPage` and block saves take the set from `ContentType::bodyEditor()`. One method resolves it:
  `RichEditor::allowedButtons()`.
- **Old bodies:** no migration. A bare `img` stays valid; a `figure` without `data-align`/`data-width` means centered,
  100 %. A body is re-cleaned with the field's set the next time it is saved.
- **Render paths:** the entry page and blocks already print bodies through `BodyRenderer` (`BlockFields::body()`);
  the builder checks every other place that prints a stored `RichEditor` value (theme settings, resource values in a
  theme) and routes it through `BodyRenderer` too. The only render-time transforms are the image URLs (as today),
  the embed iframe and the table wrapper.
- **`style`:** allowed only on `p`, `h2`–`h4`, and only as exactly `text-align: start|center|end|justify`; any other
  `style` (on any element, or with any other declaration, e.g. pasted from Word) drops the whole attribute.
- **Video links accepted:** YouTube `youtube.com/watch?v=`, `youtu.be/`, `/shorts/`, `/live/`, `/embed/`, with or
  without `www.`/`m.`; Vimeo `vimeo.com/ID`, `vimeo.com/ID/HASH`, `player.vimeo.com/video/ID?h=HASH`. Stored as
  `data-embed`, `data-id` and, for unlisted Vimeo, `data-hash` (`^[a-f0-9]{6,20}$`). The server sanitizer checks the
  attributes by these patterns, so markup typed in HTML mode is held to the same rules.
- **Details:** `data-type` is allowed on `div` only with the value `details-content`; `details` may hold anything the
  body may (nested details, tables, images).
- **Fullscreen / HTML mode:** the editor is not used in modals today; the builder checks no ancestor sets a
  `transform` (which would break `fixed`). In HTML mode the code editor's text is written to the Livewire property the
  same way the visual editor's HTML is (debounced, and before any Livewire action), so Save saves what is shown.
- **CodeMirror budget:** its own dynamic chunk, at most 120 KB gzip, through the same Vite build and manifest
  (`rich-text.js` is already a dynamic chunk, so the mechanism exists).
- **Showing the owner:** four browser checkpoints instead of one per feature: (1) toolbar layout + text features
  (alignment, sub/sup, code, hr, clear formatting, count, fullscreen); (2) tables; (3) images with caption/width/
  alignment + video; (4) details + HTML mode + per-field buttons. Tests for each group after the owner's yes.

## Left to the builder

- Exact icons (Flux/Heroicons free set; text glyphs where none fits, as the blockquote does today).
- Pretty-printer implementation (small own function, no dependency).
- Exact wording of strings (en and uk), within the translation conventions.
- How the editor's Alpine component is split into files, keeping `rich-text.js` lazy.
- The order of tasks in the plan; each feature is shown to the owner in the browser before its tests.
