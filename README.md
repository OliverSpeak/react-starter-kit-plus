# React Starter Kit Plus

## Introduction

An opinionated, security hardened fork of Laravel's [React Starter Kit](https://github.com/laravel/react-starter-kit/). Branches are automatically built for easy forking.

## Getting started

| Branch              | Purpose                                                          |
| ------------------- | ---------------------------------------------------------------- |
| **main**            | Plus changes, without locale support                             |
| **main-i18n**       | Plus changes with locale support; merges in **main**             |
| **main-build**      | Built from **main**: Chisel (all features), Rector, Pint applied |
| **main-i18n-build** | Built from **main-i18n** the same way                            |

Pushing to **main** or **main-i18n** rebuilds its build branch through GitHub Actions. For your own project, fork **main-build** or **main-i18n-build**.

## Summary of features

- Locale support (**main-i18n** only, see below)
- Models are strict, in production too (reading a missing attribute throws, for example), and relationships are eager loaded automatically
- Vite prefetches the other pages' assets
- Rector, configured after [nunomaduro/laravel-starter-kit](https://github.com/nunomaduro/laravel-starter-kit/); applied on build branches
- `pint.json` with the defaults from [essentials](https://github.com/nunomaduro/essentials); applied on build branches
- `VITE_HOST` sets the hostname for Vite's hot reload
- `cursor-pointer` on interactive components and `bg-background` on component variants where upstream leaves them out
- Security hardening (see below)

## Security hardening

The app:

- In production, new passwords need at least 15 characters and can't appear in a known leak. There are no rules about capitals, numbers or symbols, so passphrases work
- Password changes and resets sign out other sessions, and a password change in settings regenerates the session ID
- Changing the email requires the current password, notifies the old address and verifies the new one (when email verification is installed)
- The `appearance` cookie is validated before it reaches the inline script
- The private `local` disk no longer serves files through signed `/storage` URLs
- Pages refuse cross-origin framing (`frame-ancestors 'self'`, `X-Frame-Options: SAMEORIGIN`)
- Pages send a Content-Security-Policy that only runs scripts from the site or carrying a per-request nonce, plus `Referrer-Policy: same-origin`, `Permissions-Policy`, `nosniff`, `Cross-Origin-Opener-Policy` and, over HTTPS, HSTS
- Login is limited per address as well as per account, so one address can't try a password across many accounts
- Every form that asks for the current password shares one limit of 6 tries a minute per user, so an unlocked session can't be used to guess it. Add `throttle:current-password` to any new one
- Registration and reset-link requests are limited per address. Mistakes on the registration form don't count towards the hourly limit on new accounts
- Sessions are encrypted by default
- Inertia history is encrypted and cleared on logout and account deletion, so Back can't reveal a signed-out account
- The account is emailed when a passkey, two-factor authentication or recovery codes change

The tooling:

- Every `.env.*` file except `.env.example` is gitignored
- Composer skips releases less than a day old, giving time for a compromised one to be pulled (Composer 2.11+)
- Tests fail on any HTTP request or process that isn't faked, and `Sleep` is faked
- Tests refuse to start unless the database is in-memory or has "test" as a separate word in its name, so a cached config or an exported `DB_*` variable can't point `RefreshDatabase` at real data
- A test fails when a route is reachable without signing in, unless it's listed, with the reason, in `RouteAccessTest::PUBLIC_ROUTES`
- A test fails when a state-changing web route accepts a request without a CSRF token, unless it's listed, with the reason, in `CsrfProtectionTest::$exemptRoutes`
- On build branches, a test for a disabled Fortify feature fails instead of being skipped

Some of these change deployment requirements outside the `local` environment:

- **Trusted hosts:** `trustHosts()` is enabled, so requests for any host other than the `APP_URL` host (or its subdomains) receive a 400. Make sure `APP_URL` matches the domain users visit.
- **HSTS:** HTTPS pages outside `local` send `Strict-Transport-Security` for two years, subdomains included (without `preload`). Once a browser has seen it, that host and its subdomains only load over HTTPS.
- **Content-Security-Policy:** an inline `<script>` in a Blade view needs `nonce="{{ Vite::cspNonce() }}"`, and assets from another origin need adding to `SetSecurityHeaders`, or the browser blocks them.
- **Popups and payments:** `Cross-Origin-Opener-Policy: same-origin` breaks sign-in flows that open a popup (such as some OAuth providers), and `Permissions-Policy` turns off browser features including `payment` (the Payment Request API behind Apple Pay and Google Pay buttons). Relax them in `SetSecurityHeaders` if you need either.
- **Secure session cookie:** `SESSION_SECURE_COOKIE` defaults to `true`. Serve the app over HTTPS, or set it to `false` explicitly.
- **HTTPS links:** with `APP_ENV=production`, every link and asset URL the app generates uses HTTPS.
- **History encryption:** needs a secure context (HTTPS or `localhost`). If you serve the app over plain HTTP from another host, set `INERTIA_ENCRYPT_HISTORY=false`.
- **Trusted proxies:** behind a load balancer or reverse proxy other than Laravel Cloud, Forge or Vapor, set `TRUSTED_PROXIES` (comma-separated IPs/CIDRs, or `*`) so client IPs and rate limits are correct. Without it, every user appears to come from the proxy's address, and the per-address limits then apply to the whole site: 20 logins a minute, 10 new accounts an hour and 5 reset links a minute.

## Locale (i18n) support

The upstream kit wasn't built for localisation, so this needed a large frontend refactor. It lives on its own branch, **main-i18n**, which merges in **main**.

- The backend uses Laravel's [PHP language files](https://laravel.com/docs/13.x/localization) and the frontend uses JSON files. Both live in `lang`, scaffolded with `lang:publish`.
- `HandleInertiaRequests` passes translations to the frontend, where `useTranslation()` (`resources/js/lib/use-translations.ts`) renders them as `t('lang.key')`: a lightweight stand-in for react-i18next. Every user-facing label uses it.
- Translations are sent once per language and then kept by the browser between visits. After a deploy that only changes translation text, tabs that are already open show the old text until they are reloaded.
- English (`en`) and Japanese (`ja`) are included as examples. The Japanese hasn't been checked for accuracy.
- `config/locale.php` sets the supported languages (as IETF language tags) and the default.
- Set `APP_LOCALES` to a comma-separated list (e.g. `APP_LOCALES=en`) to offer only some languages. The default is always included. With one language, the switcher hides and every request uses that language.
- The language switcher (`language-switcher.tsx`) is on the welcome page and in the user menu.
- The locale is chosen in this order: the signed-in user's saved choice, the `locale` cookie, the browser's `Accept-Language`, the app default. Changing it while signed in updates both the database and the cookie.

## License

This is open-sourced software licensed under the MIT license.
