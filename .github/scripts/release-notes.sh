#!/usr/bin/env bash
#
# Prints the section of a version from CHANGELOG.md, without its heading:
#
#     .github/scripts/release-notes.sh <version>
#
# The heading is "## 10.0 - 2026-12-31", where a trailing ".0" of the version may be left out. A
# final version still marked "Unreleased" is an error, a pre-release (10.0.0-beta.1) is not.

set -euo pipefail

VERSION=${1:?Usage: release-notes.sh <version>}
CHANGELOG=$(dirname "$0")/../../CHANGELOG.md
BASE=${VERSION%%-*}

heading() {
    awk -v version="$1" '$1 == "##" && $2 == version { print; exit }' "$CHANGELOG"
}

FOUND=$BASE
HEADING=$(heading "$FOUND")
if [[ -z $HEADING && $BASE == *.0 ]]; then
    FOUND=${BASE%.0}
    HEADING=$(heading "$FOUND")
fi

if [[ -z $HEADING ]]; then
    echo "Error: CHANGELOG.md has no section for $VERSION." >&2
    exit 1
fi

if [[ $HEADING == *Unreleased* && $VERSION == "$BASE" ]]; then
    echo "Error: \"$HEADING\" in CHANGELOG.md: put the date of the release there." >&2
    exit 1
fi

awk -v version="$FOUND" '
    $1 == "##" { inside = ($2 == version); next }
    inside && (started || NF) { started = 1; print }
' "$CHANGELOG"
