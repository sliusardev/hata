# Making a theme from a finished HTML template

This guide is all you need to turn a static HTML and CSS template into a Hata theme. Follow the steps in order. You
write Blade views styled with Tailwind classes, and need no CSS of your own, no PHP classes and no queries. The full
reference is [specs/themes.md](specs/themes.md); you do not need it for a normal theme.

This is the recommended way, not the only one. A theme is the site developer's code and may use anything: its own
CSS, Bootstrap or another CSS framework, its own JavaScript, Alpine, Livewire components of the site. See "Other ways"
at the end. What stays true in every theme is what Hata prints for it: the head, the blocks, the records.

## What a theme is

A theme is a folder in the site: `themes/<key>/`. Hata gives every view its data ready to print, so a view is the
template's HTML with the sample text replaced by variables.

| The template has | The theme gets |
|---|---|
| one HTML page with `<head>`, header and footer | `layouts/main.blade.php` (the frame of every page) |
| the header and the footer | `partials/header.blade.php`, `partials/footer.blade.php` |
| an article or a text page | `partials/article.blade.php` (used by `entry.blade.php`) |
| a list of posts or cards | `list.blade.php`, `term.blade.php`, `partials/record-card.blade.php` |
| the home page | `home.blade.php` |
| a "not found" page | `errors/404.blade.php` |
| its look | Tailwind classes in the views; `resources/css/theme.css` only switches Tailwind on |
| images, fonts | `assets/` (`assets/img/…`) |
| button labels and other fixed words | `lang/<language>/trans.php` |

