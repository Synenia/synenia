<?php

namespace Synenia\Modules\Rank_Math\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Content\Page_Reader;
use Synenia\Modules\Rank_Math\Redirect_Target;
use Synenia\Modules\Rank_Math\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Save_Redirect extends Ability {

	public $name        = 'rank-math-save-redirect';
	public $label       = 'Rank Math: save a redirect';
	public $description = 'Creates a redirect of Rank Math, or changes one (id from synenia/rank-math-get-redirections): sources (1 to 10 addresses of this site, compared exact, contains, start, end or regex), url_to (the page the visitors go to; empty for 410 and 451), header_code (301 moved for good, 302 or 307 for a while, 410 gone, 451 unavailable for legal reasons), status active or inactive. One redirect per call: dry_run first says whether a source already has a redirect and what the destination answers, then confirm=true after the user\'s yes. Refused: the home page, the addresses of WordPress itself, regular expressions that take almost every address, loops, a destination that is itself redirected or a source that is the destination of another redirect (chains: send to the final page), a source already in another redirect (change that one by id), a destination on another site unless the user asked for it (external true). The change journal keeps the redirect: synenia/undo-change puts it back.';
	public $category    = 'rank-math';
	public $risk        = Risk::DESTRUCTIVE;
	public $capability  = 'manage_options';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'id'          => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Change this redirect instead of creating one.' ),
				'sources'     => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => Redirects::MAX_SOURCES,
					'items'    => Schema::object(
						array(
							'pattern'    => array( 'type' => 'string', 'description' => 'A path of this site, e.g. "old-page" or "/shop/old/"; for regex the expression.' ),
							'comparison' => array( 'type' => 'string', 'enum' => Redirects::COMPARISONS, 'default' => 'exact' ),
						),
						array( 'pattern' )
					),
				),
				'url_to'      => array( 'type' => 'string', 'default' => '' ),
				'header_code' => array( 'type' => 'integer', 'enum' => Redirects::CODES, 'default' => 301 ),
				'status'      => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ), 'default' => 'active' ),
				'external'    => array( 'type' => 'boolean', 'default' => false, 'description' => 'Only when the user asked in this conversation to send the visitors to another site.' ),
			),
			array( 'sources' )
		);
	}

	/** The sources as Rank Math keeps them, or a WP_Error. */
	private static function sources( array $input ) {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$out  = array();
		foreach ( (array) ( $input['sources'] ?? array() ) as $source ) {
			$comparison = (string) ( $source['comparison'] ?? 'exact' );
			$path       = Redirects::source_path( (string) ( $source['pattern'] ?? '' ), $comparison, $host );
			if ( null === $path ) {
				return new \WP_Error( 'synenia_bad_input', 'A source is an address of another site: only addresses of this site can be redirected.' );
			}
			$why = Redirects::source_refusal( $path, $comparison );
			if ( null !== $why ) {
				return new \WP_Error( 'synenia_bad_input', 'Source "' . $path . '": ' . $why );
			}
			$out[] = array(
				'pattern'    => $path,
				'comparison' => $comparison,
			);
		}
		return $out ? $out : new \WP_Error( 'synenia_bad_input', 'sources: at least one address.' );
	}

	public function authorize( array $input ): ?\WP_Error {
		$denied = parent::authorize( $input );
		if ( $denied ) {
			return $denied;
		}
		$sources = self::sources( $input );
		if ( is_wp_error( $sources ) ) {
			return $sources;
		}
		$why = Redirects::destination_refusal( (string) ( $input['url_to'] ?? '' ), (int) ( $input['header_code'] ?? 301 ), $sources, self::host(), ! empty( $input['external'] ) );
		return null === $why ? null : new \WP_Error( 'synenia_bad_input', $why );
	}

	private static function host(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/** The sources as Rank Math will write them (the journal finds a new redirect by the first one). */
	private static function written_sources( array $input ): array {
		$sources = self::sources( $input );
		return is_wp_error( $sources ) ? array() : Redirects::as_rank_math( $sources );
	}

	public function targets( Call $call ): array {
		if ( ! empty( $call->input['id'] ) ) {
			return array( Redirect_Target::of_id( (int) $call->input['id'] ) );
		}
		$written = self::written_sources( $call->input );
		return $written ? array( Redirect_Target::of_source( $written[0]['comparison'], $written[0]['pattern'] ) ) : array();
	}

	/** Where the visitors land, written as Rank Math writes it (a path of the site gets the address of the site). */
	private static function landing( string $to ): string {
		$to = trim( $to );
		return ( 0 !== strpos( $to, 'http' ) && 0 !== strpos( $to, '//' ) ) ? home_url( '/' . ltrim( $to, '/' ) ) : $to;
	}

	/** Why it cannot be written now, on this site: the module, the id, a chain. */
	private static function blocked( array $input ): ?string {
		$off = Redirects::unavailable();
		if ( null !== $off ) {
			return $off;
		}
		$id = (int) ( $input['id'] ?? 0 );
		if ( $id > 0 && null === Redirects::row( $id ) ) {
			return 'No redirect with id ' . $id . '.';
		}
		$written = self::written_sources( $input );
		if ( ! $written ) {
			return 'Rank Math does not accept these sources.';
		}
		$to   = (string) ( $input['url_to'] ?? '' );
		$dest = '' === trim( $to ) ? array( 'kind' => 'none' ) : Redirects::destination( $to, self::host() );
		$why  = Redirects::conflict( $written, 'site' === $dest['kind'] ? (string) $dest['path'] : null, $id, self::host() );
		return null === $why ? null : ucfirst( $why );
	}

	public function plan( Call $call ) {
		$why = self::blocked( $call->input );
		if ( null !== $why ) {
			return array( 'would_fail' => $why );
		}
		$sources = self::sources( $call->input );
		$id      = (int) ( $call->input['id'] ?? 0 );
		$before  = $id > 0 ? Redirects::row( $id ) : null;
		$to      = (string) ( $call->input['url_to'] ?? '' );
		$out     = array(
			'would'       => null === $before ? 'create' : 'change redirect ' . (int) $before['id'],
			'before'      => null === $before ? null : Redirects::view( $before ),
			'sources'     => $sources,
			'url_to'      => '' === trim( $to ) ? '' : self::landing( $to ),
			'header_code' => (int) ( $call->input['header_code'] ?? 301 ),
		);
		if ( '' !== trim( $to ) ) {
			$host = self::host();
			$abs  = self::landing( $to );
			$port = wp_parse_url( home_url(), PHP_URL_PORT );
			$page = Page_Reader::same_site( $abs, $host, is_int( $port ) ? $port : null ) ? Page_Reader::fetch( $abs, $host, is_int( $port ) ? $port : null ) : null;
			if ( is_array( $page ) ) {
				$out['destination_answers'] = (int) $page['status'];
				if ( (int) $page['status'] >= 400 ) {
					$out['warning'] = 'The destination answers ' . (int) $page['status'] . ': the visitors would land on an error.';
				}
			}
		}
		return $out;
	}

	public function run( Call $call ) {
		$why = self::blocked( $call->input );
		if ( null !== $why ) {
			return new \WP_Error( 'synenia_bad_input', $why );
		}
		$sources = self::sources( $call->input );
		$data    = array(
			'sources'     => array_map( static fn( array $s ): array => array( 'pattern' => 'regex' === $s['comparison'] ? addslashes( $s['pattern'] ) : $s['pattern'], 'comparison' => $s['comparison'] ), $sources ),
			'url_to'      => (string) ( $call->input['url_to'] ?? '' ),
			'header_code' => (string) (int) ( $call->input['header_code'] ?? 301 ),
			'status'      => (string) ( $call->input['status'] ?? 'active' ),
		);
		if ( ! empty( $call->input['id'] ) ) {
			$data['id'] = (int) $call->input['id'];
		}
		if ( ! class_exists( '\RankMath\Redirections\Redirection' ) ) {
			return new \WP_Error( 'synenia_not_available', 'This version of Rank Math has no redirections.' );
		}
		$redirect = \RankMath\Redirections\Redirection::from( $data );
		if ( ! empty( $call->input['id'] ) ) {
			$redirect->set_id( (int) $call->input['id'] );
		}
		if ( $redirect->is_infinite_loop() ) {
			return new \WP_Error( 'synenia_bad_input', 'Rank Math says this redirect would loop: url_to is one of the sources.' );
		}
		$id  = (int) $redirect->save();
		$row = $id > 0 ? Redirects::row( $id ) : null;
		if ( null === $row ) {
			return new \WP_Error( 'synenia_write_failed', 'Rank Math did not save the redirect.' );
		}
		return array(
			'redirect' => Redirects::view( $row ),
			'next'     => 'Check it: synenia/render-page on the old address must answer ' . (int) $row['header_code'] . ( '' !== $row['url_to'] ? ' and lead to ' . $row['url_to'] : '' ) . '.',
		);
	}
}
