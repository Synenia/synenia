<?php

namespace Synenia\Modules\Polylang\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Polylang\Polylang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Link_Translations extends Ability {

	public $name        = 'polylang-link-translations';
	public $label       = 'Polylang: link translations';
	public $description = 'Links pages or posts as translations of each other: translations is language => id, e.g. {"it": 12, "en": 381}. Each content must already be in that language (set_language true sets it). The answer gives the links before: to undo, call again with them. Not in the change journal.';
	public $category    = 'polylang';
	public $risk        = Risk::WRITE;
	public $capability  = 'edit_posts';

	public function schema(): array {
		return Schema::object(
			array(
				'translations' => array(
					'type'                 => 'object',
					'additionalProperties' => array( 'type' => 'integer', 'minimum' => 1 ),
					'description'          => 'Language slug => post id.',
				),
				'set_language' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Set the language of each content to its key first.' ),
			),
			array( 'translations' )
		);
	}

	/** Each content editable by the user, before a confirmation is asked. */
	public function authorize( array $input ): ?\WP_Error {
		$refused = parent::authorize( $input );
		if ( $refused ) {
			return $refused;
		}
		foreach ( (array) ( $input['translations'] ?? array() ) as $id ) {
			if ( ! current_user_can( 'edit_post', (int) $id ) ) {
				return new \WP_Error( 'synenia_role', 'You may not edit the content ' . (int) $id . '.' );
			}
		}
		return null;
	}

	public function run( Call $call ) {
		$map = array();
		foreach ( (array) $call->input['translations'] as $slug => $id ) {
			if ( ! Polylang::language( (string) $slug ) ) {
				return new \WP_Error( 'synenia_bad_input', 'No language ' . $slug . '. Languages: ' . Polylang::slugs() . '.' );
			}
			if ( ! get_post( (int) $id ) ) {
				return new \WP_Error( 'synenia_bad_input', 'No content ' . (int) $id . '.' );
			}
			$now = pll_get_post_language( (int) $id );
			if ( $now !== $slug && empty( $call->input['set_language'] ) ) {
				return new \WP_Error( 'synenia_bad_input', 'The content ' . (int) $id . ' is in ' . ( $now ? $now : 'no language' ) . ', not ' . $slug . ': pass set_language true to set it.' );
			}
			$map[ (string) $slug ] = (int) $id;
		}
		$before = array();
		foreach ( $map as $id ) {
			$before[ $id ] = (object) pll_get_post_translations( $id );
		}
		if ( ! empty( $call->input['set_language'] ) ) {
			foreach ( $map as $slug => $id ) {
				pll_set_post_language( $id, $slug );
			}
		}
		pll_save_post_translations( $map );
		return array(
			'linked' => (object) pll_get_post_translations( (int) reset( $map ) ),
			'before' => (object) $before,
		);
	}
}
