<?php
/**
 * Keeps in the change journal what the watched abilities of other plugins change (see
 * Observed_Ability), when an AI runs them: the state before goes in when the ability starts,
 * the change is recorded when it ends. Only for calls that do not go through the Synenia
 * pipeline (a wrapped ability is journaled by the pipeline).
 *
 * A module says what it watches with observed(): original name => array( 'targets' => callable
 * or null, 'label' => string, 'creates' => post types ). Null targets: the ability is only listed
 * (not undoable). 'creates': the posts of those types the ability adds while it runs go in the
 * journal as created, so undo removes them (#79: a media file uploaded by elementor/upload-media).
 */

namespace Synenia\Bridge;

use Synenia\Kernel\Call;
use Synenia\Kernel\Pipeline;
use Synenia\Kernel\Levels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Observer {

	/** @var array<int, array{name: string, call: Call, creates: string[]}> Watched abilities that are running. */
	private static $open = array();

	/** @var array<int, array{name: string, call_id: string, ids: int[]}> Ended, waiting for the log row. */
	private static $done = array();

	public static function init(): void {
		// Before the call log (priority 10), which takes the ids of the changes for its row.
		add_action( 'wp_before_execute_ability', array( __CLASS__, 'before' ), 5, 2 );
		add_action( 'wp_after_execute_ability', array( __CLASS__, 'after' ), 5, 1 );
		foreach ( self::created_hooks() as $hook => $method ) {
			add_action( $hook, array( __CLASS__, $method ), 5, 3 );
		}
		add_filter( 'wp_ability_execute_result', array( __CLASS__, 'result' ), 5, 4 );
		if ( ! self::has_result_filter( (string) ( $GLOBALS['wp_version'] ?? '' ) ) ) {
			// #108: before WordPress 7.1 there is no filter on the result of an ability. The answers
			// of other plugins are scrubbed on the way out of the MCP server instead.
			add_filter( 'rest_post_dispatch', array( __CLASS__, 'rest_fallback' ), 998, 3 );
		}
		add_action( 'shutdown', array( __CLASS__, 'flush' ), 1 );
	}

	/**
	 * What is watched now: the entries of the modules that are available, switched on and open to
	 * this site ("module:<id>" and "plugin-journal" in the table of levels).
	 *
	 * @return array<string, array{module: string, targets: callable|null}>
	 */
	public static function watched(): array {
		$modules = array_filter(
			\Synenia\Plugin::registry()->modules(),
			static fn( $module ) => Levels::allows( 'module:' . $module->id() )
		);
		return self::watched_in( $modules, (array) \Synenia\Policy\Settings::get( 'disabled_modules' ), Levels::allows( 'plugin-journal' ) );
	}

	/**
	 * Same as watched(), over the given modules. Pure.
	 *
	 * @param \Synenia\Modules\Module[] $modules Available modules.
	 * @param string[]                   $off     Ids of the modules switched off.
	 * @param bool                       $open    Whether the journal of other plugins is open to this site.
	 * @return array<string, array{module: string, targets: callable|null, creates: string[]}>
	 */
	public static function watched_in( array $modules, array $off, bool $open ): array {
		if ( ! $open ) {
			return array();
		}
		$list = array();
		foreach ( $modules as $module ) {
			if ( ! $module instanceof \Synenia\Modules\Observing || in_array( $module->id(), $off, true ) ) {
				continue;
			}
			foreach ( $module->observed() as $name => $entry ) {
				$list[ (string) $name ] = array(
					'module'  => $module->id(),
					'targets' => $entry['targets'] ?? null,
					'creates' => array_values( array_map( 'strval', (array) ( $entry['creates'] ?? array() ) ) ),
				);
			}
		}
		return $list;
	}

	/**
	 * Whether the answer of an ability of another plugin goes through the Scrubber before the AI
	 * reads it (#79: get-page-structure of Elementor gives the settings of the widgets, keys of the
	 * forms included). Every ability that is not of Synenia or of the Adapter, by default (#108):
	 * any plugin may give back a key. Only for an AI's request outside the pipeline, which scrubs
	 * its own. Pure.
	 */
	public static function scrubs( string $name, bool $from_ai, bool $in_pipeline ): bool {
		if ( ! $from_ai || $in_pipeline || '' === $name ) {
			return false;
		}
		return 0 !== strpos( $name, 'synenia/' ) && 0 !== strpos( $name, 'mcp-adapter/' );
	}

	/** Whether this WordPress has the wp_ability_execute_result filter (7.1 and later). Pure. */
	public static function has_result_filter( string $wp_version ): bool {
		return '' === $wp_version || version_compare( $wp_version, '7.1-alpha', '>=' );
	}

	/**
	 * The ability a JSON-RPC message of the MCP server runs, '' when it runs none or one of
	 * Synenia: "tools/call" of a tool, or of mcp-adapter-execute-ability with its ability_name.
	 * Tools of Synenia are named "synenia-…" (the abilities "synenia/…"). Pure.
	 *
	 * @param mixed $message One JSON-RPC message (decoded).
	 */
	public static function called_ability( $message ): string {
		if ( ! is_array( $message ) || 'tools/call' !== ( $message['method'] ?? '' ) ) {
			return '';
		}
		$tool = (string) ( $message['params']['name'] ?? '' );
		if ( in_array( $tool, array( 'mcp-adapter-execute-ability', 'mcp-adapter/execute-ability' ), true ) ) {
			$tool = (string) ( $message['params']['arguments']['ability_name'] ?? '' );
		}
		if ( '' === $tool || 0 === strpos( $tool, 'synenia-' ) || 0 === strpos( $tool, 'synenia/' ) || 0 === strpos( $tool, 'mcp-adapter' ) ) {
			return '';
		}
		return $tool;
	}

	/**
	 * Before WordPress 7.1: the answer of the MCP server, with the result of a call to an ability
	 * of another plugin scrubbed (#108). The pipeline of Synenia scrubs its own answers already.
	 *
	 * @param mixed            $response Response.
	 * @param mixed            $server   REST server.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function rest_fallback( $response, $server = null, $request = null ) {
		if ( ! $response instanceof \WP_REST_Response || ! $request instanceof \WP_REST_Request || ! \Synenia\Storage\Traffic::is_mcp() ) {
			return $response;
		}
		$body = json_decode( (string) $request->get_body(), true );
		$data = $response->get_data();
		$response->set_data( self::scrub_rpc( $body, $data ) );
		return $response;
	}

	/**
	 * The answer of a JSON-RPC request (one message or a batch), with the results of the calls to
	 * abilities of other plugins scrubbed. Pure.
	 *
	 * @param mixed $request The request (decoded).
	 * @param mixed $answer  The answer.
	 * @return mixed
	 */
	public static function scrub_rpc( $request, $answer ) {
		if ( ! is_array( $request ) || ( ! is_array( $answer ) && ! is_object( $answer ) ) ) {
			return $answer;
		}
		$single = isset( $request['jsonrpc'] ) || isset( $request['method'] );
		$calls  = array();
		foreach ( $single ? array( $request ) : $request as $message ) {
			if ( '' !== self::called_ability( $message ) ) {
				$calls[] = $message['id'] ?? null;
			}
		}
		if ( ! $calls ) {
			return $answer;
		}
		// The Adapter answers with schema objects (JsonSerializable): read as plain arrays.
		$answer = \Synenia\Kernel\Mcp_Request::plain( $answer );
		if ( ! is_array( $answer ) ) {
			return $answer;
		}
		$scrub = static function ( $reply ) use ( $calls ) {
			if ( is_array( $reply ) && array_key_exists( 'result', $reply ) && in_array( $reply['id'] ?? null, $calls, true ) ) {
				$reply['result'] = \Synenia\Output\Scrubber::structured( $reply['result'] );
			}
			return $reply;
		};
		return isset( $answer['jsonrpc'] ) || array_key_exists( 'result', $answer ) ? $scrub( $answer ) : array_map( $scrub, $answer );
	}

	/**
	 * Whether a call is journaled here. Pure.
	 *
	 * @param bool $in_pipeline Whether a Synenia call is running (it has its own journal).
	 * @param bool $from_ai     Whether the request is an AI's (MCP, or an application password).
	 * @param bool $has_targets Whether the entry says what the ability touches.
	 */
	public static function applies( bool $in_pipeline, bool $from_ai, bool $has_targets ): bool {
		return ! $in_pipeline && $from_ai && $has_targets;
	}

	/**
	 * @param string $name  Ability name.
	 * @param mixed  $input Input.
	 */
	public static function before( $name, $input = null ): void {
		$name = (string) $name;
		if ( 0 === strpos( $name, 'synenia/' ) || 0 === strpos( $name, 'mcp-adapter/' ) ) {
			return;
		}
		$from_ai = \Synenia\Storage\Traffic::is_mcp() || \Synenia\Connection\Passwords::via_password();
		if ( ! $from_ai || null !== Pipeline::current() ) {
			return;
		}
		$entry = self::watched()[ $name ] ?? null;
		if ( ! $entry || ! self::applies( false, true, is_callable( $entry['targets'] ) ) ) {
			return;
		}
		try {
			$call             = Call::make( new Observed_Ability( $entry['module'], $name, $entry['targets'] ), is_array( $input ) ? $input : array(), null );
			$session          = \Synenia\Storage\Caller::session();
			$call->session_id = '' !== $session ? $session : 'none';
			\Synenia\Plugin::journal()->begin( $call, $call->definition->targets( $call ) );
			self::$open[] = array(
				'name'    => $name,
				'call'    => $call,
				'creates' => $entry['creates'] ?? array(),
			);
		} catch ( \Throwable $e ) {
			// The state before could not be kept: the ability runs anyway (Synenia only watches),
			// and its row in MCP Activity has no change to undo.
			unset( $e );
		}
	}

	/**
	 * A post added while a watched ability runs: when the ability says it creates that type, the
	 * post goes in its journal entry as created (state before: none), so undo removes it.
	 *
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    The post.
	 * @param bool     $update  Whether it was an update.
	 */
	public static function created( $post_id, $post = null, $update = false ): void {
		if ( $update || ! $post instanceof \WP_Post || ! self::$open ) {
			return;
		}
		$run = self::$open[ count( self::$open ) - 1 ];
		if ( ! self::creates( $run['creates'] ?? array(), $post->post_type ) ) {
			return;
		}
		\Synenia\Plugin::journal()->add_created( $run['call'], \Synenia\Journal\Target::post( (int) $post_id ) );
	}

	/**
	 * The actions that tell a post was added => the method that takes it. WordPress adds a media
	 * file without wp_insert_post: it returns after add_attachment (#79, seen on beta.6). Pure.
	 *
	 * @return array<string, string>
	 */
	public static function created_hooks(): array {
		return array(
			'wp_insert_post' => 'created',
			'add_attachment' => 'attachment_added',
		);
	}

	/**
	 * A media file added while a watched ability runs.
	 *
	 * @param int $post_id Attachment.
	 */
	public static function attachment_added( $post_id ): void {
		if ( ! self::$open ) {
			return;
		}
		self::created( (int) $post_id, get_post( (int) $post_id ), false );
	}

	/** Whether a watched ability that says it creates these types created this post. Pure. */
	public static function creates( array $types, string $type ): bool {
		return '' !== $type && in_array( $type, $types, true );
	}

	/** @param string $name Ability name. */
	public static function after( $name ): void {
		self::finish( (string) $name );
	}

	/**
	 * WordPress 7.1+: the result of the ability before its output is checked. Results that end in
	 * an error have no after-action, so they are recorded here. A result that worked is recorded
	 * here too, so that its answer carries the ids of the change like the abilities of Synenia
	 * (issue #16); the after-action then finds nothing left to record.
	 *
	 * @param mixed       $result  Result.
	 * @param string      $name    Ability name.
	 * @param mixed       $input   Input.
	 * @param object|null $ability The ability (WP_Ability).
	 */
	public static function result( $result, $name = '', $input = null, $ability = null ) {
		$name = (string) $name;
		if ( ! is_wp_error( $result ) && self::scrubs( $name, \Synenia\Storage\Traffic::is_mcp() || \Synenia\Connection\Passwords::via_password(), null !== Pipeline::current() ) ) {
			$result = \Synenia\Output\Scrubber::structured( $result );
		}
		if ( ! self::running( $name ) ) {
			return $result;
		}
		self::finish( $name );
		// The data of a builder was not saved (second round of #19): the plugin would answer "done".
		$refused = \Synenia\Safety\Builder_Data_Guard::take_refusal();
		if ( null !== $refused ) {
			return new \WP_Error( 'synenia_builder_data_refused', $refused . ' Nothing of it was saved.' );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$ids    = self::last_ids( $name );
		$schema = is_object( $ability ) && method_exists( $ability, 'get_output_schema' ) ? (array) $ability->get_output_schema() : array();
		return self::with_change( $result, $schema, $ids );
	}

	/**
	 * The answer of a watched ability with the "change" key of Synenia ({ids, undo}), when something
	 * was recorded and the output schema of the plugin takes a key more: an answer the plugin's own
	 * check would refuse, or a list, or one that already has "change", is left as it is (the ids
	 * are then read with synenia/list-changes). Pure.
	 *
	 * @param mixed $result The answer of the ability.
	 * @param array $schema Its output schema.
	 * @param int[] $ids    Ids of the change.
	 * @return mixed
	 */
	public static function with_change( $result, array $schema, array $ids ) {
		if ( ! $ids || ! is_array( $result ) || array_key_exists( 'change', $result ) ) {
			return $result;
		}
		if ( $result && array_keys( $result ) === range( 0, count( $result ) - 1 ) ) {
			return $result;
		}
		if ( $schema && ( ( isset( $schema['type'] ) && 'object' !== $schema['type'] ) || false === ( $schema['additionalProperties'] ?? true ) ) ) {
			return $result;
		}
		$result['change'] = array(
			'ids'  => array_values( array_map( 'intval', $ids ) ),
			'undo' => 'synenia/undo-change',
		);
		return $result;
	}

	private static function running( string $name ): bool {
		foreach ( self::$open as $run ) {
			if ( $run['name'] === $name ) {
				return true;
			}
		}
		return false;
	}

	/** @return int[] The ids recorded for the last end of this ability (still kept for the call log). */
	private static function last_ids( string $name ): array {
		for ( $i = count( self::$done ) - 1; $i >= 0; $i-- ) {
			if ( self::$done[ $i ]['name'] === $name ) {
				return self::$done[ $i ]['ids'];
			}
		}
		return array();
	}

	/** Records what changed, also when the ability failed half way: a partial change can be undone too. */
	private static function finish( string $name ): void {
		for ( $i = count( self::$open ) - 1; $i >= 0; $i-- ) {
			if ( self::$open[ $i ]['name'] !== $name ) {
				continue;
			}
			$call = self::$open[ $i ]['call'];
			array_splice( self::$open, $i, 1 );
			try {
				$change = \Synenia\Plugin::journal()->commit( $call );
			} catch ( \Throwable $e ) {
				$change = null;
			}
			self::$done[] = array(
				'name'    => $name,
				'call_id' => $call->id,
				'ids'     => $change ? array_map( 'intval', (array) $change['ids'] ) : array(),
			);
			return;
		}
	}

	/** Abilities that never reported an end (errors on WordPress 6.9). */
	public static function flush(): void {
		foreach ( self::$open as $run ) {
			self::finish( $run['name'] );
		}
	}

	/**
	 * The journal outcome of the watched ability that just ended, for its row in the call log.
	 *
	 * @return array{call_id: string, ids: int[]}|null
	 */
	public static function take( string $name ): ?array {
		foreach ( self::$done as $i => $done ) {
			if ( $done['name'] === $name ) {
				array_splice( self::$done, $i, 1 );
				return array(
					'call_id' => $done['call_id'],
					'ids'     => $done['ids'],
				);
			}
		}
		return null;
	}
}
