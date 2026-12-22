---
title: Structured data
description: Describe your pages to search engines in JSON-LD.
---

Search engines understand a page better when it describes itself. Hata prints such a description (JSON-LD) with `@hataHead`, so a
theme has nothing to do. Whether a search engine shows more because of it is the search engine's choice.

## What Hata describes itself

| Where | What |
|---|---|
| the home page | the organization (name, address, logo), and in the default language the site |
| a record under a list or another record | breadcrumbs |
| a post | the title, dates, image and description |

Previews and pages kept out of search results describe nothing.

A content type of your own with articles says so:

```php
public function schemaType(): ?string
{
    return 'BlogPosting'; // or Article, NewsArticle
}
```

## Your own blocks

Add a block under a key, in a content type's or a resource's `publicMeta()`:

```php
use Hata\Support\Seo\PageMeta;
use Illuminate\Database\Eloquent\Model;

public function publicMeta(Model $record, PageMeta $meta): void
{
    $meta->schema('product', [
        '@type' => 'Product',
        'name' => $record->name,
        'sku' => $record->sku,
    ]);
}
```

To add your contacts to the organization, take its block and extend it, here from [global fields](/data/global-fields/):

```php
Hata::publicMeta()->on('content.home')->add('contacts', fn (PageMeta $meta) => $meta->schema('organization', [
    ...$meta->schemas()['organization'],
    'telephone' => global_field('phone'),
]));
```

A package does the same from outside with `Hata::publicMeta()->on('resources.products')->add(…)`.

The same key replaces a block and `null` removes it, Hata's own included: `organization`, `website`, `breadcrumbs`, `article`. Empty
values are left out. A theme's home page without a home record runs no hooks: call `schema()` in its view. Describe only what the visitor sees on the page: search engines treat the rest as cheating.

To check a page, paste its code into Google's Rich Results Test or the validator of schema.org.
