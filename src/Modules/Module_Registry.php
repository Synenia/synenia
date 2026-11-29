<?php
/**
 * Modules in use. External plugins add theirs on the synenia_register_modules action.
 */

namespace Synenia\Modules;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Levels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module_Registry {

	/** @var Module[] */
	private $modules = array();

	/** @var array<string, Ability>|null */
	private $abilities = null;

	/** @var array<string, string>|null Cache of wrapped(). */
	private $wrapped = null;

	/** @var array<string, string>|null Ability name => module id, every module included. */
	private $owners = null;

	/** @var callable(string): bool Whether this site can use a feature of the table of levels. */
	private $allows;

	/** @var callable Returns array( 'modules' => string[], 'abilities' => string[] ) switched off. */
	private $disabled;

	/**
	 * @param callable|null $allows   (string $feature): bool, whether the site can use a feature ("module:<id>",
	 *                                "ability:<name>", "plugin-journal"); default Levels::allows().
	 * @param callable|null $disabled Modules and abilities switched off.
	 */
	public function __construct( ?callable $allows = null, ?callable $disabled = null ) {
		$this->allows    = $allows ?? array( Levels::class, 'allows' );
		$this->disabled  = $disabled ?? static fn() => array(
			'modules'   => (array) \Synenia\Policy\Settings::get( 'disabled_modules' ),
			'abilities' => (array) \Synenia\Policy\Settings::get( 'disabled_abilities' ),
		);
	}

	public function add( Module $module ): void {
		$this->modules[ $module->id() ] = $module;
		$this->abilities                = null;
		$this->wrapped                  = null;
		$this->owners                   = null;
	}

	/** The ability with this full name, whatever the state of its module; null when not Synenia's. */
	public function find( string $ability ): ?Ability {
		foreach ( $this->modules as $module ) {
			foreach ( $module->abilities() as $item ) {
				if ( $item->full_name() === $ability ) {
					return $item;
				}
			}
		}
		return null;
	}

	/** Id of the module an ability belongs to ('' when it is not a Synenia ability). */
	public function module_of( string $ability ): string {
		if ( null === $this->owners ) {
			$this->owners = array();
			foreach ( $this->modules as $module ) {
				foreach ( $module->abilities() as $item ) {
					$this->owners[ $item->full_name() ] = $module->id();
				}
			}
		}
		return $this->owners[ $ability ] ?? '';
	}

	/**
	 * Original abilities of other plugins that Synenia wraps, with the Synenia ability to use instead.
	 * All available modules count, switched off or not: an original stays closed either way.
	 *
	 * @return array<string, string> Original name => Synenia name.
	 */
	public function wrapped(): array {
		if ( null !== $this->wrapped ) {
			return $this->wrapped;
		}
		$map = array();
		foreach ( $this->modules() as $module ) {
			foreach ( $module->abilities() as $ability ) {
				if ( $ability instanceof \Synenia\Bridge\Wrapped_Ability ) {
					$map[ $ability->source ] = $ability->full_name();
				}
			}
		}
		$this->wrapped = $map;
		return $map;
	}

	/**
	 * Modules with a guide and at least one ability the agent can use now (not switched off,
	 * allowed by the level of the site), keyed by id.
	 *
	 * @return array<string, Module&Guided>
	 */
	public function guided_modules(): array {
		$open = $this->abilities();
		$list = array();
		foreach ( $this->modules() as $module ) {
			if ( ! $module instanceof Guided || '' === $module->guide() ) {
				continue;
			}
			foreach ( $module->abilities() as $ability ) {
				if ( isset( $open[ $ability->full_name() ] ) ) {
					$list[ $module->id() ] = $module;
					break;
				}
			}
			// A module that only watches the abilities of its plugin has a guide while it is on.
			if ( ! isset( $list[ $module->id() ] ) && method_exists( $module, 'observed' ) && ( $this->allows )( 'module:' . $module->id() ) && ( $this->allows )( 'plugin-journal' )
				&& ! in_array( $module->id(), ( $this->disabled )()['modules'] ?? array(), true ) ) {
				$list[ $module->id() ] = $module;
			}
		}
		return $list;
	}

