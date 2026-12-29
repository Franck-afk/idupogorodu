#!/usr/bin/env bash
#
# Локальный предпросмотр сайта без Docker: PHP 8.2 + встроенный сервер +
# ядро WordPress на SQLite. Тема и плагины подключаются из репозитория
# символическими ссылками, поэтому правки в репозитории видны сразу.
#
# Использование:
#   bash bin/dev-preview/setup.sh
#   IDPG_WP_RUNTIME=/tmp/wp-idpg PORT=8090 bash bin/dev-preview/setup.sh
#
# Затем сервер:
#   PHP_CLI_SERVER_WORKERS=4 php -S 0.0.0.0:8080 \
#     -t /vercel/share/wp-runtime /vercel/share/wp-runtime/router.php
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
RUNTIME_DIR="${IDPG_WP_RUNTIME:-/vercel/share/wp-runtime}"
WP_VERSION="${IDPG_WP_VERSION:-7.1.1}"
PORT="${PORT:-8080}"
WP_URL="http://localhost:${PORT}"

echo "==> Проверяю PHP"
if ! command -v php >/dev/null 2>&1; then
	if command -v dnf >/dev/null 2>&1; then
		sudo dnf install -y --setopt=install_weak_deps=False \
			php8.2-cli php8.2-mbstring php8.2-xml php8.2-gd php8.2-zip \
			php8.2-intl php8.2-opcache php8.2-pdo php8.2-mysqlnd php8.2-common
	else
		echo "PHP не найден. Нужен php-cli 8.2+ с расширениями pdo_sqlite, sqlite3, mbstring, xml, gd, zip, intl." >&2
		exit 1
	fi
fi
php -v | head -n 1

echo "==> Готовлю ядро WordPress в ${RUNTIME_DIR}"
mkdir -p "${RUNTIME_DIR}"
if [ ! -f "${RUNTIME_DIR}/wp-load.php" ]; then
	tmp_dir="$(mktemp -d)"
	curl -fsSL -o "${tmp_dir}/wp.zip" "https://downloads.wordpress.org/release/wordpress-${WP_VERSION}-no-content.zip"
	curl -fsSL -o "${tmp_dir}/sqlite.zip" "https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip"
	unzip -q "${tmp_dir}/wp.zip" -d "${tmp_dir}/core"
	cp -a "${tmp_dir}/core/wordpress/." "${RUNTIME_DIR}/"
	mkdir -p "${RUNTIME_DIR}/wp-content/plugins" "${RUNTIME_DIR}/wp-content/themes" "${RUNTIME_DIR}/wp-content/uploads"
	unzip -q "${tmp_dir}/sqlite.zip" -d "${RUNTIME_DIR}/wp-content/plugins"
	rm -rf "${tmp_dir}"
fi
if [ ! -f "${RUNTIME_DIR}/wp-cli.phar" ]; then
	curl -fsSL -o "${RUNTIME_DIR}/wp-cli.phar" https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
fi

echo "==> Подключаю тему и плагины репозитория"
ln -sfn "${PROJECT_DIR}/themes/idpg_core" "${RUNTIME_DIR}/wp-content/themes/idpg_core"
ln -sfn "${PROJECT_DIR}/plugins/idpg-core" "${RUNTIME_DIR}/wp-content/plugins/idpg-core"
ln -sfn "${PROJECT_DIR}/plugins/idpg-auth" "${RUNTIME_DIR}/wp-content/plugins/idpg-auth"

if [ ! -f "${RUNTIME_DIR}/wp-content/db.php" ]; then
	sed \
		-e "s|{SQLITE_IMPLEMENTATION_FOLDER_PATH}|${RUNTIME_DIR}/wp-content/plugins/sqlite-database-integration|g" \
		-e "s|{SQLITE_PLUGIN}|sqlite-database-integration/load.php|g" \
		"${RUNTIME_DIR}/wp-content/plugins/sqlite-database-integration/db.copy" \
		> "${RUNTIME_DIR}/wp-content/db.php"
fi

if [ ! -f "${RUNTIME_DIR}/wp-config.php" ]; then
	RUNTIME_DIR="${RUNTIME_DIR}" php <<'PHP' > "${RUNTIME_DIR}/wp-config.php"
<?php
$runtime_dir = getenv( 'RUNTIME_DIR' );
$salts       = array(
	'AUTH_KEY',
	'SECURE_AUTH_KEY',
	'LOGGED_IN_KEY',
	'NONCE_KEY',
	'AUTH_SALT',
	'SECURE_AUTH_SALT',
	'LOGGED_IN_SALT',
	'NONCE_SALT',
);

