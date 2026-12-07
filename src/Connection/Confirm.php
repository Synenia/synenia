<?php
/**
 * The person confirms, not the AI.
 *
 * A change that needs consent runs with confirm=true, which the AI passes: Synenia trusts that it
 * asked. The tool synenia-confirm asks the person instead, in a dialog of their program (MCP
 * 2026-07-28, elicitation): the AI names the ability and its input, the program shows what would
 * happen, and the change runs only when the person accepts. The answer comes back with a state
 * signed here, so what runs is exactly what was shown.
 *
 * With the setting "person_confirms" on, confirm=true passed by an AI is refused: these changes
 * go through this tool or are made from wp-admin.
 */

namespace Synenia\Connection;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Pipeline;
use Synenia\Kernel\Risk;
use Synenia\Modules\Module_Registry;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Confirm {

	const TOOL     = 'synenia-confirm';
	const REVISION = '2026-07-28';
	const REQUEST  = 'approve';
	const TTL      = 900;
	const PLAN_MAX = 1500;

	/** @var array{0: string, 1: string, 2: ?int}|null Ability, input hash and rows shown (#183) the person approved in this request. */
	private static $granted = null;

	// ---- Pure ----------------------------------------------------------------------------------

	/** Order-independent hash of an ability and its input. */
	public static function fingerprint( string $ability, array $input ): string {
		unset( $input['confirm'], $input['dry_run'] );
		return hash( 'sha256', $ability . '|' . (string) json_encode( self::sorted( $input ) ) );
	}

	private static function sorted( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		ksort( $value );
		return array_map( array( __CLASS__, 'sorted' ), $value );
	}

	/**
	 * The state sent with the question: "expiry.rows.signature" over the user, the site of the
	 * network, the ability, its input and the rows of the job the dialog showed (#183; "n": none).
	 */
	public static function state( int $user, string $ability, array $input, int $expiry, string $key, int $blog = 0, ?int $rows = null ): string {
		$head = $expiry . '.' . ( null === $rows ? 'n' : (string) max( 0, $rows ) );
		return $head . '.' . hash_hmac( 'sha256', $head . '|' . $user . '|' . $blog . '|' . self::fingerprint( $ability, $input ), $key );
	}

	/** Whether a state that came back is the one of this user, site, ability and input, and is not expired. */
	public static function valid_state( string $state, int $user, string $ability, array $input, int $now, string $key, int $blog = 0 ): bool {
		$parts = explode( '.', $state );
		if ( '' === $key || 3 !== count( $parts ) || ! ctype_digit( $parts[0] ) || (int) $parts[0] < $now || ( 'n' !== $parts[1] && ! ctype_digit( $parts[1] ) ) ) {
			return false;
		}
		return hash_equals( self::state( $user, $ability, $input, (int) $parts[0], $key, $blog, 'n' === $parts[1] ? null : (int) $parts[1] ), $state );
	}

	/** The rows of the job a state says the dialog showed; null when it showed none. Read it only on a valid state. Pure. */
	public static function state_rows( string $state ): ?int {
		$parts = explode( '.', $state );
		return 3 === count( $parts ) && ctype_digit( $parts[1] ) ? (int) $parts[1] : null;
	}

	/**
	 * What the person answered: true (accepted and ticked), false (declined, cancelled, not
	 * ticked), null (no answer in the request).
	 *
	 * @param mixed $responses Input responses of the request, decoded.
	 */
	public static function answer( $responses ): ?bool {
		$responses = json_decode( (string) json_encode( $responses ), true );
		$one       = is_array( $responses ) ? ( $responses[ self::REQUEST ] ?? null ) : null;
		if ( ! is_array( $one ) ) {
			return null;
		}
		return 'accept' === ( $one['action'] ?? '' ) && true === ( $one['content']['approve'] ?? null );
	}

	/** The question for the person, as the input request of an MCP tool result (text: Confirm_Text::message()). */
	public static function question( string $message ): array {
		return array(
			self::REQUEST => array(
				'method' => 'elicitation/create',
				'params' => array(
					'mode'            => 'form',
					'message'         => $message,
					'requestedSchema' => array(
						'type'       => 'object',
						'properties' => array(
							'approve' => array(
								'type'        => 'boolean',
								'title'       => 'Yes, do it',
								'description' => 'Tick to make the change described above.',
								'default'     => false,
							),
						),
						'required'   => array( 'approve' ),
					),
				),
			),
		);
	}

	// ---- This site -----------------------------------------------------------------------------

	/**
	 * The tools a client is shown: without synenia-confirm for a client on an older protocol, which
	 * could only be told that the dialog cannot be shown.
	 *
	 * @param mixed $list   Tool records.
	 * @param mixed $schema Selected schema.
	 * @return mixed
	 */
	public static function only_where_usable( $list, $schema ) {
		try {
			if ( ! is_array( $list ) || ! is_object( $schema ) || ! method_exists( $schema, 'version' ) || self::REVISION === $schema->version() ) {
				return $list;
			}
			return array_values(
				array_filter(
					$list,
					static function ( $tool ): bool {
						$data = is_object( $tool ) && method_exists( $tool, 'jsonSerialize' ) ? $tool->jsonSerialize() : $tool;
						$data = is_array( $data ) ? $data : (array) $data;
						return self::TOOL !== ( $data['name'] ?? '' );
					}
				)
			);
		} catch ( \Throwable $e ) {
			return $list;
		}
	}

	/**
	 * Whether this call needs confirmation, by the rule of the Confirmation routine of the pipeline
	 * that runs it (the same answer the pipeline gives). A pipeline without that routine: by the risk.
	 */
	public static function asks( Ability $ability, array $input, Pipeline $pipeline ): bool {
		$routine = $pipeline->routine( \Synenia\Kernel\Routines::CONFIRMATION );
		if ( ! $routine instanceof \Synenia\Kernel\Routines\Confirmation ) {
			return 'confirm' === Risk::consent( $ability->risk );
		}
		return $routine->asks( Call::make( $ability, $input, null ) );
	}

	/** Whether the person approved exactly this call, in this request. */
	public static function granted( Call $call ): bool {
		return null !== self::$granted && self::$granted[0] === $call->ability && self::$granted[1] === self::fingerprint( $call->ability, (array) $call->input );
	}

	/** #183 (1): the rows of the job the person saw in the dialog of the call they approved in this request; null: none. */
	public static function shown_rows(): ?int {
		return null === self::$granted ? null : self::$granted[2];
	}

	/** Whether on this site an AI may not confirm by itself (and the request comes from an AI). */
	public static function person_required(): bool {
		return (bool) \Synenia\Policy\Settings::get( 'person_confirms' ) && Passwords::via_password();
	}

	/** Line 1 of the dialog, with the names read on this site (#80). */
	private static function what( Ability $ability, array $input ): string {
		$short = (string) preg_replace( '#^synenia/#', '', $ability->full_name() );
		return Confirm_Text::what( $short, $ability->label, $input, self::names( $input, Confirm_Text::reads_post( $short, $ability->post_field ) ) );
	}

	/**
	 * Whether Synenia can undo the change: the journal keeps the state before (the ability says what
	 * it touches), the ability is not one that cannot go back (WordPress core, code that runs), and
	 * its plan does not say that no copy is kept ("backup": false).
	 *
	 * @param mixed $plan The dry-run plan of the call.
	 */
	public static function undoable( Ability $ability, $plan = null ): bool {
		if ( ! $ability->declares_targets() || in_array( $ability->risk, array( Risk::IRREVERSIBLE, Risk::POWER ), true ) ) {
			return false;
		}
		// #108: the plan says when no copy is kept (update-plugin with allow_no_backup, a file over 10 MB).
		return ! ( is_array( $plan ) && array_key_exists( 'backup', $plan ) && false === $plan['backup'] );
	}

	/**
	 * The names a person knows for what the input points at: "the page “Download”", the name of a
	 * plugin or theme, "the site footer". Empty where nothing is found: the value sent is shown.
	 *
	 * @param array       $input    The input of the call.
	 * @param string|null $post_key The field that holds the id of a post, or null when none does.
	 * @return array<string, string>
	 */
	private static function names( array $input, ?string $post_key = 'id' ): array {
		$out = array();
		try {
			$id = $input['id'] ?? null;
			if ( null !== $post_key && is_numeric( $input[ $post_key ] ?? null ) && function_exists( 'get_post' ) ) {
				// #108: only where the ability says that the field is a post (not the id of a redirect).
				$post = get_post( (int) $input[ $post_key ] );
				if ( $post ) {
					$type        = get_post_type_object( $post->post_type );
					$kind        = $type ? strtolower( (string) $type->labels->singular_name ) : $post->post_type;
					$title       = '' !== trim( (string) $post->post_title ) ? $post->post_title : '#' . $post->ID;
					$out['post'] = 'the ' . $kind . ' “' . wp_strip_all_tags( $title ) . '”';
				}
			} elseif ( is_string( $id ) && false !== strpos( $id, '//' ) && function_exists( 'get_block_template' ) ) {
				$part = get_block_template( $id, 'wp_template_part' );
				$tpl  = $part ? $part : get_block_template( $id, 'wp_template' );
				if ( $tpl ) {
					$area            = $part ? (string) ( $part->area ?? '' ) : '';
					$out['template'] = in_array( $area, array( 'header', 'footer' ), true )
						? 'the site ' . $area . ' (shown on every page)'
						: 'the ' . ( $part ? 'template part' : 'template' ) . ' “' . wp_strip_all_tags( (string) $tpl->title ) . '”';
				}
			}
			$plugin = $input['plugin'] ?? null;
			if ( is_string( $plugin ) && '' !== $plugin ) {
				if ( ! function_exists( 'get_plugins' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				$all = get_plugins();
				if ( isset( $all[ $plugin ]['Name'] ) ) {
					$out['plugin'] = (string) $all[ $plugin ]['Name'];
				}
			}
			$theme = $input['theme'] ?? null;
			if ( is_string( $theme ) && '' !== $theme && function_exists( 'wp_get_theme' ) ) {
				$found = wp_get_theme( $theme );
				if ( $found->exists() ) {
					$out['theme'] = (string) $found->get( 'Name' );
				}
			}
			// #108: the site of a network whose tables are changed (search-replace with site).
			$site = $input['site'] ?? null;
			if ( is_numeric( $site ) && (int) $site > 0 && function_exists( 'is_multisite' ) && is_multisite() && (int) $site !== (int) get_current_blog_id() ) {
				$details = get_site( (int) $site );
				if ( $details ) {
					$out['network'] = 'of the site ' . (int) $site . ' of the network (' . $details->domain . rtrim( $details->path, '/' ) . ')';
				}
			}
		} catch ( \Throwable $e ) {
			unset( $e ); // A name not found: the dialog shows the value sent.
		}
		return $out;
	}

	private static function key(): string {
		return function_exists( 'wp_salt' ) ? wp_salt( 'nonce' ) : '';
	}

	/**
	 * The tool, for the servers of Synenia. Empty when the Adapter cannot carry it.
	 *
	 * @return object[]
	 */
	public static function tools( Module_Registry $registry, Pipeline $pipeline ): array {
		if ( ! class_exists( '\WP\MCP\Domain\Tools\McpTool' ) || ! class_exists( '\WP\MCP\Domain\Tools\McpInputRequired' ) ) {
			return array();
		}
		try {
			$tool = \WP\MCP\Domain\Tools\McpTool::fromArray(
				array(
					'name'        => self::TOOL,
					'title'       => 'Ask the person to confirm a change',
					'description' => 'Runs a Synenia ability that needs confirmation (the ones that accept confirm) after the person approves it in a dialog of their program: pass the full name of the ability and its input, without confirm. The dialog shows what would happen; the change runs only if the person accepts. Prefer this to confirm=true whenever your program can show the dialog (MCP 2026-07-28 with elicitation); where it cannot, the answer says so.',
					'inputSchema' => array(
						'type'       => 'object',
						'properties' => array(
							'ability' => array(
								'type'        => 'string',
								'description' => 'Full name of the ability, e.g. "synenia/delete-plugin".',
							),
							'input'   => array(
								'type'        => 'object',
								'description' => 'The input of that ability, without confirm and dry_run.',
							),
						),
						'required'   => array( 'ability' ),
					),
					'handler'     => static fn( $args = null, $context = null ) => self::handle( is_array( $args ) ? $args : (array) $args, $context, $registry, $pipeline ),
					'permission'  => static fn(): bool => is_user_logged_in(),
					'annotations' => array( 'destructiveHint' => true ),
				)
			);
			return is_object( $tool ) && ! ( $tool instanceof WP_Error ) ? array( $tool ) : array();
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * @param array $args    ability, input.
	 * @param mixed $context \WP\MCP\Domain\Tools\McpToolCallContext, or null.
	 * @return mixed Data, a WP_Error, or the request for the answer of the person.
	 */
	public static function handle( array $args, $context, Module_Registry $registry, Pipeline $pipeline ) {
		$name    = is_string( $args['ability'] ?? null ) ? $args['ability'] : '';
		$input   = json_decode( (string) wp_json_encode( $args['input'] ?? array() ), true );
		$input   = is_array( $input ) ? $input : array();
		$ability = $registry->abilities()[ $name ] ?? null;
		unset( $input['confirm'], $input['dry_run'] );
		if ( ! $ability instanceof Ability ) {
			return new WP_Error( 'synenia_bad_input', 'Not a Synenia ability open on this site: ' . $name . '. Pass its full name, e.g. "synenia/delete-plugin".' );
		}
		if ( ! self::asks( $ability, $input, $pipeline ) ) {
			return new WP_Error( 'synenia_bad_input', $name . ' does not need confirmation: call it directly.' );
		}
		$asks = is_object( $context ) && method_exists( $context, 'client_supports_elicitation' ) && $context->client_supports_elicitation( 'form' );
		if ( ! $asks ) {
			return new WP_Error(
				'synenia_cannot_ask',
				self::person_required()
					? 'This program cannot show the person a confirmation dialog (it needs MCP 2026-07-28 with elicitation), and on this site an AI may not confirm such a change by itself. Tell the user: they can make the change from wp-admin, or use a program that shows the dialog.'
					: 'This program cannot show the person a confirmation dialog (it needs MCP 2026-07-28 with elicitation). Describe the change to the user, get their explicit approval, then call ' . $name . ' with confirm=true.'
			);
		}

		$user  = (int) get_current_user_id();
		$state = method_exists( $context, 'request_state' ) ? (string) $context->request_state() : '';
		$reply = method_exists( $context, 'input_responses' ) ? self::answer( $context->input_responses() ) : null;
		if ( null !== $reply && '' !== $state ) {
			if ( ! self::valid_state( $state, $user, $name, $input, time(), self::key(), (int) get_current_blog_id() ) ) {
				return new WP_Error( 'synenia_confirm_expired', 'The confirmation does not match this change or is older than 15 minutes. Call ' . self::TOOL . ' again: the person is asked again.' );
			}
			if ( ! $reply ) {
				\Synenia\Storage\Call_Log::record_event( 'confirm-declined', array( 'ability' => $name ) );
				return array(
					'approved' => false,
					'message'  => 'The person said no to: ' . rtrim( self::what( $ability, $input ), '.' ) . '. Nothing was done. Do not try another way: ask them what they want instead.',
				);
			}
			self::$granted = array( $name, self::fingerprint( $name, $input ), self::state_rows( $state ) );
			try {
				$output = $pipeline->run( $ability, $input + array( 'confirm' => true ) )->to_output();
			} finally {
				self::$granted = null;
			}
			return is_wp_error( $output ) ? $output : array(
				'approved' => true,
				'by'       => 'the person, in their program',
				'result'   => $output,
			);
		}

		// First round: what would happen, then the question.
		$preview = $pipeline->run( $ability, $input + array( 'dry_run' => true ) )->to_output();
		if ( is_wp_error( $preview ) ) {
			return $preview; // It would fail (writing off, role, bad input): nothing to ask.
		}
		$data = is_array( $preview ) && isset( $preview['data'] ) ? $preview['data'] : $preview;
		if ( is_array( $data ) && isset( $data['would_fail'] ) && is_scalar( $data['would_fail'] ) ) {
			// #108: the change would fail anyway: nothing to ask the person.
			return new WP_Error( 'synenia_would_fail', 'This change would fail, so the person was not asked: ' . $data['would_fail'] );
		}
		$plan = (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( strlen( $plan ) > self::PLAN_MAX ) {
			$plan = substr( $plan, 0, self::PLAN_MAX ) . "\n…";
		}
		$short   = (string) preg_replace( '#^synenia/#', '', $name );
		$reason  = $args['reason'] ?? ( $args['input']['reason'] ?? '' );
		$rows    = null;
		if ( $ability->declares_job() ) {
			try {
				$rows = $ability->job_total( Call::make( $ability, $input, null ) );
			} catch ( \Throwable $e ) {
				$rows = null;
			}
		}
		$message = Confirm_Text::message(
			(string) wp_parse_url( home_url(), PHP_URL_HOST ),
			self::what( $ability, $input ),
			Confirm_Text::where( $short ),
			self::undoable( $ability, $data ),
			is_string( $reason ) ? $reason : '',
			$name,
			$plan,
			$rows
		);
		return new \WP\MCP\Domain\Tools\McpInputRequired(
			self::question( $message ),
			self::state( $user, $name, $input, time() + self::TTL, self::key(), (int) get_current_blog_id(), $rows )
		);
	}
}
