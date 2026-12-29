# React Starter Kit Plus

## Introduction

An opinionated, security hardened fork of Laravel's [React Starter Kit](https://github.com/laravel/react-starter-kit/) with locale (i18n) support. Branches are automatically built for easy forking.

## Getting started

Use one of the two build branches for your own projects.

| Branch              | Purpose                                              |
| ------------------- | ---------------------------------------------------- |
| **main-build**      | Built from **main**: Chisel, Rector and Pint applied |
| **main-i18n-build** | Built from **main-i18n** in the same way             |

## Summary of features

- Security hardening (see below)
- Locale (i18n) support (**main-i18n-build** only, see below)
- Stricter Laravel defaults
- Stricter tests
- Rector preconfigured
- `pint.json` preconfigured
- PHPStan set to level 10
- Various minor niceties

## Security hardening

The app:

- Production passwords need 15+ characters and can't be in a known leak, with no character rules
- Password changes and resets sign out other sessions, and cancel unused reset links and logins still waiting for a two-factor code
- Removing a passkey, or changing two-factor authentication or its recovery codes, signs out other sessions (with the default `database` session driver)
- Passkeys and two-factor authentication can't be added until the email is verified, and a password reset removes the passkeys of an unverified account (when email verification is installed)
- A password change regenerates the session ID
- Changing the email now requires the current password, notifies the old address and verifies the new one (when email verification is installed)
- Pages receive only the listed fields of the signed-in user. To use another in the frontend, such as `avatar`, add it in `HandleInertiaRequests`
- The `appearance` cookie is now validated
- The private `local` disk no longer serves files through signed `/storage` URLs
- Pages refuse cross-origin framing (`frame-ancestors 'self'`, `X-Frame-Options: SAMEORIGIN`)
- Pages send a Content-Security-Policy that only runs scripts from the site or carrying a per-request nonce
- Pages send `Referrer-Policy: same-origin`, `Permissions-Policy`, `nosniff`, `Cross-Origin-Opener-Policy` and, over HTTPS, HSTS
- Login is limited to 5 tries a minute for each account from one address, and 20 a minute for each address in total. Nothing limits an account across all addresses, because that would let anyone lock its owner out
- Every form that asks for the current password shares one limit of 6 tries a minute per user. Add `throttle:current-password` to any new one
- Registration, reset-link requests and password resets are limited per address. Mistakes on the registration form don't count towards the hourly limit on new accounts
- Rate limits also hold for requests sent at the same moment, except the hourly limit on new accounts, which can only count an account once it exists
- Sessions are encrypted by default
- Inertia history is encrypted, and cleared on logout, on account deletion and by the login page
- The account is emailed when a passkey, two-factor authentication or recovery codes change
- In production, links in emails always use `APP_URL`. Text from users can't add links to an email, though Markdown such as bold still works

The tooling:

- Every `.env.*` file except `.env.example` is gitignored
- Composer and npm skip releases less than a day old. npm needs version 11.10 or later for this (Node 24 has it); older versions ignore the setting
- Tests fail on any HTTP request or process that isn't faked
- `Sleep` is faked
- Tests refuse to start unless the database is in-memory or has "test" as a separate word in its name, so a cached config or an exported `DB_*` variable can't point `RefreshDatabase` at real data
- A test fails when a route is reachable without signing in, unless it's listed, with the reason, in `RouteAccessTest::PUBLIC_ROUTES`
- A test fails when a state-changing web route accepts a request without a CSRF token, unless it's listed, with the reason, in `CsrfProtectionTest::$exemptRoutes`
- On build branches, a test for a disabled Fortify feature fails instead of being skipped

Check these before deploying:

- **Proxies:** behind a proxy or load balancer other than Laravel Cloud, Forge or Vapor, set `TRUSTED_PROXIES`. Otherwise all visitors share one rate limit (10 new accounts an hour, for example)
- **Domain:** `APP_URL` must match the domain users visit, or requests get a 400. Subdomains count as different domains, so redirect `www.` in your web server. To serve several domains instead, list them all in `trustHosts` in `bootstrap/app.php` and remove `URL::useOrigin` from `AppServiceProvider`, which sends every link and redirect to `APP_URL`
- **HSTS:** browsers will require HTTPS on the domain and all its subdomains for two years
- **External scripts, popups and payments:** third-party assets, popup sign-ins, and Apple Pay or Google Pay buttons are blocked until you relax `SetSecurityHeaders`

## Locale (i18n) support

Locale functionality lives on its own branch, **main-i18n**, which is essentially **main** with locale changes applied on top.

- The backend uses Laravel's [PHP language files](https://laravel.com/docs/13.x/localization) and the frontend uses JSON files. Both live in `lang`, scaffolded with `lang:publish`.
- `HandleInertiaRequests` passes translations to the frontend, where `useTranslation()` (`resources/js/lib/use-translations.ts`) renders them as `t('lang.key')`: a lightweight stand-in for react-i18next. Every user-facing label uses it.
- English (`en`) aims to match the strings used upstream.
- Japanese (`ja`) is included as an example. It might not be accurate.
- `config/locale.php` sets the supported languages (as IETF language tags) and the default.
- The language switcher (`language-switcher.tsx`) is on the welcome page and in the user menu.
- The locale is chosen in this order: the signed-in user's saved choice, the `locale` cookie, the browser's `Accept-Language`, the app default. Changing it while signed in updates both the database and the cookie.

## License

This is open-sourced software licensed under the MIT license.
