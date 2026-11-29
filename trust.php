<?php
/**
 * Public keys trusted to sign the releases of Synenia on synenia.com (base64, Ed25519): Update\Keys
 * reads them. Only release keys: the key of the account site (synenia-hub), which signs the
 * licenses, is not here (S1, 24 November 2026), so whoever controls synenia.com cannot sign a
 * release. Synenia Pro keeps the license keys in its own trust.php.
 *
 * Generate a pair with: php tools/synenia-keys.php keypair --out <secret-file>
 * Keep the secret out of the repository.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'release_keys' => array(
		'tbIiXPRTASq3Kywgk5Clq5ILMhnDGiv1DIOeRBP9AyA=', // Offline key, 2026-11-07: releases (and licenses, in pro/trust.php).
		'yyOd2lg2OhDzyT1pXkSZ9lNj1lyKA154wCUMIsTi5b4=', // Release key of the CI (Gitea secret SYNENIA_RELEASE_SIGNING_KEY), 2026-11-23.
	),
);
