<?php

namespace Synenia\Modules\Security_Ninja\Abilities;

use Synenia\Kernel\Ability;
use Synenia\Kernel\Call;
use Synenia\Kernel\Schema;
use Synenia\Modules\Security_Ninja\Ninja;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class List_Tests extends Ability {

	public $name        = 'security-ninja-list-tests';
	public $label       = 'Security Ninja: list tests';
	public $description = 'The Security Ninja security tests (id, title, weight) with the result of the last scan made in Security Ninja, if any.';
	public $category    = 'security-ninja';

	public function schema(): array {
		return Schema::object( array() );
	}

	public function run( Call $call ) {
		$tests = Ninja::tests();
		if ( is_wp_error( $tests ) ) {
			return $tests;
		}
		$last = Ninja::last_results();
		$list = array();
		foreach ( $tests as $id => $test ) {
			$list[] = array(
				'id'          => $id,
				'title'       => wp_strip_all_tags( (string) ( $test['title'] ?? $id ) ),
				'score'       => (int) ( $test['score'] ?? 0 ),
				'last_result' => isset( $last[ $id ] ) ? Ninja::result_of( $last[ $id ] ) : null,
				'last_run'    => $last[ $id ]['timestamp'] ?? null,
				'skipped'     => isset( Ninja::SKIPPED[ $id ] ),
			);
		}
		return array(
			'version' => Ninja::version(),
			'total'   => count( $list ),
			'tests'   => $list,
		);
	}
}
