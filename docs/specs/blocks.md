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
