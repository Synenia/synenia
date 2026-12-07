<?php

namespace Synenia\Modules\Diagnostics;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'diagnostics';
	protected $label       = 'Synenia · Diagnostics';
	protected $description = 'Debug log, Site Health, the functions hooked to an action or a filter, scheduled events, the Synenia call log, a test email, the log of the emails the site sent and the audit of the tracking tags.';
	protected $abilities   = array(
		Abilities\Health_Summary::class,
		Abilities\Read_Debug_Log::class,
		Abilities\Site_Health::class,
		Abilities\List_Hooks::class,
		Abilities\List_Cron::class,
		Abilities\Read_Call_Log::class,
		Abilities\Read_Email_Log::class,
		Abilities\Send_Test_Email::class,
		Abilities\Tracking_Audit::class,
		Abilities\Cache_Why::class,
	);

	public function boot(): void {
		Mail::init();
	}
}
