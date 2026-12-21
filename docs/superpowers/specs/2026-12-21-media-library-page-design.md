# Media library on the shared Page API — design and plan (v0.31.0)

Owner rule (2026-12-12, "everything on the shared API", roadmap item 8): **wrapper only.** The media library's shell
becomes a `Hata\Pages\Page` (route, menu, permission, title, width, registry modify/remove) with its own `render()`;
islands, folder tree, crop/replace, picker, locks and queues stay untouched, no move onto Tables/Forms. Optimize/move
pages are wrapped the same way if free. Measure queries and response time before and after; if `Page` interferes with
islands, fix `Page` generically or leave media a plain component; never break media for uniformity.

## Today

- `/admin/media` = SFC `hata::admin.media.index` (1784 lines, anonymous class, not analysed by PHPStan), route
  `admin.media.index` in `routes/admin.php`, menu item added by hand in `HataServiceProvider`
  (`AdminMenuItem('media', …, 'admin.media.index', media.view, 'content', 900, 'admin.media.*')`).
- `/admin/media/optimize`, `/admin/media/move`: SFCs on `Hata\Livewire\Admin\MediaBatchPage extends Component`,
  `can:media.edit`, opened from Settings → Media.
- `/admin/media/{media}/crop`: SFC with a route model binding, `can:update,media`.
- `media/zip`, `media/direct-check`, `media/{media}/source`: controllers.

## Calls (for the owner)

1. **The library becomes `Hata\Livewire\Admin\Media\MediaLibraryPage extends Page`**, a class file (a Page must be a
   class-string; an anonymous SFC class can't be registered). The PHP part of the SFC moves into it verbatim; the
   markup moves to `resources/views/admin/media/index.blade.php`, drawn by `render()`. Bonus: PHPStan level 7 now
   analyses the library (fixes it finds are in scope).
   Key `media`, address stays `/admin/media`, route name becomes `admin.pages.media` (no compat, every reference
   renamed: picker link, menu, tests). Title `hata::media.index.title`, icon `photo`, group `content`, sort 900,
   permission `media.view` (own page: `addOwn`, permission locked), width as today. The hand-made menu item goes away:
   the page's own item replaces it. A site removes or modifies it as any page (`Hata::pages()`).
2. **Optimize and move become Pages too** (`MediaOptimizePage`, `MediaMovePage`; `MediaBatchPage` then extends `Page`),
   kept out of the menu with a new generic `Page::shouldRegisterNavigation(): bool` (Filament's name; default true),
   permission `media.edit`. Addresses `/admin/media-optimize`, `/admin/media-move` (Page routes are `<admin>/<key>`;
   no compat). Routes `admin.pages.media-optimize` / `-move`.
3. **Crop stays a plain component** at `/admin/media/{media}/crop` (`admin.media.crop`): a Page has no route
   parameters, and a record page is a resource's job, not this release's. Zip, direct-check and source stay
   controllers under `admin.media.*`.
4. **Menu highlight**: the Media item stays active on crop (today's `admin.media.*`): a new generic
   `Page::navigationActiveRoutes(): list<string>` (extra route patterns; default none) — the library returns
   `['admin.media.*', 'admin.pages.media-optimize', 'admin.pages.media-move']`.
5. **Measured before/after** on the demo (a folder of ~200 files): queries per first load and per Livewire update
   (select a file, open a folder, upload), and server time. The Page base adds the form/table/widget/action traits; if
   any of them costs a query or a measurable ms on a page that uses none of them, that is fixed in `Page` generically
   (lazy), not worked around in media.

Unchanged: islands (decision 53), the folder tree, details panel, uploads, picker, locks, queues, `media.*`
permissions, Settings → Media.

## Plan (one implementer task on Opus + inline work)

**Task 1 (Opus subagent):** baseline measurements (call 5) → `shouldRegisterNavigation()` and
`navigationActiveRoutes()` on `Page`/`Pages`/menu with tests → `MediaLibraryPage` (call 1) → optimize/move on Page
(call 2) → rename route references → PHPStan on the moved code → focused tests (`tests/Feature/Media*`, pages, menu,
browser-free) → measurements after, reported side by side.

**Inline (me):** specs `media.md`, `hata-pages.md`, `admin-menu.md`; decision 123 + CLAUDE.md line; `package.md`
upgrade notes for v0.31.0 (route names and the two addresses); website guide if a page names these routes; demo check.

**End:** full suites (SQLite/MySQL/PostgreSQL in parallel + Browser), one final Fable review, a fix wave if needed,
browser pass of the library, then merge/push/tag v0.31.0 after the owner's yes.
