<?php

namespace Synenia\Modules\Content\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Kernel\Levels;
use Synenia\Kernel\Host;
use Synenia\Modules\Content\Page_Reader;
use Synenia\Modules\Content\Preview;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Render_Page extends Ability {

	public $name        = 'render-page';
	public $label       = 'Render page';
	public $description = 'Requests a page of this site over HTTP, as a visitor would, and reads it: HTTP status, redirects, cache headers, title, meta description, robots, canonical, headings, images without alt text, links, JSON-LD types and, on request, the visible text or whether given strings appear in it (in the text a visitor reads or, with find_in html, anywhere in the page: use that for scripts and tags). Only pages of this site. With post_id it also reads a draft, a pending or a private post you may edit, as it will look once published, and a published page with your change not published yet (update-content), with that change (preview true in the result; pass url for the live page). If the page does not answer 200 with HTML, only the status is returned (verifiable false). The whole chain of redirects is given, with loop true when it goes round. cache_state says whether the page came from a cache (headers of CDNs and hosts, the comment of WP Super Cache, W3 Total Cache or WP Rocket); with repeat 2 the page is requested twice as a visitor and both times are given, to see the cache at work (synenia/cache-why says why a page is not cached). hidden lists sections that are in the HTML but hidden (display:none, device visibility of the builders). urls checks up to 20 pages in one call, one line each. site_checks tells where http:// and www. (or no www.) land and whether robots.txt and the sitemap answer.';
	public $category    = 'content';
	public $risk        = Risk::READ;
	public $capability  = 'edit_posts';

	public function schema(): array {
		return Schema::object(
			array(
				'url'     => array(
					'type'        => 'string',
					'description' => 'Absolute address on this site, or a path starting with "/". Use this or post_id.',
				),
				'post_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'A post: its permalink is rendered or, when it is not published yet, its preview. Use this or url.',
				),
				'find'    => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'maxItems'    => 10,
					'description' => 'Strings to look for (case-insensitive): the result says which appear. In the visible text, unless find_in says html.',
				),
				'find_in' => array(
					'type'        => 'string',
					'enum'        => array( 'text', 'html' ),
					'default'     => 'text',
					'description' => 'Where find looks: "text" is what a visitor reads; "html" is the whole page, scripts and attributes included (a tag, a script address, a class).',
				),
				'text'    => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Add the visible text (first 4000 characters).',
				),
				'inspect' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Also say which template drew the page (file of the theme, or the block template) and the PHP errors raised while it was drawn (warnings, notices, a fatal error). Only that request is watched, through a signed header; visitors never are. Needs an administrator.',
				),
				'urls'    => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'maxItems'    => 20,
					'description' => 'Up to 20 pages of this site (addresses or paths), one line each: status, title, canonical, time, cache, redirects. Instead of url or post_id.',
				),
				'repeat'  => array(
					'type'        => 'integer',
					'enum'        => array( 1, 2 ),
					'default'     => 1,
					'description' => '2: request the page twice as a visitor and give both times and both cache states (the first fills the cache, the second should come from it).',
				),
				'site_checks' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Also tell where http:// and the address with or without www. land, and whether robots.txt and the sitemap answer.',
				),
			) + self::more_input()
		);
	}

	/** Seconds the calls of a list of pages may take in all, before the host stops the request. */
	const BUDGET = 25;

	/**
	 * One line per page of urls (#123): status, title, canonical, time, cache, redirects.
	 *
	 * @param string[] $urls Addresses or paths.
	 */
	private static function lines( array $urls, string $site_host, ?int $site_port ): array {
		$rows  = array();
		$start = microtime( true );
		$left  = array();
		foreach ( array_values( $urls ) as $i => $url ) {
			$url = trim( (string) $url );
			if ( '' !== $url && '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
				$url = home_url( $url );
			}
			if ( microtime( true ) - $start >= self::BUDGET ) {
				$left = array_slice( $urls, $i );
				break;
			}
			if ( ! Page_Reader::same_site( $url, $site_host, $site_port ) ) {
				$rows[] = array( 'url' => $url, 'error' => 'not a page of this site' );
				continue;
			}
			$got = Page_Reader::fetch( $url, $site_host, $site_port, array(), false );
			if ( is_wp_error( $got ) ) {
				$rows[] = array( 'url' => $url, 'error' => $got->get_error_message() );
				continue;
			}
			$html   = false !== stripos( (string) ( $got['headers']['content-type'] ?? '' ), 'html' ) && 200 === (int) $got['status'];
			$parsed = $html ? Page_Reader::parse( (string) $got['body'], (string) $got['url'], $site_host ) : array();
			$rows[] = array_filter(
				array(
					'url'       => $url,
					'status'    => (int) $got['status'],
					'final'     => (string) $got['url'] !== $url ? (string) $got['url'] : null,
					'redirects' => count( $got['redirects'] ) ?: null,
					'loop'      => ! empty( $got['loop'] ) ? true : null,
					'title'     => $parsed['title'] ?? null,
					'canonical' => $parsed['canonical'] ?? null,
					'robots'    => $parsed['robots'] ?? null,
					'time_ms'   => (int) $got['time_ms'],
					'cache'     => Page_Reader::cache_state( (array) $got['headers'], (string) $got['body'] )['hit'],
				),
				static fn( $v ): bool => null !== $v && '' !== $v
			);
		}
		$out = array( 'pages' => $rows );
		if ( $left ) {
			$out['not_read'] = array_values( $left );
			$out['note']     = 'Time ran out: call again with urls set to not_read.';
		}
		return $out;
	}

	/**
	 * Where http://, and the address with or without www., land; whether robots.txt and the sitemap
	 * answer (#123). Only the host of this site and its www. twin are requested.
	 */
	private static function site_checks( string $site_host, ?int $site_port ): array {
		$home   = home_url( '/' );
		$scheme = (string) wp_parse_url( $home, PHP_URL_SCHEME );
		$port   = null !== $site_port ? ':' . $site_port : '';
		$twin   = 0 === strpos( $site_host, 'www.' ) ? substr( $site_host, 4 ) : 'www.' . $site_host;
		$land   = static fn( string $url ): array => Page_Reader::lands( $url, $site_host, $site_port );
		$out = array(
			'home' => $home,
			'http' => 'https' === $scheme ? $land( 'http://' . $site_host . $port . '/' ) : null,
			'twin' => $land( $scheme . '://' . $twin . $port . '/' ),
		);
		$robots        = Page_Reader::fetch( home_url( '/robots.txt' ), $site_host, $site_port );
		$out['robots'] = is_wp_error( $robots ) ? null : array(
			'status'   => (int) $robots['status'],
			'sitemaps' => preg_match_all( '/^\s*sitemap:\s*(\S+)/mi', (string) $robots['body'], $m ) ? array_slice( $m[1], 0, 5 ) : array(),
			'blocks_all' => (bool) preg_match( '/^\s*disallow:\s*\/\s*$/mi', (string) $robots['body'] ),
		);
		$out['sitemap'] = null;
		foreach ( array( '/sitemap_index.xml', '/wp-sitemap.xml', '/sitemap.xml' ) as $path ) {
			$try = Page_Reader::fetch( home_url( $path ), $site_host, $site_port );
			if ( ! is_wp_error( $try ) && 200 === (int) $try['status'] ) {
				$out['sitemap'] = (string) $try['url'];
				break;
			}
		}
		return $out;
	}

	/** Input an add-on adds (Extension::RENDER_PAGE_INPUT; Synenia Pro: snippets_test). */
	private static function more_input(): array {
		/**
		 * More input of synenia/render-page.
		 *
		 * @param array $properties Name => JSON schema.
		 */
		$more = apply_filters( \Synenia\Kernel\Extension::RENDER_PAGE_INPUT, array() );
		return is_array( $more ) ? $more : array();
	}

	public function run( Call $call ) {
		$input = $call->input;
		$has_url = isset( $input['url'] ) && '' !== trim( (string) $input['url'] );
		$has_id  = ! empty( $input['post_id'] );
		$list    = array_values( array_filter( array_map( 'strval', (array) ( $input['urls'] ?? array() ) ) ) );
		$site_host = Host::normalize( home_url() );
		$site_port = wp_parse_url( home_url(), PHP_URL_PORT );
		$site_port = is_int( $site_port ) ? $site_port : null;
		if ( $list ) {
			if ( $has_url || $has_id ) {
				return new WP_Error( 'synenia_bad_input', 'Pass urls, or url, or post_id: one of them.' );
			}
			$out = self::lines( array_slice( $list, 0, 20 ), $site_host, $site_port );
			return ! empty( $input['site_checks'] ) ? $out + array( 'site_checks' => self::site_checks( $site_host, $site_port ) ) : $out;
		}
		if ( $has_url === $has_id ) {
			return new WP_Error( 'synenia_bad_input', 'Pass either url or post_id (or urls for several pages).' );
		}
		if ( $has_id ) {
			$post = get_post( (int) $input['post_id'] );
			$link = ( $post && 'publish' === $post->post_status && '' === (string) $post->post_password ) ? get_permalink( $post ) : false;
			// #177: a page with a change of yours not published yet (published, scheduled, private) is rendered with it.
			$readable = $post && '' === (string) $post->post_password && ( 'publish' === $post->post_status || in_array( $post->post_status, Preview::STATUSES, true ) );
			$pending  = $readable && current_user_can( 'edit_post', $post->ID ) && \Synenia\Modules\Gutenberg\Autosave::applies( (int) $post->ID ) ? \Synenia\Modules\Gutenberg\Autosave::pending( (int) $post->ID, (int) get_current_user_id() ) : null;
			if ( $pending ) {
				$link    = Preview::url( $post, Preview::token( (int) $post->ID, (int) $pending->ID ) );
				$preview = true;
			}
			if ( ! $link && $post && '' === (string) $post->post_password && in_array( $post->post_status, Preview::STATUSES, true ) && current_user_can( 'edit_post', $post->ID ) ) {
				$link    = Preview::url( $post, Preview::token( (int) $post->ID ) );
				$preview = true;
			}
			if ( ! $link ) {
				return new WP_Error( 'synenia_bad_input', 'This post cannot be rendered: it does not exist, has a password, or you may not edit it.' );
			}
			$url = (string) $link;
		} else {
			$url = trim( (string) $input['url'] );
			if ( '/' === $url[0] && ( ! isset( $url[1] ) || ( '/' !== $url[1] && '\\' !== $url[1] ) ) ) {
				$url = home_url( $url );
			}
		}
		if ( ! Page_Reader::same_site( $url, $site_host, $site_port ) ) {
			return new WP_Error( 'synenia_bad_input', 'Only pages of this site can be rendered.' );
		}

		/**
		 * The request render-page is about to make: an add-on may add headers or change the address
		 * (on this site), or stop the call with an error.
		 *
		 * @param array|WP_Error $request url, headers.
		 * @param array          $input   The input of the call.
		 */
		$request = apply_filters(
			\Synenia\Kernel\Extension::RENDER_PAGE_REQUEST,
			array(
				'url'     => $url,
				'headers' => array(),
			),
			$input
		);
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		if ( ! is_array( $request ) || ! is_string( $request['url'] ?? null ) || ! Page_Reader::same_site( $request['url'], $site_host, $site_port ) ) {
			return new WP_Error( 'synenia_bad_input', 'Only pages of this site can be rendered.' );
		}
		$url  = $request['url'];
		$send = is_array( $request['headers'] ?? null ) ? $request['headers'] : array();
		$look = null;
		if ( ! empty( $input['inspect'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'synenia_role', 'inspect needs an administrator. Tell the user; do not look for another way.' );
			}
			$look                                     = \Synenia\Safety\Inspect::token();
			$send[ \Synenia\Safety\Inspect::HEADER ] = $look['token'];
			// A page cache answers before WordPress runs: an address it has never seen gets past it.
			$url = add_query_arg( 'synenia-test', wp_generate_password( 8, false ), $url );
		}

		$repeat   = 2 === (int) ( $input['repeat'] ?? 1 ) && null === $look;
		$response = Page_Reader::fetch( $url, $site_host, $site_port, $send, ! $repeat );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$first = null;
		if ( $repeat ) {
			// #120: the first request fills the cache, the second should come from it.
			$first    = $response;
			$response = Page_Reader::fetch( $url, $site_host, $site_port, $send, false );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
		}

		$cache = array();
		foreach ( Page_Reader::CACHE_HEADERS as $header ) {
			if ( isset( $response['headers'][ $header ] ) ) {
				$cache[ $header ] = $response['headers'][ $header ];
			}
		}
		$status     = (int) $response['status'];
		$verifiable = 200 === $status && false !== stripos( (string) ( $response['headers']['content-type'] ?? '' ), 'html' );

		$data = array(
			'url'        => remove_query_arg( 'synenia-test', Preview::without_token( (string) $response['url'] ) ),
			'preview'    => ! empty( $preview ),
			'status'     => $status,
			'redirects'  => $response['redirects'],
			'verifiable' => $verifiable,
			'time_ms'    => $response['time_ms'],
			'bytes'      => strlen( $response['body'] ),
			'cache'      => (object) $cache,
			'cache_state' => Page_Reader::cache_state( (array) $response['headers'], (string) $response['body'] ),
		);
		if ( ! empty( $response['loop'] ) ) {
			$data['loop']     = true;
			$call->warnings[] = 'The redirects go round in a loop: a visitor never reaches the page.';
		}
		if ( null !== $first ) {
			$data['repeat'] = array(
				array( 'time_ms' => (int) $first['time_ms'], 'cache_state' => Page_Reader::cache_state( (array) $first['headers'], (string) $first['body'] ) ),
				array( 'time_ms' => (int) $response['time_ms'], 'cache_state' => $data['cache_state'] ),
			);
			if ( false === $data['cache_state']['hit'] || null === $data['cache_state']['hit'] ) {
				$call->warnings[] = 'The second request did not come from a cache (or nothing says so): synenia/cache-why says why.';
			}
		}
		if ( ! empty( $input['site_checks'] ) ) {
			$data['site_checks'] = self::site_checks( $site_host, $site_port );
		}
		if ( null !== $look ) {
			$seen            = \Synenia\Safety\Inspect::result( $look['id'] );
			$data['inspect'] = null === $seen
				? array( 'reached' => false )
				: array(
					'reached'        => true,
					'template'       => $seen['template'] ?? null,
					'block_template' => $seen['block_template'] ?? null,
					'errors'         => $seen['errors'] ?? array(),
				);
			if ( null === $seen ) {
				$call->warnings[] = 'The inspected request did not reach WordPress (a cache or a firewall answered, or the page is not drawn by WordPress): no template and no errors to show.';
			} elseif ( ! empty( $seen['errors'] ) ) {
				$call->warnings[] = count( $seen['errors'] ) . ' PHP error(s) while this page was drawn: see inspect.errors.';
			}
		}
		/**
		 * What render-page returns, after the request: an add-on adds its part (and warnings to the
		 * call).
		 *
		 * @param array $data     The result so far.
		 * @param array $input    The input of the call.
		 * @param array $response The answer of the page (status, headers, body).
		 * @param Call  $call     The call.
		 */
		$more = apply_filters( \Synenia\Kernel\Extension::RENDER_PAGE_RESULT, $data, $input, $response, $call );
		$data = is_array( $more ) ? $more : $data;
		if ( ! $verifiable ) {
			$call->warnings[] = 'The page answered HTTP ' . $status . ': it could not be analysed.';
			return $data;
		}

		$find = array_slice( array_values( array_filter( array_map( 'strval', (array) ( $input['find'] ?? array() ) ), static fn( $v ): bool => '' !== (string) $v ) ), 0, 10 );
		$hidden = Page_Reader::hidden( (string) $response['body'] );
		return array_merge(
			$data,
			Page_Reader::parse( $response['body'], $response['url'], $site_host, $find, ! empty( $input['text'] ), 'html' === ( $input['find_in'] ?? 'text' ) ),
			$hidden ? array( 'hidden' => $hidden ) : array()
		);
	}
}
