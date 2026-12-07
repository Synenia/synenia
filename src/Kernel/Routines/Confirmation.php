<?php
/**
 * Routine Confirmation (Base, critical), in the consent node before the tool: a call that needs it
 * runs only with confirm=true. Without it, the agent gets the plan to show the user. Where the
 * person confirms (Settings person_confirms, for a call through an access), confirm=true from the
 * AI is not enough: only the approval of exactly this call, given by the person in a dialog of
 * their program.
 *
 * The rule (asks(), the one place that decides it: the pipeline, the input schema of the tools
 * and synenia-confirm ask it): a call needs confirmation when its risk is "destructive" or
 * "irreversible" (Risk::consent()) or "power" (a tool that runs code: there is none in the Base);
 * when the tool may write the PHP or the server configuration the site loads. Those tools: a write with a health rule and
 * targets (write-file, edit-file, snippets-toggle, undo-change), or one that says which files it
 * puts on disk (Ability::written_files(): upload-media) or when it turns PHP on
 * (Ability::adds_php(): snippets-reset). Such a call asks unless it only turns PHP off
 * (adds_php() false) or everything it writes is plainly inert: each file by name and content
 * (may_run_php(): last extension on INERT, no handler extension in the name, no server
 * configuration, content known and without a
 * PHP tag), each other target by the journal (Journal::may_run_php(); unknown or failing: it asks).
 * A call that names nothing asks. A write that says when a call changes the live site at once
 * (Ability::live_change(): the template or terms of a published page, a synced pattern or a menu)
 * asks for those calls only, with the reason it gives; the options of PHP do not touch it. In the Base this is fixed, with no option: Synenia Pro, which brings
 * the tools that run and write code, adds the options "ask before running PHP" and "ask before
 * writing PHP" (Extension::CONFIRMATION_OPTIONS, saved where they were, and an AI cannot change
 * them: Policy\Settings::PROTECTED_ROUTINE_OPTIONS) and reads them through Extension::CONFIRMATION,
 * only for the calls that run or may write PHP. The dry run
 * comes first and asks nothing; a child call is not asked (the consent node does not run for
 * children).
 *
 * It replaced the consent stage with the same refusals, codes, plan and notes for the risks that
 * ask. For a tool outside the rule runs_for() is '', and not_needed() gives the rule that leaves
 * it out, as the stage wrote it in the trace.
 */

namespace Synenia\Kernel\Routines;

