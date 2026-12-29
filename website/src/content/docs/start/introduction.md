---
title: What Hata is
description: What Hata gives a Laravel site and how the pieces fit.
---

Hata is a content management framework (CMF) for Laravel, installed as the Composer package `sliusardev/hata`. It
gives a fresh Laravel 13 app an admin panel and a public site, and leaves the app a normal Laravel app: your routes,
models, controllers and packages work as they always do.

## What you get

- **An admin panel** at `/admin`: users, roles and permissions, site settings, a media library, a maintenance page
  (migrations, caches and logs without a console), in English and Ukrainian.
- **Sign-in** with two-factor authentication and passkeys (Laravel Fortify).
- **Content types**: pages, posts, categories and tags out of the box, and your own, written as a small PHP class.
  Every record exists per language, with its own address, status and publication date.
- **A public site**: the home page, records at their addresses, lists and taxonomy pages, with titles, descriptions,
  canonical links, `hreflang`, `/sitemap.xml` and `/robots.txt` handled for you.
- **Themes**: a folder per theme in the site, chosen and previewed in the admin.
- **Blocks and menus**: pieces of a page that editors change and translate (contacts, a slider, the footer, menus),
  placed in the positions a theme declares.
- **[Online payments](/hata/data/payments/)**: any record of the site, or a sum typed in the admin, paid on the payment
  service's own page. monobank is built in; another service is one class.
- **Your own data**: your Eloquent models in the admin as resources (a list, a form, a menu item and permissions,
  from a short class), and admin pages of your own for reports and tools.

## How a site is built

1. Create a Laravel app and [install Hata](/hata/start/installation/).
2. Switch on the content types the site needs and add its languages in **Site settings**.
3. [Make a theme](/hata/themes/guide/) from the design.
4. Add the site's own content types, [resources and pages](/hata/data/resources-and-pages/), admin sections and code
   where the project needs them.

Hata's fixes and new features reach the site with `composer update`. A site never edits Hata's files: it extends
Hata through registries (content types, the admin menu, permissions, settings sections, list columns and form
cards) and through its theme.

## Where to read more

- [Installing and updating](/hata/start/installation/): requirements, the installer, the web server, updates.
- [How themes work](/hata/themes/overview/) and [A theme step by step](/hata/themes/guide/).
- [Your own data: resources and pages](/hata/data/resources-and-pages/).
- **Exports**: form messages and your own lists as Excel or CSV files, exactly as they are filtered on the screen.
- **Reference**: one page per part of Hata, with every rule and name. These pages are also the specification Hata
  is developed against, so they are exact and detailed rather than introductory.
