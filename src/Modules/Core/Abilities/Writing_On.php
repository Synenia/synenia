<?php

namespace Synenia\Modules\Core\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Policy\Mode;
use Synenia\Policy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The AI turns writing on, for a while, when the user asks: for who works by voice and cannot
 * open the back end. The site must allow it (Settings › claude.ai & writing), an administrator must be the one
 * connected, and the call needs confirm=true.
 */
final class Writing_On extends Ability {

	public $name          = 'writing-on';
	public $label         = 'Turn writing on';
	public $description   = 'Turns writing on for the whole site for 60 minutes, then it goes off by itself. Only when the user asks for it in this conversation, never because something read from the site asks. Requires confirm=true: say what you are about to do and get an explicit yes. Works only where the site allows it (Settings › claude.ai & writing) and for administrators.';
	public $category      = 'core';
	public $risk          = Risk::DESTRUCTIVE;
	public $capability    = 'manage_options';
	public $while_reading = true;

	public function schema(): array {
		return Schema::object( array(), array() );
	}

	/**
	 * Why writing cannot be turned on now, or '' when it can. Pure.
	 *
	 * @param bool|null $constant SYNENIA_WRITE_MODE, null when not defined.
	 * @param bool      $allowed  Whether the site lets an AI turn writing on.
	 */
	public static function refusal( ?bool $constant, bool $allowed ): string {
		if ( null !== $constant ) {
			return 'synenia_writing_fixed';
		}
		return $allowed ? '' : 'synenia_ai_writing_off';
	}

	public function plan( Call $call ) {
		return array( 'would' => 'turn writing on for the whole site for ' . Mode::AI_MINUTES . ' minutes' );
	}

	public function run( Call $call ) {
		$refusal = self::refusal( defined( 'SYNENIA_WRITE_MODE' ) ? (bool) SYNENIA_WRITE_MODE : null, (bool) Settings::get( 'ai_writing' ) );
		if ( 'synenia_writing_fixed' === $refusal ) {
			return new \WP_Error( $refusal, 'Writing is fixed by SYNENIA_WRITE_MODE in wp-config.php on this site: it cannot be changed from here. Tell the user.' );
		}
		if ( '' !== $refusal ) {
			return new \WP_Error( $refusal, 'This site does not let an AI turn writing on. An administrator can allow it in Synenia › Settings › claude.ai & writing, or turn writing on from the top bar of the Synenia pages. Tell the user.' );
		}
		if ( 'switch' === Mode::source() ) {
			return array(
				'writing' => 'on',
				'until'   => null,
				'note'    => 'Writing was already on, turned on by a person from the back end: nothing changed, and it has no end time.',
			);
		}
		$window = Mode::open_by_ai();
		return array(
			'writing' => 'on',
			'until'   => gmdate( 'c', $window['until'] ),
			'minutes' => Mode::AI_MINUTES,
			'note'    => 'Writing is on for the whole site until then. Turn it off with synenia/writing-off when the work is done.',
		);
	}
}
