---
title: Company and search engines
description: Enter the company's contacts once, for search engines, the header and the footer, and describe your pages in JSON-LD.
---

Search engines understand a page better when it describes itself. Hata prints such a description (JSON-LD) with `@hataHead`, so a
theme has nothing to do. Whether a search engine shows more because of it is the search engine's choice.

## The company

**Site settings → Company** holds the kind of company, its legal name, phones, email, social networks and address. Every field is
optional. The street, city and region are per language.

The same data is for your theme, in the language of the page:

```blade
@php($company = hata_company())

@foreach ($company->phones as $phone)
    <a href="{{ $company->phoneUrl($phone) }}">{{ $phone }}</a>
@endforeach

@if ($company->address())
    <p>{{ $company->address() }}</p>
@endif

@foreach ($company->links as $link)
    <a href="{{ $link }}" rel="noopener">{{ parse_url($link, PHP_URL_HOST) }}</a>
@endforeach
```

Also there: `name`, `legalName`, `phone()` (the first one), `email`, `street`, `city`, `region`, `postalCode`, `country` and
`countryName()`.

## What Hata describes itself

| Where | What |
|---|---|
| the home page | the company, and in the default language the site |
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

A package does the same from outside with `Hata::publicMeta()->on('resources.products')->add(…)`.

The same key replaces a block and `null` removes it, Hata's own included: `organization`, `website`, `breadcrumbs`, `article`. Empty
values are left out. A theme's home page without a home record runs no hooks: call `schema()` in its view. Describe only what the visitor sees on the page: search engines treat the rest as cheating.

To check a page, paste its code into Google's Rich Results Test or the validator of schema.org.
