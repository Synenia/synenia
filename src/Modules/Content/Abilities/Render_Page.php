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
	public $description = 'Requests a page of this site over HTTP, as a visitor would, and reads it: HTTP status, redirects, cache headers, title, meta description, robots, canonical, headings, images without alt text, links, JSON-LD types and, on request, the visible text or whether given strings appear in it (in the text a visitor reads or, with find_in html, anywhere in the page: use that for scripts and tags). Only pages of this site. With post_id it also reads a draft, a pending or a private post you may edit, as it will look once published (preview true in the result). If the page does not answer 200 with HTML, only the status is returned (verifiable false).';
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
			) + self::more_input()
		);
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
		if ( $has_url === $has_id ) {
			return new WP_Error( 'synenia_bad_input', 'Pass either url or post_id.' );
		}

		$site_host = Host::normalize( home_url() );
		$site_port = wp_parse_url( home_url(), PHP_URL_PORT );
		$site_port = is_int( $site_port ) ? $site_port : null;
		if ( $has_id ) {
			$post = get_post( (int) $input['post_id'] );
			$link = ( $post && 'publish' === $post->post_status && '' === (string) $post->post_password ) ? get_permalink( $post ) : false;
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

		$response = Page_Reader::fetch( $url, $site_host, $site_port, $send );
		if ( is_wp_error( $response ) ) {
			return $response;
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
		);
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
		return array_merge(
			$data,
			Page_Reader::parse( $response['body'], $response['url'], $site_host, $find, ! empty( $input['text'] ), 'html' === ( $input['find_in'] ?? 'text' ) )
		);
	}
}
