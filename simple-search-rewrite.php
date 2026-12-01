<?php
/**
 * Simple Search Rewrite
 *
 * @package   Simple_Search_Rewrite
 * @author    Craig Simpson <craig@craigsimpson.scot>
 * @license   GPL-3.0+
 * @link      https://github.com/craigsimps/simple-search-rewrite/
 * @copyright 2015 Craig Simpson
 *
 * @wordpress-plugin
 * Plugin Name:       Simple Search Rewrite
 * Plugin URI:        https://github.com/craigsimps/simple-search-rewrite/
 * Description:       Redirects search results from /?s=query to /search/query/, converts %20 to +.
 * Version:           1.0.2
 * Author:            Craig Simpson
 * Author URI:        https://craigsimpson.scot/
 * Text Domain:       simple-search-rewrite
 * License:           GPL-3.0+
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * GitHub Plugin URI: https://github.com/craigsimps/simple-search-rewrite/
 * GitHub Branch:     master
 * Requires at least: 6.3
 * Requires PHP:      8.1
 */

namespace SimpleSearchRewrite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'template_redirect', __NAMESPACE__ . '\\redirect' );
/**
 * Redirects search results from /?s=query to /search/query/, converts %20 to +.
 *
 * @link http://txfx.net/wordpress-plugins/nice-search/
 * @global \WP_Rewrite $wp_rewrite WordPress Rewrite Component.
 * @since 1.0.0
 */
function redirect() {
	global $wp_rewrite;

	if ( no_rewrite_set( $wp_rewrite ) ) {
		return;
	}

	$search_base = $wp_rewrite->search_base;
	if ( is_search_permalink( $search_base ) ) {
		$search_link = get_search_link();
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		// A search_link filter may return the query URL itself. Avoid a redirect loop.
		if ( wp_parse_url( $search_link, PHP_URL_PATH ) === wp_parse_url( $request_uri, PHP_URL_PATH ) && wp_parse_url( $search_link, PHP_URL_QUERY ) === wp_parse_url( $request_uri, PHP_URL_QUERY ) ) {
			return;
		}

		if ( wp_safe_redirect( $search_link, 302 ) ) {
			exit;
		}
	}
}


add_filter( 'wpseo_json_ld_search_url', __NAMESPACE__ . '\\rewrite' );
/**
 * Filter the WP SEO search URL.
 *
 * @param string $url Search URL passed by WPSEO.
 * @return mixed
 * @since 1.0.0
 */
function rewrite( $url ) {
	return str_replace( '/?s=', '/search/', $url );
}

/**
 * Check in case pretty permalinks are not enabled.
 *
 * @param \WP_Rewrite $wp_rewrite WordPress Rewrite Component.
 * @return bool
 * @since 1.0.0
 */
function no_rewrite_set( $wp_rewrite ) {
	return ! isset( $wp_rewrite ) || ! is_object( $wp_rewrite ) || ! $wp_rewrite->get_search_permastruct();
}

/**
 * Simple function to check if we're dealing with a search permalink.
 *
 * @param string $search_base Anything to be inserted before searches. Defaults to 'search'.
 * @return bool
 * @since 1.0.0
 */
function is_search_permalink( $search_base ) {
	global $wp_rewrite;

	if ( ! is_search() || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() ) {
		return false;
	}

	// Keep an empty search on its query URL; a bare search base is not a results page.
	$search_query = get_search_query( false );
	if ( 1 === preg_match( '/^\s*$/u', $search_query ) ) {
		return false;
	}

	// Core's pretty routes normalize edge and repeated slashes.
	if ( str_starts_with( $search_query, '/' ) || str_ends_with( $search_query, '/' ) || str_contains( $search_query, '//' ) ) {
		return false;
	}

	// Compare encoded path segments so percent-encoded text in the term stays literal.
	$encoded_search = str_replace( '%2F', '/', rawurlencode( $search_query ) );
	if ( preg_match( '~(?:^|/)\.{1,2}(?:/|$)~', $encoded_search ) ) {
		// Browsers normalize dot segments before WordPress can recover the term.
		return false;
	}

	$pagination_base = preg_quote( str_replace( '%2F', '/', rawurlencode( $wp_rewrite->pagination_base ) ), '~' );
	if ( preg_match( '~/(?:feed|rdf|rss|rss2|atom|embed|' . $pagination_base . '/?[0-9]+)(?:/|$)~', $encoded_search ) ) {
		// Core pagination accepts both /page/2 and /page2; keep reserved segments intact.
		return false;
	}

	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path        = wp_parse_url( $request_uri, PHP_URL_PATH );

	$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	if ( is_string( $path ) && is_string( $home_path ) && str_starts_with( $path, $home_path ) ) {
		$path = '/' . substr( $path, strlen( $home_path ) );
	}

	// Extra query arguments can carry filters, feeds or pagination. Leave them intact.
	return '' !== $request_uri && is_string( $path ) && false === strpos( $path, "/{$search_base}/" ) && false === strpos( $request_uri, '&' );
}
