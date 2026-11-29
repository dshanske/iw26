#!/usr/bin/env bash
#
# Installs ClassicPress and the ClassicPress PHPUnit test library for running
# the theme's tests locally. Mirrors bin/install-wp-tests.sh, which does the same
# for WordPress (used in CI).
#
# usage: bin/install-cp-tests.sh <db-name> <db-user> <db-pass> [db-host] [cp-version] [skip-database-creation]
#
# The database is emptied by every test run. Never point this at a site's database.

set -e

if [ $# -lt 3 ]; then
	echo "usage: $0 <db-name> <db-user> <db-pass> [db-host] [cp-version] [skip-database-creation]"
	exit 1
fi

DB_NAME=$1
DB_USER=$2
DB_PASS=$3
DB_HOST=${4-localhost}
CP_VERSION=${5-latest}
SKIP_DB_CREATE=${6-false}

TMPDIR=${TMPDIR-/tmp}
TMPDIR=$(echo "$TMPDIR" | sed -e "s/\/$//")
WP_TESTS_DIR=${WP_TESTS_DIR-$TMPDIR/classicpress-tests-lib}
WP_CORE_DIR=${WP_CORE_DIR-$TMPDIR/classicpress}
WP_CORE_DIR=$(echo "$WP_CORE_DIR" | sed "s:/\+$::")

if [ "$CP_VERSION" == "latest" ]; then
	CP_VERSION=$(curl -s https://api.github.com/repos/ClassicPress/ClassicPress-release/releases/latest | grep '"tag_name"' | sed -E 's/.*"([^"]+)".*/\1/')
	if [ -z "$CP_VERSION" ]; then
		echo "Could not determine the latest ClassicPress version."
		exit 1
	fi
fi

echo "Using ClassicPress $CP_VERSION"

install_cp() {
	if [ -d "$WP_CORE_DIR/wp-includes" ]; then
		return
	fi
	mkdir -p "$WP_CORE_DIR"
	curl -sL "https://github.com/ClassicPress/ClassicPress-release/archive/refs/tags/${CP_VERSION}.tar.gz" -o "$TMPDIR/classicpress.tar.gz"
	tar --strip-components=1 -zxmf "$TMPDIR/classicpress.tar.gz" -C "$WP_CORE_DIR"
}

install_test_suite() {
	if [ ! -d "$WP_TESTS_DIR/includes" ]; then
		# The development repository tags each release as <version>+dev.
		local CHECKOUT="$TMPDIR/classicpress-develop-$CP_VERSION"
		rm -rf "$CHECKOUT"
		git clone --quiet --depth 1 --branch "${CP_VERSION}+dev" --filter=blob:none --sparse https://github.com/ClassicPress/ClassicPress.git "$CHECKOUT"
		git -C "$CHECKOUT" sparse-checkout set tests/phpunit/includes tests/phpunit/data
		mkdir -p "$WP_TESTS_DIR"
		cp -r "$CHECKOUT/tests/phpunit/includes" "$CHECKOUT/tests/phpunit/data" "$WP_TESTS_DIR/"
		cp "$CHECKOUT/wp-tests-config-sample.php" "$WP_TESTS_DIR/wp-tests-config.php"
		rm -rf "$CHECKOUT"

		sed -i "s:dirname( __FILE__ ) . '/src/':'$WP_CORE_DIR/':" "$WP_TESTS_DIR/wp-tests-config.php"
		sed -i "s:__DIR__ . '/src/':'$WP_CORE_DIR/':" "$WP_TESTS_DIR/wp-tests-config.php"
		sed -i "s/youremptytestdbnamehere/$DB_NAME/" "$WP_TESTS_DIR/wp-tests-config.php"
		sed -i "s/yourusernamehere/$DB_USER/" "$WP_TESTS_DIR/wp-tests-config.php"
		sed -i "s/yourpasswordhere/$DB_PASS/" "$WP_TESTS_DIR/wp-tests-config.php"
		sed -i "s|localhost|${DB_HOST}|" "$WP_TESTS_DIR/wp-tests-config.php"
	fi
}

install_db() {
	if [ "$SKIP_DB_CREATE" = "true" ]; then
		return 0
	fi
	local PARTS=(${DB_HOST//\:/ })
	local DB_HOSTNAME=${PARTS[0]}
	local DB_SOCK_OR_PORT=${PARTS[1]}
	local EXTRA=""
	if [ -n "$DB_HOSTNAME" ]; then
		if echo "$DB_SOCK_OR_PORT" | grep -qe '^[0-9]\{1,\}$'; then
			EXTRA=" --host=$DB_HOSTNAME --port=$DB_SOCK_OR_PORT --protocol=tcp"
		elif [ -n "$DB_SOCK_OR_PORT" ]; then
			EXTRA=" --socket=$DB_SOCK_OR_PORT"
		else
			EXTRA=" --host=$DB_HOSTNAME --protocol=tcp"
		fi
	fi
	mysqladmin create "$DB_NAME" --user="$DB_USER" --password="$DB_PASS"$EXTRA || echo "Database $DB_NAME may already exist; continuing."
}

install_cp
install_test_suite
install_db

echo "Done. Run: WP_TESTS_DIR=$WP_TESTS_DIR composer test"
