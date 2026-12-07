<?php
/**
 * Bootstrap: the admin screen and the abilities. It runs no code of its own: Synenia Pro loads the snippets (Kernel\Extension::LOAD_SNIPPETS).
 */

namespace Synenia;

use Synenia\Admin\Admin;
use Synenia\Storage\Call_Log;
use Synenia\Policy\Guard;
use Synenia\Storage\Paths;
use Synenia\Connection\Adapter;
use Synenia\Kernel\Extension;
use Synenia\Kernel\Pipeline;
use Synenia\Kernel\Routine_Registry;
use Synenia\Journal\Journal;
use Synenia\Journal\Wpdb_Journal_Store;
use Synenia\Modules\Module_Registry;
use Synenia\Safety\Fatal_Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	/** Core modules, in display order. */
	const MODULES = array(
		Modules\Core\Module::class,
		Modules\Files\Module::class,
		Modules\Options\Module::class,
		Modules\Content\Module::class,
		Modules\Gutenberg\Module::class,
		Modules\Database\Module::class,
		Modules\Diagnostics\Module::class,
		Modules\Site\Module::class,
		Modules\Journal\Module::class,
		Modules\Rank_Math\Module::class,
		Modules\Yoast\Module::class,
		Modules\Elementor\Module::class,
		Modules\Gtm4wp\Module::class,
		Modules\Pixelyoursite\Module::class,
		Modules\Security_Ninja\Module::class,
		Modules\WooCommerce\Module::class,
		Modules\WPForms\Module::class,
		Modules\Wp_Super_Cache\Module::class,
		Modules\W3_Total_Cache\Module::class,
		Modules\Litespeed_Cache\Module::class,
		Modules\Wp_Rocket\Module::class,
		Modules\Polylang\Module::class,
	);

	/** @var Module_Registry|null */
	private static $registry = null;

	/** @var Pipeline|null */
	private static $pipeline = null;

	/** @var Journal|null */
	private static $journal = null;

	/** @var Routine_Registry|null */
	private static $routines = null;

	/** The change journal, with the target types of the available modules. */
	public static function journal(): Journal {
		if ( null === self::$journal ) {
			// Undo has no level: whatever made a change, it can be undone (from the back end or by an ability).
			self::$journal = new Journal( new Wpdb_Journal_Store(), array_values( self::registry()->target_types() ) );
		}
		return self::$journal;
	}

	public static function registry(): Module_Registry {
		if ( null === self::$registry ) {
			self::$registry = new Module_Registry();
			foreach ( self::MODULES as $class ) {
				self::$registry->add( new $class() );
			}
			/**
			 * Lets other plugins add Synenia modules.
			 *
			 * @param Module_Registry $registry Module registry.
			 */
			do_action( 'synenia_register_modules', self::$registry );
		}
		return self::$registry;
	}

	/**
	 * The routines of the nodes: the built-in ones (Permissions, Confirmation, Copy, Read-back, Site
	 * check, Cache, Record), then the routines of the Base and the ones an add-on gives. Read once, at
	 * first use (the first ability call, a page of Synenia): the pipeline and the back end share the
	 * same registry.
	 */
	public static function routines(): Routine_Registry {
		if ( null !== self::$routines ) {
			return self::$routines;
		}
		// Read at first use (a call, a page), after init: what the routines say of themselves is
		// translated, and a translation asked before init is a notice of WordPress (and is lost).
		if ( function_exists( 'did_action' ) && function_exists( '_doing_it_wrong' ) && ! did_action( 'init' ) ) {
			_doing_it_wrong( __METHOD__, 'The routines of Synenia are read after init: their texts are translated.', '0.59' );
		}
		/**
		 * Routines added to the nodes of the pipeline (see Kernel\Extension::ROUTINES).
		 *
		 * @param Kernel\Routine[] $routines The routines of the Base.
		 */
		$added          = apply_filters( Extension::ROUTINES, array( new Kernel\Routines\Error_Log(), new Kernel\Routines\Seo_Guard(), new Kernel\Routines\Migration_Guard() ) );
		self::$routines = new Routine_Registry( is_array( $added ) ? $added : array(), self::built_in() );
		return self::$routines;
	}

	/**
	 * The built-in routines of the pipeline, in the order the pages list them (Routines::BUILT_IN):
	 * Permissions (context, policy, dry run), Confirmation (consent), Copy (journal, before and after
	 * the tool), Read-back (verify), Site check (health, before and after the tool), Cache (cache)
	 * and Record (scrub and log). One built-in routine per node: the order of the nodes is the order
	 * of the calls. Copy and Site check share the change journal.
	 *
	 * @return Kernel\Routine[]
	 */
	private static function built_in(): array {
		return array(
			new Kernel\Routines\Permissions(),
			new Kernel\Routines\Confirmation( array( \Synenia\Connection\Confirm::class, 'person_required' ), array( \Synenia\Connection\Confirm::class, 'granted' ), array( self::journal(), 'may_run_php' ), array( \Synenia\Storage\Caller::class, 'session' ), static fn(): string => function_exists( 'wp_salt' ) ? wp_salt( 'nonce' ) . '|synenia-job' : '', array( \Synenia\Connection\Confirm::class, 'shown_rows' ), array( self::class, 'job_ledger' ) ),
			new Kernel\Routines\Copy( self::journal() ),
			new Kernel\Routines\Read_Back(),
			Kernel\Routines\Site_Check::on_site(
				self::journal(),
				array( \Synenia\Admin\Handlers\Routines_Handler::class, 'try_now' ),
				static fn() => get_option( \Synenia\Admin\Handlers\Routines_Handler::result_option( Kernel\Routines::SITE_CHECK, 'try' ), null )
			),
			new Kernel\Routines\Cache(),
			new Kernel\Routines\Record(),
		);
	}

	/**
	 * The pipeline every ability call goes through. It reads the routines at its first call, not
	 * here: the plugin builds it while it boots (plugins_loaded), before init, and the texts the
	 * routines declare are translated.
	 */
	/**
	 * #183 (1): the record of the jobs of the Confirmation routine, in a transient per job that
	 * lasts as long as the job: the budget the job last gave. With $set, writes it first.
	 */
	public static function job_ledger( string $id, ?int $set = null ): ?int {
		if ( ! function_exists( 'get_transient' ) ) {
			return null;
		}
		$name = 'synenia_job_' . substr( $id, 0, 40 );
		if ( null !== $set ) {
			set_transient( $name, $set, Kernel\Routines\Confirmation::JOB_TTL );
		}
		$value = get_transient( $name );
		return false === $value ? null : (int) $value;
	}

	public static function pipeline(): Pipeline {
		if ( null === self::$pipeline ) {
			self::$pipeline = new Pipeline( static fn(): Routine_Registry => self::routines() );
		}
		return self::$pipeline;
	}

	public static function boot(): void {
		// Master switch: define( 'SYNENIA_DISABLED', true ) in wp-config.php turns everything off.
		if ( defined( 'SYNENIA_DISABLED' ) && SYNENIA_DISABLED ) {
			// Switched off, the accesses Synenia created stop working: without its guard they would be
			// ordinary application passwords on the whole REST API.
			add_filter( 'wp_authenticate_application_password_errors', array( Guard::class, 'refuse_ours' ), 10, 3 );
			return;
		}

		Storage\Migrations::init();
		// Synenia Pro loads the snippets here (Extension::LOAD_SNIPPETS): the Base runs no code of its own.
		do_action( Kernel\Extension::LOAD_SNIPPETS );
		Fatal_Guard::init();
		Safety\Inspect::early(); // Only a request render-page signed for inspect: template and PHP errors.
		Knowledge\Site_Rules::init();
		Admin::init();
		\Synenia\Admin\Menu::init();
		\Synenia\Admin\Actions::init();
		Guard::init();
		Safety\Builder_Data_Guard::init();
		Safety\Upload_Guard::init();
		\Synenia\Policy\Settings::init();
		Connection\Doctor::init();
		Connection\OAuth::init();
		Connection\OAuth_Fallback::init();
		Update\Updater::init();
		Storage\Cleanup::init();
		Storage\Traffic::init();
		Bridge\Observer::init();

		if ( ! function_exists( 'wp_register_ability' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice_missing_abilities_api' ) );
			return;
		}

		add_action(
			'plugins_loaded',
			static function () {
				foreach ( self::registry()->modules() as $module ) {
					$module->boot();
				}
				Adapter::register( self::registry(), self::pipeline() );
			},
			20
		);
	}

	public static function activate(): void {
		Call_Log::install();
		Storage\Cleanup::schedule();
		Paths::data_dir();
	}

	/**
	 * Deactivation revokes the accesses Synenia created (application passwords, OAuth connections
	 * included): once the plugin is off nothing keeps them to MCP, and they would work on the whole
	 * REST API with the rights of their user. After reactivating, the AI is connected again.
	 */
	public static function deactivate(): void {
		Storage\Cleanup::unschedule();
		$revoked = array();
		foreach ( Connection\Passwords::all() as $row ) {
			if ( Connection\Passwords::revoke( (string) $row['id'] ) ) {
				$revoked[] = $row['user'] . ': ' . $row['name'];
			}
		}
		// The preview links of drafts (#132) close too: they are accesses Synenia opened.
		Modules\Content\Preview::revoke_all();
		if ( $revoked ) {
			Storage\Call_Log::record_event( 'accesses-revoked-on-deactivation', array( 'accesses' => implode( ', ', $revoked ) ) );
		}
	}

	public static function notice_missing_abilities_api(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Synenia needs WordPress 6.9 or later (Abilities API).', 'synenia' ) . '</p></div>';
	}
}
