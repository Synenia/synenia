<?php
/**
 * Routine Migration guard (Base): before an update, a plugin activation, a deletion of a plugin or
 * theme or snippets switched on or off (the tools that ask for the site check on every call,
 * activate-plugin and activate-theme: a theme can create tables in its activation hooks) it notes the tables of the site
 * (a fingerprint of the names and types of their columns) and the version options (the ones that
 * end in "db_version" or "_version"), after it compares and says what changed. Undo puts the files
 * back, not the tables: a database that changed needs a backup of the database to go back. It
 * never undoes anything and never turns a success into an error.
 */

namespace Synenia\Kernel\Routines;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Migration_Guard extends Base_Routine {

	const ID = 'migration-guard';

	/** The most facts listed, and the most version options read. */
	const MAX_FACTS    = 10;
	const MAX_VERSIONS = 200;

	/** The most letters of a version value shown in a fact. */
	const MAX_VALUE = 40;

	/** Code of the exception for a structure that cannot be read (information_schema empty). */
	const UNREADABLE = 1;

	/** @var callable fn(): array{tables: array<string,string>, versions: array<string,string>} */
	private $snapshot;

	/** @var object|null The database ($wpdb) the default snapshot reads; tests pass a fake. */
	private $db;

	/** @var callable fn(): bool Whether the tables of the subsites are left out (the main site of a network). */
	private $skip_subsites;

	/**
	 * @param callable|null $snapshot Reads the tables and versions (tests pass their own).
	 * @param object|null   $db       The database object of the default snapshot ($wpdb if null).
	 * @param callable|null $subsites Whether to leave out the tables of the subsites (tests pass their own).
	 */
	public function __construct( ?callable $snapshot = null, ?object $db = null, ?callable $subsites = null ) {
		$this->db            = $db;
		$this->skip_subsites = $subsites ?? static fn(): bool => is_multisite() && is_main_site();
		$this->snapshot = $snapshot ?? array( $this, 'read' );
	}

