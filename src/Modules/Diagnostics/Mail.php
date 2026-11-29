<?php
/**
 * Email: a fixed test message to an address of the site owner, and a short log of what the site
 * tried to send (recipients reduced, no content), to see whether notifications leave the site.
 */

namespace Synenia\Modules\Diagnostics;

use Synenia\Output\Privacy;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mail {

	const OPTION = 'synenia_mail_log';
	const KEEP   = 50;

	/** @var array|null What PHPMailer was set up with for the message being sent. */
	private static $mailer = null;

	/** What the phpmailer_init hook captured during the last wp_mail(), or an empty array. */
	private static function captured(): array {
		return (array) self::$mailer;
	}

	public static function init(): void {
		add_action( 'phpmailer_init', array( __CLASS__, 'on_init' ), 9999 );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'on_sent' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'on_failed' ) );
	}

	public static function on_init( $phpmailer ): void {
		self::$mailer = array(
			'mailer' => is_object( $phpmailer ) ? (string) $phpmailer->Mailer : '', // phpcs:ignore
			'host'   => is_object( $phpmailer ) && 'smtp' === $phpmailer->Mailer ? (string) $phpmailer->Host : '', // phpcs:ignore
			'from'   => is_object( $phpmailer ) ? (string) $phpmailer->From : '', // phpcs:ignore
		);
	}

	public static function on_sent( $data ): void {
		self::record( (array) $data, true, '' );
	}

	public static function on_failed( $error ): void {
		$data = $error instanceof WP_Error ? (array) $error->get_error_data() : array();
		self::record( $data, false, $error instanceof WP_Error ? $error->get_error_message() : 'unknown error' );
	}

	/**
	 * One log line. Recipients are reduced to first letter and domain; the subject loses any email
	 * address; the body is never kept. Pure.
	 */
	public static function entry( array $data, bool $ok, string $error, array $mailer, int $now ): array {
		$to = $data['to'] ?? array();
		$to = is_array( $to ) ? $to : explode( ',', (string) $to );
		return array(
			'time'    => gmdate( 'c', $now ),
			'ok'      => $ok,
			'to'      => array_values( array_map( static fn( $a ) => Privacy::email( trim( (string) $a ) ), array_filter( $to ) ) ),
			'subject' => mb_substr( Privacy::emails_in( (string) ( $data['subject'] ?? '' ) ), 0, 100 ),
			'mailer'  => (string) ( $mailer['mailer'] ?? '' ),
			'host'    => (string) ( $mailer['host'] ?? '' ),
			'from'    => (string) ( $mailer['from'] ?? '' ),
			'error'   => mb_substr( Privacy::emails_in( $error ), 0, 300 ),
		);
	}

	private static function record( array $data, bool $ok, string $error ): void {
		try {
			$log   = get_option( self::OPTION, array() );
			$log   = is_array( $log ) ? $log : array();
			$log[] = self::entry( $data, $ok, $error, (array) self::$mailer, time() );
			update_option( self::OPTION, array_slice( $log, -self::KEEP ), false );
		} catch ( \Throwable $e ) {
			unset( $e ); // The log must never stop an email.
		}
	}

	public static function log( array $input ): array {
		$log = get_option( self::OPTION, array() );
		$log = array_reverse( is_array( $log ) ? $log : array() );
		if ( ! empty( $input['failed_only'] ) ) {
			$log = array_values( array_filter( $log, static fn( $row ) => empty( $row['ok'] ) ) );
		}
		return array(
			'emails' => array_slice( $log, 0, max( 1, min( self::KEEP, (int) ( $input['limit'] ?? 20 ) ) ) ),
			'note'   => 'The last ' . self::KEEP . ' emails WordPress tried to send since Synenia 0.15. "ok" means the site handed the message to the mailer, not that it reached the inbox. Recipients are reduced to first letter and domain.',
		);
	}

	/**
	 * Whether a test may go to this address: an address of the site owner, never a stranger. Pure.
	 *
	 * @param string   $to      Address asked.
	 * @param string[] $emails  Addresses always allowed (administrators, admin email, form recipients).
	 * @param string[] $domains Domains always allowed (the site, the admin email).
	 */
	public static function allowed( string $to, array $emails, array $domains ): bool {
		$to = strtolower( trim( $to ) );
		if ( false === filter_var( $to, FILTER_VALIDATE_EMAIL ) ) {
			return false;
		}
		if ( in_array( $to, array_map( 'strtolower', $emails ), true ) ) {
			return true;
		}
		$domain = substr( $to, strrpos( $to, '@' ) + 1 );
		foreach ( $domains as $allowed ) {
			$allowed = strtolower( preg_replace( '/^www\./', '', trim( (string) $allowed ) ) );
			if ( '' !== $allowed && ( $domain === $allowed || substr( $domain, -strlen( '.' . $allowed ) ) === '.' . $allowed ) ) {
				return true;
			}
		}
		return false;
	}

	/** Addresses and domains a test email may go to on this site. */
	private static function allow_list(): array {
		$admin  = (string) get_option( 'admin_email' );
		$emails = array( $admin );
		foreach ( get_users( array( 'role' => 'administrator', 'fields' => array( 'user_email' ) ) ) as $user ) {
			$emails[] = (string) $user->user_email;
		}
		if ( \Synenia\Modules\WPForms\Forms::available() ) {
			foreach ( \Synenia\Modules\WPForms\Forms::list_forms()['forms'] as $form ) {
				$one = \Synenia\Modules\WPForms\Forms::notifications( array( 'form_id' => $form['id'] ) );
				foreach ( is_array( $one ) ? $one['notifications'] : array() as $row ) {
					foreach ( explode( ',', (string) $row['email'] ) as $address ) {
						$emails[] = trim( $address );
					}
				}
			}
		}
		return array(
			array_values( array_unique( array_filter( $emails, static fn( $e ) => false !== filter_var( $e, FILTER_VALIDATE_EMAIL ) ) ) ),
			array_filter( array( (string) wp_parse_url( home_url(), PHP_URL_HOST ), false !== strpos( $admin, '@' ) ? substr( $admin, strrpos( $admin, '@' ) + 1 ) : '' ) ),
		);
	}

	public static function send_test( array $input ) {
		$to                      = trim( (string) ( $input['to'] ?? '' ) );
		list( $emails, $domains ) = self::allow_list();
		if ( ! self::allowed( $to, $emails, $domains ) ) {
			return new WP_Error( 'synenia_bad_input', 'A test email can go only to an address of this site: the administrator email, an administrator, a recipient of a form notification, or an address of the domains ' . implode( ', ', $domains ) . '.' );
		}
		$site         = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$failure      = null;
		$catch        = static function ( $error ) use ( &$failure ) {
			$failure = $error instanceof WP_Error ? $error->get_error_message() : 'unknown error';
		};
		self::$mailer = null;
		add_action( 'wp_mail_failed', $catch );
		$start = microtime( true );
		$sent  = wp_mail(
			$to,
			'[Synenia] Test email from ' . $site,
			"This is a test email sent by Synenia from " . home_url() . " on " . gmdate( 'Y-m-d H:i' ) . " UTC.\n\nIf you are reading it in the inbox, the site can deliver email to this address. If it is in the spam folder, the sender address or the domain records (SPF, DKIM) need attention."
		);
		remove_action( 'wp_mail_failed', $catch );
		$mailer = self::captured();
		return array(
			'sent'        => (bool) $sent,
			'to'          => $to,
			'mailer'      => (string) ( $mailer['mailer'] ?? '' ),
			'smtp_host'   => (string) ( $mailer['host'] ?? '' ),
			'from'        => (string) ( $mailer['from'] ?? '' ),
			'from_domain_matches_site' => isset( $mailer['from'] ) && self::allowed( (string) $mailer['from'], array(), array( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ),
			'error'       => $failure,
			'duration_ms' => (int) round( ( microtime( true ) - $start ) * 1000 ),
			'note'        => $sent ? 'The site handed the message to the mailer. Whether it reaches the inbox (and not spam) can only be checked by the person who owns the address.' : 'The site could not send the message: see error.',
		);
	}
}
