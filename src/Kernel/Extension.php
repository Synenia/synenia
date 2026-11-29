<?php
/**
 * The points where an add-on (Synenia Pro) hooks into Synenia: see the class.
 */

namespace Synenia\Kernel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The points where an add-on (Synenia Pro) hooks into Synenia. The names are fixed: the add-on and
 * the Base update on their own, so a name that changes breaks the sites that have the two plugins
 * at different versions.
 *
 * When they are read: every point is read lazily (when the level is asked, when a page is drawn,
 * when a form is posted, when agent-context runs), never while Synenia boots. Synenia boots when
 * its file is loaded, before plugins_loaded; the add-on registers its callbacks in its own boot
 * (plugins_loaded, priority 1), so they are in place before anything reads them.
 *
 * - SITE_LEVEL (filter, string): the level of the site. The Base starts from Levels::BASE; only
 *   Levels::PRO is accepted as the other answer. Levels::site() keeps the answer for the request:
 *   who changes what the filter says (a key saved or removed) calls Levels::reset().
 * - PROCEDURES (filter, array<string, array>): the library of the included procedures, name =>
 *   definition, from the procedures of the Base.
 * - PROCEDURE_STEPS (filter, array $steps, string $name, array $open): the steps of a procedure, from
 *   the steps of the modules; $open are the abilities open on the site. These two are fixed names
 *   the Base does not read yet: they arrive with the Pro procedures moving to the add-on.
 * - OWN_PROCEDURES (filter, array<string, array>): the procedures written for this site, name =>
 *   definition (title, when, steps), from an empty array. Writing, changing, importing and
 *   exporting them is a feature of Synenia Pro: the Base only lists what this filter gives (origin
 *   Procedures::SITE), after the included ones, and never takes a name of an included procedure.
 *   The add-on gives them only where it allows them (a Pro key).
 * - IMPORT_PROCEDURES (filter, mixed $result, array $procedures, string $from): the procedures part
 *   of a kit being imported, name => definition, and the site it comes from. From null, which means
 *   nobody takes them: the Base then leaves the part out. The add-on returns array( new, replaced,
 *   skipped ) of names, or an error code (string) that refuses the whole kit before any part of it
 *   is imported.
 * - CHECK_PAGES (filter, array $pages): the pages Site check reads besides the home page after the
 *   tools that always check the site, rows of array( path, text ), from an empty array. Choosing
 *   them is a feature of Synenia Pro. The Base cleans what it gets (Routines::clean_pages(): pages
 *   of this site, outside wp-admin, at most Routines::PAGES_CAP) before reading them.
 * Writing and running code (Synenia Pro): the Base runs and loads no code of its own; these points
 * let the add-on do it. Each one is read when it is needed, never while Synenia boots, except
 * LOAD_SNIPPETS.
 * - LOAD_SNIPPETS (action): fired once while Synenia boots, where it loaded the snippets before
 *   0.60 (when its file is included, before plugins_loaded). The add-on that loads them hooks it
 *   when its own file is included, and fires Safety\Snippets_Move::LOADED_BY_ADD_ON.
 * - SNIPPETS_CRASH (filter, ?array): the fatal error of the persistent code the add-on loads (safe
 *   mode: file, line, message), from null. Site check reads it before and after a change: a crash
 *   that starts with the change makes it put the change back, as a fatal error of the home does.
 * - SNIPPETS_UNDONE (action, array $crash): after Site check put back a change that made that
 *   code crash: the add-on leaves safe mode (the file is not switched off: the change is gone).
 * - CONFIRMATION (filter, array $rule, Call $call, string $case): the rule of Confirmation for one
 *   call, array( why, message, skip ). Read only for the calls that may run or write PHP (risk
 *   "power", or the case Routines\Confirmation::WHEN_WRITES_PHP): the risks that always ask cannot
 *   be turned off here. The add-on reads its options (ask_run_php, ask_write_php, protected by
 *   Policy\Settings::PROTECTED_ROUTINE_OPTIONS) and may say why a call does not ask ("skip").
 * - CONFIRMATION_OPTIONS (filter, array $options): options the add-on adds to the routine
 *   Confirmation, declared as the routines declare theirs; from an empty array.
 * - RENDER_PAGE_INPUT (filter, array $properties): more input of synenia/render-page, from an
 *   empty array (the add-on: snippets_test).
 * - RENDER_PAGE_REQUEST (filter, array|WP_Error $request, array $input): array( url, headers ) of
 *   the request render-page makes, before it is made; an error stops the call.
 * - RENDER_PAGE_RESULT (filter, array $data, array $input, array $response, Call $call): what
 *   render-page returns, after the request; the add-on adds its part and its warnings.
 * - KIT_SNIPPETS (filter, array $files): the snippets part of a kit being exported, rows of file,
 *   state, code; from an empty array (no add-on: no snippets in a kit).
 * - IMPORT_SNIPPETS (filter, mixed $result, array $files, string $from): the snippets part of a kit
 *   being imported, as it is in the file (not checked). From null (nobody takes it: the part is
 *   left out); the add-on returns array( added, skipped ).
 * - BEFORE_WRITE (filter, ?WP_Error $error, string $absolute, string $content): a file write
 *   about to happen (write-file, edit-file); an error stops it and nothing is written. The add-on
 *   checks the syntax of the PHP it lets the AI write.
 * - WRITE_RULE (filter, ?WP_Error $refusal, string $absolute, string $action): what write-file,
 *   edit-file and delete-file may touch ($action write, edit, delete, or header: a change to the
 *   header of the style.css of the child theme). The Base allows only the CSS files of the active
 *   child theme, without deleting its style.css or changing its header (Modules\Files\
 *   File_Writer::base_rule(), header_refusal()) and gives its refusal (code synenia_pro_feature);
 *   the add-on returns null to allow. Core files, PHP in uploads and the other checks of the Base
 *   stay whatever the answer.
 * - ALLOW_SCRIPTS (filter, mixed $allowed, string $found, array $input, string $source): what the
 *   AI writes holds a script (a script tag, an on… attribute, a javascript: address): a content, a
 *   draft, a template, a widget option ($source "synenia", $input with confirm) or the input of an
 *   ability of another plugin reached through execute-ability, such as the HTML widget of a builder
 *   ($source its name). From false: the Base refuses it. The add-on returns true to let it through,
 *   or a WP_Error (for example: confirm first).
 * - INSTRUCTIONS (filter, array<string, string> $rules): the rules the AI reads (Knowledge\
 *   Instructions), id => text; the add-on adds its own (code, snippets).
 * - ADMIN_PAGES (filter, array<string, array>): more pages of the Synenia menu, slug => array(
 *   title, callable ), shown before MCP Activity.
 * - ADMIN_HANDLERS (filter, class-string[]): the handlers of the back-end forms, from
 *   Admin\Actions::HANDLERS. Each one implements Admin\Handlers\Handler.
 * - ADMIN_PAGE_END (action, string $page): at the end of a Synenia page ("procedures", "access",
 *   "settings", "routine:<id>" at the end of the page of one routine). On Settings it fires twice when the tab chosen is not one of the Base:
 *   first with "settings:<tab id>" in the body of the page, where the add-on draws its tab (no card
 *   around it: the tab brings its own), then with "settings" at the end of the page.
 * - ADMIN_BAR (action, string $place): in the frame of every Synenia page. "bar" inside the brand
 *   bar, after the version (for a pill); "notices" under the bar, after the notices of the last
 *   form (for banners and warnings).
 * - SETTINGS_TABS (filter, array<string, string>): the tabs of Settings, id => title, from the tabs
 *   of the Base. The first one is the tab shown when none is asked for.
 * - CONTEXT (filter, array $synenia): the "synenia" block of synenia/agent-context for an
 *   administrator. The Base block has no "license".
 * - MODULES (action, Module_Registry): register more modules (it already existed before the add-on).
 * - ROUTINES (filter, Kernel\Routine[]): the routines added to the nodes of the pipeline, from the
 *   routines of the Base. Read once, at first use (the first ability call, or a page of Synenia),
 *   after init, never while Synenia boots: add the filter by plugins_loaded. What the routines say
 *   of themselves (info(), points(), options(), actions(), state()) may be translated: it is asked
 *   after init. One that is not a Routine, repeats an id, throws while describing itself or has a
 *   point on a node that is not one of Kernel\Nodes is dropped; one whose feature() the site does
 *   not allow does not run. An added routine is never critical: what its critical() says is
 *   ignored, so one that throws is "failed" and the call goes on (to stop a call it returns a
 *   Result from before()). Extend Kernel\Base_Routine rather than implementing Kernel\Routine: new
 *   methods of the interface get their default there. The callback of this filter must not call
 *   Routines::of(), Routines::runs_for() or Plugin::routines(): the registry is being built while it
 *   runs (ask them later, in before() or after(), or when a page is drawn). An ability with
 *   $external true gets no Copy (Kernel\Routines\Copy::runs_for() is '') even when it declares
 *   targets: what it changes is outside the site.
 *
 * Base API the add-on may use. Besides these points the add-on calls the public members below;
 * they are frozen like the names above. Renaming or removing one, or changing what it takes or
 * gives, needs first a Pro release that no longer uses it with SYNENIA_PRO_REQUIRES_BASE raised to
 * the Base that changes it. tests/unit/ProContractTest checks that every one the add-on names
 * exists here; tools/release.sh check runs the suite of the last published Pro against this Base.
 * The list is what pro/src names today (the extractor of tests/unit/ProContractTest prints it).
 * - Synenia\Plugin (the class, to know the Base is loaded) and the constant SYNENIA_VERSION.
 * - Kernel\Levels: BASE, PRO, TABLE, LIMITS, allows(), of(), reset(); Levels::site().
 * - Kernel\Host: normalize(), matches().
 * - Admin\Admin::page_url(); Admin\Layout: form_open(), help(), badge(), button_form();
 *   Admin\View: muted(), notice(); View::datetime(); Admin\Handlers\Handler (the interface the
 *   forms implement).
 * - Admin\Pages\Access_Page: card_head(), areas_of(), role_reaches(), area_writes(), level_labels().
 * - Admin\Pages\Procedures_Page::grid() (the cards of a set of procedures, with their switch).
 * - Knowledge\Procedures: OPTION, PACK, PACK_OPTION, SITE, clean(), slug(), exists(), all(),
 *   reserved_names(), Procedures::state();
 *   Knowledge\Procedure_Library::BUILT_IN; Knowledge\Site_Rules::sanitize().
 * - Policy\Map: FULL, READ, OFF, of(), save(); Policy\Mode::set_writing(); Policy\Access::can_manage().
 * - Policy\Settings::get() and update() (the Pro saves "check_pages" with them);
 *   Kernel\Routines::clean_pages() and PAGES_CAP; Kernel\Routines::SITE_CHECK (the id of Site
 *   check, the page the add-on draws its card on).
 * - Storage\Call_Log::record_event(), id_for_call() (the second as a callable, the row of a call).
 * - Kernel\Base_Routine (the class the added routines extend, with the defaults of feature(),
 *   critical(), options(), actions(), state(), runs_for(), not_needed(), before() and after()) and
 *   through it Kernel\Routine (id(), info() with label, icon, what and limit, points(), feature(),
 *   critical(), options(), actions(), state(), runs_for(), not_needed( Call ),
 *   before( Call, string $node ), after( Call, Result, string $node )); the catalog of the routines (Routines::catalog())
 *   reads when, configurable and nodes from points() and options(), not from info();
 *   the names of the nodes in points() (Kernel\Nodes: the Pro hooks to 'cache' and 'scrub');
 *   Kernel\Call (its routine() method records the outcome), Kernel\Result (is_error()),
 *   Kernel\Ability (what a routine receives);
 *   Kernel\Routines::runs_for() and Routines::CACHE (where the Cache routine runs, asked of the
 *   routine itself); Kernel\Risk::writes(); Kernel\Routines\Copy::targets(); Journal\Target.
 * - Instance state the routines read, frozen like the methods (name and meaning):
 *   Call::$id, $user_id, $ability (full name), $definition (the Ability), $ran, $trace (each step's
 *   routines[id]['status']), $step_routines (the outcomes of the step running now, by routine id),
 *   $context['change_id'] (first journal row of the call); Target::$type and $id (for post_meta the
 *   id is "post id|meta key"); Ability::$risk; Result::$warnings and $error. Frozen too for the
 *   routines an add-on adds, though the Pro of today does not read them: $context['log_id'] (the row
 *   of the call in MCP Activity), Ability::$health and $frontend.
 * A new use from the add-on joins this list (the contract test names the classes, methods and
 * constants when they are missing here, and checks the properties above).
 */
