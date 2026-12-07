<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Site;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Delete_Transients extends Ability {

	public $name        = 'delete-transients';
	public $label       = 'Delete transients';
	public $description = 'Deletes transients (cached values that WordPress and plugins can rebuild): the expired ones (default), the ones named in name or names (expired or not, e.g. the list of languages of Polylang, pll_languages_list), or all of them (scope all, requires confirm=true). Not delete-option: a transient is a cache.';
	public $category    = 'site';
	public $risk        = Risk::WRITE;

	public function schema(): array {
		return Schema::object(
			array(
				'scope'   => array( 'type' => 'string', 'enum' => array( 'expired', 'name', 'all' ), 'default' => 'expired' ),
				'name'    => array( 'type' => 'string', 'default' => '', 'description' => 'One transient by name (with or without the _transient_ prefix); scope name is then implied.' ),
				'names'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'maxItems' => 50, 'description' => 'Several transients by name.' ),
			)
		);
	}

	/** Why scope all is confirmed (by the Confirmation routine, not here). */
	const LIVE_ALL = 'deleting all transients empties the caches of WordPress and of every plugin on the live site at once (they are rebuilt, slowly, on the next visits)';

	/** For the Confirmation routine: only scope all asks. */
	public function live_change( Call $call ): string {
		return 'all' === Site::transients_scope( $call->input ) ? self::LIVE_ALL : '';
	}

	public function run( Call $call ) {
		return Site::delete_transients( $call->input );
	}
}
