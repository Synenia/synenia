<?php
/**
 * The page of one routine, drawn from what it declares (Kernel\Routine): the same template for
 * every routine. The head (icon, name, Base or Pro, what it does, its points), the strip of the
 * pipeline with its points numbered, the options of the whole routine, one part per point (what it
 * does there, its effect, its options), Save and its actions; on the right the last calls where it
 * worked, the tools that run it and what it does not do (schema C of the admin pages).
 *
 * Pure: every part returns HTML already escaped. What the page needs from the site (the tools, the
 * last rows of MCP Activity, the try of an action) is passed in by Pages\Routines_Page.
 */

namespace Synenia\Admin;

use Synenia\Kernel\Nodes;
use Synenia\Kernel\Routine;
use Synenia\Kernel\Routine_Options;
use Synenia\Kernel\Routine_Registry;
use Synenia\Kernel\Routines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Routine_View {

	/** The id of the form of the options: Save posts it from outside it, next to the actions. */
	const FORM = 'synenia-routine-form';

	/** Tools shown in a group of "Tools that run it" before "+N". */
	const CHIPS = 8;

	/** Calls in "Last results". */
	const LAST = 5;

	/** Characters of the summary of a call that stopped or failed. */
	const SUMMARY = 60;

	/**
	 * The places of the strip, left to right: the nodes before the tool, then the before points of
	 * this routine on a node that runs only after the tool (they run right before it), the tool,
	 * the nodes after it. Pure.
	 *
	 * @param array[] $points Points of the routine (node, phase).
	 * @return array<int, array{node: string, phase: string, early?: bool}> node 'run' is the tool.
	 */
	private static function slots( array $points ): array {
		$slots = array();
		foreach ( Nodes::BEFORE as $node ) {
			$slots[] = array( 'node' => $node, 'phase' => 'before' );
		}
		foreach ( Nodes::AFTER as $node ) {
			if ( ! in_array( $node, Nodes::BEFORE, true ) && self::has( $points, $node, 'before' ) ) {
				$slots[] = array( 'node' => $node, 'phase' => 'before', 'early' => true );
			}
		}
		$slots[] = array( 'node' => 'run', 'phase' => 'run' );
		foreach ( Nodes::AFTER as $node ) {
			$slots[] = array( 'node' => $node, 'phase' => 'after' );
		}
		return $slots;
	}

	private static function has( array $points, string $node, string $phase ): bool {
		foreach ( $points as $point ) {
			if ( $node === ( $point['node'] ?? '' ) && $phase === ( $point['phase'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Index of a point among the slots, -1 when the pipeline never runs it (an after point on a node that runs only before). */
	private static function slot_of( array $slots, array $point ): int {
		foreach ( $slots as $i => $slot ) {
			if ( $slot['node'] === ( $point['node'] ?? '' ) && $slot['phase'] === ( $point['phase'] ?? '' ) ) {
				return $i;
			}
		}
		return -1;
	}

	/**
	 * The points of a routine in the order a call meets them, numbered from 1. Pure.
	 *
	 * @param array[] $points Points as the registry keeps them.
	 * @return array<int, array> Number => point.
	 */
	public static function numbered( array $points ): array {
		$slots = self::slots( $points );
		$order = array();
		foreach ( array_values( $points ) as $i => $point ) {
			$at      = self::slot_of( $slots, $point );
			$order[] = array( $at < 0 ? PHP_INT_MAX : $at, $i, $point );
		}
		usort( $order, static fn( array $a, array $b ): int => array( $a[0], $a[1] ) <=> array( $b[0], $b[1] ) );
		$out = array();
		foreach ( $order as $n => $item ) {
			$out[ $n + 1 ] = $item[2];
		}
		return $out;
	}

	/** The points of a routine as its registry read them (clean), or as it declares them. */
	private static function points_of( Routine $routine, ?Routine_Registry $registry = null ): array {
		$entry = $registry ? $registry->entry( $routine ) : null;
		return null !== $entry ? (array) $entry['points'] : (array) $routine->points();
	}

	/** The label of a routine for people. */
	private static function label_of( Routine $routine, Routine_Registry $registry ): string {
		$id = $registry->id_of( $routine );
		return (string) ( Routines::catalog( $registry )[ $id ]['label'] ?? $id );
	}

	private static function icon( string $dashicon ): string {
		return '<span class="dashicons dashicons-' . esc_attr( $dashicon ) . '" aria-hidden="true"></span>';
	}

	/** The icon tile next to the title of a part: indigo for the main parts, light for the others, small in the right column. */
	private static function tile( string $dashicon, string $kind = '' ): string {
		return '<span class="synenia-acc-tile synenia-routine-tile' . ( '' !== $kind ? ' is-' . esc_attr( $kind ) : '' ) . '">' . self::icon( $dashicon ) . '</span>';
	}

	/** The head of a part of the left column: tile and title. */
	private static function section_head( string $dashicon, string $title, string $kind = '' ): string {
		return '<div class="synenia-routine-section-head">' . self::tile( $dashicon, $kind ) . '<h2>' . esc_html( $title ) . '</h2></div>';
	}

	/** The head of a panel of the right column. */
	private static function panel_head( string $dashicon, string $title ): string {
		return '<div class="synenia-acc-panel-head">' . self::tile( $dashicon, 'small' ) . '<h2>' . esc_html( $title ) . '</h2></div>';
	}

	/**
	 * "Where it works in the pipeline": every node with its name, the points of the routine numbered
	 * (each a link to its part), and the other routines that work at the same points.
	 */
	public static function strip( Routine $routine, Routine_Registry $registry ): string {
		$points   = self::points_of( $routine, $registry );
		$numbered = self::numbered( $points );
		$slots    = self::slots( $points );
		$label    = self::label_of( $routine, $registry );
		$number   = array();
		foreach ( $numbered as $n => $point ) {
			$number[ self::slot_of( $slots, $point ) ] = $n;
		}

		$phases = array_values( array_unique( array_column( $points, 'phase' ) ) );
		$count  = count( $numbered );
		if ( array( 'before' ) === $phases ) {
			$where = 1 === $count ? __( 'before the tool', 'synenia' ) : __( 'all before the tool', 'synenia' );
		} elseif ( array( 'after' ) === $phases ) {
			$where = 1 === $count ? __( 'after the tool', 'synenia' ) : __( 'all after the tool', 'synenia' );
		} else {
			$where = __( 'before and after the tool', 'synenia' );
		}
		/* translators: 1: name of the routine, 2: number of points, 3: where they are, e.g. "all before the tool". */
		$lead = sprintf( _n( 'Every call goes through these steps, left to right. %1$s works at the %2$d numbered point, %3$s.', 'Every call goes through these steps, left to right. %1$s works at the %2$d numbered points, %3$s.', $count, 'synenia' ), $label, $count, $where );

		$html  = '<section class="synenia-card synenia-routine-section synenia-routine-pipeline">' . self::section_head( 'networking', __( 'Where it works in the pipeline', 'synenia' ), 'main' );
		$html .= '<p class="synenia-muted synenia-routine-lead">' . esc_html( $lead ) . '</p>';
		$html .= '<div class="synenia-routine-strip-wrap" role="region" tabindex="0" aria-label="' . esc_attr__( 'The steps of a call', 'synenia' ) . '"><ol class="synenia-routine-strip">';
		foreach ( $slots as $i => $slot ) {
			if ( 'run' === $slot['node'] ) {
				$html .= '<li class="synenia-routine-node is-tool"><span class="synenia-routine-node-label">' . esc_html__( 'The tool', 'synenia' ) . '</span></li>';
				continue;
			}
			$name = Nodes::label( $slot['node'] );
			if ( ! isset( $number[ $i ] ) ) {
				// A node that runs only after the tool has a place before it only for this routine.
				if ( empty( $slot['early'] ) ) {
					$html .= '<li class="synenia-routine-node"><span class="synenia-routine-dot"></span><span class="synenia-routine-node-label">' . esc_html( $name ) . '</span></li>';
				}
				continue;
			}
			$n     = $number[ $i ];
			$phase = 'before' === $slot['phase'] ? __( 'before', 'synenia' ) : __( 'after', 'synenia' );
			/* translators: 1: number of the point, 2: "before" or "after". */
			$sr    = sprintf( __( 'Point %1$d, %2$s the tool', 'synenia' ), $n, $phase );
			$html .= '<li class="synenia-routine-node is-on"><a class="synenia-routine-dot is-on" href="#synenia-point-' . (int) $n . '"><span class="synenia-routine-num" aria-hidden="true">' . (int) $n . '</span><span class="screen-reader-text">' . esc_html( $sr ) . '</span></a>';
			$html .= '<span class="synenia-routine-node-label">' . esc_html( $name ) . '<br><span class="synenia-muted">' . esc_html( $phase ) . '</span></span></li>';
		}
		$html .= '</ol></div>';

		// The points that share the same routines are said once: "Also at points 1 and 2: …".
		$groups = array();
		foreach ( $numbered as $n => $point ) {
			$here = self::at( $point, $registry );
			if ( count( $here ) < 2 ) {
				continue;
			}
			$key                       = implode( "\n", $here );
			$groups[ $key ]['here']    = $here;
			$groups[ $key ]['points'][] = (int) $n;
		}
		$also = array();
		foreach ( $groups as $group ) {
			$others = implode( ', ', array_values( array_diff( $group['here'], array( $label ) ) ) );
			$points = $group['points'];
			if ( 1 === count( $points ) ) {
				/* translators: 1: number of the point, 2: names of the other routines. */
				$line = sprintf( __( 'Also at point %1$d: %2$s.', 'synenia' ), $points[0], $others );
			} else {
				$last = array_pop( $points );
				/* translators: 1: numbers of the points but the last, e.g. "1, 2", 2: number of the last point, 3: names of the other routines. */
				$line = sprintf( __( 'Also at points %1$s and %2$d: %3$s.', 'synenia' ), implode( ', ', $points ), $last, $others );
			}
			// The order once when every group has the same; else after each group.
			if ( count( $groups ) > 1 ) {
				/* translators: %s: names of the routines, in the order they run. */
				$line .= ' ' . sprintf( __( 'They run in this order: %s.', 'synenia' ), implode( ', ', $group['here'] ) );
			}
			$also[] = $line;
		}
		if ( 1 === count( $groups ) ) {
			/* translators: %s: names of the routines, in the order they run. */
			$also[] = sprintf( __( 'They run in this order: %s.', 'synenia' ), implode( ', ', reset( $groups )['here'] ) );
		}
		$html .= '<p class="synenia-muted synenia-routine-also">' . ( $also ? implode( ' ', array_map( 'esc_html', $also ) ) : esc_html__( 'No other routine at these points for now.', 'synenia' ) ) . '</p>';
		return $html . '</section>';
	}

	/**
	 * Why a call stopped or failed for a routine, in a few words: the error code of the step where it
	 * did (as words), else what the routine said there; '' when there is no clear reason. Pure.
	 *
	 * @param array[] $trace Steps of the trace.
	 */
	public static function reason( array $trace, string $id ): string {
		$words = array(
			'synenia_read_mode'        => __( 'writing off', 'synenia' ),
			'synenia_pro_feature'      => __( 'part of Synenia Pro', 'synenia' ),
			'synenia_role'             => __( 'the role does not allow it', 'synenia' ),
			'synenia_area_off'         => __( 'area switched off for this person', 'synenia' ),
			'synenia_area_read_only'   => __( 'area read only for this person', 'synenia' ),
			'synenia_mcp_only'         => __( 'only through MCP', 'synenia' ),
			'synenia_confirm_required' => __( 'waiting for the approval', 'synenia' ),
			'synenia_person_required'  => __( 'waiting for the person to approve', 'synenia' ),
			'synenia_confirm_expired'  => __( 'the approval expired', 'synenia' ),
			'synenia_cannot_ask'       => __( 'the person could not be asked', 'synenia' ),
			'synenia_site_broken'      => __( 'site broken: the copy was put back', 'synenia' ),
			'synenia_journal_failed'   => __( 'the copy could not be made', 'synenia' ),
			'synenia_stage_error'      => __( 'the routine broke', 'synenia' ),
			'synenia_bad_input'        => __( 'wrong input', 'synenia' ),
		);
		foreach ( $trace as $step ) {
			$outcome = is_array( $step ) && isset( $step['routines'][ $id ] ) && is_array( $step['routines'][ $id ] ) ? $step['routines'][ $id ] : null;
			if ( null === $outcome || ! in_array( $outcome['status'] ?? '', array( 'stopped', 'failed' ), true ) ) {
				continue;
			}
			$code = is_string( $step['code'] ?? null ) ? $step['code'] : '';
			if ( isset( $words[ $code ] ) ) {
				return $words[ $code ];
			}
			$said = trim( (string) preg_replace( '/^applied:\s*/', '', is_scalar( $outcome['summary'] ?? null ) ? (string) $outcome['summary'] : '' ) );
			if ( '' !== $said ) {
				return self::cut( $said );
			}
			return '' !== $code ? str_replace( '_', ' ', (string) preg_replace( '/^synenia_/', '', $code ) ) : '';
		}
		return '';
	}

	/**
	 * The names of the routines this site runs at a point, in the order they run (the order they
	 * were registered, the built-in ones first).
	 *
	 * @return string[]
	 */
	private static function at( array $point, Routine_Registry $registry ): array {
		$names = array();
		foreach ( $registry->all() as $one ) {
			$entry = $registry->entry( $one );
			if ( null === $entry || '' === $entry['id'] || ! Routine_Registry::allowed( (string) $entry['feature'] ) ) {
				continue;
			}
			if ( self::has( $entry['points'], (string) $point['node'], (string) $point['phase'] ) ) {
				$names[] = self::label_of( $one, $registry );
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Where a point is in the pipeline, in words: "right after Approval, before Copy". Pure.
	 */
	public static function position( array $point ): string {
		$node  = (string) ( $point['node'] ?? '' );
		$phase = (string) ( $point['phase'] ?? '' );
		if ( 'before' === $phase && ! in_array( $node, Nodes::BEFORE, true ) ) {
			return __( 'right before the tool', 'synenia' );
		}
		$row = array_merge( Nodes::BEFORE, array( 'run' ), Nodes::AFTER );
		$at  = 'before' === $phase ? array_search( $node, Nodes::BEFORE, true ) : array_search( $node, Nodes::AFTER, true );
		if ( false === $at ) {
			return '';
		}
		$i    = 'before' === $phase ? (int) $at : count( Nodes::BEFORE ) + 1 + (int) $at;
		$name = static fn( string $one ): string => 'run' === $one ? __( 'the tool', 'synenia' ) : Nodes::label( $one );
		$prev = $row[ $i - 1 ] ?? null;
		$next = $row[ $i + 1 ] ?? null;
		if ( null === $prev ) {
			/* translators: %s: name of the next step. */
			return sprintf( __( 'the first step, before %s', 'synenia' ), $name( (string) $next ) );
		}
		if ( null === $next ) {
			/* translators: %s: name of the step before. */
			return sprintf( __( 'right after %s, the last step', 'synenia' ), $name( $prev ) );
		}
		/* translators: 1: name of the step before, 2: name of the next step. */
		return sprintf( __( 'right after %1$s, before %2$s', 'synenia' ), $name( $prev ), $name( (string) $next ) );
	}

	/** The label of the effect of a point and its colour. */
	private static function effect( string $effect ): string {
		$effects = array(
			'observes' => array( __( 'Observes', 'synenia' ), 'soft' ),
			'can-stop' => array( __( 'Can stop the call', 'synenia' ), 'red' ),
			'can-undo' => array( __( 'Can undo the change', 'synenia' ), 'red' ),
		);
		$one = $effects[ $effect ] ?? $effects['observes'];
		return '<span class="synenia-routine-pill is-' . $one[1] . '">' . esc_html( $one[0] ) . '</span>';
	}

	/**
	 * The part of one point: before or after the tool, the node and where it is, its effect, what
	 * the routine does there and the options of that point.
	 *
	 * @param array $point  node, phase, does, effect, options.
	 * @param int   $n      Its number in the strip.
	 * @param bool  $locked Shown read only (a routine this site cannot run).
	 */
	public static function point( Routine $routine, array $point, int $n, bool $locked = false ): string {
		$title = 'before' === ( $point['phase'] ?? '' ) ? __( 'Before the tool', 'synenia' ) : __( 'After the tool', 'synenia' );
		$where = self::position( $point );
		$html  = '<section id="synenia-point-' . (int) $n . '" class="synenia-card synenia-routine-section synenia-routine-point">';
		$html .= '<div class="synenia-routine-point-head"><span class="synenia-routine-dot is-on is-flat" aria-hidden="true">' . (int) $n . '</span>';
		$html .= '<div class="synenia-routine-point-title"><h2>' . esc_html( $title ) . '</h2><p class="synenia-muted">' . esc_html__( 'Step', 'synenia' ) . ' <strong>' . esc_html( Nodes::label( (string) ( $point['node'] ?? '' ) ) ) . '</strong>' . ( '' !== $where ? ' · ' . esc_html( $where ) : '' ) . '</p></div>';
		$html .= self::effect( (string) ( $point['effect'] ?? '' ) ) . '</div>';
		$html .= '<div class="synenia-routine-point-body"><div><h3 class="synenia-routine-cap">' . esc_html__( 'What it does here', 'synenia' ) . '</h3>';
		$does  = array_values( array_filter( array_map( 'strval', (array) ( $point['does'] ?? array() ) ), static fn( string $line ): bool => '' !== trim( $line ) ) );
		if ( $does ) {
			$html .= '<ol class="synenia-routine-does">';
			foreach ( $does as $line ) {
				$html .= '<li>' . esc_html( $line ) . '</li>';
			}
			$html .= '</ol>';
		} else {
			$html .= '<p class="synenia-muted">' . esc_html__( 'It does not describe what it does here.', 'synenia' ) . '</p>';
		}
		$html .= '</div><div><h3 class="synenia-routine-cap">' . esc_html__( 'Options at this point', 'synenia' ) . '</h3>';
		$html .= self::fields( $routine, (array) ( $point['options'] ?? array() ), __( 'No options at this point.', 'synenia' ), $locked );
		return $html . '</div></div></section>';
	}

	/** The fields of a list of options, or the sentence for none. */
	private static function fields( Routine $routine, array $options, string $none, bool $locked ): string {
		$html = '';
		foreach ( $options as $option ) {
			if ( is_array( $option ) && isset( $option['key'] ) && is_string( $option['key'] ) && '' !== $option['key'] ) {
				$html .= self::field( $routine, $option, $locked );
			}
		}
		return '' !== $html ? '<div class="synenia-routine-opts">' . $html . '</div>' : '<p class="synenia-muted synenia-routine-none">' . esc_html( $none ) . '</p>';
	}

	/** The id of the field of an option. */
	private static function field_id( Routine $routine, string $key ): string {
		return 'synenia-opt-' . preg_replace( '/[^a-z0-9_-]/', '-', strtolower( $routine->id() . '-' . $key ) );
	}

	/** The help under a field, with its id for aria-describedby. */
	private static function help( string $id, array $option ): string {
		$help = trim( (string) ( $option['help'] ?? '' ) );
		$html = '' !== $help ? '<p class="synenia-routine-help" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</p>' : '';
		// An option that holds a setting that opens access (Policy\Settings::PROTECTED) says so, and where else it is.
		if ( in_array( Routine_Options::bound( $option ), \Synenia\Policy\Settings::PROTECTED, true ) ) {
			$html .= '<p class="synenia-routine-help synenia-routine-access"><span class="dashicons dashicons-lock" aria-hidden="true"></span>'
				// One span for the sentence: the line is a flex row, and a loose "." would be an item of its own, after a gap.
				. '<span>' . esc_html__( 'Opens access. Also in', 'synenia' ) . ' <a href="' . esc_url( Admin::page_url( array( 'tab' => 'ai' ), 'synenia-settings' ) ) . '">' . esc_html__( 'Settings › Sign-in & writing', 'synenia' ) . '</a>.</span></p>';
		}
		return $html;
	}

	private static function described( string $id, array $option ): string {
		return '' !== trim( (string) ( $option['help'] ?? '' ) ) ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';
	}

	/**
	 * The field of one option, by its type: a checkbox (with a hidden 0, so that an unchecked box
	 * is sent), a number with its unit, radios (up to four choices) or a list, a text, the list of
	 * pages to read, or a link to where it is set. Every field has its label and its help.
	 *
	 * @param array $option The schema of the option (Routine_Options).
	 * @param bool  $locked Shown read only.
	 */
	public static function field( Routine $routine, array $option, bool $locked = false ): string {
		$key      = (string) ( $option['key'] ?? '' );
		$type     = (string) ( $option['type'] ?? '' );
		$id       = self::field_id( $routine, $key );
		$name     = 'options[' . $key . ']';
		$label    = (string) ( $option['label'] ?? $key );
		$off      = $locked ? ' disabled' : '';
		$value    = 'link' === $type ? null : Routine_Options::get( $routine, $key );
		$label_el = '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';

		switch ( $type ) {
			case 'bool':
				return '<div class="synenia-routine-opt is-bool"><input type="hidden" name="' . esc_attr( $name ) . '" value="0"' . $off . '>'
					. '<input type="checkbox" id="' . esc_attr( $id ) . '"' . self::described( $id, $option ) . ' name="' . esc_attr( $name ) . '" value="1"' . ( $value ? ' checked' : '' ) . $off . '>'
					. '<div class="synenia-routine-opt-text">' . $label_el . self::help( $id, $option ) . '</div></div>';

			case 'int':
				$limits = ( isset( $option['min'] ) ? ' min="' . (int) $option['min'] . '"' : '' ) . ( isset( $option['max'] ) ? ' max="' . (int) $option['max'] . '"' : '' );
				$unit   = trim( (string) ( $option['unit'] ?? '' ) );
				return '<div class="synenia-routine-opt is-int"><div class="synenia-routine-opt-text">' . $label_el
					. '<div class="synenia-routine-opt-input"><input type="number" id="' . esc_attr( $id ) . '" class="small-text"' . self::described( $id, $option ) . ' name="' . esc_attr( $name ) . '" value="' . esc_attr( null === $value || '' === $value ? '' : (string) (int) $value ) . '"' . $limits . $off . '>'
					. ( '' !== $unit ? '<span class="synenia-muted">' . esc_html( $unit ) . '</span>' : '' ) . '</div>' . self::help( $id, $option ) . '</div></div>';

			case 'choice':
				$choices = isset( $option['choices'] ) && is_array( $option['choices'] ) ? $option['choices'] : array();
				if ( count( $choices ) <= 4 ) {
					$html = '<fieldset class="synenia-routine-opt is-choice"' . self::described( $id, $option ) . '><legend>' . esc_html( $label ) . '</legend><div class="synenia-routine-opt-text">';
					foreach ( $choices as $choice => $text ) {
						$one   = $id . '-' . preg_replace( '/[^a-z0-9_-]/', '-', strtolower( (string) $choice ) );
						$html .= '<span class="synenia-routine-radio"><input type="radio" id="' . esc_attr( $one ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $choice ) . '"' . ( (string) $choice === (string) $value ? ' checked' : '' ) . $off . '><label for="' . esc_attr( $one ) . '">' . esc_html( (string) $text ) . '</label></span>';
					}
					return $html . self::help( $id, $option ) . '</div></fieldset>';
				}
				$html = '<div class="synenia-routine-opt is-select"><div class="synenia-routine-opt-text">' . $label_el . '<div class="synenia-routine-opt-input"><select id="' . esc_attr( $id ) . '"' . self::described( $id, $option ) . ' name="' . esc_attr( $name ) . '"' . $off . '>';
				foreach ( $choices as $choice => $text ) {
					$html .= '<option value="' . esc_attr( (string) $choice ) . '"' . ( (string) $choice === (string) $value ? ' selected' : '' ) . '>' . esc_html( (string) $text ) . '</option>';
				}
				return $html . '</select></div>' . self::help( $id, $option ) . '</div></div>';

			case 'text':
				return '<div class="synenia-routine-opt is-text"><div class="synenia-routine-opt-text">' . $label_el
					. '<div class="synenia-routine-opt-input"><input type="text" id="' . esc_attr( $id ) . '" class="regular-text"' . self::described( $id, $option ) . ' name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . $off . '></div>'
					. self::help( $id, $option ) . '</div></div>';

			case 'link':
				$url = (string) ( $option['url'] ?? '' );
				$url = preg_match( '#^https?://#i', $url ) ? $url : admin_url( ltrim( $url, '/' ) );
				/* translators: %s: label of the option, e.g. "Areas and people". */
				$open = sprintf( __( 'Open %s', 'synenia' ), $label );
				return '<div class="synenia-routine-opt is-link"><div class="synenia-routine-opt-text"><span class="synenia-routine-opt-label" id="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</span>' . self::help( $id, $option ) . '</div>'
					. '<a class="synenia-routine-opt-link" href="' . esc_url( $url ) . '">' . esc_html( $open ) . ' &rarr;</a></div>';
		}
		return '';
	}

	/**
	 * The calls of MCP Activity where a routine worked: the latest ones (ran, stopped or failed; not
	 * skipped nor not reached), how many ran and how many stopped the call or failed, out of the
	 * rows given. A row whose trace cannot be read is left out. Pure but for the registry.
	 *
	 * @param array[] $rows Rows of the log, newest first: id, created (UTC), ability, trace (JSON).
	 * @return array{last: array<int, array{id: int, created: string, ability: string, state: string, summary: string}>, worked: int, stopped: int}
	 */
	public static function results( string $id, array $rows, Routine_Registry $registry ): array {
		$out = array(
			'last'    => array(),
			'worked'  => 0,
			'stopped' => 0,
		);
		foreach ( $rows as $row ) {
			$trace = json_decode( (string) ( $row['trace'] ?? '' ), true );
			if ( ! is_array( $trace ) || ! $trace ) {
				continue;
			}
			$mine  = Routines::from_trace( $trace, $registry )[ $id ] ?? null;
			$state = (string) ( $mine['state'] ?? '' );
			if ( ! in_array( $state, array( 'ran', 'stopped', 'failed' ), true ) ) {
				continue;
			}
			if ( 'ran' === $state ) {
				++$out['worked'];
			} else {
				++$out['stopped'];
			}
			if ( count( $out['last'] ) < self::LAST ) {
				$out['last'][] = array(
					'id'      => (int) ( $row['id'] ?? 0 ),
					'created' => (string) ( $row['created'] ?? '' ),
					'ability' => (string) ( $row['ability'] ?? '' ),
					'state'   => $state,
					'summary' => 'ran' === $state ? '' : self::reason( $trace, $id ),
				);
			}
		}
		return $out;
	}

	/** A summary cut to about SUMMARY characters, at a word. Pure. */
	private static function cut( string $text ): string {
		$text = trim( $text );
		if ( mb_strlen( $text ) <= self::SUMMARY ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, self::SUMMARY );
		$space = mb_strrpos( $cut, ' ' );
		return rtrim( false !== $space && $space > 20 ? mb_substr( $cut, 0, $space ) : $cut, ' ,;:.' ) . '…';
	}

	/** When a call was made: the time today, "yesterday", the day before. Pure. */
	public static function when( int $at, int $now, \DateTimeZone $zone ): string {
		$then  = ( new \DateTimeImmutable( '@' . $at ) )->setTimezone( $zone );
		$today = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $zone );
		if ( $then->format( 'Y-m-d' ) === $today->format( 'Y-m-d' ) ) {
			return $then->format( 'H:i' );
		}
		if ( $then->format( 'Y-m-d' ) === $today->modify( '-1 day' )->format( 'Y-m-d' ) ) {
			return __( 'yesterday', 'synenia' );
		}
		return $then->format( $then->format( 'Y' ) === $today->format( 'Y' ) ? 'j M' : 'j M Y' );
	}

	/**
	 * The actions a routine declares (Routine::actions()), the ones with something to run; none when
	 * it breaks.
	 *
	 * @return array<string, array{label: string, run: callable}>
	 */
	private static function actions( Routine $routine ): array {
		try {
			$actions = (array) $routine->actions();
		} catch ( \Throwable $e ) {
			return array();
		}
		return array_filter( $actions, static fn( $action ): bool => is_array( $action ) && is_callable( $action['run'] ?? null ) );
	}

	/** Whether a routine has an option that holds a value (a link holds none): it needs Save. */
	private static function saves( Routine $routine, Routine_Registry $registry ): bool {
		return Routine_Options::holds_values( Routine_Options::schema( $routine, $registry ) );
	}

	/**
	 * The whole page of a routine.
	 *
	 * @param array $data What the page shows from the site:
	 *                    tools   array<string, string> full name of a tool that runs it => 'always' or the case;
	 *                    rows    array[] latest rows of MCP Activity, newest first (id, created, ability, trace);
	 *                    now     int, zone \DateTimeZone: for the times of the last results;
	 *                    everywhere bool, whether every tool runs it, always (Routines::everywhere());
	 *                    allowed bool, whether this site runs it (default: its feature);
	 *                    state   array{chip: string, tone: string, text: string}|null, how it stands
	 *                            here (Routine::state());
	 *                    try     array|null, what its action "try" found last (time, ok, reason, rows).
	 */
	public static function page( Routine $routine, Routine_Registry $registry, array $data ): string {
		$entry   = $registry->entry( $routine );
		$id      = $registry->id_of( $routine );
		$info    = Routines::catalog( $registry )[ $id ] ?? array();
		$feature = (string) ( $entry['feature'] ?? $routine->feature() );
		$allowed = (bool) ( $data['allowed'] ?? Routine_Registry::allowed( $feature ) );
		$locked  = ! $allowed;
		$points  = self::numbered( self::points_of( $routine, $registry ) );
		$rows    = isset( $data['rows'] ) && is_array( $data['rows'] ) ? $data['rows'] : array();
		$found   = self::results( $id, $rows, $registry );

		$html = '<div class="synenia-routine-view">';
		$html .= '<p class="synenia-routine-back"><a href="' . esc_url( Admin::page_url( array(), 'synenia-routines' ) ) . '">&larr; ' . esc_html__( 'All routines', 'synenia' ) . '</a></p>';
		if ( $locked ) {
			$html .= View::notice( __( 'This routine is part of Synenia Pro: it runs on this site with an active license. Until then its page is read only.', 'synenia' ), 'warn' );
		}
		$html .= self::head( $info, '' === $feature, count( $points ), $found, count( $rows ), isset( $data['state'] ) && is_array( $data['state'] ) ? $data['state'] : null );
		$html .= '<div class="synenia-routine-cols"><div class="synenia-routine-main">';
		$html .= self::strip( $routine, $registry );
		$html .= '<form method="post" id="' . self::FORM . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'synenia', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="synenia"><input type="hidden" name="synenia_action" value="routine_save"><input type="hidden" name="routine" value="' . esc_attr( $id ) . '">';
		$html .= '<section class="synenia-card synenia-routine-section">' . self::section_head( 'admin-settings', __( 'For the whole routine', 'synenia' ), 'soft' );
		$html .= self::fields( $routine, (array) ( $entry['options'] ?? $routine->options() ), __( 'No options for the whole routine.', 'synenia' ), $locked ) . '</section>';
		foreach ( $points as $n => $point ) {
			$html .= self::point( $routine, $point, $n, $locked );
		}
		$html .= '</form>';

		$buttons = '';
		if ( ! $locked && self::saves( $routine, $registry ) ) {
			$buttons .= '<button type="submit" form="' . self::FORM . '" class="button button-primary">' . esc_html__( 'Save', 'synenia' ) . '</button>';
		}
		if ( ! $locked ) {
			foreach ( self::actions( $routine ) as $key => $action ) {
				$buttons .= Layout::button_form(
					'routine_try',
					(string) ( $action['label'] ?? $key ),
					'button',
					array(
						'routine' => $id,
						'run'     => (string) $key,
					)
				);
			}
		}
		if ( '' !== $buttons ) {
			$html .= '<div class="synenia-routine-actions">' . $buttons . '</div>';
		}
		if ( isset( $data['try'] ) && is_array( $data['try'] ) ) {
			$html .= self::tried( $data['try'] );
		}
		$html .= '</div><aside class="synenia-routine-aside" aria-label="' . esc_attr__( 'On this site', 'synenia' ) . '">';
		$html .= self::last( $found, (int) ( $data['now'] ?? time() ), isset( $data['zone'] ) && $data['zone'] instanceof \DateTimeZone ? $data['zone'] : new \DateTimeZone( 'UTC' ) );
		$html .= self::tools( ! empty( $data['everywhere'] ), isset( $data['tools'] ) && is_array( $data['tools'] ) ? $data['tools'] : array() );
		if ( '' !== (string) ( $info['limit'] ?? '' ) ) {
			$html .= '<section class="synenia-acc-panel">' . self::panel_head( 'info-outline', __( 'What it does not do', 'synenia' ) ) . '<p class="synenia-muted synenia-routine-limit">' . esc_html( (string) $info['limit'] ) . '</p></section>';
		}
		return $html . '</aside></div></div>';
	}

	/** The head: icon, name, Base or Pro, how it stands here, what it does, its numbers. */
	private static function head( array $info, bool $base, int $points, array $found, int $scanned, ?array $state ): string {
		$html  = '<section class="synenia-card synenia-routine-head">' . '<span class="synenia-acc-tile synenia-routine-tile is-main is-big">' . self::icon( (string) ( $info['icon'] ?? 'admin-generic' ) ) . '</span>';
		$html .= '<div class="synenia-routine-head-text"><div class="synenia-routine-head-title"><h2>' . esc_html( (string) ( $info['label'] ?? '' ) ) . '</h2>';
		$html .= '<span class="synenia-routine-pill is-soft">' . esc_html( $base ? __( 'Base', 'synenia' ) : __( 'Pro', 'synenia' ) ) . '</span>';
		if ( $state && '' !== (string) ( $state['chip'] ?? '' ) ) {
			$tone  = (string) ( $state['tone'] ?? '' );
			$html .= Layout::badge( (string) $state['chip'], in_array( $tone, array( 'ok', 'muted', 'warn', 'error' ), true ) ? $tone : 'muted' );
		}
		$html .= '</div><p class="synenia-muted synenia-routine-what">' . esc_html( (string) ( $info['what'] ?? '' ) ) . '</p>';
		if ( $state && '' !== (string) ( $state['text'] ?? '' ) ) {
			$html .= '<p class="synenia-routine-state">' . esc_html( (string) $state['text'] ) . '</p>';
		}
		$html .= '</div><div class="synenia-routine-stats">';
		$html .= '<div><strong>' . (int) $points . '</strong><span>' . esc_html( _n( 'point of the pipeline', 'points of the pipeline', $points, 'synenia' ) ) . '</span></div>';
		if ( $scanned > 0 ) {
			/* translators: %d: number of calls read. */
			$html .= '<div><strong>' . (int) $found['worked'] . '</strong><span>' . esc_html( sprintf( _n( 'worked in the last %d call', 'worked in the last %d calls', $scanned, 'synenia' ), $scanned ) ) . '</span></div>';
			$html .= '<div><strong class="' . ( $found['stopped'] > 0 ? 'synenia-routine-ko' : '' ) . '">' . (int) $found['stopped'] . '</strong><span>' . esc_html__( 'stopped the call or failed', 'synenia' ) . '</span></div>';
		}
		return $html . '</div></section>';
	}

	/** "Last results": the latest calls where it worked, each a link to its detail. */
	private static function last( array $found, int $now, \DateTimeZone $zone ): string {
		$html = '<section class="synenia-acc-panel">' . self::panel_head( 'backup', __( 'Last results', 'synenia' ) );
		if ( ! $found['last'] ) {
			$html .= '<p class="synenia-muted synenia-routine-panel-text">' . esc_html__( 'No calls yet.', 'synenia' ) . '</p>';
		} else {
			$html .= '<ul class="synenia-routine-results">';
			foreach ( $found['last'] as $one ) {
				$ok     = 'ran' === $one['state'];
				$time   = strtotime( $one['created'] . ' UTC' );
				$said   = $ok ? __( 'passed', 'synenia' ) : ( 'stopped' === $one['state'] ? __( 'stopped the call', 'synenia' ) : __( 'error', 'synenia' ) );
				$html  .= '<li class="' . ( $ok ? 'is-ok' : 'is-ko' ) . '"><a href="' . esc_url( Admin::page_url( array( 'entry' => (int) $one['id'] ), 'synenia-journal' ) ) . '">'
					. '<span class="synenia-routine-mark" aria-hidden="true">' . ( $ok ? '&#10003;' : '&#10007;' ) . '</span><span class="screen-reader-text">' . esc_html( $said ) . ': </span>'
					. '<span class="synenia-routine-result-text"><code>' . esc_html( $one['ability'] ) . '</code>' . ( ! $ok && '' !== $one['summary'] ? ' · ' . esc_html( $one['summary'] ) : '' ) . '</span></a>'
					. '<span class="synenia-muted synenia-routine-result-time">' . esc_html( false === $time ? '' : self::when( $time, $now, $zone ) ) . '</span></li>';
			}
			$html .= '</ul>';
		}
		return $html . '<p class="synenia-routine-panel-foot"><a href="' . esc_url( Admin::page_url( array(), 'synenia-journal' ) ) . '">' . esc_html__( 'Open in MCP Activity', 'synenia' ) . ' &rarr;</a></p></section>';
	}

	/** "Tools that run it", grouped by the case in which they run it; for a routine every tool runs, said once. */
	private static function tools( bool $everywhere, array $tools ): string {
		$html = '<section class="synenia-acc-panel">' . self::panel_head( 'admin-tools', __( 'Tools that run it', 'synenia' ) ) . '<div class="synenia-routine-panel-text">';
		if ( $everywhere ) {
			return $html . '<p><strong>' . esc_html__( 'Always', 'synenia' ) . '</strong> <span class="synenia-muted">' . esc_html__( '(every tool, the ones that only read too)', 'synenia' ) . '</span></p></div></section>';
		}
		if ( ! $tools ) {
			return $html . '<p class="synenia-muted">' . esc_html__( 'No tool on this site runs it.', 'synenia' ) . '</p></div></section>';
		}
		$groups = array();
		foreach ( $tools as $name => $case ) {
			$groups[ (string) $case ][] = (string) $name;
		}
		if ( isset( $groups['always'] ) ) {
			$groups = array( 'always' => $groups['always'] ) + $groups;
		}
		foreach ( $groups as $case => $names ) {
			$html .= '<div class="synenia-routine-group"><p><strong>' . esc_html( 'always' === $case ? __( 'Always', 'synenia' ) : ucfirst( $case ) ) . '</strong> <span class="synenia-muted">· ' . count( $names ) . '</span></p><div class="synenia-routine-chips">';
			foreach ( array_slice( $names, 0, self::CHIPS ) as $name ) {
				$html .= self::chip( $name );
			}
			if ( count( $names ) > self::CHIPS ) {
				$html .= '<details class="synenia-routine-more"><summary class="synenia-routine-chip">+' . ( count( $names ) - self::CHIPS ) . '</summary><div class="synenia-routine-chips">';
				foreach ( array_slice( $names, self::CHIPS ) as $name ) {
					$html .= self::chip( $name );
				}
				$html .= '</div></details>';
			}
			$html .= '</div></div>';
		}
		return $html . '</div></section>';
	}

	/** A tool as a chip: its name without the namespace of Synenia, the full name in the title. */
	private static function chip( string $name ): string {
		$short = 0 === strpos( $name, 'synenia/' ) ? substr( $name, 8 ) : $name;
		return '<span class="synenia-routine-chip" title="' . esc_attr( $name ) . '">' . esc_html( $short ) . '</span>';
	}

	/** What the action "try" found last: one row per request, with its result and time. */
	private static function tried( array $try ): string {
		$labels = array(
			'ok'          => array( __( 'ok', 'synenia' ), 'ok' ),
			'broken'      => array( __( 'not right', 'synenia' ), 'error' ),
			'not_checked' => array( __( 'not read', 'synenia' ), 'muted' ),
		);
		$html   = '<section class="synenia-card synenia-routine-section synenia-routine-tried">' . self::section_head( 'controls-play', __( 'Last try', 'synenia' ), 'soft' );
		$html  .= View::table_open( array( __( 'What', 'synenia' ), __( 'Address', 'synenia' ), __( 'Result', 'synenia' ), __( 'Time', 'synenia' ) ) );
		foreach ( (array) ( $try['rows'] ?? array() ) as $row ) {
			$row    = (array) $row;
			$label  = $labels[ (string) ( $row['result'] ?? '' ) ] ?? $labels['not_checked'];
			$html  .= '<tr><td>' . esc_html( (string) ( $row['what'] ?? '' ) ) . '</td><td><code>' . esc_html( (string) ( $row['where'] ?? '' ) ) . '</code></td><td><span class="synenia-status synenia-status-' . esc_attr( $label[1] ) . '">' . esc_html( ucfirst( $label[0] ) ) . '</span> <span class="synenia-muted">' . esc_html( (string) ( $row['why'] ?? '' ) ) . '</span></td>';
			$html  .= '<td class="synenia-cell-date">' . ( null === ( $row['ms'] ?? null ) ? '' : esc_html( number_format_i18n( (int) $row['ms'] ) . ' ms' ) ) . '</td></tr>';
		}
		$html .= View::table_close();
		if ( ! empty( $try['time'] ) ) {
			/* translators: %s: date and time. */
			$html .= '<p class="synenia-muted synenia-routine-tried-at">' . esc_html( sprintf( __( 'Tried on %s.', 'synenia' ), View::datetime( (int) $try['time'] ) ) ) . '</p>';
		}
		return $html . '</section>';
	}
}
