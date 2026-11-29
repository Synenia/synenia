<?php
/**
 * MCP Activity, the list: one table for calls, with filters, type and outcome. The page of one
 * entry is Journal_Detail.
 */

namespace Synenia\Admin\Pages;

use Synenia\Admin\Admin;
use Synenia\Admin\Layout;
use Synenia\Admin\View;
use Synenia\Plugin;
use Synenia\Storage\Activity;
use Synenia\Storage\Call_Log;
use Synenia\Storage\Blocks;
use Synenia\Storage\Log_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Journal_Page {

	const PER_PAGE = 50;

	public static function render(): void {
		Layout::open( __( 'MCP Activity', 'synenia' ) );
		$entry = isset( $_GET['entry'] ) ? (int) $_GET['entry'] : 0; // phpcs:ignore
		$entry ? Journal_Detail::detail( $entry ) : self::table();
		Layout::close();
	}

	public static function type_label( string $type ): array {
		$types = array(
			'read'     => array( __( 'Read', 'synenia' ), 'read' ),
			'change'   => array( __( 'Change', 'synenia' ), 'write' ),
			'code'     => array( __( 'Free code', 'synenia' ), 'danger' ),
			'dry_run'  => array( __( 'Dry run', 'synenia' ), 'muted' ),
			'undo'     => array( __( 'Undo', 'synenia' ), 'pro' ),
			'external' => array( __( 'External', 'synenia' ), 'danger' ),
			'system'   => array( __( 'System', 'synenia' ), 'muted' ),
			'mcp'      => array( 'MCP', 'read' ),
		);
		return $types[ $type ] ?? array( $type, 'muted' );
	}

	public static function outcome_label( string $outcome ): array {
		$outcomes = array(
			'ok'       => array( 'ok', 'ok' ),
			'blocked'  => array( __( 'blocked', 'synenia' ), 'muted' ),
			'error'    => array( __( 'error', 'synenia' ), 'error' ),
			'restored' => array( __( 'restored', 'synenia' ), 'write' ),
		);
		return $outcomes[ $outcome ] ?? array( '' === $outcome ? '–' : $outcome, 'muted' );
	}

	private static function table(): void {
		$get   = static fn( string $key ): string => isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore
		$view  = in_array( $get( 'view' ), array( 'changes', 'problems' ), true ) ? $get( 'view' ) : 'calls';
		$from  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'from' ) ) ? $get( 'from' ) : '';
		$to    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'to' ) ) ? $get( 'to' ) : '';
		$type  = isset( self::types()[ $get( 'type' ) ] ) ? $get( 'type' ) : '';
		$out   = isset( self::outcomes()[ $get( 'outcome' ) ] ) ? $get( 'outcome' ) : '';
		$user  = (int) $get( 'user' );
		$src   = in_array( $get( 'source' ), array( 'synenia', 'plugin', 'rest', 'mcp' ), true ) ? $get( 'source' ) : '';
		$mods  = self::module_options();
		$mod   = isset( $mods[ $get( 'module' ) ] ) ? $get( 'module' ) : '';
		$text  = $get( 's' );
		$paged = max( 1, (int) $get( 'paged' ) );
		$group = 'task' === $get( 'group' ) ? 'task' : 'time';
		// One block of the By task view, opened in the chronological one: its session and its times (UTC).
		$stamp = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';
		$sess  = preg_match( '/^[A-Za-z0-9._:-]{1,64}$/', $get( 'session' ) ) ? $get( 'session' ) : '';
		$t0    = '' !== $sess && preg_match( $stamp, $get( 't0' ) ) ? $get( 't0' ) : '';
		$t1    = '' !== $sess && preg_match( $stamp, $get( 't1' ) ) ? $get( 't1' ) : '';

		$filters = array(
			'view'    => $view,
			'since'   => $t0 ? $t0 : ( $from ? get_gmt_from_date( $from . ' 00:00:00' ) : '' ),
			'until'   => $t1 ? $t1 : ( $to ? get_gmt_from_date( $to . ' 23:59:59' ) : '' ),
			'session' => 'time' === $group ? $sess : '',
			'type'    => $type,
			'outcome' => $out,
			'user_id' => $user,
			'source'  => $src,
			'module'  => $mod,
			'hide_carried' => 'mcp' !== $src && 'mcp' !== $type,
			'search'  => $text,
		);

		echo Layout::filter_box( Layout::active_filters( array( $from, $to, $type, $out, $user, $src, $mod, $text ) ) ); // phpcs:ignore
		echo '<form method="get" class="synenia-card synenia-filters"><input type="hidden" name="page" value="synenia-journal"><input type="hidden" name="view" value="' . esc_attr( $view ) . '"><input type="hidden" name="group" value="' . esc_attr( $group ) . '">';
		echo '<fieldset><legend>' . esc_html__( 'Date', 'synenia' ) . '</legend><input type="date" name="from" value="' . esc_attr( $from ) . '"> – <input type="date" name="to" value="' . esc_attr( $to ) . '"></fieldset>';
		echo '<fieldset><legend>' . esc_html__( 'Type', 'synenia' ) . '</legend>' . self::select( 'type', array( '' => __( 'All types', 'synenia' ) ) + self::types(), $type ) . '</fieldset>'; // phpcs:ignore
		echo '<fieldset><legend>' . esc_html__( 'Outcome', 'synenia' ) . '</legend>' . self::select( 'outcome', array( '' => __( 'All outcomes', 'synenia' ) ) + self::outcomes(), $out ) . '</fieldset>'; // phpcs:ignore
		echo '<fieldset><legend>' . esc_html__( 'Pipeline', 'synenia' ) . '</legend>' . self::select( 'source', array( '' => __( 'All', 'synenia' ) ) + self::sources(), $src ) . '</fieldset>'; // phpcs:ignore
		echo '<fieldset><legend>' . esc_html__( 'Module', 'synenia' ) . '</legend>' . self::select( 'module', array( '' => __( 'All modules', 'synenia' ) ) + $mods, $mod ) . '</fieldset>'; // phpcs:ignore
		$users = array( '' => __( 'All users', 'synenia' ) );
		foreach ( Log_Query::user_ids() as $id ) {
			$users[ $id ] = self::user_name( $id );
		}
		echo '<fieldset><legend>' . esc_html__( 'User', 'synenia' ) . '</legend>' . self::select( 'user', $users, $user ? (string) $user : '' ) . '</fieldset>'; // phpcs:ignore
		echo '<fieldset class="is-grow"><legend>' . esc_html__( 'Search', 'synenia' ) . '</legend><input type="search" name="s" value="' . esc_attr( $text ) . '" placeholder="' . esc_attr__( 'Ability, path, option…', 'synenia' ) . '"></fieldset>';
		echo '<div class="synenia-filter-actions"><button class="button button-primary">' . esc_html__( 'Filter', 'synenia' ) . '</button> <a href="' . esc_url( Admin::page_url( array( 'view' => $view ), 'synenia-journal' ) ) . '">' . esc_html__( 'Reset', 'synenia' ) . '</a></div>';
		echo '</form></details>';

		// Two ways to read the same entries: one after the other, or gathered in blocks of work.
		$base = array_filter(
			array(
				'view'    => 'calls' === $view ? '' : $view,
				'from'    => $from,
				'to'      => $to,
				'type'    => $type,
				'outcome' => $out,
				'user'    => $user ? (string) $user : '',
				'source'  => $src,
				'module'  => $mod,
				's'       => $text,
			),
			static fn( $value ): bool => '' !== $value
		);
		echo '<div class="synenia-seg" role="tablist">';
		foreach ( array( 'time' => __( 'By time', 'synenia' ), 'task' => __( 'By task', 'synenia' ) ) as $key => $label ) {
			echo '<a role="tab" aria-selected="' . ( $group === $key ? 'true' : 'false' ) . '" class="' . ( $group === $key ? 'is-on' : '' ) . '" href="' . esc_url( Admin::page_url( $base + ( 'task' === $key ? array( 'group' => 'task' ) : array() ), 'synenia-journal' ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div>';
		if ( 'task' === $group ) {
			self::blocks( $filters, $paged );
			return;
		}
		if ( '' !== $sess ) {
			echo '<p class="synenia-block-note">' . esc_html__( 'Only the entries of one block of work.', 'synenia' ) . ' <a href="' . esc_url( Admin::page_url( $base + array( 'group' => 'task' ), 'synenia-journal' ) ) . '">' . esc_html__( 'Back to the blocks', 'synenia' ) . '</a> · <a href="' . esc_url( Admin::page_url( $base, 'synenia-journal' ) ) . '">' . esc_html__( 'Show everything', 'synenia' ) . '</a></p>';
		}
		$rows  = Log_Query::query( $filters, self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );
		$total = Log_Query::count( $filters );
		/* translators: %d: number of entries. */
		echo '<p class="synenia-muted synenia-count">' . esc_html( sprintf( _n( '%d entry', '%d entries', $total, 'synenia' ), $total ) ) . Layout::help( __( 'One row per call. The MCP requests that carried a call are hidden: only the ones refused before reaching an interface, and the ones on the MCP servers of other plugins, are listed. To see every MCP request choose MCP in the Pipeline filter.', 'synenia' ) ) . '</p>'; // phpcs:ignore

		echo '<div class="synenia-card synenia-flush"><table class="synenia-table synenia-log"><thead><tr>';
		foreach ( array( __( 'Date', 'synenia' ), __( 'Module', 'synenia' ), __( 'Type', 'synenia' ), __( 'Ability', 'synenia' ), __( 'Outcome', 'synenia' ), __( 'Access', 'synenia' ), __( 'Duration', 'synenia' ) ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="7" class="synenia-muted">' . esc_html__( 'Nothing here yet.', 'synenia' ) . '</td></tr>';
		}
		$targets = self::targets_for( $rows );
		$servers = self::servers_for( $rows );
		foreach ( $rows as $row ) {
			$time    = strtotime( $row['created'] . ' UTC' );
			$type_l  = self::type_label( self::shown_type( $row ) );
			$path    = Activity::path( $row );
			$carried = Activity::TRANSPORT === $path ? Activity::ability( $row ) : '';
			$code    = Activity::error_code( $row );
			if ( '' === $code && '' !== (string) ( $row['error'] ?? '' ) ) {
				$code = mb_substr( (string) $row['error'], 0, 60 );
			}
			$server  = '' !== (string) ( $row['server'] ?? '' ) ? (string) $row['server'] : (string) ( $servers[ (string) ( $row['request_id'] ?? '' ) ] ?? '' );
			$outc    = self::outcome_label( (string) $row['outcome'] );
			$u       = get_userdata( (int) $row['user_id'] );
			$link    = Admin::page_url( array( 'entry' => (int) $row['id'] ), 'synenia-journal' );
			echo '<tr>';
			$day     = wp_date( 'Y', $time ) === wp_date( 'Y' ) ? 'j M' : 'j M Y';
			$target  = (string) ( $targets[ (string) $row['call_id'] ] ?? '' );
			echo '<td class="synenia-cell-date" title="' . esc_attr( View::datetime( $time ) ) . '"><strong>' . esc_html( wp_date( $day, $time ) ) . '</strong> <span class="synenia-muted">' . esc_html( wp_date( 'H:i', $time ) ) . '</span></td>';
			if ( '' !== $carried ) {
				$target = __( 'MCP request: refused before the interface ran', 'synenia' );
			} elseif ( Activity::TRANSPORT === $path ) {
				$target = '';
			}
			echo '<td class="synenia-cell-module">' . self::module_cell( $row, $server ) . '</td>'; // phpcs:ignore
			echo '<td>' . Layout::badge( $type_l[0], $type_l[1] ) . '</td>'; // phpcs:ignore
			echo '<td><a class="synenia-ability" href="' . esc_url( $link ) . '">' . esc_html( '' !== $carried ? $carried : $row['ability'] ) . '</a>' . ( '' !== $target ? '<span class="synenia-via synenia-target" title="' . esc_attr( $target ) . '">' . esc_html( $target ) . '</span>' : '' ) . '</td>';
			echo '<td><span class="synenia-status synenia-status-' . esc_attr( $outc[1] ) . '">' . esc_html( ucfirst( $outc[0] ) ) . '</span>' . ( '' !== $code ? '<span class="synenia-via synenia-errcode" title="' . esc_attr( (string) $row['error'] ) . '">' . esc_html( $code ) . '</span>' : '' ) . '</td>';
			echo '<td class="synenia-cell-user">' . self::access_cell( $row ) . '</td>'; // phpcs:ignore
			echo '<td class="synenia-cell-date">' . esc_html( number_format_i18n( (int) $row['duration_ms'] / 1000, 2 ) . ' s' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		if ( $total > self::PER_PAGE ) {
			echo '<div class="synenia-pages">' . paginate_links( // phpcs:ignore
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $paged,
					'total'   => (int) ceil( $total / self::PER_PAGE ),
				)
			) . '</div>';
		}
		echo '</div>';
	}

	/** Rows read for the blocks: the newest ones, which a busy site fills in some weeks. */
	const BLOCK_ROWS = 4000;

	const BLOCKS_PER_PAGE = 20;

	/**
	 * By task: the same entries gathered in blocks of work (one MCP session, split at the long
	 * pauses), each with who did it, how long it took, what it changed and its calls.
	 */
	private static function blocks( array $filters, int $paged ): void {
		$rows   = Log_Query::light( $filters, self::BLOCK_ROWS );
		$blocks = Blocks::group( $rows );
		$total  = count( $blocks );
		$page   = array_slice( $blocks, ( $paged - 1 ) * self::BLOCKS_PER_PAGE, self::BLOCKS_PER_PAGE );

		$sessions = array_filter( $blocks, static fn( $block ): bool => ! $block['outside'] );
		$stated   = count( array_filter( $sessions, static fn( $block ): bool => '' !== $block['request'] ) );
		/* translators: %d: number of blocks. */
		$count = sprintf( _n( '%d block', '%d blocks', $total, 'synenia' ), $total );
		if ( $sessions ) {
			/* translators: 1: blocks with a stated request, 2: blocks of work in all. */
			$count .= ' · ' . sprintf( __( 'request stated by the AI in %1$d of %2$d', 'synenia' ), $stated, count( $sessions ) );
		}
		echo '<p class="synenia-muted synenia-count">' . esc_html( $count ) . Layout::help( __( 'A block is what one connection of an AI did without stopping for more than half an hour. Its title is made of facts: what it changed, or what it read. Synenia does not see what you ask the AI: when the AI says it (one sentence, asked for in Settings › MCP Activity), it is shown under the title as stated by the AI, and a new request in the same block opens a chapter. Attempts to connect and requests that did not go through the MCP server are gathered by day, apart.', 'synenia' ) ) . '</p>'; // phpcs:ignore
		if ( count( $rows ) >= self::BLOCK_ROWS ) {
			/* translators: %d: number of entries. */
			echo '<p class="synenia-block-note">' . esc_html( sprintf( __( 'Only the newest %d entries are gathered here: choose dates in the filters to see older ones.', 'synenia' ), self::BLOCK_ROWS ) ) . '</p>';
		}
		if ( ! $page ) {
			echo '<div class="synenia-card synenia-muted">' . esc_html__( 'Nothing here yet.', 'synenia' ) . '</div>';
			return;
		}
		echo '<div class="synenia-blocks">';
		foreach ( $page as $block ) {
			self::block( $block );
		}
		echo '</div>';
		if ( $total > self::BLOCKS_PER_PAGE ) {
			echo '<div class="synenia-pages">' . paginate_links( // phpcs:ignore
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $paged,
					'total'   => (int) ceil( $total / self::BLOCKS_PER_PAGE ),
				)
			) . '</div>';
		}
	}

	/**
	 * The title of a block, made of facts: what it changed, or what it read, or that nothing went
	 * through. What the AI said about it is shown under the title, never in its place.
	 */
	public static function block_title( array $block ): string {
		if ( 'attempts' === $block['kind'] ) {
			return __( 'Connection attempts', 'synenia' );
		}
		if ( 'direct' === $block['kind'] ) {
			return __( 'Direct access outside Synenia', 'synenia' );
		}
		if ( $block['outside'] ) {
			return __( 'Outside a connection', 'synenia' );
		}
		if ( $block['writes'] ) {
			/* translators: %s: names of tools, e.g. "update-plugin ×3, write-file". */
			return sprintf( __( 'Changed: %s', 'synenia' ), Blocks::names( $block['writes'] ) );
		}
		if ( $block['read'] ) {
			/* translators: %s: names of tools, e.g. "get-content ×4, read-debug-log". */
			return sprintf( __( 'Read: %s', 'synenia' ), Blocks::names( $block['read'] ) );
		}
		return __( 'Nothing done: only refused or failed calls', 'synenia' );
	}

	/** What the AI said about a block: the request it stated, else the reason of its first change. */
	public static function block_said( array $block ): array {
		if ( '' !== $block['request'] ) {
			return array( __( 'Stated by the AI', 'synenia' ), $block['request'] );
		}
		return '' !== $block['reason'] ? array( __( 'Reason given by the AI', 'synenia' ), $block['reason'] ) : array( '', '' );
	}

	/** What a block that is not a session is, in one line. */
	private static function outside_note( array $block ): string {
		if ( 'attempts' === $block['kind'] ) {
			return __( 'Requests to the MCP server refused before signing in: a program trying to connect, a wrong or revoked access, a visitor. Nothing was read or changed.', 'synenia' );
		}
		if ( 'direct' === $block['kind'] ) {
			return __( 'Requests on the REST API of WordPress with an application password, without the MCP server: the writing switch, the permissions and the journal of Synenia do not apply to them.', 'synenia' );
		}
		return __( 'Calls made without an MCP session, gathered by day.', 'synenia' );
	}

	private static function block( array $block ): void {
		$first = strtotime( $block['first'] . ' UTC' );
		$last  = strtotime( $block['last'] . ' UTC' );
		$day   = wp_date( 'Y', $first ) === wp_date( 'Y' ) ? 'j M' : 'j M Y';
		$when  = wp_date( 'H:i', $first ) . ( wp_date( 'H:i', $first ) !== wp_date( 'H:i', $last ) || $block['outside'] ? '–' . wp_date( 'H:i', $last ) : '' );
		// Attempts to connect are noise unless they are what you are looking for: grey, not red.
		$state = 'attempts' === $block['kind'] ? 'is-reading' : ( 'direct' === $block['kind'] ? 'has-direct' : ( $block['problems'] ? 'has-problems' : ( $block['changes'] ? 'has-changes' : 'is-reading' ) ) );
		$who   = implode( ' · ', array_filter( array( $block['user_id'] ? self::user_name( $block['user_id'] ) : '', $block['access'], $block['client'] ), static fn( $v ): bool => '' !== (string) $v ) );
		$all   = Admin::page_url(
			array(
				'session' => $block['outside'] ? '-' : $block['session'],
				't0'      => $block['first'],
				't1'      => $block['last'],
			),
			'synenia-journal'
		);
		list( $said_label, $said ) = self::block_said( $block );

		echo '<details class="synenia-card synenia-block ' . esc_attr( $state ) . '"><summary>';
		echo '<span class="synenia-block-when"><strong>' . esc_html( wp_date( $day, $first ) ) . '</strong> <span class="synenia-muted">' . esc_html( $when ) . '</span></span>';
		echo '<span class="synenia-block-main"><span class="synenia-block-title">' . esc_html( self::block_title( $block ) ) . '</span>';
		if ( '' !== $said ) {
			echo '<span class="synenia-block-said"><span class="synenia-muted">' . esc_html( $said_label ) . ':</span> «' . esc_html( $said ) . '»</span>';
		}
		echo '<span class="synenia-muted synenia-block-who">' . esc_html( '' !== $who ? $who : '–' ) . ( $block['seconds'] >= 60 && ! $block['outside'] ? ' · ' . esc_html( human_time_diff( 0, $block['seconds'] ) ) : '' ) . '</span></span>';
		echo '<span class="synenia-block-counts">';
		if ( $block['changes'] ) {
			/* translators: %d: number of changes. */
			echo Layout::badge( sprintf( _n( '%d change', '%d changes', $block['changes'], 'synenia' ), $block['changes'] ), 'write' ); // phpcs:ignore
		}
		$muted = 'attempts' === $block['kind'];
		if ( $block['refused'] ) {
			/* translators: %d: number of calls refused. */
			echo '<span title="' . esc_attr( $block['error'] ) . '">' . Layout::badge( sprintf( _n( '%d refused', '%d refused', $block['refused'], 'synenia' ), $block['refused'] ), $muted ? 'muted' : 'warn' ) . '</span>'; // phpcs:ignore
		}
		if ( $block['failed'] ) {
			/* translators: %d: number of tests or calls that failed. */
			echo '<span title="' . esc_attr( $block['error'] ) . '">' . Layout::badge( sprintf( _n( '%d failed', '%d failed', $block['failed'], 'synenia' ), $block['failed'] ), $muted ? 'muted' : 'danger' ) . '</span>'; // phpcs:ignore
		}
		if ( $block['put_back'] ) {
			/* translators: %d: number of changes undone because the site broke. */
			echo Layout::badge( sprintf( _n( '%d put back', '%d put back', $block['put_back'], 'synenia' ), $block['put_back'] ), 'danger' ); // phpcs:ignore
		}
		/* translators: %d: number of calls. */
		echo '<span class="synenia-muted">' . esc_html( sprintf( _n( '%d call', '%d calls', $block['calls'], 'synenia' ), $block['calls'] ) ) . '</span></span>';
		echo '<span class="dashicons dashicons-arrow-down-alt2 synenia-fold-arrow" aria-hidden="true"></span></summary>';

		if ( $block['outside'] ) {
			echo '<p class="synenia-block-note-in">' . esc_html( self::outside_note( $block ) ) . ( '' !== $block['error'] ? ' <span class="synenia-muted">' . esc_html__( 'First error:', 'synenia' ) . '</span> <code>' . esc_html( $block['error'] ) . '</code>' : '' ) . '</p>';
		}
		// A request stated after the first one opens a chapter: the calls under it belong to it.
		$chapters = array_column( $block['chapters'], 'text', 'id' );
		$shown    = 0;
		echo '<table class="synenia-table synenia-log synenia-block-rows"><tbody>';
		foreach ( $block['rows'] as $row ) {
			if ( isset( $chapters[ (int) $row['id'] ] ) && ( $shown++ > 0 || count( $chapters ) > 1 ) ) {
				echo '<tr class="synenia-block-chapter"><td colspan="4"><span class="synenia-muted">' . esc_html__( 'Stated by the AI', 'synenia' ) . ':</span> «' . esc_html( $chapters[ (int) $row['id'] ] ) . '»</td></tr>';
			}
			$time   = strtotime( $row['created'] . ' UTC' );
			$type_l = self::type_label( self::shown_type( $row ) );
			$name   = Activity::TRANSPORT === Activity::path( $row ) ? Activity::ability( $row ) : '';
			$outc   = self::outcome_label( (string) $row['outcome'] );
			$code   = Activity::error_code( $row );
			$note   = '' !== $code ? $code : ( in_array( (string) $row['type'], Blocks::WRITES, true ) ? (string) ( $row['reason'] ?? '' ) : '' );
			echo '<tr><td class="synenia-cell-date"><span class="synenia-muted">' . esc_html( wp_date( 'H:i:s', $time ) ) . '</span></td>';
			echo '<td>' . Layout::badge( $type_l[0], $type_l[1] ) . '</td>'; // phpcs:ignore
			echo '<td><a class="synenia-ability" href="' . esc_url( Admin::page_url( array( 'entry' => (int) $row['id'] ), 'synenia-journal' ) ) . '">' . esc_html( '' !== $name ? $name : $row['ability'] ) . '</a>' . ( '' !== $note ? '<span class="synenia-via" title="' . esc_attr( $note ) . '">' . esc_html( mb_substr( $note, 0, 120 ) ) . '</span>' : '' ) . '</td>';
			echo '<td><span class="synenia-status synenia-status-' . esc_attr( $outc[1] ) . '">' . esc_html( ucfirst( $outc[0] ) ) . '</span></td></tr>';
		}
		echo '</tbody></table><p class="synenia-block-foot">';
		if ( $block['more'] ) {
			/* translators: %d: number of calls not listed. */
			echo '<span class="synenia-muted">' . esc_html( sprintf( _n( '%d more call.', '%d more calls.', $block['more'], 'synenia' ), $block['more'] ) ) . '</span> ';
		}
		echo '<a href="' . esc_url( $all ) . '">' . esc_html__( 'Open in the list by time', 'synenia' ) . '</a></p></details>';
	}

	public static function types(): array {
		$list = array();
		foreach ( array( 'read', 'change', 'code', 'dry_run', 'undo', 'external', 'mcp' ) as $type ) {
			$list[ $type ] = self::type_label( $type )[0];
		}
		return $list;
	}

	public static function outcomes(): array {
		$list = array();
		foreach ( array( 'ok', 'blocked', 'error', 'restored' ) as $outcome ) {
			$list[ $outcome ] = ucfirst( self::outcome_label( $outcome )[0] );
		}
		return $list;
	}

	private static function select( string $name, array $options, string $current ): string {
		$html = '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			$html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $value, $current, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * What each call changed, from the change journal (one query for the whole page).
	 *
	 * @return array<string, string> call_id => "type: label, type: label (+n)".
	 */
	private static function targets_for( array $rows ): array {
		$ids = array_values( array_unique( array_filter( array_map( static fn( $r ) => (string) $r['call_id'], $rows ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$by_call = array();
		foreach ( Plugin::journal()->store()->query( array( 'call_ids' => $ids ), 500 ) as $change ) {
			if ( 'synenia/undo-change' === $change['ability'] && null !== $change['undo_of'] ) {
				continue;
			}
			$by_call[ $change['call_id'] ][ $change['target_type'] . ': ' . $change['label'] ] = true;
		}
		$out = array();
		foreach ( $by_call as $call => $labels ) {
			$labels       = array_keys( $labels );
			$out[ $call ] = implode( ', ', array_slice( $labels, 0, 2 ) ) . ( count( $labels ) > 2 ? ' (+' . ( count( $labels ) - 2 ) . ')' : '' );
		}
		return $out;
	}

	public static function sources(): array {
		return array(
			'synenia' => __( 'Through the pipeline', 'synenia' ),
			'plugin' => __( 'Outside the pipeline', 'synenia' ),
			'rest'   => __( 'WordPress REST, without MCP', 'synenia' ),
			'mcp'    => __( 'MCP requests (all)', 'synenia' ),
		);
	}

	/** Which way the activity took, with the meaning in the tooltip. */
	public static function path_text( string $path ): array {
		$texts = array(
			Activity::PIPELINE  => array( __( 'Pipeline', 'synenia' ), __( 'A Synenia interface: it went through the pipeline (policy, journal, health check, scrub, log).', 'synenia' ) ),
			Activity::OUTSIDE   => array( __( 'Outside', 'synenia' ), __( 'An ability of another plugin, run as it is: no Synenia pipeline, so no policy, no journal, no undo and no health check. Synenia only recorded it.', 'synenia' ) ),
			Activity::TRANSPORT => array( __( 'Request', 'synenia' ), __( 'The MCP request that carried a call. The call it carried has its own row.', 'synenia' ) ),
			Activity::DIRECT    => array( __( 'Direct', 'synenia' ), __( 'A request on the WordPress REST API signed in with an application password, without MCP: the writing switch, the maps and the change journal of Synenia do not apply, so it cannot be undone. Synenia only recorded it.', 'synenia' ) ),
			Activity::EVENT     => array( __( 'Event', 'synenia' ), __( 'A site event, not a call.', 'synenia' ) ),
		);
		return $texts[ $path ] ?? $texts[ Activity::EVENT ];
	}

	/** Module id => label, for the modules that appear in the log. */
	private static function module_options(): array {
		$list = array();
		foreach ( Log_Query::modules() as $id ) {
			$list[ $id ] = self::module_label( $id );
		}
		asort( $list );
		return $list;
	}

	private static function module_label( string $id ): string {
		foreach ( Plugin::registry()->all_modules() as $module ) {
			if ( $module->id() === $id ) {
				return $module->label();
			}
		}
		return $id;
	}

	/**
	 * Module with the dot that says which way the call took: green = a Synenia module, so through
	 * the pipeline; orange = another plugin, so outside it; empty = a request that ran nothing.
	 */
	public static function module_cell( array $row, string $server = '' ): string {
		$path  = Activity::path( $row );
		$id    = Activity::module( $row, Call_Log::module_lookup() );
		$title = self::path_text( $path )[1];
		$dot   = '<span class="synenia-step-dot"></span>';
		if ( Activity::OUTSIDE === $path ) {
			$plugin = self::plugin_of( $id );
			$note   = '' !== (string) ( $row['call_id'] ?? '' ) ? __( 'other plugin, changes kept in the journal', 'synenia' ) : __( 'other plugin, outside the pipeline', 'synenia' );
			if ( '' !== $server && ! in_array( $server, \Synenia\Connection\Adapter::own_servers(), true ) ) {
				/* translators: %s: MCP server id. */
				$note .= ' · ' . sprintf( __( 'server %s', 'synenia' ), $server );
			}
			return '<span class="synenia-path is-outside" title="' . esc_attr( $title ) . '">' . $dot . esc_html( $plugin ? $plugin['name'] : $id ) . '</span><span class="synenia-via">' . esc_html( $note ) . '</span>';
		}
		if ( Activity::DIRECT === $path ) {
			$plugin = 'wordpress' === $id ? array( 'name' => 'WordPress' ) : self::plugin_of( $id );
			return '<span class="synenia-path is-outside" title="' . esc_attr( $title ) . '">' . $dot . esc_html( $plugin ? $plugin['name'] : $id ) . '</span><span class="synenia-via">' . esc_html__( 'REST API, without MCP', 'synenia' ) . '</span>';
		}
		// A request on the MCP server of another plugin: nothing of Synenia applies to it.
		if ( Activity::TRANSPORT === $path && '' === $id && '' !== $server && ! in_array( $server, \Synenia\Connection\Adapter::own_servers(), true ) ) {
			$plugin = self::plugin_of( (string) strtok( $server, '/' ) );
			return '<span class="synenia-path is-outside" title="' . esc_attr__( 'A request on the MCP server of another plugin. The WordPress abilities it runs have their own rows, and the writing switch and the permissions of each person apply to them; what the plugin does in its own way is outside Synenia.', 'synenia' ) . '">' . $dot . esc_html( $plugin ? $plugin['name'] : $server ) . '</span><span class="synenia-via">' . esc_html__( 'other MCP server', 'synenia' ) . '</span>';
		}
		$label = '' === $id ? '–' : preg_replace( '/^Synenia\s*·\s*/u', '', self::module_label( $id ) );
		if ( '' !== $id && '' === Plugin::registry()->module_of( Activity::ability( $row ) ) ) {
			$plugin = self::plugin_of( $id );
			$label  = $plugin ? $plugin['name'] : $id;
		}
		return '<span class="synenia-path is-' . esc_attr( $path ) . '" title="' . esc_attr( $title ) . '">' . $dot . esc_html( $label ) . '</span>';
	}

	/**
	 * The plugin behind an ability namespace ("wp-mail-smtp/…"): its folder or its text domain.
	 *
	 * @return array{name: string, version: string}|null
	 */
	public static function plugin_of( string $namespace ): ?array {
		static $plugins = null;
		if ( '' === $namespace ) {
			return null;
		}
		if ( null === $plugins ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$plugins = get_plugins();
		}
		foreach ( $plugins as $file => $data ) {
			$folder = false !== strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
			if ( $folder === $namespace || ( $data['TextDomain'] ?? '' ) === $namespace ) {
				return array(
					'name'    => (string) $data['Name'],
					'version' => (string) $data['Version'],
				);
			}
		}
		return null;
	}

	/** Type to show: for a request that ran nothing, the type of the interface it asked for. */
	public static function shown_type( array $row ): string {
		$type = (string) $row['type'];
		if ( 'mcp' !== $type ) {
			return $type;
		}
		$name = Activity::ability( $row );
		if ( '' === $name ) {
			return $type;
		}
		$ability = Plugin::registry()->find( $name );
		if ( $ability ) {
			return \Synenia\Kernel\Risk::POWER === $ability->risk ? 'code' : ( \Synenia\Kernel\Risk::READ === $ability->risk ? 'read' : 'change' );
		}
		// A name from an old row may belong to a plugin gone since: wp_get_ability() would raise a notice.
		$other = function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ? wp_get_ability( $name ) : null;
		if ( $other instanceof \WP_Ability ) {
			return ! empty( $other->get_meta()['annotations']['readonly'] ) ? 'read' : 'change';
		}
		return $type;
	}

	/**
	 * Server of the calls written before it was stored on the row, from their request rows.
	 *
	 * @return array<string, string> Request id => server id.
	 */
	private static function servers_for( array $rows ): array {
		$ids = array();
		foreach ( $rows as $row ) {
			if ( Activity::OUTSIDE === Activity::path( $row ) && '' === (string) ( $row['server'] ?? '' ) ) {
				$ids[] = (string) ( $row['request_id'] ?? '' );
			}
		}
		return Log_Query::servers_for( $ids );
	}

	/** Who called: the user, with the access and the client program under it. */
	public static function access_cell( array $row ): string {
		$access = (string) ( $row['app_password'] ?? '' );
		$client = (string) ( $row['client'] ?? '' );
		$sub    = implode( ' · ', array_filter( array( $access, $client ), static fn( $v ): bool => '' !== (string) $v ) );
		$icon   = '' !== $access ? 'dashicons-superhero' : 'dashicons-admin-users';
		return '<span class="' . ( '' !== $access ? 'synenia-agent' : '' ) . '"><span class="dashicons ' . $icon . '"></span> ' . esc_html( self::user_name( (int) $row['user_id'] ) ) . '</span>' . ( '' !== $sub ? '<span class="synenia-via">' . esc_html( $sub ) . '</span>' : '' );
	}

	private static function user_name( int $id ): string {
		$u = get_userdata( $id );
		return $u ? (string) $u->user_login : ( $id ? '#' . $id : '–' );
	}

	/** Who allowed this write. */
	public static function grant_text( string $grant ): string {
		if ( 0 === strpos( $grant, 'conn:' ) ) {
			// Rows written before 0.20, when each access had its own level.
			/* translators: %s: id of the access. */
			return sprintf( __( 'Writing on, through a Pro access (#%s)', 'synenia' ), substr( $grant, 5, 8 ) );
		}
		if ( 0 === strpos( $grant, 'ai:' ) ) {
			$parts = explode( ':', $grant );
			$user  = get_userdata( (int) ( $parts[1] ?? 0 ) );
			/* translators: 1: user login, 2: date and time. */
			return sprintf( __( 'The AI of %1$s turned writing on, until %2$s', 'synenia' ), $user ? $user->user_login : '#' . (int) ( $parts[1] ?? 0 ), wp_date( get_option( 'date_format' ) . ' H:i', (int) ( $parts[2] ?? 0 ) ) );
		}
		$texts = array(
			'owner'    => __( 'An administrator, from the Synenia back end', 'synenia' ),
			'backend'  => __( 'An administrator, from the Synenia back end', 'synenia' ),
			'switch'   => __( 'The writing switch of the site', 'synenia' ),
			'constant' => __( 'SYNENIA_WRITE_MODE in wp-config.php', 'synenia' ),
		);
		if ( '' !== $grant && ! isset( $texts[ $grant ] ) ) {
			return __( 'A work session (before version 0.12)', 'synenia' );
		}
		return $texts[ $grant ] ?? __( 'Nobody: read mode', 'synenia' );
	}
}
