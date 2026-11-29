<?php
/**
 * A site with a Synenia Pro license and without the Synenia Pro plugin (deactivated, deleted, or not
 * installed after the update that split the two) is a Base site. The Base keeps the key as it is
 * and tells who manages Synenia, in wp-admin, how to get the Pro back.
 *
 * The only place of the Base that reads the key, and only to know whether there is one.
 */

namespace Synenia\Admin;

use Synenia\Policy\Access;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Pro_Notice {

	public static function text(): string {
		return __( 'This site has a Synenia Pro license, but the Synenia Pro plugin is not active. Download it from your account on synenia.com and activate it to keep the Pro features.', 'synenia' );
	}

	/** Whether the site has a key: the SYNENIA_LICENSE constant or the option set from wp-admin. */
	public static function key_stored(): bool {
		if ( defined( 'SYNENIA_LICENSE' ) && is_string( constant( 'SYNENIA_LICENSE' ) ) && '' !== constant( 'SYNENIA_LICENSE' ) ) {
			return true;
		}
		$stored = get_option( 'synenia_license', '' );
		return is_string( $stored ) && '' !== trim( $stored );
	}

	/**
	 * Whether the notice shows. Pure.
	 *
	 * @param bool $has_key    The site stores a key.
	 * @param bool $in_admin   The page is in wp-admin.
	 * @param bool $can_manage The user can manage Synenia.
	 * @param int  $pro_loaded  How many times synenia_pro_loaded fired (did_action).
	 * @param int  $pro_blocked How many times synenia_pro_blocked fired: the add-on is active but
	 *                          cannot start, and its own notice says why.
	 */
	public static function due( bool $has_key, bool $in_admin, bool $can_manage, int $pro_loaded, int $pro_blocked = 0 ): bool {
		return $has_key && $in_admin && $can_manage && 0 === $pro_loaded && 0 === $pro_blocked;
	}

	/** On admin_notices: the add-on fires synenia_pro_loaded (or synenia_pro_blocked) on plugins_loaded, long before. */
	public static function render(): void {
		if ( ! self::due( self::key_stored(), is_admin(), Access::can_manage(), (int) did_action( 'synenia_pro_loaded' ), (int) did_action( 'synenia_pro_blocked' ) ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html( self::text() ) . '</p></div>';
	}

	/**
	 * The first Synenia Pro that gives the procedures of the site and the pages of Site check to
	 * this Base (the filters of Kernel\Extension that came with it). An older one works, without them.
	 */
	const PRO_WITH_FILTERS = '0.5';

	/** Whether a Pro of this version is older than the Base wants. Pure. */
	public static function pro_too_old( ?string $pro_version ): bool {
		return null !== $pro_version && '' !== $pro_version && version_compare( $pro_version, self::PRO_WITH_FILTERS, '<' );
	}

	/**
	 * On admin_notices, on the pages of Synenia: a Synenia Pro older than this Base wants. Until it is
	 * updated the procedures written for the site and the pages Site check reads are not used (they
	 * stay saved). Revisione, 23 November.
	 */
	public static function render_old_pro(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
		if ( 0 !== strpos( $page, 'synenia' ) || ! Access::can_manage() || ! defined( 'SYNENIA_PRO_VERSION' ) || ! self::pro_too_old( (string) constant( 'SYNENIA_PRO_VERSION' ) ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Update Synenia Pro: this version of Synenia needs a newer one for the procedures you wrote and the pages Site check reads. Until then they are not used; nothing is lost.', 'synenia' ) . '</p></div>';
	}
}
