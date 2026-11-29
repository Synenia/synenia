<?php
/**
 * The procedures that come with Synenia. A procedure is text: when to use it, the abilities it
 * needs, its steps, what to keep in mind and how to report. A step is a string, or
 * array( ability, text, text when the ability is not open on this site ). These two are the
 * procedures of the Base; the add-on Synenia Pro brings the others and the "full" part of
 * health-check through Extension::PROCEDURES (see Procedures::library()).
 */

namespace Synenia\Knowledge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Procedure_Library {

	const BUILT_IN = array(
		'health-check'    => array(
			'title'  => 'Site health check',
			'when'   => 'Is the site ok: a quick check of its core (updates, PHP errors, scheduled events, email, caches, home page).',
			'needs'  => array(),
			'steps'  => array(
				array(
					'synenia/health-summary',
					'Call synenia/health-summary (the tool synenia-health-summary): updates, PHP errors, scheduled events, emails, caches and the writing switch in one call. Read its "attention" list first.',
					'These tools are not open on this site, so updates, PHP errors, scheduled events and emails cannot be read: call synenia/agent-context for what is known and say in the report what could not be checked.',
				),
				'Call synenia/render-page with url "/": the home page must answer 200, with a title and no PHP error in sight.',
				array(
					'synenia/list-updates',
					'Where the summary shows pending updates, call synenia/list-updates for the details. Report them; do not update anything during a health check.',
					'',
				),
			),
			'notes'  => array(),
			'report' => 'Report in the chat: one line per area (updates, errors, scheduled events, email, caches, home page) with ok, attention or problem, then what you could not check. Give the age of every result that is not from now. Change nothing during a health check: propose the fixes and wait.',
		),
		'broken-site'     => array(
			'title'  => 'Site broken or slow',
			'when'   => 'A white page, a critical error, a page that does not load, a site suddenly slow: find the cause before touching anything.',
			'needs'  => array(),
			'steps'  => array(
				'Ask the user what they see, on which address, and since when. Then call synenia/render-page on that address: status, redirects, time, and whether an error is in sight.',
				array(
					'synenia/read-debug-log',
					'Call synenia/read-debug-log: the last fatal error names the file, and the file names the plugin or the theme. If logging is false no error is being recorded: say so, and ask before turning the debug log on.',
					'These tools are not open on this site, so the error log cannot be read from here. Ask the user for the error shown in the email WordPress sends to the administrator, or for the log of the hosting.',
				),
				'Call synenia/list-changes: what an AI changed shortly before the problem began is the first suspect. Propose to undo it with synenia/undo-change.',
				array(
					'synenia/list-plugins',
					'Call synenia/list-plugins and synenia/list-updates: a plugin or theme updated or activated just before the problem is the second suspect.',
					'',
				),
				'Name the cause you found and what supports it. If nothing supports one, say that you do not know yet and what you would look at next.',
				'Propose one change, the smallest that removes the cause (undo a change, deactivate one plugin, put back one file), and wait for the ok. After it, call synenia/render-page again on the same address.',
			),
			'notes'  => array(
				'Do not deactivate plugins one by one to see what happens on a live site, and do not change several things at once: you would not know which one helped.',
				'A slow site is rarely one thing: read the time of synenia/render-page on three pages, then caches (synenia/agent-context) and scheduled events overdue (synenia/health-summary) before blaming a plugin.',
				'This procedure is for a site that broke or slowed down suddenly. A site that is slow in general, or a better score in Lighthouse or PageSpeed, is the procedure speed-up: several changes in a row, each one checked (it is part of Synenia Pro).',
				'If the back end does not load either, the user can turn a plugin off by renaming its folder from the hosting: say it when nothing else is reachable.',
			),
			'report' => 'Report: what was wrong and since when; the cause, with the line of the log or the change that shows it; what you did and the result of the check afterwards; what is left to do and what to watch in the next days.',
		),
	);
}
