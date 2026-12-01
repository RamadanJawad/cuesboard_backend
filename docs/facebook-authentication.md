# Facebook sign-in

## Configuration and release

Set the following on the backend; never commit credentials or change a production environment file in source control:

```dotenv
FACEBOOK_CLIENT_ID=
FACEBOOK_CLIENT_SECRET=
FACEBOOK_REDIRECT_URI=https://backend.cuesboard.com/auth/facebook/callback
```

`FRONTEND_URL` must be `https://cuesboard.com` in production. The production Compose deployment reads the ID and secret from `deploy/production/.env.production` and derives the redirect from `API_DOMAIN`. It also passes the settings to the queue worker. Recreate the services after changing environment settings. Configure working mail, a running queue worker, a shared session and cache, a secure SameSite=Lax session cookie, HTTPS, and the existing frontend CORS origin. Follow `deploy/production/README.md` for the reviewed image release, backups, and migration procedure. For a conventional deployment install dependencies with `composer install --no-dev --optimize-autoloader`, run `php artisan migrate --force`, and clear/rebuild caches with `php artisan optimize:clear` and the deployment's cache procedure. Never run `migrate:rollback` without reviewing its data effects.

The migration creates `facebook_registration_attempts`; the existing nullable `users.provider_name`, `provider_id`, and password columns and the unique provider identity index are reused. Handoff codes remain in `oauth_handoffs`; the exchange checks the associated user's provider before consuming a code. No provider access tokens are persisted. Only hashed handoff/registration codes are stored. Expired attempts are removed on a later Facebook callback; configure a scheduled database cleanup for `facebook_registration_attempts` where `expires_at` is in the past if a fixed retention deadline is required. A successful registration removes its attempt. Normal account recovery applies after email verification; Facebook-only accounts can set a password through the existing email password-reset flow.

## Browser and frontend contract

The frontend must handle all fragment types below. No Facebook JavaScript SDK is needed. Navigate the browser to `GET https://backend.cuesboard.com/auth/facebook/redirect` as a top-level navigation. Socialite requests `public_profile` and `email`, validates session state and exchanges the authorization code. A missing configuration returns HTTP 503. Facebook may omit email even when requested. The application does not treat a Facebook email as verified.

The backend redirects to `https://cuesboard.com/auth/facebook/callback` with exactly one fragment. Read it and immediately remove it from browser history using `history.replaceState` before loading third-party code. Keep its code only in memory, do not log or persist it, and never put it in a query string. Registration/link codes expire ten minutes after the callback; login handoffs expire in two minutes. If an in-memory code is lost or expires, restart Facebook login.

- `#code=<handoff>`: An existing verified Facebook account signed in. POST `{"code":"<handoff>"}` to `/api/auth/facebook/exchange`. A successful response contains `data.user`, `data.token`, and `data.token_type` (`Bearer`). It is single-use and cannot be exchanged at the Google endpoint. Expired, reused or unsuitable handoffs return 422.
- `#verify=<registration-code>`: Facebook supplied a valid email that is not already registered. The backend has queued a CueBoard verification email to that address. Show a verification-code screen immediately; do not require the address to be entered again. POST `{"code":"<registration-code>","verification_code":"1234"}` to `/api/auth/facebook/verify`. On success, this creates the user and returns `data.user`, `data.token`, and `data.token_type` (`Bearer`) directly; there is no subsequent handoff exchange. To resend to the same address, POST `{"code":"<registration-code>"}` to `/api/auth/facebook/complete`. To use a different address instead, provide `email` in that request. The four digits here are an example, not a real code.
- `#complete=<registration-code>`: Facebook did not supply a usable email. Ask for an email address, then POST `{"code":"<registration-code>","email":"person@example.com"}` to `/api/auth/facebook/complete`. On HTTP 200, `data.requires_verification` is `true`; show the verification screen and use the verify endpoint above. The email can be changed by calling complete again with a different email. If a registration attempt has no email, omitting `email` returns HTTP 422 and `errors.reason=email_required`.
- `#link=<registration-code>`: Facebook returned an email matching an existing account. No account has been linked and no email verification message has been sent. Ask the user to sign in to the matching CueBoard account using its existing login method, then explicitly confirm linking. With its normal authenticated Sanctum token, POST `{"code":"<registration-code>"}` to `/api/auth/facebook/link` with `Authorization: Bearer <token>`. Success returns HTTP 200 and `data.linked=true`; the existing token remains valid. This consumes the attempt. A different account, an expired or consumed code, an unverified or inactive account, a Facebook identity already linked elsewhere, or a user already holding a social identity returns an error and performs no link. Unauthenticated requests return 401. Accounts already using Google or another social identity cannot add Facebook under the current one-provider schema; sign in by the existing method. Never silently retry linking as a different account.
- `#error=<reason>`: Show a suitable message and restart where appropriate. Reasons include `invalid_state`, `consent_denied`, `provider_unavailable`, `invalid_identity`, `name_required`, and `account_unavailable`. A mail-queue failure during automatic verification returns `provider_unavailable`; retry the flow.

