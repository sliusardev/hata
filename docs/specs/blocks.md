# Blocks

A block is a piece of content drawn inside the public pages rather than at an address of its own: a footer, a notice,
contacts, a slider, a menu. Editors write blocks as records of **block types**, and (in later parts of v0.7.0) place
them in the positions a theme declares. Design: `docs/superpowers/specs/2026-12-01-blocks-and-menus-design.md`.

## Block types

`Hata\Support\Content\BlockType` extends `ContentType` ([content](content.md)). A block type is a content type that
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
  the type's fields in `fields` (shared ones in `entry_groups.shared`), the same trash. `slug` and `path` are internal
  (unique per type and language, as for any type); no address is built from them.
- **The same fields**, plus the list field for blocks made of repeated parts: a `Repeater`
  ([content](content.md), "Fields") holds rows of sub-fields (the slider's slides: an image, a title, a text, a link).
  Its rows belong to each translation, never shared; a new translation starts from a copy of them.
  A `MenuItems` field holds a menu's tree (up to three levels, 200 items by default), each item an optional label and a
  link; a `Link` field holds one link (a slide's). A link (`Hata\Blocks\MenuLink`) leads to a record by its group of
  translations, the home page, a type's list or an allowed URL (`http(s)://`, `mailto:`, `tel:`, a site path; never
  `javascript:`). Both are described in [content](content.md), "Fields"; the menu items, like a repeater's rows, belong
  to each translation.

`ContentTypes::blocks()` returns the active block types and `ContentTypes::routable()` the active types with public
addresses, each a list in registration order.

## What ignores block types

A block type is never part of the public site or of the site's content counts:

- `ContentRouter` looks a path up only among `ContentTypes::routable()`, so a block record never answers an address
  (`/<its path>` is a 404, a preview included), and its type has no list at a base.
- The sitemap lists records, lists and terms of routable types only.
- `make:content-type` does not refuse a new base because a block record has that path (only records of routable
  types at the root are addresses a base would hide).
- A term page lists records of routable types only (`EntryPage`).
- An editor's preview of a page in a switched-off language is granted by the `edit` permission of a routable type
  only (`SetContentLocale`).
- The content dashboard widget (`ContentWidget`) counts routable types only. The recent changes widget keeps block
  records: editing a footer is a change.
- The Content group of the admin menu has no item for a block type (`ContentServiceProvider::menuItems()`). Until the
  Blocks menu entry arrives (a later part of v0.7.0), a block type has no menu entry at all; its admin pages are the
  content pages (`admin.content.index` with its key).

## Placements

Where a block is drawn is its **placement**, one row of `block_placements` per block group (`entry_groups`), so every
language of a block shows in the same place. The model is `Hata\Models\BlockPlacement`, reached from a group with
`EntryGroup::placement()` (groups of other types have none).

| Column | |
|---|---|
| `entry_group_id` | unique, foreign key to `entry_groups` (cascade on delete) |
| `position` | `string(64)`, nullable: a position key of the theme; null is "not placed". The key rule is the theme key rule, `BlockPlacement::POSITION_PATTERN` (`ThemeRepository::KEY_PATTERN`: lowercase letters and digits joined by single hyphens), at most `POSITION_MAX` (64) characters. The keys a theme offers are its manifest's `positions` (`ThemeManifest::$positions`, labels for display from `positionLabels()`; see [Themes](themes.md), "Positions"). A key the theme in use lacks is kept |
| `order` | int, default 0: the order within the position |
| `visibility` | `string(8)`, default `all`: one of `BlockPlacement::VISIBILITIES`, `all`, `only`, `except`, `types` |
| `targets` | JSON, nullable (cast to an array): null for `all`; for `only` and `except` a list of `'home'` (`BlockPlacement::HOME`, the home page) and `{"group": <entry group id>, "children": <bool>}` (a record's group, with the records under it when `children`); for `types` a list of content type keys |
| `fallback` | bool, default false: show the default language's record where the block has no public record in the visitor's language |

The index `(position, order)` serves a page reading a position's blocks.

### Saving: `SaveBlockPlacement`

`Hata\Actions\Blocks\SaveBlockPlacement::handle(AdminUser $actor, EntryGroup $group, array $data): BlockPlacement`
creates the group's placement or replaces all of its values (`position`, `order`, `visibility`, `targets`, `fallback`;
a value left out takes its default). Its rules:

- The actor needs the type's `<type>.edit` (`Gate::forUser($actor)->authorize()`, decision 25).
- A group whose type is not a registered block type is refused with `ProtectedActionException`
  (`hata::blocks.placement.not_a_block`).
- Invalid data is a `ValidationException` keyed by field: `position` null, empty or matching the key rule;
  `order` an integer from 0 to 1,000,000; `visibility` one of the four; `targets` required (a non-empty list, at most
  `MAX_TARGETS`, 500) for `only`, `except` and `types`, ignored for `all`. For `only`/`except` each target is `'home'`
  or an array with only `group` (an integer, `targets.N.group`) and `children` (a boolean, `targets.N.children`); the
  groups must exist and be of an active routable type (`ContentTypes::routable()`), checked in one query. For `types`
  each key must be an active routable type's (`targets.N`): a block type or a switched-off type is not a target.
- Targets are stored normalized (`children` always present) and without repeats.
- The write happens in a transaction that locks the group's row, so two first saves cannot both insert.

### Purge and unlinking

- A block group ends with its last record (`EntryGroup::deleteEmptied()`, called by `DeleteEntry::purge()` and
  `LinkTranslations`); its placement is deleted with it, explicitly, besides the foreign key's cascade.
- Unlinking a translation (`UnlinkTranslation`) gives the unlinked record a new group without a placement (not
  placed); the placement stays with the original group and its other translations.

## Block types shipped with Hata

Hata ships four block types in `src/Support/Content/Types/Blocks`, listed in the default `config/hata.php` →
`content.types` after the four content types. Their keys (`text`, `contacts`, `slider`, `menu`) are not the key of
any kit content type. Their names and permission labels are Hata's (`translationPrefix()` is `hata::`:
`hata::content.types.<key>.*`, `hata::permissions.groups.<key>` and `items.<key>.*`); their field labels and hints are
`hata::blocks.fields.*`. Each has a status (`publication` stays) and none has an image, an excerpt, an author or SEO
(`without()` adds `excerpt` and `author` to the base list; Contacts, Slider and Menu add `body` too), so the form of
each shows the title, the internal slug, the language card, the status card and what the table says:

