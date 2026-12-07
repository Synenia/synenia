<?php

namespace Synenia\Modules\Gutenberg\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Gutenberg\Block_Styles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Block_Style extends Ability {

	public $name        = 'set-block-style';
	public $label       = 'Set block style';
	public $description = 'Creates, changes or removes a block style variation (e.g. "card" for core/group): a theme.json file in styles/ of the active theme, which WordPress registers by itself. Blocks then use it with className "is-style-<name>" instead of repeating the same attributes; the owner changes its look in Appearance › Editor › Styles › Blocks. Changing or removing one changes every block that uses it: requires confirm=true. Written in a child theme, or in the theme itself when it gets no updates from outside (agent-context theme.updates none: a theme made for the site); the next update of any other theme deletes its files; on a network only by a super admin. Undoable from the journal.';
	public $category    = 'gutenberg';
	public $risk        = Risk::DESTRUCTIVE;
	public $frontend    = true;
	public $capability  = 'edit_theme_options';

	public function schema(): array {
		return Schema::object(
			array(
				'name'   => array( 'type' => 'string', 'description' => 'Slug, e.g. "card": the class becomes is-style-card.' ),
				'label'  => array( 'type' => 'string', 'description' => 'Name shown in the editor, e.g. "Card".' ),
				'blocks' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Blocks that can use it, e.g. ["core/group"].' ),
				'style'  => array( 'type' => 'object', 'description' => 'The look, as "styles" of theme.json: color, spacing, typography, border, shadow, dimensions, elements (e.g. elements.link.color.text), and css for what the groups cannot say: declarations of the block, then rules starting with & (the block), one level, e.g. "overflow: hidden; & img { border-radius: 12px; }". No url(, @ rules, comments or backslash escapes; at most 2000 characters.' ),
				'remove' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Delete the variation; blocks that use it keep the class but lose the look.' ),
			),
			array( 'name' )
		);
	}

	private static function file( array $input ): string {
		return Block_Styles::path( get_stylesheet_directory(), (string) ( $input['name'] ?? '' ) );
	}

	/** Checked before the confirmation: the theme can hold the file, the variation is well formed. */
	public function authorize( array $input ): ?\WP_Error {
		$why = Block_Styles::theme_refusal( ...Block_Styles::theme_state() );
		if ( null === $why && empty( $input['remove'] ) ) {
			$why = Block_Styles::refusal( (string) ( $input['name'] ?? '' ), (array) ( $input['blocks'] ?? array() ), (array) ( $input['style'] ?? array() ) );
			$file = self::file( $input );
			// Second round of #3: a file of the theme with the same name is not overwritten.
			if ( null === $why && file_exists( $file ) && ! Block_Styles::written_by_synenia( (string) file_get_contents( $file ), (string) $input['name'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$why = 'The theme already has a file styles/' . basename( $file ) . ' that Synenia did not write: choose another name, or change that variation in Appearance › Editor › Styles.';
			}
		}
		if ( null === $why && ! empty( $input['remove'] ) ) {
			$name = (string) ( $input['name'] ?? '' );
			$file = self::file( $input );
			// Reopened #3: the name is checked, and only a file Synenia wrote is deleted.
			if ( ! preg_match( '/^[a-z][a-z0-9-]{1,40}$/', $name ) || ! file_exists( $file ) || ! Block_Styles::written_by_synenia( (string) file_get_contents( $file ), $name ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$why = 'There is no variation "' . $name . '" written by Synenia in this theme: a variation of the theme is changed in Appearance › Editor › Styles, not removed from here.';
			}
		}
		return null !== $why ? new \WP_Error( 'synenia_block_style_refused', $why ) : parent::authorize( $input );
	}

	public function targets( Call $call ): array {
		return array( Target::file( self::file( $call->input ) ) );
	}

	public function run( Call $call ) {
		$input = $call->input;
		$file  = self::file( $input );
		$name  = (string) $input['name'];
		if ( ! empty( $input['remove'] ) ) {
			wp_delete_file( $file );
			return array( 'name' => $name, 'removed' => true, 'file' => $file );
		}
		$label = '' !== (string) ( $input['label'] ?? '' ) ? (string) $input['label'] : ucwords( str_replace( '-', ' ', $name ) );
		if ( ! is_dir( dirname( $file ) ) && ! wp_mkdir_p( dirname( $file ) ) ) {
			return new \WP_Error( 'synenia_write_failed', 'The folder styles/ of the theme cannot be created.' );
		}
		if ( false === file_put_contents( $file, Block_Styles::json( $name, $label, (array) $input['blocks'], (array) ( $input['style'] ?? array() ) ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new \WP_Error( 'synenia_write_failed', 'The file of the variation cannot be written.' );
		}
		return array(
			'name'   => $name,
			'class'  => 'is-style-' . $name,
			'blocks' => array_values( (array) $input['blocks'] ),
			'file'   => $file,
			'note'   => 'Use it with "className": "is-style-' . $name . '" on the block, and leave out the attributes the variation already sets.',
		);
	}
}
