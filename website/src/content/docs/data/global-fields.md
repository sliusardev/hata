---
title: Global fields
description: Fields of the whole site, such as phones or opening hours, declared in code and printed anywhere.
---

A page has its own fields. What belongs to the whole site (phones, opening hours, a registry code, a price list) is a global field.
You decide which there are.

## Declare them

In `app/Providers/HataProvider.php`, in `boot()`:

```php
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Hata;

Hata::globalFields()->add('contacts', fn (): array => [
    Section::make('Contacts')->schema([
        Textarea::make('phones')->label('Phones')->translatable(),
        TextInput::make('hours')->label('Opening hours')->translatable(),
        TextInput::make('vat')->label('VAT number'),
    ]),
]);
```

They appear in **Site settings → Global fields**. Until you declare one, that tab is not there. No migration is needed.

With many fields, put them in tabs. One Save stores all of them, and `persistTabInQueryString()` brings you back to the open tab after it:

```php
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;

Hata::globalFields()->add('company', fn (): array => [
    Tabs::make()->tabs([
        Tab::make('Company')->id('company')->icon('building-office')->schema([
            TextInput::make('legal_name')->label('Legal name')->translatable(),
        ]),
        Tab::make('Phones')->id('phones')->icon('phone')->schema([
            Textarea::make('phones')->label('Phones')->translatable(),
        ]),
    ])->persistTabInQueryString(),
]);
```

`translatable()` gives a value per language. A list of rows (`Repeater`) works too, with one value for all languages.

## Print them

```blade
@foreach (preg_split('/\R/', global_field('phones', '')) as $phone)
    <a href="tel:{{ preg_replace('/[^+\d]/', '', $phone) }}">{{ $phone }}</a>
@endforeach

{{ global_field('hours') }}
```

You get the value in the language of the page, or the default language's when that one is empty. The second argument is what to print
when there is nothing.

| Field | What you get |
|---|---|
| `MediaFile` | the file: `->url()`, `->altFor($locale)` |
| `Gallery` | a list of images |
| `RichEditor` | HTML ready to print with `{{ }}` |
| `Repeater` | a list of arrays |
| other fields | the value |

Reading costs no query, and one for all the files together.

## From a package

A package adds its own group in the same way. Give its field names a prefix, such as `shop_delivery`: a name can be used once. A
group may ask for a permission:

```php
Hata::globalFields()->add('shop', fn (): array => [/* … */], permission: 'shop.settings');
```

For settings that need a page of their own, write a settings page instead.
