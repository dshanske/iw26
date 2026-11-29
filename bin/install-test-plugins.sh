#!/usr/bin/env bash
#
# Downloads the latest stable releases of the plugins the theme supports, for the
# plugin integration test run (composer test:plugins).
#
# usage: bin/install-test-plugins.sh [target-dir]
# Default target: $TMPDIR/iw26-test-plugins. Set IW26_TEST_PLUGINS_DIR to the same
# directory when running the tests.

set -e

TMPDIR=${TMPDIR-/tmp}
TARGET=${1-${IW26_TEST_PLUGINS_DIR-$TMPDIR/iw26-test-plugins}}
PLUGINS="indieweb webmention simple-location syndication-links indieweb-post-kinds tempus-fugit"

mkdir -p "$TARGET"
for slug in $PLUGINS; do
	rm -rf "${TARGET:?}/$slug"
	curl -sfL "https://downloads.wordpress.org/plugin/${slug}.latest-stable.zip" -o "$TARGET/$slug.zip"
	unzip -q "$TARGET/$slug.zip" -d "$TARGET"
	rm "$TARGET/$slug.zip"
	version=$(grep -m1 -iE '^\s*\*?\s*Version:' "$TARGET/$slug"/*.php | sed -E 's/.*Version:[[:space:]]*//')
	echo "$slug $version"
done
echo "Done. Run: IW26_TEST_PLUGINS_DIR=$TARGET composer test:plugins"
