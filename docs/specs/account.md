# Account

The account pages (roadmap item 5a, decision 106): settings for any signed-in user. They don't require `admin.access`: users without access to the admin panel land here after logging in.

## Pages

| Page | Route | Name | Page class |
|---|---|---|---|
| Profile | `/settings/profile` | `account.profile` | `Hata\Livewire\Account\ProfilePage` |
| Language | `/settings/language` | `account.language` | `Hata\Livewire\Account\LanguagePage` |
| Security | `/settings/security` | `account.security` | `Hata\Livewire\Account\SecurityPage` |
| Appearance | `/settings/appearance` | `account.appearance` | `Hata\Livewire\Account\AppearancePage` |

The pages are `Hata\Pages\Page`s of the Account cluster (`Hata\Pages\AccountCluster`, key `account`, path `settings`, `requiresAdminAccess()` false; `/settings` is its redirect route `account`), registered by routes/admin.php. Middleware: `web, auth, verified`: who signed up and has yet to confirm the email gets the notice page instead ([security](security.md)). Security also requires `password.confirm` (`routeMiddleware()`). Sub-navigation is the cluster's side tabs (`cluster-tab-profile|language|security|appearance`). The sidebar shows an "Account → My profile" item to every authenticated user (active on `account.*`). The passkey well-known endpoints (`routes/web.php`) point at `account.security`.

## Profile

