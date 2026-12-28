# Content

> The admin address is `config('hata.panel.path')` (env `HATA_PANEL_PATH`, default `admin`); `/admin` in this spec stands for it. Route names stay `admin.*`.

Content types (pages, posts) with their extra fields, and taxonomies (categories, tags), which are content types too.
This spec covers the registry, the record tables and models, the slug and path rules, the body sanitizer, the save
actions, the trash, the admin list, the record form and the public pages. A short how-to for developers (adding a
type, fields, a taxonomy) is in `docs/installing.md`, section "Content types". Design: `docs/superpowers/specs/2026-11-14-content-types-design.md`.

## Content types

`Hata\Content\ContentType` is the base of one kind of content. It extends `Hata\Resources\Resource` (kind
`ResourceKind::Content`, release 6a): its admin form is the resource form (`ResourceFormPage`, below), its model is
`Entry` (`getModel()`; `newModel()` is an `Entry` of the type, `getEloquentQuery()` the type's records), a public
resource of the shared `entries` table (6b: `publicAddress()`, `addressScope()`, `ownsRecord()`, `pathIndex()`, "Slugs,
paths and redirects"), its tree relation `parent`, and `can()` goes through `EntryPolicy`, so a site's gate rules apply.
The site-facing names are Filament's (decision 94). A type is a small class:

| Method | Meaning |
|---|---|
| `key()` (required: a class without it is refused by `ContentTypes::register()` with a `LogicException`) | the stored type name, the admin address segment and the permission group (`pages`) |
| `translationPrefix()` | where the type's lines live: `''` for a site's type (`hata_content.types.<key>.*` in the site's own `lang/<locale>/hata_content.php`), `'hata::'` for the kit's types (the four content types and the four block types), a module's namespace (`'shop::'`) for a module's; every label below and the type's permission labels are read through `translationGroup($file)`: `hata_content`/`hata_permissions` for the empty prefix, `<prefix>content`/`<prefix>permissions` otherwise |
| `modelLabel()`, `pluralModelLabel()` | translated names, from `{translationGroup('content')}.types.<key>.label` / `.plural` by default (`hata_content.types.<key>.label` for a site's type) |
| `navigationIcon()` | icon name for navigation |
| `hierarchical()` | records form a tree with a parent and a path |
| `base($locale)` | first address segment of the type in a language, or null for the root; must be one slug in the slug format (`assertValidBase()`) |
| `routable()` | whether the type's records have public addresses: true by default, false (final) for a block type (`BlockType`, [blocks](blocks.md)), which the router, the sitemap, the public lists, the content dashboard widget and the Content group of the admin menu leave out |
| `fields()` | the extra fields (none by default), plain or laid out in `Section`s and `Tabs` ("Layout of a type's fields" below); `field($name)` (in containers too); `valueFields()` (the fields that hold a value, every `Placeholder` left out), and on it `sharedFields()`, `localFields()` and `searchableFields()`; `localFormFields()` (what the form draws per translation, `Info` included). These read the fields walked out of `fields()` once per type instance and interface language (`Entry::fieldValue()` on every record costs no rebuild); `form()` builds fresh copies |
| `description()` | the line under the admin list's heading, from `{translationGroup('content')}.types.<key>.description` |
| `createLabel()` | the list's "Create" button ("Create page"), from `{translationGroup('content')}.types.<key>.create` |
| `newLabel()` | the heading of a new record's form ("New page"), from `{translationGroup('content')}.types.<key>.new`, else `createLabel()` |
| `required()` | true for a type the site cannot do without (pages): it has no switch in Site settings → Content types |
| `schemaType()` | what a record is for search engines: null (nothing), or `Article`, `NewsArticle`, `BlogPosting` (Hata's posts); see "Structured data" |
| `taxonomyOf()` | the keys of the types this type is a taxonomy of (`['posts']`); empty for an ordinary type. `isTaxonomy()` tells whether it names any |
| `hasListFilter()` | for a taxonomy: whether the list of its types has a filter by its terms (true by default) |
| `without()` (protected, default `[]`) | the parts of the common form the type does not use: `body`, `image`, `publication`, `author`, `excerpt`, `seo` (a site's type returns e.g. `['author', 'excerpt']`; `hata:content-type` writes an empty one with the list) |
| `supports($feature)` | whether a record has a part: not in `without()`; for a taxonomy only `excerpt` and `seo` (a term is a name, an address and a description) and only when not in `without()`. A subclass that overrode `supports()` should return its list from `without()` instead |
| `bodyEditor(RichEditor $editor)` / `bodyButtons()` | the body's editor: a type returns the `RichEditor::make('body')` it is given with the buttons it wants (`return $editor->disableToolbarButtons(['table', 'video']);`), unchanged by default (every button); `bodyButtons()` is its `allowedButtons()`, the set the save cleans the body with (a block type's body too) |
| `template(Model $record)` | the key of the theme template a record (a term, the home record) is drawn with, chosen in code: null by default; a key whose `templates/<key>.blade.php` (the home record: `home/<key>.blade.php`) the theme in use has heads the record's chain, before the editor's choice (the code wins), with no manifest entry needed; a missing file falls back to the editor's choice, then the type's chain. Gets the loaded record, no query (`docs/specs/themes.md`, "Choosing the template") |
| `perPage()` | admin list page size, 20 by default |
| `maxContentWidth()`, `contentAlignment()` | the width (`'full'`, `'3xl'` … `'7xl'`, `'screen-2xl'`) and the alignment (`'left'`, `'center'`) of the type's admin list and form; null (the default) takes the panel's `hata.panel.max_content_width`/`content_alignment`, else the list full and the form `7xl`, aligned left; `contentWidth()` (final) resolves them, under the browser key `content.<type>`, or `blocks` for a block type's forms, the Blocks list's ([admin-extensions](admin-extensions.md), "Content width and alignment") |
| `permission($action)` | `"{key}.{action}"` |
| `form()` | the resource form of the type, built from the parts above (title, body, excerpt, a "Details" section of `localFields()` named `fields.<name>`, the SEO section; in the side column a section per taxonomy with its `Terms` field, "For all languages" with `sharedFields()` named `shared.<name>`, the image, "Attributes" with the parent and the template). A type may override it like any resource's form; the Address, Publication, Language and author parts are the page's own cards |
| `assertValidBase($locale)` | throws `InvalidArgumentException` when `base($locale)` is neither null nor one segment matching `PublicSlug::FORMAT` (`blog/news`, `/blog`, `Blog` and `''` are refused): `Entry::url()` would build an address the content route never matches |

`Hata\Support\Content\ContentTypes` (singleton) holds the registered types: `register()`, `all()`, `find()`,
`get()` (throws on an unknown key), `active()`, `routable()` (the active types with public addresses, a list),
`blocks()` (the active block types, a list) and `pattern()`, an alternation of the keys for route constraints (it
matches nothing while no type is registered). Keys follow the permission segment format. `register()` refuses
(`InvalidArgumentException`) a key that is already registered, a key that is already a permission group of another
part of the admin (a resource's, a Hata page's, `users`), whose permissions it would share, a translatable field, a
shared field that cannot be shared and a `Placeholder` that shows nothing. A module that registers a permission group
of its type's key before the type would be refused: register the type first. The bases are not checked there: `assertValidBases()` checks
every registered type's base in every language of the catalogue (about 130 `base()` calls per type), which would be
paid on every request, since the registry is built on each one; a wrong base is a developer's mistake that
`hata:content-type` (its own checks), `hata:content-check` and a test over the site's `config/hata.php` catch.
`register()` also
registers the type's permission actions (`ContentType::permissionActions()`: `view`, `create`, `edit` and `delete`,
`ContentTypes::ACTIONS`, unless the type declares fewer, as `HomeType` does) with `PermissionRegistry`, so a type
registered at any time (a module's, or a test's) is seen by `hata:permissions-sync` and the role matrix, with no row
for an action it does not have. It refuses the key `home` for any type but a `HomeType` ("The home page type").

A module registers its type from its provider's `register()` (for example
`$this->app->afterResolving(ContentTypes::class, fn (ContentTypes $types) => $types->register(new PostsType))`), not
from `boot()`: the admin routes' `{type}` pattern (`pattern()`) is built when the routes load, which can happen before
another provider boots, and a type registered after that has no admin pages (and the route cache keeps the pattern it
was built with).

`Hata\Providers\ContentServiceProvider` binds the singleton and registers the classes listed in `config/hata.php`
→ `types`, in that order (each made by the container): `PagesType` (key `pages`, hierarchical, no base, no fields) and
`PostsType` (key `posts`, flat, base `posts` in every language, one field: `Gallery::make('gallery')`, per language)
in the kit. The list holds class names only, so the config cache keeps it and a request pays nothing for it; a type's
definition stays a class, because fields are objects and `base()` may need logic. Its `boot()` builds the registry,
so the kit's types have registered their permissions before anything reads them. A config cache built before the
list existed has no `types` key; the provider then registers `PagesType` alone instead of nothing. Publishing and
restoring need `edit`; trashing and deleting for good need `delete`. The `editor` role gets the four `pages.*` and the four `posts.*`
permissions, and `home.view` and `home.edit`, by default; `admin` gets them through `*`. After the types, the provider
registers the home page's type, `config('hata.content.home')` ("The home page type").

### The home page type

`Hata\Content\Types\HomeType` (key `home`, `HomeType::KEY`) is the site's home page: one record per content language,
the records one group of translations (`entry_groups`), edited in the admin and drawn at `/` (the public chain is in
"The home page" below). It is registered from `config('hata.content.home')`: `HomeType::class` by default, a subclass
(the site's, `php artisan hata:home` writes `app/Hata/HomeType.php` with sectioned example fields and names it there),
or null to switch it off (no type, no permissions, no menu item, and `home` is not in the admin route's pattern). It is
not listed in `content.types`; a class that is not a `HomeType` there is an `InvalidArgumentException`, and so is a
site's own type keyed `home` (`ContentTypes::register()`). `ContentTypes::home()` returns it (in memory), or null.

- **No address of its own**: `routable()` is false (`publicAddress()` null, no base, slug field, Address card or
  parent). A home record's address is the home address of its language: `Entry::url()`/`publicUrl()`,
  `Resources::urlOf()`/`publicUrl()` and a `ResourceRecord`'s `publicUrl()` answer with `HomeType::recordUrl()`
  (`ContentLocales::route('home', [], $locale)`, in any state; `/` also where the site's own route draws it), so a
  theme's `$record->url()`, a `PublicPageResolved` listener or a `publicMeta()` hook on `/` never throws; "View on
  site" (`getPublicUrl()`) stays the stricter one (public, active language, drawn by Hata). It is in none of `routable()`/`registeredRoutable()`'s consumers: the resources' public source, the
  sitemap's record lines, the link pickers and `LinkTargets`, the menus, the dashboard's content widget. Its form keeps
  a Template select (`hasTemplates()` true) listing the theme's `home/<key>.blade.php` files (`templateOptions()`).
  `unpublishedTemplate(string $locale): ?string` (null by default) names `home/unpublished/<key>.blade.php` for a
  language whose home is not public ("The home page"). Its records store the type's key as `slug` and `path` (the columns
  are required), so the `(type, locale, path)` index holds one home per language in the database too.
- **Common form**: title (required), body, excerpt, SEO, image, publication (status, date, author), template and its
  own `fields()` (any layout, as any type's); `without()` works as on any type.
- **Permissions**: `permissionActions()` is `['view', 'edit']`, so `home.view` and `home.edit` only (`hata::permissions`
  `groups.home`, `items.home.*`). `can('create')` is `edit` (creating a language's home is an edit of the home, and
  `permission('create')` names `home.edit`, so the authors offered are those who may edit it); `can('delete')`,
  `restore` and `forceDelete` are false, for a super-admin too.
- **No delete, no trash**: no Delete on the form, the row or a bulk action (`can('delete')` false), and
  `deletionDenial()` always answers `content.form.home_undeletable`. `removesRecords()` is false, so the Gate refuses
  `delete`, `forceDelete` and `restore` on a home entry for everyone, a super-admin too (a `Gate::before` registered
  ahead of the super-admin one, in memory). A language's home is hidden by making it a draft.
- **One record per language**: `beforeCreate()` takes the cache lock `HomeType::CREATE_LOCK` (there may be no row to
  lock for a first home; waits `$lockWaitSeconds`, 5, else `content.form.home_busy` on `locale`) and locks the type's
  rows (one query, the trash counted), both held to the save's end; refuses a language that has one
  (`ValidationException` on `locale`, `content.form.home_exists`), and joins a new record that has no group to the
  type's group (then touched after the create, as a new translation's is).
- **One group**: `allowsTranslationRegrouping()` is false ([resources](resources.md)): the language card offers no
  Unlink, Choose or language move, and `UnlinkTranslation`, `LinkTranslation` and a move in `SaveRecord` are refused
  (`resources.translations.fixed`).
- **Admin**: the menu item "Home page" (`hata::content.types.home.plural`, icon `home`, first in the content group,
  order `navigationSort()` 50, with `home.view`, or `edit`). The type's list address (`admin.content.index`,
  `?locale=<code>`, else the list's language filter, else the default content language) answers with the form, never a
  list (`getListRedirectUrl()`, one query): the language's record → its edit page; none → the create page of that
  language, with `?from=` a record of the group when there is one (the "add a translation" page), so nothing is
  written on GET and the record exists after the first Save. A user who may not create (`home.view` only) goes to
  another language's record instead (read-only), or, with no home yet, to the dashboard with the toast
  `content.form.home_missing`. The form has no back link (`formBackLabel()` null) and is
  headed "Home page" (`getRecordTitle()`); saving stays on the page. It is not in Site settings → Content types (no
  switch: it is on while configured; `required()` is true).
- Registries: `content.home` like any `content.<key>` (form cards; columns and list actions are moot).

### Taxonomies

A taxonomy (categories, tags) is a content type whose `taxonomyOf()` names the types it belongs to (decision 70).
To add one: generate a type with `hata:content-type` (or write the class by the shape of `CategoriesType`), add
`taxonomyOf()` returning the keys of its types, translate its lines and run `hata:permissions-sync`; nothing else is
registered anywhere, the form cards, the list column and filter, the menu item and the public term pages follow
from that method. Its records are **terms**: ordinary rows of `entries`, one per language with translations in a group, a slug, a
path, redirects and the trash like any record, so it has the same list and form pages, the same four permissions
(`categories.view|create|edit|delete`) and the same translation tools. What differs:

- `isTaxonomy()` is true and `supports('body'|'image'|'publication'|'author')` is false (`excerpt` and `seo` stay on): the form has the title, the
  address, the description (`excerpt`), the parent (a tree taxonomy), the language card and the SEO card; the list has
  no status tabs and columns and shows how many records are filed under each term (`withCount('termRecords')`).
- A term is always published: `SaveRecord` saves a record of any type without `supports('publication')` as
  published (`ContentType::beforeCreate()`), Publish and Unpublish refuse it (`SetRecordStatus`, an `AuthorizationException`), and creating one needs only `create`.
- It has no switch of its own: `ContentTypes::isActive()` is true while a type it belongs to is on. The sidebar lists it
  after that type, and Site settings → Content types names it under the type's row.
- A record of such a type is filed under terms **of its own language** (as in Polylang; the user's choice):
  `entry_terms` (`entry_id`, `term_id`, both rows of `entries`, cascade on delete; primary key on both and an index
  `term_id`, `entry_id`), `Entry::terms()` and, for a term, `Entry::termRecords()`. Trashed terms drop out of both
  through the soft-delete scope and come back when restored (saving a record keeps its links to trashed terms);
  deleting one for good removes its links.
- A term records are filed under keeps its language (`content.entry.locale_has_records`), since those records are
  of that language.
- `ContentTypes::taxonomiesOf($key)` gives a type's taxonomies. The kit has `CategoriesType` (tree, base
  `categories`) and `TagsType` (flat, base `tags`), both of `posts`.

**Saving terms.** The form's `Hata\Forms\Components\Terms` field of each taxonomy carries `data.terms_<key>` =
`{ids, new}`. It accepts only live records of that taxonomy in the record's language (else a
`data.terms_<key>` error, `content.entry.terms_invalid`) and new names for a flat taxonomy only. The save syncs the
links through the relationship and, for each name,
takes the live term with that name in the language (whatever the case) or makes one: published, in a group of its
own, with a free slug. Names are dropped for an actor without that taxonomy's `create`. No query for a type without
taxonomies. A new translation and a record moved to another language take the
translations of the record's terms in that language (`Entry::translationIds()`, two queries); terms without one are
left behind. The form remembers what was chosen in each language it has been in (`termsByLocale`), so switching the
language and back loses nothing; after a save on the edit page the form's terms are the stored ones and the typed
names are cleared.

### Switching a type off

A registered type can be switched off without removing it: Site settings → Content types (`SetContentTypeActive`,
`settings.edit`; decision 68). The keys that are off are the site setting `content_disabled_types` (config
`hata.content.disabled_types`), read at call time by `ContentTypes::disabledKeys()`, `isActive($key)` and `active()`
(`all()` still returns every registered type). A type whose `required()` returns true is always on (`PagesType`).

While a type is off: the sidebar leaves it out (`active()`), its admin pages answer 404 (the list, the create and the
edit page check `isActive()` in `mount()`), and `ContentRouter` looks only among the active routable types (`routable()`), so its public
addresses answer 404 like any miss. Everything else stays: the records, their translations, redirects and media
usages, the permissions (the role matrix keeps the group), the trash prune, and the type's base, which stays
reserved (`isReserved()` and `hata:content-check` use `all()`), so no page can take its address meanwhile. The media
library still names a record of such a type as a file's usage, without a link (`Entry::mediaUsageUrl()` is null).
Switching the type on brings everything back as it was. No extra query: the list is part of the settings every
request already loads.

### Adding a type

`php artisan hata:content-type Posts` (`Hata\Console\Commands\MakeContentType` over
`Hata\Support\Content\ContentTypeGenerator`) writes into the site: the class `app/Hata/ContentTypes/PostsType.php`
(namespace `App\Hata\ContentTypes`, no `translationPrefix()` override), the class name in the site's published
`config/hata.php` → `content.types` (with its `use` line; when the site has no published config it is published
first, with Hata's kit types in the list, because a published list replaces the default one as a whole), and the
type's lines in the site's `lang/<locale>/hata_content.php` (`types.<key>`: `label`, `plural`, `description`, `new`,
`create`) and `hata_permissions.php` (`groups.<key>`, `items.<key>.*`) for every locale of `hata.panel.interface_locales`
(a missing file is created). The lines are English in every language, built from the name, to be translated by the developer.

A field's label is `hata_content.fields.<name>` in the site's translations (`lang/<locale>/hata_content.php`) when it exists, else Hata's `hata::content.fields.<name>` (`Field::labelText()` tries the site's key first), so a site line relabels a field of any type, kit types included; `->label('key')` names a key explicitly.

| Input | Meaning |
|---|---|
| `name` | plural name (`Posts`, `CaseStudies`; a trailing `Type` is dropped); the class is `<Name>Type` |
| `--key=` | the type's key; the name in kebab case by default (`case-studies`) |
| `--base=` | first segment of the public address in every language; the key by default |
| `--tree` | hierarchical, like pages; flat by default |
| `--icon=` | the menu icon, `document-text` by default |
| `--block` | a block type (a class extending `BlockType`, with no `base()` or `hierarchical()`); refused with `--base` or `--tree` ([blocks](blocks.md)) |

The key and the labels come from the words of the name, split where a capital follows a lowercase letter or a
digit, so an acronym stays one word (`FAQs` → `faqs`); the default base is the key with hyphens for underscores.

It refuses, changing nothing: a cached config (the registered types may not be the file's; `config:clear` first), a
name that is no class name, a key outside the key format, already registered or already a permission group (`users`
would share the Users page's permissions), an existing class file, a base that is not one slug, is reserved
(`ReservedSlugs`), is the base of a registered type in some language or is the address of an existing top-level
record of a routable base-less type (trashed included; the router resolves a base first, so the record would stop opening),
and an icon the admin does not have (a Flux icon, its own or the project's in `resources/views/flux/icon`; the sidebar renders it on every admin page). The config
and language files are edited as text by the shape Pint gives them (a top-level `'section' => [` closed by `],`,
the `use` line placed in sorted order); a file of another shape, one whose imports already hold the class's short
name, or one that would no longer load with the new lines, is left as it was and its lines are printed to add by
hand. A file that already holds the type's lines (left from an earlier run or added by hand) is not touched. Any
other failure midway (a file that cannot be written) puts every changed file back and removes the class file. Afterwards: translate the
lines, run `hata:permissions-sync`, give the permissions to roles, and rebuild the config and route caches if they are
cached. The command only writes files; it runs no migration and writes nothing to the database.

`config/hata.php` → `hata.content.trash_days` (30): how long a trashed record is kept (the resources' `PruneRecordTrash`, block types included).

## Fields

A content type's extra fields are `Hata\Forms\Components\*` (`TextInput`, `Textarea`, `RichEditor`, `DatePicker`,
`Toggle`, `Select`, `MediaFile`, `Gallery`, `ColorPicker`, `Repeater`, `Builder`, `Link`, `MenuItems`, `Placeholder`; Filament's
names, decision 94), returned by `ContentType::fields()`. Each kind's methods, stored value, rules and where it may be
used, the common API (`make()`, `label()`, `helperText()`, `default()`, `placeholder()`, `required()`, `rules()`,
`searchable()`, `shared()`), the
hooks a field kind overrides and a site's own field kind are in [forms](forms.md); this section keeps what is the
content types' own. The values are stored in the record's JSON column `fields` (a `shared()` field, the same in every
language of a record group, in the record's JSON column `shared`, written to every record of the group on save). `translatable()` (a value per content language) is for theme
settings only: registering a content type with a translatable field throws an `InvalidArgumentException` naming the
field (see `docs/specs/themes.md`). So do `unique()` (only a resource checks its table), `disabled()` (a record's
fields are copied between translations, so keeping a disabled field's stored value needs a rule of its own, not
built), a `required()` closure (the form has no create or edit operation for it), `password()`/`confirmed()`,
`disableOptionWhen()` and `getSearchResultsUsing()`: `ContentTypes::register()` refuses them, inside sections and tabs
too, through `Field::problemIn(FormPlace::ContentType)` (decision 97), e.g. `The field [code] of the content type
[notes] uses unique(): only a resource's field may (it checks the resource's table). Remove unique().` What a
resource's field takes for its layout and its behaviour in the form a content type's field takes too: `aside()`,
`columnSpan()`, `hidden()`/`visible()`, `visibleJs()`/`hiddenJs()`, `afterStateUpdatedJs()`, the state hooks
(`afterStateHydrated()`, `live()` with `afterStateUpdated()`, `beforeStateDehydrated()`), `formatStateUsing()`,
`dehydrated()` and `dehydrateStateUsing()`: the type's form is a resource form saved by `SaveRecord`, so they run as on
a resource (a `hidden()` field is neither drawn nor written, so its stored value is kept; one `dehydrated(false)` is
not written either).

**Layout of a type's fields.** `fields()` may hold `Section`s (with `columns()`, `description()`, `aside()`,
`visibleJs()`), `Tabs` and any other container ([forms](forms.md), "Containers"), and plain fields among them:

```php
public function fields(): array
{
    return [
        Section::make('hata_content.types.shops.sections.contact')->columns(2)->schema([
            TextInput::make('phone'),
            TextInput::make('email')->visibleJs(<<<'JS'
                $get('phone') !== ''
                JS),
        ]),
        Tabs::make()->tabs([
            Tab::make('hata_content.types.shops.tabs.hours')->schema([Repeater::make('hours')->schema([...])]),
        ]),
        Section::make('hata_content.types.shops.sections.prices')->aside()->schema([
            TextInput::make('price')->numeric()->shared(),
        ]),
    ];
}
```

The placement in the default `form()` (`ContentType::ownsLayout()`): with **no container and no `aside()` field**
among the top-level items, exactly as before (the fields of each translation in the "Fields" card of the main column,
the `shared()` ones in the side "For all languages" card). With **any container or `aside()` field**, the type owns
the placement: its top-level items go, in order, into the main column after the body and the excerpt and before SEO,
those sent `aside()` into the side column after the taxonomies' cards and before the image; Hata adds no "Fields" or
"For all languages" card (a top-level plain field is drawn as the form draws a field between cards). The fields keep
their storage: each is renamed into its JSON column (`fields.<name>`, or `shared.<name>` for a `shared()` one) inside
its container too, so the Livewire state (`data.fields.phone`), the validation keys and errors (`data.fields.phone`)
and the search index are as for a plain field. **`$get` reads a type's own fields by the names it declares them**:
`$get('phone')`, in `visibleJs()`, `afterStateUpdatedJs()` (and its `$set`) and the server-side hooks' `Get`/`Set`,
is `data.fields.phone` (`price`, a shared one, is `data.shared.price`); any other name reads the form's root as
elsewhere (`$get('title')`, `$get('fields.phone')`). A type's own field named like a common one (`title`) is read as
the type's. The aliases hold only on the type's own fields and its sections, as the default `form()` lays them out:
Hata's common fields (title, body, SEO), a `Tab`, and a type that overrides `form()` and names `fields.phone` itself
read the root (`$get('fields.phone')`). A field may not be named `fields` or `shared` (refused at registration: the
raw path `$get('fields.phone')` must stay one), nor like a field of Hata's own content form, `ContentType::FORM_KEYS`
(`title`, `slug`, `body`, `excerpt`, `seo_title`, `seo_description`, `seo_preview`, `image_id`, `status`,
`published_at`, `author_id`, `template`, `parent_id`, `locale`) or a taxonomy's `terms_<key>` (`TERMS_PREFIX`), which
`$get()` in its fields could no longer reach (refused at registration, naming the list; a test holds the list equal to
`form()`). The aliases (`Hata\Forms\StatePath`) are code: no query, no request.
Block types are content types and take the same.

**Defaults.** A field's `default()` fills a new record's form (`Form::fill()`) and a repeater's new row; a new
translation copies its source instead, and an existing record shows what it stores.

**Searchable fields.** `searchable()` on a field (on a `Select`: `searchableInList()`) makes the admin list's search find a record by that field's value:
`TextInput::make('sku')->searchable()`. The value is kept in the record's `search_index` next to the title and the slug
(`Entry::searchIndexSource()`), so the search stays one `LIKE` on one column whatever a type adds, works the same on
SQLite, MySQL and PostgreSQL, and never queries the JSON `fields` column (decision 57). What a field adds is
`Field::searchText()`: text and numbers as they are, a `RichEditor` by its text without the markup, nothing for the
other kinds (toggle, file, gallery; a `Select` by its stored value, not its label, and only with
`searchableInList()`: a `Select`'s `searchable()` is its dropdown's search, decision 98); at most 1000 characters per
field (`Hata\Support\Search\IndexText::FIELD_LIMIT`) and 65,535 bytes in all, what MySQL's `text` holds. A type also searches the excerpt by returning `['excerpt']` from its protected
`searchable()` (the body is never indexed: it is too large). A shared field is in the index of every translation:
saving it in one refreshes the others (`Entry::refreshSearchIndex()`, which writes only the column and leaves
`updated_at` alone), and so does linking a record into another group. The index is written on save, so records
stored before a field became searchable are found by it only after their next save or after
`php artisan hata:content-reindex-search` (`ReindexContentSearch`: every record, trashed ones too, in chunks of 500,
writing only those whose index changed; safe to run again). Not built: search rules that add conditions to the
query (for a module's data in its own table). The maintenance page runs the reindex too ("Rebuild the search index", `MaintenanceAction::ReindexSearch`), for a hosting without a console.

The methods every field answers (`validationRules()`, `rulesAt()`, `toStorage()`, `toForm()`, `view()`,
`holdsValue()`, `canBeShared()`, `canSitIn()`, `usableInThemeSettings()`, `holdsLinks()`/`links()`,
`mediaIds()`/`holdsMedia()`/`withoutMedia()`) are listed in [forms](forms.md), "Making a field of your own". On a
content type's form: `rules()` is validated with the field's own rules (the resource form's `rulesAt("data.fields.<name>")`
for every field that holds a value); `unique()` and `disabled()` are refused (above); a field's view gets `$field`, `$model`
(`data.fields.<name>`, `data.shared.<name>`), `$readOnly`, `$images`, `$locale`, `$record` (null on a create form) and `$context`.

A rich text field follows the body's rules: the same allowlist on save, narrowed to its buttons (so it may be printed
unescaped), at most `RichEditor::MAX_BYTES` as sent (`content.entry.body_too_long`), and its images recorded as
usages (only files that exist, as for the body); see [forms](forms.md), "RichEditor".

**Placeholder** ([forms](forms.md), "Placeholder") holds no value: it has no place in `data.fields` and is never
stored, searched, shared or copied to a translation, whatever is posted; it is drawn in the "Details" card among the
fields that are not shared. A content type holding a `Placeholder` with neither `content()` nor `blade()` is refused
when it registers. Information in a card of its own, beside the form's fields, is an information card
([admin-extensions](admin-extensions.md), "Form cards").

**Relationship fields.** `Select::relationship()` and `Repeater::relationship()` belong to resources
([resources](resources.md)): a content type holding one is refused when it registers (`ContentTypes::register()`
throws, naming the field, the type and the kind). A content type links records through a taxonomy or a `Link` field.

**Repeater.** `Repeater::make('slides')->schema([MediaFile::make('image')->accept('image'), TextInput::make('title'),
…])->maxItems(20)` holds a list of rows, each with the values of the same sub-fields (the slides of a slider). It is stored
as `list<array<string, mixed>>` in the record's `fields`, each row's values through its sub-fields' `toStorage()`; the
JSON is never queried (decision 57). Rules (`rulesAt()`): the list is `array`, `list` and at most `maxItems` rows (50 by
default; `required()` asks for at least one), every row is an `array`, and each sub-field's rules apply in every row
(`fields.slides.*.title`), so an error is keyed by the row (`fields.slides.1.title`) and shows under that row's input.
`mediaIds()` collects the sub-fields' files of every row (usages recorded as `fields.<name>`); `withoutMedia()` lets
each media sub-field drop a deleted file in every row (a file emptied, a gallery item taken out), the other values
kept. A repeater is never shared: its rows belong to each translation; a new translation starts at the field's
default (`blankFor()`) or, as a copy, with a copy of them (`copyFor()`) that it then edits on its own; `ContentTypes::register()` throws for a shared one (generally: for any field
whose `canBeShared()` is false). `schema()` throws for a sub-field that is shared, translatable, named `_key`, declared
twice or that cannot sit in a row (`canSitIn(RowPlace::Row)`: another repeater, one level only; a tree, a placeholder,
a relationship field); a `RichEditor` may sit in a row (below). `searchable()` puts the rows' text into the record's
search index (`RowsField::searchText()`). A repeater is not a theme setting (`usableInThemeSettings()`: their page has no row
actions).

In the form each row carries `_key` (`RowsField::ROW_KEY`, a random key given by `toForm()` and `emptyItem()`, never
stored: the validated data holds only the sub-fields' keys and `toStorage()` builds rows from the sub-fields), so a
row keeps its inputs when rows move. The partial `fields/repeater.blade.php` includes `fields/rows.blade.php`, the view
of every list of a form: the rows as cards, each with a header (the fold chevron, "Row n · <first text value>" or the
field's `itemLabel()`, a drag handle, up, down and a "⋮" menu with Duplicate when `cloneable()` and Remove; the
handle and up and down only while the list is `reorderable()`, [forms](forms.md), "Reordering rows"), then the sub-fields; an
empty state, the count against the maximum and "Add a row" while there is room. Each sub-field is drawn with its own
partial at `<model>.<index>.<sub-field>`, labelled under the list's label key (`RowsField::subFieldLabel()`, [forms](forms.md), "Labels") and with `fieldKey` set to that path plus the row key
(the media-file and gallery partials key their picker with `fieldKey ?? model`), inside a wrapper keyed by the row key
**and its index**: a row that changes place (a move, a removal or a duplicate above it) has its inputs made anew bound
to its new index, a row that keeps its place keeps them.

**Rich text in a row.** A `RichEditor` may be a row's sub-field. Its editor reads its property once when it mounts and
lives in `wire:ignore`; it writes its HTML into the property before any Livewire action (so a move right after typing
carries the text), and because its wrapper's key holds the row's index, Livewire drops a moved row's editor and mounts
a new one bound to the new path, which reads the current value. The images of a row's editor are shown, recorded as
usages and cleaned like a rich text field's own (`Form::editorImageIds()`, `RowsField::editorImageIds()`), and are
left out of the pickers' files (`RowsField::pickerMediaIds()`); a repeater holding rich text mounts the editors' image
picker (`Form::richTextNames()`); the leave-page warning leaves out of its comparison only the form's own editors
(`Form::editorNames()`), whose HTML it does not compare, and compares a row's editor's value with the rest of the
state.

**Folding.** A row folds to its header (`collapsible()`, on by default): its body is not drawn, so it mounts no editor
and no picker. The folded rows are the page's `foldedRows` (row key => true), never stored; `Form::fill()` folds every
row of a `collapsed()` repeater (`Form::foldedRowsOf()`; a new translation's copy is folded the same way, after its
copied state is in); a new or duplicated row opens; a save that fails opens the rows holding its errors
(`HasRows::openRowsWithErrors()`, only after a validation in the same request set the error bag, so a row folded again
after a failed save opens again when the next save fails with the same errors), and a row holding an
error shows a mark in its header, folded or not. A save that stays on the page fills the form again from the record
with the row keys it was saved with, by position, nested rows included (`Form::withRowKeysOf()`), and keeps the
folded rows (those whose key is gone are dropped): an open block stays open and its editors stay mounted. A read-only
form (or a disabled list) folds and unfolds like an editable one, with the same rows folded at first; every other
action is refused there.

The row actions are the list field's actions in the runner's `field` placement (v0.30.0; [forms](forms.md), "Field
actions"), each one request a click, with the context `['placement' => 'field', 'form' => 'data', 'path' => $path]`:
`add` (`['type' => <kind>]` for a builder), `delete`, `clone` and `collapse` (`['item' => <the item's _key>]`) and
`reorder` (`['item' => …, 'position' => <its index after>]`: a drop of a drag, up and down), built by
`Hata\Livewire\Admin\Concerns\HasRows::rowsFieldActions()` (used through `InteractsWithForm`, so by `ResourceFormPage`, Hata
pages, the account pages and a theme's settings) and changed by `addAction()`, `deleteAction()`, `cloneAction()`,
`reorderAction()` and `collapseAction()` ([forms](forms.md), "Repeater"). `$path` names a list of the form from its
state (`Hata\Forms\RowsPath`): a list field's name (`fields.slides`), or `<name>.<index>.<sub-field>` for a list inside
an item (a `Builder`'s block); the browser never sends a property path. A path that is no list of the form at its
state, a hidden list, an item the list does not hold, or any action but `collapse` in a read-only form or a disabled
field is a 404; a move in a list that is not `reorderable()`, a duplicate of a list that is not `cloneable()` or a fold
of one that is not `collapsible()` a 403 (the action is hidden); a full list (`maxItems()`, a block kind's
`Block::maxItems()`), a kind the builder does not declare (or none), a duplicate of a block of an unknown kind or a
place outside the list changes nothing. Nothing is stored before Save.

Every media sub-field of every row mounts a media picker of its own; their files are read together:
`ResourceFormPage` registers the record's image and every media field's ids (repeater rows included) with the
request's `Hata\Support\Media\MediaLookup` (scoped, no query), and the pickers' `chosen()` reads through it, so the
first picker that renders reads all of them in **one query** and the others none (asserted: a slider's form opens in
the same 4 queries with one slide image or five). A row move re-mounts the two moved rows' pickers (their key holds the
row path), which share one query too.

**Builder.** `Builder::make('content')->blocks([Block::make('hero')->schema([...]), …])` holds a list of blocks, each
of a kind declared in code (the field: [forms](forms.md), "Builder"). Stored as `list<array{type, data}>` in the
record's `fields`, never queried; never shared (a new translation gets a copy of the blocks as its own, through the
same `copyFor()`/`TranslationState` path as rows) and not a theme setting. A block type may hold one. A `Link` in a
block is allowed here (a content type's form has the record picker). In the form (`fields/builder.blade.php`, which
includes `fields/rows.blade.php`): each block a card with its kind's icon, its label and its first text value ("Hero ·
Welcome"; rich text without its tags when the block has no plain text; or "Cards · 3 rows" for a block whose only content is its list), up, down and the "⋮" menu; the Add button
is a dropdown of the kinds (icon and label; a kind at its `maxItems()`, or every kind once the builder is full,
disabled), `add` with `['type' => '<kind>']`. A block's repeater is drawn by the same view inside the block, one level
lighter, at the path `<field>.<index>.<repeater>` (`fields.content.2.items`); its rows start folded whenever
the form fills (`Form::fill()`, `nestedKeys()`) and a duplicated block's rows start folded, so a block of twenty
answers mounts no editor until a row is opened. A block of an unknown kind is a muted card ("Unknown block (pricing)",
with a line saying its values are kept) with only up, down and Remove; Save writes it back from the server's copy of
the stored record, and drops any unknown block the browser sent that the record did not hold (forms spec, Builder). Errors are keyed
`data.fields.<name>.<n>.data.<field>` (a block's row's `….data.<repeater>.<row>.<field>`) and open the blocks and rows
that hold them; their messages name the field by its label under the builder's key. With `searchable()` the text of
its blocks and their rows (`TextInput`, `Textarea`, `RichEditor` values, at most 1000 characters together, as any
field) is in the record's search index; a block of an unknown kind is not. On the public side a page's template draws
the blocks with `@hataBuilder($entry, 'content')` ([themes](themes.md), "Builder blocks in a theme").

**Link.** `Link::make('link')` holds one link, `Hata\Blocks\MenuLink`: a record, the home page, a type's list, a
URL or a record of a resource with public pages. Stored as `array{kind: 'entry'|'home'|'list'|'url'|'record', group?:
int, type?: string, url?: string, resource?: string, record?: int|string}` holding only the keys its kind needs
(`MenuLink::toArray()`), or null when none is chosen (an optional link with no kind); the form binds every key
(`MenuLink::formValue()`: `kind`, `group`, `type`, `url`, `resource`, `record`). An `entry` link stores the record's **group**, so
the public side can follow the visitor's language to the translation (resolving links to addresses is the public
side's, not the field's). Rules (`Link::linkRules()`, shared with the menu items): `kind` one of the five (`required()`
asks for one); `group` (only for `entry`, `exclude_unless`) a group holding a record of an active routable type, live
or in the trash, never a block (`Hata\Rules\LinkTargets`: one instance per validation loads every linked group of
the data in **one query**, so a menu of many items costs one query; a trashed target keeps the menu savable and is left
out on the public side); `resource` and `record` (only for `record`) a resource with public pages and one of its
records, live or in the trash, by its `getEloquentQuery()` (the same `LinkTargets`: **one query per resource** the data
links, whatever the number of links); `type` (only for `list`) a type or another public resource with a list (`Link::listTypes()`: active, routable, not a
taxonomy, with a base of its own in a language of the site, `Resource::listUrl($locale)`; pages, at the root, have none);
`url` (only for `url`) at most 2048 characters and **`MenuLink::isAllowedUrl()`**, the security boundary: `http://` or
`https://` with a host, `mailto:`, `tel:`, or a site path starting with a single `/`; anything else is refused
(`javascript:`, `data:`, `//host`, `/\host`, a bare word), whatever its case and the white space or control characters
in front of it, and a URL with a control character anywhere. Stored trimmed. A link may be a repeater's sub-field (a
slide's link) and may be shared; it is not a theme setting.

**Menu items.** `MenuItems::make('items')->maxItems(200)` holds a tree of at most `maxDepth()` levels (three unless set, for the Menu block `config('hata.content.menu_depth')`; [forms](forms.md), "MenuItems") and
at most `maxItems` items on all levels together (200 by default; `MenuItems::countItems()`), stored as
`list<array{id: string, label: ?string, link: array{kind, group?, type?, url?, resource?, record?}, children: list<…>}>`. `id` is a short
random string made on the server when an item is added (`MenuItems::newId()`, 8 lowercase letters and digits), kept on
save; a missing, malformed or repeated id gets a new one. `label` is optional (trimmed, empty is null: the public side
shows the target's title). Rules (`rulesAt()`): the tree is an `array`/`list` within the maximum
(`content.form.menu.too_many`); on each level an item is an array, its `id` at most 32 characters, its `label` at most
255, its `link` required with the link rules above, its `children` a list; a third-level item with children is refused
(`content.form.menu.too_deep`, keyed `….children` of that item). The items belong to each translation: the field is
never shared (`ContentTypes::register()` throws), never a repeater's sub-field and never a theme setting, and
a new translation starts at the field's default (`blankFor()`) or, as a copy, with a copy of the tree (labels, links,
ids; `copyFor()`) that it then edits on its own. Nothing is
searchable; the JSON is never queried.

In the form the partial `fields/menu-items.blade.php` draws the tree as one flat list of rows (`MenuItems::rows()`),
each indented by its level with its children right after it and keyed by the item's id: the count against the maximum,
a hint about dragging, an empty state and "Add an item". A row is a bar over an editor:

- **The bar** shows the drag handle, the item's name (its label, else what it leads to: the record's title, "Home
  page", the list's name, the address; "New item" when it has neither) and under it where the item leads (the
  record's type and title, the address, …; in amber when the link still lacks its target), a "Needs a fix" badge when
  the item has a validation error, the edit button and the "⋮" menu. So a chosen page is always named, however narrow
  the row.
- **The editor** opens by a click on the bar or the edit button (kept open per browser page in the Alpine component
  `menuItems`, `resources/js/menu-items.js`); a new item (the browser event `menu-item-added`) and an item with an
  error are open. It holds "Name in the menu" (placeholder: the target's title; the bar follows the typing) and
  "Where it leads" (the link editor).
- **Dragging** the handle moves an item with its children: the pointer's height chooses the place and its shift to
  the right or left the level, limited by the neighbours (never deeper than one level under the row above, never
  shallower than the row below) and by the field's depth; the indent per level shrinks for a deep tree or a narrow
  column, and the drag reads the same step. While it is dragged the item is lifted out of the list: a
  copy of its bar follows the pointer (with the number of its sub-items) and a dashed place of its size shows where
  it will land; Escape cancels. The drop
  calls `placeMenuItem($name, $item, $parent, $position)` with the items' ids (the parent's empty for the top level,
  the position counted without the moved item).
- **The keyboard** on a focused handle: Enter or Space (or the first arrow) takes the item up, up and down move its marked place, right and left its level (mirrored
  right to left), Enter or Space drops it, Escape puts it back; a live region says where it would land ("Position 2 of
  3 under “About”") and where it went ("Now a sub-item of “About”, position 2 of 3"); [admin-extensions](admin-extensions.md),
  "Drag to reorder".
- **The "⋮" menu** does the same without a mouse: "Add a sub-item" (not on the deepest level, nor when the tree is
  full), "Move up", "Move down", "Make it a sub-item of “…”" (naming the item above, when the item with its children
  still fits in the field's depth), "Move out of “…”" (naming its parent, from the second level) and remove (with its
  sub-items).

The actions are `addMenuItem($name, $parent = '')`, `moveMenuItem($name, $item, -1|1)`, `indentMenuItem($name, $item)`,
`outdentMenuItem($name, $item)`, `placeMenuItem($name, $item, $parent, $position)` and `removeMenuItem($name, $item)`
of `Hata\Livewire\Admin\Concerns\HasMenuItemsTree` (`ResourceFormPage` answers `editableMenuItems()` and
`menuItemsModel()`); the browser sends the field name and the item's indexes (`0.2.1`, at most three) or, for
`placeMenuItem`, ids, never a property path, and a wrong name, a missing item or parent, a parent inside the moved
item, a read-only form, a fourth level or a full tree changes nothing.

**The link editor** (`fields/link-editor.blade.php`) draws one link for both fields (`fields/link.blade.php` wraps it
with the field's label, also at a repeater row's path such as `data.fields.slides.2.link`): a kind select ("No link"
for an optional `Link`; "A list of records" only when a type has a list), then the target: for `entry` the chosen
record's title with its type and, when it has no translation in the form's language, another translation's title
marked with that language; "The linked record is gone or in the trash" when its group has no live record; and
"Choose"/"Change"; for `list` a select of `Link::listTypes($locale)`; for `url` an input; for `home` a note; for `record` the same box as
`entry` (the record's title, the resource's singular label, missing when it is gone or in the trash). The record
is chosen in the form's one `<livewire:hata::entry-link-picker>` (mounted when a field `holdsLinks()`, or on a block's
form whose placement may be changed, for the Placement card's pages, [blocks](blocks.md)): "Choose" sends
`choose-link-entry` (`target`: the link's form path, `locale`: the form's language, `kind`, and for `record` the
`resource` chosen so far); for `entry` the dialog lists live records of the active routable types the user may list
(`viewAny`), in that language, searched by title (`search_index`); for `record` the live records with an address of a
resource with public pages the user may `view` (a "Kind of record" select above the search when there are several),
in that language for a translatable one, searched by `ResourceSearch` (the search index of a `Searchable` model, else
the title column), by title; 20 at most (one query while open), and answers with the browser event
`link-entry-chosen` (`target`, and `group`, or `resource` and `record`), which the editor of that target applies with
`$wire.set(<target>.group, …)` (or `.resource` and `.record`); the choice is validated again on save. The titles of
every linked record of the form (and of the Placement card's pages) come from `ResourceFormPage::linkTitles()` (`Hata\Support\Content\LinkTitles`), keyed by
`MenuLink::targetKey()` (a group, or `<resource>:<key>`): **one query** for all content links and pages, one per
resource the `record` links name, none without any. A record of a resource the user may not `view` is withheld the same
way. A record of a type the user may not list (`viewAny`) is shown with
its type and the neutral title "A record you may not view" (`hata::content.form.link.withheld`), whatever its status, so
a group id sent from the browser reads no title; the link itself is kept and saved back as it is (the validation asks
for an existing record of an active routable type, not for `viewAny`), so an editor of a menu saves it even when it
leads to a type they cannot list.
Everything is printed escaped.

## Records

Tables: `entry_groups` (`type` and timestamps: the anchor of a group of translations, which block placements, the
home page and menu links point at) and `entries` (a record's old paths are rows of the resources' `resource_redirects`,
keyed by the type's key and the record's id). Columns as in the design; `entries.shared` (nullable JSON) holds the values
of the type's shared fields, the same on every record of a group. Lengths:
`type` 40, `locale` 12, `title`, `slug` and `path` 255. Unique indexes: (`entry_group_id`, `locale`) and
(`type`, `locale`, `path`); (`type`, `locale`, `deleted_at`, `status`, `published_at`) is a plain index (the list's counters and page count
read it alone), and so is `deleted_at` (the trash prune). `published_at` is a `dateTime`, not a `timestamp`, whose
range on MySQL is 1970 to 2038. `entries_listing_index` (`type`, `coalesce(published_at, created_at)` descending, `id`
descending) is the default order of a flat type's list, the same expression as `ContentType::applyDefaultSort()`: the
page of rows is read from it and nothing is sorted (100,000 records: 169 ms to 0.7 ms on MySQL). An index on
an expression needs MySQL 8.0.13, PostgreSQL or SQLite; MariaDB has none (an open request there, MDEV-35853), so its lists
sort the rows. `created_at` is a `dateTime` on MySQL too: of a `timestamp` MySQL would index the text in the writing
connection's time zone, and one write from another zone (a database client) corrupts the index. `updated_at` is
indexed for the dashboard's recent changes and the sitemap's `Last-Modified`. `parent_id`, `author_id` and `image_id`
are indexed on every database: by the foreign key itself on MySQL and MariaDB, by the migration
`add_listing_indexes` on PostgreSQL and SQLite (as `media.uploaded_by` is). The
path index is 307 characters wide, which fits MySQL's limit on utf8mb4 (checked on MySQL 8). Deleting a user
nulls `author_id`, deleting a media file nulls `image_id`, deleting a parent nulls `parent_id`, deleting an entry
for good removes its redirects (the purge's delete, no foreign key: `resource_redirects` serves every resource). `template` (nullable, 64) holds the key
of a theme's per-record template, belonging to no particular theme: a key the theme in use lacks is kept and skipped at render
(`docs/specs/themes.md`, "A template for one record").

`Hata\Models\EntryGroup`: the anchor row, made by `Entry::newTranslationGroup()`, its `updated_at`
moved and an emptied one deleted by `Entry::touchTranslationGroup()` (`deleteEmptied()`); `entries()`; `takenLocales($groupId)` (the languages the group
holds a record in, trashed ones included) and `recordIn($groupId, $locale)` (that record, trashed or not) are the one
answer to "is this language taken" for the content list's translation chips.

`Hata\Models\Entry` (soft deletes are the trash; `HasSearchIndex` from title and slug; `HasPublicAddress`, the
resource address engine's model events, booted before `HasSearchIndex` so the index sees the final slug; `HasBlockSlug`,
a block type's internal slug, "Slugs, paths and redirects"). It is on the resource storage
contract ([resources](resources.md), "Translations, publishing and trash"): `Translatable` with its group column
`entry_group_id` (`translationGroupColumn()`; `newTranslationGroup()` inserts an `entry_groups` row of the record's type
and returns its id; `touchTranslationGroup()` moves the row's `updated_at`, or deletes it when no record is left in it,
trashed ones counted), `Publishable` (its own `status`/`published_at` columns and `EntryState` are exactly that
contract's), `Searchable` (its `search()` scope; `HasSearchIndex` still fills the column), `SoftDeletes` and `HasAuthor`.
`fields` and `shared` are cast to arrays.

| Member | Meaning |
|---|---|
| `group()`, `parent()`, `children()`, `author()`, `image()` | relations (`author()` is `HasAuthor`'s) |
| `groupRecords()` | relation (`Translatable`'s): every record of the group, this one included, trashed left out; eager load it in lists |
| `translations()`, `translationIn($locale)` | `Translatable`'s: the other records of the group, taken from the loaded `groupRecords` when there is one (no query per record); the one in a language |
| `ofType($type)`, `inLocale($locale)` | scopes (`inLocale()` is `Translatable`'s) |
| `inState(EntryState)` | scope: the SQL of `state()`, the one definition the list's tabs and `public()` use |
| `under($type, $locale, $path)` | scope: the records under a path (same type and language, path starting with it and `/`); `descendants()` and the purge use it |
| `public()` | scope: `published`, `published_at <= now()`, not trashed |
| `type()` | the registered `ContentType` |
| `state()` | `EntryState`: `Draft` (also a published record with no date), `Scheduled` (published with a future date) or `Published`; derived, never stored |
| `isPublic()` | the same rule as `public()` for one record |
| `depth()` | slashes in `path` (0 at the top) |
| `descendants()` | query of the records under this one: same type and language, `path` starting with this path and `/` (live ones unless the caller adds `withTrashed()`/`onlyTrashed()`) |
| `descendantsCount()` | how many descendants are in the record's own state, one query; for the confirmation text. For a live record the live ones (what trashing takes along); for a trashed record every trashed record under its path, which is exactly what deleting it for good removes besides itself |
| `url($absolute = true)` | the site address from the `content` route (`ContentLocales::route()` in the record's language): the language's prefix (`/<prefix>`, which may differ from its code, `/ua` for `uk`; none for the default content language unless `content_prefix_default` is on), the type's base for that language, then `path`. No query |
| `fieldValue($name)` | a shared field's value from `shared`, any other from `fields` |

`Hata\Enums\EntryStatus` (`Draft`, `Published`) is stored; `EntryState` is not.

Factories: `Entry::factory()` makes a draft in `pages` and `en`, with its own group and a `path` taken from the
parent. States: `page()`, `draft()`, `published()` (a day ago), `scheduled()` (a day ahead), `inLocale()`,
`childOf($parent)` (same type and language, path under the parent) and `translationOf($source, $locale)` (same
group and type).

## Slugs, paths and redirects

A routable type's records are addressed by the resource address engine, `Hata\Support\Resources\ResourcePaths`,
through `Entry`'s `HasPublicAddress` model events ([resources](resources.md), "Public pages: slugs, paths and
redirects"; release 6b), so every Eloquent save keeps the rules, not only the admin's. What is content's own:

- **The address** is `ContentType::publicAddress()` (overridable), built at registration from `base()` and
  `hierarchical()`: `PublicAddress::base(<callback>)`, the callback giving `base($locale)` trimmed of slashes (`''`
  where the type has none: the root), asked once per language when an address first needs it (registration calls no
  `base()`); `nestedIn('parent')` for a tree type; `description('excerpt')` when the type supports it (the head's
  description of a replaced show page; content's own page builds its head itself); null for a block type
  (`routable()` false). A type without a base is a root owner beside a resource at the root: **one address space** at
  the root. **Every address of a type's records follows its registered address**, whether Hata's or the type's own
  override: `ContentType::publicBase($locale)` (the registered address's base, in memory: `''` at the root, null where
  the address has none) builds `Entry::url()` (a `LogicException` in a language the address leaves out; there
  `getPublicUrl()` is null and the sitemap skips the record), `listUrl()` and `hasList()`, the menus' list links, the
  sitemap's lists and records, `hata:content-check` and the generator's checks; the lookup, the Address card and the
  alternates read the same address through `Resources`. The base checks (`ContentTypes::assertBasesFree()`,
  `assertValidBases()`) read the address too, except that a type keeping Hata's address is held to its `base()` as
  written (`/blog` or `''` stays a mistake).
- **Several types on `entries`**: `addressScope()` adds `where type = <key>`, `ownsRecord()` is an `Entry` of the type,
  `pathIndex()` is `(type, locale, path)`. A path is unique per type and language (a post and a page may share one
  below different bases), trashed records included.
- **The rules** are the engine's, with its messages `resources.form.slug.*` (`format`, `reserved`, `too_long`,
  `taken`, `taken_trashed`, `descendants_too_long`) and `resources.form.address.*` (`changed_meanwhile`, `parent_gone`,
  `parent_language`, `parent_below`, `parent_type`, `locale_has_children`) through `Hata\Rules\ResourceSlug`: an empty slug is made
  from the title (`Slugs::from()` in the record's language, `-2`, `-3`… while taken); a `ReservedSlugs` name is refused
  at the first level of the address (at the root, and below a base), and at the root also any public source's base and
  a path another source holds; a parent is a live record of the same type and language, not the record or below it (a
  parent of another type is `parent_type` on any save, a plain Eloquent one too: the other type's moves would never
  rewrite the record's path) (`lockForSave()` locks the record's row, the parent's and, when shared values are written, the group's, and checks
  them again); a rename or move rewrites every descendant's path (trashed ones included) with one `UPDATE`
  (`PathPrefix::replace()`), bumps their `updated_at` and stores the old paths as redirects; a move to another language
  keeps the old address as a 301; a restore onto a taken path gets a suffix and stores no redirect.
- **Block types** have no address. `Hata\Models\Concerns\HasBlockSlug` ("Block types only; removed in roadmap item
  7.") gives a block's record an internal slug (from the slug, else the title, else the type's key; `-2`, `-3`… within
  the type and language, trashed included) and `path = slug`; nothing is reserved for it and no redirect is stored.
- **A type no content type has** (removed from the config): its stored rows keep their paths on a save; one saved
  without a path is an `InvalidArgumentException` naming the type (`HasBlockSlug`), never the database's NOT NULL error.

A slug is made by `Hata\Support\PublicSite\Slugs::from($text, $locale = null)` (content's and resources' one rule;
the site's default content language when null): the language's transliterator from `hata.content.transliterators`
(its code, else the part before `-`/`_`, else `*`; a class implementing `Hata\Contracts\Transliterator`, resolved from
the container) turns the text into Latin letters, then `Str::slug($text, language: <base code>)` makes the rest ASCII.
Hata ships `'uk' => Kmu2010Transliterator::class` (`Hata\Support\PublicSite\Transliterators`): Ukraine's passport
standard, KMU resolution No. 55 of 2010 (`Віталій Слюсар` → `vitalii-sliusar`, `Згорани` → `zghorany`; Є Ї Й Ю Я take
`ye yi y yu ya` at a word's start and `ie i i iu ia` elsewhere; the soft sign and an apostrophe between letters are
dropped; Ы Э Ё Ў Ъ, outside the Ukrainian alphabet, follow the same pattern). Other languages have none by default
(Laravel's rules); a site replaces, adds or drops one (null) in its config, the map merging key by key. A class that
does not implement the contract is an `InvalidArgumentException`. Saved slugs are never rewritten; no query (decision 110).

The address field (the prefix shown read-only, then the slug) is the component `<x-hata::admin.address-input>`, which
a public resource's Address card draws too; its prefix is `ResourcePaths::prefix()`.

## Body

A record's body is HTML from the rich text editor. It is sanitized once on save and printed unescaped, so the
sanitizer is the security boundary. Package: `symfony/html-sanitizer` (parsed with PHP's `Dom\HTMLDocument`).

`Hata\Support\Content\BodySanitizer`:

| Method | Meaning |
|---|---|
| `clean($html, $buttons = null)` | allowlist built from the field's editor buttons (`EditorButtons::tagsFor()`, below; null means every button), one sanitizer per set of buttons, kept for the request (`BodySanitizer` is scoped). Links: `http`, `https`, `mailto`, `tel` and relative addresses only; the sanitizer checks the scheme after decoding entities and ignoring case and whitespace. Any attribute not in the table (`class`, `on*`, `src`, `colwidth`, `width`, `align`, `lang`) is dropped. `data-media-id` must be a positive whole number, else it is dropped, and an `img` left without one is removed. Unknown elements and elements of a button the field does not have keep their text but lose their tags; a heading the field does not offer (`h1`, `h5`, `h6`, or a level switched off), and a `figcaption` or `summary` the field cannot hold or found outside its `figure`/`details`, becomes a `p`; `script`, `iframe`, `object`, `embed`, `svg`, `math`, `form`, `template`, `noscript`, `textarea`, `select`, `style`, `title` and the other head elements are removed with their contents. A link keeps `target` only as `_blank` and then always gets `rel="noopener noreferrer"`; a link without a target has no `rel`. A `pre` keeps its leading newline across repeated saves. `xmp`, `noembed`, `noframes` and `plaintext` are removed with their contents too. The result is null when it has no text (whitespace and non-breaking spaces ignored), no `img`, no `hr` and no video embed, so the editor's empty `<p></p>` is an empty body. The input is cut to `BodySanitizer::MAX_LENGTH` (4 000 000 bytes, before any parsing; the form must validate against it). The package's own length limit is off (`withMaxInputLength(-1)`): the pre-pass's output may grow past the cut (each `&` comes back as `&amp;`), and the package would cut that silently; a body under the form's limit is never shortened |
| `mediaIds($html)` | ids of the image nodes, in order, each once |
| `withoutMedia($html, $id)` | the body without that file's images, each with its figure and caption; null when nothing is left. For the delete of a media file |

**What each button lets a field store** (`Hata\Support\Content\EditorButtons`; `p` and `br` always; a button with
no markup of its own (`clearFormatting`, `undo`, `redo`, `source`, `fullscreen`) adds none). The set is always derived
on the server from the field's definition (`RichEditor::allowedButtons()`, a record's body from
`ContentType::bodyButtons()`), never read from the request; removing a button from a field strips its markup from a
value the next time that value is saved (a theme setting's rich text the next time it is read).

| Button | Stored markup |
|---|---|
| `bold`, `italic`, `underline`, `strike` | `strong`, `em`, `u`, `s` |
| `subscript`, `superscript` | `sub`, `sup` |
| `code` / `codeBlock` | `code` / `pre` with `code` (no class) |
| `link` | `a` (`href`, `target`) |
| `h2`, `h3`, `h4` | that heading |
| `bulletList`, `orderedList`, `blockquote` | `ul` + `li`, `ol` + `li`, `blockquote` |
| `alignStart`, `alignCenter`, `alignEnd`, `alignJustify` | `style` on `p` and the allowed headings, only as exactly `text-align: start\|center\|end\|justify` (the enabled ones; written back as `text-align: center`, `TextAlignAttributeSanitizer`); any other declaration, alone or beside it, drops the whole attribute. No other element keeps a `style` |
| `horizontalRule` | `hr` |
| `table` | `table`, `tbody`, `tr`, `th`, `td`; a cell keeps `colspan`/`rowspan` as a whole number from 1 to 100 (`FixedValueAttributeSanitizer`); no `colwidth`, no `style`; `thead`, `colgroup` and `col` lose their tags (the parser puts the rows in a `tbody`) |
| `attachFiles` | `img` (`data-media-id`, `alt`), bare (older bodies) or in `figure` (`data-align` `start\|center\|end`, `data-width` `25\|50\|75\|100`, `data-wrap` only as `true`; neither alignment nor width means centred at full width; `data-wrap` is dropped from a figure that is not aligned start or end) holding the image and an optional `figcaption`; anything else in the figure moves out after it, and a figure without an image leaves its contents in its place (its caption as a `p`) |
| `video` | `figure` with `data-embed` (`youtube` or `vimeo`), `data-id` (YouTube `^[A-Za-z0-9_-]{6,20}$`, Vimeo `^\d{6,12}$`) and, for an unlisted Vimeo video only, `data-hash` (`^[a-f0-9]{6,20}$`), holding at most a `figcaption` (`EmbedAttributeSanitizer`). An embed whose provider, id or hash does not fit is removed whole, before and after the attribute checks. No `iframe` is ever stored |
| `details` | `details` (`open`) > `summary` + `div[data-type="details-content"]`; a `div` is kept only so, inside a `details` (any other `div` leaves its contents in its place) |

Images are stored as `<img data-media-id="12" alt="...">`, never with an address.
`Hata\Support\Content\BodyRenderer::render($html)` returns an `HtmlString`: each image gets `src` from
`Media::url()` (already carrying `?v=`), `width` and `height` when the file has them, `loading="lazy"` and
`decoding="async"`; its `alt` is the one stored in the body, else the file's alt in the request's language. An
image whose file is gone or is not an image is dropped, with its figure and caption. An image figure keeps its
`data-align`, `data-width` and `data-wrap`; an older body's bare image is rendered exactly as before. One `whereIn` query for a body with images, none without;
`render($html, $files)` takes the files already loaded (by id) and runs none (the blocks of a page load theirs together).
Each table that is not inside another is wrapped in `<div class="hata-table">`, which scrolls sideways when the table
is wider than the text (a phone); `.rich-text-content` gives tables borders, a tinted header row and cells at least
7em wide. Each video embed becomes
`<figure class="hata-embed" data-embed="youtube|vimeo"><div class="hata-embed-frame" style="…"><iframe src title loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" style="…"></iframe></div><figcaption>…</figcaption></figure>`
(`data-id`/`data-hash` are not printed; the two inline styles, `BodyRenderer::FRAME_STYLE` and `PLAYER_STYLE`, are the
video's minimum for any theme: the frame `position:relative;aspect-ratio:var(--hata-embed-ratio,16/9)`, the player
absolute over it at full size without a border; render-time output, never stored or sanitized): YouTube plays from `https://www.youtube-nocookie.com/embed/ID`, Vimeo from
`https://player.vimeo.com/video/ID?dnt=1` (`&h=HASH` for an unlisted video; `VideoLink::playerUrl()`); the title is
the caption's text, else "Video" (`hata::content.public.video`). Embeds cost no query. A body with no `<img`, no
`data-embed` and no `<table` is returned as it is, without parsing (three `str_contains` checks).
`.rich-text-content` (`rich-text-content.css`, the same rules in the editor and on the page) draws figures at their
width (25/50/75/100 %) and alignment (a figure without them full width and centred), the caption small, grey and
aligned with its figure, and a video at 16:9 (videos have no alignment). Alignment only places a figure: start or end
puts it at that edge as a block and the text goes on below it (at full width the image sits at its own size there,
never enlarged). Wrapping is separate (`data-wrap="true"`, only with start or end): from the `sm` breakpoint (40rem)
up such a figure floats to its edge (`float: inline-start|inline-end`, 1.5rem gap towards the text, 1rem below) and
the following paragraphs flow beside it: at 25/50/75 % it takes that share of the text; at full width (no
`data-width`) the image's own size (`width: fit-content`, never enlarged) and at most half the text
(`max-width: 50%`), so a naturally small image wraps without being shrunk. A figure without `data-wrap` never floats.
A heading, table, horizontal rule, collapsible section or a figure that does not wrap clears the floats, and the body
(`.rich-text-content`, also the editing box) is `display: flow-root`, so a float never hangs out of it. Below `sm`
nothing floats: a quarter-width figure takes half the text and a half or three-quarter one the whole. The layout part of these
rules (figures, the embed frame, tables, sections; no colours) is the marked block `hata:rich-text-markup`, which a
theme copies (themes spec, "What a template receives"); Hata's colours and the editor's own wrappers follow it.

Rich text is printed through `BodyRenderer` everywhere Hata hands it to a page: a record's body (`ResourcePage`'s content page), a
block's body and its `RichEditor` fields (`BlockFields`), a record's `RichEditor` fields in `displayFields()`
(`DisplayFields`), and a theme's `RichEditor` setting through `theme('name')` / `$theme->setting('name')`
(`ActiveTheme::setting()`, an `HtmlString`). `Entry::fieldValue()` stays the raw stored value.
It does not sanitize again: it trusts that the body was cleaned on save.

## Editor

`<x-hata::admin.rich-text wire:model="form.body" :label="…" :images="$images" :locale="$entry->locale" :readonly="false" :buttons="$editor->allowedButtons()" :word-count="$editor->hasWordCount()" />`
(`resources/views/components/admin/rich-text.blade.php`) is a Tiptap 3 editor (npm `@tiptap/core`, `@tiptap/pm`,
`@tiptap/starter-kit`, `@tiptap/extensions` (CharacterCount), `@tiptap/extension-text-align`,
`@tiptap/extension-subscript`, `@tiptap/extension-superscript`, `@tiptap/extension-table`, all pinned to 3.35.2; approved by the user) driven by
the Alpine component `richText` (`resources/js/rich-text-field.js`, registered in `app.js`). The Tiptap code
(`resources/js/rich-text.js`) is loaded with `import()` when an editor initializes, so it is a chunk of its own
(about 449 KB, 139 KB gzipped; of the editor release, the text tools added 1.2 KB gzipped, tables 14.8 KB,
figures with captions and videos 2.0 KB and collapsible sections 0.5 KB: about 19 KB of its 40 KB budget) that only
pages with an editor download. The HTML mode's CodeMirror is a further chunk (`resources/js/rich-text-source.js`, about
313 KB, 102 KB gzipped, budget 120 KB) that a page downloads only when a field is first switched to HTML. Until it loads, the box shows a skeleton; if it fails, a message asks to reload.

`buttons` is the field's list of buttons (`EditorButtons`, every one by default): the entry form passes the type's
`bodyEditor()`, a `RichEditor` field its own (`fields/rich-text.blade.php`). The toolbar draws only those, and the
editor registers only their extensions (`editorExtensions({ images, onLinkShortcut, buttons, wordCount })`: the
starter kit's marks and nodes of a missing button are switched off with their keyboard shortcuts, and sub/superscript,
alignment, the table nodes, the image and video nodes and the collapsible section's nodes are added only with their
buttons), so the editor never makes markup the server strips
for the field; markup of a missing button that is pasted or loaded keeps only its text.

- **What it produces** is exactly what `BodySanitizer::clean($html, $buttons)` keeps for the field: paragraphs and
  hard breaks always; with their buttons the starter kit's headings (the enabled levels of 2-4), bold, italic,
  underline, strike, inline code, link, bullet and numbered lists, blockquote, horizontal rule and code block;
  `sub`/`sup`; `style="text-align: start|center|end|justify"` on paragraphs and headings (Tiptap's TextAlign with
  logical values only; its shortcuts Ctrl/Cmd+Shift+L/E/R/J set start/center/end/justify, and pasted `left`/`right`
  become `start`/`end`); tables (`table`) as `table > tbody > tr > (th|td)`, cells holding paragraphs, `colspan` and
  `rowspan` only above 1 (Tiptap's Table with `resizable: false` and its renderHTML replaced, so it writes no
  `colgroup` and no `min-width` style; the cells neither read nor write `colwidth` or a cell alignment), so a table
  saved and opened again gives the same HTML; the node `mediaImage` (`attachFiles`), written as
  `<figure data-align data-width data-wrap><img data-media-id alt><figcaption>…</figcaption></figure>` with `data-wrap="true"` only while text wraps around a start or end figure, `data-align` left
  out when centred, `data-width` at full width and `figcaption` while the caption is empty (an older body's bare
  `<img data-media-id>` is read as a centred, full-width figure); and the node `videoEmbed` (`video`),
  `<figure data-embed data-id data-hash?>` with an optional `figcaption`, never an iframe; and the collapsible section
  (`details`, Hata's own nodes `details`, `detailsSummary`, `detailsContent`, not `@tiptap/extension-details`, whose
  content is `data-type="detailsContent"` and which hides closed content while editing) as
  `<details open?><summary>…</summary><div data-type="details-content">…</div></details>`, so a section saved and
  opened again gives the same HTML (a pasted `details` without the content `div` gets one). Undo/redo history is
  always on. The schema reduces
  pasted content to that set (an `h1` or `h5` becomes a paragraph, an image without a valid `data-media-id` is
  dropped), and pasted links keep only `href` and `target="_blank"`, pasted numbered lists lose `start` and `type`.
  Links accept `http`, `https`, `mailto`, `tel` and relative addresses (the same rule as the server); the link form
  adds `mailto:` to an email and `https://` to an address that starts with `www.` or looks like a host
  (`example.com/page`, but not a file name such as `page.html`, `index.php` or `report.pdf`); anything starting with
  `/`, `#`, `?`, `.` or a scheme is kept as typed; a host with a port (`example.com:8080/x`) is a host and gets
  `https://` (the scheme pattern alone would read `example.com:` as a scheme), while `tel:123` stays a scheme. A numbered list always counts from 1 in the editor
  (CSS), as it will once the server has dropped `start`. Harmless leftovers the server drops anyway: an image's `src`,
  a code block's `language-*` class.
- **Binding.** The component reads the property name from `wire:model` and does not put `wire:model` on the page.
  The editor reads the property once (`$wire.get()`) when it loads and then writes it without a request
  (`$wire.set(name, html, false)`), 300 ms after the last edit and again synchronously whenever the Livewire
  component starts any action while an edit is still unwritten (`$wire.$intercept`, which runs before Livewire
  collects the property updates), so a save right after typing carries the latest HTML and an untouched body is never
  sent back. An edit is an `update` whose root transaction changed the document (`isContentEdit()`): a focus or
  click on a body that ends with an image, heading, list, quote, code block or rule makes the starter kit's trailing
  node plugin append an empty paragraph, and Tiptap emits `update` for that appended change; it is neither written
  back nor counted as an edit. The first edit after a write dispatches the bubbling browser event
  `rich-text:changed` (`{model}`), the change signal a form's leave-page warning uses. An empty document is `''`. The editor's markup is in `wire:ignore`:
  a re-render never resets it or takes the focus, and a value the server writes into the property is not shown.
- **Toolbar** (hidden when `readonly`, or when the field has no button that draws one), in the fixed layout of
  `EditorButtons::GROUPS`: the text style menu (paragraph and the enabled heading levels; hidden with none) | bold,
  italic, underline, strike, then a small "More formatting" menu (`…▾`, `data-test="rich-text-more"`) holding the
  rarely used subscript, superscript and inline code (only the enabled ones, each with its icon, label and a check
  while active; the trigger looks active while any of them is; gone with none of them) | bullet and numbered list, quote | the alignment
  menu (one button showing the current alignment, a menu of the enabled ones; choosing the current one takes it off)
  | link, image, video | insert (table, horizontal line, code block, collapsible section; a menu with two or more items, a plain button with one,
  gone with none; the table item inserts 3×3 with a header row and is disabled inside a table) | clear formatting (removes the marks and turns headings, lists, quotes and code blocks into paragraphs,
  alignment off) | and on the right HTML mode (`</>`), fullscreen, undo, redo. A group without buttons is left out with its separator.
  Buttons have `aria-label`s and Flux tooltips, toggles carry `aria-pressed` and an active look; the toolbar wraps on
  a phone. The menus are the editor's own popovers (not `flux:dropdown`): their buttons keep the focus in the text
  (`mousedown.prevent`), opened from the keyboard the focus moves to the first item and the arrow keys move through
  them, Escape or a click outside closes them. Ctrl/Cmd+K opens the link form; Ctrl/Cmd+Shift+V pastes the
  clipboard's plain text (the key marks the paste that follows, which then takes `text/plain`).
- **Word count**: under the text, right-aligned in small grey figures, "245 words · 1,532 characters" (Tiptap's
  CharacterCount, counted 150 ms after the last change, never a request), in the interface language's plural forms:
  `hata::content.editor.count.*` rendered per CLDR category (`trans_choice` for 1, 2 and 5) and chosen in the browser
  with `Intl.PluralRules`. Off with `RichEditor::wordCount(false)` or a type's `bodyEditor()`; not shown read-only.
- **Fullscreen** (`fullscreen` button): the box becomes a fixed layer over the whole window (`.rich-text-fullscreen` in
  `app.css`, z-index 50, `role="dialog"`), the toolbar sticks to the top, the text keeps a readable width (56rem) and
  the count stays at the bottom; the page behind does not scroll (the root's `overflow` is restored on leaving or when
  the editor is destroyed). Escape (after closing an open menu) or the button leaves it. The content and the Livewire
  property are untouched.
- **Table bar** (`table` button, `data-test="rich-text-table-bar"`): while the selection is in a table, a second strip
  under the toolbar (a `role="toolbar"` labelled "Table") with icon buttons in groups: add row above, add row below,
  delete row | add column before, add column after, delete column | header row on/off (pressed while the table's
  first row is header cells) | merge cells, split cell | and on the right delete table (red on hover). Delete row and
  delete column are disabled on the last row or column (delete the table instead), merge needs several selected
  cells, split a merged cell (`tableState()` in `rich-text.js`, refreshed with the toolbar state). Selected cells get
  an accent tint. The icons are Hata's own in `resources/views/flux/icon/table-*.blade.php` (Lucide's style; merge and
  split are Lucide's).
- **Link form**: an inline strip (not a `<form>`, since the editor sits inside the page's form) with the address, "Open
  in a new tab", Apply, Remove link and Cancel; Enter applies, Escape closes. With nothing selected the address is
  inserted as the link's text and the next typed character is plain text.
- **Images**: the image button (only with `media.view`) dispatches the browser event `media-picker:open` with
  `{target: 'rich-text:<property>', locale}`; the page's one detached media picker answers with `media-picker:picked`
  and only the editor with that target inserts the image at its selection, or after the selected image (`src` from
  the event's `url`). For a body
  opened again, `images` maps each media id to its current URL and fills the `src` when the content loads; an image
  with no URL shows as a neutral block. A click on an image selects it (the figure's caption is the only editable
  part); only while the focus is in the editor's box (the text, a bar, the alt text field) and the image is selected
  (a node selection, after a click on it) or its shown caption is being edited does the **image bar** show under the
  toolbar (it stays while the focus is in its alt text field; a click elsewhere in the text, or outside the editor,
  hides it; a caret next to or after an image does not open it). A page that loads never shows it: the selected
  figure's accent outline also needs the focus in the box, and a body that starts with a figure opens with the caret
  in the first text after it
  (`data-test="rich-text-image-bar"`, a `role="toolbar"` labelled "Image"): alignment start/centre/end | text around
  the image as Docs and Word offer it, a pair of icon buttons: Break text (the image on its own line, text above and
  below; the default) and Wrap text (`data-wrap="true"`, text flows beside it; disabled while centred, its hint says to
  align the image left or right; choosing centre switches back to Break) | width 25, 50, 75, 100 % | Caption on/off (on puts the caret in an empty caption with a placeholder; off removes its text) | and on
  the right Replace (the picker again with the target `rich-text:<property>:replace`; the new file keeps the figure's
  alignment, width and caption, and takes the picked alt) and Remove (red on hover); its second row is the "Image alt
  text" field, which edits that image's `alt` in the body (not the library's alt). In a caption Enter starts a new
  paragraph after the figure and Backspace in an empty caption takes the caption off; a caret that would land in a
  figure without a caption (a click beside the picture, the arrow keys) moves on past it in the direction it was
  going. After an image or a video is inserted the caret is in the paragraph below it (one is added when needed), so
  typing goes on under it. The editor draws the figure at its width and alignment as the page
  will. The page must mount `<livewire:media-picker detached accept="image" />` once; see the media spec's Picker
  section.
- **Videos** (`video`): the video button opens an inline strip (like the link form) with a "YouTube or Vimeo link"
  field, a line saying YouTube plays from youtube-nocookie.com and Vimeo without tracking, Cancel and Insert video
  (Enter inserts, Escape closes). A link that is not one of the shapes below shows "Paste a link to a YouTube or Vimeo
  video…" under the field and inserts nothing. In the editor a video is a quiet 16:9 card with a play mark and
  "YouTube · ID" (no player and no request to the provider while editing). Only a selected video (or the caret in
  its shown caption), with the focus in the editor's box, shows the **video bar**: Caption on/off | and on the right Change link (the same strip, filled with the
  video's link, Apply keeps the caption) and Remove. Accepted links (`resources/js/video-link.js`, mirrored on the
  server by `Hata\Support\Content\VideoLink::parse()`, which themes may use too): YouTube `youtube.com/watch?v=ID`,
  `youtu.be/ID`, `youtube.com/shorts/ID`, `/live/ID`, `/embed/ID`, with or without `www.`/`m.`; Vimeo
  `vimeo.com/ID`, `vimeo.com/ID/HASH`, `player.vimeo.com/video/ID?h=HASH`; a link without a scheme is read as
  https; ids and hashes are held to the sanitizer's patterns.
- **Collapsible sections** (`details`): the insert menu's "Collapsible section" turns the selected blocks (or the
  current paragraph) into a section's content, with the caret in its empty title ("Section title" placeholder). In the
  editor a section is always drawn open: a quiet bordered box whose bold first line, with a turned marker, is the
  title. Enter in the title goes on in the content; Enter in an empty last paragraph of the content leaves the section
  for a new paragraph after it; Backspace at the start of the title takes the section away and keeps its title (as a
  paragraph) and content. A section holds anything the body may, other sections too. `open` is kept as loaded (a new
  section is closed on the page). On the page `<details>` opens and closes with its title, the marker turning
  (`rich-text-content.css`).
- **HTML mode** (`source`, the `</>` button on the right, pressed while on): the text is swapped for its HTML,
  pretty-printed by `prettyHtml()` (block elements on lines of their own, nested ones indented by two spaces, a
  paragraph's, heading's, cell's or caption's inline markup on its line, code blocks as written) in CodeMirror 6
  (`@codemirror/state`, `view`, `commands`, `language`, `@lezer/html`, `@lezer/highlight`, all pinned; the Lezer HTML
  grammar is used directly, without `@codemirror/lang-html`, whose CSS and JavaScript languages and autocompletion
  would make the chunk 159 KB gzipped), with line wrapping, its own undo history and token colours on zinc, accent,
  amber and emerald. The chunk is imported on the first switch; a plain textarea stands in until it is there (text
  typed meanwhile is kept). The other toolbar buttons are disabled and the figure, table and link bars hidden while
  the mode is on; fullscreen works in it; the word count is hidden. Its text is written to the Livewire property the
  same way as the editor's HTML (300 ms after the last change, and before any Livewire action: Save or Ctrl/Cmd+S in
  the HTML mode save the text as shown), and the server cleans it with the field's buttons. Switching back without a
  change leaves the editor as it was. With a change, `droppedTags(text, allowedTags)` lists the tags the field cannot
  hold (`allowedTags` is `array_keys(EditorButtons::tagsFor($buttons))`, the server's own list, passed in the
  component's config); with any, an amber notice under the toolbar names them ("Going back to the editor removes these
  tags (their text stays)") with **Back to HTML** (quiet) and **Remove and continue** (primary, on the right). Going
  back puts the text into the editor (`replaceContent()`: the schema drops what it does not know, keeping the text) and
  starts a new undo history, so undo never crosses a switch of modes; the editor's HTML is then written to the
  property.
- **Look**: one bordered rounded box like the other fields, toolbar on a tinted strip with separators, the text below
  with at least 16rem and growing; the focus ring of the other fields while the text has the focus; zinc and accent
  only. Body typography is the `.rich-text-content` class in `resources/css/rich-text-content.css`, imported by both
  `app.css` (the editor) and `site.css` (the public page), so the rules exist once in the source; the editing box
  (padding, minimum height, a smaller size) is `.rich-text-content.ProseMirror`.

## Saving records

A record is saved by the resource engine: `Hata\Actions\Resources\SaveRecord::handle($actor, $type, $record, $data,
alsoSave:, translation:, publication:, address:)` with the type as the resource ([resources](resources.md), "The form",
"Saving translations", "Publishing in the admin"); there is no content action of its own. What is content's:

| Part | Rule |
|---|---|
| `title` | required, at most 255 |
| `address.slug` | the resource engine's (`ResourcePaths`, "Slugs, paths and redirects" above): `ResourceSlug` under the parent in the record's language (format, free, not reserved, the path within 255 characters); for a saved record of a tree type whose slug or parent changes, no descendant (trashed ones included) may get a path over 255 characters (`resources.form.slug.descendants_too_long`, keyed `data.parent_id` when only the parent changed, else `address.slug`). An empty slug is made from the title. A path held by a redirect row takes it over (the row goes) |
| `parent_id` | tree type: nullable, a record of the same type and language outside the trash, neither the record itself nor one of its descendants (the select's narrowed query); a flat type has no parent field, and a sent one is ignored |
| `author_id` | the author select of the Publication card for a user with the type's `edit` (`EntryAuthors`, plus the record's current author); a new record without one gets the actor (`authoredInForm()`) |
| `image_id` | `MediaFile('image_id')->accept('image')` |
| `publication.status`, `publication.published_at` | the engine's publication rules (`publishesInForm()` is false for a taxonomy: a term is always published) |
| `excerpt` / `seo_title` / `seo_description` | at most 1000 / 255 / 500 |
| `body` | `RichEditor::MAX_BYTES` (1 000 000 bytes as sent, under the sanitizer's cut), cleaned with the type's `bodyButtons()` |
| `fields.<name>`, `shared.<name>` | each field's own `rules()`, stored in the `fields` and `shared` JSON columns |
| `terms_<taxonomy>` | the `Terms` field: `{ids, new}`, the ids terms of that taxonomy in the record's language (`content.entry.terms_invalid`), the new names made as published terms on save for a user with the taxonomy's `create` |
| `template` | the theme's templates for the type (`content.entry.template_invalid`), the kept value always accepted |

Errors are keyed `data.<name>`, `publication.<name>`, `address.slug` and `locale`. A part a type switches off
(`without()`) is absent from the form, has no validation rule and is never written: its stored value stays. A type
without `publication` always saves as published. **A part that is off is off everywhere**, the public site included,
while its stored value is kept: the head's description is the SEO description when the type has `seo`, else the
excerpt when it has `excerpt`, else the body when it has `body` (else none); the SEO title (`Entry::documentTitle()`,
the share title) counts only with `seo`; cards and the term page print an excerpt only for a type that has `excerpt`; a
type without `image` shows no image on its page, on its cards or as its share image; a type without `body` prints no
body. A site hides a kit part by subclassing the kit type, overriding `without()` and listing the subclass in
`config/hata.php` in its place (same key, so records, permissions and addresses stay).

A new translation of a type that declares no shared field still takes its group's `shared` value (one query, on that
create only, `ContentType::beforeCreate()`). Shared values, linking, unlinking and moving to another language are the
engine's ([resources](resources.md), "Saving translations"): `LinkTranslation`, `UnlinkTranslation` and
`SaveRecord` with a `NewTranslation` of another language on a saved record (decision 63; refused while pages are filed
under it, `resources.translations.move_has_children`), and the address engine keeps the old address as a redirect.

`Hata\Support\Content\EntryAuthors::query($type)`: the users who hold `<type>.create` directly or through a role, and
super admins; `options($type)` gives `id => name` by name.

`Hata\Policies\EntryPolicy` checks the type's own permission: `viewAny($user, $type)` and `view` → any of `view`,
`edit` and `create` (as decision 31 does for roles, so `edit` or `create` without `view` is not a dead end),
`create($user, $type)` → `create`, `update`, `restore` and `preview` → `edit`, `delete` and `forceDelete` →
`delete`. Use `can('create', [Entry::class, 'pages'])` for the two that take a type key. `ContentType::can()` maps
the resource actions onto it (`edit` → `update`).

`Entry::blankFor($locale)` is the form data of a new translation as an empty form (the default): the shared fields with
the group's values, every other field at its default, `parent_id` = the parent's translation in that language or null,
`terms` = the terms' translations in that language, the theme `template`, and an empty title, slug, body, excerpt, SEO
and image, `draft` and no date; the author is left to the create page (the actor). `Entry::copyFor($locale)` is the
same as a copy of the source (`copy=1`): title, body, excerpt, SEO, image, author and every field (shared ones carry the
group's values) copied; the form starts its slug from the copied title, following it. Neither stores anything.

`Entry` implements `UsesMedia` (a group records no usage: each record of it holds its own usage of a shared file).
`Entry::mediaUsageLabel()` is "Page: <title>" (the type's label); `mediaUsageUrl()` is the edit page for a viewer who
may view the type (also for a trashed record, whose form opens read-only); `forgetMedia()` is the resources' one
(`UsesMediaAsResource`, through the type's form): it clears `image_id`, removes the file's images from `body` and
empties a `fields.<name>` or `shared.<name>` value or takes the id out of a gallery. The image's usage field is
`image_id`. Trashed records are reached too: `MediaUsage::usable()` loads with `withTrashed()`, so a file deleted while its
record is in the trash is gone from the record (image cleared, body without its images) when it is restored.

## Trash

Soft deletes are the trash. A trashed record keeps its path, which stays taken for slugs (`resources.form.slug.taken_trashed`)
while it is there; `public()` leaves it out. No trashed record is ever left under a path whose record is gone: the
path rules only see exact matches, so such an orphan would collide with a later page at that prefix. Nothing live can
sit under a trashed record either (trashing takes the live descendants along, and a trashed record is never a valid
parent).

The content lists and forms trash, restore and delete for good through the resources' actions (`DeleteRecord`,
`RestoreRecord`, `ForceDeleteRecord`, `EmptyRecordTrash`; [resources](resources.md), "Trash in the admin", with a
tree's rules: the live pages under a page go to the trash with it, sharing its stored `deleted_at`; a restored page
brings its trashed parents back first, then the pages trashed with it; a page deleted for good takes every trashed page
under it). `ContentType::purging()` removes the groups left with no record. The home page type has no trash ("The
home page type").

Block types are trashed, restored, deleted for good and pruned by the same resource actions (All blocks, a resource
group, acts on each record through its own type: [blocks](blocks.md), "All blocks"). `PruneRecordTrash` prunes every
content type, block types included (`hata:resources-prune-trash`, daily, each type narrowed by its `addressScope()`,
with every trashed record under a pruned one); a list prunes its own (`forResource()`, at most once an hour), so no cron
is required. A purge (`ForceDeleteRecord::purge()`) locks the trashed rows and every trashed record under their paths,
then removes the media usages, the redirects in `resource_redirects`, the rows still in the trash, and through
`ContentType::purging()` every group left with no record (trashed ones counted) with its usages and its block
placement; a record another request restored meanwhile is left alive. A group that still has a record in another
language stays. Until v0.26.0 the Blocks list kept content's own list code and Entry actions (`TrashEntry`,
`DeleteEntry`, `PruneEntryTrash` and the rest, `hata:content-prune-trash`); they are gone (decision 114).

A content language that has records, trashed ones included, cannot be removed (`RemoveContentLocale`, see the
languages spec).

## Admin

**Widgets** (v0.27.0, [widgets](widgets.md)): a type's list, create and edit pages draw header and footer widgets, the
type's own (`getHeaderWidgets()`, `getCreateHeaderWidgets()`, `getRecordHeaderWidgets()` and their footer twins: a
content type is a resource) and a module's: `Hata::widgets('content.<type>')` (the list; chain `content.*`, the group,
the type), `content.<type>.create`, `content.<type>.record` (each its own only).

Routes in `routes/admin.php` (prefix `admin`, `auth`, `verified`, `can:admin.access`), `{type}` constrained by
`ContentTypes::pattern()` (an unknown type is 404):

| Route | Name | Page |
|---|---|---|
| `admin/content/{type}` | `admin.content.index` | `hata::admin.resources.index` (`ResourceListPage`), the list, with the parameter `resource` (the type's key); authorizes `viewAny` (`view`, `edit` or `create`); a switched-off type is 404. For a block type it redirects (302) to All blocks narrowed to the type, `/admin/blocks/all?filter[type]=<key>` (`admin.blocks.all.index`, keeping `tab`, `q`, `filter[locale]`, `sort` and `dir`; `BlockType::getListRedirectUrl()`), which checks the permissions ([blocks](blocks.md), "The Blocks cluster and its menu entry"); for the home page's type it redirects to its form ("The home page type"); the list's own authorization runs first, so a user who may not open the list gets 403, never a redirect or a toast; a link to a type's list is built with `ContentType::getUrl()` |
| `admin/content/{type}/create` | `admin.content.create` | `hata::admin.content.create`, the form for a new record; authorizes `create`, and `view` of the `from` record. Takes `locale`, `from` and `copy` (`1`: a copy of the `from` record instead of an empty form) |
| `admin/content/{type}/{entry}/edit` | `admin.content.edit` | `hata::admin.content.edit`, the form of a saved record: a record of another type is 404, authorizes `view`; trashed records resolve (`withTrashed()`) and open read-only |

**Sidebar.** The "Content" group lists every registered type the actor may view (`viewAny`: `view`, `edit` or `create`; its plural label and icon),
then Media; the group shows when any of them or `media.view` holds.

**List**: the resource list ([resources](resources.md), "The list", "Translations in the admin", "Publishing in the
admin", "Trash in the admin"), at `admin.content.index`. What content adds:

- Header: the type's plural label and description; "Create" (`create`) links to `admin.content.create` (the new form
  takes the list's remembered language, else the default).
- Tabs All, Published, Drafts, Scheduled, Trash with counts in one query (`publishesInForm()`: a taxonomy, always
  published, has All and Trash only). Published is `public()`; Drafts is `draft` or a published record without a
  date; Scheduled is published with a future date.
- The list shows every language by default ("All languages"); a chosen language is remembered in the session
  (`content.<key>.locale`) and the list opens in it; each record is a row of its own (decision 67).
- A hierarchical type is a tree ([resources](resources.md), "The list": tree order, the indent on All without a search
  or a filter, "Tree order" after a column sort).
- Columns: `ContentType::table()`: the title (`Hata\Content\Columns\EntryTitleColumn`, the view
  `partials/admin/lists/columns/content/title`: the image's thumbnail for a type with the image part, the title, the status badge on a phone, the address `url(false)` of a routable type; `data-test="entry-row-<id>"`),
  the author (a type with authors), the Date (`EntryDateColumn`: published on, else made on, sorted by
  `coalesce(published_at, created_at)`, the order a flat type opens in, newest first, as before) and Updated (`updated_at`, sortable, from the `2xl` width); then the registered ones: a column per active taxonomy of the type
  (`terms_<taxonomy>`, `content.@records`, from the `xl` width, headed by the taxonomy's name, its own terms only; the page's terms of every
  taxonomy in one query), the records of a term (`content.@taxonomies`), the status (`content.*`, a type
  that publishes, not in the trash) and the removal date in the trash ([admin-extensions](admin-extensions.md)).
- A select per taxonomy of the type narrows the list to one of its terms (`filter[<taxonomy>]=<id>`,
  `Hata\Content\TermFilter`, registered when the taxonomy registers; its options are the terms of the language the list
shows, else of every language with their codes; at most 300; a taxonomy whose
  `hasListFilter()` is false has none). Search is the search index (title, slug and what the type declares searchable).
- Row menu and bulk bar: the resources' (Edit, View on site for a routable type, Delete, Publish, Unpublish; in the
  trash Restore and Delete for good; "Empty the trash"), each through its resource action, plus what a site registers
  on `content.*`, a group or the type.
- Opening the list prunes the type's trash (`PruneRecordTrash::forResource()`) after the response at most once an
  hour (cache key `resources.prune_trash.<key>`); All blocks prunes every block type the same way (cache key
  `resources.prune_trash.blocks`).
- Rows read only what they draw (`ContentType::getTableSelect()`): the keys, type, language, parent, author and image
  ids, title, slug, path, template, status, the dates and the `fields`/`shared` JSON (a site's column may read them);
  never the body, the excerpt, the SEO texts or the search index (pinned by `ContentListTest`).
- Cost: the same queries for 1 and 20 rows, no more than the list it replaced: 6 for pages, 8 for posts (with their
  terms), 8 for posts narrowed to a term, 6 for pages sorted by title (`ContentListTest`). A type's columns and filters
  are compiled when its list first asks (`TargetScope::addLazy()`), so a request that draws no list builds none.

**Translation slots.** The chips and the language card are neutral partials (`partials/admin/translations/chips` and
`rows`, shared with resources) drawn from a list of `Hata\Support\Admin\Translations\TranslationSlot`, one per language of
the site: the `Language`, its `state` (`this`, `published`, `draft`, `scheduled`, `trashed`, `missing`), whether it is
switched on, the translation's title and form address, the addresses of a new translation as an empty form
(`createUrl`) and as a copy (`copyUrl`), `canChoose`, `canUnlink` and the translation's key (for `confirmUnlink()`).
They know nothing of content: content builds them with `Hata\Support\Content\EntryTranslationSlots::for($type,
$languages, $records, $trashed, $activeCodes, $current, $fromId, $canCreate, $canLink)` from the records the page
already loaded (no query): the list's rows, the form's header and card and the Positions page's rows.

**Translation chips** (`partials/admin/translations/chips.blade.php`, the list's row and the form's header; receives
`$slots`; the trashed records are passed by the form only). One code per language of the site in a line
that wraps: the record's own filled dark, an existing translation green (published) or amber (draft or scheduled)
linking to its edit page, a trashed one (form only) struck through linking to its read-only page, a missing one dashed
with "+" linking to the create page's empty form (`from` and `locale`; a plain dashed code without `create`); a switched-off
language is dimmed. Each carries `data-test="chip-<code>"` and `data-state` (`this`, `published`, `draft`, `trashed`,
`missing`) and a title naming the language, the state and the record. It makes no query, is always visible (no hover,
so it works on a phone) and replaced the hover grid and the "Add translation" submenu. In the list a trashed
translation counts as missing: its create link opens the trashed record.

**Translations list** (`partials/admin/translations/rows.blade.php`, the form's language card; receives `$slots` and
`$copyFrom`, the language a copy is made from; the user asked for the language box of WordPress and Joomla): a row per
other language of the site, `data-test="translation-row-<code>"`
with `data-state` (`Published`, `Draft`, `Scheduled`, `trashed`, `missing`). A language with a record shows its title
linking to its edit page, its state, an edit button and, for an editable saved record, "Unlink"
(`confirmUnlink(<id>)`). A trashed one is struck through and only links to its read-only page. A language without one
offers "Choose" (the `choose-translation` browser event with the code, an editable saved record) and "Create" (`create`):
a small menu (`flux:dropdown`, `data-test="translation-create-<code>"`) of "Empty form" (the create page with `from` and
`locale`, `data-test="translation-create-empty-<code>"`) and "Copy from <language>" (with `copy=1` too,
`data-test="translation-create-copy-<code>"`); with only one of the two it is a plain button. A switched-off language
is marked. It makes no query.

**Form**: the resource form ([resources](resources.md), "The form", "Translations in the admin", "Publishing in
the admin", "Trash in the admin"). The routes `admin.content.create` (`<admin>/content/<type>/create`) and
`admin.content.edit` (`<admin>/content/<type>/<id>/edit`) keep their addresses and names and draw
`hata::admin.resources.create|edit` (`Hata\Livewire\Admin\ResourceFormPage`) with the parameters `resource` (the
type's key) and `record` (the id); every link is `ContentType::getUrl()` / `Entry::editUrl()`. What content adds:

- **Closed types.** A switched-off type (Site settings → Content types) answers 404 on mount and on every later update
  of a form that was open when it was switched off; its links still build. A record of another type under the type's
  address is 404.
- **Address** (the resource address engine), a full-width field right under the title in the main column (the
  resource default `addressPlacement()` `'title'`, [resources](resources.md), "The address"): the prefix (`/`, the
  language's address prefix, the type's base, the parent's path), the slug, and a saved record's full address as a
  link (the header's "View on site" is the one button); a block type has none. A new record's slug follows its title in the browser
  until the editor types one (the title's `afterStateUpdatedJs('followSlug($state)')`, [forms](forms.md); the rule in
  [resources](resources.md), "The Address card"); an empty slug is made from the title on Save.
- **SEO preview**: the SEO section starts with `SeoPreview::make()` ([forms](forms.md), "SeoPreview"): the address,
  the SEO title (else the title and the site name) and the SEO description (else the excerpt, when the type has one),
  as a search result, read in the browser as the editor types; no request.
- **Publication card**: status and date (none for a taxonomy: a term is always published), and the author select for a
  user with the type's `edit` (`EntryAuthors::options()`, plus the current author). The author is in this card only:
  a type without `publication` shows and writes no author (`authoredInForm()`), whatever its `author` part. A creator without `edit` saves
  drafts only.
- **Language card**: the resource's ("Translations in the admin"): the language, the translations list with Choose
  (`hata::resource-translation-picker`), Create (empty form or a copy) and Unlink; on a saved record a select of its
  own language and those its group lacks, which moves the record on Save (`moveChoices()`, `data-test="record-locale-move"`).
- **Terms**: a section per taxonomy that is on, in the side column, holding the `Terms` field
  (`partials/admin/content/fields/terms.blade.php`, `data.terms_<taxonomy>` = `{ids, new}`; the options from one query
  in the form's language, at most `Terms::OPTIONS_LIMIT` (300) plus any chosen term beyond that). A tree taxonomy is a list of checkboxes
  indented by depth; a flat one shows the chosen terms as chips with an input that filters the existing ones as you
  type, where Enter on a name that matches none adds it as a new term made on Save (only with the taxonomy's
  `create`). A translation and a language move take the terms that have a translation in the new language.
- **Placement card** (`Hata\Support\Content\BlockPlacementCard`, a block type's form, [blocks](blocks.md)) is a form
  card registered by `ContentServiceProvider`.
- **Form cards**: `Hata::formCards('content.<type>')` (and `content.*`, `@blocks`, `@taxonomies`, `@records`), saved in
  `SaveRecord`'s transaction ([admin-extensions](admin-extensions.md)).
- **Read-only**: a viewer with `view` only, or a trashed record (Restore and Delete for good, the resources'
  `restore` and `forceDelete` header actions); Delete moves a record and its subpages to the trash (`DeleteRecord`),
  after a modal naming how many subpages go with it.
- **Header**: "View on site" or "Preview" (the header action `viewOnSite`), never for a block.
- **Cost**: opening the edit form of a page is at most 12 queries (`ContentFormQueriesTest`; 10 now), whatever the
  number of translations or of pages offered as parent.

## Public side

Plain controller and Blade, no Livewire (the user's standing rule: public pages never use Livewire).

**Route.** `routes/web.php`, inside `Route::localized()`: `Route::get('{path}', ContentController::class)->where('path',
ContentRouter::PATH_PATTERN)->middleware(LookUpContent::class)->fallback()->name('content')`, so `content` and
`localized.content` (`{locale}/{path}`).
`PATH_PATTERN` is lowercase slugs joined by `/` (`[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)*`): any other
address (`/favicon.ico`, `/wp-login.php`, `/.env`, `/about_us`, `/про-нас`, `/about//team`, `/About`, `/en/favicon.ico`)
matches neither copy and stays the router's own 404, before any middleware: no session, and the one query for a redirect ([redirects](redirects.md)) (asserted, also in the
cached table). Every path the application can store fits it, so `Entry::url()` never fails the route's parameter check.
Both copies are fallbacks:
every explicit route (admin, Fortify, settings, media, `up`, Livewire, the home page) is tried first, and the prefixed
copy still precedes the plain one, so `/de/about` is the German page `about`, never a default-language page `de/about`
(a first segment equal to a catalogue code or a language's variant is always a language). GET and HEAD only, which changes three answers for
slug-shaped addresses: a POST (or PUT, DELETE) to an unknown one answers 405 instead of 404, as with Laravel's own
`Route::fallback()`; a GET to an address that only has a POST route (`/logout`) answers 404 from the content route
instead of 405 (asserted); an OPTIONS request to an unknown one answers 200 with `Allow: GET,HEAD`. The routes serialize and the compiled
(cached) collection keeps both content routes last. `ReservedSlugs` skips them (they carry `SetContentLocale`, and their
first segment is a parameter).

**Lookup before the session** (`Hata\Http\Middleware\LookUpContent`, on the content routes only, which never serve
Livewire). `HataServiceProvider` puts it in the middleware priority list right before `StartSession`
(`addToMiddlewarePriorityBefore()`), so the router sorts it ahead of the session (after `EncryptCookies` and
`AddQueuedCookiesToResponse`), although the route sits in the `web` group (asserted on both routes). It reads the
language from the address the way `SetContentLocale` does, through the same `ContentLocales` methods:
`codeForPrefix($prefix)` (the `{locale}` parameter, a language's prefix, code or unchosen variant, else the default).
On a GET or HEAD, an address with the wrong first segment (the default language's prefix while the switch is off, no
prefix while it is on, a code or an unchosen variant of a language that uses another prefix) never gets here:
`RedirectToLanguagePrefix`, ordered before it and the session, answers its 301 ([languages](languages.md), Addresses
and Routing); another method arrives as it was sent and is read the same way. A
language that is not added answers 404 here, before the session, and so does one that is off unless the request may
come from a signed-in user (below): that one goes on, and `SetContentLocale` decides after the session. Then `ContentRouter::lookup()`, and the rule
that keeps hidden content indistinguishable from a miss, decided on the request, not on the record
(`LookUpContent::mayBeSignedIn()`: the request carries the cookie named `config('session.cookie')`, or a "remember
me" cookie, `remember_<guard>_…`, with which a user whose session has ended is signed in again once the session
starts; presence is enough, nothing is decrypted):

- **No session cookie** (it cannot come from a signed-in editor): a miss, a record that is not public (draft or
  scheduled) and a redirect to such a record are all the same 404 here, before the session: no session started, no
  cookie, no `site_locale` write, byte-identical responses apart from `Date` (asserted for a draft, a scheduled page, a
  redirect to a draft and a missing path, and for `/wp-admin`, `/xmlrpc`, `/en/no-such-page` and a missing child). A
  public record and a redirect to a public record go on.
- **Session cookie present**: everything goes on, a miss included, with the lookup in the request attribute
  `ContentRouter::LOOKUP_ATTRIBUTE` (null for a miss); the controller answers a miss with 404 without looking again,
  and `resolve()` decides on a hidden record after the session, where an editor gets the preview. A miss and a hidden
  record are then the same 404 after the session (asserted: status, headers apart from `Date` and the cookies' values,
  cookie names, body). Such a miss costs a session read; probing bots send no cookies.

Either way a hit is looked up once.

**Public sources.** `ContentRouter` names no model: it asks the public sources (`Hata::publicSources()`, a registry
of `Hata\Support\PublicSite\PublicSource` entries). Since 6b (decision 111) Hata registers one source,
`resources` (`Hata\Support\Resources\ResourceSource`, order 0), when the resources' registry is built: it answers
every content type and every resource with public pages ([resources](resources.md), "Public pages: routing"); a module
adds its own. `PublicSources::claim($locale, $firstSegment)`
matches the first segment against every source's `bases($locale)` in memory: the source whose base it is answers the
rest of the path, else every source claiming the root (`''`: the pages type, any resource at the root, a module) is
asked for the full path in turn;
an address no source claims is null with no query. The source then answers `lookup()` (before the session),
`resolve()` (for the viewer), `respond()` (the page) and `sitemap()`. Two sources never share a base in any language
of the catalogue: adding a source refuses a base another one claims or a reserved name
(`PublicSources::assertBaseFree()`, or `assertBasesFree()` for several bases with the reserved names and the claims read
once, a `LogicException` naming both owners), except a source whose owners check their own as they register
(`PublicSource::checksOwnBases()`: content's types, resources), and `ContentTypes::register()` refuses a
type whose base a source other than content claims (a resource's among them). The checks run in development, in the
suite and in every Artisan command, never on a web request of a production site (`PublicSources::checksBases()`), so a
normal request pays nothing for them. Records implement `Hata\Support\PublicSite\PublicRecord`
(`isPublic()`, `publicUrl()`, `publicLocale()`; `Entry` does, a resource's record through
`Hata\Support\Resources\ResourceRecord`). Every source's `resolve()` shares one gate, `PublicSource::admit()` (a
record that is not public only for a viewer who may preview it, as a preview; a redirect only to a record the viewer
may see), and `alternatesIn()` builds the alternates over the active languages. A language that is switched off opens
for a user any source allows to preview something (`PublicSource::maySomePreview()`). The rules below are
`ResourceSource`'s for a content type.

**Lookup** (`ContentRouter::lookup($locale, $path): ?PublicLookup`, no viewer, no session):

1. A first segment equal to a registered type's `base($locale)`: the rest is that type's record path (one indexed
   lookup on `type, locale, path`). A bare base is the type's list (`Resource::hasPublicList()`, false for a taxonomy),
   with no query. A type that is switched off keeps its base, and its addresses are looked up at the root in full.
2. Otherwise a record at the root by the full path: the root owners in the registry's order (content types first),
   one query per table (all root content types of `entries` together), whatever its status; trashed records are left
   out. One address space at the root (decision 111): a path is held once across tables.
3. On a miss, one lookup in `resource_redirects` (`resource, locale, path`, joined to the live record): found → a
   `PublicLookup` with `redirect: true` and that record. When every resource asked shares one table and narrows it
   (content types of `entries`), the old path and its record come back in that one query.
4. Null.

`PublicLookup` (`source`, `record`, `redirect`, `list`) is what the address holds before anything is known about the
viewer.

**Resolution** (`ContentRouter::resolve($locale, $path, $viewer, $lookup = null): ?PublicMatch`, the lookup's source's
`resolve()`), in the request's language (`ContentLocales::current()`, set by `SetContentLocale`, which also removes
`{locale}`): takes the middleware's lookup, else looks up itself (direct calls). A record that is not public is null
unless the viewer may preview it (below); a redirect is `PublicMatch::redirect($record->url())` under the same rule; a
record shown loads its public translations and its image.

`lookup()` checks `PATH_PATTERN` again, anchored with `\z` so a trailing newline never matches (for direct calls, and
because MySQL compares paths without regard to case), so a path with a capital letter is never matched by the database. A trailing slash gets the framework's trim, as for every
route of the application (`/admin/` behaves the same): `/about/` shows `/about`. On Apache the `public/.htaccess` from Hata's `stubs/htaccess`
redirects it; on nginx both addresses answer until a redirect rule or the canonical tag (head tags, a later part) is
added. No other normalising.

`PublicMatch` (`source`, `record`, `preview`, `redirectTo`, `list`): `PublicMatch::record($source, $entry, $preview)`,
`::redirect($url)` or `::list($source, $type)`.

**Visibility.** A public record (`isPublic()`) is shown to everyone. A draft or scheduled record resolves only for a
signed-in user who may edit its type (`Resource::allows('edit')`, `<type>.edit`), with `preview: true`; everyone else gets the same 404 as
for a missing page (status, `Cache-Control` and body; no redirect lookup is made for it either). That decision needs the
user, so it is made after the session for a visitor with a session cookie, and before it, like a miss, for one
without (`LookUpContent`, above); either way the hidden record's 404 cannot be told from a miss's. A trashed record is
404 for everyone.

**A language that is switched off** (decision 69) opens only as a preview. `SetContentLocale` lets the request through
when the address is a public record's (`content` route), the language is added, and the signed-in user may preview
something of some public source (`PublicSource::maySomePreview()`: edit some active content type, or some resource with
public pages, whose records then follow the same rule with `<key>.edit`); the language's home page, any other route and
a Livewire update stay 404. The source's `resolve()` then requires `preview` on the record's own type (else 404; the
shared gate `PublicSource::admit()` with `previewOnly`, which resources use too, so an old path there redirects only for
such a viewer) and every page there is a preview, published ones too: the strip says "The language is switched off"
(`content.public.language_off`) for a published record, with `noindex` and `no-store`. The switcher lists only the
active languages. A visitor, a session without a user and a user without `edit` get 404; for a request with a session
cookie that 404 comes after the session (for a language that is not added it comes before), so such a visitor could tell
an added-but-off language from one that is not added, which reveals nothing about its pages.

**Controller** (`Hata\Http\Controllers\ContentController`): null → 404; a redirect → 301 with `Cache-Control: no-cache`
(the old path may be taken by a new record later, so a browser must not keep it for good); a list in a language that is
switched off → 404; else the match's source draws it (`ResourceSource::respond()`: `ResourcePage::show()` draws a content record through its content branch: the view `site.entry`
with the record, the body through `BodyRenderer::render()`, `galleries` (the images of the type's `Gallery`
fields by field name, in the picked order; one query, made only for a record whose gallery holds something; the view
prints each as a grid under the body, every image linking to its file), `pictures` (the record's image, then the
galleries' images, each file once, in one list; no query), `preview` and `editUrl` (the admin edit page, only for a
viewer with the type's `edit`). A preview answers `Cache-Control: no-store`.

**Alternates.** The controller passes `ContentLocales::useAlternates()` the addresses of the group's records that are
public and in an active language (the record itself included when public), in the site's order of languages. For a
viewer who may edit the type the drafts and scheduled translations are included too (the same one query without the
`public()` filter), so the switcher leads an editor to a translation before it is published, where it opens as a
preview; that viewer's `hreflang` lists them as well, which no crawler sees. The
`hreflang` partial prints them plus `x-default` (the default language's address, left out when the default language has
no public translation), and nothing when there is only one. The switcher lists every active language.

**Lists.** A type's bare base (`/posts`) is the list of its public records in the current language, newest first, 12 a
page with "Newer" and "Older" links and no count query (`PublicLookup::list`, `PublicMatch::list()`, the view
`site.list`; no query in the lookup, then the records and their images: two queries). `hreflang` and the switcher lead
to the list in every active language where the type has a base. In a language that is switched off the list is 404 for
everyone (only records preview there). A taxonomy's bare base is 404: its terms are the lists. A term's own address
(`/categories/news`) shows its name, its description and the public records filed under it, of the types the taxonomy
belongs to that are on, the same way (`site.term`, under the preview strip when it is a preview; the term, its
translations, the records and their images, the records loaded with a card's columns only). Only the term's own records
are listed, not those of the terms under it. A record's page lists the terms it is filed under, by taxonomy, each
linking to its page (one query, only for a type with taxonomies).

**Hidden addresses.** A type's base takes that first segment for itself, so a page stored at it (or under it) before
the base existed cannot be reached. The form refuses such new slugs (`isReserved()`); `php artisan hata:content-check`
lists the stored ones (in every language, trashed ones included) and fails when there are any, and
`hata:content-type` says to run it. It also lists every address at the root held by more than one root owner in a
language (content's root types and the resources at the root, trashed records included; one query per root owner and
language, only in a language with more than one), and fails then: stored before v0.23.0, when two root content types
could each hold `/about`, or written around Hata. The lookup answers the earliest registered owner there.

**Templates.** Every public page is rendered through `Hata\Themes\ThemeViews` (`ResourcePage::show()` and `list()`,
`HomeController`): with a theme in use, the theme's view of the page wins (a chain from
the template the type chooses in code (`ContentType::template()`) and the record's template to the type's view to the
theme's general one), and Hata's built-in view below is always the last step, also when a theme view throws while
rendering (`docs/specs/themes.md`, "Choosing the template"). Without a theme the built-in views draw every page, as
before. Hata's built-in views:

- `layouts/site.blade.php`: `<html lang dir>` from the content language, the whole head from `@hataHead`
  (`partials/site/head.blade.php`, printed from the request's `Hata\Support\Seo\PageMeta`, which `ResourcePage` fills: `<title>` (`Entry::documentTitle()`: the `seo_title` alone when set, else the
  title, " - " and the site name; the form's search preview uses the same rule and separator), the description
  (`seo_description`, else the excerpt, else the start of the body, else the site's), `noindex` in preview, the
  canonical (built from the record, never from the request; `?page=N` kept for N > 1; none in preview), Open Graph and
  Twitter tags (none in preview) and `hreflang`), the favicons, the public stylesheet only (`@hataAssets(['resources/css/site.css'])`, from Hata's prebuilt `dist/`, below), never the admin's
  color scheme (it is the admin's only; the page keeps the neutral palette of `theme.css`), a small inline script that sets the `dark` class from the stored appearance (Flux's
  `flux.appearance`, when the visitor has used the admin) or else the visitor's system light/dark preference (no Flux,
  Livewire or admin JavaScript is loaded),
  and a header with the site logo (when one is chosen) or the site name linking to the home page in that language, and
  the switcher.
- `partials/site/language-switcher.blade.php`: a `<details>` with plain links, no JavaScript; each active language links
  to the translation when it is among the alternates, else to that language's home (`ContentLocales::route('home', [],
  $code)`); the current language links to the current page and carries `aria-current`. Absent with one language.
- `site/entry.blade.php`: the preview strip ("Draft", or "Scheduled for <date and time in `hata.panel.timezone`>", a note that
  visitors do not see the page yet, and an "Edit" link), the title as `<h1>`, a small "Edit" link for an editor on a
  published page (guests see neither), the image (current URL, `width`/`height`, the file's alt in the page's
  language), and the body in `.rich-text-content` (the editor's typography: headings, lists, quotes, code, rules, images
  `max-width: 100%; height: auto`), in a column of `max-w-3xl`. The type's own fields are not printed. Strings:
  `content.public.*`.

**Stylesheet.** `resources/css/site.css` is a Vite entry of its own: Tailwind with automatic source detection off
(`source(none)`) and `@source` limited to `layouts/site`, `site/*`, `partials/site/*` and the two logo components, the
shared theme (`resources/css/theme.css`: the dark variant, fonts, zinc, accent and sidebar variables, also imported by
`app.css`) and the body typography (`rich-text-content.css`). Built: about 16.6 KB (4.3 KB gzipped), against about
455 KB (48 KB gzipped) for the admin's `app.css`, which public pages no longer load. A class used in a site template
outside those paths must be added to its `@source` list.

**Cost per page view** (asserted: at most 5 queries more than the home page in the same setup, and at most 5 that read
`entries`, `resource_redirects` or `media`; the home page makes none in the tests):

1. `select * from entries where locale = ? and path = ? and type in (?) and deleted_at is null`
2. `select id, entry_group_id, type, locale, path from entries where entry_group_id in (?) and status = 'published' and
   published_at <= ? and locale in (<active>) and deleted_at is null` (the public translations; skipped on a site with
   one active language, which has neither `hreflang` nor a switcher: a plain page there is one query, asserted)
3. `select * from media where id in (?)`, the record's image, only when it has one
4. `select * from media where id in (…)`, the body's images, only when the body has any
5. `select * from media where id = ?`, the site's share image (`hata.seo.image`), by primary key and remembered for the
   request, only when the page has no shareable image of its own and a site image is set

Plus the site logo (one query, only when a custom logo is chosen) and, for a signed-in viewer, what the user and
permission checks cost. The figures exclude the session's own queries, which depend on the session driver and are the
same as for the home page. Content queries per branch (asserted): without a session cookie a miss is two (1 and the
redirect lookup), a draft or scheduled page one, a redirect to a draft two, none of them starting a session; with a
session cookie the same counts plus the session's and the user's own queries; a public redirect two; a bare base none;
an address that is not slug-shaped never reaches the controller.

### What a record hands a view

A view prints a record without working anything out; these make no query:

- `$entry->publishedOn()`: the publication date in words in the site's timezone, for a type that is a feed (flat,
  with a publication date); null for a page, a term and a record without a date.
- `$entry->breadcrumbs()`: a list of `array{label, url}` after the home page: the type's list when it has one
  (`ContentType::listUrl($locale)`, null without a list), then the record itself with `url` null. A page's parents
  are not in it (that would be a query).
- `$entry->displayFields()`: the type's own fields as rows (`Hata\Support\Content\DisplayFields`), each
  `array{name, label, kind, value}`. `kind` is `text` (a toggle is Yes or No, a select its option's label),
  `multiline` (print escaped with `white-space: pre-line`), `html` (an `HtmlString`), `date` (in words, the stored
  date in `iso`) or `color` (`#rrggbb`). Empty fields are left out, and so are files, galleries, links, menus and
  repeaters. A field without a translated label shows its name in words. A resource's public fields go through the
  same presenter (`DisplayFields::forForm()`, [resources](resources.md)), which adds a relationship `Select` (`text`,
  the related record's title) and a relationship `Repeater` (`rows`).

### Extending public pages

A module adds to any public page without replacing its view, through two targeted registries on the base of the
admin's ([admin-extensions](admin-extensions.md), "Public pages"), with the targets `content.*`, `content.@records`,
`content.@taxonomies`, `content.<type key>` (and `resources.*`, `resources.<key>`, a module source's `<source>.*`):

- `Hata::publicViewData()->on('content.posts')->add('related', fn (array $context): array => [...])`: more
  variables for the view, the closure getting the page's variables (`entry`, `type`, …; on a list `type`, `records`).
  A name of Hata's ("What a template receives" in [themes](themes.md)) cannot be replaced: a `LogicException` in
  `local` and `testing`, dropped with one logged warning elsewhere.
- `Hata::publicMeta()->on('content.*')->add('schema', fn (PageMeta $meta, array $context) => ...)`: changes to the head
  after the page filled it.
- `Hata\Events\PublicPageResolved` (`sourceKey` `resources`, `record` a `ResourceRecord` wrapping the `Entry`, or
  null, `list` the `ContentType` of a type's list) is dispatched before the view renders, for a module that only
  listens (breaking in v0.23.0: it was `content` and the bare `Entry`).
- A content type is a resource, so it may also override the resource's public hooks in its own class:
  `publicViewData()`, `publicMeta()`, `publicListViewData()`, `getPublicPages()` ([resources](resources.md), "Public
  pages: the page and the list"); they run after Hata's own content variables are built and before the modules'
  hooks. A type's list shows `publicPerPage()` records a page (12).

They apply to every record, term and home record and to a type's list drawn by `ResourcePage` (its content branch
builds today's variables: `entry`, `body`, `terms`, `galleries`, `pictures`, `records`; the generic record page's
variables of the same names have another shape, so content keeps its own), through `Hata\Support\PublicSite\PublicPage::prepare()`, after the head is filled and before the
view renders. No hook added on any target: no registry is built, no closure runs.

### Head tags: `PageMeta` and `@hataHead`

`Hata\Support\Seo\PageMeta` is bound `scoped`: a controller fills it (`setTitle`, `setOgTitle`, `setDescription`,
`setCanonical`, `setImage`, `setType`, `setNoindex`) and `@hataHead` (the partial `hata::partials.site.head`, printed by
`layouts/site`) reads it. Fallbacks are applied when the head is printed, not when it is filled: no title means the
site name, no description means the site's description for the current content language (`hata.seo.description`), no
image means the site's share image (`hata.seo.image`, a media file of `PageMeta::IMAGE_EXTENSIONS`: png, jpg, jpeg,
webp). A description is normalised (tags stripped, entities decoded, whitespace collapsed, cut to 160 characters on a
word boundary with "…"). `og:type` is `website` for a taxonomy and for a hierarchical type (pages) and `article` for a
flat type. A preview (`noindex`) prints no canonical and no Open Graph tags. The twitter card is `summary_large_image`
with an image, else `summary`. `ResourcePage` fills it for Hata's pages; a theme or module writes `@hataHead` once in its layout and
fills `PageMeta` from its controller.

### Structured data: `PageMeta::schema()`

Decision 131. A page describes itself to search engines in JSON-LD (schema.org): `PageMeta::schema(string $key, ?array
$data)` puts a block under a key, the same key again replaces it, null removes it, `schemas()` reads them. `@hataHead`
prints one `<script type="application/ld+json">` with an `@graph` of all (`schemaJson()`), and nothing on a `noindex`
page (a preview, a theme preview, Hata's introduction, an error page). `<` and `>` are escaped (`JSON_HEX_TAG`), so a title
holding `</script>` cannot leave the element. Empty values (null, `''`, an empty list, a nested node with only its `@type`)
are left out, and so is a block without an `@type` or with nothing besides it.

What Hata prints itself (`Hata\Support\Seo\SiteSchema`), before the type's `publicMeta()` and the modules' hooks, which may
replace or remove each by its key:

| Key | Block | Where | From |
|---|---|---|---|
| `organization` | `Organization` | the home page of every language | the site's name, address and light logo; the site adds its contacts (below) |
| `website` | `WebSite` | the default language's home only: a search engine reads it at the domain's root alone | the site's name and address, the language |
| `breadcrumbs` | `BreadcrumbList` | a record's page with two steps or more: `Entry::breadcrumbs()`, or the resource page's trail | the last step has no address: it is the page itself |
| `article` | the type's `schemaType()` | a content type that names one: null by default, `BlogPosting` for Hata's posts; `Article` and `NewsArticle` are the others search engines know | title, `contentDescription()`, the record's own image (never the site's), `published_at` and `updated_at` in the site's timezone, the site as the publisher |

- No author: Hata's pages show none, and the data says only what the visitor can see. A site that shows one adds it in
  `publicMeta()`.
- A page (hierarchical) has no breadcrumbs: `Entry::breadcrumbs()` makes no query, so its parents are not known. A list has none
  either: its trail is one step.
- A page replaced by `getPublicPages()` gets only what its hooks add.
- A home drawn without a home record (the theme's own home, Hata's plain home) runs no `publicMeta()` and no hooks: its view
  changes a block itself, `app(PageMeta::class)->schema('organization', …)`. A site with a route of its own for `/` gets neither
  `organization` nor `website`, since `HomeController` does not run.
- A block that cannot be written as JSON (`NAN`) is reported to the log, and the page prints no structured data.
- **Cost:** no query; on the home page the site logo's, shared with the layout that prints the logo.

```php
Hata::publicMeta()->on('resources.products')->add('product', fn (PageMeta $meta, array $context) => $meta->schema('product', [
    '@type' => 'Product',
    'name' => $context['record']->name,
]));
```

Contacts are the site's to add, since Hata does not know which [global fields](global-fields.md) hold them:

```php
Hata::publicMeta()->on('content.home')->add('contacts', fn (PageMeta $meta) => $meta->schema('organization', [
    ...$meta->schemas()['organization'],
    'telephone' => global_field('phone'),
]));
```

Tests: `tests/Feature/Seo/StructuredDataTest.php`, `tests/Unit/Seo/PageMetaTest.php`.

**Scoped services are resolved per call.** `PageMeta` and `HomePage` live for one request, but the router keeps a
controller instance for as long as it lives, so a controller never holds a scoped service in its constructor: it takes
them as method arguments (`__invoke(Request $request, PageMeta $meta)`) or `app()`. Tests reset the scoped instances
before every request (`Tests\TestCase::call()`).

### The home page

`/` (route `home`, inside `Route::localized()`, `Hata\Http\Controllers\HomeController`) is answered by a chain:
**the site's own `/` route** (a site's `routes/web.php` loads after Hata, so its `Route::get('/')` replaces
Hata's; the other languages' `/{locale}` homes stay Hata's, and `ContentLocales::route('home')` falls back to `url('/')`
when the site's route took the name `home`; `HomePage::isHatasIn()`) → **the home record of the language** (the home
page's type, "The home page type"), when public there → while a home record exists in some language, **the theme's
unpublished home** (`home/unpublished/<HomeType::unpublishedTemplate($locale)>`, then `home/unpublished/default`) →
**the theme's home view** (`home.blade.php`, `$record` null) → **Hata's plain home or introduction**. `HomePage::resolve($locale)` returns a `Hata\Support\Content\Home` (`record`:
the `ResourceRecord` to draw, `view`, `entry`: the language's home record public or not) from the first step that
answers; the steps after the site's route are `HomePage::steps()`, a list of closures, so a later release adds a step
without changing the chain.

- **Cost** (asserted): with the home type on, one `entries` query (`HomePage::lookup()`: the type's records, the
  language's first, `limit 1`), plus one for its image when the language's record has one; the same one query tells
  the plain home from the introduction (a record of another language comes back when the language has none). With the
  home type off (`hata.content.home` null) no `entries` query at all (`SiteWithoutContentTest`).
- **The home record**, when public in the language, is rendered by `ResourcePage::show(..., home: true)` as a content
  record: canonical and alternates at each language's home address (it has no address of its own: `/home` is a
  404), the head from its title, SEO title and description, excerpt or body and image, then the type's `publicMeta()`;
  the blocks' home context (`forHome($record)`); the view by `ThemeViews::home($record, …)`: the template its type
  chooses in code (`template($record)`, `home/<key>.blade.php`) → the editor's template (the Template select, which
  lists the files of the theme's `home/` folder; never the manifest's `templates`) → the theme's `home.blade.php` → the record's chain (`theme::types.home.entry`,
  `theme::entry`, `hata::site.entry`). It gets what a record's view gets (`entry`, `body`, `galleries`, `pictures`, …,
  "What a record hands a view"), `record` (the same entry, so `home.blade.php` reads `$record` with or without one)
  and the type's `publicViewData($record)`. Home variants are the theme's `home/<key>.blade.php` files (`home/promo`),
  picked by the editor or by `template($record)` (by `$record->locale`, say); `templates/` is not the home's.
- A home record that is not public in its language (a draft, scheduled, no record in that language) leaves that
  language to the theme's unpublished home: `home/unpublished/<key>` for the key `HomeType::unpublishedTemplate($locale)`
  returns (null by default; a key whose file is missing is skipped), then `home/unpublished/default`, then the theme's
  home view (`$record` null), else the plain home. The view gets `record`/`entry` null, `hint` and `hintUrl` (never
  the unpublished record), no extra query; the other languages keep their public homes. "View on site"
  on the home form opens `ContentLocales::route('home', [], $record->locale)` while the record is public there
  (`HomeType::getPublicUrl()`; none for a draft: the address would draw the plain home).
- **The plain home** (`hata::site.home-plain`, a home record exists in some language, none public here): the site
  name as the heading and the language's site description (`PageMeta::description()`) in `layouts/site`'s reading
  column (`content` section), with the site's neutral look. Indexed, with the home canonical, and listed in the
  sitemap, so a live site never shows Hata's introduction to its visitors.
- **The Hata introduction** (`hata::site.home`, while no home record exists in any language, or the home type is off),
  full width in `layouts/site` through its `page` section: a headline, what Hata is, "Open the admin"
  (`admin.dashboard`, for users with `admin.access` only) and "Documentation" (the GitHub repository, for everyone), a
  line on filling in the home page (Home page in the admin menu), six feature cards and a Laravel/Livewire/MIT strip,
  in the language of the address (`hata::content.public.home.*`). It is `noindex` (no canonical, no Open Graph), and
  the sitemap leaves the homes out while it is drawn. Its palette is the `home-*` tokens in `resources/css/site.css`
  (light and dark), with system font stacks and inline SVG only, no query of its own. The site description is not
  printed on it (it stays the head's description).
- A user who may edit the home page (`home.edit`, `HomeType::allows('edit')`) sees a hint strip on both and on a
  theme's home without a record (`hint`: `'fill'`, "Fill in the home page", while no home record exists; `'unpublished'`,
  "The home page is not published in this language", otherwise; `hintUrl`: the home form in the language,
  `HomeType::getUrl('index', ['locale' => …])`, linked "Open the home page"); none with the home type off.
- `hata::welcome` no longer exists (breaking, v0.3.0): a site that overrode `vendor/hata/welcome.blade.php` loses it.

### Sitemap and robots

`GET /sitemap.xml` (route `sitemap`, registered when `hata.seo.sitemap` is true, env `HATA_SITEMAP`, default true) is
declared `->withoutMiddleware('web')`: no session, cookies or locale, so a proxy can cache it.
`Hata\Support\Seo\Sitemap` builds it from cursors with no bodies: the homes
first, then `ResourceSource::sitemap()`: content's lines (`Hata\Support\Content\ContentSitemap`, no query when no
content type is on), then the other resources', then a module source's (each `<url>` line built by
`Sitemap::url()`). The homes and content's lines:

- every active language's home (its `lastmod` is its home record's `updated_at` where that is public, else the latest
  public record of its language: one more query, only for such a home: `ResourceSource::newestPerType()`; the home
  records come by one query without bodies, `HomePage::all()`, none with the home type off) (none while no home record
  exists and the stored theme has no home view: the introduction is `noindex`); every public record of an active
  routable type in the sitemap (`inSitemap()`; the home type is not routable: its records are the homes), a group of translations written together with `xhtml:link` alternates
  (rows ordered by group and language); the list of a type with a base and `hasPublicList()` that has a public record in the language (a
  taxonomy has none by default); every term of a taxonomy in the sitemap with a public record of an active type
  filed under it, whether or not that type is in the sitemap. Public means the page opens: a type's own
  `getPublicEloquentQuery()` counts (`Hata\Support\Content\PublicEntries`, a subquery in the same statements, no query
  more). The other resources' lists and records ([resources](resources.md), "Public
  pages: the sitemap and `resource_records()`").
- Headers: `Content-Type: application/xml; charset=utf-8`, `Cache-Control: public, max-age=3600` and `Last-Modified`
  from one query: the latest of `entries.updated_at` (trashed included), the latest `published_at` that has come (a
  scheduled record goes live without a write), the latest `entry_groups.updated_at` (linking and unlinking a translation
  touch the groups, not the records, since that is not an edit) and the `updated_at` of the settings that change the
  sitemap (`Sitemap::SETTINGS`: `content_locales`, `content_default_locale`, `content_prefix_default`,
  `content_disabled_types`, `features`, `theme`; the media probe's stored-only settings are left out) and of the marker
  `sitemap_changed_at`, which `SiteSettings::put()` rewrites whenever one of those is stored or removed (a removed row,
  such as a language's address prefix reset, leaves no `updated_at` behind), and the latest of the
  other sources' `lastModified()` (content types are covered by that query and skipped; the other resources' is one query per public
  resource table, [resources](resources.md), "Public pages: the sitemap and `resource_records()`"). A matching
  `If-Modified-Since` gets 304 and no body is built. Moving a page bumps its descendants' `updated_at` (`PathPrefix::replace()`),
  so `lastmod` follows a move; filing a record under other terms touches it (the `Terms` field's save).
- **The finished XML is kept** (`Hata\Support\Seo\SitemapFile`, `storage/framework/hata-sitemap`) and sent again while
  nothing it is made of has changed (46,000 URLs: 5.2 s to 0.14 s). `Sitemap::version()` decides, read on
  each request that is not a 304: the last change above, the address asked at, the languages, the settings and features as
  the request applies them, the theme's home, the deployed code (its folder and the cached config's and routes' times), the
  number of `entries` and the newest id (a delete for good leaves no date; one query, none without a content type), and each source's
  `sitemapVersion()` ([admin-extensions](admin-extensions.md)). One that answers null, as a module's source
  does until it says otherwise, leaves the sitemap built on each request, streamed as before; so do a site with no
  last change and a disk that cannot be written.
  - A copy is kept only from a minute after the last change (`SETTLED_AFTER`: a save not yet committed, or one from a
    server whose clock is behind, does not move the last change) and for an hour at most (`LIFETIME`, the `max-age`).
  - One request builds, under a lock of the file system; those that came meanwhile wait and get its file, within that first
    minute too. The file is put in place whole, in one step.
  - It is on each server's own disk and checked against the database, so several servers need nothing shared. At
    most two files, http and https, of the host in `APP_URL`; another host is answered without one, so `APP_URL` must
    be the address visitors use.
  - Not seen, for up to that hour: rows changed around the models without their `updated_at`, and a model's own global scope
    that depends on something else.
- Known limit: one file; there is no split into several files past 50,000 URLs.

`GET /robots.txt` (route `robots`, `hata.seo.robots`, env `HATA_ROBOTS`, default true), also without the `web` group,
answers `User-agent: *` / `Disallow:` and, when the sitemap is on, `Sitemap: <url>/sitemap.xml`;
`Cache-Control: public, max-age=86400`, no query. It never names the admin path (`HATA_PANEL_PATH` may hide it).
`hata:install` deletes Laravel's stock `public/robots.txt` when unchanged, because the web server would serve it first
([package](package.md)). `sitemap.xml` and `robots.txt` are reserved slugs.

## Tests

`tests/Feature/Admin/Lists/ContentColumnsTest.php`, `tests/Feature/Admin/Forms/EntryFormCardsTest.php` and `tests/Feature/Content/ContentTypePartsTest.php` cover the registered columns, the form cards and `without()` (with each part off: the form, the list, the public page, its cards and head; the stored value kept; the creator of a new term or of a new record of a type without authors). In the terms column the `data-test="term-records-<id>"` marker sits on an inner span, no longer on the cell.

`tests/Feature/Seo` (`PageMetaFallbackTest`, `HeadTagsTest`, `SitemapTest`, `RobotsTest`),
`tests/Feature/Content/HomePageTest.php`, and the `SeoRoutesOff` suite (both routes switched off before the routes
load, so a site serving its own files gets 404 from Hata).

`tests/Feature/Content/PublicContentTest.php`: a page in the default language and its translation under the prefix, a
nested path, a record under a type's base and the bare base, the trailing slash, addresses that cannot be content (the
router's 404 with one query for a redirect and no session), `GET /logout`, `url()` for the deepest and longest stored shapes, the cost
on a one-language site, the hidden record's 404 equal to a missing one, the image, the SEO title, the
rendered body, no Livewire or script files, the public stylesheet instead of the admin's; preview (draft, scheduled and trashed are 404 for a guest and a user without
`pages.edit`; the strip, `noindex`, `no-store` and the edit link for an editor; the scheduled date in the site's
timezone; the Edit link on a published page); `hreflang` (public translations in active languages, `x-default`, none for
one, no `x-default` without the default language), a page in a switched-off language (404 for a visitor, a session
without a user and a view-only user; a preview with the strip, `noindex` and `no-store` for an editor; the home
page, a miss and a language not added still 404), a draft previewed with a "remember me" cookie alone and the 404
for a forged one, and the switcher (an unpublished translation linked only for an
editor); `/de/about`; languages off or not added; no leak of
alternates into the next request; redirects in both languages, to a draft only for an editor, after a `move()`; every
other route unchanged (by the router's match), reserved slugs, `url()` from the route without a query, the compiled route
cache; the query budget and the cost of a miss and a redirect; `LookUpContent` ordered before `StartSession` on both
routes, slug-shaped misses answered with no cookie, no `site_locale` and at most two queries, hidden content (draft,
scheduled, a redirect to a draft) answered exactly like a miss with and without a session cookie, the session still
started for a public page and a public redirect, an editor with a session still previewing; a trailing newline never matched by `lookup()`; the list's "View on site"
and the form's "Preview".
`tests/Feature/Admin/Content/EntryIndexTest.php`: access (guest, 403, unknown type), the sidebar item and group, tabs
and counts, Cyrillic search, tree order and indent for three levels (with an `about-us` sibling), title sort and back to
the tree, the list's language (every language by default with the code per row and the trees in the
site's order, the chosen one in the session, fallback), bulk trash, restore and delete for good with their
permissions and confirmations, emptying the trash for the listed languages, the picks dropped by a filter, the row's language codes and their links, the trash listing records, the one-language
site, the Create button, trash/restore/delete for good with their permissions and confirmation texts, the row menu, empty
states, the query string, the search term cut at 200 characters, the same query count for 5 and 20 rows, the hourly
prune, the indent only on the full tree, that the create and edit pages authorize, `edit` or `create` without `view`
opening the list, the sidebar item and a record, and the translation form refusing a source the actor may not view.
`tests/Feature/Admin/Content/HomeTypeTest.php`: the home page type registered from the config (no address, the
template kept), the first content menu item for those who may view it, `home.view`/`home.edit` only (registry, sync,
role matrix), `create` as `edit` and no delete for a super-admin either, the list address opening the create page of
the default language with nothing written, then the language's edit page or a translation of the group, saving on the
page without a back link, a new language's record joining the group (with and without `from`), a second home in a
language refused, the create lock taken and released, a viewer sent to an existing home or the dashboard, the Gate
refusing delete/forceDelete/restore of a home to a super-admin, no unlink, link or move (card and actions), no Delete on
the form and `DeleteRecord` refused, no row in Site settings → Content types, the key
`home` refused for a site's type, a config naming another type refused, and nothing of it with the config null.
`tests/Feature/Content/MakeHomeTypeTest.php`: `hata:home` writes the class (sectioned fields, registers) and the config
line, replaces only the `content` section's `home` line, adds the line to a config without one, refuses an existing class, and hands the line over for a config of another
shape.
`tests/Feature/Admin/Content/ContentFormTest.php`: the content form on the resource pages: creating a post with its
fields, terms, author and template, a page's addresses equal to `getUrl()`, a language not on the site 404, editing
and its errors, the parent options, a translation filled from its source (parent mapped) and the redirect to an
existing translation, the language card's Choose, Create and Copy, view-only, a creator's drafts, a trashed record
read-only with Restore, trash with children, another type's record 404, the form
cards of `content.*` (not `resources.*`), a type's local and shared fields, the Placement card, Review Focus 3 (a
gallery's images in one query). `ContentFormQueriesTest`: the edit form of a page costs at most 12 queries (the
baseline before 6a; 10 now). `LanguageMoveTest`: moving a saved record to another language (the parent mapped, the
slug free, the old address a redirect, refused with pages under it, a stale form never moving it back).
`ContentTypeSwitchTest`: a switched-off type closed on its addresses and on an open form's next update, its links
still built.
`tests/Feature/Admin/Content/EntryTranslationsTest.php`: a saved record's language changed on Save (nothing stored
before, the old address redirecting to the new one), the parent's translation and a free slug in the new language, the
refusals (a language the group has, in the trash too, one not on the site, a page with pages under it, no `edit`, a
trashed record); choosing an existing record (candidates, search, the emptied group gone, `updated_at` kept), a chosen
record leaving its former translations, the refused links, the permissions and 404s; unlinking a translation and the
record itself (the copy of the shared values, the others staying together) and its refusals.
`tests/Feature/Admin/Content/ContentTypeSwitchTest.php`: switching a type off and on (records kept), the refusals
(pages, an unknown type, no `settings.edit`), a type that is off (404 in the admin and on the site, no menu item, its
base still reserved, the media usage named without a link), and the settings tab (the list, the confirmation, the
reload, no Save button, the permission).
`tests/Feature/Content/TaxonomiesTest.php`: categories and tags as taxonomies of the posts (on and off with them), a
category made on the trimmed form and published at once, a post filed under terms of its language with a typed tag
made or found by name, a term of another language refused, no new tag without `edit`, the terms a translation and a
moved record take, a term in use keeping its language, the list's terms column and filter and a taxonomy's record
count, the sidebar order, the public list (order, language, pages, `hreflang`, 404 for a taxonomy's base), a term's
page and the terms on a record's page, a trashed and a deleted term, everything gone while the type is off, and the
query counts of a list and a term page.
`tests/Feature/Blocks/RepeaterFieldTest.php` (fixture `Tests\Fixtures\Content\CarouselsBlockType`): a repeater's
rows stored and read back without the row keys, validation per row and of the row count, the images of the rows as
usages and a deleted file emptied in every row, the rows copied into a translation, the registration mistakes (shared,
and the refused sub-fields), and the form's add, move and remove actions saved in their order, a row's error, and a
read-only form left alone. `tests/Feature/Forms/RowsFieldWalksTest.php` (the row core's walks), `RowActionsByPathTest.php`
(every row action and its refusals, by path, on a page, a hidden or disabled list's too) and `RichTextInRowsTest.php`
(fixture `FaqsBlockType`: rich text in rows, the editors' keys and bound paths after a move and a removal, folding, a
failed save opening a folded row, again after it was folded, a record whose stored rows hold a string and a null).
Builder: `tests/Feature/Forms/BuilderFieldTest.php` (declaring, storage and form shapes, an unknown kind, junk items,
validation at the blocks' paths, a block's link, the kinds' limits, search text, headers),
`BuilderRowActionsTest.php` (add by kind, the limits, a block's rows by path, duplicate, an unknown kind),
`BuilderMediaTest.php` (fixture `LandingType`: usages of a hero's image, an editor image and a row's gallery, a
deleted file emptied in a block's row, a link in a block) and `tests/Feature/Content/BuilderInContentTypeTest.php`
(save and reload, the picker and folded blocks, a failed save, keys and folds kept across a save, a translation's
copy and its folded blocks, a read-only form's folds, the search index, labels),
`tests/Feature/Content/BuilderSearchTest.php` (the admin list finds a hero's title, a text block and a nested answer,
not an unknown kind; not without `searchable()`; the reindex command; a searchable repeater; a resource's builder).
`tests/Feature/Blocks/MenuItemsFieldTest.php` (fixtures `NavigationsBlockType`, a menu of at most eight items, and
`TeasersBlockType`, a repeater of cards with a required `Link` and an optional `Link`): a three-level tree stored with
each link holding only its target, a fourth level and too many items refused, refused and accepted URLs, only groups of
routable types (a trashed target accepted) and only types with a list, every linked group checked in one query, the tree
copied into a translation with labels kept per translation, a shared menu and a menu in a repeater refused, the tree
actions through the real form (add, nest, move, indent, outdent, remove, then save), no fourth level offered, an item
placed by a drag (by ids, with its children, the refusals), the bars naming each item and where it leads, the
titles of the linked records loaded in one query, the record picker (language, routable types, the chosen group
handed back), a link in a repeater's row at its nested path, an empty optional link stored as null, a read-only form
left alone, and the ids kept on update.
`tests/Feature/Content/GalleryFieldTest.php`: a gallery field on the public page (the picked order, images only) and no
media query for an empty one, with the fixture type. The site's own types need no tests: `Tests\TestCase` runs every
test with the pages type alone, whatever `config/hata.php` lists (and drops those types' permissions from the role
defaults), so adding a type never changes a test's result; a test that needs another type registers a fixture.
`tests/Feature/Console/CheckContentAddressesTest.php`: `hata:content-check` passing, listing the pages at and under
another type's base, and the addresses held by more than one root owner.
`tests/Feature/Console/MakeContentTypeTest.php`: the generator on copies of the project's own config and language
files (the class, the config entry, the lines in both languages), the options, every refusal changing nothing, and a
file of another shape left alone.
`tests/Feature/Content/ContentRegistryTest.php`: the registry and `pattern()`, the types of the config list in its order, a duplicate key and invalid bases refused, `pages`, the permissions after a
sync and for the editor, every field kind's round trip and rules, shared and local fields, media ids.
`tests/Feature/Models/EntryTest.php`: public/scheduled/trashed visibility, the unique indexes, translations, the
tree, the null-on-delete keys, `url()`, `fieldValue()` and the search index. The
test-only `Tests\Fixtures\ProductsType` (`tests/fixtures/ProductsType.php`) has one field of every kind with
`price` shared; tests register it themselves.
`tests/Feature/Admin/Content/RichTextComponentTest.php`: the editor component's binding config (no `wire:model` on the page), the image button only with `media.view`, read-only without a toolbar. The editor itself runs only in a browser and has no automated test; `isContentEdit()` and `normalizeHref()` were checked once with a Node script against the installed Tiptap (the extension manager's plugins on a headless editor), not kept in the suite. The form's browser side (the slug following as typed, the SEO preview's text, leave-page warning, Ctrl/Cmd+S, scrolling to an error) has no automated test either; `ContentFormTest` checks what the server draws and answers for them (the watcher, `slugFromTitle()` with no query, the free slug on Save, the preview's markup).
`tests/Feature/Content/BodyTest.php`: hostile inputs as a dataset with the exact output, allowed markup kept, Cyrillic round trip, long body, a body of `&` under the form's limit kept whole, `mediaIds()`, `withoutMedia()`, rendering (one query, versioned URL, dropped images, alt fallback, no query without images).
`tests/Feature/Content/ContentPathsTest.php`: content on the address engine: slugs from titles, numbering (trashed
included), reserved names, type-scoped paths, `ResourceSlug` for a page (a trailing newline, the message for a holder in
the trash), moving descendants (redirects, the same query count for 2 and 50 descendants, none on a title-only save,
redirect rows that already exist, `PathPrefix::replace()` with a table prefix) and a block's internal slug.
`tests/Feature/Actions/Content/EntryTrashTest.php`: trashing a tree (one instant, out of `public()`, the path still
taken, `descendantsCount()`), the same query count for 2 and 30 descendants, restoring exactly what was trashed
together (`RestoreRecord`), deleting for good (every trashed record under the page, the count
equal to `descendantsCount()`, redirects, usages, an emptied group, a group kept for another language), no live record
under a trashed one, the address free again after a delete for good (a new `about` with a child `team`), a live record
refused, permissions, pruning through `PruneRecordTrash` (31 and 29 days, a child trashed 40 days ago with or without its parent, a record under
a pruned one trashed after the cut-off), `hata:resources-prune-trash` and its schedule, a file deleted while its record is in the
trash, and a record restored between the purge's selection and its delete surviving with its usages and redirects. `tests/Feature/Models/MediaUsageTest.php` checks that `forgetAll()` reaches
a trashed record and a `Setting`; `tests/Feature/Localization/ContentLanguagesTest.php` the language removal rule.
`tests/Feature/Actions/Content/SaveEntryTest.php`: create (group, path, author, cleaned body, usages, a redirect row
taken over), update (slug and parent moves, type and language kept), translate (group, `copyFor()`, parent mapping),
a creator without `edit` (publishing refused, translating from `copyFor()` makes them the author, a translation leaving
the shared values and their usages alone while their own new record sets them), `edit` or `create` alone passing
`viewAny`/`view`, a descendant
path pushed past 255 characters (slug and parent), a trashed record not updated, the existing translation returned
(also trashed, also after losing the race: a query listener inserts the competing
record right after the action's own look-up, once failing validation and once the unique index), publishing dates
and the timezone, shared fields, tampered values as a dataset (nothing stored), permissions, the policy,
`EntryAuthors`, and usages and `forgetMedia()` for every kind (a test type with a file field, a gallery and a shared
gallery).

## Known limitations

- None known. (The redirect from the default language's prefix used to start a session; since decision 88
  `RedirectToLanguagePrefix` answers it before the session.)

## Not included yet

Splitting the sitemap past 50,000 URLs.