`/api/auth/facebook/complete` returns HTTP 200 with `data.requires_verification=true` after queueing the message. It returns HTTP 422 with `errors.reason` of `email_required`, `invalid_code`, or `email_conflict`. On `email_conflict`, retain the registration code in memory, ask the user to sign in to the matching account, then offer the explicit authenticated link step described above. This also works when the manually entered email already belongs to an account. No provider is attached based on email equality alone.

Verification rejects invalid or expired codes and conflicts with HTTP 422. Each attempt allows five sends and five wrong guesses per send, in addition to the existing auth rate limits; a resend replaces the previous verification code. A successful verification consumes the attempt and sets `email_verified_at` only after the code is confirmed. The standard `/api/auth/verify` endpoint is for ordinary registration and does not complete this flow. Queued delivery requires a working mail service and queue worker; if delivery fails after queueing, use resend or restart. Responses never expose the email verification code.

After login, use the existing `player_profile_complete`, `organizer_profile_complete`, `player`, and `organizer` fields for onboarding. No profile is fabricated. Authorization codes and OAuth state appear in the backend callback query string: configure reverse proxies and application monitoring not to record it. Do not log request bodies for completion, verification, linking, or exchange. Never log provider tokens, verification codes, session values, or fragments. Frontend and backend should use HTTPS. Redirect destinations are fixed in production.

The provider columns support one social identity per user. Facebook can be explicitly linked to an authenticated matching account only if its provider columns are empty. Multiple providers would require an identities table and a separate design. Blocked, suspended, deleted, non-user, or unverified linked accounts cannot sign in. No placeholder email is created.

## Meta Developer Console

Use the Facebook Login for a website use case and set the following; console names can vary with the app type:

| Meta setting | Exact value | Required or optional |
| --- | --- | --- |
| Valid OAuth Redirect URIs | `https://backend.cuesboard.com/auth/facebook/callback` | Required |
| Allowed Domains for the JavaScript SDK | Not required; leave blank for this server-side flow | Conditional |
| Deauthorize Callback URL | Leave blank; no safe deauthorization endpoint is implemented | Conditional |
| Redirect URI to Check | `https://backend.cuesboard.com/auth/facebook/callback` | Validation field |

- App Domains: `cuesboard.com` (the backend is its subdomain); if the console specifically requires both, also enter `backend.cuesboard.com`.
- Website platform Site URL: `https://cuesboard.com/`.
- Enable Client OAuth Login and Web OAuth Login when those controls are shown. JavaScript SDK Login is not necessary. Enforce HTTPS and strict redirect URI matching when available. The backend callback above is the OAuth redirect URI; the frontend callback is not.
- Request only `public_profile` and `email`. Facebook can deny or omit email. App Review, access level, business verification, and available settings vary by app and use case; check the current dashboard for permissions required to reach users without app roles. Development mode is restricted to app roles/test users. Complete Meta's live-mode and review requirements before public release.
- Supply your real public privacy policy URL and a working user data deletion instructions URL or Meta-compliant deletion callback, as required by your app's dashboard. This repository implements neither a Meta deletion callback nor a new public deletion instructions page; do not invent a URL. User data deletion is separate from OAuth deauthorization and may require additional product and legal work.
- Leave Deauthorize Callback URL blank. The application does not retain Facebook access tokens, and removing the sole social identity on deauthorization would strand some accounts. A safe handler needs an approved account-recovery and revocation policy. Do not enter an unimplemented callback.

The installed Socialite Facebook driver defaults to Graph API `v23.0` and requests only `id`, `name`, and `email` here. Confirm that version remains supported for the app in Meta's dashboard before launch; Meta's documentation could not be fetched during implementation. A real Meta test is still required after credentials and console settings are configured.
