# Themes

A theme gives the public site its own look without editing or overriding a Hata file. It is a folder in the site's
themes folder; Hata reads it, and writes into that folder only through `hata:theme`. Design:
`docs/superpowers/specs/2026-11-26-themes-design.md`.

To turn a finished HTML template into a theme, follow the step-by-step [theme guide](../theme-guide.md); this spec is
the reference behind it.

## The folder

The themes folder is `config('hata.themes.path')`, by default `base_path('themes')` (the suite points it at
`tests/fixtures/themes`). Every theme is a folder of its own; only `theme.php` is required:

```
themes/nyam/
  theme.php                       the manifest: what makes a folder a theme (required)
  functions.php                   optional: plain functions, required once when the theme is put in use
  src/                            optional: the theme's classes, namespace Themes\Nyam\ (Theme.php: the class)
  layouts/main.blade.php          the theme's own layouts (any names; views extend theme::layouts.main)
  home.blade.php, entry.blade.php, list.blade.php, term.blade.php
  types/<type key>/entry.blade.php, types/<type key>/list.blade.php
  terms/<taxonomy key>.blade.php
  templates/<template key>.blade.php   per-record templates declared in the manifest (not the home's)
  home/<key>.blade.php            templates of the published home, listed from the files (no manifest entry)
  home/unpublished/default.blade.php, home/unpublished/<key>.blade.php   the home not published in a language
  errors/<status>.blade.php       public error pages (404, 500, 503, ...)
  auth.blade.php                  the frame of the sign-in pages (optional)
  builder/<type>.blade.php, builder/<field>/<type>.blade.php   a Builder field's blocks (@hataBuilder)
  partials/                       anything the theme includes
  lang/<locale>/<group>.php       the theme's strings: __('theme::<group>.<key>') (Laravel's namespaced layout)
  assets/                         public files: CSS, JS, images, fonts, the screenshot
```

