<?php

namespace Synenia\Modules\Journal\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Schema;
use Synenia\Plugin;
use Synenia\Storage\Period;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Changes extends Ability {

	public $name        = 'list-changes';
	public $label       = 'List changes';
	public $description = 'Lists the changes Synenia recorded (files, options, posts, post meta), newest first, with their status and the reason the AI gave (ai_reason): active (can be undone), undone, restored (reverted automatically) or not_undoable. Filters by period (time of the site), session, user, ability, call, target and status; with read-call-log it is what a report of the work is written from. Times are given in UTC and in the time of the site.';
	public $category    = 'journal';

	public function schema(): array {
		return Schema::object(
			array(
				'limit'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 20 ),
				'offset'     => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Skip this many rows (the next page).' ),
				'session_id' => array( 'type' => 'string', 'default' => '', 'description' => 'Only changes of this MCP session (the session_id of a change). With clients that have no sessions it is a stand-in, one per access, program and day.' ),
				'ability'    => array( 'type' => 'string', 'default' => '', 'description' => 'Only the changes made by one ability, full name (e.g. "elementor/manage-elements"): with mine and limit 1, the change of the call you just made, even with other agents at work (#79).' ),
				'call_id'    => array( 'type' => 'string', 'default' => '', 'description' => 'Only the changes of one call (the call_id of a change).' ),
				'target'     => array( 'type' => 'string', 'default' => '', 'description' => 'Only changes of one target, e.g. "option:blogname" or "file:wp-content/themes/x/style.css".' ),
				'status'     => array( 'type' => 'string', 'enum' => array( '', 'active', 'undone', 'restored', 'not_undoable' ), 'default' => '' ),
				'mine'       => array( 'type' => 'boolean', 'default' => false, 'description' => 'Only the changes of the user you are connected as.' ),
			) + Period::properties()
		);
	}

	public function run( Call $call ) {
		$input  = $call->input;
		$period = Period::filters( $input );
		if ( is_wp_error( $period ) ) {
			return $period;
		}
		$filters = $period + array_filter(
			array(
				'session_id' => (string) ( $input['session_id'] ?? '' ),
				'ability'    => (string) ( $input['ability'] ?? '' ),
				'call_id'    => (string) ( $input['call_id'] ?? '' ),
				'target'     => (string) ( $input['target'] ?? '' ),
				'status'     => (string) ( $input['status'] ?? '' ),
				'user_id'    => ! empty( $input['mine'] ) ? (int) get_current_user_id() : 0,
				'offset'     => max( 0, (int) ( $input['offset'] ?? 0 ) ),
			)
		);
		$rows    = Plugin::journal()->store()->query( $filters, (int) ( $input['limit'] ?? 20 ) );
		$reasons = \Synenia\Storage\Call_Log::reasons( array_column( $rows, 'call_id' ) );
		$logins  = array();
		foreach ( $rows as $i => $row ) {
			$id = (int) ( $row['user_id'] ?? 0 );
			if ( ! array_key_exists( $id, $logins ) ) {
				$user          = $id ? get_userdata( $id ) : false;
				$logins[ $id ] = $user ? (string) $user->user_login : '';
			}
			$rows[ $i ]['user']      = $logins[ $id ];
			$rows[ $i ]['time_site'] = Period::local( (string) ( $row['created'] ?? '' ) );
			$rows[ $i ]['ai_reason'] = $reasons[ (string) ( $row['call_id'] ?? '' ) ] ?? '';
		}
		return array( 'changes' => $rows );
	}
}
