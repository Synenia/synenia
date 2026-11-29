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

final class Flush_Rewrite_Rules extends Ability {

	public $name        = 'flush-rewrite-rules';
	public $label       = 'Flush rewrite rules';
	public $description = 'Regenerates permalink rules (fixes 404s after adding post types or changing slugs). hard=true also rewrites .htaccess.';
	public $category    = 'site';
	public $risk        = Risk::WRITE;
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'hard' => array( 'type' => 'boolean', 'default' => false ),
			)
		);
	}

	/** Without hard nothing is written to disk; with hard the server configuration is (see written_files()). */
	public function adds_php( Call $call ): ?bool {
		return empty( $call->input['hard'] ) ? false : null;
	}

	/** With hard, WordPress rewrites .htaccess (Apache) or web.config (IIS): server configuration, it asks. */
	public function written_files( Call $call ): array {
		return empty( $call->input['hard'] ) ? array() : array(
			'.htaccess'  => null,
			'web.config' => null,
		);
	}

	public function run( Call $call ) {
		return Site::flush_rewrite( $call->input );
	}
}
