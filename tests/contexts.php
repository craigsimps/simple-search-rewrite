<?php
/** Context assertions against a real WordPress bootstrap (wp eval-file). */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $ssr_context_failures;
$ssr_context_failures = array();
function ssr_assert( $name, $actual, $expected ) {
	global $ssr_context_failures;
	if ( $actual !== $expected ) {
		$ssr_context_failures[] = $name . ': ' . var_export( $actual, true );
		WP_CLI::log( 'FAIL ' . $name );
	} else {
		WP_CLI::log( 'PASS ' . $name );
	}
}

global $wp_rewrite, $wp_query;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
$wp_rewrite->search_base = 'search';
$wp_query->is_search = true;
$wp_query->set( 's', 'legacy review' );
$_SERVER['REQUEST_URI'] = '/?s=legacy%20review';
ssr_assert( 'ordinary search eligible', SimpleSearchRewrite\is_search_permalink( 'search' ), true );
unset( $_SERVER['REQUEST_URI'] );
ssr_assert( 'missing URI excluded', SimpleSearchRewrite\is_search_permalink( 'search' ), false );
$_SERVER['REQUEST_URI'] = '/?s=legacy%20review';
$wp_query->is_feed = true;
ssr_assert( 'feed context excluded', SimpleSearchRewrite\is_search_permalink( 'search' ), false );
$wp_query->is_feed = false;
set_current_screen( 'dashboard' );
ssr_assert( 'admin context excluded', SimpleSearchRewrite\is_search_permalink( 'search' ), false );
set_current_screen( 'front' );
add_filter( 'wp_doing_ajax', '__return_true' );
ssr_assert( 'AJAX context excluded', SimpleSearchRewrite\is_search_permalink( 'search' ), false );
remove_filter( 'wp_doing_ajax', '__return_true' );
// A subdirectory home URL is preserved by core URL generation.
$subdirectory = static function ( $url, $path ) {
	return 'https://example.test/subsite/' . ltrim( $path, '/' );
};
add_filter( 'home_url', $subdirectory, 10, 2 );
ssr_assert( 'subdirectory home', get_search_link( 'legacy review' ), 'https://example.test/subsite/search/legacy+review/' );
remove_filter( 'home_url', $subdirectory );
$base_home = static function ( $url, $path ) {
	return 'https://example.test/search/' . ltrim( $path, '/' );
};
add_filter( 'home_url', $base_home, 10, 2 );
$_SERVER['REQUEST_URI'] = '/search/?s=legacy%20review';
ssr_assert( 'home path matching search base is eligible', SimpleSearchRewrite\is_search_permalink( 'search' ), true );
remove_filter( 'home_url', $base_home );
$_SERVER['REQUEST_URI'] = '/?s=legacy%20review';

// An external search_link filter cannot send the public redirect off-site.
$external_link = static function () { return 'https://untrusted.example.test/search/'; };
$captured = array();
$cli_redirect_priority = has_filter( 'wp_redirect', 'WP_CLI\\Utils\\wp_redirect_handler' );
if ( false !== $cli_redirect_priority ) {
	remove_filter( 'wp_redirect', 'WP_CLI\\Utils\\wp_redirect_handler', $cli_redirect_priority );
}
$capture_redirect = static function ( $location, $status ) use ( &$captured ) {
	$captured = array( $location, $status );
	return false;
};
add_filter( 'wp_redirect', $capture_redirect, 10, 2 );
add_filter( 'home_url', $base_home, 10, 2 );
$_SERVER['REQUEST_URI'] = '/search/?s=legacy%20review';
SimpleSearchRewrite\redirect();
ssr_assert( 'redirect under home path matching search base', $captured, array( 'https://example.test/search/search/legacy+review/', 302 ) );
remove_filter( 'home_url', $base_home );
$_SERVER['REQUEST_URI'] = '/?s=legacy%20review';
$captured = array();
add_filter( 'search_link', $external_link );
SimpleSearchRewrite\redirect();
ssr_assert( 'safe redirect fallback and 302', $captured, array( admin_url(), 302 ) );
remove_filter( 'search_link', $external_link );
$self_link = static function () { return home_url( '/?s=legacy%20review' ); };
add_filter( 'search_link', $self_link );
$captured = array();
SimpleSearchRewrite\redirect();
ssr_assert( 'self-targeting search link does not redirect', $captured, array() );
remove_filter( 'search_link', $self_link );
remove_filter( 'wp_redirect', $capture_redirect );

define( 'REST_REQUEST', true );
ssr_assert( 'REST context excluded', SimpleSearchRewrite\is_search_permalink( 'search' ), false );
ssr_assert( 'Yoast callback retained', SimpleSearchRewrite\rewrite( 'https://example.test/?s={search_term_string}' ), 'https://example.test/search/{search_term_string}' );
if ( $ssr_context_failures ) {
	WP_CLI::error( implode( '; ', $ssr_context_failures ) );
}
WP_CLI::log( 'CONTEXT CHECKS PASSED' );
