<?php

namespace Synenia\Modules\Core\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Levels;
use Synenia\Kernel\Risk;
use Synenia\Kernel\Schema;
use Synenia\Knowledge\Procedures;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Get_Procedure extends Ability {

	public $name        = 'get-procedure';
	public $label       = 'Get procedure';
	public $description = 'Returns the steps to follow for a common job on this site, built for its plugins: which tools to call, in which order, what to look at, how to report. Call it before starting the job. Procedures that come with Synenia: health-check (is the site ok, general check or audit), broken-site (white page, critical error, slow site); with Synenia Pro also safe-updates (update plugins, themes, WordPress), security-report, speed-up (a slow site, a better Lighthouse score), landing-page (with Elementor), build-page (a Gutenberg page checked on computer, tablet and phone), delivery-report (what was done, for the client), tracking-gtm (tracking with Google Tag Manager), tracking-pixelyoursite (pixels sent by PixelYourSite), e-commerce (a full check of a WooCommerce shop), cleanup (plugins, database, media and revisions that are no longer used), migration (a move to another server or a change of domain), seo-audit (how the site stands with search engines, with or without a SEO plugin). agent-context lists the ones of this site in synenia.procedures.';
	public $category    = 'core';
	public $risk        = Risk::READ;
	public $capability  = 'read';

	public function schema(): array {
		return Schema::object(
			array(
				'name' => array(
					'type'        => 'string',
					'description' => 'Name of the procedure, as agent-context lists it in synenia.procedures.',
				),
			),
			array( 'name' )
		);
	}

	public function run( Call $call ) {
		$name = (string) $call->input['name'];
		// An included procedure the level keeps (a Pro one, one of the pack) is Pro, not missing.
		$feature = Procedures::refused_by( $name );
		if ( null !== $feature ) {
			return Levels::refusal( $feature );
		}
		$names = Procedures::names();
		if ( ! isset( $names[ $name ] ) ) {
			$missing = Procedures::exists( $name ) ? Procedures::missing_here( $name ) : array();
			$why     = ! Procedures::exists( $name ) ? 'No procedure "' . $name . '".' : ( $missing ? 'The procedure "' . $name . '" needs ' . implode( ', ', $missing ) . ', which this site does not have.' : 'The procedure "' . $name . '" is switched off on this site.' );
			return new \WP_Error( 'synenia_no_procedure', $why . ' Available: ' . implode( ', ', array_keys( $names ) ) . '.' );
		}
		$text = (string) Procedures::text( $name );
		return array(
			'name'      => $name,
			'procedure' => $text,
		);
	}
}
