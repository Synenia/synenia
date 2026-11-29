<?php
/**
 * Who may use Synenia: site administrators, super admins on multisite.
 */

namespace Synenia\Policy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Access {

	public static function can_manage(): bool {
		if ( is_multisite() ) {
			return is_super_admin();
		}
		return current_user_can( 'manage_options' );
	}
}
