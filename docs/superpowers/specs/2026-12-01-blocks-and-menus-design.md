# Blocks and menus: design

Status: for the user's approval (2026-12-01), after the builder check. Themes release 2, planned as v0.7.0.

## Intent and why

Building the local copy of waiz.com.ua on the new themes showed that some parts of a page are not pages and not theme
settings: the contacts in the header, the home slider, the footer text, the menus. Today they live in the theme's
settings, so they are tied to one theme, cannot repeat (two contact blocks), cannot be shown on some pages only, and the
menu is built in code because Hata has no menus. The user wants them as their own entities "like modules in Joomla or
widgets in WordPress": an editor changes and translates them without a developer, the theme only says where they may go.
The user's words: "контакти, слайдер і футер, щоб редактор міг міняти і перекладати, те ж меню. Все як ти описав".

## Goals

- **Blocks**: content units of a kind (block type) — Text, Contacts, Slider, Menu, and any type a site or module adds.
- **One record per language**, linked as translations, exactly like pages and posts (the user chose this, variant A):
  the same list, form, language codes, "create translation", shared fields, trash, permissions, media usages.
- **Positions**: a theme declares named places in its manifest (`header`, `sidebar`, `footer`, `home-hero`, …); its
  layout prints a position; Hata draws the blocks placed there.
- **Placement** per block (all its translations share it): a position, an order, and where it shows — on every page,
  only on chosen pages, on every page except chosen ones, or on chosen content types.
- **Menus** built in the admin, translated, placed through a block of type Menu.
- **Blocks outlive themes**: switching or deleting a theme never loses a block; a block whose position the active theme
  lacks is kept and shown in the admin as "not in this theme".

## Non-goals (this release)

- A drag-and-drop page builder, blocks inside a page body, per-block CSS or custom HTML fields.
- Scheduling blocks by date, per-user or per-device visibility.
- Mega menus, menu icons, more than three menu levels.

## Anti-goals

- No query per block or per menu item on a public page; no folder scan.
- No coupling to a theme: block data never lives in a theme folder or in theme settings.
- An editor never needs a developer to change a phone number, a slide or a menu item.
- Public pages stay plain Blade (decision 59): no Livewire, no Flux, no admin JavaScript.

## Approaches considered

- **A. A block is a record per language in `entries`, of a non-routable content type** — chosen by the user. Reuses the
  whole content machinery; a value identical for all languages (a phone, a slide image) is a shared field.
- B. One block row with per-language values inside one form (language tabs) — a second translation model beside the
  first; the user already rejected language tabs in one form for pages (decision 58).
- C. Extend theme settings — ties content to a theme, the very problem being solved.

## Data

- **Block types are content types** that are not routable: a `BlockType` base (extends `ContentType`) answers
  `routable(): false`, is flat, has no public base, no sitemap entry, no preview, no SEO card, no template select. Its
  records live in `entries` (`slug`/`path` are internal and unique per type and language, as for any type) with
  translations in `entry_groups`, fields in `fields` JSON, shared fields in `entry_groups.shared`. ContentRouter, the
  sitemap, the public lists and search ignore non-routable types.
- **Placement**: a new table `block_placements` — one row per block group: `entry_group_id` (unique), `position`
  (string, a position key; nullable = not placed), `order` (int), `visibility` (`all` | `only` | `except` | `types`),
  `targets` (JSON: a list of entry group ids for only/except, a list of content type keys for types), timestamps.
  Placement belongs to the group, so every language shows in the same place.
- **Missing translation**: a block shows in a language only if it has a public record in that language; a placement
  option `fallback` (bool, default off) shows the default language's record instead.
