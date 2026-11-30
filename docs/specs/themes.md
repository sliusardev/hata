# Themes

A theme gives the public site its own look without editing or overriding a Hata file. It is a folder in the site's
themes folder; Hata reads it, and writes into that folder only through `make:theme`. Design:
`docs/superpowers/specs/2026-11-26-themes-design.md`.

## The folder

The themes folder is `config('hata.themes.path')`, by default `base_path('themes')` (the suite points it at
`tests/fixtures/themes`). Every theme is a folder of its own; only `theme.php` is required:

```
themes/nyam/
  theme.php                       the manifest: what makes a folder a theme
  functions.php                   optional: plain functions, required once when the theme is in use
  src/                            optional: the theme's classes, namespace Themes\Nyam\
  layouts/, home.blade.php, entry.blade.php, list.blade.php, term.blade.php, types/, terms/, templates/,
  errors/, partials/, lang/, assets/
```

## Keys

The key is the folder name and must match `ThemeRepository::KEY_PATTERN`, `/^[a-z0-9]+(-[a-z0-9]+)*$/D` (lowercase
letters and digits, joined by single hyphens; the `D` modifier refuses a trailing newline). A numeric template key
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
| `settings` | a list of `Hata\Support\Content\Fields\Field` with unique names | none |

`Hata\Themes\ThemeManifest` (readonly) holds what was read: the entries above plus `key`, `path` and `broken`;
`templatesFor($typeKey)` gives the templates offered for one content type (`key => label`), `setting($name)` one
setting's field.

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
`settings: the name "phone" is used twice.`, `templates: "Bad Key" is not a key …`), its name (or key), and no
templates or settings. A broken theme is listed with its reason and cannot be activated; nothing is thrown. What
PHP cannot catch (a compile-time fatal in `theme.php`) is outside the guard.
