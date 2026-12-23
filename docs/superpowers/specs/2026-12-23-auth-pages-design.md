# Sign-in pages a site can make its own

Date: 2026-12-23. Target: v0.40.0. Status: **built**, approved by the owner 2026-12-23; "Call" marks the author's decision,
open to correction. Roadmap item 7.

## Intent

The sign-in page is the first thing a client sees of their site's admin, and today it is a logo over a form. Three layouts
are in the package (`auth.simple`, `auth.card`, `auth.split`), but nothing chooses between them: `layouts/auth.blade.php` always
draws the simple one. The split one shows a random English quote on black. A site can replace the views in
`resources/views/vendor/hata/auth`, and then keeps copies of Hata's forms in step by hand.

**Goals**
- An administrator picks a layout, a picture and a few words, without code.
- A theme draws the whole page around the form in its own way, and never copies the form.
- All six pages look alike: sign in, registration, forgotten password, new password, password confirmation, two-factor code.
- A site that changes nothing sees what it sees now, at no cost.

**Non-goals of v1:** a builder; CSS typed in the admin; a look per panel (Call: sign-in is shared by all panels, decision 107);
sign-in through other services; other fields in the forms (registration has its form cards).

**Anti-goals:** a theme that can break signing in; a form copied into a theme, which then misses a security fix.

## Approaches

1. **The frame is replaceable, the form is Hata's: chosen.** Settings for a client, a theme view for a developer, one slot.
2. A theme replaces whole pages, forms included. Free, but passkeys, the two-factor code and form cards would be copied into
   every theme.
3. Settings only. Not enough for a site with a design of its own.
4. The sign-in page as a content record with blocks. A page that must always open would depend on what an editor saved.

## What is drawn

`layouts/auth.blade.php` is where all six pages meet, so the choice is made there and the pages do not change:

1. the theme's `theme::auth`, when the theme in use has it;
2. else the layout from the settings: `simple` (the default), `card`, `split`.

**A theme's view that throws is logged and the page is drawn with the layout from the settings**, as with error pages and the consent
banner: nobody is locked out of the admin by a theme.

### In the admin: Appearance, a card "Sign-in pages"

| Field | Setting | Rule |
|---|---|---|
| Layout | `auth_layout` | cards with a small drawing: Simple, Card, Split; `simple` by default |
| Picture | `auth_image` | from the media library; JPG, PNG, WebP |
| Heading, per language | `auth_heading` | optional, up to 80 characters |
| Text, per language | `auth_text` | optional, up to 300 characters, plain text |

- **Simple and card:** the picture fills the background behind the form. The form then always stands on a card of its own, so
  it stays readable on any picture. Heading and text are not shown here, and their fields are hidden.
- **Split:** the picture fills one half, with the heading and the text over it on a dark gradient (Call: always light text on a
  dark gradient, so no picture makes it unreadable). Without a picture the half takes the site's accent colour. On a phone only
  the form is shown, with the logo above it.
- **The random quote goes away.** Without a heading the split half shows the logo and the site's name.
- The heading and text take the page's language, else the default language's, else nothing.
- The picture is stored as the logos are (`SetLogo`): `settings.edit`, `media.view` for a newly chosen file, a row in
  `media_usages`, so the library says where it is used. A file that is gone counts as none.
- `config/hata.php` → `hata.panel.auth.layout` sets the default in code; a stored setting wins.

### In a theme: `auth.blade.php`

A whole page, as the theme's other pages are. It receives:

| Variable | What |
|---|---|
| `$slot` | the form of the page, ready |
| `$title` | the page's title |
| `$page` | `login`, `register`, `forgot-password`, `reset-password`, `confirm-password`, `two-factor-challenge` |
| `$image`, `$heading`, `$text` | what the administrator chose; a theme may use or ignore them |

- `@hataAuthHead` prints what the form needs (Hata's CSS and scripts, the site's colours, `noindex`), `@hataAuthScripts` the rest
  before `</body>`. The theme's own CSS goes after the head. **The risk is here:** a theme's reset or bare selectors
  (`input {…}`) reach into the form. The guide advises a small CSS entry of its own for this page, not the whole theme's; the first
  task proves it on the starter theme and on the demo's before the API is settled.
- The forms' accent follows the site's colours; a theme changes them with `--color-accent` and the like on the wrapper.
- `hata:theme` writes no such view (Call: most themes need none); the guide shows a complete one.
- The preview of a theme that is not in use does not change the sign-in pages: a guest has no preview.

## Security

- The pages stay `noindex`, and get no trackers and no blocks: neither an advertising pixel nor an editor's HTML belongs where a password
  is typed.
- Heading and text are escaped. No link field (Call: a link beside a password field is a gift to phishing; a theme may print one).
- `ThemeErrorPages::RESERVED_SEGMENTS` stays: a miss under `/login/…` is not the theme's.

## Cost

Nothing chosen: no query, one check for the theme's view. A picture: read in the query that reads the logos (`SiteLogo`), so
none more. Only the sign-in pages pay; the admin and the site do not.

## Tests

Every one of the six pages in each layout and in a theme; a theme's view that throws; a missing picture; texts by language and their
fallback; `media.view` refused; nothing of the theme on the admin's own pages. In the browser: signing in on each layout, a
phone's width, dark mode, a keyboard.

## Work

1. The theme seam: `theme::auth`, the two directives, the fallback, the proof with two themes. Guide and themes spec.
2. The settings card, the three layouts redrawn, the picture and the texts. Specs account and site-settings.
3. The owner looks at the three layouts in the browser; then tests, the suites, release.

## Open questions

1. Is a picture enough, or is a separate one for the dark theme needed? Call: one picture; the gradient suits both.
2. Should the password confirmation, which opens inside the admin, carry the picture too? Call: yes, one look for all six.

## Changes

- **The CSS risk is solved by layers, not by a separate CSS entry:** `@hataAuthHead` names the order `properties, theme, base, site, components,
  utilities` before Hata's CSS, and a theme imports its whole CSS into `site`. Proved on two of the demo's themes, plain CSS and Tailwind: the
  form's fields and button keep the sizes and padding they have without a theme.
- The picture is read by a query of its own on the sign-in pages, not with the logos': the admin's pages would have paid for it.
- The pages were not `noindex` before, contrary to what is said above; they are now.
- `data-hata-light` on a theme's `<html>` keeps its page light.
- `SettingImage` is the one action behind the logos, the share image and this picture.
- The "or continue with email" line lost its own background, which showed as a patch on any frame.
- A theme without `auth.blade.php` is not booted on these pages.
