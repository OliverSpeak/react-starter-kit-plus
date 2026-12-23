#!/usr/bin/env bash
# Checks this source branch as the build branch it becomes, the way CI does (see tests.yml and
# installed-branches.yml): Chisel with every feature, then Rector, Pint and `composer ci:check`.
# Chisel deletes and rewrites files, so this runs in a throwaway worktree and leaves the checkout alone.
# Uncommitted changes and new files are included. Set BUILD_CHECK_KEEP=1 to keep the worktree to look at.
# Source branches only: Chisel removes this script and its `composer build:check` entry from the build branches.

set -euo pipefail

root="$(git rev-parse --show-toplevel)"
cd "$root"

if [ ! -f chisel.php ]; then
    echo "chisel.php is missing, so this is already a build branch: run composer ci:check instead." >&2
    exit 1
fi

for dir in vendor node_modules; do
    if [ ! -d "$dir" ]; then
        echo "$dir is missing: run composer setup first." >&2
        exit 1
    fi
done

# Keep in step with CHISEL_ALL_FEATURES_ANSWERS in the workflows.
all_features='{"auth_features":["email-verification","registration","2fa","passkeys","password-confirmation"]}'
answers="${CHISEL_ALL_FEATURES_ANSWERS:-$all_features}"

tmp="$(mktemp -d "${TMPDIR:-/tmp}/build-check.XXXXXX")"
worktree="$tmp/app"

cleanup() {
    if [ "${BUILD_CHECK_KEEP:-}" = "1" ]; then
        echo "Kept the worktree at $worktree. Remove it with: git worktree remove --force $worktree"
        return
    fi

    cd "$root"
    git worktree remove --force "$worktree" >/dev/null 2>&1 || true
    rm -rf "$tmp"
}
trap cleanup EXIT

git worktree add --detach --quiet "$worktree" HEAD

# Bring over uncommitted changes, then new files that aren't ignored.
if ! git diff --quiet HEAD; then
    git diff --binary HEAD | git -C "$worktree" apply --whitespace=nowarn
fi
git ls-files -z --others --exclude-standard | tar --null -T - -cf - | tar -xf - -C "$worktree"

# Copy, not link, the dependencies: Chisel removes packages from them. On APFS and Btrfs the copy is a cheap clone.
for dir in vendor node_modules; do
    cp -Rc "$dir" "$worktree/$dir" 2>/dev/null || cp -R --reflink=auto "$dir" "$worktree/$dir"
done

if [ -f .env ]; then
    cp .env "$worktree/.env"
else
    cp .env.example "$worktree/.env"
    php "$worktree/artisan" key:generate --ansi
fi

# Chisel calls `composer` itself. When Composer runs from a phar that isn't on PATH, put a shim there.
if ! command -v composer >/dev/null 2>&1; then
    if [ -z "${COMPOSER_BINARY:-}" ]; then
        echo "composer isn't on PATH: run this through composer build:check." >&2
        exit 1
    fi

    mkdir -p "$tmp/bin"
    printf '#!/bin/sh\nexec %q %q "$@"\n' "$(command -v php)" "$COMPOSER_BINARY" >"$tmp/bin/composer"
    chmod +x "$tmp/bin/composer"
    export PATH="$tmp/bin:$PATH"
fi

cd "$worktree"
export LARAVEL_INSTALLER_DEFER_HOOKS=true

# CI builds the assets in composer setup, before Chisel runs.
npm run build
php artisan install:features --no-interaction --answers="$answers"
vendor/bin/rector process --ansi
composer lint
composer ci:check

echo "The build branch from this checkout passes."
