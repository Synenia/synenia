<?php

namespace Synenia\Modules\Rank_Math\Abilities;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Two settings of Rank Math often needed (#122): the default image for social previews, the author archives. */
final class Set_Defaults extends Ability {

	const OPTION = 'rank-math-options-titles';

	public $name        = 'rank-math-set-defaults';
	public $label       = 'Rank Math: default social image and author archives';
	public $description = 'Sets two settings of Rank Math (Titles & Meta): og_image_id, the image of the media library used in social previews (og:image) when a page has none (0 removes it); author_archives false to turn the author archives off (a site with one author: they repeat the blog and Rank Math sends them to the home). Undoable from the journal.';
	public $category    = 'rank-math';
	public $risk        = Risk::WRITE;
	public $frontend    = true;

	public function schema(): array {
		return Schema::object(
			array(
				'og_image_id'     => array( 'type' => 'integer', 'minimum' => 0 ),
				'author_archives' => array( 'type' => 'boolean' ),
			)
		);
	}

	public function targets( Call $call ): array {
		return array( Target::option( self::OPTION ) );
	}

	/**
	 * The options of Titles & Meta with the change. Pure.
	 *
	 * @param array       $now   The option now.
	 * @param string|null $url   Address of the image (null: not changed; '' removes it).
	 */
	public static function changed( array $now, ?int $image_id, ?string $url, ?bool $authors ): array {
		if ( null !== $image_id ) {
			if ( $image_id > 0 ) {
				$now['open_graph_image']    = (string) $url;
				$now['open_graph_image_id'] = $image_id;
			} else {
				unset( $now['open_graph_image'], $now['open_graph_image_id'] );
			}
		}
		if ( null !== $authors ) {
			$now['disable_author_archives'] = $authors ? 'off' : 'on';
		}
		return $now;
	}

	public function run( Call $call ) {
		$in    = $call->input;
		$image = array_key_exists( 'og_image_id', $in ) ? (int) $in['og_image_id'] : null;
		if ( null !== $image && $image > 0 && ! wp_attachment_is_image( $image ) ) {
			return new \WP_Error( 'synenia_bad_input', 'og_image_id: ' . $image . ' is not an image of the media library.' );
		}
		if ( null === $image && ! array_key_exists( 'author_archives', $in ) ) {
			return new \WP_Error( 'synenia_nothing_to_update', 'Pass og_image_id or author_archives.' );
		}
		$url  = null !== $image && $image > 0 ? (string) wp_get_attachment_url( $image ) : null;
		$now  = (array) get_option( self::OPTION, array() );
		$next = self::changed( $now, $image, $url, array_key_exists( 'author_archives', $in ) ? (bool) $in['author_archives'] : null );
		update_option( self::OPTION, $next );
		if ( function_exists( 'rank_math' ) && isset( rank_math()->settings ) ) {
			rank_math()->settings->reset();
		}
		return array(
			'og_image'        => $next['open_graph_image'] ?? '',
			'author_archives' => 'on' !== ( $next['disable_author_archives'] ?? 'off' ),
			'next'            => 'Check a page without an image of its own with synenia/render-page (og:image), and an author address when the archives are off.',
		);
	}
}
