<?php
/**
 * What the Elementor abilities change (studied on Elementor 4.3.6, MCP module).
 *
 * The abilities that work on one document save its elements and settings in the meta of the
 * post, or of the autosave of the user when there is one. Global variables are one meta of the
 * active kit. Global classes, default styles and components are separate posts created and
 * deleted by each call: Synenia lists those calls but cannot undo them. A media file uploaded
 * by upload-media is kept as created: undo moves it to the trash (#79).
 */

namespace Synenia\Modules\Elementor;

use Synenia\Journal\Target;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Catalog {

	/** Meta of a document that a save writes. Derived data (CSS, element cache) is rebuilt, not kept. */
	const DOCUMENT_META = array( '_elementor_data', '_elementor_page_settings', '_elementor_edit_mode', '_elementor_template_type', '_elementor_version', '_wp_page_template' );

	/** Abilities that change one document, named by post_id. */
	const DOCUMENT = array( 'build-composition', 'manage-elements', 'update-page-settings', 'publish-document' );

	/** Abilities that change something Synenia cannot put back. */
	const LISTED = array( 'create-page', 'manage-classes', 'reorder-classes', 'manage-default-styles', 'manage-component' );

	const VARIABLES_META = '_elementor_global_variables';

	/**
	 * The abilities to list as tools on the servers of Synenia, as the server of Elementor lists
	 * them: with their description and schema in sight, the AI does not have to look them up.
	 * The list of Elementor itself when it gives one; otherwise every elementor/… ability that
	 * is a tool. Only names that are registered abilities.
	 *
	 * @param string[]|null         $own        The tools of the server of Elementor, null when unknown.
	 * @param array<string, string> $registered Registered ability name => MCP type (tool, resource, prompt).
	 * @return string[]
	 */
	public static function tools( ?array $own, array $registered ): array {
		if ( null === $own || array() === $own ) {
			$own = array();
			foreach ( $registered as $name => $type ) {
				if ( 'tool' === $type && 0 === strpos( (string) $name, 'elementor/' ) ) {
					$own[] = (string) $name;
				}
			}
		}
		return array_values( array_unique( array_filter( $own, static fn( $name ) => is_string( $name ) && isset( $registered[ $name ] ) ) ) );
	}

	/** @return array<string, array{targets: callable|null, label: string, creates?: string[]}> */
	public static function observed(): array {
		$list = array();
		foreach ( self::DOCUMENT as $action ) {
			$list[ 'elementor/' . $action ] = array(
				'targets' => array( __CLASS__, 'document_targets' ),
				'label'   => 'the page: elements, settings, status',
			);
		}
		// #79: the media file it adds goes in the journal as created; undo moves it to the trash.
		$list['elementor/upload-media'] = array(
			'targets' => array( __CLASS__, 'no_targets' ),
			'label'   => 'the media file it uploads',
			'creates' => array( 'attachment' ),
		);
		$list['elementor/manage-global-variable'] = array(
			'targets' => array( __CLASS__, 'variables_targets' ),
			'label'   => 'the global variables of the kit',
		);
		foreach ( self::LISTED as $action ) {
			$list[ 'elementor/' . $action ] = array(
				'targets' => null,
				'label'   => '',
			);
		}
		return $list;
	}

	/**
	 * The post and its Elementor meta, plus the same meta on the autosave of the user: Elementor
	 * saves there when the user has one newer than the post.
	 *
	 * @return Target[]
	 */
	public static function document_targets( array $input ): array {
		$id = (int) ( $input['post_id'] ?? 0 );
		if ( $id <= 0 || ! get_post( $id ) ) {
			return array();
		}
		$autosave = wp_get_post_autosave( $id, (int) get_current_user_id() );
		return self::targets_of( $id, $autosave ? (int) $autosave->ID : 0 );
	}

	/**
	 * Pure.
	 *
	 * @return Target[]
	 */
	public static function targets_of( int $post_id, int $autosave_id ): array {
		$targets = array( Target::post( $post_id ) );
		foreach ( array_filter( array( $post_id, $autosave_id ) ) as $id ) {
			foreach ( self::DOCUMENT_META as $key ) {
				$targets[] = Target::post_meta( $id, $key );
			}
		}
		return $targets;
	}

	/** Nothing exists before the call: what it creates is added while it runs. @return Target[] */
	public static function no_targets( array $input = array() ): array {
		return array();
	}

	/** @return Target[] */
	public static function variables_targets( array $input = array() ): array {
		$kit = (int) get_option( 'elementor_active_kit' );
		return $kit > 0 ? array( Target::post_meta( $kit, self::VARIABLES_META ) ) : array();
	}

	/**
	 * After the journal puts back Elementor data (straight to the database): the CSS and the
	 * element cache Elementor built from the newer data are dropped, so it builds them again.
	 */
	public static function after_restore( string $type, string $id ): void {
		if ( 'post_meta' !== $type || false === strpos( $id, '|_elementor_' ) ) {
			return;
		}
		$post_id = (int) $id;
		delete_post_meta( $post_id, '_elementor_css' );
		delete_post_meta( $post_id, '_elementor_element_cache' );
		try {
			if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}
}
