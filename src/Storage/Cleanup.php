<?php
/**
 * Daily cleanup: journal and call log rows older than the days kept (retention_days()), and the
 * copies of files and folders that no kept journal row points at any more.
 */

namespace Synenia\Storage;

use Synenia\Kernel\Levels;
use Synenia\Plugin;
use Synenia\Policy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cleanup {

	const HOOK = 'synenia_cleanup';

	public static function init(): void {
		add_action(
			self::HOOK,
			static function (): void {
				self::run();
			}
		);
		// Updates do not run the activation hook: schedule here too (idempotent).
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** UTC date (Y-m-d H:i:s) before which rows are deleted. */
	public static function cutoff( int $days, int $now ): string {
		return gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
	}

	/**
	 * Days kept on this site: the setting, within the limit of the level (Base 3, Pro the setting
	 * up to its maximum). The setting itself is never changed: with Pro it applies again.
	 */
	public static function retention_days(): int {
		return self::kept_days( (int) Settings::get( 'retention_days' ), Levels::limit( 'history-days' ) );
	}

	/** Same as retention_days(), from the setting and the limit. Pure. */
	public static function kept_days( int $setting, int $limit ): int {
		return max( 1, min( $setting, $limit ) );
	}

	public static function run(): array {
		$cutoff  = self::cutoff( self::retention_days(), time() );
		$journal = Plugin::journal();
		$rows    = $journal->store()->delete_before( $cutoff );
		return array(
			'oauth'   => \Synenia\Connection\OAuth::prune(),
			'journal' => $rows,
			'copies'  => $journal->prune_copies( Paths::data_dir( 'journal' ), time() ),
			'log'     => Call_Log::delete_before( $cutoff ),
		);
	}
}