use Synenia\Journal\Target;
use Synenia\Kernel\Ability;
use Synenia\Kernel\Base_Routine;
use Synenia\Kernel\Call;
use Synenia\Kernel\Result;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Routines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Confirmation extends Base_Routine {

	const ID = Routines::CONFIRMATION;

	/** The case of the tools that may write the PHP the site loads. */
	const WHEN_WRITES_PHP = 'when it writes PHP the site loads';

	/** The case of the writes that say which of their calls need approval (Ability::live_change(): live at once, a script). */
	const WHEN_LIVE = 'when the call goes live at once or writes a script';

	/** Why a write of that case does not ask: the tool gives no reason for this call. */
	const NOT_LIVE = 'this call changes nothing on the live site at once and writes no script';

	/** To the AI, for a write that changes the live site at once: after the reason the tool gives (it says what goes live). */
	const LIVE_MESSAGE = 'Describe the change to the user (the plan below shows what would happen), get their explicit approval, then call again with confirm=true.';

	/** To the AI, for a risk that asks ("destructive", "irreversible"). */
	const RISK_MESSAGE = 'This change affects the live site and cannot simply be undone. Describe it to the user (the plan below shows what would happen), get their explicit approval, then call again with confirm=true.';

	/** To the AI, for a write of the PHP or the server configuration the site loads. */
	const WRITE_PHP_MESSAGE = 'This change writes a file the site loads as code (PHP, server configuration, or a file whose type or content could run as PHP): it takes effect on the next request. Describe it to the user (the plan below shows what would happen), get their explicit approval, then call again with confirm=true.';

	/**
	 * The extensions that are plainly inert: a file whose last extension is here, with no handler
	 * extension (HANDLERS) in any part of its name after the first and no PHP tag in its content,
	 * does not ask (style.min.css, photo.2x.png). Any other name asks: x.php.jpg, x.phar.txt, an
	 * archive, a name without extension. Binary media and documents keep the content check.
	 */
	const INERT = array( 'css', 'scss', 'less', 'js', 'mjs', 'json', 'map', 'txt', 'md', 'csv', 'xml', 'html', 'htm', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'bmp', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'pdf', 'po', 'mo', 'pot', 'yml', 'yaml', 'mp4', 'webm', 'mov', 'm4v', 'mp3', 'm4a', 'wav', 'ogg', 'oga', 'ogv', 'flac', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'ics', 'vcf' );

	/** Extensions a server may hand to an interpreter, in any part of a name after the first. */
	const HANDLERS = '/^(php\d*|phtml|pht|phar|phps|inc|cgi|pl|py|sh|shtml|asp|aspx|jsp)$/';

	/**
	 * Names that always ask, wherever they are: server configuration (PHP settings, handlers,
	 * access) and the files WordPress or WP-CLI load PHP from (block.json: render, variations;
	 * wp-cli.yml: require).
	 */
	const SERVER_CONFIG = array( '.htaccess', '.user.ini', 'php.ini', 'web.config', '.htpasswd', 'block.json', 'wp-cli.yml', 'wp-cli.local.yml' );

	/** Why a PHP write does not ask: none of its targets runs PHP. */
	const NO_PHP_TARGET = 'no target of this call is PHP the site loads';

	/** Why it asks for a call that turns PHP on (Ability::adds_php() true). */
	const TURNS_PHP_ON = 'the call turns PHP on';

	/** Why a PHP write does not ask: Ability::adds_php() false (a snippet turned off, rewrite rules kept out of .htaccess). */
	const TURNS_PHP_OFF = 'the call starts no PHP and writes no server configuration';

	/** @var (callable(): bool)|null Whether an AI may not confirm by itself on this site. */
	private $person_required;

	/** @var (callable(Call): bool)|null Whether the person approved exactly this call in their program. */
	private $granted;

	/** @var (callable(Target): ?bool)|null Whether changing a target (not a file) changes the PHP the site loads; null: it cannot tell. */
	private $runs_php;

	/** @var (callable(): string)|null The MCP session of the request (Storage\Caller::session()); null: ''. */
	private $session;

	/** @var (callable(): string)|null The key that signs the jobs; null or '': no jobs, every batch asks. */
	private $key;

	/** @var (callable(): ?int)|null The rows the person saw in the dialog for the call they approved (Connection\Confirm::shown_rows()). */
	private $shown;

	/** @var (callable(string, ?int=): ?int)|null The record of the jobs: the budget a job last gave (read; written when the int is given); null: no jobs. */
	private $ledger;

	/**
	 * @param callable|null $person_required Whether the person confirms (Connection\Confirm::person_required()); null: never.
	 * @param callable|null $granted         Whether the person approved this call (Connection\Confirm::granted()); null: never.
	 * @param callable|null $runs_php        Whether a target that is not a file runs PHP (Journal::may_run_php(); null, a failure or no reader: it does, the call asks). Files are judged by may_run_php().
	 * @param callable|null $session         The MCP session of the request, for the jobs (#108, 17).
	 * @param callable|null $key             The key that signs the jobs; null: no jobs.
	 * @param callable|null $shown           The rows the person saw in the dialog (#183, 1); null: none.
	 * @param callable|null $ledger          The record of the jobs (#183, 1: only the last token counts); null: no jobs.
	 */
	public function __construct( ?callable $person_required = null, ?callable $granted = null, ?callable $runs_php = null, ?callable $session = null, ?callable $key = null, ?callable $shown = null, ?callable $ledger = null ) {
		$this->person_required = $person_required;
		$this->granted         = $granted;
		$this->runs_php        = $runs_php;
		$this->session         = $session;
		$this->key             = $key;
		$this->shown           = $shown;
		$this->ledger          = $ledger;
	}

	public function id(): string {
		return self::ID;
	}

	public function critical(): bool {
		return true;
	}

	public function info(): array {
		return array(
			'label' => __( 'Confirmation', 'synenia' ),
			'icon'  => 'yes-alt',
			'what'  => __( 'Stops a change that hits the live site until the person approves it.', 'synenia' ),
			'limit' => __( 'By default the approval is passed on by the AI. With "the person confirms" on, it is asked to the person in their program.', 'synenia' ),
		);
	}

	public function points(): array {
		return array(
			array(
				'node'    => 'consent',
				'phase'   => 'before',
				'does'    => array(
					__( 'The first call is refused, with the plan of what would happen.', 'synenia' ),
					__( 'The AI describes the change to the person and asks.', 'synenia' ),
					__( 'Only a second call that carries the approval goes on.', 'synenia' ),
				),
				'effect'  => 'can-stop',
				'options' => array(),
			),
		);
	}

	public function options(): array {
		$options = array(
			array(
				'key'      => 'person_confirms',
				'type'     => 'bool',
				'label'    => __( 'The person confirms', 'synenia' ),
				'help'     => __( 'With this on, confirm=true from an AI is not enough: the person approves the change in a dialog of their program.', 'synenia' ),
				'default'  => false,
				'settings' => 'person_confirms',
			),
		);
		/**
		 * Options an add-on adds to Confirmation (Synenia Pro: ask before running PHP, ask before
		 * writing PHP), declared as the routines declare theirs.
		 *
		 * @param array[] $options The options added.
		 */
		$more = apply_filters( \Synenia\Kernel\Extension::CONFIRMATION_OPTIONS, array() );
		foreach ( is_array( $more ) ? $more : array() as $option ) {
			if ( is_array( $option ) && is_string( $option['key'] ?? null ) && 'person_confirms' !== $option['key'] ) {
				$options[] = $option;
			}
		}
		return $options;
	}

	/**
	 * The case of the rule for a tool, without the call: 'always' for the risks that ask (and for
	 * "power", a tool that runs code), the case of PHP written, the case of a write that changes the
	 * live site at once for some calls, '' for the tools it never asks for.
	 * Pure. The input schema of the tools (Connection\Adapter) adds confirm where this is not ''.
	 */
	public static function case_for( Ability $ability ): string {
		if ( 'confirm' === Risk::consent( $ability->risk ) || Risk::POWER === $ability->risk ) {
			return 'always';
		}
		// A write with a health rule ("php" or "always") and targets may change the PHP the site loads;
		// so may a write that puts files on disk or says when it turns PHP on.
		if ( Risk::writes( $ability->risk ) && ( ( null !== $ability->health && $ability->declares_targets() ) || $ability->declares_written_files() || $ability->declares_adds_php() ) ) {
			return self::WHEN_WRITES_PHP;
		}
		if ( Risk::writes( $ability->risk ) && $ability->declares_live_change() ) {
			return self::WHEN_LIVE;
		}
		return '';
	}

	/**
	 * Whether writing this file with this content may make the site run PHP or change how the server
	 * runs it. False only when the last extension of the name is on INERT, no part is a handler
	 * extension (HANDLERS), the name is no server
	 * configuration and the content is known and has no PHP open tag. Pure.
	 *
	 * @param string      $path    The path or the name of the file.
	 * @param string|null $content What it will hold; null when it is not known before the tool runs.
	 */
	public static function may_run_php( string $path, ?string $content, ?bool $short_tags = null ): bool {
		$name = strtolower( basename( str_replace( '\\', '/', $path ) ) );
		if ( '' === $name || in_array( $name, self::SERVER_CONFIG, true ) || 'block.json' === substr( $name, -10 ) ) {
			return true; // WordPress takes any file whose name ends with block.json as block metadata.
		}
		$parts = explode( '.', $name );
		array_shift( $parts );
		if ( ! $parts ) {
			return true; // No extension: a server may run it.
		}
		foreach ( $parts as $part ) {
			if ( 1 === preg_match( self::HANDLERS, $part ) ) {
				return true;
			}
		}
		if ( ! in_array( (string) end( $parts ), self::INERT, true ) ) {
			return true;
		}
		return null === $content || self::has_php_tag( $content, $short_tags );
	}

	/**
	 * Whether a text may hold PHP. With short_open_tag on any "<?" counts (<?echo 1?> runs), except a
	 * real XML declaration "<?xml version=" (which PHP cannot run: two names in a row); every other
	 * "<?" asks, a second one after the declaration and <?xml-stylesheet included. With short_open_tag
	 * off PHP opens code only at "<?php" followed by a space or the end, and at "<?=": a "<?" that
	 * happens to be in the bytes of an image is not code on that server. Pure but for the default.
	 *
	 * @param bool|null $short_tags Whether short_open_tag is on; null reads this PHP.
	 */
	public static function has_php_tag( string $content, ?bool $short_tags = null ): bool {
		$short_tags = $short_tags ?? (bool) filter_var( ini_get( 'short_open_tag' ), FILTER_VALIDATE_BOOLEAN );
		if ( ! $short_tags ) {
			return 1 === preg_match( '/<\?(?:=|php(?:\s|$))/i', $content );
		}
		return false !== strpos( (string) preg_replace( '/<\?xml\s+version\s*=/', '', $content ), '<?' );
	}

	// ---- Jobs (#108, 17; #183) --------------------------------------------------------------------
	// A change in batches (search-replace, cleanup-run) is confirmed once for the whole job: the
	// confirmed batch answers a job, signed here over the user, the MCP session, the site of the
	// network, the ability, the input without the field that moves between batches, the budget of
	// rows and who approved it. The budget opens at the rows of the job (where the person approved
	// in the dialog, at most the rows they saw) and every batch takes off the rows it did
	// (Ability::job_done()): its answer carries the job with the budget left, and the same expiry. A
	// next batch with that job does not ask again while all of it matches, the rows left are not
	// more than the budget and the 30 minutes have not passed: rows that arrive during the job ask
	// again. The record of the jobs (a transient per job) keeps the budget the job last gave: only
	// the token of the last answer counts, an earlier one kept aside asks again. Anything else asks again. Writing off, the role and the other routines still stop it:
	// the job only skips this routine.

	/** To the AI, on the first refusal of an ability that works in batches (#183, 3). */
	const JOB_MESSAGE = 'One approval covers the whole job, not just this batch: the answer of the confirmed call gives a job token; pass it as job with the next batch instead of confirm, for 30 minutes and up to the rows approved, so the user is not asked at every batch.';

	/** Seconds a job lasts. */
	const JOB_TTL = 1800;

	/** The input a job covers: without the fields that move between batches and the reason, a note for the journal that may differ on each batch. Pure. */
	public static function job_fingerprint( string $ability, array $input, array $cursor ): string {
		foreach ( $cursor as $field ) {
			unset( $input[ $field ] );
		}
		unset( $input['confirm'], $input['dry_run'], $input['job'], $input['reason'] );
		return hash( 'sha256', $ability . '|' . (string) json_encode( self::sorted( $input ) ) );
	}

	/** @param mixed $value */
	private static function sorted( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		ksort( $value );
		return array_map( array( __CLASS__, 'sorted' ), $value );
	}

	/** A job: "expiry.rows.by.signature" (rows: the budget left; by: p, the person approved it; a, the AI with confirm=true; $blog: the site of the network). Pure. */
	public static function job_token( int $expiry, int $rows, bool $by_person, int $user, string $session, string $fingerprint, string $key, int $blog = 0 ): string {
		$head = $expiry . '.' . $rows . '.' . ( $by_person ? 'p' : 'a' );
		return $head . '.' . hash_hmac( 'sha256', $head . '|' . $user . '|' . $blog . '|' . $session . '|' . $fingerprint, $key );
	}

	/**
	 * What a job says when it is this user's, of this session, site and job, and not expired: the
	 * budget of rows left, who approved it, expiry. Null otherwise. Pure.
	 *
	 * @return array{rows: int, by_person: bool, expiry: int}|null
	 */
	public static function read_job( string $token, int $user, string $session, string $fingerprint, int $now, string $key, int $blog = 0 ): ?array {
		$parts = explode( '.', $token );
		if ( '' === $key || 4 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! ctype_digit( $parts[1] ) || ! in_array( $parts[2], array( 'p', 'a' ), true ) || (int) $parts[0] < $now ) {
			return null;
		}
		$expected = self::job_token( (int) $parts[0], (int) $parts[1], 'p' === $parts[2], $user, $session, $fingerprint, $key, $blog );
		if ( ! hash_equals( $expected, $token ) ) {
			return null;
		}
		return array(
			'rows'      => (int) $parts[1],
			'by_person' => 'p' === $parts[2],
			'expiry'    => (int) $parts[0],
		);
	}

	/** The key that signs the jobs; '' when there is none or no record of the jobs: then no jobs. */
	private function job_key(): string {
		if ( null === $this->ledger ) {
			return '';
		}
		try {
			return null === $this->key ? '' : (string) ( $this->key )();
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/** The id of a job in the record: one approval (who, where, what, when it ends). Pure. */
	public static function job_id( int $user, int $blog, string $session, string $fingerprint, int $expiry, bool $by_person ): string {
		return hash( 'sha256', $user . '|' . $blog . '|' . $session . '|' . $fingerprint . '|' . $expiry . '|' . ( $by_person ? 'p' : 'a' ) );
	}

	/** The budget the job last gave, from the record; null when it is not there (or the record fails). With $set, writes it first. */
	private function ledger( string $id, ?int $set = null ): ?int {
		if ( null === $this->ledger ) {
			return null;
		}
		try {
			$value = null === $set ? ( $this->ledger )( $id ) : ( $this->ledger )( $id, $set );
		} catch ( \Throwable $e ) {
			return null;
		}
		return null === $value ? null : (int) $value;
	}

	private function job_session(): string {
		try {
			return null === $this->session ? '' : (string) ( $this->session )();
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/** The site of the network the job is on (0 outside WordPress). */
	private static function job_blog(): int {
		return function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
	}

	/** The rows the person saw in the dialog for this call, or null (not approved in a dialog, or no number shown). */
	private function shown_rows(): ?int {
		if ( null === $this->shown ) {
			return null;
		}
		try {
			$rows = ( $this->shown )();
		} catch ( \Throwable $e ) {
			return null;
		}
		return null === $rows ? null : max( 0, (int) $rows );
	}

	/** Rows the job of this call still has, or null when the ability cannot count them. */
	private static function rows_left( Call $call ): ?int {
		try {
			$rows = $call->definition->job_total( $call );
		} catch ( \Throwable $e ) {
			return null;
		}
		return null === $rows ? null : max( 0, (int) $rows );
	}

	/**
	 * Why the job this batch carries does not cover it ('' when it does: then $job holds it).
	 *
	 * @param array|null $job Set to the job read.
	 */
	private function job_refusal( Call $call, bool $person, ?array &$job ): string {
		$job = null;
		$key = $this->job_key();
		if ( '' === $key ) {
			return 'jobs are not available here';
		}
		$session = $this->job_session();
		$print   = self::job_fingerprint( $call->ability, (array) $call->input, $call->definition->job_cursor );
		$read    = self::read_job( $call->job, (int) $call->user_id, $session, $print, time(), $key, self::job_blog() );
		if ( null === $read ) {
			return 'the job is expired or is not of this change, user, session or site';
		}
		if ( $person && ! $read['by_person'] ) {
			return 'on this site the person approves: this job was confirmed by the AI';
		}
		if ( $this->ledger( self::job_id( (int) $call->user_id, self::job_blog(), $session, $print, $read['expiry'], $read['by_person'] ) ) !== $read['rows'] ) {
			return 'this is not the token of the last answer of the job, or the job is over';
		}
		$left = self::rows_left( $call );
		if ( null === $left ) {
			return 'the rows left could not be counted';
		}
		if ( $left > $read['rows'] ) {
			return 'the rows left (' . $left . ') are more than the ' . $read['rows'] . ' confirmed';
		}
		$job         = $read;
		$job['left'] = $left;
		return '';
	}

	/**
	 * Opens the job of a batch just confirmed, for an ability that counts its job: the budget is the
	 * rows of the job now, and where the person approved in the dialog at most the rows they saw.
	 */
	private function open_job( Call $call, bool $by_person ): void {
		if ( ! $call->definition->declares_job() ) {
			return;
		}
		$key  = $this->job_key();
		$rows = self::rows_left( $call );
		if ( '' === $key || null === $rows ) {
			return;
		}
		$shown = $by_person ? $this->shown_rows() : null;
		if ( null !== $shown ) {
			$rows = min( $rows, $shown );
		}
		$this->next_job( $call, $rows, $by_person, time() + self::JOB_TTL, $key );
	}

	/**
	 * The job the answer of this batch carries, made after the tool ran (Pipeline): the budget less
	 * the rows the batch did, with the same expiry. None when the batch cannot say how many it did
	 * or the budget is spent: the next batch asks again.
	 */
	private function next_job( Call $call, int $budget, bool $by_person, int $expiry, string $key ): void {
		$user    = (int) $call->user_id;
		$session = $this->job_session();
		$blog    = self::job_blog();
		$print   = self::job_fingerprint( $call->ability, (array) $call->input, $call->definition->job_cursor );
		$id                   = self::job_id( $user, $blog, $session, $print, $expiry, $by_person );
		$call->context['job'] = function ( $output ) use ( $call, $budget, $by_person, $expiry, $key, $user, $session, $blog, $print, $id ): ?array {
			try {
				$done = $call->definition->job_done( $call, $output );
			} catch ( \Throwable $e ) {
				$done = null;
			}
			$left = null === $done ? 0 : max( 0, $budget - max( 0, (int) $done ) );
			// Only this budget counts from now on: an earlier token of the job no longer matches it.
			if ( $this->ledger( $id, $left ) !== $left || $left <= 0 || $expiry < time() ) {
				return null;
			}
			return self::job_shape( self::job_token( $expiry, $left, $by_person, $user, $session, $print, $key, $blog ), $left, $expiry );
		};
	}

	/** What the answer says about a job. Pure. */
	public static function job_shape( string $token, int $rows, int $expiry ): array {
		return array(
			'token'   => $token,
			'up_to'   => $rows,
			'expires' => gmdate( 'Y-m-d H:i:s', $expiry ) . ' UTC',
			'note'    => 'This approval covers the rest of the job: up to ' . $rows . ' more rows, in several calls, until ' . gmdate( 'H:i', $expiry ) . ' UTC. Pass job (this token, the one of the last answer) with the next batch and leave confirm out; any other change, more rows than these or a new session asks again.',
		);
	}

	public function runs_for( Ability $ability ): string {
		return self::case_for( $ability );
	}

	/** Why this call does not ask: the rule of its interface, an option off, no PHP among its targets ('' when it asks). */
	public function not_needed( Call $call ): string {
		return $this->decide( $call )['skip'];
	}

	/** Whether this call needs confirmation: the rule, for the pipeline and for synenia-confirm. */
	public function asks( Call $call ): bool {
		return '' === $this->decide( $call )['skip'];
	}

	/**
	 * The rule for one call, decided once (each option read once): why it asks ('why', for the
	 * note, and the message to the AI) or why it does not ('skip').
	 *
	 * @return array{why: string, message: string, skip: string}
	 */
	private function decide( Call $call ): array {
		if ( isset( $call->context['confirmation'] ) ) {
			return $call->context['confirmation'];
		}
		$risk = $call->definition->risk;
		$out  = array(
			'why'     => '',
			'message' => self::RISK_MESSAGE,
			'skip'    => '',
		);
		$case = self::case_for( $call->definition );
		switch ( $case ) {
			case 'always':
				$out['why'] = 'the interface is "' . $risk . '"' . ( Risk::POWER === $risk ? ': it runs code' : '' );
				break;
			case self::WHEN_WRITES_PHP:
				$out['message'] = self::WRITE_PHP_MESSAGE;
				$adds = $call->definition->adds_php( $call );
				if ( false === $adds ) {
					$out['skip'] = self::TURNS_PHP_OFF;
					break;
				}
				if ( true === $adds ) {
					$out['why'] = self::TURNS_PHP_ON;
					break;
				}
				$why = $this->writes_php( $call );
				if ( '' === $why ) {
					$out['skip'] = self::NO_PHP_TARGET;
				} else {
					$out['why'] = $why;
				}
				break;
			case self::WHEN_LIVE:
				$live = trim( (string) $call->definition->live_change( $call ) );
				if ( '' === $live ) {
					$out['skip'] = self::NOT_LIVE;
					break;
				}
				$out['why']     = $live;
				$out['message'] = ucfirst( $live ) . '. ' . self::LIVE_MESSAGE;
				break;
			default:
				$out['skip'] = self::no_consent( $risk );
		}
		// Only the calls that run or may write PHP: the add-on that brings them may decide with its
		// options. The risks that always ask stay as they are.
		if ( Risk::POWER === $risk || self::WHEN_WRITES_PHP === $case ) {
			/**
			 * The rule of Confirmation for a call that runs or may write PHP.
			 *
			 * @param array  $rule why, message, skip ('' when it asks).
			 * @param Call   $call The call.
			 * @param string $case 'always' (risk "power") or WHEN_WRITES_PHP.
			 */
			$rule = apply_filters( \Synenia\Kernel\Extension::CONFIRMATION, $out, $call, $case );
			if ( is_array( $rule ) && is_string( $rule['why'] ?? null ) && is_string( $rule['message'] ?? null ) && is_string( $rule['skip'] ?? null ) ) {
				$out = array(
					'why'     => $rule['why'],
					'message' => $rule['message'],
					'skip'    => $rule['skip'],
				);
			}
		}
		$call->context['confirmation'] = $out;
		return $out;
	}

	/**
	 * Why a call that may write the PHP the site loads asks, '' when nothing it writes can: each file
	 * target and each file it writes is judged by name and content (may_run_php()), each other
	 * target by the journal (null, unknown or failing: it asks). A call that names nothing asks.
	 */
	private function writes_php( Call $call ): string {
		$files   = (array) $call->definition->written_files( $call );
		$targets = (array) Copy::targets( $call );
		if ( ! $targets && ! $files ) {
			return 'it may write PHP the site loads (the call names no target)';
		}
		foreach ( $targets as $target ) {
			if ( ! $target instanceof Target ) {
				return 'it writes a target of unknown type';
			}
			if ( 'file' === $target->type ) {
				$content = array_key_exists( $target->id, $files ) ? $files[ $target->id ] : null;
				unset( $files[ $target->id ] );
				if ( self::may_run_php( $target->id, null === $content ? null : (string) $content ) ) {
					return 'it writes a file the site may run as PHP or that makes the server or WordPress load code (' . $target->key() . ')';
				}
				continue;
			}
			try {
				$runs = null === $this->runs_php ? null : ( $this->runs_php )( $target );
			} catch ( \Throwable $e ) {
				$runs = null;
			}
			if ( false !== $runs ) {
				return 'it changes PHP the site loads (' . $target->key() . ')';
			}
		}
		foreach ( $files as $path => $content ) {
			if ( self::may_run_php( (string) $path, null === $content ? null : (string) $content ) ) {
				return 'it writes a file the site may run as PHP or that makes the server or WordPress load code (' . $path . ')';
			}
		}
		return '';
	}

	/** Why a tool outside the rule does not ask (a read, or a write that puts no file on disk). */
	private static function no_consent( string $risk ): string {
		if ( Risk::READ === $risk ) {
			return 'the interface is "read": it changes nothing, nothing to confirm';
		}
		return 'the interface is "' . $risk . '" and the tool writes no files: nothing to confirm';
	}

	public function before( Call $call, string $node ): ?Result {
		$rule = $this->decide( $call );
		if ( '' !== $rule['skip'] ) {
			$call->skipped( self::ID, $rule['skip'] );
			return null;
		}
		$why    = $rule['why'];
		$person = null !== $this->person_required && ( $this->person_required )();
		// #108 (17): a next batch of a job already confirmed.
		$job_why = '';
		if ( '' !== $call->job && $call->definition->declares_job() ) {
			$job     = null;
			$job_why = $this->job_refusal( $call, $person, $job );
			if ( '' === $job_why && null !== $job ) {
				$call->noted( self::ID, 'applied: ' . $why . '; within a job confirmed ' . ( $job['by_person'] ? 'by the person' : 'with confirm=true' ) . ', budget ' . $job['rows'] . ' rows (' . $job['left'] . ' left), job ' . substr( hash( 'sha256', $call->job ), 0, 8 ) );
				$this->next_job( $call, $job['rows'], $job['by_person'], $job['expiry'], $this->job_key() );
				return null;
			}
		}
		$extra = '' === $job_why ? array() : array( 'job' => 'not used: ' . $job_why . '. Confirm again: the answer opens a new job.' );
		$after = '' === $job_why ? '' : '; the job sent was not used (' . $job_why . ')';
		if ( $call->confirm && $this->granted && ( $this->granted )( $call ) ) {
			$call->noted( self::ID, 'applied: ' . $why . '; approved by the person in a dialog of their program' );
			$this->open_job( $call, true );
			return null;
		}
		if ( $call->confirm && $person ) {
			$call->noted( self::ID, 'applied: ' . $why . '; on this site the person confirms, confirm=true from an AI is not enough' . $after );
			return Result::fail(
				new \WP_Error(
					'synenia_person_required',
					'On this site a change like this is approved by the person, not confirmed by the AI. Call the tool synenia-confirm with ability "' . $call->ability . '" and the same input without confirm: the program of the user shows them the change and asks. If that tool answers that it cannot ask, tell the user.',
					array( 'plan' => Permissions::plan( $call ) ) + $extra
				)
			);
		}
		if ( $call->confirm ) {
			$call->noted( self::ID, 'applied: ' . $why . '; confirmed with confirm=true' );
			$this->open_job( $call, false );
			return null;
		}
		$call->noted( self::ID, 'applied: ' . $why . ' and confirm=true is missing' . $after );
		return Result::fail(
			new \WP_Error(
				'synenia_confirm_required',
				$rule['message'] . ( $call->definition->declares_job() && '' !== $this->job_key() ? ' ' . self::JOB_MESSAGE : '' ),
				array( 'plan' => Permissions::plan( $call ) ) + $extra
			)
		);
	}
}
