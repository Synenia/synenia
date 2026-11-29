<?php
/**
 * The Synenia menu: the same pages for every administrator. Without a valid key the Pro functions
 * are shown locked.
 */

namespace Synenia\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Menu {

	const ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9Ii0yNy4xMSAtMjcuMTEgNTQuMjIgNTQuMjIiIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik0yMi4yIC0xOS45TDIxLjQgLTIyLjFMMjAuNyAtMjMuMUwxOS42IC0yNC4xTDE4LjUgLTI0LjZMMTcuNCAtMjUuMEwxNi4yIC0yNS4xTDE0LjcgLTI0LjlMMTMuMyAtMjQuNEwxMi4xIC0yMy41TDExLjAgLTIyLjFMMTAuMyAtMjAuNkw1LjIgLTE4LjlMMi43IC0xNy45TDAuMSAtMTYuNUwtMi4yIC0xNC43TC00LjAgLTEyLjZMLTUuMSAtMTAuNUwtNi41IC01LjFMLTYuNyAtMy4xTC02LjQgLTAuNEwtNC43IDYuM0wtNC44IDguNkwtNS4zIDEwLjJMLTYuMCAxMS42TC02LjkgMTMuMEwtOC4yIDE0LjRMLTEwLjggMTYuMkwtMTEuNSAxNS4xTC0xMi4zIDE0LjNMLTE0LjQgMTMuMkwtMTYuOCAxMi45TC0xOS4xIDEzLjZMLTIwLjUgMTQuN0wtMjEuNiAxNi4xTC0yMi4yIDE3LjhMLTIyLjMgMTkuNkwtMjEuNiAyMS45TC0yMC4xIDIzLjdMLTE4LjAgMjQuOEwtMTUuNiAyNS4xTC0xMy45IDI0LjZMLTEyLjYgMjMuOUwtMTEuNSAyMi45TC0xMC42IDIxLjRMLTcuNCAyMS4yTC00LjUgMjAuNUwtMS4zIDE5LjBMMS4yIDE3LjNMMy4zIDE1LjFMNC43IDEzLjBMNS42IDEwLjdMNi41IDYuOEw2LjcgNC4xTDYuNSAxLjFMNC41IC02LjFMNC42IC04LjJMNS43IC0xMC44TDYuOSAtMTIuN0w4LjAgLTEzLjlMOS41IC0xNS4zTDEwLjggLTE2LjFMMTEuNSAtMTUuMUwxMi4zIC0xNC4zTDE0LjQgLTEzLjJMMTYuOCAtMTIuOUwxOS4xIC0xMy42TDIwLjUgLTE0LjdMMjEuNiAtMTYuMUwyMi4yIC0xNy44TDIyLjMgLTE5LjZaTS0zLjUgMTUuNUwtMi4zIDEzLjdMLTEuNCAxMS44TC0wLjggMTAuMUwtMC41IDguM0wtMC42IDQuOEwtMi40IC0xLjhMLTIuNCAtMy45TC0yLjMgLTUuM0wtMS41IC04LjJMLTAuOCAtOS44TDAuNCAtMTEuNEwxLjkgLTEyLjZMMC45IC0xMC42TDAuNSAtOC45TDAuMyAtNi4xTDAuNiAtNC4wTDIuMyAxLjVMMi41IDQuMUwyLjQgNi4wTDEuNiA5LjVMMC43IDExLjRMLTAuOCAxMy40TC0zLjAgMTUuMVpNMTguMSAtMTguN0wxNy41IC0xNy42TDE2LjggLTE3LjJMMTYuMSAtMTcuMUwxNS40IC0xNy4zTDE0LjggLTE3LjdMMTQuNCAtMTguNEwxNC4zIC0xOS4xTDE0LjUgLTE5LjhMMTQuOSAtMjAuNEwxNS42IC0yMC44TDE2LjMgLTIwLjlMMTcuMCAtMjAuN0wxNy42IC0yMC4zTDE4LjAgLTE5LjZMMTguMSAtMTguOVpNLTE0LjMgMTkuM0wtMTQuOSAyMC40TC0xNS42IDIwLjhMLTE2LjMgMjAuOUwtMTcuMCAyMC43TC0xNy42IDIwLjNMLTE4LjAgMTkuNkwtMTguMSAxOC45TC0xNy45IDE4LjJMLTE3LjUgMTcuNkwtMTYuOCAxNy4yTC0xNi4xIDE3LjFMLTE1LjQgMTcuM0wtMTQuOCAxNy43TC0xNC40IDE4LjRMLTE0LjMgMTkuMVoiLz48L3N2Zz4=';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** The page that opens from "Synenia" in the WordPress menu: connecting comes first. */
	const ENTRY = 'synenia-access';

