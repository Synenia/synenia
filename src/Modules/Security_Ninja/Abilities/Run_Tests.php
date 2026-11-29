<?php

namespace Synenia\Modules\Security_Ninja\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Schema;
use Synenia\Modules\Security_Ninja\Fixes;
use Synenia\Modules\Security_Ninja\Ninja;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Run_Tests extends Ability {

	/** Tests run per call (some fetch URLs from api.wordpress.org or the site itself). */
	const BATCH = 12;

	/** Seconds after which a call stops and hands back what it has: the next call goes on from there. */
	const BUDGET = 40;

	/** Longest wait, in seconds, for one HTTP request made by a test. */
	const HTTP_TIMEOUT = 10;

	public $name        = 'security-ninja-run-tests';
	public $label       = 'Security Ninja: run tests';
	public $description = 'Runs Security Ninja tests now and returns good / warning / bad / inconclusive / skipped with the message; a test that did not pass may carry "remedy": what already answers it (a setting of Security Ninja, another ability of Synenia, or the Fix button with what that Fix really does) and who acts. Read it before writing any code or sending the user to a Fix. Tests inspect the site and some make outbound requests (api.wordpress.org, the site itself); tests with side effects (failed login, bash probes) are skipped. The results are saved in Security Ninja, so its Tests page and synenia/security-ninja-overview show them. A call stops after about 40 seconds and returns next_offset to go on. Pass test ids (see security-ninja-list-tests), or none to run all in batches: call again with offset = next_offset until it is null.';
	public $category    = 'security-ninja';

	public function schema(): array {
		return Schema::object(
			array(
				'tests'  => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
			)
		);
	}

	public function run( Call $call ) {
		$all = Ninja::tests();
		if ( is_wp_error( $all ) ) {
			return $all;
		}
		$ids = ! empty( $call->input['tests'] ) ? array_values( array_unique( array_map( 'strval', (array) $call->input['tests'] ) ) ) : array_keys( $all );
		$unknown = array_diff( $ids, array_keys( $all ) );
		if ( $unknown ) {
			return new \WP_Error( 'synenia_ninja_unknown_test', 'Unknown test: ' . implode( ', ', $unknown ) . '. See security-ninja-list-tests.' );
		}
		$offset  = (int) ( $call->input['offset'] ?? 0 );
		$batch   = array_slice( $ids, $offset, self::BATCH );
		$results = array();
		$counts  = array( 'good' => 0, 'warning' => 0, 'bad' => 0, 'inconclusive' => 0, 'skipped' => 0 );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 200 ); // phpcs:ignore
		}
		// A test that waits on a slow address must not hold the whole call.
		$cap = static function ( $args ) {
			$args['timeout'] = min( (float) ( $args['timeout'] ?? self::HTTP_TIMEOUT ), self::HTTP_TIMEOUT );
			return $args;
		};
		add_filter( 'http_request_args', $cap, 999 );
		$started = microtime( true );
		$done    = 0;
		foreach ( $batch as $id ) {
			if ( $done > 0 && microtime( true ) - $started > self::BUDGET ) {
				break;
			}
			$out = Ninja::run( $id );
			if ( is_wp_error( $out ) ) {
				$out = array( 'result' => 'inconclusive', 'message' => $out->get_error_message() );
			}
			++$counts[ $out['result'] ];
			if ( in_array( $out['result'], array( 'warning', 'bad' ), true ) ) {
				$out = Fixes::with_remedy( $id, $out );
			}
			$results[] = array( 'id' => $id, 'title' => wp_strip_all_tags( (string) ( $all[ $id ]['title'] ?? $id ) ) ) + $out;
			++$done;
		}
		remove_filter( 'http_request_args', $cap, 999 );
		$next = $offset + $done < count( $ids ) ? $offset + $done : null;
		if ( $done < count( $batch ) ) {
			$call->warnings[] = 'The tests were slow: this call stopped after ' . $done . ' of ' . count( $batch ) . ' to stay within ' . self::BUDGET . ' seconds. Call again with offset = next_offset.';
		}
		return array(
			'counts'      => $counts,
			'total'       => count( $ids ),
			'next_offset' => $next,
			'results'     => $results,
		);
	}
}
