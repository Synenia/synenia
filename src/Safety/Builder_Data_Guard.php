<?php
/**
 * An AI never writes back the data of a builder it read cut short or redacted (reopened #19).
 * get-post shows a long _elementor_data only in part, and redacts the keys inside it: written
 * back as it is, by an ability of Elementor reached with execute-ability or by any other way, it
 * would break the page or replace the real key with "[redacted]". During a request of an AI
 * (MCP, or an application password) a value that is not whole JSON, or that holds "[redacted]",
 * is not saved.
 */

namespace Synenia\Safety;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Builder_Data_Guard {

	/** Meta keys holding the JSON of a builder. */
	const KEYS = array( '_elementor_data' );

	public static function init(): void {
		add_filter( 'update_post_metadata', array( __CLASS__, 'check' ), 10, 4 );
		add_filter( 'add_post_metadata', array( __CLASS__, 'check' ), 10, 4 );
		// #79: a refusal no watched ability answered with (the REST API with an application
		// password, a call the Bridge does not see) goes in the answer that leaves, after the Bridge.
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'tell' ), 999, 1 );
	}

	/**
	 * Puts a refusal still untold in the REST answer that leaves.
	 *
	 * @param mixed $response The answer.
	 * @return mixed
	 */
	public static function tell( $response ) {
		if ( null === self::$refused || ! ( $response instanceof \WP_REST_Response ) ) {
			return $response;
		}
		$why = (string) self::take_refusal();
		$response->set_data( self::with_refusal( $response->get_data(), $why ) );
		$response->header( 'X-Synenia-Refused', 'builder-data' );
		return $response;
	}

	/**
	 * The answer with the refusal in it: in an MCP answer a text the AI reads, in another answer
	 * a key "synenia_refused". Pure.
	 *
	 * @param mixed $data The data of the answer.
	 * @return mixed
	 */
	public static function with_refusal( $data, string $why ) {
		$text = 'Synenia did not save it: ' . $why . ' The rest of the call may have been saved: read the page again.';
		if ( is_object( $data ) ) {
			$data = \Synenia\Kernel\Mcp_Request::plain( $data ); // The MCP answer is an object (#79).
		}
		if ( ! is_array( $data ) ) {
			return $data;
		}
		if ( isset( $data['jsonrpc'] ) && isset( $data['result'] ) && is_array( $data['result'] ) ) {
			$data['result']['content']   = (array) ( $data['result']['content'] ?? array() );
			$data['result']['content'][] = array( 'type' => 'text', 'text' => $text );
			$data['result']['isError']   = true;
			return $data;
		}
		$data['synenia_refused'] = $text;
		return $data;
	}

	/**
	 * Why this value must not be saved, or null. Pure.
	 *
	 * @param mixed $value The value to save, unslashed.
	 */
	public static function refusal( string $key, $value ): ?string {
		if ( ! in_array( $key, self::KEYS, true ) || ! is_string( $value ) ) {
			return null;
		}
		if ( ! is_array( json_decode( $value, true ) ) ) {
			return $key . ' is not whole JSON: it may be the part get-post shows. Read it whole with meta_key and its pieces before writing it.';
		}
		if ( self::has_mark( json_decode( $value, true ) ) ) {
			return $key . ' holds [redacted]: writing it would replace a real key. Change the data without the redacted fields, or ask the user to set them.';
		}
		return null;
	}

	/**
	 * Whether a decoded value holds the mark of the Scrubber as a value (a text that only talks
	 * about "[redacted" is fine), also inside a JSON text one level down. Pure.
	 *
	 * @param mixed $data Decoded JSON.
	 */
	public static function has_mark( $data, int $depth = 0 ): bool {
		if ( is_array( $data ) ) {
			foreach ( $data as $one ) {
				if ( self::has_mark( $one, $depth ) ) {
					return true;
				}
			}
			return false;
		}
		if ( ! is_string( $data ) ) {
			return false;
		}
		if ( \Synenia\Output\Scrubber::MARK === $data || 0 === strpos( $data, '[redacted:' ) ) {
			return true;
		}
		$text = ltrim( $data );
		if ( $depth < \Synenia\Output\Scrubber::JSON_DEPTH && '' !== $text && ( '{' === $text[0] || '[' === $text[0] ) ) {
			$inner = json_decode( $text, true );
			return is_array( $inner ) && self::has_mark( $inner, $depth + 1 );
		}
		return false;
	}

	/** Why the last write of this request was refused, once; null when none was. */
	public static function take_refusal(): ?string {
		$why           = self::$refused;
		self::$refused = null;
		return $why;
	}

	/** @var string|null */
	private static $refused = null;

	/**
	 * @param mixed  $check  Null to let WordPress save; false stops it.
	 * @param int    $object Post id.
	 * @param string $key    Meta key.
	 * @param mixed  $value  Value.
	 * @return mixed
	 */
	public static function check( $check, $object, $key, $value ) {
		if ( null !== $check || ! in_array( (string) $key, self::KEYS, true ) ) {
			return $check;
		}
		$from_ai = \Synenia\Storage\Traffic::is_mcp() || \Synenia\Connection\Passwords::via_password();
		if ( ! $from_ai ) {
			return $check;
		}
		$why = self::refusal( (string) $key, $value );
		if ( null === $why ) {
			return $check;
		}
		\Synenia\Storage\Call_Log::record_event( 'builder-data-refused', array( 'post' => (int) $object, 'why' => $why ) );
		self::$refused = $why; // The watched ability answers with it (Observer::result), or the answer that leaves (tell()).
		return false;
	}
}