final class Extension {

	const SITE_LEVEL      = 'synenia_site_level';
	const PROCEDURES      = 'synenia_procedure_library';
	const PROCEDURE_STEPS = 'synenia_procedure_steps';
	const OWN_PROCEDURES  = 'synenia_own_procedures';
	const IMPORT_PROCEDURES = 'synenia_import_procedures';
	const CHECK_PAGES     = 'synenia_check_pages';
	const LOAD_SNIPPETS   = 'synenia_load_snippets';
	const SNIPPETS_CRASH  = 'synenia_snippets_crash';
	const SNIPPETS_UNDONE = 'synenia_snippets_undone';
	const CONFIRMATION    = 'synenia_confirmation';
	const CONFIRMATION_OPTIONS = 'synenia_confirmation_options';
	const RENDER_PAGE_INPUT    = 'synenia_render_page_input';
	const RENDER_PAGE_REQUEST  = 'synenia_render_page_request';
	const RENDER_PAGE_RESULT   = 'synenia_render_page_result';
	const KIT_SNIPPETS    = 'synenia_kit_snippets';
	const IMPORT_SNIPPETS = 'synenia_import_snippets';
	const ADMIN_PAGES     = 'synenia_admin_pages';
	const BEFORE_WRITE    = 'synenia_before_write';
	const WRITE_RULE      = 'synenia_write_rule';
	const ALLOW_SCRIPTS   = 'synenia_allow_scripts';
	const INSTRUCTIONS    = 'synenia_instructions';
	const ADMIN_HANDLERS  = 'synenia_admin_handlers';
	const ADMIN_PAGE_END  = 'synenia_admin_page_end';
	const ADMIN_BAR       = 'synenia_admin_bar';
	const SETTINGS_TABS   = 'synenia_settings_tabs';
	const CONTEXT         = 'synenia_agent_context';
	const MODULES         = 'synenia_register_modules';
	const ROUTINES        = 'synenia_routines';
}
