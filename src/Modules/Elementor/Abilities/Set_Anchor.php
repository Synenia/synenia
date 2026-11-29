<?php

namespace Synenia\Modules\Elementor\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Elementor\Anchor;
use Synenia\Modules\Elementor\Catalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Anchor extends Ability {

	public $name        = 'elementor-set-anchor';
	public $label       = 'Elementor: set the anchor of an element';
	public $description = 'Gives an element of an Elementor page the id a link jumps to (anchor, CSS ID), e.g. "contacts" for a button that links to #contacts. The tools of Elementor cannot set it: an id passed to them is dropped. Pass an empty anchor to remove it. The element ids are in elementor/get-page-structure. The change is kept in the journal: to undo it, undo every id listed in change.ids.';
	public $category    = 'elementor';
	public $risk        = Risk::WRITE;
	public $capability  = 'edit_posts';
	public $post_field  = 'post_id';

	public function schema(): array {
		return Schema::object(
			array(
				'post_id'    => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'element_id' => array(
					'type'        => 'string',
					'description' => 'Id of the element, as elementor/get-page-structure gives it.',
				),
				'anchor'     => array(
					'type'        => 'string',
					'description' => 'Letters, digits, "-" and "_", starting with a letter, without "#". Empty removes the anchor.',
				),
			),
			array( 'post_id', 'element_id', 'anchor' )
		);
	}

	public function targets( Call $call ): array {
		return Catalog::document_targets( $call->input );
	}

	public function run( Call $call ) {
		$anchor = Anchor::clean( (string) $call->input['anchor'] );
		if ( null === $anchor ) {
			return new \WP_Error( 'synenia_bad_input', 'An anchor is made of letters, digits, "-" and "_", starts with a letter and has no "#" or spaces.' );
		}
		$result = Anchor::set( (int) $call->input['post_id'], (string) $call->input['element_id'], $anchor );
		if ( is_array( $result ) && ! empty( $result['also_on'] ) ) {
			$call->warnings[] = 'The same anchor is on other elements of this page (' . implode( ', ', $result['also_on'] ) . '): a link jumps to the first one only.';
		}
		return $result;
	}
}
