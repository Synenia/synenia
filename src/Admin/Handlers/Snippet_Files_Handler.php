<?php
/**
 * The snippet files in one ZIP, to keep them or move them into a mu-plugin, and closing the notice
 * that says they are not loaded: the Base offers both because it no longer loads them
 * (Safety\Snippets_Move). The page and the switches of the
 * snippets are Synenia Pro's.
 */

namespace Synenia\Admin\Handlers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Snippet_Files_Handler implements Handler {

	public static function actions(): array {
		return array(
			'snippets_download'     => 'handle_snippets_download',
			'snippets_notice_close' => 'handle_snippets_notice_close',
		);
	}

	public static function messages(): array {
		return array(
			'snippets_no_download' => array( __( 'Nothing to download, or this server cannot make a ZIP file: copy the folder wp-content/synenia/snippets/ by FTP.', 'synenia' ), true ),
		);
	}

	public static function handle_snippets_notice_close( array $post ): string {
		\Synenia\Safety\Snippets_Move::close();
		return 'saved';
	}

	public static function handle_snippets_download( array $post ): string {
		return \Synenia\Safety\Snippets_Move::download() ? 'saved' : 'snippets_no_download';
	}
}
