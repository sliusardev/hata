# Signing in as another user

Target v0.56.0. Approved by the owner on 2026-12-31.

## Intent

A site's owner picks a user in the admin, presses "Sign in" and sees the site and the panels exactly as that person does,
to find out what they see and why something does not work for them. Then they return to their own account.

## Approaches

- Full access, with the account's security closed (chosen): an order placed while signed in as a buyer is that buyer's,
  with its letters and payment, so a problem can be reproduced.
- Look only, every form refused: safer, but a failing checkout could not be tried.

## Rules

- Button on a row of the users list and in the header's menu of the edit page.
- Permission `users.impersonate`, reserved: only a super admin has it until a super admin ticks it for a role.
- Never oneself, a super admin, a stronger user (rule 8), or while already signed in as somebody.
- No password or two-factor code of the other user is asked.
- A bar on every HTML page, admin and site: who you are signed in as, and "Return". "Sign out" returns too, since a real
  sign-out would cycle that user's "remember me".
- The security events say who signed in as whom, and when they returned.
- Refused meanwhile: the user's password, email, two-factor and passkeys, and deleting the account. The guard is on the
  user model, so a package's forms are covered; Fortify's routes and Hata's Security page refuses too.
  The Profile page opens (a user without a panel lands on it); what of it is protected refuses on save.

## Parts

`Hata\Security\Impersonation` (who may, start, leave, what is protected), `Http\Middleware\Impersonating` (in `web`:
sign-out, Fortify's routes, the bar), the route `impersonation.leave`, the action on `UserResource`. The session keeps
`[impersonator, user]` and counts only while that user is the one signed in. A request without it costs a session read.
