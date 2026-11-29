<?php
/**
 * A routine: what Synenia does by itself around a tool, hooked to one or more nodes of the
 * pipeline (Kernel\Nodes). A node does no work of its own: it calls the routines hooked to it, in
 * the order they were registered (the Base first, then the add-ons through Extension::ROUTINES).
 * A routine records its outcome with Call::routine(); one that records nothing shows as "ran". An
 * add-on extends Base_Routine, which gives the defaults: a method added here later gets its default
 * there.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Routine {

	/** Id, unique among the routines (built-in ones included): 'error-log'. */
	public function id(): string;

	/** Feature of Levels it needs, '' for the Base. */
	public function feature(): string;

	/**
	 * Whether the call cannot go on without it: one that breaks closes the call (before the tool the
	 * tool does not run, after it the call ends in an error), and what it does is the status of the
	 * step. One that is not critical and breaks is "failed", and the call goes on.
	 */
	public function critical(): bool;

	/** What the pages show: label, icon, what (one sentence), limit (what it does not do). */
	public function info(): array;

	/**
	 * Where it hooks in: one point per node and phase it works in. A point on a node that is not
	 * one of Nodes drops the routine. A before phase on a node that runs only after the tool runs
	 * right before the tool.
	 *
	 * @return array<int, array{node: string, phase: string, does: string[], effect: string, options: array}>
	 *         phase 'before' or 'after'; does: what it does there, in order; effect 'observes',
	 *         'can-stop' or 'can-undo'; options: the options of that point.
	 */
	public function points(): array;

	/** The options of the whole routine. */
	public function options(): array;

	/**
	 * What a person can run from the page of the routine, by key: label and run (a callable that
	 * takes nothing and gives back what it found, kept for the page). None by default.
	 *
	 * @return array<string, array{label: string, run: callable}>
	 */
	public function actions(): array;

	/**
	 * How the routine stands on this site, for the head of its page: chip (a few words), tone ('ok',
	 * 'muted', 'warn' or 'error') and text (one sentence); null when it has nothing to say. Asked
	 * when the page is drawn, never during a call.
	 *
	 * @return array{chip: string, tone: string, text: string}|null
	 */
	public function state(): ?array;

	/** For which tool it runs: 'always', a case in words, or '' (it does not run, it is not needed). */
	public function runs_for( Ability $ability ): string;

	/**
	 * Why it is not needed for this call, when runs_for() is '' for its tool: a critical routine is in
	 * the step all the same, skipped, with this as its summary and the note of the step. '' says
	 * nothing of its own ("not needed for this tool").
	 */
	public function not_needed( Call $call ): string;

	/** Before the tool, in $node: a Result stops the call. Records its outcome with $call->routine(). */
	public function before( Call $call, string $node ): ?Result;

	/**
	 * After the tool, in $node: gives back the Result with notes or warnings added. One that is not
	 * critical must not turn a success into an error: the status of the step is not its own.
	 */
	public function after( Call $call, Result $result, string $node ): Result;
}
