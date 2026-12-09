# Editor Release Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Extend Hata's Tiptap editor with tables, alignment, captioned images, video embeds, code, details, sub/sup, clear formatting, word count, fullscreen and an HTML mode, with per-field toolbar buttons (Filament's names) enforced on the server.

**Architecture:** One editor chunk holds every extension; each editor instance registers only its field's enabled extensions. The server re-derives a field's button set from its definition (`RichEditor::allowedButtons()`, `ContentType::bodyEditor()`) and cleans with a sanitizer built for that set. `BodyRenderer` turns stored embeds into iframes and wraps tables at render time.

**Tech Stack:** PHP 8.4, Laravel 13, Livewire 4, Alpine, Tiptap 3.34.0 (every `@tiptap/*` package pinned to it), CodeMirror 6 (lazy chunk), symfony/html-sanitizer, Tailwind 4 via vite-plus, Pest.

**Spec:** docs/superpowers/specs/2026-12-09-editor-release-design.md

## Global Constraints

- Button names, exactly: `bold`, `italic`, `underline`, `strike`, `subscript`, `superscript`, `code`, `link`, `h2`, `h3`, `h4`, `alignStart`, `alignCenter`, `alignEnd`, `alignJustify`, `bulletList`, `orderedList`, `blockquote`, `codeBlock`, `horizontalRule`, `table`, `attachFiles`, `details`, `clearFormatting`, `undo`, `redo`, `video`, `source`, `fullscreen`. Default: all.
- `toolbarButtons(array)` takes a flat list; unknown name → `InvalidArgumentException` listing valid names. Hata's fixed layout decides placement.
- The button set on save is always re-derived on the server, never read from the request.
- Allowed `style`: only on `p`, `h2`–`h4`, only exactly `text-align: start|center|end|justify`; anything else drops the whole attribute.
- No `<iframe>` in storage. Embeds: `figure[data-embed=youtube|vimeo][data-id][data-hash?]`; YouTube id `^[A-Za-z0-9_-]{6,20}$`, Vimeo id `^\d{6,12}$`, hash `^[a-f0-9]{6,20}$`.
- YouTube plays from `https://www.youtube-nocookie.com/embed/ID`; Vimeo from `https://player.vimeo.com/video/ID?dnt=1` (+`&h=HASH`).
- Table cells: `colspan`/`rowspan` positive integers ≤ 100; no `colwidth`, no `style`.
- `div` allowed only as `div[data-type="details-content"]`.
- A `figure` without `data-align`/`data-width` = centered, 100 %. Allowed `data-align`: `start|center|end`; `data-width`: `25|50|75|100`.
- Performance: editor chunk ≤ +40 KB gzip over today's; CodeMirror chunk ≤ 120 KB gzip, loaded only on first HTML-mode open; `BodyRenderer` is a pass-through (no DOM parse) when the body has no `<img`, `data-embed` or `<table`; no new queries.
- No Flux Pro; editor menus are the editor's own Alpine popovers with `mousedown.prevent`.
- Every new translation key in `en` and `uk`; specs updated in the same commit as the code; `dist/` rebuilt and committed; demo assets republished after each build (`cd /Users/vitalii/Herd/hata-demo && php artisan vendor:publish --tag=hata-assets --force`).
- UI first: tasks 2–5 stop after the build for the owner's look in the browser; their tests are written after the owner's yes.
- Tests: focused folders only per task (owner's rule); the full `composer test` runs once before release.

## Review Focus

1. Content pasted from Word/Google Docs (spans, `style` with fonts/colours, `<font>`, nested tables) → saved body keeps text, tables and allowed alignment, drops the rest; no `style` other than text-align survives. (Task 1 test `it cleans pasted office markup`.)
2. A field whose buttons exclude `table`/`video` receiving such markup in the request (HTML mode or a crafted request) → stripped on save. (Task 1 test `it strips markup of buttons the field does not enable`.)
3. A crafted embed (`data-id="x\" onload=…"`, `data-embed="evil"`, an `<iframe>` typed in HTML mode) → dropped. (Task 1 test `it drops embeds that fail the id patterns`.)
4. Switching to HTML mode, editing, pressing Save without switching back → the HTML-mode text is saved. (Task 5 test `it saves the source text when saved in HTML mode` — Livewire-level: the property holds the source text.)
5. An old body (bare `<img data-media-id>`, no figure) renders as before; a figure without attributes renders centered and full width. (Task 4 test `it renders old bodies unchanged`.)

---

### Task 1: Server side — buttons, per-field sanitizer, ContentType::bodyEditor()

**Files:**
- Modify: `src/Forms/Components/RichEditor.php`, `src/Support/Content/BodySanitizer.php`, `src/Content/ContentType.php`, `src/Actions/Content/EntryWriter.php:67`, `src/Themes/ThemeSettings.php:249`
- Create: `src/Support/Content/EditorButtons.php` (the name list, the layout groups, `tagsFor(list<string>)`), `src/Support/Content/TextAlignAttributeSanitizer.php`, `src/Support/Content/EmbedAttributeSanitizer.php` (beside `MediaIdAttributeSanitizer`)
- Test: `tests/Feature/Content/BodyTest.php` (extend), `tests/Feature/Forms/RichEditorButtonsTest.php` (new)
- Docs: `docs/specs/content.md` (body rules), `docs/specs/resources.md` (`RichEditor` methods)

**Interfaces:**
- Produces: `RichEditor::toolbarButtons(array $buttons): static`, `RichEditor::disableToolbarButtons(array $buttons): static`, `RichEditor::wordCount(bool $on = true): static`, `RichEditor::allowedButtons(): list<string>`, `RichEditor::hasWordCount(): bool`; `ContentType::bodyEditor(RichEditor $editor): RichEditor` (default returns it unchanged; the base editor is `RichEditor::make('body')`); `ContentType::bodyButtons(): list<string>` (= `bodyEditor(RichEditor::make('body'))->allowedButtons()`); `BodySanitizer::clean(?string $html, ?array $buttons = null): ?string` (null = all); `EditorButtons::ALL` (list in the order of Global Constraints), `EditorButtons::validate(array): list<string>`.

- [ ] **Step 1: Write the failing tests**
  - `RichEditorButtonsTest`: `it enables every button by default` (`allowedButtons()` === `EditorButtons::ALL`); `it keeps only the listed buttons` (`toolbarButtons(['bold','table'])` → `['bold','table']`); `it removes disabled buttons`; `it refuses an unknown button name` (message contains `tabel` and `table`); `it cleans with the field's own buttons` (field without `table`, `toStorage('<table><tbody><tr><td>a</td></tr></tbody></table>')` keeps `a`, has no `<table`).
  - `BodyTest`: `it keeps text alignment on paragraphs and headings` (`<p style="text-align: center">` kept, normalised to `text-align: center`); `it drops any other style` (`style="color:red"`, `style="text-align:center;color:red"`, `style` on `td` → attribute gone); `it keeps tables with spans` (`colspan="2"` kept, `colspan="0"`/`"101"`/`"x"` dropped, `colwidth` and `style` dropped); `it keeps details` (`<details><summary>S</summary><div data-type="details-content"><p>x</p></div></details>` kept; `<div class="x">` unwrapped); `it keeps sub, sup, code, pre, hr`; `it keeps figures with media images` (`data-align="end" data-width="50"` kept, `data-width="33"` dropped, `<figcaption>` kept); `it keeps valid embeds` (youtube id `dQw4w9WgXcQ`, vimeo id `76979871` with hash `abc123def0`); `it drops embeds that fail the id patterns`; `it drops iframes`; `it strips markup of buttons the field does not enable` (`clean($html, ['bold'])` removes table, figure embed, details, sub, alignment style); `it cleans pasted office markup` (a Word-like snippet with `<span style="font-family">`, `<font>`, `class="MsoNormal"` → text kept, tags/attrs gone).
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Content/BodyTest.php tests/Feature/Forms/RichEditorButtonsTest.php` — expected FAIL.
- [ ] **Step 3: Implement.** `BodySanitizer` builds one `HtmlSanitizer` per sorted button set, memoised in a private array on the (scoped) instance. `EditorButtons::tagsFor()` maps buttons → elements/attributes (base tags `p`, `br`, `strong`… always; `h2`–`h4` only when their button is on; `attachFiles` → `img[data-media-id|alt]`, `figure[data-align|data-width]`, `figcaption`; `video` → `figure[data-embed|data-id|data-hash]`, `figcaption`; `table` → `table`, `tbody`, `tr`, `th`, `td[colspan|rowspan]`; `details` → `details[open]`, `summary`, `div[data-type]`; align buttons → `style` on `p`/`h2`–`h4`). Attribute values are checked by the two new attribute sanitizers (return null to drop). `EntryWriter` cleans with `$type->bodyButtons()`; `ThemeSettings` and `RichEditor::toStorage()` with `$field->allowedButtons()`.
- [ ] **Step 4: Run** the same command — PASS; then `vendor/bin/pest tests/Feature/Content tests/Feature/Forms tests/Feature/Resources tests/Feature/Themes`, `vendor/bin/pint --dirty`, `composer types:check` — all green.
- [ ] **Step 5: Commit** (code + specs together).

### Task 2: Toolbar layout and text tools (checkpoint 1)

**Files:**
- Modify: `resources/views/components/admin/rich-text.blade.php`, `resources/js/rich-text.js`, `resources/js/rich-text-field.js`, `resources/views/partials/admin/content/entry-form.blade.php` and `resources/views/partials/admin/content/fields/rich-text.blade.php` (pass the buttons), `resources/css/app.css` (fullscreen, count), `resources/css/site.css` (`.prose` sub/sup, code, pre, hr, aligned text), `resources/lang/{en,uk}/content.php` (`editor.*` keys), `package.json` (`@tiptap/extension-text-align`, `-subscript`, `-superscript`, `-character-count` or `@tiptap/extensions`, all 3.34.0)
- Test: `tests/Feature/Admin/Content/RichTextToolbarTest.php` (new, after the owner's yes)

**Interfaces:**
- Consumes: `RichEditor::allowedButtons()`, `hasWordCount()`, `ContentType::bodyButtons()`, `EditorButtons` layout groups.
- Produces: component prop `buttons` (list<string>) and `wordCount` (bool) on `<x-hata::admin.rich-text>`; JS `editorExtensions({ images, onLinkShortcut, buttons })` registering only enabled extensions; Alpine `richText` methods `toggleFullscreen()`, `setAlign(value)`, `openMenu(name)`/`closeMenu()`; the `＋` insert menu shell (items filled by tasks 3–5).

- [ ] **Step 1: Implement** the layout from the spec (`[block ▾] | B I U S x₂ x² <> | • 1. ❝ | ≡▾ | 🔗 🖼 ▶ | ＋▾ | ⌫ | … ⟨/⟩ ⛶ ↶ ↷`), showing only enabled buttons, hiding empty groups/separators, block select offering only enabled `h2`–`h4` (hidden with none); alignment popover; sub/sup/code/hr/clear formatting; Ctrl/Cmd+Shift+V pastes plain text; word/character count line under the editor (`trans_choice` forms for uk); fullscreen (`fixed inset-0 z-50`, sticky toolbar, body scroll locked, Esc leaves). Record the editor chunk's gzip size before and after in the report.
- [ ] **Step 2: Build and show** — `npm run build`, commit `dist/`, republish demo assets; report DONE_WITH_CONCERNS "awaiting the owner's look" with what to click.
- [ ] **Step 3 (after the owner's yes): Write tests** — `it renders only the enabled buttons` (field with `['bold','alignCenter']`: `data-test="rich-text-bold"` and the align menu present, `rich-text-table` absent, block select absent); `it hides the word count when switched off`; `it passes the type's body buttons to the entry form`; `it labels every button in both languages` (no raw `hata::` keys in the HTML for `en` and `uk`).
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Admin/Content tests/Feature/Localization` — PASS.
- [ ] **Step 5: Commit.**

### Task 3: Tables (checkpoint 2)

**Files:**
- Modify: `resources/js/rich-text.js` (`@tiptap/extension-table` 3.34.0, `resizable: false`, no `colwidth` in output), `resources/views/components/admin/rich-text.blade.php` (insert-menu item, contextual table bar), `src/Support/Content/BodyRenderer.php` (wrap `table` in `<div class="hata-table">`, pass-through check includes `<table`), `resources/css/site.css`, `resources/css/app.css` (editor table look, selected cells), lang files
- Test: `tests/Feature/Content/BodyRendererTest.php` (extend or create)

**Interfaces:**
- Consumes: Task 2's menu shell and `buttons`.
- Produces: `BodyRenderer::render()` wraps tables; class `hata-table` (documented for themes in Task 5).

- [ ] **Step 1: Implement** insert 3×3 with header row; contextual bar (add row above/below, add column before/after, delete row, delete column, header row on/off, merge, split, delete table) shown only while the selection is in a table; renderer wrap; `.prose` table styles (borders, header, horizontal scroll inside `.hata-table`).
- [ ] **Step 2: Build and show** (as Task 2).
- [ ] **Step 3 (after yes): Tests** — `it wraps tables for scrolling`; `it renders a body without tables, images or embeds without parsing` (assert output `===` input for a 50 KB body of paragraphs); editor-side: `it offers the table bar only with the table button` (view contains `rich-text-table-bar` only when enabled).
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Content tests/Feature/Admin/Content` — PASS.
- [ ] **Step 5: Commit.**

### Task 4: Images with caption, width, alignment; video (checkpoint 3)

**Files:**
- Modify: `resources/js/rich-text.js` (`MediaImage` becomes a figure node with `align`, `width`, caption; a `VideoEmbed` node; URL parser), `resources/views/components/admin/rich-text.blade.php` (image bar: align, width, caption on/off, alt, replace, remove; video dialog with a URL field and an error line), `src/Support/Content/BodyRenderer.php` (embed → iframe; figure attributes kept; pass-through check includes `data-embed`), `src/Support/Content/BodySanitizer.php` (`mediaIds`/`withoutMedia` see images inside figures; removing an image removes its empty figure), `resources/css/site.css`, `resources/css/app.css`, lang files
- Create: `src/Support/Content/VideoLink.php` (`VideoLink::parse(string $url): ?array{embed: 'youtube'|'vimeo', id: string, hash: ?string}`) — the server mirror of the JS parser, used by tests and available to themes; the JS parser in `resources/js/video-link.js` follows the same table.
- Test: `tests/Unit/VideoLinkTest.php`, `tests/Feature/Content/BodyRendererTest.php`, `tests/Feature/Content/BodyTest.php`

**Interfaces:**
- Consumes: Task 1's allowed attributes; Task 2's toolbar slots (`🖼`, `▶`).
- Produces: rendered embed markup `<figure class="hata-embed" data-embed="…"><div class="hata-embed-frame"><iframe src="…" title="…" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; encrypted-media; picture-in-picture; fullscreen"></iframe></div><figcaption>…</figcaption></figure>`.

- [ ] **Step 1: Implement** per spec; accepted links: YouTube `youtube.com/watch?v=`, `youtu.be/`, `/shorts/`, `/live/`, `/embed/` with or without `www.`/`m.`; Vimeo `vimeo.com/ID`, `vimeo.com/ID/HASH`, `player.vimeo.com/video/ID?h=HASH`. Iframe `title` = caption text or the translated "Video". Find every place that prints a stored `RichEditor` value (theme settings values in themes, `theme()` helper, resource values handed to themes) and route it through `BodyRenderer`; list them in the report.
- [ ] **Step 2: Build and show.**
- [ ] **Step 3 (after yes): Tests** — `VideoLinkTest` dataset of each accepted shape → expected triple, plus rejected (`https://evil.com/watch?v=dQw4w9WgXcQ`, `youtube.com/watch?v=short`, `javascript:`); `it renders youtube embeds from youtube-nocookie`; `it renders unlisted vimeo with its hash`; `it renders old bodies unchanged` (bare img → same output as before this release); `it keeps figure alignment and width`; `it finds media ids inside figures`; `it removes an image's empty figure when the media is deleted`; `it costs one query for all images and none for embeds` (query count).
- [ ] **Step 4: Run** `vendor/bin/pest tests/Unit/VideoLinkTest.php tests/Feature/Content tests/Feature/Admin/Content tests/Feature/Blocks` — PASS.
- [ ] **Step 5: Commit.**

### Task 5: Details, HTML mode, per-field buttons in the demo, docs (checkpoint 4)

**Files:**
- Modify: `resources/js/rich-text.js` (`@tiptap/extension-details` 3.34.0 or own node producing the stored markup), `resources/js/rich-text-field.js` (source mode, lazy `import('./rich-text-source.js')`), `resources/views/components/admin/rich-text.blade.php`, lang files, `resources/css/site.css` (`details`/`summary`)
- Create: `resources/js/rich-text-source.js` (CodeMirror 6 `@codemirror/view`, `@codemirror/state`, `@codemirror/lang-html`, pinned exact versions; `prettyHtml(html): string`; `droppedTags(html, allowedTags): string[]`)
- Docs: `docs/specs/content.md` (editor section), `docs/specs/resources.md`, `docs/specs/themes.md` (markup contract: `.hata-table`, `.hata-embed`, `figure[data-align|data-width]`, `details`), `docs/specs/blocks.md` (body buttons via `bodyEditor()`), `docs/decisions.md` decision 95 "The editor's tools are per-field buttons with Filament's names, enforced by the server's sanitizer" + its line in CLAUDE.md, `README.md` if it lists editor features
- Demo (separate repo `/Users/vitalii/Herd/hata-demo`): one resource field with `->toolbarButtons([...])` and one content type `bodyEditor()` trimming buttons, to show the owner
- Test: `tests/Feature/Admin/Content/RichTextSourceTest.php`, `tests/Feature/Content/BodyTest.php`

**Interfaces:**
- Consumes: everything above.
- Produces: final release state.

- [ ] **Step 1: Implement** details (insert-menu item; summary editable; open in the editor); source mode (button toggles; textarea while CodeMirror loads; the text is written to the Livewire property like the visual HTML — debounced and before any Livewire action; switching back lists `droppedTags` in a callout with "Back to HTML" / "Remove and continue"; new undo step); record the CodeMirror chunk's gzip size.
- [ ] **Step 2: Build and show** (demo field and content type included).
- [ ] **Step 3 (after yes): Tests** — `it saves the source text when saved in HTML mode` (Livewire test: set `form.body` to source text with a table, call `save`, stored body has the table cleaned by the type's buttons); `it offers the source button only when enabled`; `it keeps nested details`; docs parity: `TranslationParityTest` green.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Admin/Content tests/Feature/Content tests/Feature/Localization tests/Feature/Package`, pint, `composer types:check` — PASS.
- [ ] **Step 5: Commit** (Hata) and commit the demo separately.
