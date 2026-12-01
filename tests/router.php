<?php
/** Route PHP's development server like a front-controller web server. */
if ( 'cli-server' !== PHP_SAPI ) {
	exit;
}

$root = rtrim( $_SERVER['DOCUMENT_ROOT'], '/' );
$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$file = $root . rawurldecode( $path );
if ( is_file( $file ) ) {
	return false;
}
$script = is_dir( $file ) && is_file( $file . '/index.php' ) ? $file . '/index.php' : $root . '/index.php';
// Keep the encoded REQUEST_URI; decoded PATH_INFO would corrupt literal pluses.
unset( $_SERVER['PATH_INFO'], $_SERVER['ORIG_PATH_INFO'] );
$_SERVER['SCRIPT_FILENAME'] = $script;
$_SERVER['SCRIPT_NAME'] = substr( $script, strlen( $root ) );
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
require $script;
