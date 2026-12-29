# Working in this repository

This covers how this fork is put together. General Laravel, Inertia and React guidance isn't repeated here.

This file is only on the source branches. Chisel deletes it from the build branches, where `.gitignore` leaves `AGENTS.md` to each fork. It is tracked despite that ignore rule, so `git add -f AGENTS.md` the first time it changes on a new branch, and note that tools which respect `.gitignore` (such as `rg`) skip it.

## Branches

| Branch            | What it is                                    | Edit it?                                               |
| ----------------- | --------------------------------------------- | ------------------------------------------------------ |
| `main`            | Source: the Plus changes, without locale code | Yes, for anything not about locales                    |
| `main-i18n`       | Source: `main` plus locale support            | Yes, for locale work; it merges in `main`              |
| `main-build`      | Built from `main` by CI                       | Never: CI replaces it on every push to `main`          |
| `main-i18n-build` | Built from `main-i18n` by CI                  | Never: CI replaces it on every push to `main-i18n`     |

- A change that isn't about locales goes into `main`, then reaches `main-i18n` by merging `main` into it. Don't make it on `main-i18n` alone, or the two drift.
- Merging `main` into `main-i18n` often needs a follow-up there: the locale code has its own routes (which `RouteAccessTest` must list) and its own PHPStan errors. Run `composer build:check` on `main-i18n` after the merge.
- Each build is committed on top of the previous one, so forks can merge a build branch like any other. Don't force-push one: that loses the link, and the next merge conflicts over changes the fork already has.
- Source branches don't track `composer.lock` or `package-lock.json`. Don't commit them.

## Source code isn't the shipped code

`chisel.php` (Laravel Chisel) turns a source branch into a build branch. CI installs every feature, then runs Rector and Pint over the result. A fork can also drop features. So:

- Code that only exists for one Fortify feature sits between markers: `/* @chisel-2fa */ … /* @end-chisel-2fa */`, written `{/* @chisel-2fa */} … {/* @end-chisel-2fa */}` inside JSX. The features are `2fa`, `email-verification`, `passkeys`, `password-confirmation` and `registration`. Keep every marker paired, and put new feature-only code inside a section for that feature.
- A file that only exists for one feature is deleted by that feature's step in `chisel.php`, or through `chisel-paths.php` for frontend files. A new feature-only file, test included, needs a line there too.
- Source branches keep upstream's style. Rector and Pint rewrite the code only on the build branches, so on a source branch Pint and Rector report changes and PHPStan reports errors (mostly missing return types) that disappear once they've run. Don't fix those by hand, and don't run Rector or Pint over a source branch.
- On a source branch, a test for a disabled Fortify feature is skipped. On a build branch it fails, because Chisel should have deleted it.

## Checks

On a source branch (`main`, `main-i18n`, or a branch from them: `chisel.php` exists):

| Command                | What it runs                                                                                  |
| ---------------------- | --------------------------------------------------------------------------------------------- |
| `php artisan test`     | PHPUnit, on the source as it is. The quick check while working.                               |
| `npm run check:fix`    | Lint and format fixes for the frontend, which already follows the build style                 |
| `composer build:check` | What CI runs: Chisel with every feature, Rector, Pint, then `composer ci:check` on the result |

- `composer build:check` is the check that counts. It runs in a throwaway git worktree, because Chisel deletes and rewrites files, and includes uncommitted changes. Set `BUILD_CHECK_KEEP=1` to keep the worktree for a look after a failure. Run it before pushing.
- CI also checks builds with features left out (`reduced-features.yml`). To check one here, set the features to keep: `CHISEL_ALL_FEATURES_ANSWERS='{"auth_features":["registration","2fa"]}' composer build:check`.
- `composer test`, `composer ci:check` and `composer types:check` fail on a source branch for the reasons above. `composer fix` refuses to run there.

On a build branch, or in the worktree `composer build:check` keeps:

| Command             | What it runs                                                                       |
| ------------------- | ---------------------------------------------------------------------------------- |
| `composer fix`      | Rector, then Pint, applying their changes                                          |
| `composer test`     | Pint and Rector in check mode, PHPStan (level 10, `tests/` included), then PHPUnit |
| `composer ci:check` | `npm run check`, `npm run types:check`, then `composer test`                       |

Either way:

- PHPUnit runs tests in random order and fails on warnings, notices, deprecations and tests without assertions. A failure that only happens sometimes is likely to depend on order: rerun with the seed it prints.
- PHPStan is given 1G of memory in `composer types:check`. Running `vendor/bin/phpstan` directly on a PHP with a 128M limit crashes rather than reporting errors.

## Rules the tests enforce

- **Every route needs sign-in** (the `auth` middleware, or `guest` for sign-in pages) unless it's in `RouteAccessTest::PUBLIC_ROUTES`, with the reason it's public.
- **Every state-changing web route needs a CSRF token** unless it's in `CsrfProtectionTest::$exemptRoutes`, with the reason, alongside its `preventRequestForgery(except: ...)` entry.
- Adding to either list is a decision for a person, not a way to make a test pass. If a new route fails one of these tests and you weren't told it should be public or exempt, add the middleware or ask.
- Tests refuse to start unless the database is in memory or has "test" as a separate word in its name (`app_test`, not `latest`). If they refuse, run `php artisan config:clear` and check for exported `DB_*` variables. Don't loosen the guard.
- HTTP requests and processes must be faked in tests, and `Sleep` is always faked.
