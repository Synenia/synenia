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

final class Get_Strings extends Ability {

	public $name        = 'polylang-get-strings';
	public $label       = 'Polylang: strings';
	public $description = 'The strings translated with Polylang (Languages › Translations): for each registered string (title, tagline, the strings of themes and plugins) its text and its translation in each language, or only those of one language; search filters by text. Read only.';
	public $category    = 'polylang';
	public $risk        = Risk::READ;
	public $capability  = 'manage_options';

	public function schema(): array {
		return Schema::object(
			array(
				'lang'   => array( 'type' => 'string', 'description' => 'Only this language (slug).' ),
				'search' => array( 'type' => 'string', 'description' => 'Only strings that contain this text.' ),
			)
		);
	}

	public function run( Call $call ) {
		$only   = (string) ( $call->input['lang'] ?? '' );
		$search = (string) ( $call->input['search'] ?? '' );
		$maps   = array();
		foreach ( Polylang::languages() as $lang ) {
			if ( '' === $only || $only === $lang->slug ) {
				$maps[ (string) $lang->slug ] = Polylang::as_map( get_term_meta( (int) $lang->term_id, Polylang::STRINGS_META, true ) );
			}
		}
		if ( '' !== $only && ! $maps ) {
			return new \WP_Error( 'synenia_bad_input', 'No language ' . $only . '. Languages: ' . Polylang::slugs() . '.' );
		}
		$out = array();
		foreach ( Polylang::registered() as $name => $one ) {
			if ( '' !== $search && false === stripos( $one['string'], $search ) ) {
				continue;
			}
			$row = array( 'name' => $name, 'string' => $one['string'], 'context' => $one['context'], 'translations' => array() );
			foreach ( $maps as $slug => $map ) {
				$row['translations'][ $slug ] = $map[ $one['string'] ] ?? '';
			}
			$out[] = $row;
		}
		return array(
			'strings' => array_slice( $out, 0, 200 ),
			'note'    => 'An empty translation shows the original. The strings of widgets and of some plugins are listed only when Polylang lists them on this request: polylang-set-string takes any original text.',
		);
	}
}
