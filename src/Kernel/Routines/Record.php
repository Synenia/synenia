<?php
/**
 * Routine Record (Base, critical: as the stages were, a scrub that breaks must not let the result
 * out unscrubbed; it becomes synenia_stage_error), in two nodes after the tool that run also for a call stopped
 * before it, and never for a call inside another:
 *
 * - scrub: takes the secrets out of everything that goes back to the agent, errors included. Data
 *   read from the site: whole values and secret keys (Scrubber::value). Text Synenia wrote
 *   (warnings, notes, the error message): secrets inside the text too (Scrubber::message).
 * - log: writes one row per outermost call in MCP Activity (Call_Log::record_call), with the names
 *   of its child calls, and leaves the id of the row in $call->context['log_id'] for the routines
 *   added after it.
 *
 * It replaces the scrub and log stages. Its options are the ones of Settings › MCP Activity; the
 * code that uses them reads Policy\Settings, as before.
 */

namespace Synenia\Kernel\Routines;

use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Routines;
use Synenia\Output\Scrubber;
use Synenia\Storage\Call_Log;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Record extends Base_Routine {

	const ID = Routines::RECORD;

	/** @var callable fn( Call, Result, int $duration_ms ): int, the id of the row written (0 if none). */
	private $record;

	/**
	 * @param callable|null $record Writes the row; Call_Log::record_call by default (tests pass their own).
	 */
	public function __construct( ?callable $record = null ) {
		$this->record = $record ?? array( Call_Log::class, 'record_call' );
	}

	public function id(): string {
		return self::ID;
	}

	public function critical(): bool {
		return true;
	}

	public function info(): array {
		return array(
			'label' => __( 'Record', 'synenia' ),
			'icon'  => 'media-text',
			'what'  => __( 'Writes the call in MCP Activity, with the routines that ran.', 'synenia' ),
			'limit' => __( 'Old entries are deleted after the days set for this site.', 'synenia' ),
		);
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'scrub',
				'phase'   => 'after',
				'does'    => array( __( 'Passwords, keys and tokens are taken out of what the AI gets back and of what is stored.', 'synenia' ) ),
				'effect'  => 'observes',
				'options' => array(),
			),
			array(
				'node'    => 'log',
				'phase'   => 'after',
				'does'    => array( __( 'The call is written with who made it, what it asked, how it ended and how long it took.', 'synenia' ), __( 'The details of a call list the routines that ran and the ones that did not, with the reason.', 'synenia' ) ),
				'effect'  => 'observes',
				'options' => array(),
			),
		);
	}

	public function options(): array {
		return array(
			array(
				'key'      => 'retention_days',
				'type'     => 'int',
				'label'    => __( 'Keep entries for', 'synenia' ),
				'help'     => __( 'Older entries of MCP Activity are deleted.', 'synenia' ),
				'default'  => 90,
				'min'      => 7,
				'max'      => 3650,
				'unit'     => __( 'days', 'synenia' ),
				'settings' => 'retention_days',
			),
			array(
				'key'      => 'ask_reason',
				'type'     => 'bool',
				'label'    => __( 'Ask the agent the reason for every change', 'synenia' ),
				'help'     => __( 'The reason is kept with the change in MCP Activity.', 'synenia' ),
				'default'  => false,
				'settings' => 'ask_reason',
			),
			array(
				'key'      => 'ask_request',
				'type'     => 'bool',
				'label'    => __( 'Ask the AI what the user asked for', 'synenia' ),
				'help'     => __( 'One short sentence, on its first call and when the request changes. It is shown under each block of work in MCP Activity, marked as stated by the AI.', 'synenia' ),
				'default'  => true,
				'settings' => 'ask_request',
			),
		);
	}

	public function after( Call $call, Result $result, string $node ): Result {
		if ( 'scrub' === $node ) {
			return self::scrub( $result );
		}
		if ( 'log' === $node ) {
			$id = (int) ( $this->record )( $call, $result, (int) round( ( microtime( true ) - $call->started ) * 1000 ) );
			if ( $id > 0 ) {
				// For the routines added to the log step (after phase): the row this call is in.
				$call->context['log_id'] = $id;
			}
		}
		return $result;
	}

	/** Everything that goes back to the agent, scrubbed. */
	private static function scrub( Result $result ): Result {
		$result->data     = Scrubber::value( $result->data );
		$result->warnings = Scrubber::message( $result->warnings );
		$result->notes    = Scrubber::message( $result->notes );
		$result->health   = Scrubber::value( $result->health );
		$result->change   = Scrubber::value( $result->change );
		if ( $result->error ) {
			$result->error = new \WP_Error(
				$result->error->get_error_code(),
				(string) Scrubber::message( $result->error->get_error_message() ),
				Scrubber::value( $result->error->get_error_data() )
			);
		}
		return $result;
	}
}
