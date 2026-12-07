<?php
/**
 * Something an ability changes: a file, a folder, an option, a post, a post meta key.
 */

namespace Synenia\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Target {

	/** @var string */
	public $type;

	/** @var string */
	public $id;

	public function __construct( string $type, string $id ) {
		$this->type = $type;
		$this->id   = $id;
	}

	public function key(): string {
		return $this->type . ':' . $this->id;
	}

	/** One meta key of a term (#119: the translations of the strings of Polylang). */
	public static function term_meta( int $term_id, string $key ): Target {
		return new self( 'term_meta', $term_id . '|' . $key );
	}

	/** @param string $absolute Real path. */
	public static function file( string $absolute ): Target {
		return new self( 'file', $absolute );
	}

	/** @param string $absolute Real path of a folder (a plugin, a theme). */
	public static function folder( string $absolute ): Target {
		return new self( 'folder', rtrim( $absolute, '/\\' ) );
	}

	public static function option( string $name ): Target {
		return new self( 'option', $name );
	}

	public static function post( int $id ): Target {
		return new self( 'post', (string) $id );
	}

	public static function post_meta( int $post_id, string $key ): Target {
		return new self( 'post_meta', $post_id . '|' . $key );
	}

	/** The autosave of one user for a post: the change of the AI to a published page (#177). */
	public static function autosave( int $post_id, int $user_id ): Target {
		return new self( 'autosave', $post_id . '|' . $user_id );
	}

	/** The terms of one taxonomy of a post (#116). */
	public static function post_terms( int $post_id, string $taxonomy ): Target {
		return new self( 'post_terms', $post_id . '|' . $taxonomy );
	}
}
