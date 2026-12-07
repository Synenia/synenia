<?php
/**
 * Result envelope shared by every ability.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Result {

	/** @var bool Envelope output on success (false gives the bare data, as in 0.1). */
	public static $envelope = true;

	/** @var mixed */
	public $data;

	/** @var array|null */
	public $change = null;

	/** @var array|null */
	public $health = null;

	/** @var bool */
	public $dry_run = false;

	/** @var string[] */
	public $warnings = array();

	/** @var string[] */
	public $notes = array();

	/** @var array|null #108 (17): the job a confirmed batch opens or continues (token, up_to, expires, note). */
	public $job = null;

	/** @var \WP_Error|null */
	public $error = null;

	public static function ok( $data ): Result {
		$result       = new self();
		$result->data = $data;
		return $result;
	}

	public static function fail( \WP_Error $error ): Result {
		$result        = new self();
		$result->error = $error;
		return $result;
	}

	public function is_error(): bool {
		return null !== $this->error;
	}

	/** Envelope keys with values, without data. */
	public function details(): array {
		$out = array();
		foreach ( array( 'change', 'health', 'warnings', 'notes', 'job' ) as $key ) {
			if ( ! empty( $this->$key ) ) {
				$out[ $key ] = $this->$key;
			}
		}
		if ( $this->dry_run ) {
			$out['dry_run'] = true;
		}
		return $out;
	}

	/**
	 * Output for the Abilities API.
	 *
	 * Errors carry every detail inside the message, because the MCP Adapter
	 * only passes the message of a WP_Error on to the client.
	 *
	 * @return mixed|\WP_Error
	 */
	public function to_output() {
		if ( $this->error ) {
			$code    = (string) $this->error->get_error_code();
			$data    = $this->error->get_error_data();
			$details = array_merge( is_array( $data ) ? $data : ( null === $data || '' === $data ? array() : array( 'data' => $data ) ), $this->details() );
			$message = $this->error->get_error_message() . "\n[" . $code . ']';
			if ( $details ) {
				$message .= ' ' . wp_json_encode( $details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			}
			return new \WP_Error( $code, $message );
		}
		if ( ! self::$envelope ) {
			return $this->data;
		}
		return array_merge( array( 'data' => $this->data ), $this->details() );
	}
}
