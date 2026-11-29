<?php

namespace Synenia\Modules\Diagnostics\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Diagnostics\Diagnostics;
use Synenia\Storage\Period;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Read_Call_Log extends Ability {

	public $name        = 'read-call-log';
	public $label       = 'Read Synenia call log';
	public $description = 'Lists the Synenia ability calls on this site, newest first: who, what, type (read, change, code, undo, external), outcome, session, program, what the user asked for, the reason given, duration and the ids of the changes each one left in the journal. Filters by period (time of the site), session, ability, user and view (changes, problems, all). With group "task" it gives the blocks of work instead (start, end, session, what was asked, what changed, problems): with list-changes it is what a report of the work is written from. Also to find out how a call ended when its answer did not arrive: call it with mine true and a small limit before repeating a change.';
	public $category    = 'diagnostics';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'ability'    => array( 'type' => 'string', 'default' => '', 'description' => 'Filter by full ability name, e.g. "synenia/edit-file".' ),
				'mine'       => array( 'type' => 'boolean', 'default' => false, 'description' => 'Only the calls of the user you are connected as.' ),
				'session_id' => array( 'type' => 'string', 'default' => '', 'description' => 'Only the calls of one MCP session.' ),
				'view'       => array( 'type' => 'string', 'enum' => array( 'all', 'changes', 'problems' ), 'default' => 'all', 'description' => 'changes: the calls that write (change, code, undo, external); problems: refused, failed or put back; all: everything.' ),
				'group'      => array( 'type' => 'string', 'enum' => array( '', 'task' ), 'default' => '', 'description' => '"task": the blocks of work (a session, or a pause of 30 minutes, opens a new one) instead of the single calls.' ),
				'limit'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 50, 'description' => 'Most calls read (with group "task": the calls the blocks are made of).' ),
				'offset'     => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Skip this many calls (the next page).' ),
			) + Period::properties()
		);
	}

	public function run( Call $call ) {
		return Diagnostics::call_log( $call->input );
	}
}
