<?php
/**
 * Settings page, one action per tab.
 */

namespace Synenia\Admin\Handlers;

use Synenia\Policy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings_Handler implements Handler {

	public static function actions(): array {
		return array(
			'settings_journal' => 'handle_settings_journal',
			'settings_rules' => 'handle_settings_rules',
			'settings_access' => 'handle_settings_access',
			'settings_content' => 'handle_settings_content',
			'content_types_close' => 'handle_content_types_close',
			'settings_uninstall' => 'handle_settings_uninstall',
		);
	}

	public static function messages(): array {
		return array();
	}

	public static function handle_settings_journal( array $post ): string {
		Settings::update(
			array(
				'ask_reason'     => ! empty( $post['ask_reason'] ),
				'ask_request'    => ! empty( $post['ask_request'] ),
				'retention_days' => (int) ( $post['retention_days'] ?? 90 ),
			)
		);
		return 'saved';
	}

	public static function handle_settings_rules( array $post ): string {
		\Synenia\Knowledge\Site_Rules::save( (string) ( $post['site_rules'] ?? '' ) );
		return 'saved';
	}

	/** What an AI may open on this site: from the back end only (Policy\Settings::PROTECTED). */
	public static function handle_settings_access( array $post ): string {
		$before = Settings::all();
		$after  = Settings::update(
			array(
				'ai_writing' => ! empty( $post['ai_writing'] ),
				'person_confirms' => ! empty( $post['person_confirms'] ),
				'oauth'      => ! empty( $post['oauth'] ),
				'oauth_chatgpt' => ! empty( $post['oauth_chatgpt'] ) && ! empty( $post['oauth'] ),
				'oauth_off'  => ! empty( $post['oauth_off'] ) && empty( $post['oauth'] ),
			)
		);
		if ( $before['ai_writing'] !== $after['ai_writing'] ) {
			\Synenia\Storage\Call_Log::record_event( 'ai-writing-setting', array( 'state' => $after['ai_writing'] ? 'allowed' : 'not allowed' ) );
		}
		if ( $before['person_confirms'] !== $after['person_confirms'] ) {
			\Synenia\Storage\Call_Log::record_event( 'person-confirms-setting', array( 'state' => $after['person_confirms'] ? 'on' : 'off' ) );
		}
		if ( $before['oauth_off'] !== $after['oauth_off'] ) {
			\Synenia\Connection\OAuth::refresh_routes();
			delete_transient( 'synenia_oauth_discovery' );
			delete_option( 'rewrite_rules' );
			\Synenia\Storage\Call_Log::record_event( 'oauth-off-setting', array( 'state' => $after['oauth_off'] ? 'on' : 'off' ) );
		}
		if ( $before['oauth_chatgpt'] !== $after['oauth_chatgpt'] ) {
			if ( ! $after['oauth_chatgpt'] ) {
				\Synenia\Connection\OAuth::forget_chatgpt();
			}
			\Synenia\Storage\Call_Log::record_event( 'oauth-chatgpt-setting', array( 'state' => $after['oauth_chatgpt'] ? 'on' : 'off' ) );
		}
		if ( $before['oauth'] !== $after['oauth'] ) {
			// The OAuth pages are rewrite rules: they are written (or dropped) at the next request.
			\Synenia\Connection\OAuth::refresh_routes();
			delete_transient( 'synenia_oauth_discovery' );
			if ( ! $after['oauth'] ) {
				delete_option( 'rewrite_rules' );
			}
			\Synenia\Storage\Call_Log::record_event( 'oauth-setting', array( 'state' => $after['oauth'] ? 'on' : 'off' ) );
		}
		return 'saved';
	}

	/** The content types the AI may edit besides pages and posts: from the back end only. */
	public static function handle_settings_content( array $post ): string {
		$asked  = isset( $post['content_types'] ) && is_array( $post['content_types'] ) ? array_map( 'strval', $post['content_types'] ) : array();
		$before = (array) Settings::get( 'content_types' );
		$after  = Settings::update(
			array(
				'content_types'      => array_values( array_intersect( $asked, array_keys( \Synenia\Modules\Gutenberg\Content::candidates() ) ) ),
				'content_types_seen' => array_keys( \Synenia\Modules\Gutenberg\Content::candidates() ),
			)
		)['content_types'];
		if ( $before !== $after ) {
			\Synenia\Storage\Call_Log::record_event( 'content-types-setting', array( 'types' => '' !== implode( ', ', $after ) ? implode( ', ', $after ) : 'none' ) );
		}
		return 'saved';
	}

	/** The notice on content types, closed by this administrator (issue #15). */
	public static function handle_content_types_close( array $post ): string {
		return \Synenia\Admin\Content_Types_Notice::close( $post );
	}

	public static function handle_settings_uninstall( array $post ): string {
		$flags = array();
		foreach ( array_keys( Settings::defaults()['uninstall'] ) as $key ) {
			$flags[ $key ] = ! empty( $post['uninstall'][ $key ] );
		}
		Settings::update( array( 'uninstall' => $flags ) );
		return 'saved';
	}
}
