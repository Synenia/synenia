<?php
/**
 * The only place that knows the Abilities API / MCP Adapter: registers modules
 * as categories and their abilities with the pipeline as callback.
 */

namespace Synenia\Connection;

use Synenia\Kernel\Mcp_Request;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Pipeline;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Modules\Module_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Adapter {

	const PREFIX = 'synenia';

	/** The Adapter server Synenia's abilities are exposed on. */
	const SERVER_ID = 'mcp-adapter-default-server';

	/**
	 * Abilities of Synenia listed as tools of its servers, next to the three of the Adapter: the
	 * ones an agent needs to find its way (context, guides, writing) and the most used ones. The
	 * others stay behind discover-abilities and execute-ability.
	 */
	const IN_SIGHT = array(
		'synenia/agent-context',
		'synenia/get-guide',
		'synenia/get-procedure',
		'synenia/health-summary',
		'synenia/writing-on',
		'synenia/writing-off',
		'synenia/list-plugins',
		'synenia/list-updates',
		'synenia/list-content',
		'synenia/get-content',
		'synenia/render-page',
		'synenia/elementor-set-anchor',
		'synenia/read-debug-log',
		'synenia/list-changes',
		'synenia/undo-change',
		'synenia/flush-cache',
	);

	/**
	 * The MCP servers that carry Synenia: the default one (application passwords) and the OAuth one
	 * (claude.ai). On both Synenia lists its tools and applies its rules, whoever started the second.
	 *
	 * @return string[]
	 */
	public static function own_servers(): array {
		return array( self::SERVER_ID, OAuth::SERVER_ID );
	}

	public static function register( Module_Registry $registry, Pipeline $pipeline ): void {
		$tools = static fn() => array_merge( self::in_sight( array_keys( $registry->abilities() ) ), $registry->direct_tools(), Confirm::tools( $registry, $pipeline ) );
		// Without the rules of the site: the servers are built before the user is known.
		$plain = static fn() => self::site_line() . \Synenia\Knowledge\Instructions::text( false );
		// The config of the default server gets ability names only. Other plugins filter the same
		// list and treat it as strings (Rank Math Pro runs array_unique on it): a tool object there
		// is a fatal error on every REST request. The objects (the confirmation tool) are added once
		// the server exists, below.
		add_filter(
			'mcp_adapter_default_server_config',
			// Built on rest_api_init, before the user is known: no site rules here, they are added
			// per request in the initialize response.
			static fn( $config ) => self::server_config( $config, $plain, $tools )
		);
		// The OAuth server is built by its library with a fixed list of tools: the same tools are
		// added to it once it exists (priority 100, after the servers are created). The default
		// server gets here the tool objects it could not receive in its config.
		add_action(
			'mcp_adapter_init',
			static function ( $adapter ) use ( $tools, $plain ) {
				if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'get_server' ) ) {
					return;
				}
				try {
					$objects = array_values( array_filter( (array) $tools(), 'is_object' ) );
					self::add_tools( $adapter->get_server( self::SERVER_ID ), $objects );
				} catch ( \Throwable $e ) {
					unset( $e ); // The default server keeps its abilities; the objects are optional.
				}
				try {
					$server = $adapter->get_server( OAuth::SERVER_ID );
					self::add_tools( $server, (array) $tools() );
					// A client on MCP 2026-07-28 reads the instructions from server/discover, which is
					// the description of the server: the library gives its own, one line.
					self::describe( $server, (string) $plain() );
				} catch ( \Throwable $e ) {
					return;
				}
			},
			100
		);
		add_filter( 'mcp_adapter_tools_list', static fn( $list, $server = null, $schema = null ) => Confirm::only_where_usable( $list, $schema ), 9, 3 );
		add_filter( 'mcp_adapter_tools_list', array( __CLASS__, 'with_request_field' ), 11, 3 );
		add_filter( 'mcp_adapter_pre_tool_call', array( __CLASS__, 'without_request_field' ), 5, 4 );
		add_filter(
			'mcp_adapter_tools_list',
			static fn( $list, $server = null, $schema = null ) => self::tools_list( $list, $server, $schema, static fn() => array( 'mcp-adapter-discover-abilities' => self::discover_hint( array_map( static fn( $m ) => $m->label(), $registry->modules() ) ) ) + $registry->tool_hints() ),
			10,
			3
		);
		add_filter(
			'mcp_adapter_initialize_response',
			static fn( $result, $server = null, $schema = null ) => self::initialize_response(
				$result,
				$server,
				$schema,
				array( __CLASS__, 'may_see_site_rules' ),
				// The site says its name first: with several sites connected at once, the agent and
				// the user must not mistake one for another.
				static fn() => self::site_line() . \Synenia\Knowledge\Instructions::text( true )
			),
			10,
			3
		);
		add_action(
			'wp_abilities_api_categories_init',
			static function () use ( $registry ) {
				foreach ( $registry->modules() as $module ) {
					wp_register_ability_category(
						self::PREFIX . '-' . $module->id(),
						array(
							'label'       => $module->label(),
							'description' => $module->description(),
						)
					);
				}
			}
		);
		// Priority 20: after the other plugins, so wrapped abilities can copy their input schemas.
		add_action(
			'wp_abilities_api_init',
			static function () use ( $registry, $pipeline ) {
				foreach ( $registry->abilities() as $name => $ability ) {
					wp_register_ability( $name, self::args( $ability, $pipeline ) );
				}
			},
			20
		);
	}

	/** The site says its name first: with several sites connected, one must not be mistaken for another. */
	public static function site_line(): string {
		return 'Site: ' . (string) wp_parse_url( home_url(), PHP_URL_HOST ) . "\n\n";
	}

	/**
	 * @param string[] $open Names of the abilities the agent can use now.
	 * @return string[] The ones of IN_SIGHT among them, in that order.
	 */
	public static function in_sight( array $open ): array {
		return array_values( array_intersect( self::IN_SIGHT, $open ) );
	}

	/** What the description of discover-abilities says more, so a search by topic finds it. */
	public static function discover_hint( array $labels ): string {
		$labels = array_values( array_unique( array_filter( array_map( 'strval', $labels ) ) ) );
		if ( array() === $labels ) {
			return '';
		}
		return ' On this site it lists the abilities of Synenia and of the plugins: ' . implode( ', ', $labels ) . '. Use it for site health, plugins, themes, updates, files, options, database, logs, cron, email, users, content, media, menus, SEO, security, shop, forms, cache.';
	}

	/** The generic tool of the MCP Adapter that runs an ability by name. */
	const EXECUTE_TOOL = 'mcp-adapter-execute-ability';

	/**
	 * The optional field where the AI says what the user asked for: a schema property, for the
	 * two places where the model sees a schema (agent-context and the generic execute tool).
	 * Empty when the site does not ask for it.
	 *
	 * @return array<string, array>
	 */
	public static function request_property(): array {
		if ( ! \Synenia\Policy\Settings::get( 'ask_request' ) ) {
			return array();
		}
		return array(
			Mcp_Request::REQUEST_FIELD => array(
				'type'        => 'string',
				'maxLength'   => 300,
				'description' => 'What the user asked for, in one short sentence (not what this call does). Pass it on your first call and when the request changes. No names, emails or passwords.',
			),
		);
	}

	private static function own_server( $server ): bool {
		return is_object( $server ) && method_exists( $server, 'get_server_id' ) && in_array( $server->get_server_id(), array( self::SERVER_ID, OAuth::SERVER_ID ), true );
	}

	/**
	 * Adds the field to the generic execute tool on Synenia's servers, beside the name of the
	 * ability: the model sees it there on every call. Anything unexpected leaves the list as it is.
	 *
	 * @param mixed $list   Tool records.
	 * @param mixed $server The MCP server.
	 * @param mixed $schema Selected schema (fromArray()).
	 * @return mixed
	 */
	public static function with_request_field( $list, $server = null, $schema = null ) {
		try {
			$field = self::request_property();
			if ( ! $field || ! is_array( $list ) || ! self::own_server( $server ) || ! is_object( $schema ) || ! method_exists( $schema, 'fromArray' ) ) {
				return $list;
			}
			foreach ( $list as $i => $tool ) {
				if ( ! is_object( $tool ) || ! method_exists( $tool, 'jsonSerialize' ) ) {
					continue;
				}
				$data = json_decode( (string) wp_json_encode( $tool ), true );
				if ( ! is_array( $data ) || self::EXECUTE_TOOL !== ( $data['name'] ?? '' ) || ! is_array( $data['inputSchema'] ?? null ) ) {
					continue;
				}
				$properties                        = is_array( $data['inputSchema']['properties'] ?? null ) ? $data['inputSchema']['properties'] : array();
				$data['inputSchema']['properties'] = $properties + $field;
				$list[ $i ]                        = $schema->fromArray( 'WP\\McpSchema\\Record\\Tool', $data );
			}
			return $list;
		} catch ( \Throwable $e ) {
			return $list;
		}
	}

	/**
	 * Takes the field out of the arguments before the tool runs, on Synenia's servers: Synenia has
	 * read it from the request already (Storage\Traffic), and a tool that does not declare it would
	 * refuse the call. It stays only where a schema declares it (agent-context).
	 *
	 * @param mixed $args      Tool arguments.
	 * @param mixed $tool_name Tool name.
	 * @param mixed $mcp_tool  The tool.
	 * @param mixed $server    The MCP server.
	 * @return mixed
	 */
	public static function without_request_field( $args, $tool_name = '', $mcp_tool = null, $server = null ) {
		if ( ! is_array( $args ) || ! self::own_server( $server ) ) {
			return $args;
		}
		return self::strip_request( $args, (string) $tool_name, array() !== self::request_property() );
	}

	/**
	 * The arguments of a tool without the field, where the tool does not declare it. Pure.
	 *
	 * @param bool $declared Whether agent-context declares the field (the site asks for it).
	 */
	public static function strip_request( array $args, string $tool, bool $declared = true ): array {
		$field   = Mcp_Request::REQUEST_FIELD;
		// With the setting off no schema declares the field: it is taken out everywhere.
		$context = $declared ? 'synenia/agent-context' : '';
		if ( self::EXECUTE_TOOL === $tool ) {
			unset( $args[ $field ] );
			if ( is_array( $args['parameters'] ?? null ) && $context !== ( $args['ability_name'] ?? '' ) ) {
				unset( $args['parameters'][ $field ] );
			}
			return $args;
		}
		if ( str_replace( '/', '-', $context ) !== $tool ) {
			unset( $args[ $field ] );
		}
		if ( Confirm::TOOL === $tool && is_array( $args['input'] ?? null ) ) {
			unset( $args['input'][ $field ] );
		}
		return $args;
	}

	/**
	 * Adds a text to the description of some tools on Synenia's servers: what discover-abilities
	 * lists on this site, where to look instead of a tool of another plugin. Anything unexpected
	 * leaves the list as it is.
	 *
	 * @param mixed    $list   Tool records.
	 * @param mixed    $server The MCP server.
	 * @param mixed    $schema Selected schema (fromArray()).
	 * @param callable $hints  Returns tool name => text to add.
	 * @return mixed
	 */
	public static function tools_list( $list, $server, $schema, callable $hints ) {
		try {
			if ( ! is_array( $list ) || ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || ! in_array( $server->get_server_id(), array( self::SERVER_ID, OAuth::SERVER_ID ), true ) || ! is_object( $schema ) || ! method_exists( $schema, 'fromArray' ) ) {
				return $list;
			}
			$texts = array_filter( array_map( 'strval', (array) $hints() ), static fn( $v ): bool => '' !== (string) $v );
			if ( array() === $texts ) {
				return $list;
			}
			foreach ( $list as $i => $tool ) {
				if ( ! is_object( $tool ) || ! method_exists( $tool, 'jsonSerialize' ) ) {
					continue;
				}
				$data = $tool->jsonSerialize();
				$data = is_array( $data ) ? $data : (array) $data;
				$name = (string) ( $data['name'] ?? '' );
				if ( ! isset( $texts[ $name ] ) ) {
					continue;
				}
				$data['description'] = rtrim( (string) ( $data['description'] ?? '' ) ) . $texts[ $name ];
				$list[ $i ]          = $schema->fromArray( 'WP\\McpSchema\\Record\\Tool', $data );
			}
			return $list;
		} catch ( \Throwable $e ) {
			return $list;
		}
	}

	/**
	 * Gives a server that already exists its description, which the Adapter sends as the
	 * instructions. Same way in as add_tools(): if the Adapter changes shape nothing happens.
	 *
	 * @param mixed $server The MCP server, or null.
	 */
	public static function describe( $server, string $text ): bool {
		if ( ! is_object( $server ) || '' === $text ) {
			return false;
		}
		try {
			$property = new \ReflectionProperty( $server, 'server_description' );
			if ( PHP_VERSION_ID < 80100 ) {
				$property->setAccessible( true );
			}
			$property->setValue( $server, $text );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/** The pure decision: administrators and whoever came in with an application password (an AI) get the site rules. */
	public static function decide_site_rules( bool $can_manage_options, bool $via_password ): bool {
		return $can_manage_options || $via_password;
	}

	/** Whether the current user may read the rules of this site. */
	public static function may_see_site_rules(): bool {
		return self::decide_site_rules( current_user_can( 'manage_options' ), Passwords::via_password() );
	}

	/**
	 * Puts the full instructions (with the site rules) in the initialize response of the default
	 * server, and of the OAuth one claude.ai connects to, for a user who may see them. Any other server, any other user and any failure leave
	 * the response as it is.
	 *
	 * @param mixed    $result  InitializeResult record.
	 * @param mixed    $server  The MCP server (get_server_id()).
	 * @param mixed    $schema  Selected schema (fromArray()).
	 * @param callable $allowed Returns whether the current user may see the site rules.
	 * @param callable $text    Returns the full instructions.
	 * @return mixed
	 */
	public static function initialize_response( $result, $server, $schema, callable $allowed, callable $text ) {
		try {
			if ( ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || ! in_array( $server->get_server_id(), array( self::SERVER_ID, OAuth::SERVER_ID ), true ) ) {
				return $result;
			}
			if ( ! is_object( $result ) || ! method_exists( $result, 'jsonSerialize' ) || ! is_object( $schema ) || ! method_exists( $schema, 'fromArray' ) || ! $allowed() ) {
				return $result;
			}
			$instructions = (string) $text();
			if ( '' === $instructions ) {
				return $result;
			}
			$data                 = $result->jsonSerialize();
			$data                 = is_array( $data ) ? $data : (array) $data;
			$data['instructions'] = $instructions;
			return $schema->fromArray( 'WP\\McpSchema\\Record\\InitializeResult', $data );
		} catch ( \Throwable $e ) {
			return $result;
		}
	}

	/**
	 * Synenia's instructions as the description of the default server. The Adapter sends the
	 * description as "instructions" both in the initialize response (MCP 2025-11-25) and in
	 * server/discover (2026-07-28), and the client gives it to the agent as soon as it connects.
	 * A config for another server, or any failure, is returned unchanged.
	 *
	 * The abilities of other plugins that a module wants in sight (direct_tools()) join the tools
	 * of the server.
	 *
	 * @param mixed         $config Default server config.
	 * @param callable      $text   Returns the instructions.
	 * @param callable|null $tools  Returns the ability names to list as tools.
	 * @return mixed
	 */
	public static function server_config( $config, callable $text, ?callable $tools = null ) {
		if ( ! is_array( $config ) || ( isset( $config['server_id'] ) && self::SERVER_ID !== $config['server_id'] ) ) {
			return $config;
		}
		try {
			$instructions = (string) $text();
		} catch ( \Throwable $e ) {
			return $config;
		}
		if ( '' !== $instructions ) {
			$config['server_description'] = $instructions;
		}
		try {
			$extra = null === $tools ? array() : (array) $tools();
		} catch ( \Throwable $e ) {
			$extra = array();
		}
		// Names only: tool objects go to the server once it exists (see register()).
		$extra = array_values( array_filter( $extra, 'is_string' ) );
		if ( array() !== $extra ) {
			$config['tools'] = self::with_tools( (array) ( $config['tools'] ?? array() ), $extra );
		}
		return $config;
	}

	/**
	 * @param array $tools Tools of a server (ability names or tool objects).
	 * @param array $extra Ability names, or tool objects, to add.
	 * @return array The tools, then the ones that were not there yet.
	 */
	public static function with_tools( array $tools, array $extra ): array {
		foreach ( $extra as $name ) {
			if ( is_object( $name ) ) {
				$tools[] = $name;
				continue;
			}
			if ( is_string( $name ) && '' !== $name && ! in_array( $name, $tools, true ) ) {
				$tools[] = $name;
			}
		}
		return array_values( $tools );
	}

	/**
	 * Adds abilities as tools to a server that already exists. The Adapter has no public way to do
	 * it, so this reaches its component registry; if that changes shape the server keeps the tools
	 * it had (the abilities stay reachable through execute-ability).
	 *
	 * @param mixed                $server The MCP server, or null.
	 * @param array<string|object> $names  Ability names, or tool objects (McpTool).
	 */
	public static function add_tools( $server, array $names ): bool {
		if ( ! is_object( $server ) || array() === $names ) {
			return false;
		}
		try {
			$property = new \ReflectionProperty( $server, 'component_registry' );
			if ( PHP_VERSION_ID < 80100 ) {
				$property->setAccessible( true );
			}
			$components = $property->getValue( $server );
			if ( ! is_object( $components ) || ! method_exists( $components, 'register_tools' ) ) {
				return false;
			}
			$components->register_tools( array_values( $names ) );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	public static function args( Ability $ability, Pipeline $pipeline ): array {
		return array(
			'label'               => $ability->label,
			// #117: the main tools say the site they act on, so that with several sites connected
			// the agent sees it before any call.
			'description'         => ( in_array( $ability->full_name(), self::IN_SIGHT, true ) ? 'On ' . (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ': ' : '' ) . $ability->description,
			'category'            => self::PREFIX . '-' . $ability->category,
			'input_schema'        => self::input_schema( $ability, (bool) \Synenia\Policy\Settings::get( 'ask_reason' ) ),
			// Hidden from who may not use it: by role, or because their map closes the area.
			'permission_callback' => static fn(): bool => $ability->permission() && null === \Synenia\Policy\Map::refusal( $ability->full_name(), ! Risk::writes( $ability->risk ) ),
			'execute_callback'    => static fn( $input = null ) => $pipeline->run( $ability, (array) $input )->to_output(),
			'meta'                => array(
				'public'      => true,
				'mcp'         => array( 'public' => true ),
				'annotations' => Risk::annotations( $ability->risk ),
			),
		);
	}

	/**
	 * Ability schema plus dry_run and an optional reason (write abilities: #121, always accepted, kept
	 * in the journal and shown by list-changes), and confirm (abilities the Confirmation routine may
	 * stop). When the site asks for the reason, its description says so.
	 */
	public static function input_schema( Ability $ability, bool $ask_reason = false ): array {
		$schema = $ability->schema();
		// #121: the other names of a field are accepted (the answer says the right one).
		$names = array();
		foreach ( $ability->aliases as $alias => $field ) {
			if ( isset( $schema['properties'][ $field ] ) && ! isset( $schema['properties'][ $alias ] ) ) {
				$schema['properties'][ $alias ] = array( 'description' => 'Same as ' . $field . '.' ) + array_diff_key( $schema['properties'][ $field ], array_flip( array( 'description', 'default' ) ) );
				$names[ $field ][]              = $alias;
			}
		}
		// A required field with other names: the field or one of them (WordPress checks the input
		// before Synenia turns an alias into the field).
		foreach ( $names as $field => $aliases ) {
			$required = (array) ( $schema['required'] ?? array() );
			if ( in_array( $field, $required, true ) ) {
				$schema['required'] = array_values( array_diff( $required, array( $field ) ) );
				if ( ! $schema['required'] ) {
					unset( $schema['required'] );
				}
				$schema['anyOf'] = array_map(
					static fn( string $name ): array => array(
						'type'     => 'object',
						'required' => array( $name ),
					),
					array_merge( array( $field ), $aliases )
				);
			}
		}
		if ( Risk::writes( $ability->risk ) ) {
			$schema['properties']['dry_run'] = Schema::dry_run();
			$schema['properties']['reason']  = array(
				'type'        => 'string',
				'maxLength'   => 500,
				'description' => $ask_reason
					? 'Why this change: one short sentence for the change journal. This site asks for it on every change.'
					: 'Why this change: one short sentence for the change journal (optional; it helps the report for the client).',
			);
		}
		// Where the Confirmation routine may ask (its rule, without the call).
		$case = \Synenia\Kernel\Routines\Confirmation::case_for( $ability );
		// A tool that runs code (risk "power", Synenia Pro) may not ask: its option can be off.
		if ( 'always' === $case && \Synenia\Kernel\Risk::POWER !== $ability->risk ) {
			$schema['properties']['confirm'] = Schema::confirm();
		} elseif ( \Synenia\Kernel\Routines\Confirmation::WHEN_LIVE === $case ) {
			$schema['properties']['confirm'] = Schema::confirm_live();
		} elseif ( '' !== $case ) {
			$schema['properties']['confirm'] = Schema::confirm_php();
		}
		// #108 (17): the job of a change in batches, from the answer of the first confirmed batch.
		if ( '' !== $case && $ability->declares_job() ) {
			$schema['properties']['job'] = array(
				'type'        => 'string',
				'maxLength'   => 200,
				'description' => 'For the next batches of a job already confirmed: the job.token of the previous answer (it changes at each batch: it counts down the rows left), instead of confirm. If anything changed or rows were added, the call asks for confirmation again.',
			);
		}
		return $schema;
	}
}
