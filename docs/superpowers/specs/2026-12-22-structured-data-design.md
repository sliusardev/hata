# Structured data for search engines

Date: 2026-12-22. Target: v0.38.0. Status: **released in v0.38.0**, the scope approved by the owner; "Call" marks the author's
decision, open to correction. Roadmap item 5.

## Intent

Search engines show a site better when its pages describe themselves in JSON-LD: who the company is, where the page sits,
what an article or a product is. Hata has the place for it (`PageMeta`, `Hata::publicMeta()`), but every theme and module
would have to write the block itself.

**Goals**
- The organisation, breadcrumbs and articles are described with nothing to do in the theme.
- The shop adds products through the same door.
- Everything printed is true: only what the page itself shows or the owner entered.

**Non-goals:** ratings and reviews; an editor for JSON-LD in the admin; types nobody asked for (events, recipes, FAQ): a site adds them
from code. **Nothing promises a richer result in Google**: that is Google's choice.

**Anti-goal:** describing what the visitor cannot see on the page; search engines treat it as cheating.

## Approaches

1. **`PageMeta` holds the blocks and the head prints them: chosen.** One door for Hata, themes and packages.
2. A ready library of schema types (`spatie/schema-org`). Hundreds of classes for four small arrays.
3. In the theme. What there is today: forgotten in half of them.

## API

`PageMeta::schema(string $key, ?array $data)`: a block under a key; the same key again replaces it, null removes it. `schemas()`
reads them. `@hataHead` prints one `<script type="application/ld+json">` with an `@graph` of all.

- Printed with `JSON_HEX_TAG`, so a title holding `</script>` cannot leave the block.
- Nothing on a page marked `noindex` or on a preview.
- Empty values are dropped; a block left without what its type needs is dropped whole.

```php
Hata::publicMeta()->on('resources.shop-products')->add('product', fn (PageMeta $meta, array $context) => $meta->schema('product', [...]));
```

## What Hata prints itself

| Block | Where | From |
|---|---|---|
| `Organization` | the home page | the settings below, the site's name and logo |
| `WebSite` | the home page | the site's name and address, the page's language |
| `BreadcrumbList` | a record's page and a list, when there is more than one step | the breadcrumbs the page already has |
| `BlogPosting` | content types that say so (`ContentType::schemaType()`; Hata's posts do) | title, dates, image, description; the author only when the site shows one |

**Settings:** a page "Company" in Site settings, one field a row: legal name, kind (`Organization` or `LocalBusiness`), phones, email,
address (per language), links to social networks. All optional; none filled, the block has the name, address and logo only.

**The same data for themes:** `hata_company()` gives a theme the phones, address and links for its header and footer, so they are entered
once (Call: that is the larger everyday use of this page).

The fields each type needs are checked against Google's and schema.org's documentation when this is built.

## Cost per request

No query: breadcrumbs, image and settings are read already. A test asserts it. About 1 KB on the page.

## Tasks

1. `PageMeta::schema()`, printing, escaping, previews.
2. The "Company" page, `hata_company()`, `Organization` and `WebSite`.
3. Breadcrumbs and `BlogPosting`; content types and resources alike.
4. Spec (a section of `docs/specs/content.md` and `site-settings.md`), the theme guide, the site's guide, the decision.

## Done when

- The home, a nested page, a post and a resource's record pass Google's Rich Results Test and schema.org's validator (by hand,
  with invented data, pasted as code).
- A title with quotes, `</script>` and Cyrillic is printed intact and harmless.

## Open questions

- Several branches with their own addresses: not in v1 (Call); one company, one main address.

## Changes

- 2026-12-22: written.
- 2026-12-23: checked against Google's documentation while building. `WebSite` is read at the domain's root alone, so it stands on
  the default language's home, not on every home.
- 2026-12-23: a list has no breadcrumbs: its trail is always one step, and Google asks for two. Nor has a nested page of the pages
  type: `Entry::breadcrumbs()` makes no query, so its parents are not known. A nested record of a resource has its whole trail.
- 2026-12-23: an article has no author at all: Hata's own views show none and cannot tell whether a theme does.
- 2026-12-23: **the "Company" page and `hata_company()` are dropped** (owner): a fixed set of fields fits no second site. In their
  place come global fields, which the site declares in code (decision 132, spec global-fields). `Organization` has the site's name,
  address and logo, and a site adds its contacts with `publicMeta()`. `LocalBusiness` is the site's to name as well.