- Name and email (`ProfileValidationRules`). Changing the email resets `email_verified_at` and **needs the current password**, since a password reset goes to that address: the field `current_password` shows when the typed address differs from the stored one. `ProfilePage::save()` checks it, not the form, so a site's subclass without the field is refused too (the error is then under the address). Who signed up while new users confirm their email confirms the new address as well: the letter goes out and the notice page opens.
- Deleting your own account (requires the password), in a danger card under the form: `Hata\Actions\Users\DeleteOwnAccount`, the admin's delete of a user (`DeleteRecord::perform()`, `UserResource`'s hooks, the use of files forgotten) without its permission. The last super admin is refused in the dialog ([users](users.md), rule 3).
- **A site's own Profile page**: `config/hata.php` → `account.profile_page` (default `Hata\Livewire\Account\ProfilePage`) names a subclass whose `form()` adds, removes or reorders fields (`[...parent::form(), ...]`); the form is a resource's form of the user model (the internal, unregistered `Hata\Livewire\Account\ProfileResource`, which allows only `edit` of the signed-in user's own record), so it takes what such a form takes, relationship fields included (`CheckboxList`/`Select` `relationship()`, `saveRelationshipsUsing()`), except a relationship Repeater (`HasManyRepeater`, inline or `asList()`: refused with an `InvalidArgumentException` naming the page when the form is built, since the page neither draws nor saves its rows), and Save goes through `SaveRecord` with the form cards in its transaction; a changed address clears `email_verified_at` (`ProfileResource::beforeSave()`). Labels: `hata_pages.profile.fields.<name>` unless the field sets one. Another class is refused at boot (`InvalidArgumentException` naming the key, `HataServiceProvider::profilePageClass()`). Key, slug, cluster and permission are final, so the page stays `account.profile`.
- **Form cards** (target `profile`, `docs/specs/admin-extensions.md`): a site's cards are drawn in Hata's card frame around the "Profile information" section (top before it, main and side after it), through the generic `Page::formCardTarget()`. Saving stores the user and the cards in one transaction; with no card the page is unchanged. The same card view serves the user form and registration. Registration (target `register`, Fortify's plain form, a guest) validates the cards with Hata's rules in one pass and creates the user, the default role and the cards in one transaction; a card whose permission is an ability string is never shown to a guest.

- **Changing the email on a page of the site's own**: `Hata\Actions\Users\ChangeOwnEmail::handle($user, $email, $request)` stores the address in lower case, forgets the
  confirmation and sends the letter, unless the limit of letters is reached. The page validates the address and asks for the password (`Hata\Rules\CurrentPassword`) itself.

## Language

- A select from `config('hata.panel.interface_locales')`, saved to `users.locale` (`string(10)`, nullable).
- After saving, a full redirect (no `wire:navigate`): the interface and `<html lang>` switch immediately. The toast goes through `Notification::send()` (the session list, shown by the next page; spec notifications).
- The `SetLocale` middleware (web group) applies, for a signed-in user, `users.locale` else the site's default interface language (`ContentLocales::interfaceDefault()`), and for a guest the last visited site language else the default. An unknown value falls back to the default.
- `User` implements `HasLocalePreference`, so emails go out in the user's language.

## Security

The user's own password and keys. The site's limits, blocks and the pause of the mail are another page, "Site security" ([security](security.md)).

- Password change, 2FA (TOTP plus recovery codes) and passkeys come from the starter kit (Fortify). Strings are translated, and vendor literals are mapped through `Hata\Support\Translation\VendorTranslations`.
- **A changed password signs the user's other sessions out** at their next request, whoever changed it (this page, a reset, an admin): Laravel's `AuthenticateSession` on the `web` group, which Livewire's updates are in too. The session that changed it stays. No query of its own: `SetLocale` reads the user anyway.
- **The password confirmation is asked on the page's updates too**, not only when it opens: `RequirePassword` is one of Livewire's persistent middleware, for any page behind `password.confirm`. Once it has expired (`auth.password_timeout`), an action on an open page leads to the confirmation.
- **Wrong current passwords are limited** to 5 a minute per user, over all the forms that ask (`Hata\Rules\CurrentPassword`, in `PasswordValidationRules::currentPasswordRules()`).

## Appearance

- Light / dark / system (Flux `$flux.appearance`, stored in the browser).

## Sign-in pages

Sign in, registration, the notice to confirm the email, forgotten password, new password, password confirmation and the two-factor code (`resources/views/auth`, Fortify's views)
meet in `layouts/auth`, where `Hata\Support\Auth\AuthPage` chooses the frame (decision 136):

1. the theme's `auth.blade.php` ([themes](themes.md#the-sign-in-pages-authbladephp)), when the theme in use has one;
2. else the layout from Site settings → Appearance (`hata.panel.auth.layout`; an unknown one is `simple`).

- **Simple**: the logo over the form. **Card**: the form on a card. With a picture both show it behind the form, darkened, and the form on a
  card with the logo inside, so it is readable on any picture.
- **Split**: the picture in one half, the heading and text over it in white on a dark gradient as tall as the text (the rest of the picture stays clear but for a light shade under the logo); without a picture a dark shade of the site's
  accent colour, without a heading the site's name. Under `lg` only the form, with the logo.
- The texts take the page's language, else the default content language's, and are escaped.
- **Limits**: sign-ups, requests for a reset letter and failed sign-ins are counted per visitor, the first two for the whole site
  too; over a limit the same page answers 429 with the reason under the email. The sign-up form has a trap for bots
  ([security](security.md)). The language the sign-up form was read in is kept as the user's when it is not the site's default. Beside it stands the older limit of 5 sign-ins a minute per email and address.
- Every page is `noindex` and carries no trackers and no blocks. The form is always Hata's.
- **Cost:** nothing chosen: one look for the theme's file, no query, and a theme without the view is not booted. A picture: one query, on
  these pages only.

## Extending

- **A tab.** Any page in the cluster is a tab: `cluster()` returns `Hata\Pages\AccountCluster::class`, `permission()` null (or an ability), `slug()` its segment. Extend `Hata\Pages\AccountPage` to get both, add it with `Hata::pages()->add()` or `config/hata.php` -> `pages`, and it is at `/settings/<slug>`, named `account.<slug>`, behind `auth` and the page's `routeMiddleware()`, with Hata's own tabs. `Hata::pages()->remove('appearance')` or `modify()` changes one of Hata's by key (their cluster and permission are locked, as for every own page). Without `admin.access`, `Page::allows()` still checks the page's own permission.
- **Fields on Profile.** Form cards (target `profile`) or a `ProfilePage` subclass named in `account.profile_page`, as above.
- **Widgets.** Each tab is a page, so it draws header and footer widgets (v0.27.0, [widgets](widgets.md)):
  `Hata::widgets('pages.profile')`, `pages.security`, `pages.appearance`, `pages.language`, or a subclass's own
  `getHeaderWidgets()`.
- **Chrome.** The account pages belong to no panel; around them the layout draws the first panel, in config
  order, the user may enter (the admin for an admin), else the site's brand with no menu ([panels](panels.md)).
- **Cost.** Route work happens at registration only (and not at all with cached routes). The account pages cost what any cluster page costs ([hata-pages](hata-pages.md), "Clusters"): no query beyond the page's own; the profile's relationship fields cost what the same fields cost on a resource form. Requests outside `/settings` pay nothing for the cluster.

## Tests

`tests/Feature/Settings/*` (sessions and the confirmation over real requests: `AccountSessionsTest`), `tests/Feature/Pages/OwnPathClustersTest.php` (the cluster engine), `tests/Feature/Localization/SetLocaleTest.php`.
