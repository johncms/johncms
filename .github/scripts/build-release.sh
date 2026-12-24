#!/usr/bin/env bash
#
# Builds the archive of a release from a commit: dist/johncms_<version>.zip and its .sha256.
#
#     .github/scripts/build-release.sh <version> [git ref, HEAD by default]
#
# The version is the tag of the release: 10.0.0, 10.1.2, 10.0.0-beta.1. It has to agree with
# CMS_VERSION in config/constants.php, where a trailing ".0" of the numbers may be left out: 10.0 for
# 10.0.0, 10.0-beta.1 for 10.0.0-beta.1. A pre-release has to call itself one: a site compares this
# version to know that it has an update to finish.
#
# Only committed files get into the archive, so nothing of a developer's site leaks into it. The
# release workflow (.github/workflows/release.yml) runs this script. On a developer's machine
# (`make release-build VERSION=10.0.0`) PHP and Composer run in the php-fpm container, npm on the
# host.

set -euo pipefail

ROOT=$(cd "$(dirname "$0")/../.." && pwd)
VERSION=${1:-}
REF=${2:-HEAD}

fail() {
    echo "Error: $*" >&2
    exit 1
}

[[ $VERSION =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]] \
    || fail "\"$VERSION\" is not a version. Use the form of the tag: 10.0.0 or 10.0.0-beta.1."

cd "$ROOT"

