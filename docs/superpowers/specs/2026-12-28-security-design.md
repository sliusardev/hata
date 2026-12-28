# Security: open sign-up without floods, and a pause for the site's mail

Date: 2026-12-28. Target: v0.47.0 (all of it inside Hata), v0.48.0 (Turnstile). Status: released in v0.47.0, Turnstile **in progress**; approved by the owner
2026-12-28. "Call" marks the author's decision, open to correction. Roadmap item 13.

## Intent

On another site of the owner's a few addresses signed up thousands of accounts. Each got a "confirm your email" letter, so the
site itself bombed strangers' mailboxes, and its sender was on the way to a blacklist. There, a button that pauses the mail helped.

Hata's sites will have open sign-up: a shop's customers get an area of their own with their orders. Today sign-up has no
limit at all, "Forgot password" is held back per mailbox but not per visitor, and nothing can stop the mail.

**Goals**
- A flood stops by itself, at night too, before it does harm.
- One button holds all outgoing mail; held letters wait, and are then sent or deleted.
- The owner learns of an attack at once, and can end it and clean up from one page.
- An email is known to belong to the person who typed it: the customers' area will show orders by it.

**Non-goals:** protection from DDoS (the web server's or Cloudflare's work: a blocked visitor still reaches PHP); a firewall;
the customers' area itself (its own design, next).

**Anti-goals:** locking out the owner; punishing real people who share an address (mobile operators put thousands behind
one); a letter lost without a trace.

## Approaches

1. **Limits, the pause and blocks in Hata, then Cloudflare Turnstile as an option: chosen by the owner.** Works on any hosting
   at once; Turnstile adds what limits cannot do against thousands of addresses.
2. All at once with Turnstile. Later, and the first part is useful alone.
3. Cloudflare in front only. Nearly no code, but no pause, no clean-up, and set up by hand for every site.

## 1. Limits

A visitor is an IP address, of IPv6 its /64 network, as in the public forms (`MaskedIp::visitor()`).

| What | A visitor | The whole site |
|---|---|---|
| Sign-up | 5 an hour | 30 an hour |
| "Forgot password" | 5 an hour | 60 an hour |
| "Send the confirmation again" | 3 an hour per account | counted in the site's 60 |
| Sign-in, beside today's 5 a minute per email and address | 30 failures in 10 minutes | none |

- The numbers are fields of the Security page. Over a limit: a plain message and 429. Counted before any letter or row.
- When the site's ceiling of sign-ups is reached, nobody can sign up until the hour passes. Call: a pause in sign-ups is
  cheaper than a flood; signing in and ordering go on.
- The sign-up form gets the hidden field `_gotcha`. A caught bot sees the usual answer; no account, no letter.
- With a cache that is down nothing is counted, and the log says so, as the forms do.

## 2. Confirming the email

A switch "New users confirm their email" on the Access page, off at the start (decision 2 stands for sites without mail).

- On: who signs up gets a letter with a link and cannot enter any panel before following it (the `verified` middleware is
  there already). It applies to accounts made after it was switched on, so nobody who works today is locked out.
- With sign-up open and the switch off the page warns.
- An account that never confirmed is deleted after 7 days (a field; 0 keeps them), by a daily command. Only accounts that
  signed up themselves, hold no permission and own no records are deleted.

## 3. The pause of the mail

- A button "Pause the mail" on the Security page, with who pressed it and when; a red bar on every admin screen while it is on.
  `hata:mail-pause` and `hata:mail-resume` do the same from a terminal.
