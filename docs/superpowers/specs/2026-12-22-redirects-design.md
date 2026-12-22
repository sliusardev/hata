# Redirects: old address → new one

Date: 2026-12-22. Target: v0.36.0. Status: **released in v0.36.0**, the scope approved by the owner; "Call" marks the author's
decision, open to correction. Roadmap item 3.

## Intent

A site that moves to Hata has old addresses in Google, in letters and on other sites. Hata already keeps the old address
of a record that was renamed inside it (`resource_redirects`), but nobody can say "this address of the previous site is now
that page". Today it takes code.

**Goals**
- An editor adds a pair "old address → new address" in the admin; it works at once.
- Hundreds are added in one go, by pasting a list or from an import command.
- A page that works costs nothing: redirects are looked up only when the answer would be 404.
- One hop and no loops.

**Non-goals of v1:** patterns and regular expressions (Call: a list covers a move, and a wrong pattern breaks a site quietly);
a log of addresses not found (bots would write to the database on every request; later, sampled); redirects between domains
(the web server's work).

**Anti-goals:** a redirect that hides a living page; sending a visitor to another site because of a crafted address.

## Approaches

1. **A table read at the moment of a 404: chosen.** Free for working pages, and a real page always wins.
2. A middleware before every request: a query or a cache read on each page for something rare.
3. A config file. Fast, but an editor cannot change it.
4. More rows in `resource_redirects`. It points at records by key and is cleaned with them; an address typed by hand is another thing.

## Data

**`url_redirects`**: `source` (string 2048, as shown), `source_hash` (char 64, unique: SHA-256 of the normalised source, because
MySQL cannot index 2048 characters), `target` (string 2048), `status` (301 or 302, 301 by default), `is_active`, `note` (nullable),
`hits` (unsigned, 0), `last_hit_at` (nullable), timestamps.

**Normalising a source:** the path only, the host of this site dropped, percent-decoded, one leading slash, no trailing one,
no doubled slashes, letter case kept. A source with a query (`/index.php?id=5`) keeps it, its parameters sorted; the lookup
tries path and query first, then the path alone.

**A target** is a path on this site, or a full `http(s)` address. Anything else is refused, `//host` too.

## Where it runs

In the rendering of a 404 (`NotFoundHttpException`), before the theme's error page:

- Every miss is caught there: Hata's wildcard, addresses the wildcard does not accept (`page.html`), other routes.
- Only `GET` and `HEAD`, only on public addresses: not under a panel's path, not Livewire, not `/f/…`, not a request that
  wants JSON.
- One query by hash (two values in one `IN`). None found: the 404 as today.
- **A hidden record answers like a miss** (`LookUpContent`): the redirect is looked up in both cases alike, so it tells nobody
  that a draft exists.
- The visitor's query is carried over unless the target has one. `Cache-Control: no-cache`, as Hata's other redirects, so a
  mistake can be put right.
- The hit is counted after the answer is sent (`defer`).

**Known limit:** an address the web server answers itself (a file in `public/`) never reaches PHP.

## Admin

A core resource `redirects` ("Redirects"), menu group Administration, permissions `redirects.view/create/edit/delete`.

- **List:** old address, new address, on/off, hits, last hit; search by both; a filter "never used".
- **Form:** one field a row. The target is typed. Picking it from the site's pages would need the `Link` field, which a
  resource's form refuses today: later, if editors miss it.
- On saving it says, in plain words: the source already has a redirect; the source equals the target; the source
  is a page that opens now, so the redirect would never run (a warning, not a refusal).
- **Chains:** when A → B is saved and B → C exists, A is stored to C; when C becomes a source, what pointed at it follows. A
  loop is refused.
- **Paste a list:** a header action with a text field, a pair a line, separated by a tab, a comma or `→`. It shows what will be
  added, what is repeated and what is wrong before anything is stored. At most 5,000 lines.
- For import commands: `Hata\Redirects\Redirects::put(array $pairs)`, the same checks in batches.

## Cost per request

A page that opens: nothing. A 404: one indexed query, and one deferred update when it hits. Asserted by a test.

## Tasks

1. Table, model, normalising, `Redirects::put()`, chains and loops.
2. The 404 hook, with tests for every kind of miss, query strings, HEAD, drafts, languages with and without a prefix.
3. The resource and pasting a list; a look in the browser.
4. Spec `docs/specs/redirects.md`, the guide, the decision.

## Done when

- 305 pasted pairs all answer with one 301 to a page that opens.
- A page created later at an old address opens instead of redirecting.
- An open redirect cannot be made from an address (`//evil.com`, `/\evil.com`, an encoded newline).

## Open questions

- Should an editor get it, or administrators only? Call: administrators; a role can be given it.

## Changes

- 2026-12-22: written.
- 2026-12-22, while building:
  - **A column `target_path_hash`**: without it, finding what points at a new source would read the whole table. And
    `search_index`, which a core resource's search needs.
  - **A middleware for two kinds of addresses.** `/index.php?id=5`, the design's own example, never becomes a 404: PHP takes
    `index.php` for this site's front controller and the home page opens. An address without its language's prefix is
    first sent to the prefixed one, where no redirect is written. Both are looked up before that; one query, only for them.
  - **The visitor's query is carried only when the redirect was found by the path alone.** Found with its query, that query
    has done its work, and carrying it on could lead back to the same redirect.
  - **The rules are in the model**, not in the resource, so any code that saves a redirect keeps them.
  - **"Never used" is a tab**, not a filter: a filter compares a column with a value, and a tab shows its count.
  - **`put()` never overwrites** an old address that has a redirect, so an import run again keeps what an editor changed.
  - **After the final review:** a chain stops at a page that opens, or `/a → /b` would leave a living `/b` for wherever a
    sleeping `/b → /c` points; circles through a language's prefix are refused; a single save takes the same lock as a list.
  - **Not covered: `/?p=12`** (WordPress without pretty addresses). It opens the home page, and looking it up would cost a
    query on every visit of the home page with a query, an advertisement's among them.