BASE=${VERSION%%-*}
SUFFIX=${VERSION#"$BASE"}
CMS_VERSION=$(git show "$REF:config/constants.php" | sed -n "s/^const CMS_VERSION = '\(.*\)';\$/\1/p")
[[ $CMS_VERSION == "$VERSION" || $CMS_VERSION == "${BASE%.0}$SUFFIX" ]] \
    || fail "CMS_VERSION is \"$CMS_VERSION\" in $REF, the release is $VERSION. Change config/constants.php or the tag."

WORK=$(mktemp -d "${TMPDIR:-/tmp}/johncms-release.XXXXXX")
WORK=$(cd "$WORK" && pwd -P)
STAGE=$WORK/johncms
trap 'rm -rf "$WORK"' EXIT
mkdir "$STAGE"

# Runs a command inside the staged copy: directly in CI, in the php-fpm container elsewhere.
in_stage() {
    if [[ -n ${CI:-} ]]; then
        (cd "$STAGE" && sh -c "$1")
    else
        docker compose run --rm --no-deps -T -v "$STAGE:/release" -w /release php-fpm sh -c "$1"
    fi
}

echo "==> JohnCMS $VERSION from $(git rev-parse --short "$REF")"
git archive "$REF" | tar -x -C "$STAGE"

echo "==> assets and packages"
# The two do not depend on each other. The log of npm is printed only when it fails.
(cd "$STAGE" && npm ci --no-audit --no-fund && npm run build) > "$WORK/npm.log" 2>&1 &
NPM=$!
COMPOSER_STATUS=0
in_stage "COMPOSER_ROOT_VERSION=$BASE composer install --no-dev --prefer-dist --optimize-autoloader --no-progress --no-interaction" \
    || COMPOSER_STATUS=$?
wait "$NPM" || { cat "$WORK/npm.log" >&2; fail "the assets were not built."; }
[[ $COMPOSER_STATUS -eq 0 ]] || fail "the packages were not installed."

echo "==> production settings"
# set_constant <name> <value>: exactly one declaration has to change, or the release stops.
set_constant() {
    local file=$STAGE/config/constants.php
    [[ $(grep -cE "^const $1 = (true|false);\$" "$file") -eq 1 ]] || fail "$1 is not declared once in config/constants.php."
    sed -E "s/^const $1 = (true|false);\$/const $1 = $2;/" "$file" > "$WORK/constants.php"
    cat "$WORK/constants.php" > "$file"
}
set_constant DEBUG false
set_constant DEBUG_FOR_ALL false
set_constant MODULES_SAFE_MODE false
set_constant CACHE_CONTAINER true

echo "==> development files"
# The sources of the themes and the Vite configuration stay: an author of a theme builds with them.
(cd "$STAGE" && rm -rf \
    node_modules tests .agents .claude .docker .github \
    .editorconfig .env.example .gitattributes .gitignore .phpstorm.meta.php \
    AGENTS.md CLAUDE.md crowdin.yml docker-compose.yml eslint.config.js ide-twig.json makefile \
    phpcs.xml.dist phpstan-baseline.neon phpstan.neon.dist phpunit.xml.dist vitest.config.js)

echo "==> instructions for the agents of the site"
# AGENTS.md of the repository is about developing the CMS. A site gets one about building on top of
# it, and the documentation of its version that this file refers to. /docs is export-ignore, so the
# first archive lacks it: a subtree is read past that attribute.
(cd "$STAGE" && git -C "$ROOT" archive --prefix=docs/en/ "$REF:docs/en" | tar -x)
git show "$REF:.github/release/AGENTS.site.md" > "$STAGE/AGENTS.md"
git show "$REF:.github/release/CLAUDE.site.md" > "$STAGE/CLAUDE.md"
for page in $(grep -oE 'docs/en/[a-z0-9/-]+\.md|docs/en/SUMMARY\.md' "$STAGE/AGENTS.md" | sort -u); do
    [[ -f $STAGE/$page ]] || fail "AGENTS.site.md refers to $page, which does not exist."
done

echo "==> checks"
for file in .htaccess data/.htaccess modules/.htaccess system/.htaccess public/.htaccess \
    public/index.php public/install/index.php public/build/manifest.json vendor/autoload.php \
    data/cache/.gitkeep data/logs/.gitkeep composer.json composer.lock LICENSE; do
    [[ -f $STAGE/$file ]] || fail "$file is missing from the release."
done
EXTRA=$(cd "$STAGE" && find . \( -name '.env' -o -name '*.local.php' -o -name '.git' -o -name '.DS_Store' \) -not -path './vendor/*')
[[ -z $EXTRA ]] || fail "these files must not be released: $EXTRA"

# A class of a package from require-dev is found here, not by a visitor of the page that needs it.
in_stage 'php' < "$ROOT/.github/scripts/check-imports.php" || fail "the release lacks classes its code uses."

# The release has to start without the development packages: the console boots the container, the
# installer renders its first two pages. What that leaves in data/ is not shipped.
in_stage '
    set -e
    php system/bin/console list > /dev/null
    php -S 127.0.0.1:8099 -t public > /tmp/johncms-release-server.log 2>&1 &
    server=$!
    trap "kill $server" EXIT
    sleep 2
    for page in "/install/" "/install/?step=2"; do
        php -r "
            \$body = file_get_contents(\"http://127.0.0.1:8099\" . \$argv[1]);
            exit(\$body !== false && str_contains(\$body, \"</html>\") ? 0 : 1);
        " -- "$page" || { echo "$page did not open:" >&2; cat /tmp/johncms-release-server.log >&2; exit 1; }
    done
    find data/cache data/logs data/tmp -mindepth 1 -not -name .gitkeep -delete
'

echo "==> archive"
NAME=johncms_$CMS_VERSION.zip
mkdir -p "$ROOT/dist"
rm -f "$ROOT/dist/$NAME" "$ROOT/dist/$NAME.sha256"
# "." and not "*": the shell pattern would leave .htaccess out.
(cd "$STAGE" && zip -qr -X "$ROOT/dist/$NAME" .)
(cd "$ROOT/dist" && if command -v sha256sum > /dev/null; then sha256sum "$NAME"; else shasum -a 256 "$NAME"; fi > "$NAME.sha256")

echo "==> dist/$NAME ($(du -h "$ROOT/dist/$NAME" | cut -f1 | tr -d ' '))"
