---
title: Security
description: Limits on sign-up, a check for robots, confirmed emails, a pause for the site's mail and blocked addresses.
---

A site with open sign-up can be flooded: a robot makes thousands of accounts, and the site sends as many letters to strangers. Hata
stops the flood by itself, and **Administration → Site security** shows what happens and lets you end it.

A super admin sees the page. To others give the permissions "See the security events…" (look) and "Block addresses, pause the mail…" (change): no
role has them at the start.

## During an attack, step by step

1. A notice comes to the bell, and to the channels you chose. Open **Site security**.
2. **Pause the mail.** No letter leaves the site from this moment. They are kept, not lost.
3. If people do not need to sign up right now, turn **Public registration** off and save. Whoever has an account still signs in.
4. Find who does it, and **Block** the address, for a day at first:
   - too many sign-ups: **Sign-ups** lists the address of each one;
   - too many password resets: **Events → Busiest addresses of the last day**, the most active first. A flood often comes from many addresses with a few requests each. When they look alike, block the network they share
     (`203.0.113.0/24` for `203.0.113.7` and `203.0.113.90`). When they do not, blocking helps little: raise "Password resets… on the whole site an hour" on **State**, so that real people get their letters again.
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

The limit of password resets for the whole site holds for admins too: a different answer would tell a stranger whose email is an admin's. An admin who meets it signs in with the password or a passkey and raises the
limit on **State**. Whoever remembers neither asks a colleague who manages security to raise it, or waits until the hour ends.

## Check for robots

Limits stop one address, not thousands of them. **Cloudflare Turnstile** checks the visitor, mostly without a question. It is free.

1. In the [Cloudflare dashboard](https://dash.cloudflare.com/) open **Turnstile**, add a widget and enter the site's domain. The site itself need not be behind Cloudflare.
2. Copy the site key and the secret key into **Site security → State → Check for robots** and save.
3. Look at the card again: it shows the check as a visitor sees it and says **The keys work**. An error means a wrong site key, a domain missing in the widget's list, or keys of two different widgets. Correct it at once, since nobody can sign up or reset a password meanwhile.

Sign-up and "Forgot password" now ask for it; signing in does not. When Cloudflare does not answer the site's server, people are let through and the limits stay. To switch the check off, clear the site key; keys in `.env` (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`) are removed there.

[Contact forms](/hata/data/public-forms/) switch it on one by one. In a form of your own:

```blade
{{ app(\Hata\Contracts\BotCheck::class)->widget('booking') }}
```

```php
abort_unless(app(\Hata\Contracts\BotCheck::class)->passes($request), 422);
```

Ask `passes()` once a request, before anything is saved or sent. Without keys it is always true. To try it on your own computer use Cloudflare's
[test keys](https://developers.cloudflare.com/turnstile/troubleshooting/testing/). Turnstile is a service of Cloudflare: name it in your privacy page.

## Confirmed emails

**Site settings → Access → New users confirm their email.** Whoever signs up gets a letter with a link and enters after following it. Accounts that never do are deleted after 7 days; a pause of the mail starts the days anew.
People who had an account before are not asked. When the letter never comes, open the user's "⋮" in **Users** and choose **Confirm the email**.

They may also confirm it themselves: put a button on a page of the site for whoever is signed in.

```blade
@if (! auth()->user()->hasConfirmedEmail())
    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button>Send the letter</button>
    </form>
@endif
```

## Customers who sign in

A customer has no business in the admin. Say in a provider's `boot()` where they land after signing in:

```php
Hata::homeUsing(fn (HataUser $user, Request $request): string => '/my-orders');
```

The sign-in pages and their letters are in the language of the site the customer came from, when it has their lines: Hata has English,
Ukrainian and Russian. For another, copy `auth.php` to `lang/vendor/hata/<code>/auth.php` and translate it. The admin does not get that language.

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

## Sign in as a user

To see what a person sees, open "Users", the row's "⋮" and choose "Sign in". You are then that user, on the site and in
the panels, with a bar at the bottom of every page and its "Return" button.

- Only a super admin has this until the permission "Sign in as a user" is ticked for a role. It never signs in as a super
  admin or as somebody with more rights than yours.
- What you do there is real and in that person's name: an order, a message, its letters.
- Their password, email, two-factor, passkeys and the account itself cannot be changed meanwhile.
- The security events keep who signed in as whom, and when.

After an update to 0.56 run `php artisan hata:permissions-sync`.
