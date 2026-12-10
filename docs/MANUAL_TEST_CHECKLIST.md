# Phase 1 manual acceptance

Use the [README setup](../README.md). Provision the owner's administrator using the hidden-password command. Do not enter production credentials into a disposable test browser or copy them into reports.

## Authentication

- [ ] Open `http://127.0.0.1:45173/dashboard` while signed out; it redirects to sign-in.
- [ ] Submit an empty form, then an invalid email. Field errors appear; keyboard focus goes to the first invalid field.
- [ ] Submit a wrong password. It is rejected without confirming whether the account exists.
- [ ] Sign in with the provisioned account. Dashboard opens and the profile shows the name, email, role and `PPAD…` ID.
- [ ] Refresh the dashboard and a sidebar module route. Session and current route are restored.
- [ ] In browser developer tools, check that the session cookie is HttpOnly and SameSite=Lax. Check that neither localStorage nor sessionStorage contains auth tokens. On production HTTPS, check the Secure attribute.
- [ ] In the profile, choose Sign out, cancel, then sign out again and confirm. The sign-in screen returns. Refresh or use Back: the old session cannot reopen a protected page.

## Admin interface

- [ ] On desktop, collapse and re-expand the sidebar; icon links retain accessible names. Use Tab and Shift+Tab and verify visible focus, skip link and profile keyboard controls.
- [ ] At a narrow mobile viewport, open the drawer, close with Escape or the close button, and select a link. The drawer closes, focus stays within an open modal, and nothing overflows horizontally.
- [ ] Confirm all 13 future entries are marked “Soon”; each destination says “Not implemented” and offers no create/edit actions.
- [ ] Check all eight dashboard values are zero and revenue/recent registrations have explicit empty states. Quick Actions must not expose registration controls.
- [ ] Temporarily stop Laravel locally and reload to see the session error; restart Laravel and retry. A network failure must not be reported as an incorrect password or a completed sign-out.
- [ ] Confirm the owner-provided logo displays in login and sidebar branding, and review the layout at normal and 200% zoom.

## API and data

- [ ] Verify the protected JSON routes return 401 without a session. Confirm invalid fields return 422 and repeated login attempts return 429 with `Retry-After` in a disposable environment.
- [ ] With a local first-party origin and a test session, send a state-changing request without its CSRF header through an HTTP client with no browser fetch-metadata shortcut. Confirm 419; the same request with the correct token can proceed.
- [ ] Check main migration status and run `php artisan test` against only the isolated test schema. Do not seed or reset the main database for testing.

Record browser, viewport, expected and actual result for any issue. Owner acceptance and explicit approval are required before Phase 2.
