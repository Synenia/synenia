<?php
/**
 * Site level of a block theme: global styles, templates and template parts.
 */

namespace Synenia\Modules\Gutenberg;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site {

	const TEMPLATE_ROUTES = array(
		'template'      => '/wp/v2/templates',
		'template-part' => '/wp/v2/template-parts',
	);

	/** Id of the post that holds the user's global styles. */
	public static function user_styles_id(): int {
		return (int) \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
	}

	public static function template_route( string $type ): string {
		return self::TEMPLATE_ROUTES[ $type ] ?? self::TEMPLATE_ROUTES['template'];
	}

	public static function template_type_schema(): array {
		return array( 'type' => 'string', 'enum' => array_keys( self::TEMPLATE_ROUTES ), 'default' => 'template' );
	}

	/** Post id of a customized template (0 when it still comes from the theme file). */
	public static function template_post_id( string $id, string $type ): int {
		$template = get_block_template( $id, 'template-part' === $type ? 'wp_template_part' : 'wp_template' );
		return $template && ! empty( $template->wp_id ) ? (int) $template->wp_id : 0;
	}

	public static function shape_template( array $item, bool $with_content = false ): array {
		$out = array(
			'id'             => $item['id'],
			'slug'           => $item['slug'] ?? '',
			'title'          => $item['title']['raw'] ?? ( $item['title']['rendered'] ?? '' ),
			'source'         => $item['source'] ?? '',
			'area'           => $item['area'] ?? null,
			'has_theme_file' => $item['has_theme_file'] ?? null,
			'customized'     => 'custom' === ( $item['source'] ?? '' ),
		);
		if ( $with_content ) {
			$out['content'] = $item['content']['raw'] ?? '';
		}
		return $out;
	}
}
