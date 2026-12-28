# Security

> Design: `docs/superpowers/specs/2026-12-28-security-design.md` (v0.47.0). The account's own "Security" page (password,
> two-factor, passkeys) is another thing: [account](account.md).

What keeps open sign-up from being flooded. The code is `Hata\Security`.

## Limits

A visitor is an IPv4 address, or the /64 network of an IPv6 one (`MaskedIp::visitor()`).

| What | A visitor | The whole site |
|---|---|---|
| Sign-up | 5 an hour, and 30 sent forms with their mistakes | 30 an hour |
| "Forgot password" | 5 an hour | 60 an hour |
| "Send the email again", or a corrected address | 3 an hour an account | inside the 60 of "Forgot password" |
| Failed sign-ins | 30 in 10 minutes | none |

`config/hata.php` → `security`: `sign_ups_per_visitor`, `sign_ups_per_hour`, `resets_per_visitor`, `resets_per_hour`,
`sign_in_failures`; the site settings `security_<name>` override them. 0 is no limit. With `sign_ups_per_visitor` above 30 the
sent forms get the same number; with 0 they are not limited either.

- `Hata\Http\Middleware\GuardGuestForms` is on all of Fortify's routes (`fortify.middleware`) and acts on `register.store`,
  `password.email` and `login.store`, for guests, and on `verification.send`. It runs after `EnsureRegistrationIsEnabled`: closed sign-up is a 404.
- `Hata\Security\GuestLimits`: `signUp()`, `reset()`, `signIn()` and `confirmation()` (with the user) take the request and return the key of the message when it is
  refused, else null. They count **before** anything is written or sent, so many requests at once do not slip past;
  `giveBackSignUp()` (the form had a mistake) and `giveBackSignIn()` (it was no failure) take it back.
- What is refused is not counted: a limit raised in the admin works at once. The visitor's own limit is looked at first, so one
  visitor does not use up the site's ceiling.
- A request for a reset counts whether the mailbox is known or not, and is refused with the same words.
- **Over a limit** the same page is drawn with the message under the email and what was typed (never the password), as 429. A
  request that wants JSON gets 429 with `errors.email` (`Hata\Http\RefusedForm`).
- **The cache is down:** nothing is counted, the person goes on, the log has a warning without the store's address. (Laravel's own
  limit of sign-ins per email, `throttle:login`, does need the cache.)
- **Behind a proxy or a CDN** set Laravel's trusted proxies, or all visitors are one.
- **Cost:** a few cache operations when one of the three forms is sent; nothing on any other page.

## The trap

The sign-up form has the field `_gotcha`, hidden from people, as the public forms do ([inbox](inbox.md)). A request that fills it in
gets the answer of a successful sign-up; no user, no sign-in and no letter come of it, and it uses up no limit. A site's own copy
of `auth/register.blade.php` needs the field to have the trap.

## Confirmed emails

The switch "New users confirm their email" (Site settings → Access, `hata.panel.registration_confirms_email`, off at the start:
decision 2). While sign-up is open and it is off, the page warns.

**Two questions on the user, not one:**

| Method | Answers | For |
|---|---|---|
| `hasVerifiedEmail()` | may the user enter | the `verified` middleware |
| `hasConfirmedEmail()` | is the present email known to be the user's own: they followed its link, or an admin vouched for it ("Email verified" when creating a user, `hata:admin-create`, an address an admin changed on a confirmed user) | **whatever is shown by an address, such as the orders made with it** |

An old account, or one an admin made without vouching, enters (`hasVerifiedEmail()` is true) while its email is **not** confirmed. Never show what
belongs to an address on `hasVerifiedEmail()`. Such a user has no way to confirm the email yet: the notice page and the link are for who
has to.

- **Who has to confirm** is kept in `sign_ups` (`Hata\Models\SignUp`), written by `CreateNewUser` in its transaction: `user_id` (unique,
  cascade, to the table of the configured user model), `ip` (as in the events; emptied after 30 days), `must_confirm` (the switch at that
  moment), `confirmed_at` (the first time any address of theirs was confirmed). `hasVerifiedEmail()` is false only for a user without
  `email_verified_at` whose row says `must_confirm`. Nobody else is ever locked out, whenever the switch is turned; turning it off does not
  let in who was asked. One query a request, only for a user without a confirmed email. With no table yet, everybody enters.
- A site that replaces `CreateNewUser` with its own action calls `SignUp::record($user, $ip)` in it, or nobody is asked.
- **Until then** the account's pages, every panel and Fortify's two-factor and passkey routes (`HoldUnconfirmedUsers`) lead to the notice
  page; a script gets 403. A passkey left by a stranger would open the account after the address's owner took it over with a new password.
  `EnsureEmailIsVerified` is one of Livewire's persistent middleware, so a page left open stops as well.
- **The notice page** (`verification.notice`, view `auth/verify-email`): send the email again, correct the address, sign out. Correcting
  (`POST /email/verify/address`, `verification.address`, `CorrectEmailController`) asks for the password and sends to the new address; a letter it could not send is
  said there.
- **The link** confirms only the address it was sent to: `markEmailAsVerified()` writes on the condition that the address is still the same,
  and the correction locks the row, so a link followed at the same moment never confirms the new address.
- **The letter** is Laravel's `VerifyEmail` in the user's language and in the frame of the reset letter; the words of both and of
  the frame are `hata::auth.mail`, through `VendorTranslations`. `ConfirmationLetter` sends it after a sign-up, once, with or without
  Laravel's listener; when the mail server fails the account stays and the log has a warning.
- **A changed address** on the Profile page: who had to confirm confirms again; for the others nothing changes but that the new one is unconfirmed.

### Accounts that never confirm

`hata:users-prune-unconfirmed`, daily, deletes them after `hata.security.unconfirmed_days` (7; 0 keeps them), counted from the
sign-up or the last corrected address, through the users' own delete (`DeleteOwnAccount`), and writes one event. `Hata\Security\UnconfirmedAccounts`
(`query()`, `delete(SignUp): bool`) looks again under a lock and keeps an account that:

- confirmed any address, ever;
- has a role other than the one of new users, or a permission of its own;
- is named by an entry, a media file, or a row of any table whose foreign key points at the users: the site's orders too. A table that keeps a
  user's id **without a foreign key** is not seen.

An account that cannot be deleted stays, with a warning in the log, and the rest go on. While the switch is off nothing is deleted.

## Events

Table `security_events`, model `Hata\Models\SecurityEvent`: `type` (`Hata\Security\SecurityEventType`, `label()` in the current
language), `ip`, `hour`, `count`, `user_id`, `data` (JSON), `last_at`. Unique: `type`, `ip`, `hour`.

`Hata\Security\SecurityLog`:

- `count(SecurityEventType $type, ?string $ip)`: what visitors repeat (a limit reached, a caught bot): one row an hour for a kind
  and an address, with its `count`. An IPv6 visitor is written as its network (`2001:db8:1:1::/64`), a site's ceiling with
  an empty `ip`.
- `add(SecurityEventType $type, ?HataUser $by, array $data = [])`: what somebody did, or a command (null): a row of its own, `hour`
  null. `user_id` has no foreign key, since the users' table is the site's choice: it stays when the user is deleted.

An event that cannot be written is a warning in the log and nothing more. `hata:security-prune`, daily, deletes events after 30 days.

## Tests

`tests/Feature/Security/{GuestLimitsTest,SecurityLogTest,ConfirmedEmailsTest,PruneUnconfirmedUsersTest}.php`,
`tests/Feature/Auth/EmailVerificationTest.php`; in a browser `tests/Browser/AuthPageTest.php`.
