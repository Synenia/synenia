<?php

namespace Synenia\Modules\Polylang\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Polylang\Polylang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_String extends Ability {

	public $name        = 'polylang-set-string';
	public $label       = 'Polylang: translate a string';
	public $description = 'Sets the translation of one string in one language (Languages › Translations), for example the tagline in English: name blogname or blogdescription, or the original text in original. An empty translation removes it (the original shows). In the change journal: synenia/undo-change puts it back.';
	public $category    = 'polylang';
	public $risk        = Risk::WRITE;
	public $capability  = 'manage_options';
	public $frontend    = true;
	public $aliases     = array( 'language' => 'lang' );

	public function schema(): array {
		return Schema::object(
			array(
				'lang'        => array( 'type' => 'string', 'description' => 'The language of the translation (slug, e.g. "en").' ),
				'name'        => array( 'type' => 'string', 'description' => 'A registered string by name: blogname (title), blogdescription (tagline), or a name from polylang-get-strings.' ),
				'original'    => array( 'type' => 'string', 'description' => 'Or the original text itself.' ),
				'translation' => array( 'type' => 'string', 'description' => 'The translation; empty removes it.' ),
			),
			array( 'lang', 'translation' )
		);
	}

	/** The original text the input names, or a WP_Error. */
	private static function original( array $input ) {
		if ( isset( $input['original'] ) && '' !== (string) $input['original'] ) {
			return (string) $input['original'];
		}
		$name = (string) ( $input['name'] ?? '' );
		$all  = Polylang::registered();
		if ( '' === $name || ! isset( $all[ $name ] ) ) {
			return new \WP_Error( 'synenia_bad_input', 'Pass name (blogname, blogdescription or a name from synenia/polylang-get-strings) or the original text.' );
		}
		if ( '' === trim( $all[ $name ]['string'] ) ) {
			return new \WP_Error( 'synenia_bad_input', $name . ' is empty in the default language: there is nothing to translate. Set it first (synenia/update-site-identity for the title and the tagline).' );
		}
		return $all[ $name ]['string'];
	}

	public function targets( Call $call ): array {
		$lang = Polylang::language( (string) ( $call->input['lang'] ?? '' ) );
		return $lang ? array( Target::term_meta( (int) $lang->term_id, Polylang::STRINGS_META ) ) : array();
	}

	public function plan( Call $call ) {
		$lang = Polylang::language( (string) ( $call->input['lang'] ?? '' ) );
		$orig = self::original( $call->input );
		if ( ! $lang ) {
			return array( 'would_fail' => 'No language ' . (string) ( $call->input['lang'] ?? '' ) . '. Languages: ' . Polylang::slugs() . '.' );
		}
		if ( is_wp_error( $orig ) ) {
			return array( 'would_fail' => $orig->get_error_message() );
		}
		$now = Polylang::as_map( get_term_meta( (int) $lang->term_id, Polylang::STRINGS_META, true ) );
		return array(
			'lang'     => $lang->slug,
			'original' => $orig,
			'before'   => $now[ $orig ] ?? '',
			'after'    => (string) ( $call->input['translation'] ?? '' ),
		);
	}

	public function run( Call $call ) {
		$lang = Polylang::language( (string) ( $call->input['lang'] ?? '' ) );
		if ( ! $lang ) {
			return new \WP_Error( 'synenia_bad_input', 'No language ' . (string) ( $call->input['lang'] ?? '' ) . '. Languages: ' . Polylang::slugs() . '.' );
		}
		$orig = self::original( $call->input );
		if ( is_wp_error( $orig ) ) {
			return $orig;
		}
		$meta   = get_term_meta( (int) $lang->term_id, Polylang::STRINGS_META, true );
		$before = Polylang::as_map( $meta )[ $orig ] ?? '';
		update_term_meta( (int) $lang->term_id, Polylang::STRINGS_META, wp_slash( Polylang::with_translation( $meta, $orig, (string) $call->input['translation'] ) ) );
		Polylang::clear_cache();
		return array(
			'lang'     => (string) $lang->slug,
			'original' => $orig,
			'before'   => $before,
			'after'    => (string) $call->input['translation'],
			'next'     => 'Check with synenia/render-page on the home of that language: ' . ( function_exists( 'pll_home_url' ) ? pll_home_url( (string) $lang->slug ) : '' ),
		);
	}
}
