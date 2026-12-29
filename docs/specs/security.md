# Security

> Design: `docs/superpowers/specs/2026-12-28-security-design.md` (v0.47.0; the check for robots v0.48.0). The account's own "Security" page (password,
> two-factor, passkeys) is another thing: [account](account.md).

What keeps open sign-up from being flooded, what stops the mail when it is, and the page where the owner sees and ends it. The code is
`Hata\Security`, the pages `Hata\Livewire\Admin\Security`.

## Limits

A visitor is an IPv4 address, or the /64 network of an IPv6 one (`MaskedIp::visitor()`).

| What | A visitor | The whole site |
|---|---|---|
| Sign-up | 5 an hour, and 30 sent forms with their mistakes | 30 an hour |
| "Forgot password" | 5 an hour | 60 an hour |
| "Send the email again", or a corrected address | 3 an hour an account | inside the 60 of "Forgot password" |
| Failed sign-ins | 30 in 10 minutes | none |

`config/hata.php` → `security`: `sign_ups_per_visitor`, `sign_ups_per_hour`, `resets_per_visitor`, `resets_per_hour`,
`sign_in_failures`, and `unconfirmed_days`, `mails_per_minute` of the sections below; the site settings `security_<name>` override them (fields of the State page; `unconfirmed_days` of Site settings → Access). 0 is no limit, but of
`mails_per_minute`, which is at least 1. With `sign_ups_per_visitor` above 30 the
sent forms get the same number; with 0 they are not limited either.

- `Hata\Http\Middleware\GuardGuestForms` is on all of Fortify's routes (`fortify.middleware`) and acts on `register.store`,
  `password.email` and `login.store`, for guests, and on `verification.send`. It runs after `EnsureRegistrationIsEnabled`: closed sign-up is a 404.
- `Hata\Security\GuestLimits`: `signUp()`, `reset()`, `signIn()` and `confirmation()` (with the user) take the request and return the key of the message when it is
  refused, else null. They count **before** anything is written or sent, so many requests at once do not slip past;
  `giveBackSignUp()` (the form had a mistake) and `giveBackSignIn()` (it was no failure) take it back.
- What is refused is not counted: a limit raised in the admin works at once. The visitor's own limit is looked at first, so one
  visitor does not use up the site's ceiling.
- A request for a reset counts whether the mailbox is known or not, and is refused with the same words.
- **The site's ceiling of resets holds for admins too**, with no exception (the owner's decision, 2026-12-28): an answer that differs would reveal whose email is an admin's.
  An admin still signs in with the password or a passkey, and the limit can be raised on the State page.
- **The trail of the resets.** Each request that was let through is counted as `reset_request` with the visitor's address (never the email asked for), since a flood from many networks reaches the ceiling
  with nobody over a limit of their own. Letters of confirmation asked for again share the ceiling and leave no such row: their accounts are among the Sign-ups, with their addresses.
- **A corrected address** has one more limit, 6 attempts a minute for an account (`throttle:hata-correct-email`, as many as Fortify allows for the letter asked for again): the page says whether an address is
  taken, and would tell it without end. Over it: the message on the page, 429.
- **Giving back** uses the store's own `decrement()`, atomic wherever the store's is, and not the limiter's, which adds −1 and which Memcached is thought to refuse. Not tried on a real Memcached.
- **Over a limit** the same page is drawn with the message under the email and what was typed (never the password), as 429. A
  request that wants JSON gets 429 with `errors.email` (`Hata\Http\RefusedForm`).
- **The cache is down:** nothing is counted, the person goes on, the log has a warning without the store's address. (Laravel's own
  limit of sign-ins per email, `throttle:login`, does need the cache.)
- **At a ceiling of the site** `AttackNotice` tells the people (below).
- **Behind a proxy or a CDN** set Laravel's trusted proxies (`$middleware->trustProxies(at: …)` in `bootstrap/app.php`), or all visitors are one. The State
  page warns when a request brings `X-Forwarded-For`, `Forwarded`, `X-Real-IP` or `CF-Connecting-IP` from an address that is not trusted.
