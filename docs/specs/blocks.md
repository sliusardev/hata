# Blocks

A block is a piece of content drawn inside the public pages rather than at an address of its own: a footer, a notice,
contacts, a slider, a menu ("like modules in Joomla or widgets in WordPress", the user's words). Editors write blocks
as records of **block types**, translate them like pages, and place them in the **positions** the theme in use
declares; the theme's layout prints a position and Hata draws the blocks placed there. Blocks are content, never theme
data: switching or deleting a theme loses no block. Design: `docs/superpowers/specs/2026-12-01-blocks-and-menus-design.md`;
decision 87.

Contents: block types and their fields, placements and their rules, blocks in a theme (positions, views, the variables
contract, helpers), the cost per request, the admin (the Blocks cluster with All blocks and Positions, its menu entry, the form card), permissions,
making a block type, known limits, tests.

## Block types

`Hata\Content\BlockType` extends `ContentType` ([content](content.md)). A block type is a content type that
is never routed:

| Method | In a block type |
|---|---|
| `routable()` | `false` (final). `ContentType::routable()` is `true` for every other type |
| `hierarchical()` | `false` (final): blocks are flat |
| `base($locale)` | `null` (final): no public address |
| `without()` | `['seo', 'image']` by default; `publication` (the status) and `body` stay. A type with an image leaves `image` out of its own list; a type that drops more adds to it (`[...parent::without(), 'body']`) |
| `supports('seo')` | always `false`, whatever `without()` says: a block is not a page |

Everything else is a content type's: `key()`, `icon()`, `fields()`, the labels, `translationPrefix()`. So a block
type shares the content-type registry and everything built on it:

- **One key space.** It is registered like any type (`config/hata.php` → `content.types`, or
  `ContentTypes::register()` from a module's provider), and `register()` refuses a key another type already has.
- **The same permissions.** `<key>.view|create|edit|delete` are registered with `PermissionRegistry`.
- **The same switch.** Site settings → Content types lists it; a block type that is off is left out of
  `ContentTypes::active()` and `blocks()`.
- **The same records.** Its records are rows of `entries`, one per language, translations linked by `entry_groups`,
  the type's fields in `fields` (shared ones in `entries.shared`, the same on every record of the group), the same trash. `slug` and `path` are internal
  (unique per type and language, as for any type); no address is built from them.
- **The same fields**, plus the list field for blocks made of repeated parts: a `Repeater`
  ([content](content.md), "Fields") holds rows of sub-fields (the slider's slides: an image, a title, a text, a link).
  Its rows belong to each translation, never shared; a new translation starts from a copy of them.
  A `MenuItems` field holds a menu's tree (three levels and 200 items by default, `maxDepth()` and `maxItems()`; the Menu block's depth is `hata.content.menu_depth`), each item an optional label and a
  link; a `Link` field holds one link (a slide's). A link (`Hata\Blocks\MenuLink`) leads to a record by its group of
  translations, the home page, a type's list or an allowed URL (`http(s)://`, `mailto:`, `tel:`, a site path; never
  `javascript:`). Both are described in [content](content.md), "Fields"; the menu items, like a repeater's rows, belong
  to each translation.

`ContentTypes::blocks()` returns the active block types and `ContentTypes::routable()` the active types with public
addresses, each a list in registration order.

### What ignores block types

A block type is never part of the public site or of the site's content counts:

- `ContentRouter` looks a path up only among `ContentTypes::routable()`, so a block record never answers an address
  (`/<its path>` is a 404, a preview included), and its type has no list at a base.
- The sitemap lists records, lists and terms of routable types only.
- `hata:content-type` does not refuse a new base because a block record has that path (only records of routable
  types at the root are addresses a base would hide).
- A term page lists records of routable types only (`ContentType::getPublicRecordsQuery()`).
- An editor's preview of a page in a switched-off language is granted by the `edit` permission of a routable type
  only (`SetContentLocale`).
- The content dashboard widget (`ContentWidget`) counts routable types only, and is shown only to a user who may list
  one: a user who may list only block types sees the recent changes alone. The recent changes widget keeps block
  records: editing a footer is a change.
- The Content group of the admin menu has no item of its own for a block type (`ContentServiceProvider::menuItems()`):
  block types are listed together on All blocks, the Blocks cluster's entry (below, "Admin"); their forms are the
  content forms (`admin.content.create`, `admin.content.edit` with the type's key).

### Block types shipped with Hata

Hata ships four block types in `src/Content/Types/Blocks`, listed in the default `config/hata.php` →
`content.types` after the four content types. Their keys (`text`, `contacts`, `slider`, `menu`) are not the key of
any kit content type. Their names and permission labels are Hata's (`translationPrefix()` is `hata::`:
`hata::content.types.<key>.*`, `hata::permissions.groups.<key>` and `items.<key>.*`); their field labels and hints are
`hata::blocks.fields.*`. Each has a status (`publication` stays) and none has an image, an excerpt, an author or SEO
(`without()` adds `excerpt` and `author` to the base list; Contacts, Slider and Menu add `body` too), so the form of
each shows the title, the status card, the Placement card, the language card and what the table says (the slug is
internal: made from the title on Save and never shown; the editable "Internal name" field is gone since 6a). A block type with a body chooses its editor's
buttons like a content type, with `bodyEditor()` (`return $editor->toolbarButtons([...])` or
`->disableToolbarButtons([...])`; [content](content.md), "Content types"); the body's save keeps only those buttons'
markup. Text keeps every button:

| Type | Class | Icon | Form shows | Fields |
|---|---|---|---|---|
| Text (`text`) | `TextBlock` | `bars-3-bottom-left` | the body (the rich text editor) | none of its own |
| Contacts (`contacts`) | `ContactsBlock` | `phone` | the fields, in two cards | `phones` (`Textarea`, **shared**, one number per line, said by its hint), `email` (`TextInput->email()`, **shared**), `address` (`Textarea`), `hours` (`Textarea`), `map_url` (`TextInput->url()`, **shared**: `http(s)://` only, through the links' allowlist, since a view prints it in an `href`) |
| Slider (`slider`) | `SliderBlock` | `photo` | the slides | `slides` (`Repeater`, at most `SliderBlock::MAX_SLIDES`, 20 rows of `image` `MediaFile->accept('image')`, `title` `TextInput`, `text` `Textarea`, `link` `Link`; no sub-field required) |
| Menu (`menu`) | `MenuBlock` | `bars-3` | the menu items | `items` (`MenuItems`, the default 200 items, as deep as `config('hata.content.menu_depth')`, 3 by default; a subclass's `maxDepth()` wins over it) |

The shared fields (`phones`, `email`, `map_url`) are the same on every record of a group of translations (`entries.shared`); the
address and the hours, the slides and the menu items belong to each translation: a new translation starts with them
empty (`Entry::blankFor()`) or, as a copy, from a copy of them (`Entry::copyFor()`).

A site that published `config/hata.php` before v0.7.0 keeps its own `content.types` list, which replaces the default
as a whole, so it does not get the four until it adds them ([package](package.md), "What changed for v0.7.0"); nothing
depends on them being registered (the suite runs with the pages type alone). Their permissions: "Permissions" below.

## Placements

Where a block is drawn is its **placement**, one row of `block_placements` per block group (`entry_groups`), so every
language of a block shows in the same place. The model is `Hata\Models\BlockPlacement`, reached from a group with
`EntryGroup::placement()` (groups of other types have none).

| Column | |
|---|---|
| `entry_group_id` | unique, foreign key to `entry_groups` (cascade on delete) |
| `position` | `string(64)`, nullable: a position key of the theme; null is "not placed". The key rule is `BlockPlacement::POSITION_PATTERN` (lowercase letters and digits in words joined by a hyphen or an underscore: `home-text`, `home_text`), at most `POSITION_MAX` (64) characters. The keys a theme offers are its manifest's `positions` (`ThemeManifest::$positions`, labels for display from `positionLabels()`; see [Themes](themes.md), "Positions"). A key the theme in use lacks is kept |
| `order` | int, default 0: the order within the position |
| `visibility` | `string(8)`, default `all`: one of `BlockPlacement::VISIBILITIES`, `all`, `only`, `except`, `types` |
| `targets` | JSON, nullable (cast to an array): null for `all`; for `only` and `except` a list of `'home'` (`BlockPlacement::HOME`, the home page) and `{"group": <entry group id>, "children": <bool>}` (a record's group, with the records under it when `children`); for `types` a list of content type keys |
| `fallback` | bool, default false: show the default language's record where the block has no public record in the visitor's language |

The index `(position, order)` serves a page reading a position's blocks.

### Where a block shows: the rule

The placement's rule is matched in PHP against the page's context (`Hata\Blocks\BlockContext`, scoped), which the page
sets before its view renders: `ResourcePage` (`forRecord()` for a content record and a preview, `forTerm()` for a
term, `forHome($record)` for the home record drawn at `/`, `forResourceRecord()` for a resource's record: kind
`RECORD` with the resource's key as its type, `forList($resource)` at any list's base), `HomeController` (`forHome()`
with the language's home record (`HomeType`) when it exists, public or not, else null: a theme's home without a record,
the plain home, the introduction), `ThemeErrorPages` (`forError()`). Since 6b a theme's
positions show on resource pages too.

| Visibility | Shows on |
|---|---|
| `all` | every public page drawn by the theme, error pages and pages that set no context included |
| `only` | the targets: `home` on the home page whichever view draws it (the home record, a theme's home, the plain home, the introduction); a `{group, children}` target on the record of that group (the home records' group too, on the home), and with `children` on the records under it (same type and language, by path) |
| `except` | every page except the targets above, a page that sets no context included (it is none of the targets); never an error page |
| `types` | a type's records (the home page when it has a home record: the type `home`), its list at the base, and the term pages of its taxonomies (a taxonomy named itself covers its terms) |

On an error page (404, 500, …) only `all` blocks show. On a page that sets no context (a module's page drawn in the
theme's layout, say) `all` and `except` blocks show, and `only` and `types` blocks do not. A preview matches as the
record it previews.

### Saving: `SaveBlockPlacement`

`Hata\Actions\Blocks\SaveBlockPlacement::handle(HataUser $actor, EntryGroup $group, array $data): BlockPlacement`
creates the group's placement or replaces all of its values (`position`, `order`, `visibility`, `targets`, `fallback`;
a value left out takes its default). Its rules:

- The actor needs the type's `<type>.edit` (`Gate::forUser($actor)->authorize()`, decision 25).
- A group whose type is not a registered block type is refused with `ProtectedActionException`
  (`hata::blocks.placement.not_a_block`).
- Invalid data is a `ValidationException` keyed by field: `position` null, empty or matching the key rule;
  `order` an integer from 0 to 1,000,000; `visibility` one of the four; `targets` required (a non-empty list, at most
  `MAX_TARGETS`, 500) for `only`, `except` and `types`, ignored for `all`. For `only`/`except` each target is `'home'`
  or an array with only `group` (an integer, `targets.N.group`) and `children` (a boolean, `targets.N.children`); the
  groups must exist and be of a registered routable type (`ContentTypes::registeredRoutable()`, switched on or off), checked in one query. For `types`
  each key must be a registered routable type's (`targets.N`): a block type is not a target. A type that is switched off keeps its pages and its place in a rule, so switching it on again restores them (decision 68); the card offers only the active types and the public side leaves the others out.
- Targets are stored normalized (`children` always present) and without repeats.
- The write happens in a transaction that locks the group's row, so two first saves cannot both insert.

### Purge and unlinking

- A block group ends with its last record (`EntryGroup::deleteEmptied()`, called by `ContentType::purging()` under
  `ForceDeleteRecord::purge()`, and by `LinkTranslation`); its placement is deleted with it, explicitly, besides the foreign key's cascade.
- Unlinking a translation (`UnlinkTranslation`) gives the unlinked record a new group without a placement (not
  placed); the placement stays with the original group and its other translations.

## Blocks in a theme

**Positions.** A theme declares the places of its layout where blocks may go in its manifest, `'positions' => ['header'
=> 'Header', 'footer' => 'theme::positions.footer']` (keys follow `BlockPlacement::POSITION_PATTERN`, labels literal or
`theme::` keys; [Themes](themes.md), "The manifest" and "Blocks in a theme"). The theme made by `hata:theme` declares
`header` and `footer` and prints them in its header and footer partials.

**Printing a position.** A theme's layout prints a position with `@hataBlocks('footer')` (a Blade directive compiled to
`app(Hata\Blocks\Blocks::class)->render('footer')`, so cached views work) or `{{ blocks('footer') }}` (an
`HtmlString`); Hata draws there the blocks placed in it that show on the page, with no wrapper of its own; each block's HTML is
trimmed, so a block that prints nothing (a menu whose items all lead nowhere, a slider without slides) adds nothing, not
even a line break, and a theme's `:empty` rule on the position's wrapper matches.
`blocks_in('footer')` hands a theme the records to draw itself. `Hata\Blocks\Blocks` (scoped: resolve it per call,
never hold it) does the work.

### What shows

- **The theme's positions.** Only a position the theme in use declares (`ThemeManifest::$positions`) is drawn; a
  stored position the theme lacks prints nothing and the placement is kept (it shows again with a theme that has it).
  Without a theme nothing is drawn: Hata's built-in pages print no position. A deleted theme's placements are inert.
- **Published blocks of active block types.** A block's record must be public (`Entry::public()`: published, the date
  reached, not trashed) and its type on (`ContentTypes::blocks()`). Drafts and scheduled blocks never print, for
  anyone, editors included: a block has no preview.
- **The visitor's language.** A block shows in the language of the page only if it has a public record in it; with the
  placement's `fallback` on, the default language's public record is shown instead. Otherwise nothing is printed, no
  wrapper either.
- **Order.** By the placement's `order`, then by the placement's id (the order blocks were first placed in).
- **Where.** The placement's rule against the page ("Where a block shows: the rule", above).

### Menus and links

`Hata\Blocks\MenuResolver` turns stored links (`MenuLink`: a menu's items, a slide's link) into addresses in the
visitor's language:

- `entry` leads to the group's public record in the language (its address; the home records are not routable, so a menu reaches the home through `home`). With no public record there (one its type's own `getPublicEloquentQuery()` leaves out is not public), the item is left out, for everyone, editors included, with its
  children. Only records of routable types are ever linked: the picker offers the active ones, and validation accepts a stored link to a type that is switched off, so such a menu can still be saved (the public side leaves the item out).
- `home` leads to `ContentLocales::route('home')` in the language.
- `list` leads to the list of a content type, or of another resource with public pages, at its base (`Resource::listUrl()`); left out when the type is
  off, not routable, or has no list in the language (`ContentType::hasList()`, which asks `hasPublicList()`).
- `url` is printed as stored after `MenuLink::isAllowedUrl()` passes again; left out when it fails.
- `record` leads to a resource's record (stored as the resource's key and the record's, never an address): the address
  is the resource's `getPublicUrl($record, $locale)` in the visitor's language, worked out on each render, so a renamed
  slug, a moved record or a new language prefix never breaks it. A translatable resource's link follows the record's
  `translation_group` to its translation in the language, which must itself be public (a draft, scheduled or trashed
  translation, or one the resource's own `getPublicEloquentQuery()` leaves out, gives no link; asserted). Left out,
  for everyone, when the resource is gone or has no public pages, the record (or its translation) is not public in the
  language (`getPublicEloquentQuery()`, with an address), or `getPublicUrl()` returns null. Its label falls back to
  `getRecordTitle()`; `current` on that record's own page (`ResourcePage` sets `BlockContext::forResourceRecord()`,
  which leaves the placement rules as on any other page).
- An empty label falls back to the record's title, the type's plural name, `hata::blocks.public.home` ("Home") or the
  URL itself. `current` is true for the item of the page shown: the record's group (the term's, the home
  record's), `home` on the home page, a list at its base; never for a URL. A menu item also has `active`: it is the
  page shown or leads to it through its children, so a menu highlights the branch without working it out.

### The variables contract

Each block is drawn through the first view that exists of `theme::blocks.<type>.<position>` →
`theme::blocks.<type>` → `hata::blocks.<type>` (never another theme's view). So the position a block is placed in
decides its look, and the file name says which: `blocks/menu/header.blade.php` draws the menus placed in `header`,
`blocks/menu/footer.blade.php` those in `footer`, `blocks/menu.blade.php` a menu anywhere else. Three menus with
three designs are three positions and three files, with no choosing code in any of them. A view runs no query:
everything it prints is loaded before.

| Variable | |
|---|---|
| `block` | the `Entry` (title, type, locale, `fields`, …); its `group` is loaded, so `fieldValue()` reads a shared field without a query |
| `fields` | field name => the value ready to print (`Blocks::fields($block)`, built by `Hata\Blocks\BlockFields` on `Hata\Support\Content\FieldValues`, the resolver a `Builder`'s blocks share) |
| `body` | the body as an `HtmlString` with its images' addresses (`Blocks::body($block)`); empty for a type without a body |
| `position` | the position's key |
| `menuDepth` | how many levels the theme draws a menu in the position (its manifest's `menuDepth`, [Themes](themes.md), "A position's menu depth"), null for no limit; read from the manifest already loaded, no query. Hata's `blocks/menu` view stops drawing there |

`fields` by field kind: a `MediaFile` is the `Media` record or null (no file, a file that is gone, a file that is not
an image in an image field); a `Gallery` the list of `Media` images that still exist; a `Link` an
`array{url: string, label: string, current: bool}` or null when it leads nowhere; `MenuItems` the tree, each item
`array{label: string, url: string, current: bool, active: bool, children: list<…>}` without the items that lead nowhere; a
`Repeater` the list of rows, each an array of its sub-fields resolved the same way (a slide: `image` `Media|null`,
`title`, `text`, `link`); a `Builder` the list of its blocks of a declared kind, each `array{type: string, data:
array}` with `data` its fields resolved the same way (a block of a kind no longer declared, or an item that is no
block, is left out; the theme loops it, or draws a page's builder with `@hataBuilder`, [themes](themes.md), "Builder
blocks in a theme"); a `RichEditor` an `HtmlString`; any other field its stored value. Labels, titles and texts are
plain strings: a view prints them escaped (`{{ }}`); `body` and rich text were cleaned on save and print as they are.

The block's type then has the last word, `BlockType::present(array $fields): array` (no query), so a value is checked
or split once and no view of any theme does it:

- Contacts: `phones` is a list of `array{label: string, href: ?string}` (one per non-empty line; `href` a `tel:` link
  of the digits and a leading `+`, null for a line without digits), `email` and `map_url` are null unless they are an
  e-mail and an allowed `http(s)://` address, `address` and `hours` are trimmed, null when empty.
- Slider: `slides` comes without the slides that have no image, title, text or link.

A block type of the site's own overrides `present()` the same way.

`block_fields('position')` (`Blocks::fieldsIn()`) gives the fields of the first block shown in a position, an empty
array when there is none: for content a theme prints in several places itself from one block (the contacts in its
header, its footer and a call button).

A theme that loops itself:

```blade
@foreach (blocks_in('home-hero') as $slider)
    @php($fields = app(Hata\Blocks\Blocks::class)->fields($slider))
    <div class="hero">
        @foreach ($fields['slides'] as $slide)
            <figure>
                @if ($slide['image'])<img src="{{ $slide['image']->url() }}" alt="{{ $slide['image']->altFor(app()->getLocale()) }}">@endif
                <figcaption>{{ $slide['title'] }}</figcaption>
                @if ($slide['link'])<a href="{{ $slide['link']['url'] }}">{{ $slide['link']['label'] }}</a>@endif
            </figure>
        @endforeach
    </div>
@endforeach
```

`Blocks::placement($block)` gives the placement a block of `in()` was drawn by.

### Hata's default views

`resources/views/blocks/{text,contacts,slider,menu}.blade.php`, plain HTML with no Livewire, Flux, admin CSS or
script (decision 59) and no styles of their own: a theme styles their stable classes. Each block's outer element has
`hata-block hata-block-<type>`.

| Type | Markup and classes |
|---|---|
| Text | `div.hata-block-text` > `div.hata-block-body.rich-text-content` (the body; a theme styles `.hata-block-body` with the rich text block of the starter, `rich-text-content` is Hata's own class for `site.css`) |
| Contacts | `ul.hata-block-phones` (one `li` per phone line, an `<a href="tel:…">` whose address keeps the digits and a leading `+`, plain text for a line without digits), `p.hata-block-email` (`mailto:`), `address.hata-block-address` and `p.hata-block-hours` (line breaks kept), `p.hata-block-map` (an `<a rel="noopener">` "Show on the map", printed only for an allowed `http(s)://` address) |
| Slider | `div.hata-block-slider` > `ul.hata-block-slides` > `li.hata-block-slide` with `img.hata-block-slide-image`, `p.hata-block-slide-title`, `p.hata-block-slide-text`, `a.hata-block-slide-link`; a plain list, no script; slides with nothing to show never arrive (`SliderBlock::present()`); nothing without slides |
| Menu | `nav.hata-block-menu` (`aria-label` = the block's title) > `ul.hata-menu` > `li.hata-menu-item` (`is-current` and `aria-current="page"` on the page's item) > `ul.hata-menu-children` …; nothing without items |

### The guard

Drawing runs inside the theme's render guard (decision 85): a theme's block view that throws is logged once a day
(`Themes::renderFailed()`) and the block is drawn with Hata's view; a block Hata cannot draw either (a site's own type
with no view in the theme or in Hata, or Hata's view throwing) prints nothing and is logged once a day per view and
reason. The page around it is never harmed: a view that throws makes Laravel flush the view factory's state (the
layout's sections and stacks), so `Hata\Blocks\BlockView` puts that state back before the guard goes on.

The query that reads the placements is guarded too: when it fails (the database is away, or the migration has not
run) every position is empty for the request and the failure is logged once a day, so a theme's error page with
positions in its layout is still drawn by the theme.

## Cost per request

- **One query** for every position of the theme: the placements of the declared positions joined with their records
  (the visitor's language, and the default language's where `fallback` is on) and their groups (the shared fields),
  run on the first position the page asks for and remembered for the request. None without a theme, for a theme
  without positions, for a page that prints no position, or while every block type is off.
- **At most one more** for the records the shown blocks' links lead to (every menu and link field of every block shown
  in any of the theme's positions on the page, together), only when some link leads to a record; and **one per
  resource** the `record` links name, a translatable one too (the linked rows joined on `translation_group` to the
  resource's public query in the language, kept whole as a subquery so its conditions apply to the target alone),
  whatever the number of links (asserted with 1 and 5 links to two translatable resources and one without
  translations in `tests/Feature/Blocks/ResourceRecordLinksTest.php`: one query each).
- **At most one more** for the files of the shown blocks (field files, slides' images, a builder's blocks' and their
  rows' files and the bodies' images together; `BodyRenderer::render()` takes the loaded files), only when some block
  uses a file.
- **At most one more** for the ancestors of the record shown (their groups, by its path), only when a rule in play
  includes the pages under a target that is not the record itself and the record has a parent.
- **Error pages.** A 404 (a guest's included: bots hit them constantly) or another error page drawn by the theme
  prints its layout's positions with the blocks shown on every page (`all`) and pays for them like any page: one query
  for the blocks, at most one for their links and one for their files, never the ancestors (an error page has no
  record). Asserted: a guest 404 in the fixture theme costs exactly one query more than without a theme with only a
  text block, and three more with a menu that links a page and a text with an image. The user accepted that cost
  (decision 87, amending decision 85's "a guest 404 makes as many queries with a theme as without", which now holds
  for a theme whose 404 prints no position); no cache is built for it ("Known limits").
- **PHP work only for what is printed.** The first block drawn loads the ids of every block shown in the theme's
  positions on the page (so the links and files queries above stay one each), but a block's `fields` and `body` (its
  menu resolved item by item, its body's images) are built only when the block is drawn or asked for (`fields()`,
  `body()`): a block in a position this page does not print costs its share of the ids and nothing more.
- **Remembered per language and page.** The candidates are remembered for the request's language, and what was built
  from them (placements, fields, links) for that language and page context: a change of either (a language switch
  inside one request, or a 500 page drawn after a failed render) builds them again, so `current` and the links follow
  the page drawn.
- Never a query per block, per slide or per menu item: the tests assert a record page with text, contacts and two
  menus of ten items in two positions costs exactly two queries more than the same page without a theme, a theme that
  prints no position (and no theme) none, a theme with empty positions one, files one more and a `children` rule one
  more.

## Admin

The Blocks screen is a cluster of two tabs on Hata's shared API (decision 114): **All blocks**, a resource list of
every block type (a resource group), and **Positions**, a Hata page with a view of its own. Both run on the engine
every other admin screen uses; no list or action code is the blocks' own. Both take header and footer widgets
(v0.27.0, [widgets](widgets.md)): All blocks `Hata::widgets('content.@blocks')`, Positions `pages.block-positions`; a
block type's form `content.<type>.create` and `content.<type>.record`.

### The Blocks cluster and its menu entry

`Hata\Content\BlocksCluster` is Hata's own cluster (locked like the settings cluster, `Pages::addOwnCluster()`): key
`blocks`, title "Blocks" (`hata::navigation.blocks`), icon `rectangle-group`, group `content`, order 800 (after the
content types, before the media library).

| Address | Route | What |
|---|---|---|
| `/admin/blocks` | `admin.clusters.blocks` | the cluster's redirect (`ClusterController`) to the first tab the user may open; 403 when none |
| `/admin/blocks/all` | `admin.blocks.all.index` | All blocks: `BlocksResource` (key `blocks`, slug `all`, order 10), `hata::admin.resources.index` (`ResourceListPage`) |
| `/admin/blocks/positions` | `admin.pages.block-positions` | Positions: `Hata\Content\Pages\BlockPositionsPage` (key `block-positions`, slug `positions`, order 20) |

The tab bar is the cluster's (`cluster-tabs`, the tabs `cluster-tab-resources.blocks` and
`cluster-tab-block-positions`), drawn by the shared cluster code; the header shows "Blocks" above the tab's own title.
The block forms stay at `content/<type>/create` and `content/<type>/{record}/edit` (resource forms of the block types,
which are not in the cluster) and draw no tab bar.

The menu has one entry for the cluster, key `blocks` (`Hata::menu()->modify('blocks', …)`), with no submenu: a block
type is never an item of its own. It shows to a user with `admin.access` who may open one of the tabs (asked from the
registries and the user already loaded, no query), and is left out while every block type is off. It is current on
both tabs and their routes, and on the create and edit forms of block types through
`BlocksResource::activatesClusterMenu()` (the form's route and the `resource` parameter's type, from the registry, no
query), never on the forms of other types. Until 2026-12-01 the entry had a submenu with "Positions" and an item per
block type; after seeing the build the user asked for one page listing every block with a filter by type (a site may
have many kinds of blocks with one to five records each).

The old addresses are gone with no alias (decision 114): the routes `admin.blocks` and `admin.blocks.positions`, and
`/admin/blocks` as the list itself.

**The reserved key.** `BlocksResource` is always registered (`ResourcesServiceProvider`), whether or not a block type
exists, because the cluster's routes must exist when the routes load and block types register at runtime (tests,
modules). So `blocks` is Hata's own key on every site: `Resources::register()`, `ContentTypes::register()`,
`hata:resource`, `hata:content-type` and `hata:cluster` refuse it (`BlocksResource::keyRefusal()`: "The key [blocks]
is Hata's own: All blocks, the list of every block type (…, at /<admin>/blocks/all). Give the … another key."), and
the locked cluster key refuses a page or another cluster keyed `blocks`. Without an active block type All blocks is
unavailable (`ResourceGroup::isAvailable()`: its list answers 404, its tab is not drawn) and Positions is a 403, so
the cluster's address is a 403 and the menu has no entry.

**A block type's own list address.** `content/{type}` of a block type (`admin.content.index`) answers a redirect
(302) to All blocks narrowed to the type, `/admin/blocks/all?filter[type]=<key>`, keeping `tab`, `q`, `sort`, `dir`
and the language (`filter[locale]`); anything else is dropped. The list's own authorization runs first, so a user who
may not open the list gets 403, never a redirect. Every link to a type's list goes through
`ContentType::getUrl('index')`, final on a `BlockType`, which writes the same address: the form's back link (which
reads "Blocks", `formBackLabel()`), the redirect after moving a record to the trash from its form, the dashboard's
content widget.

### All blocks

`Hata\Content\BlocksResource` is a `ResourceGroup` ([resources](resources.md), "Resource groups"): one resource list
over `entries` whose members are the active block types, in the registry's order. The list engine treats it as one
resource; wherever it holds a record it asks `recordResource($record)`, the record's own block type (by its `type`
attribute, no query), so edit links, row permissions, the status column and every action work through that type's
permissions, fields and hooks. The group owns nothing: no permissions, rows, public pages, search index, form or menu
item of its own.

| Part | |
|---|---|
| Rows | the records of the active block types the user may view (`allowedMembers('view')`), one flat list, newest first (`date`, published on, else made on), 20 a page. A row has no address line, no thumbnail and no "View on site" |
| Columns | the title (`EntryTitleColumn`, the content title cell: a link to the record's form, the language chips), **Type** (`type`, order 12, on `content.@blocks`, from `md`: the type's label from the registry, drawn while the list holds two or more types), **Position** (`position`, order 14: the position's label in the theme in use, "<key> — not in this theme" when the theme lacks it, or "Not placed"; read with the rows through a subquery on `block_placements`), the status (`content.*`, order 18), the author (a type with authors, order 40), the date (order 50, sortable, not in the trash), the removal date in the trash (`content.*`, order 60), and the "⋮" menu |
| Tabs | the resource list's: All, Published, Drafts, Scheduled, Trash, their counts in one query |
| Type filter | `BlockListFilters::type()`, a registered `TableFilter` on `content.@blocks` (`?filter[type]=<key>`, `data-test="list-filter-type"`, "All types"): the types the user may view, drawn while there are two or more. It narrows the rows, the tabs' counts, the members the list holds (`BlocksResource::listedMembers()`, and with them `ListContext::$types`, the Type column, the create control and "Empty the trash"). `persistsOnClear`: Clear filters keeps it, and it does not make the list count as filtered, so a type with no blocks shows the empty state with its create control. An unknown key, or a type the user may not view, is ignored (every type is listed) |
| Position filter | `BlockListFilters::position()` (`?filter[position]=`, `data-test="list-filter-position"`, "All positions"): each position of the theme in use by its label, "Not placed" (`_none`, `POSITION_NONE`: no placement with a position) and "Not in this theme" (`_other`, `POSITION_OTHER`: a stored position the theme lacks; a theme position key never starts with `_`). A subquery on `block_placements`, no query of its own. `rowsOnly`: the tabs' counts and "Empty the trash" ignore it |
| Language | the resource list's language filter (`filter[locale]`), opening on "All languages" and remembered in the session under `content.@blocks.locale`, as every translatable list (decision 114: until v0.26.0 the Blocks list kept `content.list_locale`) |
| Search | the resource list's (`search_index`, `?q=`) |
| Create | the group's create control (`hata::partials.admin.resources.group-create`, from `ResourceGroup::createActions()`: the types the list holds that the user may create and that have a create page). One type is a plain button with its `createLabel()` (`data-test="create-record"`); several are a `flux:dropdown` "New block" (`BlocksResource::createLabel()`, `create-record-menu`) with an item per type (its icon and `modelLabel()`, `create-record-<key>`); while the list is narrowed to a type the user may create, that type's button comes first with the others in a menu beside it (`flux:button.group`, the chevron labelled "Other kinds", `hata::resources.list.create_other`). No control when none. The empty state carries the same control (`TableView::$emptyActions`) |
| Width | the toggle's choice is kept under `blocks`, shared with the block forms |

**Actions.** The resources' row and bulk actions (Edit, Delete, Publish, Unpublish; in the trash Restore and Delete
for good; "Empty the trash"), each through its resource action (`DeleteRecord`, `SetRecordStatus`, `RestoreRecord`,
`ForceDeleteRecord`, `EmptyRecordTrash`) and **per record by its own type** (`recordResource()`): the row's menu follows
the type's `edit` and `delete`, a row action loads its record through the list's query (the listed types, languages
and tab; anything else is the shared "record gone" toast) and is authorized by the type (a 403 otherwise). A bulk action
runs per picked record through its type; records of types the user may not change are kept and reported in one danger
toast ("N picked blocks were left as they were: your role may not change blocks of their types",
`hata::blocks.list.refused`, `BlocksResource::refusedMessage()`).

**Empty the trash** empties the trash of the listed types the user may view and delete
(`ResourceGroup::emptiedMembers()`, from `trashMembers()` among `listedMembers()`), in the list's language: the Type and
language filters narrow it, the Position filter does not, and it is hidden while searching (the resource list's rule).
Its dialog says so (`emptyTrashScope()`: "It covers everything in the trash of Texts in English. The position filter does
not narrow it.", `hata::blocks.list.empty_scope(_all)`), next to a count of exactly what it deletes. With no type to
empty the list offers no button, and a forged call is a 403.

**Trash.** Opening All blocks prunes the trash of every block type, switched-off ones included
(`PruneRecordTrash::forResource()` over `prunableMembers()`), after the response, at most once an hour (cache key
`resources.prune_trash.blocks`); `hata:resources-prune-trash` prunes them daily with every other resource. A block
deleted for good goes through `ForceDeleteRecord::purge()` with `ContentType::purging()`: its group is removed when it
is left with no record, and the group's placement with it through the foreign key.

**Registered entries.** The list resolves columns, filters, row actions and bulk actions for the target
`content.@blocks` (the chain `content.*`, `content.@blocks`), never `resources.*`: what a site registers for one block
type (`content.<key>`) applies to that type's form, never to this list. The `ListContext` an entry receives has the
target `content.@blocks`, `resource` the group, `type` null (the list holds several types) and `types` the listed
block types (the narrowed one alone while the Type filter holds one); `ListContext::supports($part)` answers whether
one of them has a form part. A registered row or bulk action loads its records through the list's own query: an id
outside it is the "record gone" toast for a row action and dropped from a bulk action (decision 83).

**Cost.** Four queries whatever the number of blocks and block types: the paginator's row count, the page of rows with
their position subquery, the translations of the listed groups (the language chips; the group's `memberColumns()`,
`type`, selected so rows are told apart in memory) and the tabs' counts. The members' permissions are asked once per
action and user in a request (`ResourceGroupAccess`, scoped), the type labels come from the registry. Asserted
(`BlockListPageTest`, `BlockListTest`): 2 blocks of 1 type and 12 blocks of 4 types (each with a translation), for a
user who is not a super admin and may list exactly those types, make the same four queries; `AssertsListQueries` holds
for 1 and 20 blocks. The image and author loads run only when a row has one. The rows read only their light columns
(`BlocksResource::getTableSelect()`: id, group, type, language, author, title, slug, status and dates), never the
body, the fields, the SEO texts or the search index; asserted by `BlockListPageTest`.

### The form of a block

The form is the content form, the resource form ([content](content.md), "Admin form"), without what a page has: no
"View on site" or "Preview", no Address card (a block's slug is made from its title on Save and never shown) and no
Template select. Its header names the kind of block: a badge with the type's icon and label beside the title
(`data-test="block-type-badge"`), and the link back reads "Blocks" (All blocks narrowed to the type), not the
type's name (`formBackLabel()`, `showsFormBadge()`). In the right column, right after "Publication" and before the
language card (the side order is Publication → Placement → Language), the **Placement** card (area `side-top`)
(`Hata\Content\Cards\BlockPlacementCard`, a form card on `content.@blocks` registered by `ContentServiceProvider`,
drawn by `resources/views/partials/admin/content/placement-card.blade.php`, `data-test="placement-card"`; its values
are `extensions.placement.*`); the form of any other type has
none. Its hint says the placement is the same for every language of the block: it belongs to the group, so a
translation's form (a new one too) shows and edits the same row.

| Part | |
|---|---|
| Position | a native select (`extensions.placement.position`): "Not placed" (null), then the positions of the theme in use by their labels (`BlockPositions`, the manifest only), and a stored position the theme lacks as an extra option "<key> — not in this theme", which stays chosen and is saved back unchanged. With no theme, or a theme without positions, the select is replaced by a line that the current look has no positions for blocks (`data-test="placement-no-positions"`), and the stored position, if any, is named and kept untouched |
| Order | a number (`extensions.placement.order`), 0 to 1,000,000, lowest first |
| Where it shows | a radio (`extensions.placement.visibility`): on every page, only on these pages, on every page except these, on the pages of these content types. The lists below follow the radio in the browser, with no request; each keeps its values when the other is chosen, and only the chosen one is saved |
| Pages (only, except) | the list `extensions.placement.targets`, changed in the browser (Alpine, no request; the card is drawn again with the titles on the next render) and validated on Save (`SaveBlockPlacement`). "Add a page" opens the form's record picker (`entry-link-picker`, target `placement`), which searches records of the active routable types in the form's language; "Add the home page" adds `home` once. A row shows the record's title in the form's language (else another language's, marked), its type, "With the pages under it" for a record of a tree type only, and Remove; a group whose records are gone or in the trash is "Page not found". The titles of every page come with the form's links in one query (`ResourceFormPage::linkTitles()`); a page of a type the user may not list shows "A record you may not view" instead of its title, and is kept and saved back unchanged |
| Content types (types) | checkboxes of the active routable types (`extensions.placement.types`), taxonomies included |
| Fallback | a switch (`extensions.placement.fallback`) with a one-line hint |

**Saving.** The placement is saved with the record, inside the record's transaction, after the record is written (so
the group of a new record exists), through `SaveBlockPlacement`, as the card's `save()` (order 10, before a site's cards). Pages whose group is gone or no longer of a registered routable type are dropped first
(one query); a type that is off keeps its pages and its place. A card that was not touched since it was loaded is
not written again (`extensions.placement.loaded`, a signature of its values), so a reorder on the Positions page or a change made
in another translation's form is not undone by saving a block's text. A refusal of the action is shown under the card's inputs
(`extensions.placement.position`, `.order`, `.targets` and `.targets.<row>`, `.types`) and
rolls the record back with it (a `FormCardFailed`, as a registered card's failure is). A new block whose card was left as it is gets no placement row (not placed; changed in 6a: it got an empty row). Only an actor who may edit the block (`<type>.edit`, what the action checks)
changes the placement: for a user who may only view it the card is drawn disabled and the form has no Save; a
creator without `edit` sees it disabled too, and their new block is stored without a placement. The form's
leave-page warning counts the card's changes.

### Positions

`/admin/blocks/positions` (route `admin.pages.block-positions`): `Hata\Content\Pages\BlockPositionsPage`, a Hata page
with a view of its own ([hata-pages](hata-pages.md), "A page with a view of its own"; the view
`hata::admin.blocks.positions`, a row `hata::partials.admin.blocks.position-row`), the second tab of the Blocks
cluster: what is placed where. Its width is its own (natural `5xl`, kept under `pages.block-positions`).

- **Access.** Its `permission()` is a closure (decision 114, [hata-pages](hata-pages.md), "`Hata\Pages\Page`"): the
  page opens while All blocks is available and the user may view, edit or create one of its types (the group's
  members, asked once per request), else 403, checked by `GuardsPage` on the first load and every Livewire call. A
  closure decides alone, with no gate, so without an active block type a super admin is refused too. Only blocks of
  the types the user may list are shown, those of a switched-off type among them greyed.
- **The positions.** One card per position of the theme in use (`BlockPositions`, the manifest only, decision 85), in
  the manifest's order, titled by its label with the key beside it (`data-test="position-<key>"`). Inside, the blocks
  placed there in the public order (`order`, then the placement's id; rows `data-position-block="<group id>"`). A
  position with nothing placed shows a quiet line with how to place a block (`position-empty-<key>`).
- **A row.** The block's title in the first of the site's languages it has a record in, a link to that record's form
  when its type is on (a type that is off has no admin pages); the type's label; the language codes of its records
  (the content list's chips: green published, amber draft or scheduled; not links for a type that is off); where it
  shows ("Everywhere", "Only on N pages", "Everywhere except N pages", "On types: …", `block-where-<group>`); a
  "Fallback" mark when on (`block-fallback-<group>`). Dimmed with a badge: a block with no public record in any
  language ("Draft", `block-draft-<group>`) and a block of a switched-off type ("Type is off", `block-type-off-<group>`).
  A group whose records are all in the trash, and a placement of a type no longer registered (a removed module), are
  inert: not listed, not renumbered, and not counted for the `edit` rule below.
- **Not in this theme.** After the positions (`positions-missing`), the blocks whose stored position the theme lacks,
  one card per stored key (`missing-position-<key>`), with no reordering. A deleted theme's placements land here.
- **Not placed.** Blocks with no position are not listed; a hint links to All blocks filtered to "Not placed"
  (`/admin/blocks/all?filter[position]=_none`, `unplacedUrl()`, `positions-unplaced-hint`).
- **No theme**, or a theme without positions: no position cards; a callout says the built-in look draws no blocks and
  that a theme declares the positions (`positions-no-theme`), with a link to the Themes page for `themes.manage`. "Not
  in this theme" still lists what is stored.
- **Reordering.** Each row has a drag handle (`position-handle-<group>`, labelled "Drag “<title>” to another place",
  `hata::blocks.positions.drag`) and up and down buttons (`move-up-<group>`, `move-down-<group>`, the first's up and
  the last's down disabled). A drag is the shared one ([admin-extensions](admin-extensions.md), "Drag to reorder"),
  levels off: only the handle starts it, a copy of the row's title follows the pointer and a dashed place shows where it
  lands; Escape cancels. The drop calls `moveTo(position, group, index)` (the list is `sortableRows` with `byId`: the
  row's group id and its index after the drop), the buttons `moveUp(position, group)` / `moveDown(position, group)`;
  the three are the page's own Livewire methods. Until a drop is answered the list starts no new drag. Handle and
  buttons are drawn only when the position holds two blocks or more (a card of one block loads no drag, and is drawn
  anew, draggable, once a second is placed) and the user may edit the type of every live block in the position, those of a type the user may not list included (a user who may edit a type may
  list it, so then every block taking part is on the page and the ends agree with the action's); otherwise the card
  says why (`position-readonly-<key>`). A refusal of the action is a danger toast.
- **All blocks' empty state.** While no block exists the list says "No blocks yet" and what a block is
  (`BlocksResource::emptyStateHeading()`/`emptyStateDescription()`, keys `hata::blocks.list.empty_state.*`), with the
  create control under it; an empty Trash tab and a search that finds nothing keep Hata's own texts.
- **Undo.** A move is saved at once, so after one that changed a place (drag, buttons or keyboard) a bar at the
  bottom says "Block moved." with an Undo button (`positions-undo`, `positions-undo-button`, the Alpine data
  `positionsUndo`; it hides itself after twenty seconds, held while the pointer or the focus is on it, or by its close
  button). Ctrl or Cmd+Z on the page undoes too, unless the focus is in a text field. Undo (`undoMove()`) puts the
  block back at its place before the move through `ReorderBlockPlacements::undo()`, with the same rules and rights,
  only while the position holds the same blocks in the order the move left them; otherwise it is refused with a danger
  toast (`hata::blocks.positions.undo_stale`; an actor who lost the right is told `reorder_denied`, a position the
  theme no longer declares `not_in_theme`) and nothing changes. The focus then goes back to the moved block's handle
  (its list's `sortRefocus()`). Only the last move is kept (`$lastMove`, `#[Locked]`: the browser cannot write it); a
  step that changed nothing offers no undo.
- **Cost.** Two queries whatever the number of blocks: the placed placements joined with their groups' types, then
  the live records of the placed groups of registered block types (asserted: 2 blocks and 10 make as many queries). A
  move is the action's queries (below) and the page drawn again; the drag's script is a lazy chunk loaded only by a
  page with a reorderable list.

#### Reordering: `ReorderBlockPlacements`

`Hata\Actions\Blocks\ReorderBlockPlacements::handle(HataUser $actor, string $position, int $groupId, string
$direction)` (`up` or `down`) moves the group's block one place in the position, and `moveTo(HataUser $actor, string
$position, int $groupId, int $index)` puts it at the place `$index` (counted from 0, the others shifting by one; at an
index outside the position it stays). Both renumber the whole position to `STEP`, `2 × STEP`, … (`STEP` = 10, so a
block can still be put between two others by its form's number) in the public order, so equal orders stop being
ambiguous; at the first or last place the block stays and the position is still renumbered. Only the blocks the page
lists take part (groups of a registered block type with a record out of the trash); the others are inert and keep
their `order`, so moving a block past a trashed one changes what the page shows. Only changed rows are written. It
runs in a transaction that locks the position's placements (and loads only those), and refuses with
`ProtectedActionException`: a position the theme in use lacks (`hata::blocks.positions.not_in_theme`), a group not
placed in the position or inert (`not_in_position`), and an actor without `<type>.edit` for the type of every block
taking part (`reorder_denied`, decision 25: `Gate::forUser()`). Both return `{from, to, order}`: the block's index
before and after and the groups taking part in their new order. `undo(HataUser $actor, string $position, int $groupId,
int $index, array $order)` is `moveTo()` that also checks, after the rights, that the position still holds `$order`
(else `undo_stale`).

## Permissions

- **Per block type**, as for any content type: `<key>.view|create|edit|delete`, registered with `PermissionRegistry`
  when the type registers (group `<key>`; labels from the type's `translationPrefix()`: `hata::permissions.*` for the
  four shipped types, the site's `hata_permissions.*` for its own). `EntryPolicy` decides the list and the form as for
  pages (`view`, `edit` or `create` opens the list).
- **Roles.** The system role `editor` gets the four shipped types' `view|create|edit|delete`, as for pages and posts
  (`config/internal/permissions.php` → `roles`); `admin` gets them through `*`; a super admin passes every check
  (`Gate::before`). The seeder only adds permissions (decision 14): on a site installed before v0.7.0 the roles gain
  them when `php artisan hata:permissions-sync` and then the seeder (`php artisan db:seed --force`, or Admin → Maintenance)
  run, or when an administrator grants them in Roles; until then only a super admin sees the Blocks entry.
- **Placement.** Changing a block's placement needs the type's `edit` (`SaveBlockPlacement`); a user who may only
  view the block sees the Placement card disabled, and a creator without `edit` stores a new block unplaced.
- **The Blocks cluster** (both tabs) opens for a user who may list at least one active block type (All blocks through
  the group's `can()`, Positions through its `permission()` closure); the group has no permission of its own, and its
  row and bulk actions need the record's own type's `edit` or `delete`; reordering a position needs
  `edit` on the type of every block taking part (`ReorderBlockPlacements`).
- **Public pages** check nothing: a published block is public content; drafts and scheduled blocks never print, for
  anyone.

## Making a block type

`php artisan hata:content-type Notices --block` writes `app/Hata/ContentTypes/NoticesType.php` extending `BlockType` (key,
icon, an empty `fields()` and `without()` returning `['seo', 'image']`), adds it to `config/hata.php` →
`content.types` and adds its lines to `lang/<locale>/hata_content.php` and `hata_permissions.php`, like any type
([content](content.md), "Adding a type"). `--key=` and `--icon=` apply; `--base=` and `--tree` are refused with
`--block` (a block type has neither), changing nothing.

A block type is a content type: its `fields()` take any field kind ([content](content.md), "Fields"), `Repeater`,
`MenuItems` and `Link` included, and `shared()` on a field that should be one value for every language (never on a
repeater or menu items). Its public view is found by the chain `theme::blocks.<key>.<position>` →
`theme::blocks.<key>` → `hata::blocks.<key>`, so a type of the site's own is drawn by:

- the theme's `blocks/<key>.blade.php` or `blocks/<key>/<position>.blade.php` (in the theme folder, per theme), or
- `resources/views/vendor/hata/blocks/<key>.blade.php` in the site (the `hata` view namespace's override folder, for
  every theme); a module adds its views to that namespace (`View::addNamespace('hata', <its views folder>)`, whose
  `blocks/<key>.blade.php` is found after Hata's own and the site's).

The view receives the variables contract above (`block`, `fields`, `body`, `position`, `menuDepth`). A block of a type with no view
in either place prints nothing and is logged once a day (the guard, above). A module registers its type with
`ContentTypes::register()` from its provider; the full walk-through: [package](package.md), "Making a block type".

## Known limits

- **No preview.** A draft or scheduled block never prints, for editors either.
- **Hata's built-in public pages print no position:** blocks show only through a theme that declares positions.
- **A placement is the same in every language** (it belongs to the group); a block that must sit elsewhere in one
  language is unlinked into a group of its own.
- **Position keys are shared by name across themes**: a block placed in `footer` shows in every theme that declares
  `footer`, and is inert in one that does not.
- **No cache.** A page that prints a position costs one query (more for links, files and ancestors, see "Cost per
  request"), error pages drawn by the theme included; the design's optional cache keyed by language and a version was
  not built. On the target hosting the cache store is often `database`, so reading a cache would itself be a query, and
  keeping it fresh would span every record save, status change, trash, restore, crop, replace and scheduled
  publication. Revisit only with a measurement from a real site on another cache store, starting with the 404 path.
- **Menus** go three levels deep by default (any depth through `hata.content.menu_depth` or a subclass's `maxDepth()`; the public partial and `MenuResolver`
  walk any depth; a theme may draw fewer in a position, `menuDepth`, which the editor then holds to: [Themes](themes.md),
  "A position's menu depth"), 200 items by default; no mega menus or icons. A menu item whose target has no public
  translation in the visitor's language is left out, with its children, for everyone.
- **The slider's default view is a plain list** with no script; a theme brings the sliding.
- **A form opened before a reorder puts the old order back.** Every save of a block's form writes its whole placement
  from the form's state, Order included, so reordering on the Positions page and then saving a form opened earlier
  restores the order that form showed (the placement is saved with the record, not merged field by field).
- **Reordering** on the Positions page is within a position (a drag or up and down), never into another one: placing
  a block is done in its form, not on the Positions page.
- **Rules** target records of registered routable types, up to 500 targets; a target whose group is gone or no longer
  routable is dropped on the next save.
- Not in this release (design, "Non-goals"): a page builder, blocks inside a body, per-block CSS or custom HTML,
  per-user or per-device visibility.

## Tests

`tests/Feature/Blocks/BlockTypeTest.php` (with the fixture `Tests\Fixtures\Content\BannersBlockType`): registration
and permissions, the parts (`seo` never, `image` opt-in), `blocks()` and `routable()` with the switch, a block record's
address is a 404 for a guest and a super admin, the sitemap, the content dashboard widget and the Content menu group
leave it out. `tests/Feature/Console/MakeContentTypeTest.php`: `--block` writes and registers a block type, and
refuses `--base` and `--tree`; a block record's path does not block a new base.
`tests/Feature/Blocks/BlockPlacementTest.php`: storing and updating a placement, the permission, a non-block group
refused, invalid positions, visibilities, orders and targets rejected, targets limited to active routable types and
their groups, the placement removed when the block is deleted for good, and kept with the original group when a
translation is unlinked.
`tests/Feature/Blocks/HataBlockTypesTest.php`: the four shipped block types register with the kit's content types
from the default list without a clash (keys, permission groups and labels, the editor's defaults), their parts, and
for each its admin form saves its fields and a translation starts from a copy of them, with the contacts' shared
fields common to the group; an e-mail that is not one and a map address that is not `http(s)://` are refused.
`tests/Feature/Blocks/RepeaterFieldTest.php`: the repeater field (see [content](content.md), "Tests").
`tests/Feature/Blocks/MenuItemsFieldTest.php`: the menu items and link fields (see [content](content.md), "Tests").
`tests/Feature/Blocks/DrawBlocksTest.php` (with the fixture theme `tests/fixtures/themes/blocks`, whose layout prints
`header`, `footer` and the undeclared `nowhere`, and whose entry view prints `sidebar`): order, drafts, scheduled and
trashed blocks, a switched-off type, an undeclared position, a theme without the position, the language and the
fallback; every rule (`only` with and without `children`, `except`, `types` on records, lists and term pages, `home`
on the introduction, a theme's home and a home record (and the home record's group there), error pages, a preview, no context); menus (every link kind, the language, a target
without a public translation left out for a super admin with its children, a list of a type that is off or has none,
a URL that is not allowed, escaping, nesting, `current`); the default views; the guard (a theme view that throws, a
type with no view, Hata's view throwing too after the theme's, the page around it intact); the variables contract (`in()`, `fields()`, `blocks()`, `blocks_in()`); and the cost bounds.
`tests/Feature/Blocks/BlockViewTest.php` guards `BlockView` against a Laravel upgrade: every name in its `STATE` is a
property of `Illuminate\View\Factory`, and every property `Factory::flushState()` empties (found by putting a sentinel
into each array and integer property) is in `STATE`.
`tests/Feature/Admin/Blocks/BlocksMenuTest.php`: the one Blocks entry, the cluster's (no submenu, order, permissions
asked once, the switch), where it leads (the cluster's redirect to the first tab the user may open), and the current
item on both tabs and on block forms only.
`tests/Feature/Admin/Blocks/BlockListPageTest.php`: All blocks (several types with the Type and Position columns, only
active types the user may list, 403 without one, the type filter in the address and an unusable type ignored, the
position filter, language, search and the tabs' counts, clearing the filters, a row action refused by the record's
type and a record of another type the "record gone" toast, a mixed bulk selection acting where allowed and reporting the rest, emptying the
trash per type and language and its dialog's scope, restore and delete for good refused by the record's type, a type
set from the browser that the user may not list ignored, Create, the redirect of a block type's list address with its
view kept and the form's back link and
after-trash redirect, registered entries of `content.@blocks` only with the context's types, the reserved key
`blocks`, "Empty the trash" with no type it reaches refused, and the query bound of four).
`tests/Feature/Actions/Content/EntryTrashTest.php`: trash, restore, delete for good and the prune of block records
through the resource actions (`ForceDeleteRecord` purging the emptied group and its placement, a record restored
during the purge kept alive).
`tests/Feature/Admin/Blocks/PositionsPageTest.php`: the Positions page (the
theme's positions in order with their blocks in the public order and their languages, the first language's link, where
it shows and the fallback, drafts and switched-off types dimmed, "Not in this theme" and unplaced blocks left out, no
theme), reordering (renumbering, the ends, a trashed block and a placement of an unregistered type left inert, an id from
another position and a position the theme lacks refused, `edit`
needed on every block of the position, `moveTo` to an index and out of bounds), the handle drawn only where the
buttons are, access through the `permission()` closure (a super admin refused without an active block type, a fresh
call refused when the right is lost), the cluster's tab bar and the query bound of two. `tests/Feature/Admin/Blocks/BlockFormTest.php`: the Placement card on block forms only, the
theme's positions, saving with a new record and with an edited one, an invalid placement rolling the record back,
content types as targets, the tree-only "with the pages under it", the titles in one query, a missing page dropped, a
position the theme lacks kept, no positions without a theme, a translation editing the same row, a read-only user and
a creator without `edit`, and no View link, address or Template select. `tests/Feature/Admin/Blocks/BlockListTest.php`:
the Position column on All blocks (label, missing key, not placed), no Position or Type column on a routable type, no
View action or address, and the list's query bound (`AssertsListQueries`).
`tests/Feature/Console/MakeThemeTest.php`: the starter theme declares `header` and `footer` with their labels, prints
empty wrappers while nothing is placed, and draws a menu placed in its header and a text in its footer.
