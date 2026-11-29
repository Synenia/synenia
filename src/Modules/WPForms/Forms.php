<?php
/**
 * WPForms: the forms and their email notifications (who receives a submission, from which sender).
 */

namespace Synenia\Modules\WPForms;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Forms {

	/** Notification settings this module can change. */
	const FIELDS = array( 'email', 'subject', 'sender_name', 'sender_address', 'replyto' );

	public static function available(): bool {
		return function_exists( 'wpforms' ) && is_object( wpforms()->obj( 'form' ) );
	}

	/**
	 * Whether a list of recipients is acceptable: emails or WPForms smart tags, comma separated. Pure.
	 */
	public static function recipients_ok( string $value ): bool {
		$items = array_filter( array_map( 'trim', explode( ',', $value ) ), static fn( $v ): bool => '' !== (string) $v );
		if ( ! $items ) {
			return false;
		}
		foreach ( $items as $item ) {
			$is_tag   = 1 === preg_match( '/^\{[a-z_]+(=\"[^\"{}]*\")?(\s+[a-z_]+=\"[^\"{}]*\")*\}$/i', $item );
			$is_email = false !== filter_var( $item, FILTER_VALIDATE_EMAIL );
			if ( ! $is_tag && ! $is_email ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The form settings with one notification changed. Pure.
	 *
	 * @param array      $settings Form settings.
	 * @param string     $id       Notification id ('' = the first one).
	 * @param array      $changes  email, subject, sender_name, sender_address, replyto, enabled.
	 * @return array|WP_Error
	 */
	public static function apply( array $settings, string $id, array $changes ) {
		$list = (array) ( $settings['notifications'] ?? array() );
		if ( '' === $id ) {
			$id = $list ? (string) array_key_first( $list ) : '1';
		}
		if ( ! isset( $list[ $id ] ) && $list ) {
			return new WP_Error( 'synenia_bad_input', 'This form has no notification ' . $id . '. Its notifications are: ' . implode( ', ', array_keys( $list ) ) . '.' );
		}
		$one = (array) ( $list[ $id ] ?? array() );
		foreach ( array( 'email', 'sender_address', 'replyto' ) as $key ) {
			if ( isset( $changes[ $key ] ) && ! self::recipients_ok( (string) $changes[ $key ] ) ) {
				return new WP_Error( 'synenia_bad_input', $key . ' must be an email address or a WPForms smart tag such as {admin_email}' . ( 'email' === $key ? ' (several, separated by commas).' : '.' ) );
			}
		}
		if ( isset( $changes['sender_address'] ) && false !== strpos( (string) $changes['sender_address'], ',' ) ) {
			return new WP_Error( 'synenia_bad_input', 'sender_address is one address only.' );
		}
		foreach ( self::FIELDS as $key ) {
			if ( isset( $changes[ $key ] ) ) {
				$one[ $key ] = trim( (string) $changes[ $key ] );
			}
		}
		$list[ $id ]               = $one;
		$settings['notifications'] = $list;
		if ( array_key_exists( 'enabled', $changes ) ) {
			$settings['notification_enable'] = $changes['enabled'] ? '1' : '0';
		}
		return $settings;
	}

	private static function data( int $id ) {
		$data = wpforms()->obj( 'form' )->get( $id, array( 'content_only' => true ) );
		return is_array( $data ) ? $data : new WP_Error( 'synenia_form_not_found', 'No WPForms form with id ' . $id . '. synenia/wpforms-list-forms lists them.' );
	}

	public static function list_forms(): array {
		$forms = wpforms()->obj( 'form' )->get( '', array( 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 200 ) );
		$rows  = array();
		foreach ( is_array( $forms ) ? $forms : array() as $post ) {
			$data     = json_decode( (string) $post->post_content, true );
			$settings = (array) ( $data['settings'] ?? array() );
			$rows[]   = array(
				'id'                    => (int) $post->ID,
				'title'                 => (string) $post->post_title,
				'status'                => (string) $post->post_status,
				'fields'                => count( (array) ( $data['fields'] ?? array() ) ),
				'notifications_enabled' => '1' === (string) ( $settings['notification_enable'] ?? '0' ),
				'notifications'         => count( (array) ( $settings['notifications'] ?? array() ) ),
			);
		}
		return array( 'forms' => $rows );
	}

	public static function notifications( array $input ) {
		$id   = (int) ( $input['form_id'] ?? 0 );
		$data = self::data( $id );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$settings = (array) ( $data['settings'] ?? array() );
		$rows     = array();
		foreach ( (array) ( $settings['notifications'] ?? array() ) as $nid => $one ) {
			$one    = (array) $one;
			$rows[] = array(
				'id'             => (string) $nid,
				'name'           => (string) ( $one['notification_name'] ?? '' ),
				'email'          => (string) ( $one['email'] ?? '' ),
				'subject'        => (string) ( $one['subject'] ?? '' ),
				'sender_name'    => (string) ( $one['sender_name'] ?? '' ),
				'sender_address' => (string) ( $one['sender_address'] ?? '' ),
				'replyto'        => (string) ( $one['replyto'] ?? '' ),
			);
		}
		return array(
			'form_id'       => $id,
			'title'         => (string) ( $settings['form_title'] ?? get_the_title( $id ) ),
			'enabled'       => '1' === (string) ( $settings['notification_enable'] ?? '0' ),
			'notifications' => $rows,
			'smart_tags'    => array(
				'{admin_email}' => (string) get_option( 'admin_email' ),
			),
			'site_host'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		);
	}

	public static function set_notification( array $input ) {
		$id   = (int) ( $input['form_id'] ?? 0 );
		$data = self::data( $id );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$settings = self::apply( (array) ( $data['settings'] ?? array() ), (string) ( $input['notification_id'] ?? '' ), $input );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$data['settings'] = $settings;
		$data['id']       = $id;
		$saved            = wpforms()->obj( 'form' )->update( $id, $data );
		if ( ! $saved ) {
			return new WP_Error( 'synenia_form_failed', 'WPForms did not save the form (the agent user may lack the permission to edit forms).' );
		}
		return self::notifications( array( 'form_id' => $id ) );
	}
}