| Type | Class | Icon | Form shows | Fields |
|---|---|---|---|---|
| Text (`text`) | `TextBlock` | `bars-3-bottom-left` | the body (the rich text editor) | none of its own |
| Contacts (`contacts`) | `ContactsBlock` | `phone` | the fields, in two cards | `phones` (`Textarea`, **shared**, one number per line, said by its hint), `email` (`Text->email()`, **shared**), `address` (`Textarea`), `hours` (`Textarea`), `map_url` (`Text->url()`, **shared**: `http(s)://` only, through the links' allowlist, since a view prints it in an `href`) |
| Slider (`slider`) | `SliderBlock` | `photo` | the slides | `slides` (`Repeater`, at most `SliderBlock::MAX_SLIDES`, 20 rows of `image` `MediaFile->accept('image')`, `title` `Text`, `text` `Textarea`, `link` `Link`; no sub-field required) |
| Menu (`menu`) | `MenuBlock` | `bars-3` | the menu items | `items` (`MenuItems`, the default 200 items, three levels) |

The shared fields (`phones`, `email`, `map_url`) are kept once per group of translations (`entry_groups.shared`); the
address and the hours, the slides and the menu items belong to each translation, and a new translation starts from a
copy of them (`Entry::copyFor()`).

The system role `editor` gets `<key>.view|create|edit|delete` of the four, as for pages and posts
(`config/internal/permissions.php` → `roles`); `admin` gets them through `*`.

A site that published `config/hata.php` before v0.7.0 keeps its own `content.types` list, which replaces the default
as a whole, so it does not get the four until it adds them; nothing depends on them being registered (the suite runs
with the pages type alone).

## Adding a block type

`php artisan make:content-type Notices --block` writes `app/ContentTypes/NoticesType.php` extending `BlockType` (key,
icon, an empty `fields()` and `without()` returning `['seo', 'image']`), adds it to `config/hata.php` →
`content.types` and adds its lines to `lang/<locale>/content.php` and `permissions.php`, like any type
([content](content.md), "Adding a type"). `--key=` and `--icon=` apply; `--base=` and `--tree` are refused with
`--block` (a block type has neither), changing nothing.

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
