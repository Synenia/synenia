<?php

namespace Synenia\Modules\Diagnostics\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Host;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Content\Page_Reader;
use Synenia\Modules\Diagnostics\Cache_Why as Why;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cache_Why extends Ability {

	public $name        = 'cache-why';
	public $label       = 'Why is this page not cached';
	public $description = 'Says whether a page of this site is served from a cache and, if not, why: it requests the page twice as a visitor, then reads the settings of the cache plugins (WP Super Cache, W3 Total Cache, LiteSpeed Cache, WP Rocket: pages and cookies never cached, query strings), what Polylang does to the home (language of the browser), and the Cache-Control and cookies of the answer. Gives the settings of the plugins found, read only. layers keeps apart the cache of a CDN (cdn: Cloudflare "DYNAMIC" only means it does not keep the HTML) and the page cache of the site (page). Read only.';
	public $category    = 'diagnostics';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'url' => array(
					'type'        => 'string',
					'default'     => '/',
					'description' => 'A page of this site: address or path. Default: the home.',
				),
			)
		);
	}

	public function run( Call $call ) {
		$url  = trim( (string) ( $call->input['url'] ?? '/' ) );
		$url  = '' === $url || '/' === $url[0] ? home_url( '' === $url ? '/' : $url ) : $url;
		$host = Host::normalize( home_url() );
		$port = wp_parse_url( home_url(), PHP_URL_PORT );
		$port = is_int( $port ) ? $port : null;
		if ( ! Page_Reader::same_site( $url, $host, $port ) ) {
			return new \WP_Error( 'synenia_bad_input', 'Only pages of this site.' );
		}
		$one = Page_Reader::fetch( $url, $host, $port, array(), false );
		$two = is_wp_error( $one ) ? $one : Page_Reader::fetch( $url, $host, $port, array(), false );
		if ( is_wp_error( $two ) ) {
			return $two;
		}
		$state   = Page_Reader::cache_state( (array) $two['headers'], (string) $two['body'] );
		$path    = (string) wp_parse_url( (string) $two['url'], PHP_URL_PATH );
		$plugins = Why::plugins();
		// #120: WP Rocket behind a CDN that does not keep the HTML, and no comment that settles it:
		// the cache file of the page says whether WP Rocket serves it.
		if ( true !== $state['hit'] && null === $state['page'] && isset( $plugins['WP Rocket'] ) ) {
			$file = Why::rocket_cached( (string) $two['url'] );
			if ( null !== $file ) {
				$state = array_merge( $state, array( 'hit' => true, 'by' => 'WP Rocket (its cache file of the page exists: ' . $file . ')' ) );
				$state['page'] = array( 'hit' => true, 'by' => $state['by'] );
			}
		}
		$reasons = Why::reasons(
			array(
				'path'             => '' === $path ? '/' : $path,
				'query'            => '' !== (string) wp_parse_url( (string) $two['url'], PHP_URL_QUERY ),
				'home'             => untrailingslashit( (string) $two['url'] ) === untrailingslashit( home_url( '/' ) ),
				'hit'              => $state['hit'],
				'headers'          => (array) $two['headers'],
				'plugins'          => $plugins,
				'polylang_browser' => Why::polylang_browser(),
			)
		);
		return array(
			'url'      => (string) $two['url'],
			'status'   => (int) $two['status'],
			'cached'   => $state['hit'],
			'by'       => $state['by'],
			'layers'   => array_filter( array( 'cdn' => $state['cdn'], 'page' => $state['page'] ) ),
			'times_ms' => array( (int) $one['time_ms'], (int) $two['time_ms'] ),
			'reasons'  => true === $state['hit'] ? array() : $reasons,
			'plugins'  => array_map( static fn( array $p ): array => array_diff_key( $p, array( 'caches_query' => 1 ) ), $plugins ),
			'next'     => true === $state['hit'] ? 'The second request came from the cache.' : ( $reasons ? 'Fix the first reason, clear the cache of that page, then call again.' : 'Nothing says whether the page is cached: no header and no comment of a cache plugin.' ),
		);
	}
}
