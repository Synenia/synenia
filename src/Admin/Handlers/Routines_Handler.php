<?php
/**
 * Routines page: the options of a routine (whatever it declares, saved through
 * Kernel\Routine_Options), and its actions (Site check: try it now).
 */

namespace Synenia\Admin\Handlers;

use Synenia\Kernel\Routine;
use Synenia\Kernel\Routine_Options;
use Synenia\Kernel\Routine_Registry;
use Synenia\Kernel\Routines;
use Synenia\Plugin;
use Synenia\Policy\Settings;
use Synenia\Safety\Health;
use Synenia\Storage\Call_Log;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Routines_Handler implements Handler {

	/** What the last try of the Site check routine found on this site. */
	const TRY_OPTION = 'synenia_routine_try';

	/**
	 * The settings that open access a routine can hold (Policy\Settings::PROTECTED among
	 * Routine_Options::BINDABLE, then the protected options of the routines by their path,
	 * "routines.confirmation.ask_run_php"), and the event the log writes when one changes, named as
	 * Settings names it ("ai-writing-setting", "ask-run-php-setting").
	 *
	 * @return array<string, string> Setting => event.
	 */
	public static function events(): array {
		$out = array();
		foreach ( array_intersect( Settings::PROTECTED, Routine_Options::BINDABLE ) as $setting ) {
			$out[ $setting ] = str_replace( '_', '-', $setting ) . '-setting';
		}
		foreach ( Settings::protected_routine_names() as $setting ) {
			$out[ $setting ] = str_replace( '_', '-', (string) substr( (string) strrchr( $setting, '.' ), 1 ) ) . '-setting';
		}
		return $out;
	}

	public static function actions(): array {
		return array(
			'routine_save' => 'handle_save',
			'routine_try'  => 'handle_try',
		);
	}

	public static function messages(): array {
		return array(
			'routine_tried'      => array( __( 'Done: the results are under the buttons.', 'synenia' ), false ),
			'routine_unknown'    => array( __( 'There is no routine with this name on this site.', 'synenia' ), true ),
		);
	}

	/** Saves the options of the routine named in the form. */
	public static function handle_save( array $post ): string {
		return self::save( $post, Plugin::routines() );
	}

	/**
	 * Saves the options of the routine named in $post['routine'] with what $post['options'] holds,
	 * through Routine_Options (the keys it does not declare and the values outside the schema are
	 * left out). The form sends every option of the routine (a hidden 0 for a box left unchecked).
	 * An administrator is saving: the protected settings are saved too, and
	 * their change is logged as in Settings.
	 *
	 * @param array $post Already unslashed (Actions::dispatch()).
	 */
	public static function save( array $post, Routine_Registry $registry ): string {
		$routine = $registry->get( sanitize_key( (string) ( $post['routine'] ?? '' ) ) );
		if ( null === $routine || '' === (string) ( $post['routine'] ?? '' ) ) {
			return 'routine_unknown';
		}
		$entry = $registry->entry( $routine );
		if ( ! Routine_Registry::allowed( (string) ( $entry['feature'] ?? $routine->feature() ) ) ) {
			return 'pro_feature';
		}
		$raw = isset( $post['options'] ) && is_array( $post['options'] ) ? $post['options'] : array();

		$before = self::values( $routine );
		$access = Settings::all();
		$after  = Routine_Options::save( $routine, $raw );
		$now    = Settings::all();
		foreach ( self::events() as $setting => $event ) {
			$path = explode( '.', $setting );
			if ( 3 === count( $path ) ) {
				// An option of a routine: its value as the routine reads it (the default counts), of this routine only.
				if ( $path[1] !== $routine->id() ) {
					continue;
				}
				$was = $before[ $path[2] ] ?? null;
				$is  = $after[ $path[2] ] ?? null;
			} else {
				$was = $access[ $setting ] ?? null;
				$is  = $now[ $setting ] ?? null;
			}
			if ( $was !== $is ) {
				Call_Log::record_event( $event, array( 'state' => ! empty( $is ) ? ( 'ai_writing' === $setting ? 'allowed' : 'on' ) : ( 'ai_writing' === $setting ? 'not allowed' : 'off' ) ) );
			}
		}
		return 'saved';
	}

	/** @return array<string, mixed> The values a routine holds now, by key. */
	private static function values( Routine $routine ): array {
		$out = array();
		foreach ( array_keys( Routine_Options::schema( $routine ) ) as $key ) {
			$out[ $key ] = Routine_Options::get( $routine, $key );
		}
		return $out;
	}

	/**
	 * The option that keeps what an action of a routine found last. Site check's try keeps the name it
	 * had before the routines declared their actions (synenia_routine_try): the sites that ran it keep
	 * what it found.
	 */
	public static function result_option( string $routine, string $action ): string {
		return Routines::SITE_CHECK === $routine && 'try' === $action ? self::TRY_OPTION : self::TRY_OPTION . '_' . $routine . '_' . $action;
	}

	/**
	 * Runs an action of a routine (default: Try it now of Site check) and keeps what it found. One
	 * the routine does not have, or a routine this site cannot run, is refused.
	 */
	public static function handle_try( array $post ): string {
		$id       = sanitize_key( (string) ( $post['routine'] ?? Routines::SITE_CHECK ) );
		$key      = sanitize_key( (string) ( $post['run'] ?? 'try' ) );
		$registry = Plugin::routines();
		$routine  = $registry->get( $id );
		if ( null === $routine ) {
			return 'routine_unknown';
		}
		if ( ! Routine_Registry::allowed( (string) ( $registry->entry( $routine )['feature'] ?? $routine->feature() ) ) ) {
			return 'pro_feature';
		}
		$action = $routine->actions()[ $key ] ?? null;
		if ( ! is_array( $action ) || ! is_callable( $action['run'] ?? null ) ) {
			return 'forbidden';
		}
		update_option( self::result_option( $id, $key ), call_user_func( $action['run'] ), false );
		return 'routine_tried';
	}

	/**
	 * The same requests the routine makes after a change, timed.
	 *
	 * @return array{time: int, ok: bool|null, reason: string, rows: array}
	 */
	public static function try_now(): array {
		$rows  = array();
		$from  = microtime( true );
		$check = Health::check();
		$ms    = (int) round( ( microtime( true ) - $from ) * 1000 );
		foreach ( (array) ( $check['checks'] ?? array() ) as $key => $one ) {
			$rows[] = array(
				'what'   => 'home' === $key ? __( 'Home page', 'synenia' ) : __( 'REST API', 'synenia' ),
				'where'  => 'home' === $key ? '/' : '/wp-json/',
				'result' => 'ok' === $one['result'] ? 'ok' : ( 'fatal' === $one['result'] ? 'broken' : 'not_checked' ),
				'why'    => ( null !== ( $one['status'] ?? null ) ? 'HTTP ' . $one['status'] : (string) ( $one['error'] ?? '' ) ) . ( ! empty( $one['blank'] ) ? ', ' . __( 'blank page', 'synenia' ) : '' ),
				'ms'     => null,
			);
		}
		if ( $rows ) {
			$rows[ count( $rows ) - 1 ]['ms'] = $ms; // The two are timed together.
		}
		if ( true === ( $check['ok'] ?? null ) ) {
			$from   = microtime( true );
			$styles = Health::styles();
			if ( is_array( $styles ) ) {
				$rows[] = array(
					'what'   => __( 'Styles of the home page', 'synenia' ),
					/* translators: %d: number of stylesheets checked. */
					'where'  => sprintf( _n( '%d stylesheet', '%d stylesheets', (int) $styles['checked'], 'synenia' ), (int) $styles['checked'] ),
					'result' => $styles['missing'] ? 'broken' : 'ok',
					/* translators: %d: number of stylesheets that answer 404. */
					'why'    => $styles['missing'] ? sprintf( _n( '%d not found', '%d not found', count( $styles['missing'] ), 'synenia' ), count( $styles['missing'] ) ) : __( 'all there', 'synenia' ),
					'ms'     => (int) round( ( microtime( true ) - $from ) * 1000 ),
				);
			}
			foreach ( Health::site_pages() as $page ) {
				$rows[] = array(
					'what'   => __( 'Your page', 'synenia' ),
					'where'  => $page['path'],
					'result' => $page['result'],
					'why'    => $page['why'],
					'ms'     => $page['ms'],
				);
			}
		}
		return array(
			'time'   => time(),
			'ok'     => $check['ok'] ?? null,
			'reason' => (string) ( $check['reason'] ?? '' ),
			'rows'   => $rows,
		);
	}
}