- **Every letter is held**, whatever sends it (Hata, a package, the site's own code): at Laravel's `MessageSending`. It is
  stored encrypted in `held_mails`: to whom, subject, kind, the letter, the mailer, when.
- The email channel's deliveries simply stay `pending` with "The mail is paused": they have a queue of their own.
- Telegram, Slack and webhooks go on.
- **Two letters still go:** a password reset for a user who may enter the admin (else the owner could be locked out) and the
  test letter of the Email settings.
- **Resuming** shows how many wait, by kind, and asks: send all, or delete some kinds first ("confirmations: 4 120, orders: 6").
  They are sent by the scheduler, 60 a minute (a field), so the mail server is not flooded in turn. Reset and confirmation
  links that have expired are not sent.
- Held letters older than 14 days are deleted, with a notice in the bell the day before.

## 4. Blocked addresses

- A list: an address or a network (`203.0.113.7`, `203.0.113.0/24`, IPv6 up to /48), a reason, until when (an hour, a day, a month,
  for good), who added it. A blocked visitor gets a bare 403 everywhere, the shop's requests included.
- Refused: a network that holds one's own address or the server's, and one wider than /16 (IPv6 /32).
  `hata:unblock <address>` helps from a terminal.
- The list is one cached value read with the site's settings: no query per page.
- Call: **no automatic blocking.** Mobile operators share addresses, so a robot would block real buyers; limits already stop the
  flood. The notice of an attack offers "Block" in one press.
- Behind a proxy that Laravel does not trust every visitor has one address, and limits or a block would hit everybody. The
  page detects it (forwarding headers from an untrusted address) and says what to set.

## 5. The Security page

"Administration" → "Security", permissions `security.view` and `security.manage` (super-admin has them; Call: not given to
`admin` by itself).

- **State:** sign-up open or closed, with a switch; the mail on or paused; sign-ups in the last hour and day.
- **Events:** a limit reached, a caught bot, the mail paused or resumed, an address blocked; with address and count, grouped by
  hour, so an attack adds rows by the hour and not by the request. Kept 30 days. Full addresses are stored here (they
  are needed to block) and nowhere else.
- **Clean-up:** accounts that signed up in a chosen time, or from an address, and never confirmed: shown as a list, deleted
  together after a question. For that a sign-up's address is kept 30 days.
- **Notice:** when a site's ceiling is reached, once an hour: the bell of everyone with `security.manage`, and the channels chosen on the
  page (Telegram). Never by email when it is the mail that is attacked. It links to the page, where the buttons are.

## 6. Turnstile (v0.48.0)

Two keys on the Security page switch it on for sign-up, "Forgot password" and, by a switch each, public forms. The shop's
checkout may ask for the same check through one method. The token is checked on the server. If Cloudflare does not answer,
the person is let through and the limits stay. A contract (`BotCheck`) leaves room for another service.

## Then

The customers' area: a panel of its own in `hata-shop`, showing a signed-in buyer the orders made with their **confirmed**
email. It needs parts 1 and 2 of this design, and gets its own.

## Open questions

None that stop the work; the numbers above are first guesses, all changeable in the admin.

## Changes

- 2026-12-28, planning: who must confirm is kept in a table of sign-ups (`must_confirm`), not worked out from the date the switch
  was turned on. Nobody who exists or is made by an admin can be locked out, and the table also holds the address a clean-up needs.
- 2026-12-28, limits: an IPv6 visitor is written down as its /64 network, not the full address, so one that changes address with
  every request adds no rows; the network can be blocked as it is. An event of the whole site has no address.
- 2026-12-28, limits: a caught bot is counted before the limits, so bots do not use up the site's ceiling of sign-ups. What a limit
  refuses is not counted, so a limit raised in the admin works at once. Beside the 5 sign-ups a visitor may send the form 30 times
  an hour, mistakes included (more when the limit itself is higher; no such limit when it is 0).
- 2026-12-28, events: a user's id is kept without a foreign key, since the users' table is the site's choice.
- 2026-12-28, confirming: two questions instead of one, `hasVerifiedEmail()` (may enter) and `hasConfirmedEmail()` (the address is known
  to be theirs). The customers' area shows orders on the second. Old and admin-made users cannot confirm an email yet; that area will
  need to offer it.
- 2026-12-28, confirming: `sign_ups` also has `confirmed_at`, so an account that was confirmed and then changed its address is never taken for
  one that never confirmed. The notice page corrects a mistyped address, with the password. Two-factor and passkeys wait too.
- 2026-12-28, confirming: a kind of event `confirm_limit`. The clean-up also keeps an account named by any foreign key of the site's tables,
  and deletes nothing while the switch is off.
- 2026-12-28, confirming: Laravel's reset letter and the frame of its letters were in English for everybody; they are translated now.
- 2026-12-28, the pause: the listener runs first and asks the others itself, not last: a listener that returns anything ends Laravel's
  event, and a last one would never have heard of the letter.
- 2026-12-28, the pause: a letter is marked, then sent, then deleted. One whose process died midway is kept as failed ("may have gone")
  rather than sent twice. A letter that fails six times, over 15 hours, is kept as failed too.
- 2026-12-28, the pause: `held_mails` has the encrypted `subject` instead of a `label` (the label is made from the kind), and `attempts`, `claimed_at`, `failed_at`, `error`,
  `response_code`. The waiting deliveries of the email channel are counted among the kinds and can be deleted with them (they become `failed`).
- 2026-12-28, the pause: "Send a test" of the email channel or of a message is not held and not sent: it says that the mail is paused.
- 2026-12-28, blocks: the middleware is the last of the global ones, not the first: before Laravel's `TrustProxies` the visitor behind a proxy has the proxy's address. It still
  runs before the session and any route.
- 2026-12-28, blocks: an IPv6 network may be as wide as /32, which the refusals of part 4 name; "up to /48" in its first line was narrower.
- 2026-12-28, the page: it is called "Site security" (`/admin/site-security`), as "Security" is the account's own page. The clean-up runs in steps of a few seconds. The notice in the bell
  leads to the events, and "Block" is one press on an event's row: a ceiling of the site has no address of its own to block.
- 2026-12-28, the page: failed letters are listed by kind, with "Try again" and "Delete"; an admin who may edit a user can confirm their email by hand.
- 2026-12-28, final review: a new password through "Forgot password" removes the passkeys and the two-factor of an account whose email is not confirmed, staff excepted: a stranger could
  confirm an own address, add a passkey, change the address to the victim's and keep a key to the account.
- 2026-12-28, final review: unconfirmed accounts are not deleted while the mail is paused, and their days count anew after it. A foreign key of several columns keeps its account too.
- 2026-12-28, final review: resets that were let through are events too (`reset_request`), and the events have a tab of the busiest addresses, where the notice leads; for sign-ups it leads to the Sign-ups page.
- 2026-12-28, final review: correcting an address is limited to 6 attempts a minute. What does not count is given back by the store's own `decrement()`.
- 2026-12-28, decided by the owner: the site's ceiling of resets holds for admins too, with no exception. An answer that differs would reveal whose email is an admin's; an admin still signs in with the password or a
  passkey, and the limit can be raised on the page. (During a pause an admin's reset letter still goes: that shows in no answer.)
- 2026-12-28, Turnstile: signing in is not checked, so wrong keys cannot lock an admin out. The secret is tried at Cloudflare when it is saved, and the State page shows the widget, where a wrong site key shows.
- 2026-12-28, Turnstile: a secret Cloudflare no longer takes lets people through too, as silence does: the fault is the site's, and the limits stay.
- 2026-12-28, Turnstile: the switch of a public form is off at first, as its HTML is the site's own and needs the widget (`@hataBotCheck`). Its refusals are no events: the forms store no full address.
- 2026-12-28, final review of Turnstile: the State page tries its own widget's answer, as the keys of two widgets pass every check at saving and then refuse everybody. A page brought by Back gets a new answer.