	/**
	 * Page slug => array( menu title, callable ): the same pages for every administrator, in the
	 * order of the work. First who connects, then what the AI finds (modules and the routines their tools run, procedures, and
	 * what an add-on adds: Synenia Pro, snippets),
	 * then what happened (MCP Activity, Log), then the settings.
	 */
	public static function items(): array {
		$base = array(
			'synenia-access'     => array( __( 'Access', 'synenia' ), array( Pages\Access_Page::class, 'render' ) ),
			'synenia'            => array( __( 'Modules', 'synenia' ), array( Pages\Modules_Page::class, 'render' ) ),
			'synenia-routines'   => array( __( 'Routines', 'synenia' ), array( Pages\Routines_Page::class, 'render' ) ),
			'synenia-procedures' => array( __( 'Procedures', 'synenia' ), array( Pages\Procedures_Page::class, 'render' ) ),
			'synenia-journal'    => array( __( 'MCP Activity', 'synenia' ), array( Pages\Journal_Page::class, 'render' ) ),
			'synenia-log'        => array( __( 'Log', 'synenia' ), array( Pages\Log_Page::class, 'render' ) ),
			'synenia-settings'   => array( __( 'Settings', 'synenia' ), array( Pages\Settings_Page::class, 'render' ) ),
		);
		/**
		 * More pages of the menu, shown before MCP Activity (Synenia Pro: Snippets). A slug already
		 * there is not replaced.
		 *
		 * @param array<string, array> $pages Slug => array( title, callable ).
		 */
		$more = apply_filters( \Synenia\Kernel\Extension::ADMIN_PAGES, array() );
		$more = array_filter(
			is_array( $more ) ? $more : array(),
			static fn( $item, $slug ): bool => is_string( $slug ) && 0 === strpos( $slug, 'synenia-' ) && ! isset( $base[ $slug ] ) && is_array( $item ) && is_string( $item[0] ?? null ) && is_callable( $item[1] ?? null ),
			ARRAY_FILTER_USE_BOTH
		);
		$at = (int) array_search( 'synenia-journal', array_keys( $base ), true );
		return array_slice( $base, 0, $at, true ) + $more + array_slice( $base, $at, null, true );
	}

	/** The addresses of the pages do not change: only the page the menu opens, and the order. */
	public static function register(): void {
		$items = self::items();
		add_menu_page( 'Synenia', 'Synenia', 'manage_options', self::ENTRY, $items[ self::ENTRY ][1], self::ICON, 81 );
		foreach ( $items as $slug => $item ) {
			add_submenu_page( self::ENTRY, $item[0] . ' · Synenia', $item[0], 'manage_options', $slug, $item[1] );
		}
	}

	public static function assets( string $hook ): void {
		if ( false === strpos( $hook, 'synenia' ) ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'synenia-admin', plugins_url( 'assets/admin.css', SYNENIA_FILE ), array( 'dashicons' ), SYNENIA_VERSION );
		wp_enqueue_script( 'synenia-admin', plugins_url( 'assets/admin.js', SYNENIA_FILE ), array(), SYNENIA_VERSION, true );
		// In the head, before the page shows: with script, what admin.js opens on a click starts closed (no flash).
		wp_register_script( 'synenia-head', false, array(), SYNENIA_VERSION, false );
		wp_enqueue_script( 'synenia-head' );
		wp_add_inline_script( 'synenia-head', 'document.documentElement.classList.add("synenia-js");' );
	}
}
