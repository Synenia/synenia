<?php

namespace Synenia\Modules\Rank_Math\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Rank_Math\Redirect_Target;
use Synenia\Modules\Rank_Math\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Change_Redirect_Status extends Ability {

	public $name        = 'rank-math-change-redirect-status';
	public $label       = 'Rank Math: switch a redirect on or off';
	public $description = 'Switches a redirect of Rank Math off (inactive), on (active) or moves it to the trash of Rank Math (trashed, emptied by Rank Math after 30 days), by id from synenia/rank-math-get-redirections. Nothing is deleted for good. The change journal keeps the redirect: synenia/undo-change puts it back.';
	public $category    = 'rank-math';
	public $risk        = Risk::DESTRUCTIVE;
	public $capability  = 'manage_options';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'id'     => array( 'type' => 'integer', 'minimum' => 1 ),
				'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive', 'trashed' ) ),
			),
			array( 'id', 'status' )
		);
	}

	public function targets( Call $call ): array {
		return array( Redirect_Target::of_id( (int) $call->input['id'] ) );
	}

	/**
	 * Why a redirect cannot be switched on again, or null: the same checks as when it is saved
	 * (a loop, a chain, a source in another redirect), against the redirects of now.
	 */
	private static function reactivation_refusal( array $row, string $status ): ?string {
		if ( 'active' !== $status || 'active' === $row['status'] ) {
			return null;
		}
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$sources = Redirects::sources_of( $row );
		$to      = (string) $row['url_to'];
		$why     = '' === $to ? null : Redirects::destination_refusal( $to, (int) $row['header_code'], $sources, $host, true );
		if ( null === $why ) {
			$dest = '' === $to ? array( 'kind' => 'none' ) : Redirects::destination( $to, $host );
			$why  = Redirects::conflict( Redirects::as_rank_math( $sources ), 'site' === $dest['kind'] ? (string) $dest['path'] : null, (int) $row['id'], $host );
		}
		return null === $why ? null : 'Switching redirect ' . (int) $row['id'] . ' on again: ' . $why;
	}

	public function plan( Call $call ) {
		$off = Redirects::unavailable();
		$row = null === $off ? Redirects::row( (int) $call->input['id'] ) : null;
		if ( null !== $off || null === $row ) {
			return array( 'would_fail' => $off ?? 'No redirect with id ' . (int) $call->input['id'] . '.' );
		}
		$why = self::reactivation_refusal( $row, (string) $call->input['status'] );
		if ( null !== $why ) {
			return array( 'would_fail' => $why );
		}
		return array(
			'redirect' => Redirects::view( $row ),
			'from'     => (string) $row['status'],
			'to'       => (string) $call->input['status'],
		);
	}

	public function run( Call $call ) {
		$off = Redirects::unavailable();
		if ( null !== $off ) {
			return new \WP_Error( 'synenia_not_available', $off );
		}
		$id = (int) $call->input['id'];
		$row = Redirects::row( $id );
		if ( null === $row ) {
			return new \WP_Error( 'synenia_not_found', 'No redirect with id ' . $id . '.' );
		}
		$why = self::reactivation_refusal( $row, (string) $call->input['status'] );
		if ( null !== $why ) {
			return new \WP_Error( 'synenia_bad_input', $why );
		}
		if ( ! class_exists( '\RankMath\Redirections\DB' ) ) {
			return new \WP_Error( 'synenia_not_available', 'This version of Rank Math has no redirections.' );
		}
		\RankMath\Redirections\DB::change_status( array( $id ), (string) $call->input['status'] );
		Redirects::purge( $id );
		return array( 'redirect' => Redirects::view( (array) Redirects::row( $id ) ) );
	}
}
