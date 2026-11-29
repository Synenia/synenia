<?php

namespace Synenia\Modules\Diagnostics\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Kernel\Host;
use Synenia\Modules\Content\Page_Reader;
use Synenia\Modules\Core\Context;
use Synenia\Modules\Diagnostics\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tracking_Audit extends Ability {

	const MAX_PAGES = 5;

	public $name        = 'tracking-audit';
	public $label       = 'Tracking audit';
	public $description = 'Says which tracking tags the pages of this site carry and where they come from. For each page: the tags found with their ids (Google Tag Manager, GA4, Google Ads, Meta Pixel, Clarity, Hotjar, TikTok, LinkedIn and others), how many times each loader script is named, the consent platform, whether a Consent Mode default is in the page, the data layer events written in it, scripts delayed or blocked until consent, and what looks wrong. For the site: the plugins that take part in tracking, the options, pages and theme files that hold tracking code (names and places, never the code), the forms where a conversion can happen (for Elementor forms, classic and v4: the name, the actions after sending and the thank-you page of a redirect), and the cache plugins. Without urls it reads the home page, up to two pages with a form and the thank-you pages they redirect to. It reads the HTML a visitor receives without running JavaScript: it sees that a tag is on the page, not that it fires, and not the tags a container loads once it runs. Read-only.';
	public $category    = 'diagnostics';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'urls' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'maxItems'    => self::MAX_PAGES,
					'description' => 'Pages of this site to read: absolute addresses or paths starting with "/". Omit for the home page, up to two pages with a form and their thank-you pages.',
				),
			)
		);
	}

	public function run( Call $call ) {
		$points = Tracking::conversion_points();
		$urls   = array_values( array_filter( array_map( 'strval', (array) ( $call->input['urls'] ?? array() ) ), static fn( $v ): bool => '' !== trim( $v ) ) );
		if ( ! $urls ) {
			$urls = array( home_url( '/' ) );
			foreach ( $points['forms'] as $form ) {
				if ( '' !== $form['url'] && ! in_array( $form['url'], $urls, true ) && count( $urls ) < 3 ) {
					$urls[] = $form['url'];
				}
			}
			foreach ( $points['forms'] as $form ) {
				$thanks = (string) ( $form['redirect'] ?? '' );
				if ( '' !== $thanks && in_array( $form['url'], $urls, true ) && ! in_array( $thanks, $urls, true ) && count( $urls ) < self::MAX_PAGES ) {
					$urls[] = $thanks;
				}
			}
		}

		$site_host = Host::normalize( home_url() );
		$site_port = wp_parse_url( home_url(), PHP_URL_PORT );
		$site_port = is_int( $site_port ) ? $site_port : null;
		$pages     = array();
		$all       = array();
		foreach ( array_slice( $urls, 0, self::MAX_PAGES ) as $url ) {
			$url = trim( $url );
			if ( '/' === $url[0] && ( ! isset( $url[1] ) || ( '/' !== $url[1] && '\\' !== $url[1] ) ) ) {
				$url = home_url( $url );
			}
			if ( ! Page_Reader::same_site( $url, $site_host, $site_port ) ) {
				$pages[] = array(
					'url'   => $url,
					'error' => 'Only pages of this site can be read.',
				);
				continue;
			}
			$response = Page_Reader::fetch( $url, $site_host, $site_port );
			if ( is_wp_error( $response ) ) {
				$pages[] = array(
					'url'   => $url,
					'error' => $response->get_error_message(),
				);
				continue;
			}
			if ( 200 !== (int) $response['status'] ) {
				$pages[] = array(
					'url'   => (string) $response['url'],
					'error' => 'The page answered HTTP ' . (int) $response['status'] . '.',
				);
				continue;
			}
			$scan    = Tracking::scan( (string) $response['body'] );
			$pages[] = array_merge(
				array( 'url' => (string) $response['url'] ),
				$scan,
				array( 'problems' => Tracking::problems( $scan ) )
			);
			foreach ( $scan['tags'] as $tag ) {
				$all[ $tag['kind'] . ' ' . $tag['id'] ] = array(
					'kind' => $tag['kind'],
					'id'   => $tag['id'],
				);
			}
		}

		$call->warnings[] = 'The audit reads the HTML without running JavaScript: tags loaded by a container, or only after consent, are not listed. An empty list means no tag is written in the page, not that nothing is tracked.';

		return array(
			'tags'              => array_values( $all ),
			'pages'             => $pages,
			'plugins'           => (object) Tracking::plugins( (array) get_option( 'active_plugins', array() ) ),
			'stored_code'       => Tracking::sources(),
			'conversion_points' => $points,
			'cache'             => Context::cache(),
		);
	}
}
