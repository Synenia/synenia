<?php
/**
 * The notice on the Synenia pages about content types of the theme or other plugins that Synenia
 * does not edit yet (issue #15). It names only the types nobody has seen yet: the ones saved in
 * Settings › Content types (whatever was chosen there) and the ones this administrator closed the
 * notice on. A type that comes later (another plugin) brings it back, with only its name.
 */

namespace Synenia\Admin;

use Synenia\Modules\Gutenberg\Content;
use Synenia\Policy\Access;
use Synenia\Policy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Content_Types_Notice {

	/** User meta: the content types this user closed the notice on. */
	const USER_META = 'synenia_content_types_closed';

	/**
	 * The types to name: candidates that are neither editable nor seen. Pure.
	 *
	 * @param array<string, string> $candidates Name => label (Content::candidates()).
	 * @param string[]              $draftable  The types the AI may edit.
	 * @param string[]              $seen       The types already seen (saved in Settings or closed).
	 * @return array<string, string>
	 */
	public static function waiting( array $candidates, array $draftable, array $seen ): array {
		return array_diff_key( $candidates, array_flip( $draftable ), array_flip( $seen ) );
	}

	/** The types seen on this site and by this user. */
	public static function seen( int $user ): array {
		$site = Settings::get( 'content_types_seen' );
		if ( true === $site ) {
			$site = array_keys( Content::candidates() );
			Settings::update( array( 'content_types_seen' => $site ) );
		}
		$mine = get_user_meta( $user, self::USER_META, true );
		return array_values( array_unique( array_merge( (array) $site, is_array( $mine ) ? array_map( 'strval', $mine ) : array() ) ) );
	}

	public static function render(): void {
		if ( ! Access::can_manage() ) {
			return;
		}
		$waiting = self::waiting( Content::candidates(), Content::draftable(), self::seen( get_current_user_id() ) );
		if ( ! $waiting ) {
			return;
		}
		/* translators: %s: names of content types, like "Servizi, Projects". */
		$text  = sprintf( __( 'This site has content types Synenia does not edit yet: %s. The AI can edit pages and posts; choose which of these it may edit too.', 'synenia' ), implode( ', ', $waiting ) );
		$close = Layout::form_open( 'content_types_close' )
			. '<input type="hidden" name="types" value="' . esc_attr( implode( ',', array_keys( $waiting ) ) ) . '">'
			. '<button type="submit" class="notice-dismiss synenia-notice-close"><span class="screen-reader-text">' . esc_html__( 'Dismiss this notice', 'synenia' ) . '</span></button></form>';
		echo '<div class="synenia-notice is-info is-closable"><p>' . esc_html( $text ) . ' <a href="' . esc_url( Admin::page_url( array( 'tab' => 'content' ), 'synenia-settings' ) ) . '">' . esc_html__( 'Choose in Settings › Content types', 'synenia' ) . ' &rarr;</a></p>' . $close . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/** Closes the notice for this user on the types it named. */
	public static function close( array $post ): string {
		$types = array_filter( array_map( 'sanitize_key', explode( ',', (string) ( $post['types'] ?? '' ) ) ) );
		$known = array_intersect( $types, array_keys( Content::candidates() ) );
		$mine  = get_user_meta( get_current_user_id(), self::USER_META, true );
		$mine  = is_array( $mine ) ? $mine : array();
		update_user_meta( get_current_user_id(), self::USER_META, array_values( array_unique( array_merge( $mine, $known ) ) ) );
		return '';
	}
}
