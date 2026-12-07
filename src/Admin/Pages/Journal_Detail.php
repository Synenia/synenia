<?php
/**
 * MCP Activity, the page of one entry: what was asked, the steps of the pipeline it went through, the differences of every change it made with Undo, Redo and Download before, the response.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\Admin;
use Synenia\Admin\Layout;
use Synenia\Admin\View;
use Synenia\Journal\Journal;
use Synenia\Kernel\Fact;
use Synenia\Kernel\Nodes;
use Synenia\Kernel\Routines;
use Synenia\Kernel\Trace_Legacy;
use Synenia\Output\Scrubber;
use Synenia\Plugin;
use Synenia\Storage\Activity;
use Synenia\Storage\Call_Log;
use Synenia\Storage\Log_Query;
use Synenia\Storage\Paths;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Journal_Detail {

	/** Above this size a state is not shown as text. */
	const MAX_DIFF = 2097152;

	public static function detail( int $id ): void {
		$row  = Log_Query::get( $id );
		$back = Admin::page_url( array(), 'synenia-journal' );
		if ( ! $row ) {
			echo '<p><a href="' . esc_url( $back ) . '">← ' . esc_html__( 'MCP Activity', 'synenia' ) . '</a></p>';
			echo '<div class="synenia-card synenia-muted">' . esc_html__( 'Entry not found (it may have been cleaned up).', 'synenia' ) . '</div>';
			return;
		}
		$type    = Journal_Page::type_label( Journal_Page::shown_type( $row ) );
		$outcome = Journal_Page::outcome_label( (string) $row['outcome'] );
		$time    = strtotime( $row['created'] . ' UTC' );
		$path    = Activity::path( $row );
		$carried = Activity::TRANSPORT === $path ? Activity::ability( $row ) : '';
		$code    = Activity::error_code( $row );
		$server  = '' !== (string) ( $row['server'] ?? '' ) ? (string) $row['server'] : (string) ( Log_Query::servers_for( array( (string) ( $row['request_id'] ?? '' ) ) )[ (string) ( $row['request_id'] ?? '' ) ] ?? '' );

		echo '<p class="synenia-back"><a href="' . esc_url( $back ) . '">← ' . esc_html__( 'MCP Activity', 'synenia' ) . '</a></p>';
		echo '<div class="synenia-card synenia-detail">';
		echo '<div class="synenia-detail-head"><div><h2><span class="synenia-ability">' . esc_html( '' !== $carried ? $carried : $row['ability'] ) . '</span></h2>';
		echo '<p class="synenia-muted">' . esc_html( View::datetime( $time ) );
		if ( Activity::TRANSPORT === $path ) {
			echo ' · ' . esc_html( '' !== $carried ? __( 'MCP request: refused before the interface ran', 'synenia' ) : __( 'MCP request', 'synenia' ) );
		}
		echo '</p></div>';
		echo '<a class="synenia-close" href="' . esc_url( $back ) . '" aria-label="' . esc_attr__( 'Back to MCP Activity', 'synenia' ) . '">×</a></div>';

		// Same order and same words as the list: who was called, for what, how it went, by whom.
		echo '<div class="synenia-tiles">';
		self::tile( __( 'Module', 'synenia' ), Journal_Page::module_cell( $row, $server ) );
		self::tile( __( 'Type', 'synenia' ), Layout::badge( $type[0], $type[1] ) );
		self::tile( __( 'Outcome', 'synenia' ), '<span class="synenia-status synenia-status-' . esc_attr( $outcome[1] ) . '">' . esc_html( ucfirst( $outcome[0] ) ) . '</span>' . ( '' !== $code ? '<span class="synenia-via synenia-errcode">' . esc_html( $code ) . '</span>' : '' ) );
		self::tile( __( 'Access', 'synenia' ), Journal_Page::access_cell( $row ) );
		self::tile( __( 'Duration', 'synenia' ), esc_html( number_format_i18n( (int) $row['duration_ms'] / 1000, 2 ) . ' s' ) );
		echo '</div>';

		echo '<div class="synenia-detail-body">';
		if ( ! empty( $row['error'] ) ) {
			$message = '' !== $code ? ltrim( substr( (string) $row['error'], strlen( $code ) + 1 ) ) : (string) $row['error'];
			echo '<div class="synenia-notice is-error synenia-errbox"><p><strong>' . esc_html( '' !== $code ? $code : __( 'Error', 'synenia' ) ) . '</strong></p><p>' . esc_html( $message ) . '</p></div>';
		}
		if ( ! empty( $row['reason'] ) ) {
			echo '<p class="synenia-reason"><span class="synenia-tile-label">' . esc_html__( 'Reason given by the agent', 'synenia' ) . '</span> <em>' . esc_html( $row['reason'] ) . '</em></p>';
		}

		// For people first: what protected the call and what it changed; the technical parts after.
		self::pipeline( $row );

		$changes = '' !== (string) $row['call_id'] ? Plugin::journal()->store()->query( array( 'call_id' => $row['call_id'] ), 50 ) : array();
		if ( $changes ) {
			self::section( __( 'Changes', 'synenia' ), 'dashicons-backup' );
			foreach ( array_reverse( $changes ) as $change ) {
				self::change( Plugin::journal(), (int) $change['id'] );
			}
		}

		self::section( __( 'Technical details', 'synenia' ), 'dashicons-admin-tools' );
		echo '<dl class="synenia-dl">';
		if ( '' !== $carried || Activity::TRANSPORT === $path ) {
			echo '<dt>' . esc_html__( 'MCP method', 'synenia' ) . '</dt><dd><code>' . esc_html( $row['ability'] ) . '</code></dd>';
		}
		if ( '' !== (string) $row['call_id'] ) {
			echo '<dt>' . esc_html__( 'Call', 'synenia' ) . '</dt><dd>' . self::copyable( (string) $row['call_id'] ) . '</dd>'; // phpcs:ignore
		}
		if ( ! in_array( (string) $row['session_id'], array( '', 'none' ), true ) ) {
			echo '<dt>' . esc_html__( 'MCP session', 'synenia' ) . '</dt><dd>' . self::copyable( (string) $row['session_id'] ) . '</dd>'; // phpcs:ignore
		}
		if ( '' !== $server ) {
			echo '<dt>' . esc_html__( 'MCP server', 'synenia' ) . '</dt><dd><code>' . esc_html( $server ) . '</code> <span class="synenia-muted">' . esc_html( rest_url( 'mcp/' . $server ) ) . '</span></dd>';
		}
		if ( '' === Plugin::registry()->module_of( Activity::ability( $row ) ) ) {
			$plugin = Journal_Page::plugin_of( Activity::module( $row, Call_Log::module_lookup() ) );
			if ( $plugin ) {
				echo '<dt>' . esc_html__( 'Plugin', 'synenia' ) . '</dt><dd>' . esc_html( $plugin['name'] . ' ' . $plugin['version'] ) . '</dd>';
			}
		}
		// Who allowed it matters for what can change the site, not for a read.
		if ( Activity::PIPELINE === $path && in_array( (string) $row['type'], array( 'change', 'code', 'undo', 'external' ), true ) ) {
			echo '<dt>' . esc_html__( 'Authorized by', 'synenia' ) . '</dt><dd>' . esc_html( Journal_Page::grant_text( (string) ( $row['granted_by'] ?? '' ) ) ) . '</dd>';
		}
		$u = get_userdata( (int) $row['user_id'] );
		echo '<dt>' . esc_html__( 'WordPress user', 'synenia' ) . '</dt><dd>' . esc_html( $u ? $u->user_login : ( (int) $row['user_id'] ? '#' . (int) $row['user_id'] : '–' ) ) . '</dd>';
		if ( '' !== (string) ( $row['request_id'] ?? '' ) ) {
			$same  = Log_Query::query( array( 'view' => 'all', 'request_id' => $row['request_id'] ), 20 );
			$links = array();
			foreach ( $same as $other ) {
				if ( (int) $other['id'] === (int) $row['id'] ) {
					continue;
				}
				$label   = 'mcp' === $other['source'] ? __( 'MCP request', 'synenia' ) : (string) $other['ability'];
				$links[] = '<a href="' . esc_url( Admin::page_url( array( 'entry' => (int) $other['id'] ), 'synenia-journal' ) ) . '">' . esc_html( $label ) . '</a>';
			}
			if ( $links ) {
				echo '<dt>' . esc_html( 'mcp' === $row['source'] ? __( 'Calls in this request', 'synenia' ) : __( 'Same HTTP request', 'synenia' ) ) . '</dt><dd>' . implode( ' · ', $links ) . '</dd>'; // phpcs:ignore
			}
		}
		if ( ! empty( $row['parent_id'] ) ) {
			echo '<dt>' . esc_html__( 'Called by', 'synenia' ) . '</dt><dd><code>' . esc_html( $row['parent_id'] ) . '</code></dd>';
		}
		echo '</dl>';

		if ( ! in_array( trim( (string) $row['input'] ), array( '', '[]', '{}', 'null' ), true ) ) {
			self::json_block( __( 'Parameters', 'synenia' ), 'dashicons-upload', (string) $row['input'] );
		}
		if ( '' !== (string) ( $row['response'] ?? '' ) ) {
			self::json_block( __( 'Response', 'synenia' ), 'dashicons-download', (string) $row['response'] );
		}
		echo '</div></div>';
	}

	/** Title of a section of the detail, with what goes on its right (a note, a Copy button). */
	private static function section( string $title, string $icon, string $aside = '' ): void {
		echo '<div class="synenia-section"><h3><span class="dashicons ' . esc_attr( $icon ) . '"></span> ' . esc_html( $title ) . '</h3>' . $aside . '</div>'; // phpcs:ignore
	}

	private static function tile( string $label, string $html ): void {
		echo '<div class="synenia-tile"><div class="synenia-tile-label">' . esc_html( $label ) . '</div><div class="synenia-tile-value">' . $html . '</div></div>'; // phpcs:ignore
	}

	private static function copyable( string $value ): string {
		$id = 'fc-' . substr( md5( $value ), 0, 8 );
		return '<span class="synenia-copyline"><code id="' . esc_attr( $id ) . '">' . esc_html( $value ) . '</code><button type="button" class="synenia-copy is-icon" data-synenia-copy="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Copy', 'synenia' ) . '"><span class="dashicons dashicons-admin-page"></span></button></span>';
	}

	private static function json_block( string $title, string $icon, string $json ): void {
		$data   = json_decode( $json, true );
		$pretty = null === $data ? $json : (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$id     = 'fj-' . substr( md5( $title . $json ), 0, 8 );
		self::section( $title, $icon, '<button type="button" class="synenia-copy" data-synenia-copy="' . esc_attr( $id ) . '"><span class="dashicons dashicons-admin-page"></span> ' . esc_html__( 'Copy', 'synenia' ) . '</button>' );
		echo '<pre class="synenia-pre" id="' . esc_attr( $id ) . '">' . esc_html( $pretty ) . '</pre>';
	}

	private static function change( Journal $journal, int $change_id ): void {
		$change = $journal->store()->get( $change_id );
		if ( ! $change ) {
			return;
		}
		$before  = Journal::decode( $change['before_state'] ?? null );
		$current = $journal->current( (string) $change['target_type'], (string) $change['target_id'] );
		$drifted = 'active' === $change['status'] && $journal->drift_hash( (string) $change['target_type'], $current ) !== $change['after_hash'];

		echo '<div class="synenia-change"><h4>' . esc_html( $change['target_type'] . ': ' . $change['label'] ) . ' ';
		echo Layout::badge( (string) $change['status'], 'active' === $change['status'] ? 'ok' : 'muted' ) . '</h4>'; // phpcs:ignore
		if ( $change['reason'] ) {
			echo View::muted( (string) $change['reason'] ); // phpcs:ignore
		}

		$old = self::text_of( (string) $change['target_type'], $before, (string) $change['target_id'] );
		$new = self::text_of( (string) $change['target_type'], $current, (string) $change['target_id'] );
		if ( null === $old || null === $new ) {
			echo View::muted( __( 'Binary or too large to show.', 'synenia' ) ); // phpcs:ignore
		} else {
			$diff = wp_text_diff( $old, $new, array( 'title_left' => __( 'Before', 'synenia' ), 'title_right' => __( 'Now', 'synenia' ) ) );
			echo '<div class="synenia-diff">' . ( $diff ? $diff : '<p class="synenia-muted">' . esc_html__( 'No difference with the current state.', 'synenia' ) . '</p>' ) . '</div>'; // phpcs:ignore
		}

		echo '<p>';
		if ( 'active' === $change['status'] && ! $drifted ) {
			echo Layout::button_form( 'undo', __( 'Undo', 'synenia' ), 'button button-primary', array( 'change_id' => $change_id ) ); // phpcs:ignore
		} elseif ( 'active' === $change['status'] ) {
			echo '<span class="synenia-error">' . esc_html__( 'Changed again after this change: undoing it would also wipe the later change.', 'synenia' ) . '</span> ';
			echo Layout::button_form( 'undo', __( 'Undo anyway', 'synenia' ), 'button synenia-danger', array( 'change_id' => $change_id, 'force' => 1 ) ); // phpcs:ignore
		} elseif ( 'undone' === $change['status'] ) {
			echo Layout::button_form( 'redo', __( 'Redo', 'synenia' ), 'button', array( 'change_id' => $change_id ) ); // phpcs:ignore
		} else {
			echo Layout::badge( __( 'not undoable', 'synenia' ), 'muted' ) . ' '; // phpcs:ignore
		}
		if ( 'file' === $change['target_type'] && is_array( $before ) && isset( $before['blob'] ) ) {
			echo Layout::button_form( 'download_before', __( 'Download before', 'synenia' ), 'button', array( 'change_id' => $change_id ) ); // phpcs:ignore
		}
		echo '</p></div>';
	}

	/** Target types whose state is a serialized value, shown unserialized. */
	const SERIALIZED_TYPES = array( 'option', 'pixelyoursite_setting' );

	/**
	 * A state as text for the diff, null when it cannot be shown. Secrets are redacted
	 * (Scrubber::value): the state itself stays raw in the journal for undo.
	 *
	 * @param string $id Target id (an option name says whether the whole value is a secret).
	 */
	public static function text_of( string $type, ?array $state, string $id = '' ): ?string {
		if ( null === $state ) {
			return '';
		}
		if ( 'file' === $type ) {
			return self::file_text( $state );
		}
		if ( in_array( $type, self::SERIALIZED_TYPES, true ) && isset( $state['value'] ) ) {
			$value = Scrubber::value( maybe_unserialize( $state['value'] ), $id );
			return is_string( $value ) ? $value : (string) wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		return (string) wp_json_encode( Scrubber::value( $state ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/** File content from a journal blob, without the guard line; null when too large or binary. */
	public static function file_text( array $state ): ?string {
		if ( ! empty( $state['too_large'] ) || empty( $state['blob'] ) || (int) ( $state['size'] ?? 0 ) > self::MAX_DIFF ) {
			return null;
		}
		$path = Paths::data_dir( 'journal' ) . '/' . basename( (string) $state['blob'] );
		if ( ! is_readable( $path ) ) {
			return null;
		}
		$content = substr( (string) file_get_contents( $path ), strlen( "<?php exit; ?>\n" ) );
		return false !== strpos( $content, "\0" ) ? null : $content;
	}

	/** The path of the call through the pipeline: a stepper, then one row per step. */
	private static function pipeline( array $row ): void {
		$trace = json_decode( (string) ( $row['trace'] ?? '' ), true );
		$path  = Activity::path( $row );
		if ( Activity::OUTSIDE === $path || Activity::TRANSPORT === $path ) {
			self::section( __( 'Pipeline', 'synenia' ), 'dashicons-randomize' );
			echo Activity::OUTSIDE === $path
				? '<div class="synenia-notice is-warn"><p>' . esc_html( Journal_Page::path_text( $path )[1] ) . '</p></div>'
				: '<p class="synenia-muted">' . esc_html( Journal_Page::path_text( $path )[1] ) . '</p>';
			return;
		}
		if ( ! is_array( $trace ) || ! $trace ) {
			return;
		}
		list( $ran, $all ) = self::routines_count( $trace );
		/* translators: 1: routines that ran, 2: routines in all. */
		self::section( __( 'Pipeline', 'synenia' ), 'dashicons-randomize', '<span class="synenia-muted">' . esc_html( sprintf( __( '%1$d of %2$d routines ran for this call', 'synenia' ), $ran, $all ) ) . '</span>' );
		self::pipe( $trace, $row );
	}

	/**
	 * How many routines ran for a call, and of how many: the routines this site can run, and the ones
	 * that worked in this call (not an added routine of another level). A trace saved before 0.58
	 * (no step has "routines") knew only the built-in routines: only those count.
	 *
	 * @param array[]                             $trace    Steps of the trace.
	 * @param \Synenia\Kernel\Routine_Registry|null $registry The routines added; null: the ones of this site.
	 * @return array{0: int, 1: int} Ran, in all.
	 */
	public static function routines_count( array $trace, ?\Synenia\Kernel\Routine_Registry $registry = null ): array {
		$routines = Routines::from_trace( $trace, $registry );
		$here     = array_flip( Routines::runnable( $registry ) );
		$routines = array_filter( $routines, static fn( array $r, string $id ): bool => isset( $here[ $id ] ) || 'not_reached' !== $r['state'], ARRAY_FILTER_USE_BOTH );
		if ( Trace_Legacy::is_old( $trace ) ) {
			$routines = array_intersect_key( $routines, array_flip( Routines::BUILT_IN ) );
		}
		$ran = count( array_filter( $routines, static fn( array $r ): bool => in_array( $r['state'], array( 'ran', 'stopped', 'failed' ), true ) ) );
		return array( $ran, count( $routines ) );
	}

	/**
	 * The words of a status, the same for a step of the pipeline (pass, skip, stop, error, exception,
	 * ok) and for a routine in it (ran, skipped, stopped, failed).
	 *
	 * @return array{0: string, 1: string} Label, tone.
	 */
	public static function status_label( string $status ): array {
		$same   = array(
			'ran'     => 'pass',
			'skipped' => 'skip',
			'stopped' => 'stop',
			'failed'  => 'error',
		);
		$labels = array(
			'pass'      => array( __( 'passed', 'synenia' ), 'ok' ),
			'ok'        => array( __( 'ok', 'synenia' ), 'ok' ),
			'skip'      => array( __( 'not needed', 'synenia' ), 'muted' ),
			'stop'      => array( __( 'stopped the call', 'synenia' ), 'write' ),
			'error'     => array( __( 'error', 'synenia' ), 'error' ),
			'exception' => array( __( 'error', 'synenia' ), 'error' ),
		);
		return $labels[ $same[ $status ] ?? $status ] ?? array( $status, 'muted' );
	}

	/**
	 * The badge of a step that did not simply go through: not needed, did not run (left out because
	 * the call had already ended in an error), stopped the call, error. A step that went through has
	 * none: the marks of its routines say how they went. A node the call never reached (complete()) did
	 * not run. Pure.
	 *
	 * @return array{0: string, 1: string}|null Label, tone; null for no badge.
	 */
	public static function step_badge( array $step, bool $dry = false ): ?array {
		$status = (string) ( $step['status'] ?? '' );
		if ( $dry && 'dry_run' === self::stage_of( $step ) && 'stop' === $status ) {
			return array( __( 'plan returned, nothing changed', 'synenia' ), 'ok' ); // #29: the expected outcome.
		}
		if ( 'skip' === $status && ! empty( $step['missing'] ) ) {
			return $dry ? array( __( 'not part of a dry run', 'synenia' ), 'muted' ) : array( __( 'did not run', 'synenia' ), 'muted' );
		}
		if ( 'skip' === $status ) {
			return false !== strpos( (string) ( $step['note'] ?? '' ), Routines::ENDED_IN_ERROR ) ? array( __( 'did not run', 'synenia' ), 'muted' ) : self::status_label( 'skip' );
		}
		return in_array( $status, array( 'stop', 'error', 'exception' ), true ) ? self::status_label( $status ) : null;
	}

	/**
	 * The mark of a routine that worked: a green tick when it passed, a red cross when it stopped
	 * the call or failed, with the words for a screen reader; nothing for one that was not needed
	 * (the same mark as "Last results" on the page of a routine). Pure.
	 */
	public static function mark( string $status ): string {
		if ( ! in_array( $status, array( 'ran', 'stopped', 'failed' ), true ) ) {
			return '';
		}
		$ok = 'ran' === $status;
		return '<span class="synenia-routine-mark ' . ( $ok ? 'is-ok' : 'is-ko' ) . '" aria-hidden="true">' . ( $ok ? '&#10003;' : '&#10007;' ) . '</span>';
	}

	/**
	 * The places of the pipeline a saved trace has a step for, in order: the nodes before the tool
	 * that some routine works in, the tool, the nodes after it, the ones a trace has (Nodes::stored():
	 * not Log). A call inside another runs only the nodes for children.
	 *
	 * @return array<int, array{0: string, 1: string}> Node, phase.
	 */
	public static function slots( \Synenia\Kernel\Routine_Registry $registry, bool $child ): array {
		$out = array();
		foreach ( array( 'before' => Nodes::BEFORE, 'after' => Nodes::AFTER ) as $phase => $nodes ) {
			if ( 'after' === $phase ) {
				$out[] = array( 'run', 'run' );
			}
			foreach ( $nodes as $node ) {
				if ( Nodes::stored( $node ) && ( ! $child || Nodes::children( $node ) ) && $registry->at( $node, $phase ) ) {
					$out[] = array( $node, $phase );
				}
			}
		}
		return $out;
	}

	/**
	 * The whole pipeline for a trace: its steps as they are, in their order, with the places of
	 * $slots it has no step for (a call stopped before the tool, an error) put where they belong,
	 * as steps that did not run ("missing"). A step is placed by its node and phase in the order of
	 * the pipeline; the step of the added routines alone (a node after the tool, phase before) goes
	 * right before the tool; one that has no place stays where it is and moves nothing. Only a call
	 * that was stopped (a step that stopped it, or no step for the tool) or a call inside another gets
	 * places added: a call that went through is drawn as it was saved, so a routine added later on a
	 * node never shows a "did not run" on the calls made before it. Pure.
	 *
	 * @param array[] $trace Steps of the trace.
	 * @param array[] $slots What slots() returns.
	 * @param bool    $child The call ran inside another.
	 * @return array[]
	 */
	public static function complete( array $trace, array $slots, bool $child = false ): array {
		$trace   = array_values( array_filter( $trace, 'is_array' ) );
		$stopped = ! in_array( 'run', array_map( static fn( array $s ): string => self::stage_of( $s ), $trace ), true )
			|| in_array( 'stop', array_map( static fn( array $s ) => $s['status'] ?? null, $trace ), true );
		if ( ! $stopped && ! $child ) {
			return $trace;
		}
		$order = array();
		foreach ( Nodes::BEFORE as $node ) {
			$order[] = array( $node, 'before' );
		}
		$order[] = array( 'run', 'run' );
		foreach ( Nodes::AFTER as $node ) {
			$order[] = array( $node, 'after' );
		}
		$wanted = array();
		foreach ( $slots as $slot ) {
			$wanted[ $slot[0] . ':' . $slot[1] ] = true;
		}
		$out  = array();
		$next = 0;
		$fill = static function ( int $to ) use ( &$out, &$next, $order, $wanted ): void {
			for ( ; $next < $to; $next++ ) {
				if ( isset( $wanted[ $order[ $next ][0] . ':' . $order[ $next ][1] ] ) ) {
					$out[] = array( 'stage' => $order[ $next ][0], 'phase' => $order[ $next ][1], 'status' => 'skip', 'missing' => true );
				}
			}
		};
		foreach ( $trace as $step ) {
			$stage = self::stage_of( $step );
			$phase = is_string( $step['phase'] ?? null ) ? $step['phase'] : '';
			$count = count( $order );
			if ( 'before' === $phase && ! in_array( $stage, Nodes::BEFORE, true ) ) {
				// The step of the added routines alone (Pipeline::run_early()): right before the tool.
				$fill( count( Nodes::BEFORE ) );
				$out[] = $step;
				continue;
			}
			for ( $k = $next; $k < $count; $k++ ) {
				if ( $order[ $k ][0] === $stage && ( '' === $phase || $order[ $k ][1] === $phase ) ) {
					$fill( $k );
					$next = $k + 1;
					break;
				}
			}
			$out[] = $step;
		}
		$fill( count( $order ) );
		return $out;
	}

	/** The node of a saved step, '' when the trace has none or something that is not a name. Pure. */
	/** Whether the call was a dry run: its plan was returned by the dry_run step (#29). Pure. */
	public static function is_dry_run( array $trace ): bool {
		foreach ( $trace as $step ) {
			if ( is_array( $step ) && 'dry_run' === self::stage_of( $step ) && 'stop' === ( $step['status'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	public static function stage_of( array $step ): string {
		return is_string( $step['stage'] ?? null ) ? $step['stage'] : '';
	}

	/**
	 * The pipeline as nodes, in the order the call went through them, complete (complete()): on the
	 * left the routines that worked in each node, one per line with their mark (the routine of the
	 * stage again on each node, "continued" after its first; the nodes of one routine joined by its
	 * line), in the middle the node, on the right its name and what it did. A node that did not
	 * apply or was not reached is grey, with no routine named. The name of a routine opens, under
	 * the step, what it did and found (admin.js; without script it stays open). The tool sits in
	 * the middle, between what runs before it and what runs after.
	 *
	 * @param array[]|null $slots The places to draw (slots()); null: the ones of this site for this call.
	 */
	private static function pipe( array $trace, array $row, ?array $slots = null ): void {
		$catalog = Routines::catalog();
		$owners  = Routines::owners( $catalog );
		// Every step, in order, with the ones never reached; the ones that did not apply are greyed out (is-skip) with why.
		$child = ! empty( $row['parent_id'] );
		$trace = self::complete( $trace, $slots ?? self::slots( Plugin::routines(), $child ), $child );
		$dry   = self::is_dry_run( $trace );
		$named = array();
		$prev  = null;
		$count = count( $trace );
		echo '<ol class="synenia-pipe"><li class="synenia-pipe-head"><span class="synenia-pipe-routine">' . esc_html__( 'Routines', 'synenia' ) . '</span><span></span><span class="synenia-pipe-body">' . esc_html__( 'Step of the pipeline · what it did', 'synenia' ) . '</span></li>';
		foreach ( $trace as $i => $step ) {
			$stage  = self::stage_of( $step );
			$status = is_string( $step['status'] ?? null ) ? $step['status'] : '';
			$plan   = $dry && 'dry_run' === $stage && 'stop' === $status; // #29: the plan is the outcome, not a stop.
			$status = $plan ? 'pass' : $status;
			$ms     = empty( $step['missing'] ) ? '<span class="synenia-pipe-ms">' . esc_html( number_format_i18n( (float) ( $step['ms'] ?? 0 ), 1 ) ) . ' ms</span>' : '';
			if ( 'run' === $stage && ! empty( $step['missing'] ) ) {
				// The tool did not run: grey, no outcome.
				echo '<li class="synenia-pipe-tool is-skip"><span class="synenia-pipe-routine"></span><span class="synenia-pipe-dot" aria-hidden="true"></span><div class="synenia-pipe-body"><strong><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span> ' . esc_html__( 'The tool', 'synenia' ) . ' <code>' . esc_html( (string) ( $row['ability'] ?? '' ) ) . '</code></strong></div></li>';
				$prev = null;
				continue;
			}
			if ( 'run' === $stage ) {
				$ok = 'ok' === $status;
				echo '<li class="synenia-pipe-tool' . ( $ok ? '' : ' is-error' ) . '"><span class="synenia-pipe-routine"></span><span class="synenia-pipe-dot" aria-hidden="true"></span><div class="synenia-pipe-body"><strong><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span> ' . esc_html__( 'The tool', 'synenia' ) . ' <code>' . esc_html( (string) ( $row['ability'] ?? '' ) ) . '</code></strong> ' . Layout::badge( $ok ? __( 'ok', 'synenia' ) : __( 'error', 'synenia' ), $ok ? 'ok' : 'error' ) . ( ! empty( $step['code'] ) ? ' <code>' . esc_html( (string) $step['code'] ) . '</code>' : '' ) . $ms . '</div></li>'; // phpcs:ignore
				$prev = null;
				continue;
			}
			$owner = self::node_owner( $step, $owners );
			$after = $trace[ $i + 1 ] ?? array();
			$next  = $i + 1 < $count ? self::node_owner( $after, $owners ) : '';
			$first = $owner !== $prev;
			$cls   = array( 'synenia-pipe-node', 'is-' . ( 'skip' === $status ? 'skip' : ( in_array( $status, array( 'pass', 'ok' ), true ) ? 'done' : ( 'stop' === $status ? 'stop' : 'error' ) ) ) );
			if ( '' !== $owner ) {
				$cls[] = 'in-routine';
				$cls[] = $first ? 'is-first' : 'is-more';
				if ( $next !== $owner ) {
					$cls[] = 'is-last';
				}
			}
			$anchor = '' !== $owner && ! isset( $named[ $owner ] ) ? ' id="synenia-node-' . esc_attr( $owner ) . '"' : '';
			echo '<li class="' . esc_attr( implode( ' ', $cls ) ) . '"' . $anchor . '><span class="synenia-pipe-routine">'; // phpcs:ignore
			$opened = array();
			// A step that did not apply names no routine.
			foreach ( 'skip' === $status ? array() : self::step_routines( $step ) as $id => $outcome ) {
				$outcome['status'] = $plan && 'stopped' === ( $outcome['status'] ?? '' ) ? 'ran' : $outcome['status'];
				$routine = $catalog[ $id ] ?? array( 'label' => $id, 'icon' => 'admin-generic' );
				$panel   = 'synenia-pipe-' . $i . '-' . sanitize_html_class( $id );
				$again   = $id === $owner && isset( $named[ $owner ] ) ? '<span class="synenia-pipe-again">' . esc_html__( 'continued', 'synenia' ) . '</span>' : '';
				echo '<span class="synenia-pipe-name is-' . esc_attr( $outcome['status'] ) . '">' . self::mark( $outcome['status'] ) . '<button type="button" class="synenia-pipe-open" aria-expanded="true" aria-controls="' . esc_attr( $panel ) . '" data-synenia-pipe-open><span class="dashicons dashicons-' . esc_attr( $routine['icon'] ) . '" aria-hidden="true"></span>' . esc_html( $routine['label'] ) . '</button><span class="screen-reader-text">' . esc_html( self::status_label( $outcome['status'] )[0] ) . '</span>' . $again . '</span>'; // phpcs:ignore
				$opened[] = array( $panel, $id, $routine, $outcome );
			}
			echo '</span><span class="synenia-pipe-dot" aria-hidden="true"></span><div class="synenia-pipe-body">';
			$badge = self::step_badge( $step, $dry );
			echo '<strong>' . esc_html( Nodes::label( $stage ) ) . '</strong>' . ( null !== $badge ? ' ' . Layout::badge( $badge[0], $badge[1] ) : '' ) . $ms; // phpcs:ignore
			$notes = Routines::step_notes( $step );
			if ( ! $notes && '' !== Nodes::note( $stage ) ) {
				$notes = array( Nodes::note( $stage ) );
			}
			if ( ! empty( $step['code'] ) && 'skip' !== $status ) {
				array_unshift( $notes, (string) $step['code'] );
			}
			if ( $notes ) {
				echo '<span class="synenia-pipe-note">' . esc_html( implode( ' · ', $notes ) ) . '</span>';
			}
			foreach ( $opened as $one ) {
				// What the step already says above (the reason it stopped the call too) is not said again in the panel; its facts are.
				if ( in_array( $one[3]['summary'], $notes, true ) || implode( ' · ', $notes ) === $one[3]['summary'] ) {
					$one[3]['summary'] = '';
				}
				echo self::routine_panel( $one[0], $one[1], $one[2], $one[3], isset( $catalog[ $one[1] ] ) ); // phpcs:ignore
			}
			echo '</div></li>';
			if ( '' !== $owner ) {
				$named[ $owner ] = true;
			}
			$prev = $owner;
		}
		echo '</ol>';
	}

	/**
	 * The built-in routine a node of the pipe belongs to, '' for none. A step that did not apply
	 * shows no routine; nor does a step whose routines are listed without the one of its stage (the
	 * step of the added routines alone, right before the tool: Pipeline::run_early()), or with it
	 * only as skipped (not needed while an added routine worked). A step saved before 0.58 has no
	 * list: the routine of its stage in the map of 0.57 (Trace_Legacy). Pure when $owners is passed
	 * (pipe() builds it once per page); without it, it reads the routines of this site.
	 *
	 * @param array<string, string>|null $owners Node => routine (Routines::owners()); null: of this site.
	 */
	public static function node_owner( array $step, ?array $owners = null ): string {
		if ( 'skip' === ( $step['status'] ?? '' ) ) {
			return '';
		}
		$stage = self::stage_of( $step );
		if ( Trace_Legacy::is_old_step( $step ) ) {
			return Trace_Legacy::routine_of( $stage );
		}
		$owners = $owners ?? Routines::owners( Routines::catalog() );
		$owner  = $owners[ $stage ] ?? '';
		// Not there, or there only as not needed while an added routine worked: not its node.
		$own = '' !== $owner && is_array( $step['routines'][ $owner ] ?? null ) ? (string) ( $step['routines'][ $owner ]['status'] ?? '' ) : '';
		return in_array( $own, array( 'ran', 'stopped', 'failed' ), true ) ? $owner : '';
	}

	/**
	 * The routines that worked in one step, in the format of the trace (status, summary, facts),
	 * without the ones that were skipped. A step saved before 0.58 has no routines: the routine of
	 * its stage stands for it, with the notes of the step as its summary (Trace_Legacy). Pure.
	 *
	 * @return array<string, array{status: string, summary: string, facts: array}>
	 */
	public static function step_routines( array $step ): array {
		if ( Trace_Legacy::is_old_step( $step ) ) {
			return Trace_Legacy::outcomes( $step );
		}
		$out = array();
		foreach ( $step['routines'] as $id => $outcome ) {
			$status = is_array( $outcome ) ? (string) ( $outcome['status'] ?? '' ) : '';
			// Skipped, or no known status: not named (from_trace() leaves the same ones out).
			if ( ! in_array( $status, array( 'ran', 'stopped', 'failed' ), true ) ) {
				continue;
			}
			$out[ (string) $id ] = array(
				'status'  => $status,
				'summary' => trim( (string) ( $outcome['summary'] ?? '' ) ),
				'facts'   => Routines::facts_of( $outcome ),
			);
		}
		return $out;
	}

	/**
	 * The one place that draws the value of a fact, escaped: text as it is, code on its lines, a
	 * list as a list, a link as a link (a page of Synenia through admin_url(); its text, else the
	 * host or the path). A fact that is not one draws nothing; a link that is not safe is text.
	 */
	public static function fact( array $fact ): string {
		$fact = Fact::clean( $fact );
		if ( null === $fact ) {
			return '';
		}
		switch ( $fact[2] ) {
			case Fact::CODE:
				return '<code class="synenia-fact-code">' . esc_html( $fact[1] ) . '</code>';
			case Fact::LIST:
				if ( ! $fact[1] ) {
					return '–';
				}
				return '<ul class="synenia-fact-list"><li>' . implode( '</li><li>', array_map( 'esc_html', $fact[1] ) ) . '</li></ul>';
			case Fact::LINK:
				$admin = Fact::is_synenia_page( $fact[1] );
				$url   = esc_url( $admin ? admin_url( $fact[1] ) : $fact[1], array( 'http', 'https' ) );
				if ( '' === $url ) {
					return esc_html( $fact[1] );
				}
				$text = $fact[3] ?? ( $admin ? $fact[1] : (string) wp_parse_url( $fact[1], PHP_URL_HOST ) );
				return '<a href="' . $url . '" rel="noopener">' . esc_html( '' !== $text ? $text : $fact[1] ) . '</a>';
		}
		return esc_html( $fact[1] );
	}

	/**
	 * What a routine did in one step, opened from its name: its name and mark (with "stopped the
	 * call" or "error" in words when it did not pass), the reason or summary, its facts; a "?" in the
	 * corner leads to its page, for who wants to know how it works.
	 */
	private static function routine_panel( string $panel, string $id, array $routine, array $outcome, bool $known ): string {
		$status = (string) $outcome['status'];
		$state  = self::status_label( $status );
		$html   = '<div class="synenia-pipe-panel" id="' . esc_attr( $panel ) . '" data-synenia-pipe-panel>';
		if ( $known ) {
			/* translators: %s: name of a routine. */
			$how   = sprintf( __( 'How %s works', 'synenia' ), (string) $routine['label'] );
			$html .= '<a class="synenia-pipe-help" href="' . esc_url( Routines_Page::url( $id ) ) . '" title="' . esc_attr( $how ) . '" aria-label="' . esc_attr( $how ) . '">?</a>';
		}
		$html .= '<p class="synenia-pipe-panel-head"><strong>' . esc_html( (string) $routine['label'] ) . '</strong> ' . self::mark( $status );
		$html .= 'ran' === $status ? '<span class="screen-reader-text">' . esc_html( $state[0] ) . '</span>' : '<span class="synenia-pipe-panel-state">' . esc_html( $state[0] ) . '</span>';
		$html .= '</p>';
		if ( '' !== $outcome['summary'] ) {
			$html .= '<p class="synenia-pipe-panel-text">' . esc_html( $outcome['summary'] ) . '</p>';
		}
		if ( $outcome['facts'] ) {
			$html .= '<dl class="synenia-pipe-facts">';
			foreach ( $outcome['facts'] as $fact ) {
				$html .= '<dt>' . esc_html( (string) $fact[0] ) . '</dt><dd>' . self::fact( $fact ) . '</dd>';
			}
			$html .= '</dl>';
		}
		return $html . '</div>';
	}
}
