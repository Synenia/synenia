<?php
/**
 * Base class of every Synenia ability.
 *
 * An ability declares what it is (category, risk) and what it touches (targets);
 * the pipeline applies the rules. Only schema() and run() are mandatory.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Ability {

	/** @var string Name without prefix, e.g. 'read-file'. */
	public $name = '';

	/** @var string */
	public $label = '';

	/** @var string Text for the agent. */
	public $description = '';

	/** @var string Module/category id, e.g. 'files'. */
	public $category = 'core';

	/** @var string One of the Risk constants. */
	public $risk = Risk::READ;

	/** @var bool Whether the ability acts outside the site (emails, paid services): never undoable. */
	public $external = false;

	/** @var string|null null, 'php' (when a PHP file is a target) or 'always'. */
	public $health = null;

	/**
	 * @var string WordPress capability the user needs. The AI of a user never does what the user
	 * could not do: the role is the ceiling. Default: administrators only.
	 */
	public $capability = 'manage_options';

	/** @var string|null Input field holding a post id: the user must also be able to edit that post. */
	public $post_field = null;

	/**
	 * @var array<string, string> Other names accepted for a field, alias => field (#121: "tagline"
	 * for description). The answer says the name of the field.
	 */
	public $aliases = array();

	/**
	 * @var bool Whether the ability runs also while writing is off although it is not a read: only
	 * the two that turn writing itself on and off.
	 */
	public $while_reading = false;

	/**
	 * @var string[] #108 (17): for an ability that works in batches, the input fields that move from
	 * one batch to the next (search-replace: after). The rest of the input is the job one
	 * confirmation covers. Used only when the ability counts its job (job_total()).
	 */
	public $job_cursor = array();

	/** @var bool Whether the change shows on the front end (caches). */
	public $frontend = false;

	/** Input JSON schema (an object schema), without dry_run/confirm. */
	abstract public function schema(): array;

	/**
	 * Does the work.
	 *
	 * @return mixed Data, or a WP_Error.
	 */
	abstract public function run( Call $call );

	/** @return array Targets for the change journal (Synenia\Journal\Target). */
	public function targets( Call $call ): array {
		return array();
	}

	/**
	 * Whether this call can make PHP start to run (the rule of the Confirmation routine for the tools
	 * that may write the PHP the site loads): false when it only takes PHP away (a snippet turned
	 * off), true when it turns PHP on whatever it touches (snippets-reset that keeps the crashed
	 * file on), null to let its targets and files decide.
	 */
	public function adds_php( Call $call ): ?bool {
		return null;
	}

	/**
	 * Why this call changes the live site at once, for the Confirmation routine: a write that has
	 * no unpublished version for some of its calls (the template of a published page, a menu). The
	 * reason says what goes live, in lower case and without a final stop: it opens the message to
	 * the AI and the note of the trace. ''
	 * when this call does not (a draft, a change kept in the autosave). Read on the raw input,
	 * before the tool runs and outside the pipeline (synenia-confirm): no side effects.
	 */
	public function live_change( Call $call ): string {
		return '';
	}

	/**
	 * The files this call puts on disk, for the Confirmation routine: path (or name) => the content
	 * it will hold, null when it is not known before the tool runs, '' when the file is removed.
	 * Only the tools that write files say it (write-file, edit-file, upload-media, undo-change).
	 *
	 * @return array<string, string|null>
	 */
	public function written_files( Call $call ): array {
		return array();
	}

	/**
	 * #108 (17): how many rows the whole job of this call still has to do, for an ability that works
	 * in batches and asks for confirmation (search-replace, cleanup-run). One confirmation then
	 * covers the next batches up to that number. Null: the ability does not count, every batch asks.
	 */
	public function job_total( Call $call ): ?int {
		return null;
	}

	/**
	 * #183 (1): how many rows of its job this batch did, read on its output, so the budget of the
	 * job goes down by them. Null: it cannot say, and the next batch asks again.
	 *
	 * @param mixed $output What run() returned.
	 */
	public function job_done( Call $call, $output ): ?int {
		return null;
	}

	/** Whether the ability counts its job (it overrides job_total()). */
	public function declares_job(): bool {
		return ( new \ReflectionMethod( $this, 'job_total' ) )->getDeclaringClass()->getName() !== self::class;
	}

	/** Whether the ability says which files it writes (it overrides written_files()). */
	public function declares_written_files(): bool {
		return ( new \ReflectionMethod( $this, 'written_files' ) )->getDeclaringClass()->getName() !== self::class;
	}

	/** Whether the ability says when a call changes the live site at once (it overrides live_change()). */
	public function declares_live_change(): bool {
		return ( new \ReflectionMethod( $this, 'live_change' ) )->getDeclaringClass()->getName() !== self::class;
	}

	/** Whether the ability says when a call turns PHP on or off (it overrides adds_php()). */
	public function declares_adds_php(): bool {
		return ( new \ReflectionMethod( $this, 'adds_php' ) )->getDeclaringClass()->getName() !== self::class;
	}

	/** Whether the ability says what it touches, so the journal can keep the state before the change. */
	public function declares_targets(): bool {
		return ( new \ReflectionMethod( $this, 'targets' ) )->getDeclaringClass()->getName() !== self::class;
	}

	/** Whether the ability has its own read-back check. */
	public function declares_verify(): bool {
		return ( new \ReflectionMethod( $this, 'verify' ) )->getDeclaringClass()->getName() !== self::class;
	}

	/** @return mixed Dry-run preview, or null for the default one. */
	public function plan( Call $call ) {
		return null;
	}

	/** Read-back check after a successful run. */
	public function verify( Call $call, Result $result ): ?\WP_Error {
		return null;
	}

	/** Whether the current user has a capability; on multisite manage_options means super admin. */
	public static function user_can( string $capability, ...$args ): bool {
		if ( 'manage_options' === $capability && is_multisite() ) {
			return is_super_admin();
		}
		return current_user_can( $capability, ...$args );
	}

	/** First filter, without the input: the user has the capability of the ability. */
	public function permission(): bool {
		return self::user_can( $this->capability );
	}

	/**
	 * The role check of the pipeline, with the input: the capability and, when the ability works
	 * on one post, the right to edit that post. Null when allowed.
	 */
	public function authorize( array $input ): ?\WP_Error {
		if ( ! self::user_can( $this->capability ) ) {
			return new \WP_Error( 'synenia_role', 'The WordPress role of this user does not allow ' . $this->full_name() . ' (it needs the capability "' . $this->capability . '"). Tell the user; do not look for another way.' );
		}
		$id = null !== $this->post_field ? (int) ( $input[ $this->post_field ] ?? 0 ) : 0;
		if ( $id > 0 && get_post( $id ) && ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'synenia_role', 'The WordPress role of this user does not allow working on post ' . $id . '. Tell the user; do not look for another way.' );
		}
		return null;
	}

	public function full_name(): string {
		return 'synenia/' . $this->name;
	}
}