- **Cost:** a few cache operations when one of the three forms is sent, and one written row for a reset; nothing on any other page.

## The trap

The sign-up form has the field `_gotcha`, hidden from people, as the public forms do ([inbox](inbox.md)). A request that fills it in
gets the answer of a successful sign-up; no user, no sign-in and no letter come of it, and it uses up no limit. A site's own copy
of `auth/register.blade.php` needs the field to have the trap.

## The check for robots

Cloudflare Turnstile, on once both its keys are there: fields of the State page (`security_turnstile_site_key`, `security_turnstile_secret`, the second encrypted), else
`hata.security.turnstile` (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` in `.env`). It stands on sign-up and "Forgot password", and on each public form that has its switch on
([inbox](inbox.md)). Signing in does not ask for it, so wrong keys never keep an admin out.

**The contract** is `Hata\Contracts\BotCheck`, bound to `Hata\Security\Turnstile`; a site binds another service in its own provider.

| Method | |
|---|---|
| `isActive()` | whether it is set up; when not, the rest does nothing |
| `widget(string $action)` | the HTML inside a `<form>`; `$action` names the form in Cloudflare's reports |
| `snippet(string $action)` | the same as plain HTML for a page Hata does not draw |
| `passes(Request)` | asks the service; once a request, since an answer is good for one question |

A package's form (a checkout) prints `app(BotCheck::class)->widget('checkout')` and refuses when `passes($request)` is false.

- **The widget** (`partials/bot-check`) is drawn by a few lines of its own, not by Cloudflare's scan of the page, which does not see a page `wire:navigate` brought. The answer travels in the field
  `_bot_check`.
  Cloudflare's script is asked for once a box's dialog or form is on screen (a closed dialog draws nothing and asks for nothing);
  a box that has left the page by the time the script is there is left alone. A form sent without a new page dispatches
  `hata-bot-check-reset` (bubbling) on itself, and the widgets inside give a new answer.
- **After the limits**, so a visitor over theirs costs no request to Cloudflare. Who does not pass gives back the site's ceiling of sign-ups or resets, but keeps the try (30 sign-up forms, 5 resets an hour).
  The caught bot (`_gotcha`) is never asked about.
- **Refused:** the same page with the message and what was typed, as 422 (JSON: `errors.email`), and the event `bot_check` with the address.
- **Let through, with a warning in the log:** Cloudflare gives no answer within 5 seconds or an error of its own, or does not take the secret any more. An empty answer is asked about too: while Cloudflare is down its widget
  gives nobody an answer. Cloudflare down for the browser alone refuses the person.
- **Saving the keys.** The secret is tried at Cloudflare and refused when it is unknown. A new site key needs its secret again; clearing the site key deletes the secret and switches the check off,
  unless keys are in `.env`: those take over, and are removed there. What the server cannot know at saving, the State page shows after it: the widget as a visitor sees it, with the error of a wrong site key, and
  its answer tried at once with the secret (`tryBotCheck()`, for `security.manage`), since the keys of two different widgets are both real and refuse everybody.
- **Back** may bring a page with an answer that was used: the widget is reset (`pageshow`), in the copied HTML too.
- The visitor's address is not sent to Cloudflare by the server.
- A site's own copy of `auth/register.blade.php` or `auth/forgot-password.blade.php` needs the widget, or it is refused with the keys on.

**Cost:** one request to Cloudflare for each form sent, before the answer; nothing without keys. The page loads Cloudflare's script only where the widget is.

## Confirmed emails

The switch "New users confirm their email" (Site settings → Access, `hata.panel.registration_confirms_email`, off at the start:
decision 2). While sign-up is open and it is off, the page warns.

**Two questions on the user, not one:**

| Method | Answers | For |
|---|---|---|
| `hasVerifiedEmail()` | may the user enter | the `verified` middleware |
| `hasConfirmedEmail()` | is the present email known to be the user's own: they followed its link, or an admin vouched for it ("Email verified" when creating a user, `hata:admin-create`, an address an admin changed on a confirmed user) | **whatever is shown by an address, such as the orders made with it** |

An old account, or one an admin made without vouching, enters (`hasVerifiedEmail()` is true) while its email is **not** confirmed. Never show what
belongs to an address on `hasVerifiedEmail()`. Such a user may confirm the email all the same: `POST /email/verification-notification` (`verification.send`)
sends the letter to anyone signed in whose email is not confirmed, within the same limits, and its link works for them (`ConfirmEmailController`, in the
place of Fortify's). Hata's own pages offer no button for it; a site's page may. An admin with the right to edit the user can also: **Confirm the email** in the list of users and on the user's page (`confirmEmail` of `UserResource`),
also for whom the letter never reaches.

- **Who has to confirm** is kept in `sign_ups` (`Hata\Models\SignUp`), written by `CreateNewUser` in its transaction: `user_id` (unique,
  cascade, to the table of the configured user model), `ip` (as in the events; emptied after 30 days), `must_confirm` (the switch at that
  moment), `confirmed_at` (the first time any address of theirs was confirmed). `hasVerifiedEmail()` is false only for a user without
  `email_verified_at` whose row says `must_confirm`. Nobody else is ever locked out, whenever the switch is turned; turning it off does not
  let in who was asked. One query a request, only for a user without a confirmed email. With no table yet, everybody enters.
- A site that replaces `CreateNewUser` with its own action calls `SignUp::record($user, $ip)` in it, or nobody is asked, the Sign-ups page does not list them and the clean-up never sees them.
- **Until then** the account's pages, every panel and Fortify's two-factor and passkey routes (`HoldUnconfirmedUsers`) lead to the notice
  page; a script gets 403. Two-factor set up before the address is known to be the user's would lock its owner out, and a passkey would let its maker back in.
  `EnsureEmailIsVerified` is one of Livewire's persistent middleware, so a page left open stops as well.
- **The notice page** (`verification.notice`, view `auth/verify-email`): send the email again, correct the address, sign out. Correcting
  (`POST /email/verify/address`, `verification.address`, `CorrectEmailController`) asks for the password and sends to the new address; a letter it could not send is
  said there, and so is one asked for again (`GuardGuestForms` sends it itself; JSON gets 503).
- **The link** confirms only the address it was sent to: `markEmailAsVerified()` writes on the condition that the address is still the same,
  and the correction locks the row, so a link followed at the same moment never confirms the new address.
- **Taking an account over.** Whoever owns the address may set a new password through "Forgot password", though a stranger made the account: with an address of their own, confirmed, with a passkey added, and then
  changed to the victim's. So `ResetUserPassword` deletes the passkeys and the two-factor of an account whose email is not confirmed (`hasConfirmedEmail()`), in the transaction of the password. **Not for staff**
  (`UnconfirmedAccounts::isStaff()`: a role other than the one of new users, or a permission of its own): an admin made by a command may have no confirmed email, and must not lose two-factor to whoever reads the mailbox. The
  stranger's open sessions and "remember me" end with the password (decision 134), and a changed address waits nowhere: it is stored at once, and a link sent to an earlier one confirms nothing.
- **The letter** is Laravel's `VerifyEmail` in the user's language and in the frame of the reset letter; the words of both and of
  the frame are `hata::auth.mail`, through `VendorTranslations`. `ConfirmationLetter` sends it after a sign-up, once, with or without
  Laravel's listener; when the mail server fails the account stays and the log has a warning.
- **A changed address** on the Profile page: who had to confirm confirms again; for the others nothing changes but that the new one is unconfirmed.

### Accounts that never confirm

`hata:users-prune-unconfirmed`, daily, deletes them after `hata.security.unconfirmed_days` (7; 0 keeps them), counted from the
sign-up, the last corrected address or the end of the last pause of the mail, through the users' own delete (`DeleteOwnAccount`), and writes one event. `Hata\Security\UnconfirmedAccounts`
(`query()`, `delete(SignUp): bool`) looks again under a lock and keeps an account that:

- confirmed any address, ever;
- has a role other than the one of new users, or a permission of its own;
- is named by an entry, a media file, or a row of any table whose foreign key, of one column or several, points at the users: the site's orders too. A table that keeps a
  user's id **without a foreign key** is not seen: a package whose rows must keep their user declares one.

An account that cannot be deleted stays, with a warning in the log, and the rest go on. While the switch is off, or the mail is paused (nobody can confirm then), nothing is deleted by the command. By hand the same is done from the Sign-ups page.

## The pause of the mail

One switch stops every letter of the site and keeps it for later. `Hata\Security\MailPause`:

| Method | |
|---|---|
| `isOn()`, `state()` | for a page: from the site's settings, no query of its own; `state()` is since when and the id of who (null: a command) |
| `isOnNow()` | for whoever is about to send: one query to the table, so a worker that has run for hours sees the pause at once |
| `on(?HataUser $by)` | false when it is paused already |
| `off(?HataUser $by, array $dropKinds = [])` | false when it is not paused, and then nothing is deleted: of two admins the first one's choice holds |
| `waiting()`, `failed()` | how many letters, by kind; `MailPause::label($kind)` names a kind |
| `retryFailed()`, `deleteFailed()` | the failed letters go once more from the first attempt, or are deleted; how many |
| `letThrough(Closure)` | its letters go though the mail is paused; only for what nobody outside can start |

The state is the stored-only setting `mail_paused`, so clearing the cache does not end it. Both turns are events.

**Holding.** `HoldLetter` listens to Laravel's `MessageSending`, so it does not matter who sends: Hata, a package, the site, a job of the queue.
It is put before the listeners there are when the application has booted, and asks all the others itself: one that changes the letter
or cancels it still does, and one that returns something (every arrow function does), which ends Laravel's event, cannot let the letter past.
A letter becomes a row of `held_mails` (`HeldMail`): the whole Symfony message with its attachments read in, the mailer, the kind (class of the notification
or mailable, or `other`), and when its link dies. Recipients, subject and message are encrypted; the kind and the mailer are not. The row is in the caller's transaction, so a
rollback takes it away. A letter that cannot be stored (the database, or a mailer made by `Mail::build()`, which could not be found again) is neither sent nor lost
silently: the sender gets `LetterNotHeld`, which is a mail server's exception and says nothing of the letter. What sends mail past Laravel's mailer is not held.

**Two letters go all the same:** the test letter of the Email settings, and a password reset (`ResetPassword` or its child) to a user with `admin.access`, or the owner could be
locked out. The limits of "Forgot password" count the second as ever.

**Deliveries of the email channel** are not held but wait where they are: `pending`, with "The mail is paused", no attempt spent and no
next one set, so the minute's command does not meet them ([channels](channels.md)). `waiting()` counts them as `ChannelMail` (the forms) and `LetterMail` (the outbox), and
deleting such a kind makes them `failed`, where "Send again" works. The other channels go on.

**Accounts not confirmed** are not deleted by the command during a pause, and `off()` moves `sign_ups.updated_at` of every one of them to now, in its transaction, so their days count anew. (The Sign-ups page shows `created_at`.)

**Releasing.** `hata:mail-release` every minute: `security.mails_per_minute` letters (60, at least 1), the oldest first, and before each it looks whether the mail
is paused again. The command is scheduled `onOneServer()`, so several servers share the pace when they share the cache store; with a cache of its own each sends that many. Without cron nothing goes. The deliveries go at the pace of `hata:deliver`, beside these. When the table cannot be read (a site not migrated yet) the command warns, there and in the log, and does not fail.

- **Mark, send, delete.** A letter is claimed by one conditional update, so two processes send it once. A process killed between the mark and the delete leaves
  a letter that may or may not have gone: after 10 minutes it is `failed` ("may have gone") and **not** sent again. The other order would send it twice.
  A mail server that takes a letter and breaks off before saying so gets it again: that cannot be told from a refusal.
- **A failure** is tried again after 1 minute, 5, 30, 120 and 720; the sixth is `failed` (`error`, `response_code`, `errorText()`). A letter that cannot be read (`APP_KEY` changed) is at once.
- A released letter goes straight to its mailer's transport: the listeners of `MessageSending` had their say when it was held. `MessageSent` is fired, with only `mailer` in its data.
- **Links that died** are not sent: Laravel's reset letters live `auth.passwords.<broker>.expire` minutes and confirmations `auth.verification.expire`, from when they were held. A letter of the site's own class
  that is not a child of Laravel's has no expiry.
- **After 14 days** `hata:security-prune` deletes what is left, the failed too; the day before the bell of everyone with `security.manage` says how many.

**Commands:** `hata:mail-pause`; `hata:mail-resume --drop=ResetPassword --drop=other` (the class, its short name or `other`; one that nobody waits for stops the command, and the mail stays paused); `hata:mail-release`.

**Cost:** one small query for each letter sent; nothing on a page.

**The bar.** While the mail is paused every screen of every panel has a red bar for whoever has `security.manage` (`partials/admin/security/mail-paused-bar`, in
`layout-main`): no query of its own. Pausing and resuming load the page anew, so it is there, or gone, at once.

## Events

Table `security_events`, model `Hata\Models\SecurityEvent`: `type` (`Hata\Security\SecurityEventType`, `label()` in the current
language), `ip`, `hour`, `count`, `user_id`, `data` (JSON), `last_at`. Unique: `type`, `ip`, `hour`.

`Hata\Security\SecurityLog`:

- `count(SecurityEventType $type, ?string $ip)`: what visitors repeat (a limit reached, a caught bot, and `reset_request`, which is no refusal and is not in the number of refusals): one row an hour for a kind
  and an address, with its `count`. An IPv6 visitor is written as its network (`2001:db8:1:1::/64`), a site's ceiling with
  an empty `ip`.
- `add(SecurityEventType $type, ?HataUser $by, array $data = [])`: what somebody did, or a command (null): a row of its own, `hour`
  null. `user_id` has no foreign key, since the users' table is the site's choice: it stays when the user is deleted.

An event that cannot be written is a warning in the log and nothing more. `hata:security-prune`, daily, deletes events after 30 days with
their deliveries, and also old held letters and ended blocks.

`address()` is the visitor's address or the one blocked, `details()` how many accounts or letters were deleted.

## Blocked addresses

Table `blocked_addresses`, model `BlockedAddress`: `network` (unique, written in one way by `Hata\Security\Network`: `203.0.113.7/32`,
`2001:db8:1:1::/64`), `reason`, `until` (null: for good), `user_id` (no foreign key, as in the events). Written only through `Hata\Security\Blocklist`:

- `has(?string $ip): bool`: one look for each length a network may have. An IPv4 address inside an IPv6 one (`::ffff:203.0.113.7`) is the IPv4 address it is,
  here and in every refusal.
- `add($network, $reason, $until, $by, $ownIp, $serverIp)`: the same network again gets the new term. Throws `AddressRefused` for what is no address, a
  network wider than /16 (IPv6 /32), one that holds the admin's own address, and one that holds the server's or the loopback.
- `remove(BlockedAddress, $by)`, `unblock(Network)` (every block that covers it), `prune()`. Blocking and unblocking are events.

**What a request reads** is a copy in the stored-only setting `security_blocklist` (network => when it ends, 0 for good), so it costs no query. The table is the
truth: each change writes the copy anew in its transaction, under a lock on the copy's row, so two admins at once lose nothing. A block ends by the clock, with no command.
Under Octane the settings are kept for the life of the process, so a new block, as any setting, works in the other workers only once they are restarted (`octane:reload`).

**`RefuseBlockedAddresses`** is a global middleware, the last of them: after Laravel's `TrustProxies`, which tells the visitor from the proxy, and before a session, a route
or a view. The answer is `403` with the text `Forbidden`, everywhere. What cannot be read (no table, a broken value, no cache) refuses nobody. Files the web server gives by itself
are not refused, nor is this a protection from DDoS: the request still reaches PHP.

**Nobody is blocked automatically:** mobile operators put thousands of people behind one address. The page says so.

`hata:unblock {address}` removes every block that covers the address, for an admin who is locked out.

## The notice of an attack

When a ceiling of the whole site refuses somebody, `Hata\Security\AttackNotice` tells of it, at most once an hour for each ceiling: the bell of everyone with `security.manage`, with buttons to
the addresses (for resets the tab "Busiest addresses" of the events, for sign-ups the Sign-ups page) and to the pause, and the channels chosen on the State page (the stored-only setting `security_notice_channels`, ids as text). The event is the deliverable ([channels](channels.md)), `security.sign_up_ceiling` or
`security.reset_ceiling` in a webhook, and its link leads to the State page. The channels are sent to after the answer and tried again as any delivery is; what fails is a warning in the log, never the visitor's trouble.
An email channel cannot deliver while the mail is paused, and the choice says so. With a cache that is down there is no ceiling and no notice.

## The page

"Administration" → **Site security**, the cluster `SecurityCluster` (key `site-security`, `/admin/site-security`; the key and the name `security` are the account's own page's). `security.view` looks, `security.manage` changes, and each action
asks for it on the server. Both are reserved: no role has them until a super admin gives them ([roles](roles.md)).

| Tab | Page, key | Address | |
|---|---|---|---|
| State | `SecurityStatePage`, `security-state` | `state` | numbers of the last hour and day; pause and resume; the switch of public registration; failed letters; the limits; the keys of the check for robots; the channels of the notice; the warning of an untrusted proxy |
| Events | `SecurityEventsPage`, `security-events` | `events` | the tab **Busiest addresses of the last day** (`?tab=busiest`): the rows with an address, the largest count first, an IPv6 network as one; on a phone the address and its count (`203.0.113.7 × 12`) stand under the kind; filters by kind and time; **Block** on a row with an address |
| Blocked addresses | `BlockedAddressesPage`, `blocked-addresses` | `blocked` | the blocks that have not ended; **Block**, **Unblock** |
| Sign-ups | `SignUpsPage`, `sign-ups` | `sign-ups` | who signed up themselves; filters by state and time, "Only from this address"; **Block**; **Delete unconfirmed** |

- **State** is a `SettingsPage`, read-only without `security.manage`. Save stores only what changed, so an untouched limit still follows the config. The switch of registration is the one of Site
  settings → Access: whoever has `security.manage` may turn it without `settings.edit`.
- **Resume** shows what waits by kind. Nothing is ticked: all is sent. A ticked kind is deleted, and under each stands how many letters that is.
- **Block** opens a dialog filled with the row's address as it is stored (an IPv6 visitor's /64), a term (an hour, a day, a month, for good; a day at first) and a reason. It is not offered for an address that is blocked.
- **Delete unconfirmed** takes the accounts that never confirmed, from the time and the address the list shows, and only through `UnconfirmedAccounts::delete()`, so staff and whoever something hangs on stay. The question says how many; while the mail is paused it adds that these people could not confirm; the end says how many
  were deleted and how many kept. It goes in steps of 8 seconds, each a request the page asks for by itself, so thousands time nothing out; closing the page stops it, and it may be started again. What it covers is fixed when it is confirmed: who signs up later stays. Each step that deleted anything is an event.

**Cost:** State: a query for the channels, two or three for the letters, one for who paused, four for the numbers (after the page, lazily). The lists: one query with the users, and the count.

## Tests

`tests/Feature/Security/{GuestLimitsTest,SecurityLogTest,ConfirmedEmailsTest,PruneUnconfirmedUsersTest,MailPauseTest,BlocklistTest,AttackNoticeTest,SecurityPagesTest,BotCheckTest,TakenOverAccountTest}.php`,
`tests/Feature/Auth/EmailVerificationTest.php`; in a browser `tests/Browser/{AuthPageTest,SecurityPageTest}.php`.
