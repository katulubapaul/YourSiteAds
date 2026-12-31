#!/usr/bin/env bash
# Installs WordPress and the WordPress PHPUnit test library for running the plugin tests.
# Usage: bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version] [skip-database-creation]
# WARNING: the test database is wiped on every test run. Never point this at a real database.
set -euo pipefail

if [ $# -lt 3 ]; then
  echo "usage: $0 <db-name> <db-user> <db-pass> [db-host] [wp-version] [skip-database-creation]"
  exit 1
fi

DB_NAME=$1
DB_USER=$2
DB_PASS=$3
DB_HOST=${4-localhost}
WP_VERSION=${5-latest}
SKIP_DB_CREATE=${6-false}

TMPDIR=${TMPDIR-/tmp}
TMPDIR=$(echo "$TMPDIR" | sed -e "s/\/$//")
WP_TESTS_DIR=${WP_TESTS_DIR-$TMPDIR/wordpress-tests-lib}
WP_CORE_DIR=${WP_CORE_DIR-$TMPDIR/wordpress}

download() {
  if command -v curl >/dev/null 2>&1; then curl -sSL "$1" > "$2"; else wget -nv -O "$2" "$1"; fi
}

if [[ $WP_VERSION == 'latest' ]]; then
  WP_VERSION=$(download https://api.wordpress.org/core/version-check/1.7/ /dev/stdout | grep -o '"version":"[^"]*' | head -1 | sed 's/"version":"//')
fi
# The develop repository tags patch releases (e.g. 6.5.0) but core uses 6.5 for x.y.0.
if [[ $WP_VERSION =~ ^[0-9]+\.[0-9]+$ ]]; then TAG="$WP_VERSION.0"; else TAG="$WP_VERSION"; fi

install_wp() {
  [ -d "$WP_CORE_DIR" ] && return
  mkdir -p "$WP_CORE_DIR"
  download "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz" "$TMPDIR/wordpress.tar.gz"
  tar --strip-components=1 -zxmf "$TMPDIR/wordpress.tar.gz" -C "$WP_CORE_DIR"
}

install_test_suite() {
  if [ ! -d "$WP_TESTS_DIR/includes" ]; then
    mkdir -p "$WP_TESTS_DIR"
    rm -rf "$TMPDIR/wordpress-develop"
    git clone -q --depth 1 --branch "$TAG" --filter=blob:none --sparse https://github.com/WordPress/wordpress-develop.git "$TMPDIR/wordpress-develop"
    (cd "$TMPDIR/wordpress-develop" && git sparse-checkout set tests/phpunit/includes tests/phpunit/data)
    cp -r "$TMPDIR/wordpress-develop/tests/phpunit/includes" "$WP_TESTS_DIR/"
    cp -r "$TMPDIR/wordpress-develop/tests/phpunit/data" "$WP_TESTS_DIR/"
    cp "$TMPDIR/wordpress-develop/wp-tests-config-sample.php" "$WP_TESTS_DIR/wp-tests-config.php"
  fi
  local cfg="$WP_TESTS_DIR/wp-tests-config.php"
  sed -i.bak "s:dirname( __FILE__ ) . '/src/':'$WP_CORE_DIR/':" "$cfg"
  sed -i.bak "s:__DIR__ . '/src/':'$WP_CORE_DIR/':" "$cfg"
  sed -i.bak "s/youremptytestdbnamehere/$DB_NAME/" "$cfg"
  sed -i.bak "s/yourusernamehere/$DB_USER/" "$cfg"
  sed -i.bak "s/yourpasswordhere/$DB_PASS/" "$cfg"
  sed -i.bak "s|localhost|${DB_HOST}|" "$cfg"
}

install_db() {
  [ "$SKIP_DB_CREATE" = "true" ] && { mysqladmin create "$DB_NAME" --user="$DB_USER" --password="$DB_PASS" --host="$DB_HOST" --protocol=tcp 2>/dev/null || true; return; }
  mysqladmin create "$DB_NAME" --user="$DB_USER" --password="$DB_PASS" --host="$DB_HOST" --protocol=tcp || true
}

install_wp
install_test_suite
install_db
echo "Done. Run: WP_TESTS_DIR=$WP_TESTS_DIR vendor/bin/phpunit"
