<?php

namespace Synenia\Modules\Site\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Journal\Target;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Site\Site;
use Synenia\Modules\Site\Updates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Update_Theme extends Ability {

	public $name        = 'update-theme';
	public $label       = 'Update theme';
	public $description = 'Updates an installed theme to the available version. Synenia keeps a copy of the current folder, checks the site before and after, and puts the old version back if the site breaks. Undo restores the files only: database changes made by the new version stay. Changes made directly inside a parent theme are lost: check for them first. Requires confirm=true.';
	public $category    = 'site';
	public $risk        = Risk::DESTRUCTIVE;
	public $health      = 'always';
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'theme'           => array(
					'type'        => 'string',
					'description' => 'Theme folder (stylesheet), e.g. "astra".',
				),
				'allow_no_backup' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Update even when Synenia cannot keep a copy of the folder (too large): there is then no way back.',
				),
			),
			array( 'theme' )
		);
	}

	public function targets( Call $call ): array {
		$stylesheet = (string) ( $call->input['theme'] ?? '' );
		if ( '' === $stylesheet || ! wp_get_theme( $stylesheet )->exists() ) {
			return array();
		}
		return array( Target::folder( Updates::theme_folder( $stylesheet ) ) );
	}

	public function plan( Call $call ) {
		return Updates::plan( 'theme', (string) ( $call->input['theme'] ?? '' ), ! empty( $call->input['allow_no_backup'] ) );
	}

	public function verify( Call $call, Result $result ): ?\WP_Error {
		$data = (array) $result->data;
		$now  = Updates::installed_version( 'theme', (string) ( $data['theme'] ?? '' ) );
		if ( $now !== (string) ( $data['to'] ?? '' ) ) {
			return new \WP_Error( 'synenia_verify_failed', 'After the update the theme is at version ' . ( '' === $now ? '(unreadable)' : $now ) . ', not ' . ( $data['to'] ?? '?' ) . '.' );
		}
		return null;
	}

	public function run( Call $call ) {
		return Updates::update_theme( $call->input );
	}
}
