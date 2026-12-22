# Global fields

> The admin address is `config('hata.panel.path')` (default `admin`); `/admin` in this spec stands for it.

A record has the fields its type declares; the whole site has its global fields: phones, opening hours, a registry code, a file.
The site and its modules declare them in code, an administrator fills them in, themes print them. Hata declares none. Decision 132.

## Declaring

`Hata::globalFields()` (`Hata\GlobalFields\GlobalFields`, a [registry](admin-extensions.md) like the others, listed by `hata:admin`), in
a provider's `boot()`:

```php
Hata::globalFields()->add('contacts', fn (): array => [
    Section::make('site.contacts')->schema([
        Textarea::make('phones')->label('site.phones')->translatable(),
        TextInput::make('hours')->label('site.hours')->translatable(),
        TextInput::make('edrpou')->label('site.edrpou'),
    ]),
]);
```

- `add(string $key, Closure $components, int $order = 100, string|Closure|null $permission = null)`, or a `GlobalFieldGroup`. The
  closure runs at most once per request, and only when a field is read or the page is opened: keep queries out of it.
- **Components** are those of a page's form ([forms](forms.md)): sections, tabs and every field a page takes, so no `Link` and no
  `MenuItems`. With many fields put them in `Tabs`; `persistTabInQueryString()` opens the same tab again after Save, which reloads the
  page. Rows (`Repeater`, `Builder`) hold one value for all languages: `translatable()` is refused on them.
- **Names** are unique over all groups. A second one is a mistake: a `LogicException` in `local` and `testing`, elsewhere the later
  field is left out and a warning logged once. A module gives its names a prefix (`shop_delivery`).
- **Labels** without `label()` are `hata_pages.global-fields-settings.fields.<name>` of the site's `lang/<locale>/hata_pages.php`.

## Reading

`global_field(string $name, mixed $default = null)` in the page's language; `app(GlobalFieldValues::class)->get($name, $locale)` in
another. Values are as a block's fields are (`FieldValues`): a `MediaFile` its `Media`, a `Gallery` a list of `Media`, a `RichEditor` an
`HtmlString`, rows a list of arrays, another field its stored value.

- A `translatable()` field without a value in the language has the default language's, then the field's `default()`.
- Empty rows and galleries are `[]`; anything else empty is null, so `@if` and the fallback work. So is an unknown name.
- A value whose field changed its kind since counts as not stored (`Hata\Forms\StoredValue`, shared with theme settings); rich text is
  cleaned again as it is read.
- **Cost:** no query; one for the files of all global fields together, when the first field holding files is read.

## The page

Site settings → Global fields (`/admin/settings/global-fields`, `admin.pages.global-fields-settings`, order 15, permission
`settings.edit`; `Hata\Livewire\Admin\Settings\GlobalFieldsSettingsPage`): the groups in their order, one form, one Save. While no group
is declared there is no tab (`Page::isAvailable()`) and the address answers 404. A group with a `permission` is drawn, and saved, only
for a user it allows; a user none of the groups allows has no tab.

- Saving is `SettingsPage`'s ([site-settings](site-settings.md)): only changed fields are stored, so a `default()` nobody touched is
  not. An emptied field loses its row and has its default again.
- Per language, the active languages are edited and only the changed ones written: one that is off, or that another administrator
  saved meanwhile, keeps its value.
- A field takes at most 60,000 bytes as JSON, all languages together (the column is a MySQL `text`; about 10,000 Cyrillic letters): more
  is an error on the field.
- `TextInput::password()` is stored encrypted, never sent to the browser, and written only when typed. It cannot be `translatable()` or `numeric()`.

## Storage

A row of `settings` per field, `field.<name>`, stored-only (it reaches no config). A field that leaves the code keeps its row, unread.
Files record their use (`MediaUsage`, the field `field.<name>`): the media library names it "Global field: <label>" with a link to the page, and
deleting the file empties the field.

## Tests

`tests/Feature/GlobalFields/GlobalFieldsTest.php`.
