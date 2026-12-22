---
title: Redirects
description: Keep the addresses of a previous site working after a move to Hata.
---

A site that moves to Hata has old addresses in Google, in letters and on other sites. **Administration → Redirects** sends
their visitors to the new pages.

## One redirect

**Add redirect** asks for the old address and the new one. The old address may be pasted whole. The new one is a page of this
site (`/about`) or a full address of another site. It works at once.

A page that opens always wins: a redirect runs only where the site would answer "not found". If you add one for an address
that opens now, Hata tells you.

## A whole list

**Paste a list** takes a pair a line. Two columns copied from a spreadsheet will do:

```
/menu.html → /menu
/index.php?id=5, /menu/pizza
```

The second step shows what will be added, what is there already and what has a mistake. Nothing is stored before you confirm.

## From an import command

```php
use Hata\Redirects\Redirects;

app(Redirects::class)->put([
    '/menu.html' => '/menu',
    '/index.php?id=5' => '/menu/pizza',
]);
```

It may run again: an old address that has a redirect keeps it.

## Good to know

- `/a → /b` and `/b → /c` become one step: visitors go from `/a` straight to `/c`.
- A file that lies in `public/` is given out by the web server, so a redirect from it never runs.
- The tab **Never used** shows the redirects nobody needed.

Details are in the [reference](/hata/reference/redirects/).
