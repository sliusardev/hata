# Redirects

Old addresses that lead to new ones, kept in the admin: a site moves to Hata, and what Google, letters and other sites
link to goes on working. The old address of a record renamed inside Hata is another thing, kept by itself
(`resource_redirects`, [resources](resources.md)).

Code: `src/Redirects`, `Hata\Models\UrlRedirect`, `Hata\Resources\RedirectResource`,
`Hata\Http\Middleware\RedirectOldAddresses`. Decision 129.

## Data

**`url_redirects`**: `source` and `target` (2048), `source_hash` (unique) and `target_path_hash` (index), SHA-256 of the
normalised addresses because MySQL cannot index 2048 characters; `status` (301 or 302), `is_active`, `note`,
`search_index`, `hits`, `last_hit_at`. Morph name `url_redirect`.

**A source** (`OldAddress`) is compared in one form: the path without this site's host (with or without `www.`),
percent-decoded, one leading slash, none trailing or doubled, its letter case kept; a query is kept with its parameters
sorted. `%`, `?`, `#`, spaces and the like stay encoded, so reading the text again gives the same address. Another site's
address and one with a control character are refused.

**A target** (`NewAddress`) is a path of this site, kept as typed, or a full `http(s)` address; a full address of this site
becomes its path. `//host`, a backslash, a control character, `..` and a user name before the host are refused. A site in a folder
takes only what is under it for its own. The `Location`
header is encoded.

**Saving an `UrlRedirect`** by any code normalises both and throws `InvalidAddress` (`$reason`, `$field`, `text()`) for a
pair that cannot work.

## One hop, no circles

`RedirectGraph` settles every active redirect as it is saved: a target that is redirected itself is replaced by where that
leads, and what pointed at a new source follows it. A circle is refused. Queries are carried as a visitor's would be. One
that is off leads nothing on until it is switched on. What is stored is the settled target, so changing a later redirect
does not move an earlier one that was settled through it.

- **It stops at a page that opens.** `/a → /b` stays while a page opens at `/b`, though `/b → /c` is stored: that one does not
  run. When the page is gone, a visitor of `/a` makes two hops.
- **Language prefixes count.** `/old → /ua/old` is a circle where Ukrainian has no prefix, and is refused. Should the prefix
  setting change later and make a circle of a stored pair, the 404 is left.
- **One change at a time**: saving takes the lock `hata:redirects` and a transaction.

## Where it runs

`AnswerMisses`, a renderer of `NotFoundHttpException` before the theme's error page ([themes](themes.md)): whoever answered
404, the content wildcard, the router or a route of the site. So a page that opens always wins and costs nothing, and a hidden record
and a miss are answered alike.

- Only `GET` and `HEAD`, no request for JSON, and not under a panel's path, Livewire's or the public forms'.
- One query: the hash with the query and the hash of the path; the first one wins. The visitor's query goes along when the
  redirect was found by the path alone and the target has none. A query that is not text, or that would make the target too long, is left out.
- `Cache-Control: no-cache`, so a mistake can be put right. The hit is counted after the response (`defer`).
- A failure (the table is not there yet) is reported and the 404 stays.

Two kinds of addresses never reach a 404 of their own, so the middleware `RedirectOldAddresses` (on `Route::localized()`
routes, before the session and `RedirectToLanguagePrefix`) looks them up, one query each:

- `/index.php?id=5`: PHP takes it for this site's front controller and the home page would open.
- A content address whose language should have another prefix (`/old` where addresses begin with `/uk`). Only when no public
  page opens at the right one.

**Known limits:** a file in `public/` is answered by the web server and never reaches PHP. `/?p=12` (WordPress without
pretty addresses) opens the home page.

## Admin

`/admin/redirects`, a core resource, in Administration (25), permissions `redirects.view|create|edit|delete`; the role
`admin` has them, `editor` has not.

- **List:** old and new address, on or off, times used, last used; search by either address or the note; the tab "Never
  used".
- **Form:** the old address, the new one, the kind (301, 302), a note; beside them the switch and the numbers. What is wrong
  is said on its field.
- **A warning, not a refusal,** after saving a redirect from an address that opens now or belongs to the admin
  (`LivingPages`). A route of the site with parameters is not counted: it may answer or not.
- **"Paste a list"** (`paste`, needs `redirects.create`): a pair a line, parted by a tab, an arrow, a comma, a semicolon or a
  space (`PastedList`), at most 5,000 lines. An empty third column or one with 301 or 302 is dropped; what is added is
  permanent. The second step shows what will be added, what is there already and what is
  wrong, and nothing is stored before it.

## For code

```php
use Hata\Redirects\Redirects;
use Hata\Redirects\RowState;

$list = app(Redirects::class)->put(['/old.html' => '/new', '/shop.php?id=5' => '/shop/item-5']);

$list->count(RowState::Added);
$list->rows(RowState::Wrong); // each with source, target and problem
```

`put()` takes a map or a list of pairs, runs in one transaction under a lock, and costs a few queries for every 500 pairs, and
a lookup of the page for each redirected address a pair leads to. An
old address that has a redirect keeps it, so an import may run again. `check()` gives the same answer and stores nothing.

## Tests

`tests/Feature/Redirects/{RedirectsTest,AnswerMissesTest}.php`, `tests/Feature/Admin/Redirects/RedirectResourceTest.php`.
