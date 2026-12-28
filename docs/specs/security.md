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
| Failed sign-ins | 30 in 10 minutes | none |

`config/hata.php` → `security`: `sign_ups_per_visitor`, `sign_ups_per_hour`, `resets_per_visitor`, `resets_per_hour`,
`sign_in_failures`; the site settings `security_<name>` override them. 0 is no limit. With `sign_ups_per_visitor` above 30 the
sent forms get the same number; with 0 they are not limited either.

- `Hata\Http\Middleware\GuardGuestForms` is on all of Fortify's routes (`fortify.middleware`) and acts on `register.store`,
  `password.email` and `login.store`, for guests. It runs after `EnsureRegistrationIsEnabled`: closed sign-up is a 404.
- `Hata\Security\GuestLimits`: `signUp()`, `reset()` and `signIn()` take the request and return the key of the message when it is
  refused, else null. They count **before** anything is written or sent, so many requests at once do not slip past;
  `giveBackSignUp()` (the form had a mistake) and `giveBackSignIn()` (it was no failure) take it back.
- What is refused is not counted: a limit raised in the admin works at once. The visitor's own limit is looked at first, so one
  visitor does not use up the site's ceiling.
- A request for a reset counts whether the mailbox is known or not, and is refused with the same words.
- **Over a limit** the same page is drawn with the message under the email and what was typed (never the password), as 429. A
  request that wants JSON gets 429 with `errors.email`.
- **The cache is down:** nothing is counted, the person goes on, the log has a warning without the store's address. (Laravel's own
  limit of sign-ins per email, `throttle:login`, does need the cache.)
- **Behind a proxy or a CDN** set Laravel's trusted proxies, or all visitors are one.
- **Cost:** a few cache operations when one of the three forms is sent; nothing on any other page.

## The trap

The sign-up form has the field `_gotcha`, hidden from people, as the public forms do ([inbox](inbox.md)). A request that fills it in
gets the answer of a successful sign-up; no user, no sign-in and no letter come of it, and it uses up no limit. A site's own copy
of `auth/register.blade.php` needs the field to have the trap.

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

`tests/Feature/Security/{GuestLimitsTest,SecurityLogTest}.php`.