	public function id(): string {
		return self::ID;
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'journal',
				'phase'   => 'before',
				'does'    => array(
					__( 'Notes the tables of the site (the names and types of their columns) and the version options that end in "db_version" or "_version".', 'synenia' ),
				),
				'effect'  => 'observes',
				'options' => array(),
			),
			array(
				'node'    => 'journal',
				'phase'   => 'after',
				'does'    => array(
					__( 'Reads the same again and compares, also when the tool failed: an update can migrate the database before it fails.', 'synenia' ),
					__( 'A table created, removed or changed and a version that moved are listed, and the AI is told to warn the user.', 'synenia' ),
				),
				'effect'  => 'observes',
				'options' => array(),
			),
		);
	}

	public function info(): array {
		return array(
			'label' => __( 'Migration guard', 'synenia' ),
			'icon'  => 'database',
			'what'  => __( 'Notes the database tables and versions before an update, a plugin activation, a deletion of a plugin or theme or snippets switched on or off, and says when they changed.', 'synenia' ),
			'limit' => __( 'Undo puts the files back, not the tables: when the database changed, going back to the previous version needs a backup of the database.', 'synenia' ),
		);
	}

	/**
	 * Updates and deletions (the tools that ask for the site check on every call) and plugin
	 * activations: an activation hook is where a plugin creates its tables.
	 */
	public function runs_for( Ability $ability ): string {
		return self::watches( $ability ) ? 'always' : '';
	}

	private static function watches( Ability $ability ): bool {
		return 'always' === $ability->health || in_array( $ability->name, array( 'activate-plugin', 'activate-theme' ), true );
	}

	public function before( Call $call, string $node ): ?Result {
		if ( ! self::watches( $call->definition ) ) {
			$call->routine( self::ID, 'skipped', 'not an update, an activation, a deletion of a plugin or theme or snippets switched on or off' );
			return null;
		}
		try {
			$call->context['migration_before'] = ( $this->snapshot )();
		} catch ( \Throwable $e ) {
			$call->routine( self::ID, 'skipped', self::UNREADABLE === $e->getCode() ? 'cannot read the database structure here' : 'could not read the database' );
			return null;
		}
		$count = count( $call->context['migration_before']['tables'] );
		$call->routine( self::ID, 'ran', 'noted ' . $count . ( 1 === $count ? ' table' : ' tables' ) . ' and the versions' );
		return null;
	}

	public function after( Call $call, Result $result, string $node ): Result {
		$before = $call->context['migration_before'] ?? null;
		if ( ! is_array( $before ) ) {
			$call->routine( self::ID, 'skipped', 'nothing noted before' );
			return $result;
		}
		try {
			$now = ( $this->snapshot )();
		} catch ( \Throwable $e ) {
			$call->routine( self::ID, 'skipped', self::UNREADABLE === $e->getCode() ? 'cannot read the database structure here' : 'could not read the database' );
			return $result;
		}
		$found = array();
		$old   = (array) $before['tables'];
		$new   = (array) $now['tables'];
		foreach ( array_diff_key( $new, $old ) as $name => $unused ) {
			$found[] = array( 'Table created', (string) $name );
		}
		foreach ( array_diff_key( $old, $new ) as $name => $unused ) {
			$found[] = array( 'Table removed', (string) $name );
		}
		foreach ( $new as $name => $hash ) {
			if ( isset( $old[ $name ] ) && $old[ $name ] !== $hash ) {
				$found[] = array( 'Table changed', (string) $name );
			}
		}
		$old_v = (array) $before['versions'];
		$new_v = (array) $now['versions'];
		foreach ( $new_v as $name => $value ) {
			if ( isset( $old_v[ $name ] ) && (string) $old_v[ $name ] !== (string) $value ) {
				$found[] = array( 'Version', $name . ': ' . self::value( $old_v[ $name ] ) . ' → ' . self::value( $value ) );
			}
		}
		foreach ( array_diff_key( $new_v, $old_v ) as $name => $value ) {
			$found[] = array( 'Version', $name . ': (none) → ' . self::value( $value ) );
		}
		foreach ( array_diff_key( $old_v, $new_v ) as $name => $value ) {
			$found[] = array( 'Version', $name . ': ' . self::value( $value ) . ' → (none)' );
		}

		// A table that changed or a "db_version" that moved is worth a warning; a plain version stamp (a plugin that
		// bumps "elementor_version" on every update) is only noted.
		$major  = array_values( array_filter( $found, static fn( array $f ): bool => 'Version' !== $f[0] || self::is_db_version( $f[1] ) ) );
		$stamps = count( $found ) - count( $major );
		$found  = array_merge( $major, array_values( array_filter( $found, static fn( array $f ): bool => 'Version' === $f[0] && ! self::is_db_version( $f[1] ) ) ) );
		$count  = count( $found );
		$facts  = array_slice( $found, 0, self::MAX_FACTS );
		if ( $count > self::MAX_FACTS ) {
			$facts[] = array( 'More', 'and ' . ( $count - self::MAX_FACTS ) . ' more' );
		}
		$summary = $major ? 'database changed: ' . count( $major ) : 'database unchanged';
		if ( $stamps ) {
			$summary .= ' · ' . $stamps . ( 1 === $stamps ? ' version stamp moved' : ' version stamps moved' );
		}
		$call->routine( self::ID, 'ran', $summary, $facts );
		if ( $major ) {
			$first              = implode( '; ', array_map( static fn( array $f ): string => $f[0] . ' ' . $f[1], array_slice( $major, 0, 3 ) ) );
			$result->warnings[] = 'This change modified the database (' . $first . '). Undo puts the files back, not the tables: to go back use a backup of the database.';
		}
		return $result;
	}

	/** A version value as it goes in a fact: MAX_VALUE letters at most (an option can hold a JSON or a hash). */
	private static function value( $value ): string {
		$value = (string) $value;
		return mb_strlen( $value, 'UTF-8' ) > self::MAX_VALUE ? mb_substr( $value, 0, self::MAX_VALUE, 'UTF-8' ) . '…' : $value;
	}

	/** Whether the fact text of a Version fact is about an option ending in "db_version". */
	private static function is_db_version( string $text ): bool {
		return (bool) preg_match( '/db_version: /', $text );
	}

	/**
	 * The tables with the prefix of the site (a fingerprint of the names and types of their columns,
	 * in order) and the version options: one query on each.
	 *
	 * @return array{tables: array<string,string>, versions: array<string,string>}
	 * @throws \RuntimeException When information_schema gives nothing for a site that has tables.
	 */
	public function read(): array {
		global $wpdb;
		$db = $this->db ?? $wpdb;

		// On the main site of a network the tables of the subsites (prefix, number, _) are left out
		// by the query itself: hundreds of subsites would send all their columns.
		$subsites = ( $this->skip_subsites )();
		$sql      = 'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, COLUMN_TYPE AS column_type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s'
			. ( $subsites ? ' AND TABLE_NAME NOT REGEXP %s' : '' )
			. ' ORDER BY TABLE_NAME, ORDINAL_POSITION';
		$args     = array( $db->esc_like( $db->prefix ) . '%' );
		if ( $subsites ) {
			$args[] = '^' . preg_quote( $db->prefix ) . '[0-9]+_';
		}
		$rows = $db->get_results( $db->prepare( $sql, ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		if ( ! is_array( $rows ) || ! $rows ) {
			throw new \RuntimeException( 'information_schema gave no table', self::UNREADABLE ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a fixed message and a numeric code, never printed.
		}
		$skip  = $subsites ? '/^' . preg_quote( $db->prefix, '/' ) . '[0-9]+_/' : null;
		$lines = array();
		foreach ( $rows as $row ) {
			if ( null !== $skip && preg_match( $skip, (string) $row['table_name'] ) ) {
				continue;
			}
			$lines[ (string) $row['table_name'] ][] = $row['column_name'] . ' ' . $row['column_type'];
		}
		$tables = array();
		foreach ( $lines as $name => $columns ) {
			$tables[ $name ] = md5( implode( "\n", $columns ) );
		}

		$options = $db->get_results(
			$db->prepare(
				'SELECT option_name, option_value FROM ' . ( $db->options ?? $db->prefix . 'options' ) . ' WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s ORDER BY option_name LIMIT ' . self::MAX_VERSIONS,
				'%\_version',
				$db->esc_like( '_transient' ) . '%',
				$db->esc_like( '_site_transient' ) . '%'
			),
			ARRAY_A
		);
		$versions = array();
		foreach ( (array) $options as $row ) {
			$name = (string) $row['option_name'];
			// Synenia's own version options change when Synenia itself updates: not news.
			if ( 0 === strpos( $name, 'synenia_' ) ) {
				continue;
			}
			$versions[ $name ] = (string) $row['option_value'];
		}
		return array(
			'tables'   => $tables,
			'versions' => $versions,
		);
	}
}