A site that sells through [Hata Shop](https://github.com/sliusardev/hata-shop) draws the shop's pages on top of this: its
[theme guide](https://github.com/sliusardev/hata-shop/blob/main/docs/theme-guide.md) lists them.

## Step 1. Create the starter

Run in the site's folder (the key is lowercase letters, digits and hyphens, and starts with a letter):

```
php artisan hata:theme my-theme --name="My Theme"
```

This writes a **working** theme into `themes/my-theme/`. Every file you need already exists. Your job is to put the
template's HTML into these files and style it with Tailwind classes. Do not create a theme by hand, and do not rename
or delete the files. The starter's own class names (`site-header`, `card`, …) belong to its plain stylesheet, which
Step 2 removes: replace them with Tailwind classes as you go.

## Step 2. Tailwind and the assets

In this guide a theme is styled with Tailwind's utility classes written in its views, so you write no CSS rules of
your own and do not copy the template's stylesheet: read what each element of the template looks like and give it the Tailwind classes
that draw it (`class="mx-auto max-w-6xl px-5"`, `class="rounded-2xl border border-stone-200 bg-white p-6"`). Use
Tailwind's own colours, sizes and fonts (`stone-900`, `text-xl`, `font-serif`), not values measured from the template.

1. Create `resources/css/theme.css` in the theme with exactly this, and delete the starter's `assets/css/theme.css`:

```css
@import "tailwindcss" source(none);

@source "../../**/*.blade.php";

@theme {
    --color-accent: #c2410c;
}

@layer components {
    .prose { @apply text-lg leading-8 text-stone-700; }
    .prose > * + * { @apply mt-5; }
    .prose :is(h2, h3) { @apply mt-10 font-serif text-2xl font-semibold text-stone-900; }
    .prose a { @apply text-accent underline; }
    .prose ul { @apply list-disc space-y-2 ps-6; }
    .prose ol { @apply list-decimal space-y-2 ps-6; }
    .prose img { @apply rounded-2xl; }
}
```

   `--color-accent` is the design's one brand colour (`bg-accent`, `text-accent`). The `.prose` rules are the only CSS
   a theme writes (with the block copied below): they style the editor's text, whose tags carry no classes. Keep them
   `@apply` lines.

2. The site's Vite builds it. Once per site, `vite.config.js` lists every theme's entry among its inputs:

```js
import { existsSync, readdirSync } from 'node:fs';

const themeInputs = existsSync('themes')
    ? readdirSync('themes')
          .flatMap((key) => [`themes/${key}/resources/css/theme.css`, `themes/${key}/resources/js/theme.js`])
          .filter((path) => existsSync(path))
    : [];

// in laravel({ input: [...] }) add: ...themeInputs
```

3. Run `npm run build` after every change to a view's classes (or keep `npm run dev` running).
4. Copy the template's images and fonts into `assets/` (for example `assets/img/`). In a view, a file of the theme is
   always printed with `theme_asset()`, never with a plain path:

```blade
<img src="{{ theme_asset('img/logo.svg') }}" alt="">
```

5. A script of the theme, if the design needs one, is `resources/js/theme.js`, built the same way.

### The editor's images, videos, tables and sections

The editor also writes figures (an image placed at the start, centre or end, at a quarter, half or three quarters of
the text, with text wrapped beside it), video embeds, tables and collapsible sections. Their layout is not a utility
class anyone writes: copy this block, unchanged, at the end of `resources/css/theme.css` (after the `@layer`, outside
it). It is the same block as Hata's own `resources/css/rich-text-content.css` and the starter's `assets/css/theme.css`,
scoped to the record's text (`.prose`) and the Text block's (`.hata-block-body`). It sets no colours: add the borders',
the table header's and the caption's colours after it, as the starter does (`:is(.prose, .hata-block-body) :is(th, td,
details) { border-color: …; }`). Without the block a video still keeps 16:9 (Hata draws its frame with that minimum),
but images ignore their placement and width, and a wide table overflows a phone.

```css
/* hata:rich-text-markup:begin
 * The layout of the markup the editor writes (figures, video embeds, tables, collapsible sections). Colours are not
 * here: Hata's look follows the block, and a theme copies the block (the starter's theme.css and the theme guide hold
 * it with the theme's own scope; a test keeps them in step) and gives it its own colours.
 *
 * Figures: an image with its optional caption (figure[data-align][data-width] > img + figcaption) and a video
 * (figure.hata-embed > div.hata-embed-frame > iframe, drawn by BodyRenderer). A figure without data-width is full
 * width, without data-align centred. Alignment only places a figure (start or end: at that edge, the text continues
 * below it). With "Wrap text" (data-wrap, only beside a start or end alignment) the figure floats to that edge from
 * 40rem up and the text flows beside it: at its width (25/50/75 %), or without one at the image's own size (never
 * enlarged) and at most half the text. Headings, tables, rules, sections and figures that do not wrap start below the
 * floats. On a phone nothing floats, a quarter-width image takes half the text and the wider ones the whole.
 */
:is(.prose, .hata-block-body) {
    display: flow-root;
}

:is(.prose, .hata-block-body) figure {
    width: 100%;
    margin-inline: auto;
}

:is(.prose, .hata-block-body) figure[data-width='25'] {
    width: 25%;
}

:is(.prose, .hata-block-body) figure[data-width='50'] {
    width: 50%;
}

:is(.prose, .hata-block-body) figure[data-width='75'] {
    width: 75%;
}

:is(.prose, .hata-block-body) figure[data-align='start'] {
    margin-inline: 0 auto;
}

:is(.prose, .hata-block-body) figure[data-align='end'] {
    margin-inline: auto 0;
}

:is(.prose, .hata-block-body) figure > img {
    display: block;
    max-width: 100%;
    height: auto;
    margin-inline: auto;
}

:is(.prose, .hata-block-body) figure[data-align='start'] > img {
    margin-inline-start: 0;
}

:is(.prose, .hata-block-body) figure[data-align='end'] > img {
    margin-inline-end: 0;
}

:is(.prose, .hata-block-body) figure[data-width] > img {
    width: 100%;
}

:is(.prose, .hata-block-body) figcaption {
    margin-top: 0.6em;
    font-size: 0.875em;
    line-height: 1.5;
    text-align: center;
}

:is(.prose, .hata-block-body) figure[data-align='start'] > figcaption {
    text-align: start;
}

:is(.prose, .hata-block-body) figure[data-align='end'] > figcaption {
    text-align: end;
}

@media (min-width: 40rem) {
    :is(.prose, .hata-block-body) figure[data-wrap][data-align='start'] {
        float: inline-start;
        margin-inline: 0 1.5rem;
        margin-block-end: 1rem;
    }

    :is(.prose, .hata-block-body) figure[data-wrap][data-align='end'] {
        float: inline-end;
        margin-inline: 1.5rem 0;
        margin-block-end: 1rem;
    }

    :is(.prose, .hata-block-body) figure[data-wrap]:is([data-align='start'], [data-align='end']):not([data-width='25'], [data-width='50'], [data-width='75']) {
        width: fit-content;
        max-width: 50%;
    }

    /* An image whose file is gone has no size of its own: its block keeps a width. */
    :is(.prose, .hata-block-body) figure[data-wrap]:is([data-align='start'], [data-align='end']):not([data-width='25'], [data-width='50'], [data-width='75']) > img:not([src]) {
        width: 16rem;
        max-width: 100%;
    }

    :is(.prose, .hata-block-body) > :is(h2, h3, h4, table, .hata-table, hr, details),
    :is(.prose, .hata-block-body) > figure:not([data-wrap]:is([data-align='start'], [data-align='end'])) {
        clear: both;
    }
}

@media (width < 40rem) {
    :is(.prose, .hata-block-body) figure[data-width='25'] {
        width: 50%;
    }

    :is(.prose, .hata-block-body) figure:is([data-width='50'], [data-width='75']) {
        width: 100%;
    }
}

/* A video keeps its ratio (16:9 unless --hata-embed-ratio says otherwise) at any width; the player fills the frame. */
:is(.prose, .hata-block-body) .hata-embed-frame {
    position: relative;
    aspect-ratio: var(--hata-embed-ratio, 16 / 9);
    overflow: hidden;
}

:is(.prose, .hata-block-body) .hata-embed-frame > iframe {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    border: 0;
}

/* A table wider than the text (a phone) scrolls sideways; the cells keep a readable width. */
:is(.prose, .hata-block-body) .hata-table {
    overflow-x: auto;
}

:is(.prose, .hata-block-body) table {
    width: 100%;
    border-collapse: collapse;
}

:is(.prose, .hata-block-body) :is(th, td) {
    min-width: 7em;
    border: 1px solid;
    padding: 0.5em 0.75em;
    vertical-align: top;
    text-align: start;
    overflow-wrap: break-word;
}

:is(.prose, .hata-block-body) th {
    font-weight: 600;
}

/* A collapsible section (details > summary + div[data-type="details-content"]): its title line opens and closes it. */
:is(.prose, .hata-block-body) details {
    border: 1px solid;
    border-radius: 0.5rem;
    padding: 0.5em 0.875em;
}

:is(.prose, .hata-block-body) summary {
    position: relative;
    cursor: pointer;
    list-style: none;
    padding-inline-start: 1.25em;
    font-weight: 600;
}

:is(.prose, .hata-block-body) summary::-webkit-details-marker {
    display: none;
}

:is(.prose, .hata-block-body) summary::before {
    content: '';
    position: absolute;
    inset-inline-start: 0.15em;
    top: 0.55em;
    border-block: 0.3em solid transparent;
    border-inline-start: 0.45em solid;
    transition: transform 0.15s;
}

:is(.prose, .hata-block-body) details[open] > summary::before {
    transform: rotate(90deg);
}

:is(.prose, .hata-block-body) details > [data-type='details-content'] {
    margin-top: 0.5em;
    padding-inline-start: 1.25em;
    padding-bottom: 0.25em;
}
/* hata:rich-text-markup:end */
```

## Step 3. The layout: `layouts/main.blade.php`

Put the template's `<html>`, `<head>` and `<body>` frame here. Keep every line marked KEEP below; they are what makes
the page a Hata page. Everything else is yours.

```blade
<!DOCTYPE html>
<html lang="{{ content_language()->hreflang() }}" dir="{{ content_language()->direction() }}">   {{-- KEEP --}}
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @hataHead                                                             {{-- KEEP: title, description, sharing tags --}}
        @include('hata::partials.favicons')                                   {{-- KEEP --}}

        {{ theme_vite('resources/css/theme.css') }}                           {{-- KEEP: the built Tailwind CSS --}}
    </head>
    <body>
        @include('hata::partials.site.theme-preview-strip')                   {{-- KEEP --}}
        @yield('strip')                                                       {{-- KEEP --}}

        @include('theme::partials.header')

        <main id="content">
            @yield('content')                                                 {{-- KEEP: the page goes here --}}
        </main>

        @include('theme::partials.footer')
    </body>
</html>
```

Rules for the head: do not write your own `<title>`, `<meta name="description">` or Open Graph tags. `@hataHead`
prints them. With a script, name both entries: `{{ theme_vite('resources/css/theme.css', 'resources/js/theme.js') }}`.
Give `<body>` the page's base classes, for example `class="bg-stone-50 font-sans text-stone-900 antialiased"`.

The starter's layout also has a `@php` block with `$scheme` and `$accent` (a colour setting). If the template has no
such setting, delete that block, the `data-scheme` attribute and the `<style>` line together, and delete the `'look'`
tab from `'settings'` in `theme.php`. If you keep them, keep all of them. Leave the `'footer'` tab of the settings:
the starter's footer prints its `footer_text`.

## Step 4. The header and the footer

Put the template's header markup into `partials/header.blade.php` and its footer into `partials/footer.blade.php`.
Replace the sample parts with these:

| The template has | Write |
|---|---|
| a link to the home page | `href="{{ home_url() }}"` |
| the site's name | `{{ site_name() }}` |
| the navigation menu | `@hataBlocks('header')` (see Step 5) |
| a language switcher | `@hataLanguages([...])` with the classes of each part (below) |
| footer columns, contacts | `@hataBlocks('footer')` |
| a phone, an address, opening hours of the whole site | `global_field('phones')` (below) |
| the current year | `{{ now()->year }}` |
| the check for robots of a public form | `@hataBotCheck('contact')` inside its `<form>`: it prints nothing while the form does not ask for it |
| the record a form is about (a review, a question about a product) | `@hataFormRecord($record)` inside its `<form>`: the messages are then shown on that record in the admin |
| a "cookie settings" link | `@hataConsent('classes')`, always in the footer: it prints nothing while the site has no counters |

What belongs to the whole site and not to one page (phones, opening hours, a file) is a global field: the site declares it in
code, the owner fills it in at Admin → Site settings → Global fields, and a view prints it in the page's language:

```blade
@if (global_field('hours'))
    <p>{{ global_field('hours') }}</p>
@endif
```

A file is a file as `$entry->image` is, rich text prints as it is, a list of rows goes into `@foreach`. The fields a site has are in
its `app/Providers/HataProvider.php`; ask its developer for one you miss.

The language switcher is Hata's markup (a `<details>` with a `<summary>` and a list of links) and has no look of its
own. Give each part its Tailwind classes in the call, by the part's name: `class` (the `<details>`), `current` (the
`<summary>`), `label` (the word "Language", for screen readers), `name`, `icon`, `list` and `link` (it has
`aria-current` on the page's language):

```blade
@hataLanguages([
    'class' => 'relative',
    'current' => 'flex cursor-pointer list-none items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm [&::-webkit-details-marker]:hidden',
    'label' => 'sr-only',
    'icon' => 'size-4 opacity-60',
    'list' => 'absolute end-0 z-40 mt-1 min-w-44 rounded-xl border border-stone-200 bg-white p-1.5 shadow-xl',
    'link' => 'block rounded-lg px-3 py-2 hover:bg-stone-100 aria-[current]:bg-stone-100',
])
```

A layout may print it twice with different classes (a wide one in the header, a compact one on a phone).

**Never write the menu's links by hand.** The site's editor builds the menu in the admin (Blocks) and places it in a
position. A position is a named place in the layout; the starter's `theme.php` declares two, `header` and `footer`.
`@hataBlocks('header')` prints whatever the editor placed there, and prints nothing while it is empty.

To add a position (a sidebar, say), add it to `positions` in `theme.php` and print it where it belongs:

```php
'positions' => [
    'header' => 'Header',
    'footer' => 'Footer',
    'sidebar' => 'Sidebar',
],
```

```blade
<aside class="sidebar">@hataBlocks('sidebar')</aside>
```

A position's key is lowercase letters and digits, with single hyphens or underscores between them (`sidebar`,
`home-top`, `home_text`). The label is plain text, or a key of the strings file (`'theme::trans.positions.sidebar'`).

If your view draws a menu in a position only so many levels deep (step 5 below draws two), say so, and the menu
editor offers no deeper items there:

```php
'positions' => [
    'header' => ['label' => 'Header', 'menuDepth' => 2],
    'footer' => 'Footer',
],
```

## Step 5. The menu's own markup (optional)

Without a view of its own, a menu is printed with Hata's markup, which carries no Tailwind classes:

```html
<nav class="hata-block hata-block-menu">
    <ul class="hata-menu">
        <li class="hata-menu-item is-current"><a href="…" aria-current="page">About</a>
            <ul class="hata-menu-children"> … </ul>
        </li>
    </ul>
</nav>
```

So a theme draws its menu itself: create `blocks/menu.blade.php` in the theme. It receives
`$fields['items']`; each item has `label`, `url`, `current` (this page), `active` (this page or one under it) and
`children` (a list of items of the same shape, as deep as the menu's field allows: three levels unless the site
sets another in `hata.content.menu_depth`). This view draws two levels; to draw every level, include a partial of the theme for the
children from itself, as Hata's `partials/site/menu-items.blade.php` does:

```blade
<ul class="nav">
    @foreach ($fields['items'] as $item)
        <li class="nav__item">
            <a class="nav__link" href="{{ $item['url'] }}" @if ($item['current']) aria-current="page" @endif>{{ $item['label'] }}</a>

            @if ($item['children'] !== [])
                <ul class="nav__sub">
                    @foreach ($item['children'] as $child)
                        <li><a href="{{ $child['url'] }}">{{ $child['label'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </li>
    @endforeach
</ul>
```

Other kinds of block work the same way. Without a view of the theme, Hata prints its own plain markup with these
classes and no look, so write a view for every kind of block the design shows:

| Block | Hata's markup |
|---|---|
| Text | `div.hata-block.hata-block-text` > `div.hata-block-body` (the editor's HTML) |
| Contacts | `div.hata-block.hata-block-contacts` with `ul.hata-block-phones` > `li` > `a`, `p.hata-block-email` > `a`, `address.hata-block-address`, `p.hata-block-hours`, `p.hata-block-map` > `a` |
| Slider | `div.hata-block.hata-block-slider` > `ul.hata-block-slides` > `li.hata-block-slide` with `img.hata-block-slide-image`, `p.hata-block-slide-title`, `p.hata-block-slide-text`, `a.hata-block-slide-link` (a plain list, no script) |

For the template's own tags, create `blocks/<type>.blade.php`. It receives `$block`, `$fields` and `$body`.
`$block->title` is the name the editor gave the block in the admin; it is always filled, and it is a name for the
editor, so print it only where the design shows a block's heading.

| File | `$fields` holds |
|---|---|
| `blocks/text.blade.php` | nothing; print the text with `{{ $body }}` |
| `blocks/contacts.blade.php` | `phones` (a list, each `label` and `href`; `href` is null for a line without a number), `email`, `address`, `hours`, `map_url` (each a string or null: wrap each in `@if (... !== null)`) |
| `blocks/slider.blade.php` | `slides` (a list, each `image`, `title`, `text`, `link`; `image` is null or has `->url()`; `link` is null or has `['url']` and `['label']`) |

A different look for the same kind of block in another position is another file named by the position:
`blocks/menu/footer.blade.php` draws the menus placed in `footer`.

## Step 6. A record's page: `partials/article.blade.php`

`entry.blade.php` already includes this partial; leave `entry.blade.php` as it is. Put the template's article markup
into `partials/article.blade.php` and print these:

| The template has | Write |
|---|---|
| the title | `{{ $entry->title }}` |
| the date | `{{ $entry->publishedOn() }}` (null for a page; wrap it in `@if ($entry->publishedOn() !== null)`) |
| a short lead | `{{ $entry->excerpt }}` (wrap it in `@if (filled($entry->excerpt))`) |
| the main image | `{{ $entry->image->url() }}` inside `@if ($entry->image?->isImage())` |
| the image's alt text | `{{ $entry->image->altFor(app()->getLocale()) }}` |
| the text of the article | `<div class="prose">{{ $body }}</div>` |
| categories and tags | loop `$terms` as the starter does |
| breadcrumbs | `@foreach ($entry->breadcrumbs() as $crumb)` with `$crumb['label']` and `$crumb['url']` (the url is null for the page shown: print that one without a link); draw the separator with classes on the `<li>` (`before:me-2 before:content-['/']`), not as text in the view |

`{{ $body }}` is the editor's HTML (headings, paragraphs, lists, images, tables). Print it with `{{ }}` exactly as
shown; it is already safe. Its tags are styled by the `.prose` rules of `resources/css/theme.css` (Step 2).

Keep the starter's `@include('theme::partials.fields')` and the galleries loop unless the template has its own place
for them.

## Step 7. Lists: `list.blade.php`, `term.blade.php`, `partials/record-card.blade.php`

`list.blade.php` (a list of posts) and `term.blade.php` (a category or a tag) loop over `$records` and include the
card for each. Keep the loops and the pagination include; change the tags and classes around them.

In `partials/record-card.blade.php` one record is `$record`:

| The template has | Write |
|---|---|
| the link to the record | `href="{{ $record->url() }}"` |
| the title | `{{ $record->title }}` |
| the date | `{{ $record->publishedOn() }}` |
| the excerpt | `{{ $record->excerpt }}` |
| the picture | `{{ $record->image->thumbUrl() ?? $record->image->url() }}` inside `@if ($record->image?->isImage())` |

The heading of a list is `{{ $type->publicListLabel() }}`; of a term, `{{ $entry->title }}`.

## Step 8. The home page: `home.blade.php`

The home page shows the home page's record of the language (Home page in the admin menu), so `$record` may be that
record or `null` (no record yet, or not published in this language). The template's home sections go **outside** the
`@if`, so they show in both cases; only the record's text is inside it. Keep the
starter's `@section('strip')` as it is and give `@section('content')` this shape:

```blade
@section('content')
    <section class="hero">@hataBlocks('home')</section>          {{-- always shown --}}

    @if ($record !== null)
        @include('theme::partials.article')                      {{-- the home record --}}
    @endif

    <section class="about">@hataBlocks('home_text')</section>    {{-- always shown --}}
@endsection
```

If the home record should not look like an article here (no breadcrumbs, no date), print its parts yourself instead of
the include: `<h1>{{ $record->title }}</h1>` and `<div class="prose">{{ $body }}</div>`. A site that gives its home
its own fields (a `HomeType` subclass) reads a text with `$record->fieldValue('hero_title')`; for pictures, links and rows the
type hands them over ready: `publicViewData()` returning `['home' => $record->publicFields()]`, then `$home['hero_image']?->url()`.

Each section of the template's home page is one of three things:

- A section the editor should change (a slider, a text, a list of advantages) is a position: declare it in
  `theme.php` (`'home' => 'Home page'`) and print `@hataBlocks('home')`.
- A section that is the same on every site of this design is plain markup, with its words taken from the strings file
  (Step 9).
- A list of records ("From the blog", the sections of a catalog) is `records()`. It gives public records in the page's
  language with their picture loaded, so the card partial prints them as it does in a list:

```blade
@if (records('posts', limit: 3)->isNotEmpty())
    <h2>{{ content_type('posts')->publicListLabel() }}</h2>

    @foreach (records('posts', limit: 3) as $post)
        @include('theme::partials.record-card', ['record' => $post])
    @endforeach

    <a href="{{ list_url('posts') }}">{{ __('theme::trans.all_posts') }}</a>
@endif
```

### Home variants and the home before it is published

Other looks of the home are files of the theme's `home/` folder; the home form's Template select lists them by file
name (no entry in `theme.php`), and the site's `HomeType::template($record)` may pick one in code:

```
home.blade.php                          the default home
home/promo.blade.php                    a template of the published home ("Promo" in the select)
home/unpublished/default.blade.php      shown in a language whose home is not published (draft, scheduled, none yet)
home/unpublished/coming-soon.blade.php  another look for it, chosen in code
```

An unpublished view gets `$record` null and the editor strip's `$hint`/`$hintUrl`, as `home.blade.php` without a
record. Without `home/unpublished/default.blade.php` that language shows `home.blade.php` with `$record` null. One
look for every language is just `default.blade.php`; a look per language comes from the site's home type:

```php
public function unpublishedTemplate(string $locale): ?string
{
    return match ($locale) {
        'en' => 'coming-soon',     // home/unpublished/coming-soon.blade.php
        default => null,           // home/unpublished/default.blade.php
    };
}
```

In `home.blade.php` name the loop variable anything but `$record`: `$record` is the home record there, and a loop
variable stays set after the loop.

| The template shows | Write |
|---|---|
| the latest posts | `records('posts', limit: 3)` |
| every page an editor gave a template (the catalog's sections) | `records('pages', template: 'section', top: true)` |
| the newest pages of a template (new products) | `records('pages', limit: 6, template: 'product', newest: true)` |
| the pages under the page shown (a section's products) | `$entry->subpages()` |
| the page above the page shown (a product's section) | `$entry->parentPage()` (null at the top: wrap it in `@if`) |
| the link to a type's or a resource's list | `list_url('posts')`, `list_url('equipment-categories')` (null without a list) |

Calling the same list twice (`isNotEmpty()`, then the loop) costs one query, not two. Never write a query yourself.

## Step 9. Fixed words: `lang/<language>/trans.php`

A word of the design that is not content ("Read more", "Menu", "Page not found") goes into the strings file, once per
language folder that `hata:theme` created (`lang/en/trans.php`, `lang/uk/trans.php`, …). Use the same keys in every
file and translate the values into the folder's language (`uk` is Ukrainian, `de` German); a key missing from a file
is printed as its raw name, so add every new key to every file:

```php
return [
    'read_more' => 'Read more',
];
```

```blade
<a href="{{ $record->url() }}">{{ __('theme::trans.read_more') }}</a>
```

Keep the keys the starter already has: its views use them. Never leave sample text of the template ("Lorem ipsum",
a sample post title, a sample menu) in a view.

## Step 10. The error page: `errors/404.blade.php`

Keep the first lines of the starter's file (`@extends`, the `@php(...)` line that sets the title) and replace the
markup inside `@section('content')` with the template's "not found" markup, printing the words from `trans.php`.

## Step 11. A resource's pages (only if the site has them): `resources/<key>/show` and `list`

A site may show its own models (a catalogue) at addresses such as `/catalog/pumps/a-70`. The developer declares that
in the resource's class; the theme only draws it. Create `resources/<key>/show.blade.php` for a record and
`resources/<key>/list.blade.php` for the list at the base (`<key>` is the resource's key, such as
`equipment-categories`). Both start like `entry.blade.php`, with `@extends('theme::layouts.main')`. Without them Hata
draws its own plain page.

| The template has | Write |
|---|---|
| the title | `{{ $resource->getRecordTitle($record) }}` |
| a column of the record | `{{ $record->model }}` (any column the developer names) |
| the main image | `{{ $image->url() }}` inside `@if ($image !== null)` |
| the public fields | loop `$fields`: `{{ $field['label'] }}`, and its value `@include('hata::partials.site.field-value', ['field' => $field])` |
| breadcrumbs | loop `$breadcrumbs` as in Step 6 (`$crumb['label']`, `$crumb['url']`) |
| the sections below (a category's subcategories) | loop `$children`: `{{ $child->publicUrl() }}`, `{{ $resource->getRecordTitle($child) }}`, `{{ $child->publicImage?->url() }}` |
| the items filed under it, a page at a time | `@if ($records !== null)`, loop `$records`, then `@include('theme::partials.pagination', ['records' => $records])` |
| the list at the base | loop `$records` (the top records), each with `publicUrl()` and `publicImage`, and the same pagination include |

Elsewhere (the home page's "Latest products"), use `resource_records()`; like `records()` it never needs a query of
yours:

```blade
@foreach (resource_records('equipment', limit: 6) as $item)
    <a href="{{ $item->publicUrl() }}">{{ $item->name }}</a>
@endforeach
```

`resource_records('equipment', under: $record)` gives the items filed under the record shown.

## Step 12. A template for one page, chosen in code (optional)

When one record needs its own look (the contacts page, a featured product), the developer names a template in code and
the theme adds the file. For a content record the type's `template()` (`ContentType::template($entry)`) returns a key
and the theme has `templates/<key>.blade.php`, drawn like `entry.blade.php`. For a resource's record
`Resource::template($record)` returns one and the theme has `resources/<resource key>/<key>.blade.php`, drawn like
`show.blade.php`; `Resource::listTemplate()` does the same for the list at the base, drawn like `list.blade.php`. A
template key cannot be `show` or `list` (those names are the usual views, so such a key is ignored). A key the theme
lacks falls back to the usual view, so the file is optional.

### Blocks of a Builder field

A page the editor assembles from blocks (a `Builder` field, see
[specs/forms.md](specs/forms.md), "Builder") is drawn by the theme with one line in the view of
the record, usually a template of its own:

```blade
{{-- templates/landing.blade.php --}}
@extends('theme::layouts.main')

@section('content')
    @hataBuilder($entry, 'content')
@endsection
```

In a resource's view the record is `$record`: `@hataBuilder($record, 'content')`. Each block is drawn by a view named
after its kind: `builder/<type>.blade.php`, or `builder/<field>/<type>.blade.php` when two builder fields have a kind
of the same name that should look different. A kind without a view draws nothing. While `APP_DEBUG` is on,
`@hataBuilder` stops with an error for a record whose type has no builder of that name, so a template shared by
several types calls it only for the type that has one: `@if ($entry->type === 'landings') … @endif`.

```blade
{{-- builder/hero.blade.php --}}
<section class="hero">
    @if ($image)
        <img src="{{ $image->url() }}" alt="">
    @endif
    <h1>{{ $title }}</h1>
    @if ($button)
        <a href="{{ $button['url'] }}">{{ $button['label'] }}</a>
    @endif
</section>

{{-- builder/faq.blade.php --}}
<section>
    <h2>{{ $heading }}</h2>
    @foreach ($items as $item)
        <details><summary>{{ $item['question'] }}</summary>{{ $item['answer'] }}</details>
    @endforeach
</section>
```

#### How a block's fields reach its view

Hata does not decide how a block looks. The view does; Hata only brings the block's values to it. Two names tie the
code to the theme, and nothing is registered anywhere else:

| In the type's code | In the theme |
|---|---|
| `Block::make('hero')` | the file `builder/hero.blade.php` |
| `MediaFile::make('image')` | the variable `$image` |
| `TextInput::make('title')` | the variable `$title` |

Follow one block from the code to the page:

1. **The fields are declared** in the content type (or the resource):

   ```php
   Block::make('hero')->schema([
       MediaFile::make('image')->accept('image'),
       TextInput::make('title')->required(),
       Textarea::make('text'),
       Link::make('button'),
   ]),
   ```

2. **The editor fills the block**, and the record stores only data, never HTML:

   ```json
   {"type": "hero", "data": {"image": 12, "title": "Welcome", "text": "…", "button": {"kind": "entry", "group": 5}}}
   ```

3. **`@hataBuilder($entry, 'content')` draws it.** For each stored block Hata finds the view by the block's `type`
   (`hero` → `builder/hero.blade.php`), turns each stored value into something a view can print, by the kind of its
   field (the file number 12 becomes the `Media` with its address, the link becomes a `url` and a `label`, rich text
   becomes cleaned HTML, plain text stays as it is), and hands them to the view under the fields' names.

4. **The view places them.** That the image lies behind the title and the button sits below the text is written here
   and nowhere else:

   ```blade
   <section>
       @if ($image)
           <img src="{{ $image->url() }}" alt="">
       @endif
       <h2>{{ $title }}</h2>
       @if (filled($text))
           <p>{{ $text }}</p>
       @endif
       @if ($button)
           <a href="{{ $button['url'] }}">{{ $button['label'] }}</a>
       @endif
   </section>
   ```

So a new field added to a block shows in the form at once and on the site once its view prints it; a field renamed
in code is renamed in the view too; a different layout (the image on the left, the text on the right) is a change of
this file only.

A view gets each field of its kind by name, ready to print, as a block type's view does: a file field is the `Media`
or null, a gallery a list of them, a link `url`, `label` and `current` or null, rich text is cleaned HTML printed with
`{{ }}`, a list inside the block is an array of rows. It also gets `$block` (`type`, `index`, `first`, `last`,
counted over the blocks that are drawn, so `last` is the last one on the page) and `$record`. Hata adds no wrapper
around the blocks and runs one query for all their files, whatever their number.

## The sign-in pages (optional): `auth.blade.php`

Most sites need none: a layout, a picture and a few words are chosen in Site settings → Appearance. A theme with an `auth.blade.php` draws all
six pages (sign in, registration, forgotten and new password, password confirmation, two-factor code) in a frame of its own. The form comes
ready in `$slot`; never copy it.

```blade
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-hata-light>
    <head>
        @hataAuthHead
        <style>
            @import url("{{ theme_asset('css/theme.css') }}") layer(site);

            @layer site {
                .auth { min-height: 100dvh; display: grid; place-items: center; padding: 2rem 1rem; }
                .auth-panel { width: 100%; max-width: 27rem; padding: 2.5rem 2rem; background: #fff; border-radius: 1.25rem; --color-accent: var(--brand); --color-accent-content: var(--brand); }
            }
        </style>
    </head>
    <body>
        <main class="auth">
            <div class="auth-panel">
                @if ($heading)
                    <p>{{ $heading }}</p>
                @endif
                {{ $slot }}
            </div>
        </main>
        @hataAuthScripts
    </body>
</html>
```

- `@hataAuthHead` goes first in the head and prints the charset, the title and what the form needs; `@hataAuthScripts` goes before `</body>`.
- **The theme's CSS goes into the layer `site`**, as above, a Tailwind build too (`theme_asset('build/theme.css')`). There it is stronger
  than the browser's defaults and weaker than the form's own styles, so a bare `input { … }` or `a { … }` of the theme does not break the
  form. CSS outside a layer wins over everything and does reach the form.
- The button and the links take `--color-accent` and `--color-accent-content` (`--color-accent-foreground` is the text on the button): set
  them on the wrapper.
- `data-hata-light` on `<html>` keeps the page light whatever the visitor's system prefers; leave it out when the frame has a dark look.
- Variables: `$slot`, `$title`, `$page` (`login`, `register`, `forgot-password`, `reset-password`, `confirm-password`, `two-factor-challenge`), and what
  the administrator chose, to use or ignore: `$image` (a `Media` or null; `$image->url()`), `$heading`, `$text`.
- The interface language is `app()->getLocale()`, not `content_language()`: the address of these pages has no language.
- A view that throws is logged, and the page is drawn with the layout from the settings, so nobody is locked out.

## Step 13. Check

1. Open Admin → Themes. The theme is listed with its name. A theme marked as broken shows the reason on its card.
2. Press Preview: you see the site in the theme, visitors do not. Open the home page, a page, a list of posts, a
   category and an address that does not exist.
3. If a page looks like Hata's plain built-in page instead of your design, your view failed and Hata drew its own.
   The reason is in `storage/logs/laravel.log`: a line starting `Theme "my-theme" could not render`.
4. Place a menu in the header: Admin → Blocks → New block → Menu, add items, set its Position to Header.
5. Press Activate when everything is right.

## The rules, in short

- Every view except partials and block views starts with `@extends('theme::layouts.main')` and puts its markup in
  `@section('content') … @endsection`.
- The theme's own views are named `theme::…` (`@include('theme::partials.header')`), Hata's are `hata::…`.
- Print text with `{{ }}`. Never use `{!! !!}`.
- Do not write `<title>` or meta tags, a menu, a language switcher or contacts by hand: use `@hataHead`,
  `@hataBlocks('position')` and `@hataLanguages`.
- Do not query the database and do not write `@php` blocks with logic: other records come from `records()`,
  `resource_records()`, `$entry->subpages()` and `$entry->parentPage()` (Steps 8 and 11), so a theme made by this guide
  writes no PHP.
- Do not write JSON-LD (`application/ld+json`): `@hataHead` prints the site, the breadcrumbs and the posts.
- Never paste the code of Google Analytics, Tag Manager or the Meta Pixel: they are connected in Admin → Site settings →
  Analytics, which asks the visitor first. Keep `@hataConsent` in the footer.
- A part the site's owner may switch off (Admin → Features) stands inside `@hataFeature('key') … @endhataFeature`; a public form inside
  `@if ($action = hata_form_url('contact')) … @endif`, since its address is empty while the site's forms are off.
- Do not use Flux (`flux:`): it is the admin's component library and its styles are not loaded on the site.
- In this guide's way, style with Tailwind classes in the views: one CSS file, `resources/css/theme.css` from Step 2,
  with no rules beyond `.prose`.
- A file of the theme is addressed with `theme_asset('path/in/assets')`.
- Do not touch files outside `themes/<key>/`.

## Other ways

The steps above are one way to build a theme. Nothing in Hata forbids another:

- **Your own CSS, Bootstrap, any CSS framework.** Without a build, put the ready files in `assets/` (for example
  `assets/vendor/bootstrap.min.css`) and link them in the layout with `theme_asset()`; no Node is needed anywhere.
  With a build (Sass, PostCSS), keep the sources in `resources/` and print them with `theme_vite()`, as Step 2 does
  for Tailwind.
- **Markup a framework needs.** Where classes are not enough (a Bootstrap dropdown), write the markup yourself from
  the data Hata hands over: `app(Hata\Support\Localization\ContentLocales::class)->switcher()` for the languages, a
  block's view (`blocks/menu.blade.php`) for a menu.
- **JavaScript.** Your own modules, Alpine, a slider library, a Vue or React component mounted on an element of the
  page: files in `assets/` or entries built by Vite. Hata's public pages load no script of their own, so nothing
  conflicts.
- **Livewire.** A theme keeps its own components in `livewire/` (`livewire/contact-form.blade.php`, a single-file
  component) and prints them as `<livewire:theme::contact-form />`; the site's own components work too
  (`<livewire:contact-form />`). Livewire adds its script only to a page that has a component. Inside a component's
  view use the helpers (`theme('setting')`, `records()`), not `$theme`.

### Example: a Bootstrap theme without a build

Nothing is built and Node is not needed: the framework's ready files are the theme's assets.

1. Run `php artisan hata:theme <key>` as in Step 1, then delete the starter's `assets/css/theme.css`.
2. Download Bootstrap's compiled files and put them in the theme: `assets/vendor/bootstrap.min.css` and
   `assets/vendor/bootstrap.bundle.min.js`. Rules of your own go in `assets/css/site.css`.
3. Link them in `layouts/main.blade.php`, in place of the `theme_vite()` line of Step 3 (every other KEEP line stays):

```blade
        <link rel="stylesheet" href="{{ theme_asset('vendor/bootstrap.min.css') }}">
        <link rel="stylesheet" href="{{ theme_asset('css/site.css') }}">
        <script src="{{ theme_asset('vendor/bootstrap.bundle.min.js') }}" defer></script>
```

4. Write the views with Bootstrap's classes (`container`, `row`, `col-md-4`, `card`, `btn btn-primary`). The text of
   a record needs no `.prose` rules: Bootstrap styles plain tags itself, so `<div class="prose">{{ $body }}</div>` is
   enough, with the editor's block from Step 2 copied into `css/site.css` for its figures, videos, tables and sections.
5. The menu is the theme's own view, as in Step 5, in Bootstrap's markup. `blocks/menu.blade.php`:

```blade
<ul class="navbar-nav">
    @foreach ($fields['items'] as $item)
        @if ($item['children'] === [])
            <li class="nav-item">
                <a @class(['nav-link', 'active' => $item['active']]) href="{{ $item['url'] }}" @if ($item['current']) aria-current="page" @endif>{{ $item['label'] }}</a>
            </li>
        @else
            <li class="nav-item dropdown">
                <a @class(['nav-link dropdown-toggle', 'active' => $item['active']]) href="{{ $item['url'] }}" role="button" data-bs-toggle="dropdown" aria-expanded="false">{{ $item['label'] }}</a>

                <ul class="dropdown-menu">
                    @foreach ($item['children'] as $child)
                        <li><a @class(['dropdown-item', 'active' => $child['active']]) href="{{ $child['url'] }}">{{ $child['label'] }}</a></li>
                    @endforeach
                </ul>
            </li>
        @endif
    @endforeach
</ul>
```

   and in `partials/header.blade.php` the frame around it (add `'menu' => 'Menu'` to the theme's `trans.php`):

```blade
<nav class="navbar navbar-expand-lg bg-body-tertiary">
    <div class="container">
        <a class="navbar-brand" href="{{ home_url() }}">{{ site_name() }}</a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#site-nav" aria-controls="site-nav" aria-expanded="false" aria-label="{{ __('theme::trans.menu') }}">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="site-nav">
            @hataBlocks('header')
        </div>
    </div>
</nav>
```

6. A Bootstrap dropdown needs its own tags, so the language switcher is written from Hata's data instead of
   `@hataLanguages`. Each language has `code`, `name`, `hreflang`, `url` and `current`:

```blade
@php($languages = app(Hata\Support\Localization\ContentLocales::class)->switcher())

@if (count($languages) > 1)
    <div class="dropdown">
        <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            {{ content_language()->native }}
        </button>

        <ul class="dropdown-menu dropdown-menu-end">
            @foreach ($languages as $language)
                <li>
                    <a @class(['dropdown-item', 'active' => $language['current']]) href="{{ $language['url'] }}" hreflang="{{ $language['hreflang'] }}" lang="{{ $language['hreflang'] }}" @if ($language['current']) aria-current="page" @endif>{{ $language['name'] }}</a>
                </li>
            @endforeach
        </ul>
    </div>
@endif
```

   Where a `<details>` is fine, `@hataLanguages(['current' => 'btn btn-outline-secondary btn-sm', 'label' => 'visually-hidden', 'list' => 'list-unstyled', 'link' => 'dropdown-item'])` keeps Hata's markup with Bootstrap's classes.

The same way works for any framework that ships ready files (Bulma, UIkit, a bought template's own CSS and scripts).

### Example: a Livewire form in the theme

Livewire is optional: a page without a component loads no Livewire script. A theme's own components are single-file
components in its `livewire/` folder.

1. Create `livewire/quote-request.blade.php` in the theme:

```blade
<?php

use Livewire\Attributes\Validate;
use Livewire\Component;

new class extends Component
{
    #[Validate('required|string|min:2|max:100')]
    public string $name = '';

    #[Validate('required|string|min:7|max:30')]
    public string $phone = '';

    public bool $sent = false;

    public function send(): void
    {
        $this->validate();

        // send the mail or store the request here

        $this->reset('name', 'phone');
        $this->sent = true;
    }
};
?>

<section>
    @if ($sent)
        <p>{{ __('theme::trans.quote.thanks') }}</p>
    @else
        <form wire:submit="send">
            <label>
                {{ __('theme::trans.quote.name') }}
                <input type="text" wire:model="name" autocomplete="name">
                @error('name') <span>{{ $message }}</span> @enderror
            </label>

            <label>
                {{ __('theme::trans.quote.phone') }}
                <input type="tel" wire:model="phone" autocomplete="tel">
                @error('phone') <span>{{ $message }}</span> @enderror
            </label>

            <button type="submit" wire:loading.attr="disabled">{{ __('theme::trans.quote.send') }}</button>
        </form>
    @endif
</section>
```

2. Print it in any view of the theme: `<livewire:theme::quote-request />`. Nothing is registered anywhere.
   Add the words it prints to every `lang/<language>/trans.php` (Step 9): `'quote' => ['name' => 'Name', 'phone' => 'Phone', 'send' => 'Send', 'thanks' => 'Thank you! We received your request.']`.
3. Style it as the rest of the theme: its file is inside the theme, so a Tailwind theme's `@source` line already
   reads its classes.

Rules for a component of the theme:

- Its view is not a `theme::` view, so it has no `$theme`, `$entry` or `$body`. Use the helpers (`theme('setting')`,
  `records()`, `home_url()`), and pass what the page knows as a parameter: `<livewire:theme::quote-request :subject="$entry->title" />` with a `public string $subject = '';` in the class.
- The site's own Livewire components (`resources/views/components/`, made with `php artisan make:livewire`) work in a
  theme too: `<livewire:contact-form />`. They live outside the theme, so a Tailwind theme must read their classes:
  add `@source "../../../../resources/views/components";` to its `resources/css/theme.css`.
- A component is the place for what needs the server without a page reload (a form, a search, a filter). The page
  itself stays plain Blade.

## Variables at a glance

| View | Variables |
|---|---|
| every view | `$theme` (`$theme->setting('name')` reads a theme setting) |
| `entry`, `partials/article`, `templates/*` | `$entry`, `$type`, `$body`, `$galleries`, `$pictures`, `$terms`, `$preview`, `$editUrl` |
| `list` | `$type`, `$records` |
| `term` | `$entry` (the term), `$type`, `$records`, `$preview`, `$editUrl` |
| `home`, `home/*` | `$record` (the home record or null; `$entry` is the same), and with a record everything `entry` has (`$body`, `$galleries`, …) and its type's `publicViewData()`; without one, `$hint` and `$hintUrl` |
| `home/unpublished/*` | `$record` and `$entry` null, `$hint`, `$hintUrl` |
| `errors/404` | `$status`, `$message` |
| `resources/<key>/show`, its templates | `$record`, `$resource`, `$fields`, `$breadcrumbs`, `$ancestors`, `$children`, `$records` (or null), `$recordsResource`, `$image`, `$preview`, `$editUrl` |
| `resources/<key>/list` | `$resource`, `$records` |
| `blocks/<type>` | `$block`, `$fields`, `$body`, `$position`, `$menuDepth` (the levels the position draws a menu, null for no limit) |

On a record (`$entry`, `$record`): `title`, `excerpt`, `url()`, `publishedOn()`, `image` (null or a file),
`breadcrumbs()`, `subpages()` (the pages under it), `parentPage()` (the page above it, or null).

Anywhere: `records('type', limit: 3)`, `resource_records('key', limit: 6)`, `list_url('type')`,
`content_type('type')?->publicListLabel()`, `home_url()`. On a file (`$entry->image`, a gallery's image): `url()`,
`thumbUrl()`, `altFor(app()->getLocale())`, `width`, `height`.