- **What the rules match** (the author's calls after the builder check): on a record's page the record's group and type;
  a chosen page may include the pages under it (`targets` entries carry an `children` flag); the home page is a target
  of its own (`home`), whichever view draws it; `types` covers a type's records, its list at the base and the term pages
  of its taxonomies; error pages (404, 500) show only `all` blocks; a preview matches as the record it previews.
- Block records have a status like other records (published / draft); drafts never show on public pages.

## Block types shipped with Hata

- **Text**: a rich text body (the footer, a notice).
- **Contacts**: phones (a list), e-mail, address (text), opening hours (text), map link; phones and e-mail shared
  across translations by default.
- **Slider**: slides — each an image, a title, a text, a link (an entry, the home page, a type's list or a URL); needs
  a new **Repeater** field (a list of rows of sub-fields, image ids recorded as media usages).
- **Menu**: an item tree (up to three levels); each item links to an entry (by its group, so it follows the visitor's
  language to the translation; an item whose target has no public translation in the language is left out), to the
  home page, to a type's list (both through `ContentLocales::route()` in the visitor's language) or to a URL, with its
  own label (defaults to the target's title). Needs a new **Menu items** field.
- **Lists belong to each translation** (the user's choice, 2026-12-01: "варіант а"): slides and menu items are a
  translation's own data, like a page's body. Creating a translation copies the list (`copyFor()`), then each language
  edits its own — a slide or menu item added in one language is not added to the others, and menus may differ per
  language (waiz's English menu has no Vacancies). A repeater or menu-items field is never a shared field.
- A site or module registers its own block types the same way as content types (`config/hata.php` → `content.types`
  or `ContentTypes::register()`), so a shop module can add "Featured products".
- **Block types share the content-type registry** (the author's call): one key space and the same permissions per key;
  the Site settings → Content types switch applies (a switched-off block type shows nowhere and leaves the menu); they
  appear under Blocks in the admin menu, never in the Content group, and are left out of the content dashboard widget;
  `make:content-type --block` writes a block type.

## Themes

- Manifest: `'positions' => ['header' => 'Header', 'footer' => 'Footer', …]` (keys follow the theme key rule; labels
  literal or `theme::` keys).
- Layout prints `@hataBlocks('footer')` (or `blocks('footer')` returning the HTML). Each block draws through a chain:
  `theme::blocks.<type>` → `hata::blocks.<type>` (Hata ships plain, unstyled-but-tidy default views), with variables
  `block` (the record), `fields`, `position`. A theme may also loop the blocks itself (`blocks_in('header')` returns the
  records) when it needs full control, e.g. a slider markup.
- Positions of the active theme are what the placement select offers; a stored position the theme lacks is kept and
  labelled "not in this theme"; a deleted theme leaves placements inert (theme independence, decision 85).
- The waiz demo theme moves contacts, slider, footer and its menus from settings to blocks — demo work after the
  release, not part of Hata's plan.

## Admin

- A sidebar entry **Blocks** (Content group), one item with no submenu, opening one page with two tabs (amended
  2026-12-01, the user's word after seeing the build: "чи не простіше мати просто одну сторінку блоки … фільтр по
  їхньому типу", then "робимо зараз, вкладки на одній сторінці"; the first design gave each block type a submenu item
  and a list page of its own, which is a page per one to five records and a sidebar that grows with every type):
  - **All blocks**: one list of every block type's records with a filter by type (also by position and language), the
    usual search, trash and bulk actions, and a Create button that offers the types.
  - **Positions**: the active theme's positions with the blocks placed in each, in order, with reordering and a link
    to each block — the overview an editor needs ("what is in the footer?").
- Each block keeps the usual form; it has a **Placement** card (position select from the active theme, order, where
  it shows: all / only these pages / all except these / these content types — pickers search records).
- Permissions per block type, as for content types (`<type>.view|create|edit|delete`).

## Cost per public request

- One query loads the placements of the active theme's positions joined with the current language's published block
  records (and the default language's for `fallback`), memoised for the request; rules are evaluated in PHP against the
  current record's group and type. A cache keyed by language and a version bumped on any block or placement save may
  remove even that query (builder's call, measured).
- Menus: one query resolves all linked entry groups to the current language's paths, for all menu blocks on the page.
- Pages that print no position pay nothing.

## Release

v0.7.0 (minor: new tables, new field kinds, new block types). Specs: a new `docs/specs/blocks.md`, updates to
`themes.md`, `content.md`, `admin-menu.md`, `package.md` (what changed, making a block type). A decision in CLAUDE.md.