echo "<?php\n";
echo "define( 'DB_NAME', 'wordpress' );\n";
echo "define( 'DB_USER', 'wordpress' );\n";
echo "define( 'DB_PASSWORD', '' );\n";
echo "define( 'DB_HOST', 'localhost' );\n";
echo "define( 'DB_CHARSET', 'utf8mb4' );\n";
echo "define( 'DB_COLLATE', '' );\n\n";

foreach ( $salts as $salt ) {
	$value = str_replace( array( '+', '/', '=' ), array( '.', '-', '' ), base64_encode( random_bytes( 48 ) ) );
	echo "define( '" . $salt . "', '" . $value . "' );\n";
}

echo "\n\$table_prefix = 'wp_';\n\n";
echo <<<'CONFIG'
// Адрес сайта берётся из запроса: превью открывается и с localhost, и через прокси.
$idpg_forwarded_proto = isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? $_SERVER['HTTP_X_FORWARDED_PROTO'] : '';
$idpg_https           = ( 'https' === $idpg_forwarded_proto ) || ( isset( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] );
$idpg_host            = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost:8080';
define( 'WP_HOME', ( $idpg_https ? 'https' : 'http' ) . '://' . $idpg_host );
define( 'WP_SITEURL', WP_HOME );

CONFIG;
echo "define( 'WP_CONTENT_DIR', '" . $runtime_dir . "/wp-content' );\n";
echo "define( 'WP_CONTENT_URL', WP_HOME . '/wp-content' );\n\n";
echo <<<'CONFIG'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', WP_CONTENT_DIR . '/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'DISABLE_WP_CRON', true );
define( 'FS_METHOD', 'direct' );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
CONFIG;
PHP
fi

if [ ! -f "${RUNTIME_DIR}/router.php" ]; then
	cat > "${RUNTIME_DIR}/router.php" <<'PHP'
<?php
/**
 * Router для встроенного сервера PHP: отдаёт существующие файлы,
 * остальные запросы (ЧПУ) отправляет в WordPress.
 */
$idpg_path = rawurldecode( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$idpg_file = __DIR__ . $idpg_path;

if ( '/' !== $idpg_path && is_file( $idpg_file ) ) {
	return false;
}

if ( is_dir( $idpg_file ) && is_file( rtrim( $idpg_file, '/' ) . '/index.php' ) ) {
	chdir( $idpg_file );
	require rtrim( $idpg_file, '/' ) . '/index.php';
	return true;
}

define( 'WP_USE_THEMES', true );
require __DIR__ . '/wp-blog-header.php';
PHP
fi

wp_cli() {
	( cd "${RUNTIME_DIR}" && php wp-cli.phar --allow-root "$@" )
}

echo "==> Устанавливаю WordPress"
if ! wp_cli core is-installed >/dev/null 2>&1; then
	wp_cli core install \
		--url="${WP_URL}" \
		--title="Иду по городу (dev)" \
		--admin_user=admin \
		--admin_password=admin \
		--admin_email=admin@example.com \
		--skip-email
fi

echo "==> Активирую тему и плагины"
wp_cli theme activate idpg_core || true
wp_cli plugin activate idpg-core || true
wp_cli plugin activate idpg-auth || true
wp_cli plugin activate sqlite-database-integration || true
wp_cli option update blogdescription "Портал-афиша (локальная разработка)" >/dev/null 2>&1 || true
wp_cli rewrite structure '/%postname%/' --hard >/dev/null 2>&1 || true

event_count="$(wp_cli post list --post_type=event --format=count 2>/dev/null || echo 0)"
if [ "${event_count}" = "0" ]; then
	echo "==> Заливаю демо-контент для предпросмотра"
	wp_cli eval-file "${PROJECT_DIR}/bin/dev-preview/seed-demo.php"
fi

# Правила ЧПУ городов строятся из реальных терминов city — после сида их нужно пересобрать.
wp_cli transient delete idpg_city_slugs >/dev/null 2>&1 || true
wp_cli rewrite flush --hard >/dev/null 2>&1 || true

echo "==> Готово. Админка: ${WP_URL}/wp-admin (admin / admin)"
echo "Запуск сервера:"
echo "PHP_CLI_SERVER_WORKERS=4 php -S 0.0.0.0:${PORT} -t ${RUNTIME_DIR} ${RUNTIME_DIR}/router.php"
