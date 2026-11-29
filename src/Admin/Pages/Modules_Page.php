<?php
/**
 * Modules (main page): integrations and core modules, with switches; "Interfaces" lists the
 * abilities of one module, each with its own switch.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\Admin;
use Synenia\Admin\Layout;
use Synenia\Admin\View;
use Synenia\Bridge\Wrapped_Ability;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Levels;
use Synenia\Modules\Module;
use Synenia\Modules\Observing;
use Synenia\Plugin;
use Synenia\Policy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Modules_Page {

	public static function render(): void {
		Layout::open( __( 'Modules', 'synenia' ) );
		$id      = isset( $_GET['module'] ) ? sanitize_key( wp_unslash( $_GET['module'] ) ) : ''; // phpcs:ignore
		$modules = self::modules();
		if ( '' !== $id && isset( $modules[ $id ] ) ) {
			self::interfaces( $modules[ $id ] );
		} else {
			self::grid( $modules );
		}
		Layout::close();
	}

	/** @return Module[] Switchable modules, keyed by id (locked ones are Synenia itself). */
	public static function modules(): array {
		$list = array();
		foreach ( Plugin::registry()->all_modules() as $module ) {
			if ( ! $module->locked() ) {
				$list[ $module->id() ] = $module;
			}
		}
		return $list;
	}

	/** Pro when the table says so for the module, for its journal of another plugin or for one of its abilities, Base otherwise. */
	public static function level( Module $module ): string {
		if ( Levels::PRO === Levels::of( 'module:' . $module->id() ) ) {
			return Levels::PRO;
		}
		// Keeping the changes of another plugin in the journal is "plugin-journal".
		if ( self::watches( $module ) && Levels::PRO === Levels::of( 'plugin-journal' ) ) {
			return Levels::PRO;
		}
		foreach ( $module->abilities() as $ability ) {
			if ( Levels::PRO === Levels::of( 'ability:' . $ability->full_name() ) ) {
				return Levels::PRO;
			}
		}
		return Levels::BASE;
	}

	/** Whether this site cannot use the module as a whole (see locked_in()). */
	private static function module_locked( Module $module ): bool {
		return self::locked_in( $module, array( Levels::class, 'allows' ) );
	}

	/**
	 * Whether the module is locked as a whole: its module: row, or plugin-journal for a module
	 * that only watches its plugin (it has nothing else). An ability that is Pro locks only that
	 * ability, as the registry hides only that one. Pure.
	 *
	 * @param callable(string): bool $allows Whether the site can use a feature of the table.
	 */
	public static function locked_in( Module $module, callable $allows ): bool {
		if ( ! $allows( 'module:' . $module->id() ) ) {
			return true;
		}
		return self::watches( $module ) && array() === $module->abilities() && ! $allows( 'plugin-journal' );
	}

	/** Whether the module watches the abilities of its plugin instead of adding its own. */
	public static function watches( Module $module ): bool {
		return $module instanceof Observing && array() !== $module->observed();
	}

	private static function grid( array $modules ): void {
		$integrations = array_filter( $modules, static fn( Module $m ) => 'integration' === $m->kind() );
		$core         = array_filter( $modules, static fn( Module $m ) => 'integration' !== $m->kind() );

		echo '<div class="synenia-section">' . esc_html__( 'Integrations', 'synenia' ) . '</div>';
		if ( ! $integrations ) {
			echo '<div class="synenia-card synenia-muted">' . esc_html__( 'No supported plugin found on this site yet.', 'synenia' ) . '</div>';
		} else {
			self::cards( $integrations );
		}
		echo '<div class="synenia-section">' . esc_html__( 'Core', 'synenia' ) . '</div>';
		self::cards( $core );
	}

	private static function cards( array $modules ): void {
		$off       = Settings::get( 'disabled_modules' );
		$disabled  = Settings::get( 'disabled_abilities' );
		echo '<div class="synenia-grid">';
		foreach ( $modules as $module ) {
			$tier      = self::level( $module );
			$on        = ! in_array( $module->id(), $off, true );
			$abilities = $module->abilities();
			$open      = count( array_filter( $abilities, static fn( Ability $a ) => ! in_array( $a->full_name(), $disabled, true ) && Levels::allows( 'ability:' . $a->full_name() ) ) );
			$locked_by_key = self::module_locked( $module );
			echo '<div class="synenia-card synenia-module' . ( $on && ! $locked_by_key ? '' : ' is-off' ) . '">';
			echo '<div class="synenia-module-head"><h2>' . esc_html( self::name( $module ) ) . ' ' . Layout::badge( strtoupper( $tier ), $tier ) . '</h2>'; // phpcs:ignore
			echo Layout::switch_form( 'toggle_module', $on && ! $locked_by_key, array( 'module' => $module->id() ), self::name( $module ), $locked_by_key, __( 'Part of Synenia Pro.', 'synenia' ) ); // phpcs:ignore
			echo '</div>';
			echo View::muted( (string) $module->description() ); // phpcs:ignore
			echo '<div class="synenia-module-foot">';
			if ( $locked_by_key ) {
				echo View::muted( __( 'Part of Synenia Pro.', 'synenia' ), '', 'lock' ); // phpcs:ignore
			} elseif ( self::watches( $module ) ) {
				$kept = count( array_filter( $module->observed(), static fn( array $e ) => null !== $e['targets'] ) );
				/* translators: %d: number of abilities. */
				echo '<span>' . esc_html( $on && Levels::allows( 'plugin-journal' ) ? sprintf( _n( '%d ability of the plugin kept in the journal', '%d abilities of the plugin kept in the journal', $kept, 'synenia' ), $kept ) : __( 'Off: nothing is kept in the journal', 'synenia' ) ) . '</span>';
			} else {
				/* translators: 1: open interfaces, 2: all interfaces. */
				echo '<span>' . esc_html( sprintf( __( '%1$d of %2$d interfaces open', 'synenia' ), $on ? $open : 0, count( $abilities ) ) ) . '</span>';
			}
			echo '<a class="synenia-link" href="' . esc_url( Admin::page_url( array( 'module' => $module->id() ) ) ) . '">' . esc_html__( 'Interfaces', 'synenia' ) . ' →</a>';
			echo '</div></div>';
		}
		echo '</div>';
	}

	private static function interfaces( Module $module ): void {
		$disabled = Settings::get( 'disabled_abilities' );
		$module_on = ! in_array( $module->id(), Settings::get( 'disabled_modules' ), true );
		$module_locked = self::module_locked( $module );
		echo '<p><a href="' . esc_url( Admin::page_url() ) . '">← ' . esc_html__( 'All modules', 'synenia' ) . '</a></p>';
		echo '<div class="synenia-card"><div class="synenia-module-head synenia-interfaces-head"><h2>' . esc_html( self::name( $module ) ) . ' › ' . esc_html__( 'Interfaces', 'synenia' ) . '</h2>';
		echo '<span class="synenia-switch-label">' . esc_html__( 'Whole module', 'synenia' ) . ' ' . Layout::switch_form( 'toggle_module', $module_on && ! $module_locked, array( 'module' => $module->id() ), self::name( $module ), $module_locked, __( 'Part of Synenia Pro.', 'synenia' ) ) . '</span></div>'; // phpcs:ignore
		if ( self::watches( $module ) ) {
			self::watched( $module, $module_on && ! $module_locked && Levels::allows( 'plugin-journal' ) );
			if ( ! $module->abilities() ) {
				return;
			}
			// What Synenia adds of its own to a plugin it watches (Elementor: the anchor of an element).
			echo '<div class="synenia-card"><h2>' . esc_html__( 'Added by Synenia', 'synenia' ) . '</h2>';
		}
		if ( ! $module_on ) {
			echo View::muted( __( 'The module is off: none of these interfaces is open.', 'synenia' ) ); // phpcs:ignore
		}
		self::legend();
		// One column, one thing: the tool, what kind it is, what Synenia does around it, its level, its switch.
		echo '<table class="synenia-table synenia-tools"><thead><tr>';
		echo '<th>' . esc_html__( 'Tool', 'synenia' ) . '</th>';
		echo '<th>' . esc_html__( 'Type', 'synenia' ) . Layout::help( __( 'read: changes nothing. write: changes the site. power: runs free code. external: acts outside the site (an email, a paid service).', 'synenia' ) ) . '</th>'; // phpcs:ignore
		echo '<th>' . esc_html__( 'Routines it runs', 'synenia' ) . Layout::help( __( 'What Synenia does by itself around this tool. A full label runs every time, an outlined one only in some cases: point at it to read which. Every tool also runs Permissions and Record. Click a label to open the routine.', 'synenia' ) ) . '</th>'; // phpcs:ignore
		echo '<th>' . esc_html__( 'Level', 'synenia' ) . Layout::help( __( 'Base tools work on every site. A tool marked Pro is part of Synenia Pro.', 'synenia' ) ) . '</th>'; // phpcs:ignore
		echo '<th class="synenia-cell-switch">' . esc_html__( 'Open to the AI', 'synenia' ) . '</th></tr></thead><tbody>';
		foreach ( $module->abilities() as $ability ) {
			$locked = ! Levels::allows( 'ability:' . $ability->full_name() );
			$on     = ! $locked && ! in_array( $ability->full_name(), $disabled, true );
			echo '<tr><td><span class="synenia-tool">' . self::origin_icon( $ability ) . '<span><strong>' . esc_html( $ability->label ) . '</strong><code>' . esc_html( $ability->full_name() ) . '</code></span></span></td>'; // phpcs:ignore
			echo '<td class="synenia-cell-kind">' . self::kind_badges( $ability ) . '</td>'; // phpcs:ignore
			echo '<td class="synenia-cell-routines">' . Routines_Page::chips( $ability ) . '</td>'; // phpcs:ignore
			echo '<td class="synenia-cell-level">' . self::ability_level( $ability, $locked ) . '</td>'; // phpcs:ignore
			$why = $locked ? __( 'Part of Synenia Pro.', 'synenia' ) : __( 'The module is off', 'synenia' );
			echo '<td class="synenia-cell-switch">' . Layout::switch_form( 'toggle_ability', $on, array( 'ability' => $ability->full_name() ), $ability->full_name(), $locked || ! $module_on, $why ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div>';
	}

	/** The abilities of the plugin that a watching module knows: kept in the journal, or only listed. */
	private static function watched( Module $module, bool $on ): void {
		echo View::muted( __( 'Synenia adds no interface here: the AI uses the abilities of the plugin itself.', 'synenia' ), __( 'The AI uses the abilities of the plugin itself, on any MCP server of this site. For the ones below Synenia keeps the state before each change in the change journal, so the change can be undone from MCP Activity. Who may use them is decided by the plugin, by the writing switch and by the permissions of each person (Access).', 'synenia' ) ); // phpcs:ignore
		if ( ! $on ) {
			echo View::muted( __( 'The module is off: the abilities still work, but nothing is kept in the journal.', 'synenia' ) ); // phpcs:ignore
		}
		echo '<table class="synenia-table"><tbody>';
		foreach ( ( $module instanceof Observing ? $module->observed() : array() ) as $name => $entry ) {
			$kept = null !== $entry['targets'];
			echo '<tr><td class="synenia-cell-origin"><span class="synenia-origin synenia-origin-native"><span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span></span></td>';
			echo '<td><code>' . esc_html( $name ) . '</code>' . ( '' !== $entry['label'] ? '<br><span class="synenia-muted">' . esc_html( $entry['label'] ) . '</span>' : '' ) . '</td>';
			echo '<td class="synenia-cell-switch">' . Layout::badge( $kept ? __( 'kept in the journal: undoable', 'synenia' ) : __( 'recorded only: not undoable', 'synenia' ), $kept ? 'ok' : 'muted' ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div>';
	}

	/** Native: the plugin's own ability, run through Synenia. Synenia: written by Synenia for the module. */
	public static function origin_icon( Ability $ability ): string {
		if ( $ability instanceof Wrapped_Ability ) {
			/* translators: %s: name of the plugin's original ability, e.g. security-ninja/get-test-summary. */
			$title = sprintf( __( 'Native to the plugin (%s), run through Synenia', 'synenia' ), $ability->source );
			$label = __( 'Native to the plugin', 'synenia' );
			return '<span class="synenia-origin synenia-origin-native" title="' . esc_attr( $title ) . '"><span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
		}
		$label = __( 'Added by Synenia', 'synenia' );
		return '<span class="synenia-origin synenia-origin-synenia" title="' . esc_attr( $label ) . '"><img src="' . esc_url( plugins_url( 'assets/brand/synenia-mark-tiny-primary.svg', SYNENIA_FILE ) ) . '" alt="" width="14" height="14"><span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
	}

	/** One line above the table of the tools: what the routines are and where they are explained. */
	private static function legend(): void {
		echo '<p class="synenia-tools-lead">' . esc_html__( 'Around each tool Synenia runs some routines by itself: a copy before a change, a check of the site after, and others.', 'synenia' ) . ' <span class="synenia-chip">' . esc_html__( 'Routine', 'synenia' ) . '</span> ' . esc_html__( 'runs every time,', 'synenia' ) . ' <span class="synenia-chip is-cond">' . esc_html__( 'Routine', 'synenia' ) . '</span> ' . esc_html__( 'only in some cases.', 'synenia' ) . ' <a href="' . esc_url( Routines_Page::url() ) . '">' . esc_html__( 'What the routines do', 'synenia' ) . '</a></p>';
	}

	/** The level of a tool in words: Base, Pro, or Pro locked when this site is Base. */
	public static function ability_level( Ability $ability, bool $locked ): string {
		if ( Levels::PRO !== Levels::of( 'ability:' . $ability->full_name() ) ) {
			return '<span class="synenia-level">' . esc_html__( 'Base', 'synenia' ) . '</span>';
		}
		return '<span class="synenia-level is-pro' . ( $locked ? ' is-locked' : '' ) . '"' . ( $locked ? ' title="' . esc_attr__( 'Part of Synenia Pro.', 'synenia' ) . '"' : '' ) . '><span class="dashicons ' . ( $locked ? 'dashicons-lock' : 'dashicons-awards' ) . '" aria-hidden="true"></span> ' . esc_html( $locked ? __( 'Pro · locked', 'synenia' ) : __( 'Pro', 'synenia' ) ) . '</span>';
	}

	/** The kind of a tool: read, write, power, and external when it acts outside the site. */
	public static function kind_badges( Ability $ability ): string {
		if ( Risk::READ === $ability->risk ) {
			$kind = Layout::badge( __( 'read', 'synenia' ), 'read' );
		} elseif ( Risk::POWER === $ability->risk ) {
			$kind = Layout::badge( __( 'power', 'synenia' ), 'danger' );
		} else {
			$kind = Layout::badge( __( 'write', 'synenia' ), 'write' );
		}
		if ( $ability->external ) {
			$kind .= ' ' . Layout::badge( __( 'external', 'synenia' ), 'danger' );
		}
		return '<span class="synenia-kind">' . $kind . '</span>';
	}

	private static function name( Module $module ): string {
		return (string) preg_replace( '/^Synenia · /', '', $module->label() );
	}
}
