---
title: How themes work
description: What a theme is, where it lives, and the ways to style one.
---

A theme gives the public site its look. It is a folder in the site, `themes/<key>/`, with Blade views, assets and a
small manifest. Hata's admin lists the themes of that folder; one is the site's theme, and any other can be
previewed.

## What is in a theme

| Path | What it is |
|---|---|
| `theme.php` | the manifest: the name, the positions for blocks, per-record templates, the theme's settings |
| `layouts/main.blade.php` | the page frame every view extends |
| `home.blade.php`, `entry.blade.php`, `list.blade.php`, `term.blade.php` | the home page, a record, a list of records, a category or tag |
| `templates/` | views a single record may choose in its form ("Template") |
| `blocks/` | how each kind of block is drawn, also per position |
| `partials/`, `components/` | the theme's own pieces (`theme::partials.header`, `<x-theme::icon>`) |
| `livewire/` | the theme's own Livewire components (`<livewire:theme::contact-form />`) |
| `errors/` | the 404 and 500 pages |
| `lang/<language>/trans.php` | the theme's fixed words, per content language |
| `assets/` | files served as they are: CSS, scripts, images, fonts |

`home.blade.php` draws the home page. It gets the home record of the visitor's language as `$record` (the admin's
"Home page" item; `null` while it is not filled in or not published there), so the home's own sections sit outside an
`@if ($record !== null)` and its text inside it.

A theme may be as small as one layout and one view. Whatever it does not have is drawn by Hata's built-in views, so
a missing or broken theme never takes the site down.

## Create one

```bash
php artisan hata:theme my-theme
```

This writes a working starter into `themes/my-theme/`. Open **Admin → Themes**, press **Preview** to see the site
in it (only you see the preview), and **Activate** when it is ready.

## Three ways to style a theme

Hata takes no part in a theme's CSS and JavaScript, so any framework works.

- **Tailwind**, built by the site's Vite. The recommended way and the one the
  [step-by-step guide](/hata/themes/guide/) follows. The built files are committed with the theme, so the server
  still needs no Node.js.
- **Bootstrap or another framework's ready files**, put in the theme's `assets/` and linked from the layout. Nothing
  is built anywhere. See ["Other ways"](/hata/themes/guide/#other-ways) in the guide for a worked example.
- **Your own CSS and scripts**, in `assets/`, as the starter does.

JavaScript is equally free: your own modules, Alpine, a slider library, a Vue or React component mounted on an
element, and Livewire components kept in the theme.

## What Hata hands a theme

A theme writes markup and leaves the data to Hata:

- `@hataHead` prints the title, description, canonical link and sharing tags.
- `@hataBlocks('header')` prints the blocks an editor placed in a position. A position that draws a menu fewer levels
  deep than the editor allows says so in `theme.php` (`'header' => ['label' => 'Header', 'menuDepth' => 2]`): the menu
  editor then holds to it, and a block view gets it as `$menuDepth`.
- `@hataBuilder($entry, 'content')` draws a page an editor assembled from blocks (a `Builder` field): each block
  through the theme's `builder/<type>.blade.php`, its values ready to print.
- `@hataLanguages([...])` prints the language switcher, with your classes on each part.
- `records('posts', limit: 3)`, `$entry->subpages()` and `$entry->parentPage()` give other records beside the page's
  own, without a query in the theme.
- `theme('setting')` reads a setting the theme declared, `theme_asset('css/site.css')` addresses a file of the theme.

The full list is in the [Themes reference](/hata/reference/themes/) and the [Blocks reference](/hata/reference/blocks/).
