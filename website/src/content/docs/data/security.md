---
title: Security
description: Limits on sign-up, confirmed emails, a pause for the site's mail and blocked addresses.
---

A site with open sign-up can be flooded: a robot makes thousands of accounts, and the site sends as many letters to strangers. Hata
stops the flood by itself, and **Administration → Site security** shows what happens and lets you end it.

A super admin sees the page. To others give the permissions "See the security events…" (look) and "Block addresses, pause the mail…" (change): no
role has them at the start.

## During an attack, step by step

1. A notice comes to the bell, and to the channels you chose. Open **Site security**.
2. **Pause the mail.** No letter leaves the site from this moment. They are kept, not lost.
3. If people do not need to sign up right now, turn **Public registration** off and save. Whoever has an account still signs in.
4. Open **Events** and find the address with the most refusals. **Block** it, for a day at first.
5. Open **Sign-ups**, choose the last hour or day, and press **Delete unconfirmed**. Staff, and whoever has an order, stay.
6. Come back to **State** and press **Resume the mail**. Tick "Confirm the email" if its letters are for the robot's accounts: they are deleted, the rest are sent.
7. Turn registration on again.

Choose the channels of the notice beforehand, and one of them a messenger: an email cannot reach you while the mail is paused.

## Limits

| What | One visitor | The whole site |
|---|---|---|
| Sign-up | 5 an hour | 30 an hour |
| Forgot password | 5 an hour | 60 an hour |
| Failed sign-ins | 30 in 10 minutes | no limit |

The numbers are fields of **State**; 0 is no limit. A site that expects many sign-ups, after an advertisement for example, raises the second column first.

## Confirmed emails

**Site settings → Access → New users confirm their email.** Whoever signs up gets a letter with a link and enters after following it. Accounts that never do are deleted after 7 days.
People who had an account before are not asked. When the letter never comes, open the user's "⋮" in **Users** and choose **Confirm the email**.

In code, show what belongs to an address (orders, for example) only to a user whose email is known to be theirs:

```php
if ($user->hasConfirmedEmail()) {
    // the orders made with $user->email
}
```

A site that replaces the sign-up action calls `Hata\Models\SignUp::record($user, $request->ip())` in it. A table that keeps a user's id needs a foreign key to the users, or the clean-up does not
know that the user is needed.

## The pause of the mail

While it is on, every admin screen has a red bar. Letters wait up to 14 days. Two still go: a password reset for somebody who may enter the admin, and the test letter of the email settings. Telegram, Slack and webhooks go on.

After the pause the letters go 60 a minute, so that the mail provider does not take them for spam; this needs the site's scheduler (cron). Links that have expired meanwhile are not sent.

## Blocked addresses

One address (`203.0.113.7`) or a network (`203.0.113.0/24`), for an hour, a day, a month or for good. Hata does not block anybody by itself: a mobile operator may have thousands of
people behind one address. It also refuses to block your own address, the server's, and a network wider than /16 (IPv6 /32).

Blocks do not replace a protection from DDoS, which belongs to the web server or a service such as Cloudflare.

## Behind a proxy or Cloudflare

The site must know the proxy, or every visitor has its address: the limits then count all together, and a block shuts out everybody. **State** warns about it. In `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->trustProxies(at: ['10.0.0.5']);
})
```

## Commands

| Command | |
|---|---|
| `php artisan hata:mail-pause` | pause the mail |
| `php artisan hata:mail-resume` | resume it; `--drop=VerifyEmail` deletes a kind instead of sending it |
| `php artisan hata:unblock 203.0.113.7` | let an address in again, also when it is yours |
