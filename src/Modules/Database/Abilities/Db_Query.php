<?php

namespace Synenia\Modules\Database\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Database\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Db_Query extends Ability {

	public $name        = 'db-query';
	public $label       = 'Read-only SQL query';
	public $description = 'Runs one read-only query (SELECT, SHOW, DESCRIBE, EXPLAIN). No comments, no multiple statements, no INTO/locks/sleep. A LIMIT is added when missing. "{prefix}" is replaced with the table prefix. Secret columns and secret options/meta values are redacted. Personal data of customers and users (names, addresses, phones, IP addresses; emails reduced to first letter and domain) is hidden. Both are masked inside the query, so an alias, a function or a filter sees the mask too, and a masked column never equals a literal (to find a user by email use the abilities for users). A hidden value ends with a short tag (#1a2b3c4d) that tells two values apart within one query, so COUNT(DISTINCT), GROUP BY and joins between hidden columns still work. An option or meta value that holds secrets inside (serialized or JSON) is not readable here: use get-option or the abilities for meta; its LENGTH() stays right, the LENGTH() of a redacted secret does not. A filter on the values of a big meta table is slow: filter by key first. Write the tables without the database name, no index hints on them; outside strings only plain ASCII; in information_schema only the structure tables.';
	public $category    = 'database';
	public $risk        = Risk::READ;

	public function schema(): array {
		return Schema::object(
			array(
				'sql'   => array( 'type' => 'string', 'description' => 'e.g. SELECT ID, post_title FROM {prefix}posts WHERE post_type = \'page\'' ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'default' => 100, 'description' => 'Rows when the query has no LIMIT.' ),
			),
			array( 'sql' )
		);
	}

	public function run( Call $call ) {
		return Database::query( $call->input );
	}
}