Only `theme.php` is required: a theme of one `layouts/` file and one `entry` view is a theme, and every kind of page
it does not draw keeps Hata's built-in view. The theme's strings follow Laravel's layout for a namespace,
`lang/<locale>/<group>.php` (`lang/en/trans.php`, `lang/pt-br/trans.php`, the folder named exactly by the content
language's code), never `lang/<locale>.php`. A theme refers only to its own files (`theme::`, `theme_asset()`) and to
Hata's (`hata::`), never to another theme's (see "Theme independence").

## Keys

The key is the folder name and must match `ThemeRepository::KEY_PATTERN`, `/^[a-z0-9]+(-[a-z0-9]+)*$/D` (lowercase
letters and digits, joined by single hyphens; the `D` modifier refuses a trailing newline). **A theme with code** (a
`class` or a `src/` folder) **needs a key that starts with a letter**, since a PHP namespace (`Themes\<StudlyKey>`)
cannot start with a digit: such a theme with a digit-led key is broken when put in use (see "The guard"), and
`hata:theme` refuses the key. A theme of templates only may have a key like `2024`. A numeric template key
such as `2024` is accepted although PHP keeps it as an int array key; code reading `templates` or `templatesFor()`
compares keys as strings (`(string) $key`). A folder of any other name (`Nyam`, `my_theme`)
is not a theme: it is not listed and `find()` returns null for it. A value that is not a key (`..`, `a/b`) is never
joined into a path: `ThemeRepository::isKey()` is checked first, and `path($key)` is called only with a key.

## The manifest

`theme.php` returns an array (PHP, so settings use the content field classes). It must declare no functions or
classes, since it may be read more than once in one process (put them in `functions.php` or `src/`):

| Entry | Shape | When missing |
|---|---|---|
| `name` | non-empty string | the key |
| `description`, `version`, `author` | string | null |
| `screenshot` | string, a file in `assets/` | null |
| `class` | string, a class extending `Hata\Themes\Theme` | null (only stored here; not checked, since the theme's autoloader is registered only for the theme in use) |
| `templates` | `key => ['label' => string, 'types' => list<string>?]`; keys match `KEY_PATTERN`; no `types` = every type | none |
| `settings` | a list of `Hata\Forms\Components\Field` with unique names, or a map of tabs (below) | none |
| `positions` | `key => label`, or `key => ['label' => …, 'menuDepth' => n]`: the places where blocks may go (below) | none (`[]`) |

**Settings in tabs.** `settings` may instead be a map `tabKey => ['label' => string, 'icon' => ?string, 'fields' =>
list<Field>]`, drawn as tabs on the settings page:

```php
'settings' => [
    'contacts' => ['label' => 'theme::settings.tabs.contacts', 'icon' => 'phone', 'fields' => [TextInput::make('phone')]],
    'look' => ['label' => 'theme::settings.tabs.look', 'icon' => 'swatch', 'fields' => [ColorPicker::make('accent')]],
],
```

Tab keys match `KEY_PATTERN` (a numeric key such as `2024` is read as the string); `label` is a non-empty string (a
literal or a `theme::` key, read as data like the theme's other admin labels); `icon` is optional, a Flux icon name
(lowercase letters, digits and hyphens; one Flux does not have is drawn without an icon); `fields` is a list of at
least one field. Field names are unique across all tabs, since every field shares the theme's one settings row and
`theme('name')`. A plain list stays valid (one form, no tab bar). A list is told from a map by its entries: a list
whose entries are all non-arrays is a list of fields, anything else is read as tabs. Any mistake makes the theme
broken with a one-line reason naming the entry (`settings: the tab "look" needs a "label" string.`).

**Positions.** `positions` names the places of the theme's layout where blocks may be drawn (see
[Blocks](blocks.md)), in the order the admin lists them:

```php
'positions' => ['header' => 'theme::positions.header', 'sidebar' => 'Sidebar', 'footer' => 'Footer'],
```

A key follows the placement rule, `BlockPlacement::POSITION_PATTERN` (lowercase letters and digits in words joined
by a hyphen or an underscore: `home-text`, `home_text`) and at most
`BlockPlacement::POSITION_MAX` (64) characters, so a position a theme declares can always be stored as a placement; a
numeric key such as `2024` is read as the string. A label is a non-empty string, a literal or a `theme::` key, stored as
written. The number of positions is not capped (templates are not either). `positions` must be a map: a list
(`['header', 'footer']`) is refused, and so is a map PHP cannot tell from one (keys `0`, `1`, … in order). Mistakes
make the theme broken with a one-line reason: `"positions" must be a map of key => label.`, `positions: "Main
Header" is not a key (lowercase letters, digits, hyphens and underscores).`, `positions: "<key>" is longer than 64 characters.`,
`positions: "header" needs a label string.`. Positions are read with the manifest, so they cost no file read or query
of their own.

**A position's menu depth.** A position may be an array, `'header' => ['label' => 'Header', 'menuDepth' => 2]`: the
theme draws a menu block placed there only that many levels deep (its `blocks/menu` view, say, prints two). The menu
editor of a block in that position then holds to the lower of the field's `maxDepth()` and the position's depth: add,
"Add a sub-item", indent and drop go no deeper, a note above the items says why ("This theme shows 2 levels of a menu
in Header: deeper items are not shown"), and the server holds to the same in every action and on save
(`HasMenuItemsTree::menuDepth()`, `ResourceFormPage::menuDepthLimit()`). Items already deeper are never deleted: they
are drawn with a "Too deep for this position" badge and the save is refused under the items
(`hata::content.form.menu.too_deep_for_position`) until they are moved up or another position is chosen, so nothing an
editor wrote vanishes from the site unnoticed. The save checks again inside its transaction against the position stored
once the cards are saved, so a form left open while someone else moved the block is refused too
(`ResourceFormPage::saveCardsHoldingMenuDepth()`); and a position change is refused while another language's menu of
the group is deeper, naming it ("The English menu has 3 levels, and Footer shows 1: …",
`hata::content.form.menu.too_deep_translation`; one query on the group's records). The editor follows the Placement
card's position select (a change draws the form again). Every block view gets the depth as `$menuDepth`, and Hata's
own `blocks/menu` view draws no deeper. No position, a position without `menuDepth` or one the theme lacks: the field's depth alone. A move
on the Positions page is not checked (it changes no items); the form flags the block when it is opened. The array takes
`label` (required) and `menuDepth` (a whole number of 1 or more); anything else makes the theme broken:
`positions: the "menuDepth" of "header" must be a whole number of 1 or more.`, `positions: "header" has an unknown entry
"depth" (it takes "label" and "menuDepth").`. `ThemeManifest::$positionMenuDepths` holds the depths declared and
`menuDepthOf($key)` reads one; `BlockPositions::menuDepth($key)` reads the theme in use's.

`Hata\Themes\ThemeManifest` (readonly) holds what was read: the entries above plus `key`, `path` and `broken`;
`templatesFor($typeKey)` gives the templates offered for one content type (`key => label`), `setting($name)` one
setting's field. `settings` is always the flat list of every field in declared order (across the tabs), so every
reader (`theme()`, `ThemeSettings`, media usages) ignores tabs; `settingTabs` holds the tabs in order, `key =>
['label', 'icon', 'fields' => list of names]`, empty for a list; `settingsOf($tab)` gives one tab's fields (every
field for a list, none for an unknown tab). `positions` holds the positions as written, `key => label`;
`positionLabels(ThemeTexts $texts = new ThemeTexts)` gives them for display, each label read through `ThemeTexts` as
the theme's name and its settings tabs are (a `theme::group.key` from the theme's own `lang/` in the interface
language, else as written); pass the page's `ThemeTexts` to share the files it has read.

## Reading themes

`Hata\Themes\ThemeRepository` (a singleton):

- `find($key)`: the theme of that key, or null when the key is not a key or its folder has no `theme.php`. Memoized
  per folder for the process.
- `all()`: scans the themes folder (none when it does not exist), skips entries that are not keys, and returns every
  theme, broken ones included, sorted by name (case-insensitive, then key). It scans the folder, so it is for the
  admin's themes page only, never a public request.

Reading a manifest loads only `theme.php`, never a theme's `functions.php`, `src/` or class, so listing themes never
runs one theme's code next to another's.

## Broken themes

Each manifest is loaded inside its own guard. A manifest that throws anything (`Throwable`), returns something other
than an array, or has an entry of the wrong shape makes that theme broken and never affects another: `find()` and
`all()` return it with `broken` set to a one-line reason (the exception's message, or the entry at fault, e.g.
`settings: the name "phone" is used twice.`, `templates: "Bad Key" is not a key …`, a field method that does not
apply to a theme setting, `settings: the field "phone" uses unique(): only a resource's field may (it checks the
resource's table). Remove unique().`), its name (or key), and no
templates, settings or positions. A broken theme is listed with its reason and cannot be activated; nothing is thrown. What
PHP cannot catch (a compile-time fatal in `theme.php`) is outside the guard.

## The theme in use

The site setting `theme` (stored-only, defined with `SiteSettings::define(Themes::SETTING)`, no config path) holds
the active theme's key. `Hata\Themes\Themes` (scoped: one instance per request) decides from it, lazily and once per
request, on the first call that needs it; nothing is bound at boot:

- `activeKey()`: the stored `theme` when it is a key (`ThemeRepository::isKey()`), else null. It reads the rows
  `SiteSettings::stored()` already holds: no query.
- `current()`: the theme's manifest (`ThemeRepository::find()`, no folder scan): the theme the signed-in user
  previews (`ThemePreview::key()`, a listed and unbroken theme other than the stored one; see Preview), else the
  stored one; null for the built-in views, also when the key is not a key, the folder or its `theme.php` is missing,
  the manifest is broken, or putting it in use failed in this request. A previewed theme that fails to be put in use
  leaves the request on the built-in views, not the stored theme (part of its code may already be loaded).
- `previewing()`: the previewed theme's manifest when this request is drawn by it (put in use), else null.
- `previewed()`: the previewed theme's manifest whether or not it could be put in use (null without a preview);
  `failedNow($key)`: why putting a theme in use failed in this request only (never a recorded failure).
- `inUse()`: `current()` put in use (an `Hata\Themes\ActiveTheme`), or null. It runs no query.
- `use($manifest)`: puts a theme in use behind the guard (below); false when it fails. Activate and Preview call it on
  the candidate before storing anything.
- `using()`: the theme the `theme` namespaces point at now (the last one `use()` succeeded with).
- `brokenReason()`: why the stored theme is not in use; null when it is or none is stored. While another theme is
  previewed the stored one is never tried in the request, so its reason is decided on its own without putting it in
  use: its folder gone, its manifest broken, or `failure($key)`.

Putting a theme in use does, in this order: `View::replaceNamespace('theme', <path>)` (replacing a previous theme's,
and flushing the view finder's remembered paths when it does), `Lang::addNamespace('theme', <path>/lang)`, one
autoloader (registered once per process per namespace) mapping only `Themes\<StudlyKey>\` to `<path>/src/` (a class
name that is not a plain identifier path is ignored, so nothing outside `src/` is required), `require_once` of
`functions.php` when present, then `new ($manifest->class)($manifest)` and `boot()` when `class` is set. A theme
already put in use in the request only gets its namespaces back (it boots once). At most one theme's code is in use
per request, and Composer never loads a theme's classes.

The theme's translations follow Laravel's namespaced layout: `__('theme::words.hello')` reads
`<theme>/lang/<locale>/words.php`.

`Hata\Themes\Theme` is the base of a theme's `class`: built with the manifest, one hook `boot(): void`, called once
per request when the theme is put in use. Its public methods are the theme's own data for its views, called as
`$theme->method()` through the `ActiveTheme` (`__call`; a method the class does not have, or one that is not public,
throws `BadMethodCallException`), so most themes leave `boot()` alone; it is for a theme that must register something
with the framework.

### The guard

Everything `use()` does runs inside one `try { … } catch (Throwable)`. A broken manifest, a missing folder, a
`class` that does not exist or does not extend `Hata\Themes\Theme`, code (a `class` or `src/`) in a theme whose key
starts with a digit (a PHP namespace cannot; a theme of templates only may have such a key), or anything
`functions.php`, the class or `boot()` throws makes the theme unused for the request: the view namespace is put back
as it was, the translation namespace is put back to the previous theme's or, when there was none, pointed at a folder
that does not exist (`Themes::INERT_LANG_PATH`), so `__('theme::…')` never reads the failed theme's files; the
built-in views are used and `brokenReason()` holds the one-line reason. The warning
(`Theme "<key>" is not in use: <reason>`) is written once a day per theme and reason: one cache record,
`hata.theme_failure.<key>`, is both the readable reason (`failure()`) and the marker. A failing request reads it and,
only when it does not hold the current reason, writes it for a day and logs the line; while the theme stays broken
each request costs one cache read and no write (on the database store one select, not an upsert), and a healthy
request neither reads nor writes it. So a broken active theme does not grow the log by one line per request. With
`CACHE_STORE=array` nothing outlives the request, so the line is written once per request. A value that is not a key logs nothing and is
never joined into a path.

The guard cannot take back what already ran: whatever `functions.php` or a partly run `boot()` registered (view
composers, event listeners, functions) stays registered after a failure and runs outside the guard. A theme registers
its composers and listeners as the last step of `boot()`, after anything that may throw. What PHP cannot catch (a
function declared twice, a compile-time fatal) is outside the guard too: keep a theme's functions in its namespace
(`namespace Themes\Nyam;` in `functions.php`).

### In templates and code

A theme's anonymous Blade components live in its `components/` and are `<x-theme::name>` (Laravel finds
`theme::components.name` through the `theme` view namespace; nothing is registered for it).

Every `theme::` view receives `$theme`, the `ActiveTheme` of the theme in use (a `View::composer('theme::*', …)`
registered once per view factory when a theme is first put in use):

- `key()`, `manifest()`;
- `setting($name, $default = null)`: the stored value of a declared setting (see Theme settings), or the default; a
  `RichEditor` setting comes ready to print, through `BodyRenderer` (an `HtmlString` with its images' addresses, video
  players and table wrappers; one media query only when it holds images, none otherwise), cleaned and rendered once per
  request and content language however many times the theme reads it (kept on the `ActiveTheme`, which lives as long
  as the scoped `Themes`);
- `asset($path)`: the file's absolute address, ending in `/themes/<key>/<path>?v=<mtime>` (see Assets).

Global helpers (`src/Themes/helpers.php`, autoloaded through `composer.json` → `autoload.files`, each guarded by
`function_exists`): `theme()` returns the `ActiveTheme` or null; `theme('phone', 'x')` the setting of the theme in use,
or the default without a theme; `theme_asset('css/site.css')` the asset's address, or `''` without a theme.
`theme_view('shop.cart', 'hata-shop::cart')` is for a package's own public route: the theme's view when it has one, else the
package's ([panels](panels.md), "Plugins").
`theme_vite()` the tags of entries built by the site's Vite, with a fallback (see "Building with Vite").
`blocks('footer')` returns the blocks of a position drawn (an `HtmlString`, what `@hataBlocks('footer')` prints) and
`blocks_in('footer')` the list of block records shown there (see "Blocks in a theme"). `records()`,
`resource_records()`, `content_type()`, `list_url()` and `home_url()` hand a view the records and addresses beside its
own (see "Other records in a view").

## Colours

The colour scheme of Site settings → Appearance is the admin's only (the user's ruling): it is printed by
`partials/color-scheme` from `partials/head` (the admin and sign-in layouts) and never on a public page. A theme
brings its own colours and, when it wants schemes, offers them through its settings (a `Radio::cards()` of its presets,
with `swatches()` to show each preset's colours as dots, or a `Select`, or the `ColorPicker` field), printed by its layout as its own CSS variables. Hata's built-in public layout does not include the
scheme either and keeps the fixed neutral palette of `resources/css/theme.css`, so nothing on the public side changes
with the admin setting (`tests/Feature/Themes/PublicColourSchemeTest.php`).

## Theme settings

A theme declares its settings in the manifest's `settings` with the content field classes (`TextInput`, also
`numeric()`, `Textarea`, `RichEditor`, `DatePicker`, `Toggle`, `Select`, `MediaFile`, `Gallery`, and `ColorPicker`: a
`#rrggbb` value, drawn as
the browser's colour picker beside the hex value, both bound to the same property; validated against
`/^#[0-9a-fA-F]{6}$/`, message `content.form.color_invalid`; stored lowercase; usable by content types too).
`translatable()` keeps a field's value per content language; it is for theme settings only, and a content type with
such a field is refused on registration (`ContentTypes::register()` throws `InvalidArgumentException` naming the
field and the type), since a record is already one per language. `default()`, `placeholder()` and `helperText()`
apply as in every form ([forms](forms.md), "The common field API"); a field with `shared()`, `aside()`, `unique()`,
`searchable()` (the search index; a `Select`'s `searchableInList()`) or `disabled()` marks the manifest broken
(`Field::problemIn(FormPlace::ThemeSettings)`, decision 97:
`settings: the field "phone" uses aside(): only a resource's or a page's form has a side column. Remove aside().`),
never a failure on a public page. A `Select`'s own `searchable()`, its dropdown's search (decision 98), applies.
A field the settings page cannot edit (`Field::usableInThemeSettings()` false: `Repeater`, `MenuItems` and `Link`, which
need row or tree actions or a record picker, and `Placeholder`, which holds no value) marks the manifest broken, naming it
(`settings: the field "slides" cannot be a theme setting (Repeater holds rows, links or no value, which the settings
page cannot edit).`); a theme puts such content in a block instead. A relationship field (`Select::relationship()`,
`Repeater::relationship()`, `Field::onlyInResources()`) is refused the same way, with its own reason (`settings: the
field "maker_id" is a relationship field (BelongsToSelect): … only a resource's form may hold one. Use a Select with
options().`).

`Hata\Themes\ThemeSettings` stores them:

- One row of the `settings` table per theme, key `theme.<key>` (`ThemeSettings::PREFIX`), value a JSON object of the
  declared fields' stored values (`toStorage()` per field; a translatable one is `locale => value`). The row is not a
  defined site setting: it is never applied to config, `SiteSettings::put()` is not used for it, and writing it never
  moves `sitemap_changed_at`. After a write the settings cache is read again once the transaction commits
  (`SiteSettings::forgetStored()`).
- `all($theme)`: the stored values of the declared fields only. `get($theme, $name, $locale = null)`: one declared
  field's value; a translatable field answers the given language's value (by default the current content language),
  else the default content language's when that language's is empty; with nothing stored (or nothing fitting) the
  field's `default()` (when it fits the field's shape), else null; null when not declared. So `theme('accent',
  '#000')` answers the stored value, else the field's default, else `#000`: a freshly installed theme renders with
  its author's values before anyone opens its settings. Emptying a field with a default in the form brings the
  default back (an empty value is not stored). Both
  read `SiteSettings::stored()`, already loaded, so `theme('phone')` on a public page costs no query (asserted with
  the query log). A `default()` closure is not memoized: while nothing is stored it is called on every `theme('x')`
  read, each pass of a loop included, so keep it a constant or cheap, never a query.
- `put($theme, $values)`: form values keyed by field name (a translatable one keyed by language code; codes that are
  not among the site's content languages are dropped). Undeclared names are not stored; a value whose field left the
  manifest is ignored when read and dropped on the next `put()`; a field not given keeps its stored value; a null
  (or empty) value removes it. One row and its file usages in one transaction. The row is re-read inside the
  transaction with `lockForUpdate()` (created first with `createOrFirst()` when missing), never from the settings
  cache, so two saves on different servers merge instead of overwriting each other. A row whose JSON would exceed
  60 000 bytes (`ThemeSettings::MAX_BYTES`; `settings.value` is a MySQL `text`, 64 KB) is refused with a
  `ValidationException` on `values` (`hata::themes.settings.too_large`) and nothing is stored.
- **Stale shapes.** A stored value whose shape no longer fits its field (a theme update changed the field's kind, or
  made it translatable or plain) counts as not stored: `get()` answers null (so `theme('x', 'default')` the default),
  `all()` leaves it out, and the next `put()` drops it, so a template never receives an array where it prints text.
  The shapes: `Gallery` a list of ints, `MediaFile` an int, a `numeric()` `TextInput` an int or float, `Toggle` a
  bool, `ColorPicker` a `#rrggbb` string (`ColorPicker::PATTERN`), any other `TextInput`, `Textarea`, `RichEditor`,
  `DatePicker` and `Select` a string, any other field class anything but an array. A `RichEditor` value goes through
  `BodySanitizer::clean()` again on every read, since it is printed unescaped: text stored while the field was a
  `TextInput` never reaches a page raw (stored rich text is already
  clean and comes back as it was; the cost is one sanitizer pass per rich text value read). A
  translatable field holds a map `code => value`, keeping only the languages whose value fits; a plain value stored
  for it before it became translatable counts as not stored (it is not taken as the default language's).
- `form($theme)`: the settings form on the shared form core (`Hata\Forms\Form`, place `FormPlace::ThemeSettings`,
  see [forms](forms.md)): the manifest's fields as listed, or one vertical `Tabs` with a `Tab` per manifest tab (its
  id the manifest key, `persistTabInQueryString('tab')`), labels and option labels as the page shows them (below).
  Its `rules()` are the form core's: `data.<name>`, or `data.<name>.<code>` per content language for a translatable
  field, required (when the field is) only in the default language, since the others fall back to it. Code only.

### The settings page

`/admin/themes/{key}` (`admin.pages.themes.settings`, a route under the Themes page's so its menu item stays current;
`hata::admin.themes.settings`, logic in
`Hata\Livewire\Admin\ThemeSettingsPage`), behind `themes.manage` (route middleware, and again on every Livewire request). The route accepts only a key (`[a-z0-9]+(-[a-z0-9]+)*`), so `Nyam` or `..` is the router's 404; a key that
is not a listed theme, a broken theme and a theme without settings are 404 too (also when the theme goes away while the
page is open). It works for an inactive theme, under a note that its settings apply once it is activated. It uses the shared page
header (back link, the active badge in its `below` slot, `data-test="theme-settings-active"`; since v0.27.0) and draws
header and footer widgets registered for `pages.theme-settings` (every theme's settings page; the page key
`theme-settings` is reserved for it), [widgets](widgets.md). The Themes page takes `pages.themes`.

- **One form.** The page uses the shared form (`InteractsWithForm`, drawn by `{{ $this->form }}` like a Hata page's
  form, decision 96) built by `ThemeSettings::form()`: the cards, the sticky Save bar, the leave-without-saving
  guard, Ctrl/Cmd+S, scrolling to the first error and, with rich text, the editor's images (one query when there are
  any) and the detached image picker are the form core's; the page keeps its own header, the inactive note and the
  back link. State is `data.<name>` (`data.<name>.<code>` for a translatable field, one input per content language in
  the site's order, labelled "<label> · <language>", `hata::forms.in_language`).
- **Tabs.** A manifest with tabs draws one `Tabs` (`vertical()`: a side list from a tablet up, a scrolling row on a
  phone; the tab bar `<x-hata::admin.tabs>`), each tab with its icon (left out when Flux lacks it, so a misspelt icon
  never breaks the page) and its label read as the theme's texts. Every tab's fields are in the one form; switching
  is in the browser (no request). `?tab=<key>` opens that tab on the first render; a missing or unknown tab opens the
  first. A list-shaped manifest shows no tab bar.
- **Labels** never load the theme: a `theme::group.key` label or option is read from the theme's own lang files as
  data (`Hata\Themes\ThemeTexts`, the same reader as the themes page's names); another key goes through the
  translator; a field without a label uses the site's `hata_content.fields.<name>` (its `lang/<locale>/hata_content.php`,
  decision 91) or Hata's `hata::content.fields.<name>` when one exists, else its name in words ("footer_text" →
  "Footer text"); a `Select`'s `theme::` option labels the same way (`Form::optionLabelsUsing()`); the media
  library's usage labels read the same lines.
- **Defaults.** A field with nothing stored opens with its `default()` (a translatable one in the default language
  only, the others empty as they fall back to it), the value the public side answers for it; a content language added
  after a translatable field's values were stored opens empty too, so a Save never stores the default as its value. The page never puts the theme in use (no `functions.php`, `src/` or class).
- **Save** (one, over every tab; decision 86's save of the open tab only is superseded) validates every field
  through `$this->form->getState()` (errors under each field, named by its label, the tabs holding one marked and the
  first of them opened; nothing stored when any fails), hands the cleaned values to `put()`, whose lock and merge keep
  what the form does not hold (a concurrent save's fields), shows a success toast and stays on the page. A field the
  manifest no longer declares is not in the form and its stored value goes on that save, as `put()` drops it. `put()`'s
  `too_large` refusal (`values`) shows above the form.
- **Authorization.** `themes.manage` on the route and in `boot()`, so on every Livewire request (a repeater row, a
  media pick, the Save).
- **Cost.** The manifest is read from `ThemeRepository` (already cached per request); the stored row from the
  settings already loaded (no query); the theme's lang files once per file for its labels; one query for the editor's
  images when a rich text holds any; one `Flux::componentExists()` view-finder lookup per manifest tab with an icon
  (no query); the save is `put()`'s transaction.

Each theme's row is read and written only for that theme: settings of one theme never touch another's, and the values
of an inactive theme are kept when another is activated. The row of a deleted or broken theme is inert (never read on
a public request for another theme).

**Files.** A field that holds media (`MediaFile`, `Gallery`, `RichEditor`) records its usage against the row's `Setting`
model with the field `theme.<key>.<name>` (as the logos do, decision 49); usages of fields that left the manifest are
removed on `put()`. The library names it "Theme setting: <field label>" (`hata::themes.settings.usage`), the label
being a `theme::` label read from the theme's lang files as data (`ThemeTexts`, without putting the theme in use),
else the field's `labelText()` when it names a label or a content translation has one, else the raw `<key>.<name>`
(also when a `theme::` line is missing)
(also when the theme or the field is gone: "Theme setting: nyam.hero_image"); it links to the theme's settings page
(`admin.pages.themes.settings`) for a viewer with `themes.manage` while the theme is there. Deleting the file empties that
value inside the delete's transaction (`Setting::forgetMedia()` → `ThemeSettings::forgetMedia()`: the field's
`withoutMedia()`, or, when the theme or field is gone, the id taken out of the stored value as it is); the library
never errors on a deleted theme's usage.

## Choosing the template

`Hata\Themes\ThemeViews` (scoped) answers which view draws a public page: the first that exists of a chain that starts
in the theme in use and always ends at Hata's built-in view (or the view a resource brings, `publicView()`), never at another theme. Existence is `view()->exists()`
of the `theme::` name; each chain's answer is remembered for the request. Without a theme (none chosen, missing,
broken, or failed to be put in use) every chain is its last step, so the site renders as before and a site's
overrides in `resources/views/vendor/hata/site/…` keep working.

| Page | Method | Chain (first that exists) |
|---|---|---|
| A record | `entry($entry)` | `theme::templates.<code's template>` → `theme::templates.<template>` → `theme::types.<type>.entry` → `theme::entry` → `hata::site.entry` |
| A term | `term($term)` | `theme::templates.<code's template>` → `theme::templates.<template>` → `theme::terms.<taxonomy>` → `theme::term` → `hata::site.term` |
| A type's list | `list($type)` | `theme::types.<type>.list` → `theme::list` → `hata::site.list` |
| Home, the language's home record is public | `home($record, …)` | `theme::home.<code's template>` → `theme::home.<template>` → `theme::home` → the record's own chain (`theme::types.home.entry` → `theme::entry` → `hata::site.entry`) |
| Home, a home record exists in some language, none is public here | `unpublishedHome($key, …)` | `theme::home.unpublished.<HomeType::unpublishedTemplate($locale)>` → `theme::home.unpublished.default` → `theme::home` (`$record` null) → `hata::site.home-plain` |
| Home, no home record anywhere (or the home type is off) | `home(null, 'hata::site.home')` | `theme::home` (`$record` null) → `hata::site.home` (the introduction) |
| An error on a public address | `error($status)` | `theme::errors.<status>` → null (Laravel's own page); see "Error pages" |
| A resource's record | `resource($resource, $record)` | `theme::resources.<key>.<template>` → `theme::resources.<key>.show` → the resource's own `publicView()` → `hata::site.resource` |
| A resource's list at its base | `resourceList($resource)` | `theme::resources.<key>.<listTemplate>` → `theme::resources.<key>.list` → the resource's own `publicListView()` → `hata::site.resource-list` |
| The page after a message sent through a public form | `formThanks()` | `theme::forms.thanks` (gets `$form`) → `hata::site.form-thanks` ([inbox](inbox.md)) |

A resource's `<template>` step is chosen in code, not by an editor: `Resource::template($record)` (`listTemplate()`
for the list) names it, and it is there only when the name is a key (`ThemeRepository::isKey()`) other than `show` and
`list`; a name the theme does not have falls through to `show` (`list`). It need not be in the manifest: the code is
the developer's own. No query ([resources](resources.md), "Public pages: the page and the list").

**The home's templates** (decision 112, task 5) sit in the theme's `home/` folder, not in `templates/`:

```
home.blade.php                 the default home (the public record, or `$record` null)
home/promo.blade.php           templates of the published home (key = file name)
home/unpublished/default.blade.php      the home of a language whose home is not public there
home/unpublished/coming-soon.blade.php  other templates for it, chosen in code
```

- **Published.** `ThemeViews::homeTemplate()` adds `home.<key>` for the key `HomeType::template($record)` returns,
  then for the record's `template` (the editor's choice), each only when it is a key (`ThemeRepository::isKey()`) other
  than `unpublished`; a key whose file the theme in use lacks is skipped by the chain (no manifest check). The home
  record never gets the general `theme::templates.<key>` steps (`template()` returns none for a `HomeType` record), and
  a manifest `templates` entry is never offered for the home.
- **The form** lists the home's templates from the files: `HomeType::templateOptions()` →
  `ThemeViews::homeTemplates($theme)` reads `<theme>/home/` of `Themes::current()` (never its code) once per theme and
  request: every `<key>.blade.php` right in the folder whose name is a key other than `unpublished` (subfolders, other
  files and other names left out), in name order, labelled from the key (`winter-sale` → "Winter sale"). The select
  validates against these keys (plus the kept stored value), so `../x`, `home/promo` or `unpublished` are refused.
- **Unpublished.** While a home record exists in some language but none is public in this one (a draft, a scheduled
  record, or no record here), `HomePage` draws `ThemeViews::unpublishedHome(HomeType::unpublishedTemplate($locale),
  'hata::site.home-plain')`: the code's key (a key other than `default`; missing file skipped) →
  `home/unpublished/default` → `home` → Hata's plain home. `unpublishedTemplate()` gets the language only (null by
  default: one view for every language). The view receives what `home.blade.php` gets without a record: `record` and
  `entry` null, `hint` and `hintUrl` (the editor strip, `hata::partials.site.home-hint`); never the unpublished record.
  It is indexed like the plain home, and a view that throws falls back to the plain home.
- **The introduction** (no home record anywhere, or the home type off) is unchanged: `home.blade.php`, else
  `hata::site.home`; `home/unpublished/` is not used for it.
- **Cost**: view existence is memoised per chain (`first()`); no query is added (`unpublishedTemplate()` takes the
  language, the record lookup stays `HomePage`'s one query).

The home page without a public home record is `noindex` only when the view drawn is `hata::site.home` (Hata's
introduction); a theme's own `home` is the site's page and is indexed whether or not a home record exists. The sitemap
lists the homes while no home record exists when the stored theme has a `home` view (`Themes::current()` and one existence
check in its folder, `ThemeViews::hasHome()`; no query), and `theme` is one of `Sitemap::SETTINGS`, so switching the
theme moves the sitemap's `Last-Modified`.

The `theme::templates.<template>` step is there only when the record's `template` is a key
(`ThemeRepository::isKey()`) that the theme in use offers for the record's type (`templatesFor()`); see "A template
for one record".

The `theme::templates.<code's template>` step is the template the record's content type chooses in code:
`ContentType::template(Entry $entry): ?string` (null by default) gets the loaded record (a record, a term; the
home record's key names `home/<key>.blade.php` instead, above) and returns a key; the step is there when the value is a key (`ThemeRepository::isKey()`), and the
chain skips it when the theme in use has no `templates/<key>.blade.php`, so the page falls back to the editor's
choice and then the type's chain. It heads the chain, before the editor's choice (the code wins), and unlike that
choice it need not be offered in the manifest (the code is the developer's own). It shares the step a resource's
`template()` adds (`ThemeViews::chosenInCode()`: a key, the file's existence left to the chain). No query.

```php
public function template(Model $record): ?string
{
    return $record->getAttribute('slug') === 'contacts' ? 'contacts' : null;
}
```

`ResourcePage::show()` (records, terms, and the home page with `home: true`), `ResourcePage::list()` and
`HomeController` render through `ThemeViews::response($view, $builtIn, $data)`. A theme view that throws while
rendering (a broken include, a composer's exception, a translation file's error) never takes the page down: the page
is answered with the built-in view of that page from the same variables, and `Themes::renderFailed()` writes
`Theme "<key>" could not render <view>: <reason>` once a day per theme, view and reason (the same `Cache::add` guard as
a failed theme). The head (`PageMeta`) is put back as it was before the theme view ran (`PageMeta::restore()` of a
copy taken first), so a theme view that changed the title or `noindex` and then threw leaks nothing into the fallback.
The theme stays in use for its other views. Deliberate HTTP control flow is not a failure: when the exception's chain
(Blade wraps it in a `ViewException`) holds a Symfony `HttpExceptionInterface` (`abort(404)`) or an
`HttpResponseException` (a redirect), that exception is thrown on as it was, with no fallback and no warning.

`coverage($manifest)` tells which kinds of page a theme has its own view for (`entry`, `list`, `term`, `home`, `error`
for any `errors/<status>.blade.php` or `.php` view, found by listing the folder, never by a glob of the theme's path,
and `resource` when it has `resources/<key>/show` for every resource with public pages and `resources/<key>/list` for
every one that holds a base; true on a site without any), for the themes page; the rest fall back to the built-in views,
which keep the built-in look (Hata's layout and stylesheet). It reads only that theme's folder with a finder of its own:
it never puts the theme in use or loads its code.

Cost: no query; per chain step that is missing, `view()->exists()` costs up to four `file_exists` (one per view
extension Laravel knows) and a caught exception; each chain's answer is remembered for the request. A test asserts that a
record page with a theme makes exactly as many queries as without one.

### Error pages

`Hata\Themes\ThemeErrorPages::render()` is a renderer on the exception handler (registered by `HataServiceProvider`
as soon as the handler is resolved, typed `Throwable`), so it answers an exception wherever it was thrown: a 404 of `LookUpContent`
or of the router (no route matched) before the session, or one thrown after it. It answers with
`theme::errors.<status>` (variables `status`, `message`, `exception`, `errors`; the exception's status and headers
kept) only when all of these hold, checked in this order and each in constant time (no request reads the route
collection), else it returns null and Laravel's own page is drawn as before:

1. the request is a GET or HEAD that does not expect JSON;
2. the first path segment (lowercased) is not the admin path (`hata.panel.path`, custom or not) and not one of
   `ThemeErrorPages::RESERVED_SEGMENTS` (`settings`, `login`, `logout`, `register`, `forgot-password`,
   `reset-password`, `two-factor-challenge`, `user`, `confirm-password`, `email`, `dashboard`, `media`, `storage`,
   `themes`, `build`, `vendor`, `livewire`, `.well-known`) and does not start with `livewire-` (Livewire's prefix),
   and the last segment does not name a static file (`ThemeErrorPages::STATIC_EXTENSIONS`: css, js, mjs, map, png,
   jpg, jpeg, gif, webp, avif, svg, ico, woff, woff2, ttf, otf, eot, txt, xml, json, in any case), so a missing asset
   such as `/favicon.ico` gets Laravel's page. This is checked before the theme is decided, so such a miss never
   boots it; it matters because the content route's wildcard takes
   `/admin/nope`. A path Fortify adds later would merely show the theme's 404 there (cosmetic);
3. no route matched, or the route matched carries `SetContentLocale` (`$route->gatherMiddleware()`): a module's own
   route outside `Route::localized()`, named or not, keeps Laravel's page, and its public route inside it is themed;
4. the theme in use has the view (`ThemeViews::error()`); a theme with no view for the status, and no theme, keep
   Laravel's page. There is no chain to a built-in view.

`message` is empty for a 404 (a `ModelNotFoundException`'s text names a model class); for other statuses it is the
exception's text, which may be internal, so a theme should print it with care.

**Server errors.** Any other exception on a public address (the same four checks) is answered with
`theme::errors.500` while `app.debug` is off: status 500, `message` empty, `exception` an `HttpException(500)` with the
original as its previous. With `app.debug` on, Laravel's own page shows the error. Exceptions Laravel answers in its
own way are left to it: `AuthenticationException` (the redirect to the login), `ValidationException` and
`HttpResponseException`; those Laravel maps to a status (`ModelNotFoundException` → 404, `AuthorizationException` →
403, `TokenMismatchException` → 419, and the like) reach the renderer already as HTTP exceptions and follow the rules
above. Reporting is unchanged: the handler reports the exception before it renders it. Whatever fails while drawing
the page (deciding the theme, its view) leaves Laravel's own page.

Before rendering it sets the content language from the address as `SetContentLocale` would (the language whose prefix or
code the first segment is, `ContentLocales::codeForPrefix()`, also when no route matched, so `/ua/…` is Ukrainian whose
prefix is `ua`; a language that is off or not added is the default here), unless that middleware already ran (it
sets the request attribute `SetContentLocale::APPLIED`; an editor's preview in a language that is off keeps it):
`setCurrent()`, `app()->setLocale()` and the translator's fallback, so `<html lang>` and `__()` follow the address. It
sets `noindex` on `PageMeta`, so the head prints no sharing tags and looks up no share image. A theme error view that
throws (whatever it throws, `abort()` included) is logged once through `Themes::renderFailed()` and the page is
Laravel's own, with the same status.

Cost and privacy: deciding the theme reads the settings already loaded (no query; a test asserts a guest 404 makes as
many queries with a theme as without, for a theme whose 404 prints no block position; a 404 whose layout prints
positions pays the blocks' queries, at most three, decision 87 and "Blocks in a theme" below); nothing touches the session, so a 404 answered before the session still starts
none and sets no cookie (decision 59; asserted).

### The sign-in pages (`auth.blade.php`)

`ThemeViews::auth()` → `theme::auth` for all six sign-in pages ([account](account.md#sign-in-pages); decision 136), else the layout from the settings. The
file is looked for in the folder of the theme in use, so a theme without it is not booted there; a preview does not count, and neither
does the admin. A whole page around `$slot`, Hata's form; `$title`, `$page`, `$image`, `$heading` and `$text` beside it. `@hataAuthHead` (with
the order of the CSS layers, the theme's own CSS in `site`) and `@hataAuthScripts` print what the form needs. A view that throws is logged once a
day and the layout from the settings is drawn (`BlockView` puts the page's view state back). A complete example is in the
[theme guide](../theme-guide.md). `hata:theme` writes none.

### What a template receives (the contract)

The same variables the built-in views receive:

| View | Variables |
|---|---|
| A record or a term (also `theme::home` with the home record, which gets it as `record` too, and the home type's `publicViewData()`) | `entry` (the `Entry`), `type` (its `ContentType`), `body` (the rendered HTML, empty when the type has no body), `galleries` (field name => list of image `Media`), `pictures` (every picture of the record in one list: its own image first, then the galleries' images, each file once; no query), `terms` (taxonomy key => list of term `Entry`), `records` (a term's simple paginator of the records filed under it; null for a record), `preview` (bool), `languageOff` (bool), `previewNote` (the preview strip's words, ready: why only an editor sees the page, null for a page everyone sees; `Hata\Support\PublicSite\PreviewNote`), `editUrl` (string or null) |
| A type's list | `type`, `records` (a simple paginator) |
| A resource's record | `record` (the site's model), `resource`, `fields` (the public fields as rows: `name`, `label`, `kind`, `value`; a `MediaFile` is the kind `image` with a `Media`, a `Gallery` the kind `gallery` with a list of `Media`), `galleries` (field name => list of image `Media`), `pictures` (every picture in one list: `image` first, then the public file and gallery fields' images, each once; no query), `breadcrumbs` (`label`, `url`; the last one the record, `url` null), `ancestors` (root first), `children`, `records` (a paginator or null) with `recordsResource`, `image` (`Media` or null), `preview`, `languageOff`, `previewNote`, `editUrl`; each child and record carries `publicImage` and links with `publicUrl()` |
| A resource's list | `resource`, `records` (a paginator, each with `publicImage`) |
| The home page without a public home record (`home`, `home/unpublished/*`) | `record` (null), `entry` (null), `hint` (`'fill'`, `'unpublished'` or null: the hint strip for a user who may edit the home page), `hintUrl` (the home form in the language, or null); `hata::partials.site.home-hint` prints both |

**Rich text a theme prints** (`body`, a block's `body`, `RichEditor` fields in `displayFields()` and block fields,
a `RichEditor` theme setting) is rendered by `BodyRenderer` (content spec, "Body"). A theme styles these stable
hooks itself: it does not get Hata's rules (Hata's `site.css` is loaded only by the built-in layout), so it copies
the marked block `hata:rich-text-markup` of `resources/css/rich-text-content.css` (the layout only, no colours), which
the starter's `assets/css/theme.css` and the theme guide already hold, scoped to `.prose` and `.hata-block-body`
(`PackageFilesTest` keeps both copies equal to the source), and adds its own colours:
`figure[data-align="start|end"][data-width="25|50|75"][data-wrap="true"] > img + figcaption` (no attribute = centred,
full width; `data-wrap` = text flows beside a start or end figure; an older body has a bare `img`),
`figure.hata-embed[data-embed="youtube|vimeo"] > div.hata-embed-frame > iframe` (+ an optional `figcaption`),
`div.hata-table > table` (it scrolls sideways when wider than the text), and the collapsible section
`details[open?] > summary + div[data-type="details-content"]` (nestable; `open` = shown open when the page loads). The
one thing Hata draws for every theme is the video's minimum: the frame carries
`style="position:relative;aspect-ratio:var(--hata-embed-ratio,16/9)"` and the player fills it inline, so a video is
16:9 and responsive even before the block is copied (a stylesheet changes the ratio with `--hata-embed-ratio`, no
`!important`). `Hata\Support\Content\VideoLink::parse($url)` reads a YouTube or Vimeo link the same way the editor
does, and `VideoLink::playerUrl()` gives its privacy-friendly player address.

A resource's or a module's extra variables (`publicViewData()`, `Hata::publicViewData()`) come on top of these, on
records, lists and terms alike; none of them may take one of the names above ([content](content.md), "Extending
public pages").

Every `theme::` view also receives `$theme` (see above). The head is printed with `@hataHead`; a theme may include
Hata's partials (`hata::partials.site.language-switcher`, `hata::partials.site.preview-strip` (it reads the page's
`previewNote`), `hata::partials.site.theme-preview-strip`, `hata::partials.site.record-cards` (with `recordsResource`
for a resource's records), `hata::partials.site.breadcrumbs`, `hata::partials.site.card`,
`hata::partials.site.pagination`, `hata::partials.site.field-value`, `hata::partials.site.edit-link`).

**Stable classes of Hata's strips** (part of the contract; a theme styles them by these, never by the Tailwind classes
or the `data-test` hooks, which are for tests): every strip has `hata-strip` on its outer element and
`hata-strip__inner` on the row inside it, plus a modifier: `hata-strip--draft` (`preview-strip`: a draft, a scheduled
record, or a page of a language that is off), `hata-strip--home-hint` (`home-hint`), `hata-strip--theme-preview`
(`theme-preview-strip`, styled inline by Hata, so a theme need not style it). The amber strips come from the component
`<x-hata::site.strip test="…" modifier="…">`.

### Blocks in a theme

A theme's layout prints its positions (manifest `positions`, above) where blocks go: `@hataBlocks('footer')` (a Blade
directive compiled to `app(Hata\Blocks\Blocks::class)->render('footer')`, so cached views work) or
`{{ blocks('footer') }}`. Each block placed there that shows on the page is drawn through `theme::blocks.<type>`
(`blocks/<type>.blade.php` in the theme) when the theme has it, else Hata's `hata::blocks.<type>`; never another
theme's. A block view receives `block` (the record), `fields` (its values ready to print), `body` (an `HtmlString`),
`position` and `menuDepth` (the position's, null for none), and runs no query; a theme that wants full control loops `blocks_in('header')` and asks
`app(Hata\Blocks\Blocks::class)->fields($block)` / `->body($block)`. Nothing is printed for a position the theme
does not declare, or where nothing shows: no wrapper of Hata's own. A block view that throws is logged once and the
block is drawn with Hata's view; the page is never harmed. What shows where, the fields by kind, Hata's default views
and their classes, and the cost: [Blocks](blocks.md), "Blocks in a theme" and "Cost per request". An error page the
theme draws (a guest 404 included) prints its layout's positions too, with the blocks shown on every page (`all`), and
pays for them: at most three queries (blocks, links, files; never the ancestors), one with only a text block. The user
accepted that cost (decision 87); no cache is built for it.

### Builder blocks in a theme

A `Builder` field's blocks (a page assembled by the editor from a hero, a text, cards, …; [forms](forms.md),
"Builder") are drawn where a view writes `@hataBuilder($entry, 'content')` (`$record` in a resource's view; a Blade
directive compiled to `app(Hata\Support\Content\BuilderBlocks::class)->render($entry, 'content')`, so cached views
work; `Hata::builder($record, 'content')` gives the same `HtmlString` in code). `$record` is an `Entry` (the field is
its type's, read with `fieldValue()`) or a resource's model (the field is its resource's, `Resources::forModel()`, read
from its attribute). Each block of a declared kind, in the stored order, is drawn through the first view that exists:

1. `theme::builder.<field>.<type>` (`builder/<field>/<type>.blade.php`): the field's own look of the kind, for two
   builders whose kinds share a name but not their fields;
2. `theme::builder.<type>` (`builder/<type>.blade.php`): the kind's look in every builder.

Hata ships no block views (the kinds are the site's), and never looks in another theme. The HTML of the views is
joined, each trimmed, with no wrapper of Hata's own (the view around the directive places it).

**The variables** of a block view: each of the kind's fields by its name, ready to print as a block type's are
([blocks](blocks.md), "The variables contract"; one resolver, `Hata\Support\Content\FieldValues`): a `MediaFile` its
`Media` or null, a `Gallery` a list of image `Media`, a `Link` `{url, label, current}` or null, a `RichEditor` an
`HtmlString` (print it with `{{ }}`), a `Repeater` the list of its rows (each an array of its sub-fields resolved the
same way: `$item['answer']`), any other field its stored value; plus `block` (`object{type, index, first, last}`,
counted over the blocks drawn: a skipped block and a kind without a view are left out, so `last` is the last block
that prints and a theme may close a wrapper on it) and `record` (the record). A sub-field named `block` or `record`
is shadowed by these two.

**What is skipped**: a block of a kind no longer declared in code, and an item that is no block (not an array, no
`type`, `data` not a map). **A kind without a view** prints nothing; with `app.debug` on, the HTML comment
`<!-- hata: no view builder/<type> -->`. **A view that throws** prints nothing, is logged once a day through
`Themes::renderFailed()` (as any theme view's failure), and the page and the other blocks are drawn as before (the
page's view state is put back, `Hata\Blocks\BlockView`). **A name that is no `Builder`** of the record's form (a
field of another kind, no such field, a model without a resource) draws nothing; with `app.debug` on, an
`InvalidArgumentException` names it, so a template shared by several types (or resources) whose forms do not all
declare the field guards the call by the record's type (`@if ($entry->type === 'landings')`).

```blade
{{-- templates/landing.blade.php --}}
@extends('theme::layouts.main')

@section('content')
    @hataBuilder($entry, 'content')
@endsection

{{-- builder/faq.blade.php --}}
<section>
    <h2>{{ $heading }}</h2>
    @foreach ($items as $item)
        <details @if ($loop->first) open @endif><summary>{{ $item['question'] }}</summary>{{ $item['answer'] }}</details>
    @endforeach
</section>
```

Tests: `tests/Feature/PublicSite/BuilderPublicTest.php` (the fixture theme `blocks`' `builder/` views and its
`types/landings/entry.blade.php`).

## A template for one record

`entries.template` (nullable, 64 characters) holds a key
of a theme's `templates`, chosen by an editor in the record's form (records and terms alike). The value belongs to no
particular theme (theme independence):

- **Render.** `ThemeViews::entry()` and `term()` put `theme::templates.<key>` first when the
  stored value is a key, the theme in use offers it for the record's type and the view exists. The home record's
  templates are not these: they are the files of the theme's `home/` folder ("Choosing the template", the home's
  templates). A value the theme in use lacks (the theme was switched or deleted), one
  offered for another type only, or one that is not a key is skipped (never an error, never joined into a view name):
  the page falls through the rest of its chain. No query. A template the type chooses in code
  (`ContentType::template()`, "Choosing the template") comes before the editor's and wins over it; the form still
  offers and stores the editor's choice, which applies whenever the code's template has no file in the theme in use.
  Tests: `tests/Feature/Themes/RecordTemplateTest.php`, `CodeTemplateTest.php`.
- **Form.** The "Attributes" card shows a "Template" select (`data-test="entry-template"`) when the theme in use offers
  a template for the type or the record already holds one: "Default" (`''`, the type's chain), the theme's templates,
  and the stored value when the theme lacks it, as the extra option `content.form.template_missing` (":key: not in
  this theme"), so saving never loses it.
- **The admin reads the manifest only.** (The home's select reads its `home/` folder instead, "Choosing the template".) The form's options and the validation take the templates from
  `Themes::current()?->templatesFor()` (one manifest read per request, shared by both), never `inUse()`: rendering the
  form or saving a record never runs a theme's `functions.php`, `src/` or `boot()` (a test asserts it). `current()`
  includes a preview, so an admin previewing a theme sees that theme's templates in the form, as intended. A
  theme broken at boot (its manifest fine, its code throwing) may still offer its templates in the form; the public
  chain, which uses `inUse()`, skips them.
- **Validation** (the form's `template` `Select`): a changed value must be a template the current theme offers for the
  type (`data.template`); the stored value (for a new translation, its source's, always of the same type: the save
  refuses a source of another resource) may be sent back unchanged whatever the theme (`getOptionLabelUsing()` asked
  with the record and its context). Without a theme only the stored value or "Default" passes.
- **Translations.** A new translation carries the value, an empty one too (`ContentType::carriedToTranslation()`);
  linking, unlinking and a language change leave it alone.

## Assets

Files in a theme's `assets/` are public; nothing else of a theme ever is. `ActiveTheme::asset('css/site.css')` and
`theme_asset('css/site.css')` return `route('theme.asset')`: `/themes/<key>/css/site.css?v=<the file's mtime>` (one
`filemtime` per call, no query); a missing file gets the address without `?v=` and no error. The address is answered
two ways, so it never changes when a link appears or goes:

- **The link.** `public/themes/<key>` → `<theme>/assets`, made by `php artisan hata:themes-link`: then the web server serves
  the file and PHP is not called.
- **The route** `theme.asset`, `GET themes/{key}/{path}` (`ThemeAssetController`), declared before the content
  fallback and without the `web` middleware group, like `media.static` (decision 51): no session, no cookie, no query,
  and no theme is decided or booted (it never calls `Themes::inUse()`); the repository reads the one manifest. It serves
  any theme with a valid manifest, an inactive one too (its screenshot shows on the themes page); a key that is not a
  key (`Not-A-Key`), an unknown or deleted theme and a broken one are 404.

The route serves only a regular file whose `realpath` is inside `realpath(<theme>/assets)`, where no segment of the
asked path or of the resolved path inside `assets/` is empty or starts with a dot (`.hidden`, `..`; also after
`%2e%2e` is decoded), no null byte, and no segment (asked and resolved) a web server could run
(`ThemeAssetPaths::isExecutable()`): any dot-separated part of the name after the first is PHP-like
(`ThemeAssetPaths::PHP_LIKE`, `/^ph(p\d*|tml|ar|ps|t)$/i`: php, php5, php7, phtml, phar, phps, pht), or the last
extension is server-executed (`ThemeAssetPaths::SERVER_EXECUTED`: shtml, cgi, pl, asp, aspx, jsp), in any case, so
`x.php.png` (which Apache's `AddHandler` runs as PHP) is refused while `php.svg` and a locale part such as
`datepicker.pl.min.js` are not; and the name does not end in a dot or a
space (Windows servers drop them, so `x.php.` is `x.php`). A symlink inside `assets/` that leaves it, or that points
at a dot file or such a file in it, is 404. Nothing is read
before these checks pass. `Hata\Themes\ThemeAssetPaths` holds the rule once, for the route and for `hata:themes-link`. An
`assets` folder that is itself a symlink (to a build folder, say) is the developer's choice and is served: containment
is checked against the folder it resolves to. The response:

- `Content-Type` by extension from a fixed map (css, js, mjs, json, map, svg, png, jpg, jpeg, gif, webp, avif, ico,
  woff, woff2, ttf, otf, eot, mp4, webm, txt), `application/octet-stream` otherwise; `X-Content-Type-Options: nosniff`;
- `Cache-Control: public, max-age=604800` when `v` equals the file's mtime, else `no-cache`;
- `Last-Modified` (the mtime), and 304 to a matching `If-Modified-Since`; byte ranges as Symfony's
  `BinaryFileResponse` answers them.

A theme's SVG is served as an image with no sandbox header, unlike an uploaded SVG in the media library: a theme's
files are the site developer's code, not uploads.

### `hata:themes-link`

`php artisan hata:themes-link` links `public/themes/<key>` → `<theme>/assets` (an absolute link, `File::link`, a junction
on Windows) for every theme that is not broken and has an `assets/` folder, one line per theme: `linked`, `the link
already exists`, `linked again` (a link of that name that pointed elsewhere), or a warning when `public/themes/<key>`
is a real folder or file (left as it is). First it removes each link named by a theme key whose target is missing or
whose theme is gone (`removed the link, the theme is gone`), so a deleted theme leaves nothing that answers (theme
independence). A link hands the whole folder to the web server, which skips the route's checks (Apache serves dot
files, and a server may run a `.php` file there), so before linking it scans the resolved `assets/` recursively
(`ThemeAssetPaths::unsafeEntry()`, the same rule as the route) and refuses a theme whose folder holds a dot-led path,
a file a web server could run (`isExecutable()`), or a symlink that does not resolve to an allowed path inside it: one warning line (`not linked, assets/ holds …; the
theme.asset route keeps serving the theme`), an existing link of that theme removed, exit code 0. `--remove` removes
every theme link it finds. Any symlink in `public/themes` whose name is a key but not a listed theme is removed too
(the folder is reserved for theme links). Only symlinks named by a key are ever removed, never a real folder or file
in `public/themes`, never what a link points to (a link is removed with `unlink`; `rmdir` only on Windows, for a
junction). Where links are not allowed (some hostings), each theme gets an error line instead of a stack trace and the
exit code is 1; the route keeps serving the files. The public folder is Laravel's `public_path()` (tests set it with
`usePublicPath()`).

**Re-run `hata:themes-link` after every deploy and every asset build.** The scan runs only when the link is made: a file
added to a linked `assets/` later (a build, a copy, a pull) is served by the web server unchecked, and a deploy into a
new release folder leaves the absolute link pointing at the old one. Running the command again checks the folder
again, removes the link when the folder now holds something unsafe, and points it at the current folder. Without a
link nothing of this applies: the route checks every request.

**Residual risk of a link** (the route does not have it): a hard link inside `assets/` to a file elsewhere looks like
an ordinary file to the scan and is served. It needs someone who can already write into the theme's folder, which is
site code.

**Web server.** A linked file is served by the web server with its own headers; `docs/installing.md` has a block for nginx and
`stubs/htaccess` one for Apache that give files under `/themes/` a week of caching (`public, max-age=604800`) and
`X-Content-Type-Options: nosniff`, as the route does. The address changes with the file's mtime, so a changed file
always gets a new one. Both rules apply only to a file the server serves itself; a request it sends on to Laravel keeps
the route's headers (`no-cache` for a stale `v`).

`themes` is reserved as the first segment of a page's address: it is the route's first segment (so `ReservedSlugs`
finds it) and is listed in `hata.content.reserved_slugs`, since the web server answers `public/themes` itself.

## Building with Vite (optional)

Hata takes no part in a theme's build: plain CSS in `assets/` needs none, and the starter has none. A theme that wants
Tailwind, Sass or bundled JavaScript uses **the site's own Vite and npm**. Its sources sit in the theme (for example
`themes/nyam/resources/css/theme.css`), the site's `vite.config.js` lists them, the built files land in the site's
`public/build` like the site's own, and the theme's layout prints Laravel's `@vite([...])` instead of
`theme_asset()`. **The site's config lists a theme's inputs only while the theme's files exist**, so deleting a theme
never breaks `npm run build` (theme independence):

```js
import { existsSync, readdirSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel, { refreshPaths } from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Every theme's own entries, only those that exist: a deleted theme (or one without a build) adds nothing.
const themeInputs = existsSync('themes')
    ? readdirSync('themes')
          .flatMap((key) => [`themes/${key}/resources/css/theme.css`, `themes/${key}/resources/js/theme.js`])
          .filter((path) => existsSync(path))
    : [];

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', ...themeInputs],
            refresh: [...refreshPaths, 'themes/**/*.blade.php'],
        }),
        tailwindcss(),
    ],
});
```

In the theme's layout: `@vite('themes/nyam/resources/css/theme.css')`. With Tailwind 4 the theme's CSS names its own
sources (`@import "tailwindcss" source(none);` and `@source "../../**/*.blade.php";`), so it scans only that theme's
views. A theme whose entry is not in the site's manifest (added but not built yet) makes `@vite` throw while the page
renders: the render guard answers with the built-in view and logs it once a day, so the site stays up until
`npm run build` runs. The site's build is the site's deploy step; a hosting without npm builds elsewhere and uploads
`public/build`.

`theme_vite('resources/css/theme.css', 'resources/js/theme.js')` (paths inside the theme's folder; `Hata\Themes\ThemeVite`)
prints the same tags without that risk and without a class in the theme: Laravel's Vite tags while the dev server runs
or the manifest holds every entry, else tags pointing at the copies in the theme's `assets/build/` under the entry's
name (`theme.css`, `theme.js`), served as any theme asset; an entry with no copy is left out. A site that wants the
fallback has its build copy each theme's built files there (a small `closeBundle` plugin in `vite.config.js`). No
query; one manifest read per request.

## The Themes page

`/admin/themes` (`admin.pages.themes`): Hata's own page, built on the API a site's page uses
(`Hata\Livewire\Admin\ThemesPage extends Hata\Pages\Page`, decision 90; see [hata-pages](hata-pages.md) → Hata's own
pages). It is registered in the `Pages` registry before the site's pages (so no site page can take the key `themes`),
with `permission()` `themes.manage` (the group `themes` in `config/internal/permissions.php`; an ordinary permission,
so the `admin` role gets it through `*`), which no `modify()` may change. Its menu item (`pages.themes`, from the
registry) is in the group `administration`, order 35, icon `swatch`, current on the page and on its routes under it
(`admin.pages.themes.*`: the settings page, the preview's Stop). A site or a module may remove the page
(`Hata::pages()->remove('themes')`): its route and menu item go; the settings page and the preview's Stop stay, the
strip's "Activate" and the settings page's link back are left out.

- **Cards** are the shared table's card grid (`contentGrid()` `'cards'`: each the panel's `card_width`, 22rem by
  default, the full width on a phone, as many to a row as fit and the rest wrapping onto the next row, so a wide or
  full-width page shows more cards rather than larger ones; `data-test="list-grid"`, a card `card-<key>`). The rows are
  `records()` (no query; `perPage()` 1000, kept in the array's order): "Hata (built-in)" first, key `@builtin`
  (`ThemesPage::BUILTIN`; it stands for no theme), then `ThemeRepository::all()` (sorted by name), each with `name`,
  `meta` (version · author), `description`, `screenshot`, `builtin`, `active` (`ok`, `broken` or null), `problem`,
  `problem_kind` (`broken` or `failed`), `fallbacks`, `settings_url`, `previewable` and `activatable`, read once per
  request. The columns (`table()`): the screenshot as the card's cover (`ImageColumn` 100% wide, 3:2, through
  `route('theme.asset', …)` with `?v=` its mtime, only when the manifest names an allowed path inside `assets/` that
  exists; otherwise the Hata mark on the built-in card and a swatch with "No preview image" on a theme's: a per-record
  `placeholder()`), the name with an "Active" badge (green, or red for a stored theme that cannot be used) in a
  `Split`, the version and author, the description, and the status (`ViewColumn` `hata::partials.admin.themes.card-status`):
  the kinds of page (records, lists, terms, home page, error pages, resource pages) that fall back to the built-in
  views (`ThemeViews::coverage()`), or "Draws every kind of page itself", or for a broken theme its reason (English,
  technical) under a translated heading in a danger callout. The card in use has the accent ring (`recordClasses()`:
  `ring-2 ring-accent`). The record actions are inline buttons: **Settings** (a link to `admin.pages.themes.settings`
  for an unbroken theme that declares settings), **Preview** (an unbroken theme that is not the stored one and not
  already previewed) and **Activate** (primary). While the user previews a theme, a callout at the top names it, with
  "Open the site" and "Stop preview".
- **Listing loads no theme code**: only each manifest (in its own guard) and the theme's folder are read. A manifest
  text written as `theme::group.key` is looked up in the theme's own `lang/<locale>/<group>.php` (interface language,
  then the fallback locale), required as data inside a guard with its output dropped, without registering the
  theme's translations or loading `functions.php`, `src/` or its class. The file is tokenized first and required only
  when it declares no function, closure, class, interface, trait or enum, includes nothing, and has no `eval`, `new`,
  `exit`/`die`, backtick shell command or `__halt_compiler`; a missing line, a file with any of those, or a file that
  throws shows the text as written. This is a filter of declarations, includes and the obvious escapes, not of every
  side effect: a call to an existing function in a lang file still runs.
- **The stored theme's status** is decided without putting it in use (that would load its code, and a second theme's
  code in the same request could declare a global function twice, which PHP cannot catch): its folder gone → "The
  active theme is missing" (the site uses the built-in views; every other theme stays listed and activatable); its
  manifest broken, or a failure recorded when it was last put in use → "The active theme cannot be used" with the
  reason. `Themes::fail()` (the failure path of the guard only; a healthy request neither reads nor writes it) keeps
  the readable reason a day under the cache key `hata.theme_failure.<key>`, and `Themes::failure($key)` returns it,
  so a `functions.php`, class or `boot()` failure seen by a public request shows on the page. Such a theme (active
  or not) shows the reason on its card under "This theme could not be put in use" and an Activate button, and, when it
  is the active theme, its "Active" badge is red (a badge without an icon), so after a fix the admin activates it
  again; a successful activate
  removes the record (`Themes::forgetFailure()`), and so does a successful preview start. The record is not cleared
  by every successful `use()`, which would write to the cache on each public request; it expires after a day.
- **Activate** (the record action `activate`: `requiresConfirmation()`, its dialog worded by `hata::themes.confirm.*`,
  the built-in text on `@builtin`, which activates `''`): the page's guard checks `themes.manage` on every request; a
  key that is not a card (`Not-A-Key`, `../full`, a missing folder) gets the shared "no longer there" danger toast, and
  a card that draws no Activate (a broken manifest, the stored theme while it works) is a 403, as any forged hidden
  record action; the setting stays unchanged. It puts the theme in use first
  (`Themes::use()`, the guard) and refuses with its reason when that fails (`Themes::failure()`; the reason shows on
  the card), then stores `theme` with `SiteSettings::put()` (null for the built-in), sends the success toast
  (`Notification::send()`, spec notifications) and redirects to the page (`navigate`), so no admin view renders in the request
  that ran the candidate's `boot()` and composers. The confirmation's button is primary (the action modal submits a
  `primary` action with a primary button and a `danger` one with a danger button). It refuses too if another theme's code was
  already put in use in the request (a safeguard: the admin loads none).
- **The strip's "Activate"** opens `admin.pages.themes?activate=<key>`: `mount()` mounts the record action `activate` for
  that card (`mountAction('activate', [], <the card's context>)`), so the usual confirmation opens (or a "not available" danger toast for a key whose card has no
  Activate or is not there).
- **Asset links** card: whether `public/themes/<key>` links the active theme's `assets/` (or that it has none, or that
  no theme is active), and "Link assets", which runs `hata:themes-link` through `ArtisanRunner`. When the command fails
  (no links on the hosting) or the active theme's assets stay unlinked (the link scan refused its folder), a calm
  note says the app keeps serving those files; it is not an error.

## Preview

A user with `themes.manage` opens the site drawn by an inactive theme, for them only (`Hata\Themes\ThemePreview`,
stateless; the state is the session value `hata.theme_preview`, `ThemePreview::SESSION_KEY`).

- **Start**: the Preview record action of a theme's card (`mountAction('preview', …)` with the card's key on the Themes page, behind
  its guard; a card that draws no Preview is a 403, a key that is not a card the shared danger toast).
  `ThemePreview::start($user, $key)` refuses a user without `themes.manage`, the stored theme's key,
  anything that is not a listed, unbroken theme (`Not-A-Key`, `../full`, a missing folder, a broken manifest), and a
  request in which another theme's code was already put in use; then it puts the theme in use behind the guard
  (`Themes::use()`), so a theme that fails to boot is refused with its reason (recorded by `Themes::failure()`, shown
  on its card). Only then is the key stored in the session, and a failure recorded earlier is removed
  (`Themes::forgetFailure()`), so a fixed theme previews at once: the themes page keeps the preview and the card loses
  the old reason. A started preview sends no toast (the public site draws none; its strip says the preview is on) and
  redirects to the site's home (a full page load); a refusal sends a danger toast and redirects to the themes page,
  drawn afresh. The request that loaded the candidate's code only redirects.
- **Stop**: `DELETE admin/themes/preview` (`admin.pages.themes.preview.stop`, `ThemePreviewController`) forgets the
  session value, flashes a toast and redirects to the themes page (the site's home when a site removed that page).
  Posted by the strip and by the themes page; registered whether or not the page is.
- **Deciding**: `ThemePreview::key($request)` answers the key only when the request came with the session cookie
  (`config('session.cookie')`), its session has started, the stored value is a key, and the user may manage themes;
  it never starts a session, reads the session only with the cookie, and resolves the user only when the session holds
  a key. `Themes::decide()` asks it first: a key naming a listed, unbroken theme other than the stored one is the
  theme of the request; a key that is not a key, a missing or broken theme is ignored (the stored theme or the
  built-in views are used) and dropped from the session on the next visit to the themes page
  (`ThemePreview::forgetUnusable()`, which also drops a theme with a failure to boot recorded in the last day). A
  previewed theme that fails to boot mid-session leaves the page on the built-in views but still a preview: the strip
  says the theme could not be loaded (with "Stop preview", no "Activate"), `noindex` and `no-store`. The start
  action's refusal says "could not be loaded" only when `use()` failed in that request (`failedNow()`), else "not
  available". The strip names the theme as the admin does (`ThemePreview::name()`: a `theme::` line read as data, else
  the folder key). The admin's record form (`Themes::current()`) offers the previewed theme's
  templates while previewing (see "A template for one record").
- **Every public page under a preview** (`ThemeViews::response()`, the one place every record, list and home page is
  rendered, whether by a theme view or a built-in fallback; decided by `Themes::previewed()`) gets
  `PageMeta::setNoindex()` and `Cache-Control: no-store`; a theme's error page under a preview gets `no-store` too (it
  is `noindex` already).
- **The strip** `hata::partials.site.theme-preview-strip` (`data-test="theme-preview-strip"`): "You are previewing
  the theme …" with "Stop preview" (a plain form, `DELETE`, with the CSRF token: public pages have no Livewire) and
  "Activate" (a link to the themes page's confirmation). It renders nothing unless `Themes::previewing()` names a
  theme. Styled inline, since a theme brings its own CSS. Hata's built-in layout includes it above everything; **a
  theme's own layout includes it as the first thing in its `<body>`**:
  `@include('hata::partials.site.theme-preview-strip')` (the starter of `hata:theme` does).
- **Everyone else pays nothing**: a guest (no session cookie) gets the stored theme, no strip, no `no-store`, and a
  cookieless 404 still starts no session and sets no cookie; a signed-in user without `themes.manage` whose session
  holds a key (forged or left over) gets the stored theme.

## `hata:theme`

`php artisan hata:theme <key> [--name="My Site"]` (`Hata\Console\Commands\MakeTheme`) writes a working starter theme
into `config('hata.themes.path')/<key>` from `stubs/theme/**` (each stub's name minus `.stub`; ASCII names,
`PackageFilesTest`). It is the only way Hata writes into `themes/`.

- **Refuses**, writing nothing: a key that is not a key (`ThemeRepository::isKey()`: `Bad_Key`, `Nyam`, `..`,
  `a/b`, `a--b`) or that does not start with a letter (`2024`, `1st-theme`: the starter has `src/Theme.php`, and a
  namespace cannot start with a digit), and a folder (or file, or link) that already exists.
- **Writes atomically**: everything goes into a dot-led sibling folder (`themes/.<key>-tmp-<random>`, never listed,
  since it is not a key), renamed to `themes/<key>` at the end; on any failure (a write, the rename, a folder that
  appeared meanwhile) the temporary folder is deleted and the command fails with the reason, so a failed run leaves
  nothing that blocks a retry. Every write checks its result.
- **Writes** the manifest (`name` from `--name`, else the key in title case, written with `var_export`; `class`
  `Themes\<StudlyKey>\Theme`; the template `wide` for every type; the positions `header` and `footer`; the settings
  below), `src/Theme.php` (namespace
  `Themes\<StudlyKey>`, an empty class with a commented example of a method for its views), `layouts/main`, `home`, `entry`,
  `list`, `term`, `errors/404`, `templates/wide`, `partials/{header,footer,article,fields,record-card,pagination}`,
  `assets/css/theme.css`, and `lang/<code>/trans.php` (English) for every content language of the site plus
  `app.fallback_locale`, the folder named exactly by the code (`pt-br`), which is the locale the translator is given
  (the admin reads the settings' labels in the interface language, then the fallback). Only the
  PHP stubs carry placeholders (`__THEME_NAME__`, `__THEME_NAMESPACE__`); Blade and CSS are copied as they are.
- **Prints** the next steps: open Admin > Themes, preview or activate it, its settings, and `hata:themes-link` (optional).

The starter (plain Blade and CSS, no build step, no Livewire, Flux or admin JavaScript; a test asserts no `wire:` or
`flux:` in what it writes):

- **Settings**, in two tabs: `look` (`theme::trans.tabs.look`, icon `swatch`) with `scheme` (`Select`: `light`,
  `dark`) and `accent` (`ColorPicker`; the layout uses `#0f766e` when not set or not `#rrggbb`), and `footer`
  (`theme::trans.tabs.footer`, icon `bars-3-bottom-left`) with `footer_text` (`Textarea`, `translatable()`); labels
  `theme::trans.settings.*`. The layout prints
  `data-scheme` on `<html>` and `--accent` / `--on-accent` (dark or white text by the accent's brightness) in a
  `<style>`; `theme.css` holds the palettes of both schemes.
- **Layout**: `@hataHead`, Hata's favicons, `theme_asset('css/theme.css')`, then in `<body>` first
  `hata::partials.site.theme-preview-strip`, the `strip` section (Hata's `preview-strip` on records and terms,
  `home-hint` on the home without a home record), a skip link, the header (the site logo for the scheme, else the site's
  name; `hata::partials.site.language-switcher`, styled by the theme's CSS; Hata's strips by their stable classes),
  `main` (the reading column, or the wide one with `@section('width', 'wide')`) and the footer (`footer_text` in the
  page's language, else a copyright line).
- **Positions** `header` and `footer` (labels `theme::trans.positions.*`, "Header" and "Footer"). The header partial
  prints `@hataBlocks('header')` between the brand and the language switcher, the footer partial
  `@hataBlocks('footer')` before its text, each in a wrapper (`site-header__blocks`, `site-footer__blocks`) written on
  one line so that it is empty, and hidden by `:empty`, while nothing is placed: a fresh starter looks as it did
  without blocks. The starter has no `blocks/` views of its own: Hata's default views draw the blocks, and `theme.css`
  styles their stable classes (a menu as one row with submenus on hover and focus in the header, as a column in the
  footer; contacts and slides as plain lists). The layout's comment says how to add `blocks/<type>.blade.php`.
- **Pages**: `entry`, `templates/wide` and `home` with the home record (`$record`) include `partials/article` (title, date for a
  flat type, excerpt, image, body, `partials/fields`, galleries, terms); `partials/fields` lists the type's fields
  (`$type->fields()` with `$entry->fieldValue()`, skipping `MediaFile` and `Gallery` and empty values) as a definition
  list, by kind (Toggle yes/no, Select its option label, DatePicker `LL` (a malformed stored date as it is), ColorPicker a
  swatch, RichEditor through `BodyRenderer`, Textarea with line breaks), a field without a translated label shown by its name in
  words; `list` and `term` show `partials/record-card` cards and `partials/pagination` (newer / older); `errors/404`
  sets the head's title. `ThemeViews::coverage()` of the starter is all true.
- **Cost**: the starter adds no query of its own beyond what its fields ask for (a shared field reads the record's
  group, as `fieldValue()` does anywhere; a rich text field with images runs the renderer's one query).

## Writing a theme

A theme is views and CSS. It carries almost no PHP, because Hata hands every view what it prints, ready. The demo's
`waiz` theme is the worked example: one class of about eighty lines, all of it the catalog it builds from pages.

**Views hold markup only.** A Blade view prints variables, loops and branches on them, includes partials and prints
positions (`@hataBlocks('key')`). It does not validate, parse, query or build arrays:

- no `@php` blocks, no `@use`, no class lists kept in PHP variables;
- text with line breaks is printed with `{{ }}` inside an element styled `white-space: pre-line`, never
  `{!! nl2br(e(...)) !!}`;
- a wrapper that must vanish when it has nothing inside is hidden in CSS (`.main-nav:not(:has(.main-menu__item))`),
  not by a check around it;
- a view over a screen long is split into partials named by what they are (`partials/quote-panel`).

**Hata hands the data over ready.** Before writing PHP in a theme, look here:

| A view needs | It prints |
|---|---|
| a record's date in words | `$entry->publishedOn()` |
| breadcrumbs | `$entry->breadcrumbs()` |
| a record's own fields | `$entry->displayFields()` ([content](content.md), "What a record hands a view") |
| the language switcher | `@hataLanguages`, which has no look of its own: styled by its `hata-languages-*` classes or by the classes a call gives each part, `@hataLanguages(['current' => '…', 'list' => '…', 'link' => '…'])` ([languages](languages.md)); `ContentLocales::switcher()` only for markup of the theme's own |
| the page's language for `<html>` | `content_language()->hreflang()` and `->direction()` |
| a block's values | `$fields` in its view: contacts checked, slides without empty ones, menu items with `current` and `active` ([blocks](blocks.md), "The variables contract") |
| every field of a content record ready to print (a file its `Media`, a link its `url` and `label`, rows arrays) | `$entry->publicFields()`, called once in the type's `publicViewData()`: one query for the files, one for the links |
| one block's values in several places | `block_fields('position')` |
| a theme setting | `theme('name')` or `$theme->setting('name')` |
| data only this theme has | `$theme->method()`, a public method of its `src/Theme.php` |
| the CSS and JS built by Vite | `theme_vite('resources/css/theme.css', 'resources/js/theme.js')` |
| the latest records of a type, the records of a template | `records('posts', limit: 3)`, `records('pages', template: 'section', top: true)` |
| a resource's records, the newest, those under a record | `resource_records('equipment', 6)`, `resource_records('equipment', 6, latest: true)`, `resource_records('equipment', under: $category)` ([resources](resources.md), "Public pages: the sitemap and `resource_records()`") |
| the pages under a record, the page above it | `$entry->subpages()`, `$entry->parentPage()` |
| a type's label and the address of its list, the home page | `content_type('posts')?->publicListLabel()`, `list_url('posts')`, `home_url()` |
| the site's name in the page's language | `site_name()` |
| a field of the whole site (contacts, opening hours, a file), declared by the site | `global_field('phones')`, with a fallback `global_field('phones', '…')` ([global-fields](global-fields.md)) |
| the address of a public form, by its key, for your own form's `action` | `hata_form_url('contact')`, empty while the site's forms are off ([inbox](inbox.md)) |
| what record a form is about, so its messages are shown on the record in the admin | `@hataFormRecord($record)` inside the `<form>` ([inbox](inbox.md), "A message about a record") |
| "Cookie settings", so a visitor may change their answer | `@hataConsent('classes')` in the footer; the banner is `hata::site.consent` or the theme's `consent.blade.php` (gets `$text`, `$privacyUrl`), its colours `--hata-consent-*` ([analytics](analytics.md)) |
| a part of the site its owner may switch off | `@hataFeature('cart') … @else … @endhataFeature`, `hata_feature('cart')` ([features](features.md)) |

When a view needs something every theme would need and it is not in this table, it is added to Hata, not written into
the theme.

**Blocks are the content, the theme is the look.** Menus, contacts, sliders and footer columns are blocks an editor
fills in; theme settings hold only what is about the look (a colour, a footer line).

- A position is printed where its blocks belong: `@hataBlocks('menu')` inside the header's `<nav>`,
  `@hataBlocks('footer')` inside the footer's grid.
- The position decides a block's look, and the file name says which: `blocks/menu/menu.blade.php` draws the menus
  placed in the position `menu`, `blocks/menu.blade.php` a menu anywhere else. No view chooses between looks.

**Other records in a view.** What a page shows beside its own record comes from Hata (the scoped
`Hata\Support\Content\PublicRecords`), never from a query of the theme: `records(string $type, ?int $limit = null,
?string $template = null, bool $top = false, ?bool $newest = null)` gives the public records of a type in the page's
language with their image loaded (`template` keeps the records given that template, `top` those without a parent; newest
first for a flat type and by address for a hierarchical one unless `newest` says otherwise; at most `PublicRecords::MAX`
= 200, also without a limit; empty for a type that is not registered or is switched off), `Entry::subpages()` the public
records directly under a record in its language, by address (empty for a flat type), and `Entry::parentPage()` the
public record above it (null at the top or under a draft). A record its type's own `getPublicEloquentQuery()` leaves out
is in none of them. Each costs one query (plus one for the images when any record
has one) and is remembered for the request by its arguments, so a view that asks twice (`isNotEmpty()`, then the loop)
pays once; a page that calls none of them pays nothing. `content_type('posts')` is the type when it is switched on (else
null), `list_url('posts')` the address of its list, or of a resource's, in the page's language (null without one) and `home_url()` the home
page's. Tests: `tests/Feature/Content/PublicRecordsTest.php`.

`resource_records(string $key, ?int $limit = null, ?Model $under = null, bool $latest = false)` gives a resource's public records in the
page's language (`getPublicEloquentQuery()`, those with an address, in the resource's `defaultSort()`, at most 200),
each with its picture as `$record->publicImage`, and `$record->publicUrl()` its address (no query); `under:` keeps those
filed under a record (a category's items, a section's subsections); `latest: true` the newest first
(`resource_records('equipment', 6, latest: true)`: by `published_at` for a `Publishable` model, else `created_at`, the
key breaking ties). Two queries (the records and the pictures),
remembered for the request (`Hata\Support\Resources\PublicResourceRecords`). Tests:
`tests/Feature/Themes/ResourceRecordsHelperTest.php`.

**PHP is only what is the theme's own, in one class.** A theme that shows more than Hata hands over (a figure worked
out from its settings, a page found by a rule of its own) writes a public method for it in its `src/Theme.php`,
and any of its views calls it as `$theme->contactsUrl()`. Nothing is registered: no `boot()`, no view composers, no
shared variables. A query runs only when a view that prints its result is drawn; a method a view calls more than once
keeps its answer in a property. Most themes have no methods at all.

**Repeated markup is a Blade component.** A file in the theme's `components/` is an anonymous component under the
`theme` name: `components/icon.blade.php` is `<x-theme::icon name="phone" />`, with `@props` and `$attributes` as in
any Laravel app. Use one for a small piece printed in many places with different values; a larger part of a page
stays a partial (`@include('theme::partials.footer')`).

**CSS is named components.** With Tailwind, utilities are composed in the stylesheet (`@apply`), one file per area
(`components/header.css`, `components/cards.css`), under names of the form `block__part--variant`; a view's `class`
attribute holds one to three such names. Shared pieces applied by other components are declared with `@utility`. A
colour that follows a setting is one CSS variable printed by the layout; its shades are worked out in CSS
(`color-mix()`, relative colours), not in PHP.

**Icons are one SVG sprite** in `assets/`, printed by one component (`<use href="{{ theme_asset('icons.svg') }}#{{ $name }}"/>`), not paths in PHP.

**JavaScript is small ES modules**, one per behaviour (`menu.js`, `hero-slider.js`), each exporting one function the
entry file calls; every feature works without them.

**These are recommendations, not limits** (the user's ruling, 2026-12-03: "Ми повинні дозволяти все в темах"). A theme
is the site developer's code: its own CSS, Bootstrap or any CSS framework, any JavaScript, Alpine, Vue or React
components mounted on elements, the site's Livewire components and the theme's own are all allowed, with files in `assets/` or built by
the site's Vite. Only Hata's own starter and built-in pages stay without Livewire, Flux and scripts. A JSON API for
Vue or React front ends is not built yet.

**A theme's own Livewire components** live in its `livewire/` folder (single-file components, as
`make:livewire --sfc` writes them) and are named `theme::…`: `<livewire:theme::contact-form />`. The folder is
registered as Livewire's `theme` namespace when the theme is put in use, so the components go and come with the theme
and a previewed theme uses its own. Livewire's update request is no public page, so the middleware
`Hata\Http\Middleware\UseThemeForLivewire` (the `web` group, after the session) puts the request's theme in use when
the body names a `theme::` component; every other request pays one route-name check and a page without a component
loads no Livewire script. A component's view is not a `theme::` view: it gets no `$theme` and uses the helpers
(`theme()`, `theme('setting')`, `records()`). Tests: `ThemeLivewireTest`.

**No comments in the theme.** Names carry the meaning; PHP keeps only the type annotations static analysis needs. The
rules live here, not in the theme's files.

**The IDE must be clean.** PhpStorm's Blade parser breaks on `@use('Some\Class')` and on a directive split across the
lines of a tag, and then marks the whole file; keep each directive on one line.

## Cost per request

- **A public page** (a record, a term, a list, the home page): the active key and the theme's settings come from the
  rows `SiteSettings::stored()` already holds, so **no query**; no folder is scanned (the path is `themes/<key>`); the
  manifest of the theme in use is one `require` (opcache holds it); the chain is at most four `view()->exists()` per
  page, remembered for the request, each missing step up to four `file_exists` (one per view extension) and a caught
  exception; compiled views are cached as any Blade view. Putting the theme in use runs its
  `functions.php` and `boot()`, whatever they cost; a composer registered in `boot()` runs only when its view is drawn.
  The page-view query bound of decisions 59 and 76 is unchanged: tests assert that a record page and a guest 404 make
  exactly as many queries with a theme as without one, for a theme whose views print no position (with a block placed
  and its type on).
- **Blocks**: a page whose layout prints a position costs one query for all the theme's positions, and at most one
  each for the shown blocks' links, files and the record's ancestors (see [Blocks](blocks.md), "Cost per request").
  An error page drawn by the theme, a guest 404 included, is such a page when its layout prints positions: at most
  three queries more than without a theme (blocks, links, files), exactly one with only a text block (asserted).
- **Builder blocks** (`@hataBuilder`): no query for a record without the field or without blocks; else **one** for
  the files of all the field's blocks (none when no block holds one) and, only when a block holds a `Link`, one for the
  content records the links lead to and one per linked resource; never a query per block (asserted: 0 and 1). Each
  kind's view is found with at most two `view()->exists()`, remembered for the request.
- **A theme's own queries** are its own: a shared field (`fieldValue()` reads the record's group) or a rich text
  field with images (the renderer's one query) costs the starter one query each, as anywhere.
- **A public 404**: the exclusion checks are constant time (no route list is read); the theme is decided only for a
  public address (a missing static file never decides it), and a cookieless 404 starts no session.
- **A broken active theme**: one cache read per public request (the failure record), no write until the reason
  changes or the record expires a day later.
- **An asset through the route**: no session, no cookie, no query, no theme booted; one manifest read and a few
  `stat`s. With the link, PHP is not called.
- **A guest during someone's preview**: nothing; the session is read only when its cookie came with the request.
- **Without a theme**: one read of the stored settings already in memory; every chain is its last step.
- **The admin**: the record form reads the manifest only (`Themes::current()`); the themes page reads every manifest
  and lists each theme's folder, on that page only.

## Theme independence

The user's requirement (2026-11-30): "кожна тема має бути незалежною від іншої. щоб при видаленні однієї не ламалася
інша". Every theme is self-contained; deleting any theme folder, active or not, never breaks another theme or the
site. Each piece guarantees it:

- **Views and strings.** A chain never falls back to another theme: its last step is always Hata's built-in view. The
  `theme` view and translation namespaces point only at the theme in use. There are no parent or child themes.
- **Code.** Listing themes and computing coverage `require` each manifest in its own guard and look at files; they
  never load another theme's `functions.php`, `src/` or class. At most one theme's code is put in use per request
  (Activate and Preview refuse when another theme's code is already loaded), and each theme's classes are autoloaded
  from its own `Themes\<StudlyKey>\` namespace only. A theme's `functions.php` declares `namespace
  Themes\<StudlyKey>;` (the starter writes classes only, in that namespace), so two themes, or two copies of one,
  never declare one global function twice.
- **Deleting the active theme.** The site uses the built-in views at once (no error, the stored key is inert); the
  themes page says the active theme is missing, and every other theme stays listed and activatable.
- **Deleting an inactive theme.** Nothing reads it: it simply leaves the list.
- **Its settings row** (`theme.<key>`) stays in `settings` and is never read for another theme; its media usages are
  labelled with the raw key ("Theme setting: nyam.hero_image"), and deleting such a file still empties the value.
- **Its links.** `hata:themes-link` removes a `public/themes/<key>` link whose theme is gone; the asset route answers 404
  for a deleted theme.
- **A preview session** naming a deleted theme is ignored and dropped on the next visit to the themes page.
- **Block placements** belong to no theme: a position key the theme in use does not declare is drawn nowhere and kept;
  the blocks themselves are content records, never theme data.
- **Block views** are found in the theme in use (`theme::blocks.<type>`), then in Hata, never in another theme.
- **Per-record template keys** belong to no theme: a key the theme in use lacks is skipped at render and kept on save.
- **Vite.** A theme's inputs are listed in the site's `vite.config.js` only while they exist (see "Building with
  Vite").

**The rule for theme authors:** a theme refers only to its own files (`theme::…`, `theme_asset()`, its own
`Themes\<StudlyKey>\` classes) and to Hata's (`hata::…`, Hata's classes and helpers), never to another theme's views,
assets, classes or settings; it keeps its functions in its namespace; and a build input of a theme is guarded so that
removing the theme does not break the site's build. Two themes that should share markup each carry a copy.

## Known limits

- **What PHP cannot catch** is outside the guard: a compile-time fatal in a theme's file, a function declared twice,
  `exit`. What a failed `functions.php` or partly run `boot()` registered stays registered for the request.
- **A failure record is cleared by a successful activation or preview start only**, not by every healthy request (that
  would write to the cache on each public page). After fixing an active theme whose boot failed, its card shows the
  old reason for up to a day unless the admin activates or previews it again.
- **With `CACHE_STORE=array`** the once-a-day log line is once per request, and the themes page never sees a failure
  recorded by a public request: nothing outlives the request.
- **Octane** (not supported nor tested; Hata targets PHP-FPM): Livewire keeps a static "a component rendered in this
  request" flag, which on a long-lived worker could carry over from an admin request and make Livewire inject its
  assets into a public page that follows. The suite resets it with `Livewire::flushState()`; under FPM it never
  outlives the request.
- **A theme's error page** is drawn only for a public address; a miss under a reserved first segment (`/media/…`,
  `/settings/…`) or of a static file shows Laravel's own page. `message` for other statuses than 404 and 500 may be
  internal text. A server error is themed only while `app.debug` is off.
- **A link's residual risk** (hard links; see "Assets") and the need to re-run `hata:themes-link` after a deploy or build.
- **One theme's strings in one request**: the translator keeps loaded groups, so if two themes' `theme::` strings
  were read in one request (only possible in an admin request that activates a candidate), the first's lines would
  stay. The admin redirects right after a candidate's boot, so nothing renders them.
- **Template labels** in the record form are printed as written (not translated).
