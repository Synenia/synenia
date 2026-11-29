<?php
/**
 * Autoloader: Synenia\<Cartella>\<Nome_Classe> → src/<Cartella>/<Nome_Classe>.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( string $class ): void {
		if ( 0 !== strpos( $class, 'Synenia\\' ) ) {
			return;
		}
		$file = __DIR__ . '/' . str_replace( '\\', '/', substr( $class, 7 ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);