	/**
	 * Abilities of other plugins that the modules switched on, and allowed by the level of the
	 * site, want listed as tools on the servers of Synenia (direct_tools()).
	 *
	 * @return string[]
	 */
	public function direct_tools(): array {
		$off  = ( $this->disabled )()['modules'] ?? array();
		$list = array();
		foreach ( $this->modules() as $module ) {
			if ( method_exists( $module, 'direct_tools' ) && ! in_array( $module->id(), $off, true ) && ( $this->allows )( 'module:' . $module->id() ) ) {
				$list = array_merge( $list, (array) $module->direct_tools() );
			}
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * Steps the modules switched on add to a procedure (procedure_steps()): a string, or
	 * array( full => true, text ) for a step only a site with health-check:full reads (the
	 * procedure drops it, see Procedures::compose()).
	 *
	 * @return array<int, string|array{full: bool, text: string}>
	 */
	public function procedure_steps( string $name ): array {
		$off  = ( $this->disabled )()['modules'] ?? array();
		$open = $this->abilities();
		$list = array();
		foreach ( $this->modules() as $module ) {
			if ( ! method_exists( $module, 'procedure_steps' ) || in_array( $module->id(), $off, true ) ) {
				continue;
			}
			foreach ( (array) $module->procedure_steps( $name, $open ) as $step ) {
				$list[] = is_array( $step ) ? array(
					'full' => ! empty( $step['full'] ),
					'text' => (string) ( $step['text'] ?? '' ),
				) : (string) $step;
			}
		}
		return $list;
	}

	/**
	 * What the modules switched on, and allowed by the level of the site, add to the description
	 * of a tool: tool name => text.
	 *
	 * @return array<string, string>
	 */
	public function tool_hints(): array {
		$off  = ( $this->disabled )()['modules'] ?? array();
		$list = array();
		foreach ( $this->modules() as $module ) {
			if ( method_exists( $module, 'tool_hints' ) && ! in_array( $module->id(), $off, true ) && ( $this->allows )( 'module:' . $module->id() ) ) {
				$list += (array) $module->tool_hints();
			}
		}
		return $list;
	}

	/**
	 * Settings of the active plugins that code could repeat, from every available module (a module
	 * switched off in Synenia counts too: its plugin still does the job).
	 *
	 * @return array Rows of module, setting, on, how, touches.
	 */
	public function covering(): array {
		$list = array();
		foreach ( $this->all_modules() as $module ) {
			if ( method_exists( $module, 'covering' ) ) {
				try {
					$list = array_merge( $list, (array) $module->covering() );
				} catch ( \Throwable $e ) {
					continue;
				}
			}
		}
		return $list;
	}

	/** @return Module[] Available modules, switched off ones included (for the back end). */
	public function all_modules(): array {
		return $this->modules();
	}

	/** @return Module[] Every module added, available on this site or not (for the names of the table of levels). */
	public function every_module(): array {
		return $this->modules;
	}

	/** @return Module[] Available modules. */
	public function modules(): array {
		return array_filter( $this->modules, static fn( Module $m ) => $m->is_available() );
	}

	/** @return Module[] Available modules that are not switched off in Modules (locked ones always). */
	public function enabled_modules(): array {
		$off = (array) ( ( $this->disabled )()['modules'] ?? array() );
		return array_filter( $this->modules(), static fn( Module $m ) => $m->locked() || ! in_array( $m->id(), $off, true ) );
	}

	/** @return array<string, Ability> Keyed by full name; what the table keeps for Pro only on a Pro site. */
	public function abilities(): array {
		if ( null === $this->abilities ) {
			$this->abilities = array();
			$off             = ( $this->disabled )();
			foreach ( $this->modules() as $module ) {
				// What the table keeps for Pro is not registered on a Base site: the agent does not see it.
				if ( ! ( $this->allows )( 'module:' . $module->id() ) ) {
					continue;
				}
				$locked = $module->locked();
				if ( ! $locked && in_array( $module->id(), $off['modules'] ?? array(), true ) ) {
					continue;
				}
				foreach ( $module->abilities() as $ability ) {
					if ( ! $locked && in_array( $ability->full_name(), $off['abilities'] ?? array(), true ) ) {
						continue;
					}
					if ( ( $this->allows )( 'ability:' . $ability->full_name() ) ) {
						$this->abilities[ $ability->full_name() ] = $ability;
					}
				}
			}
		}
		return $this->abilities;
	}

	/**
	 * The journal target types of every module, available or not: a change made while a plugin was
	 * active can still be undone after it is switched off.
	 */
	public function target_types(): array {
		$types = array();
		foreach ( $this->modules as $module ) {
			foreach ( $module->target_types() as $type ) {
				$types[ $type->type() ] = $type;
			}
		}
		return $types;
	}

	/** @return array<string, string> Full ability name → risk. */
	public function summary(): array {
		return array_map( static fn( Ability $a ) => $a->risk, $this->abilities() );
	}
}
