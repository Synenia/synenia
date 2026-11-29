<?php

namespace Synenia\Modules\Seo\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Seo\Seo;
use Synenia\Modules\Yoast\Catalog as Yoast;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Set_Meta extends Ability {

	public $name        = 'seo-set-meta';
	public $label       = 'Set SEO meta';
	public $description = 'Sets SEO title, meta description, focus keyword, canonical URL and/or noindex of a post or page in the active SEO plugin (Rank Math or Yoast). Only the fields you pass change. An empty string clears a field; template variables (%title%, %%sitename%%) are kept. noindex false sets an explicit index. Undoable from the journal.';
	public $category    = 'seo';
	public $risk        = Risk::WRITE;
	public $capability  = 'edit_posts';
	public $post_field  = 'post_id';

	public function schema(): array {
		return Schema::object(
			array(
				'post_id'       => array( 'type' => 'integer', 'minimum' => 1 ),
				'title'         => array( 'type' => 'string' ),
				'description'   => array( 'type' => 'string' ),
				'focus_keyword' => array( 'type' => 'string' ),
				'canonical'     => array( 'type' => 'string' ),
				'noindex'       => array( 'type' => 'boolean' ),
			),
			array( 'post_id' )
		);
	}

	/** Only the meta of the fields passed. */
	public function targets( Call $call ): array {
		$provider = Seo::provider();
		if ( ! $provider ) {
			return array();
		}
		$targets = array();
		foreach ( Seo::FIELDS[ $provider ] as $field => $key ) {
			if ( array_key_exists( $field, $call->input ) ) {
				$targets[] = Target::post_meta( (int) $call->input['post_id'], $key );
			}
		}
		return $targets;
	}

	public function run( Call $call ) {
		$provider = Seo::provider();
		$post_id  = (int) $call->input['post_id'];
		if ( ! $provider ) {
			return new \WP_Error( 'synenia_no_seo_plugin', 'No supported SEO plugin (Rank Math or Yoast) is active on this site.' );
		}
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'synenia_post_not_found', 'Post not found: ' . $post_id );
		}
		$canonical = trim( (string) ( $call->input['canonical'] ?? '' ) );
		if ( '' !== $canonical && ( ! preg_match( '#^https?://#i', $canonical ) || '' === esc_url_raw( $canonical, array( 'http', 'https' ) ) ) ) {
			return new \WP_Error( 'synenia_invalid_canonical', 'The canonical must be a full http(s) URL; nothing was changed. Pass an empty string to clear it.' );
		}
		foreach ( Seo::FIELDS[ $provider ] as $field => $key ) {
			if ( ! array_key_exists( $field, $call->input ) ) {
				continue;
			}
			if ( 'noindex' === $field ) {
				$value = 'rank-math' === $provider
					? Seo::robots( get_post_meta( $post_id, $key, true ), (bool) $call->input['noindex'] )
					: Seo::yoast_noindex( (bool) $call->input['noindex'] );
			} elseif ( 'canonical' === $field ) {
				$value = esc_url_raw( (string) $call->input['canonical'], array( 'http', 'https' ) );
			} else {
				$value = Seo::clean( $provider, (string) $call->input[ $field ] );
			}
			if ( '' === $value || array() === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				// update_post_meta unslashes: slash first, so backslashes in titles survive.
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}
		if ( 'yoast' === $provider ) {
			Yoast::rebuild_post( $post_id );
		}
		return Seo::read( $provider, $post_id );
	}

	/** Read back: every field passed must now hold the value asked for. */
	public function verify( Call $call, Result $result ): ?\WP_Error {
		if ( ! is_array( $result->data ) ) {
			return null;
		}
		$provider = (string) ( $result->data['provider'] ?? '' );
		foreach ( array( 'title', 'description', 'focus_keyword' ) as $field ) {
			if ( array_key_exists( $field, $call->input ) && Seo::clean( $provider, (string) $call->input[ $field ] ) !== $result->data[ $field ] ) {
				return new \WP_Error( 'synenia_verify_failed', 'The ' . $field . ' was not saved as written.' );
			}
		}
		if ( array_key_exists( 'noindex', $call->input ) && (bool) $call->input['noindex'] !== $result->data['noindex'] ) {
			return new \WP_Error( 'synenia_verify_failed', 'noindex was not saved as asked.' );
		}
		return null;
	}
}
