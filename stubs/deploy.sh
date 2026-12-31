#!/usr/bin/env bash
#
# Puts the newest code of this branch live, on the server: ./deploy.sh
# Written once by `php artisan hata:install`; the file is the site's own now, change it as you like.
#
# The server needs git, PHP, Composer, Node with npm, and a filled .env.
# Another PHP than the default one: PHP=/usr/bin/php8.4 ./deploy.sh
# Composer then runs with it, so COMPOSER_BIN, when `composer` is not Composer's own file, must name that file.

set -Eeuo pipefail

# in a function, so bash has read all of the file before `git merge` can change it
main() {
    cd "$(dirname "$0")"

    local php="${PHP:-php}" composer
    composer=("$(command -v "${COMPOSER_BIN:-composer}")")
    # a chosen PHP runs Composer too; else Composer starts as it is (on some hostings it is a shell script)
    if [ -n "${PHP:-}" ]; then
        composer=("$php" "${composer[0]}")
    fi

    command -v npm > /dev/null || { echo 'npm was not found: it builds the site'"'"'s CSS.' >&2; exit 1; }

    # before anything changes: a server that cannot reach git stays as it is
    git fetch

    # a first deploy has nothing to close yet
    if [ -f vendor/autoload.php ]; then
        trap 'echo "The deploy failed. The site stays in maintenance mode: fix the cause and run ./deploy.sh again, or php artisan up." >&2' ERR

        [ -f storage/framework/down ] || "$php" artisan down --retry=60

        # cached config and routes of the old code must not boot the new one
        "$php" artisan config:clear
        "$php" artisan route:clear
        "$php" artisan event:clear
    fi

    git merge --ff-only '@{u}'

    "${composer[@]}" install --no-dev --no-interaction --prefer-dist --optimize-autoloader

    if [ -f package-lock.json ]; then
        npm ci --include=dev
    else
        npm install --include=dev
    fi
    npm run build

    "$php" artisan migrate --force
    "$php" artisan hata:permissions-sync

    # only a site that links its themes' files has this folder; a link is checked when it is made
    if [ -d public/themes ]; then
        "$php" artisan hata:themes-link
    fi

    "$php" artisan optimize
    "$php" artisan queue:restart
    "$php" artisan up

    echo 'Deployed.'
}

main "$@"
exit
