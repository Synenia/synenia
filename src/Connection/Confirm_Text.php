<?php
/**
 * The text of the confirmation dialog in plain words (#80): what changes, with the name the person
 * knows; where it shows; whether it can be undone; why, as the AI says it. Built by the plugin from
 * the ability, its input and the names read on the site, never written by the AI. The technical
 * detail (ability, plan) comes last, for whoever wants it. Pure.
 */

namespace Synenia\Connection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Confirm_Text {

	/**
	 * One model sentence per ability that asks. {key} takes the name read on the site for that key
	 * (see Confirm::names()), or the value sent when no name was found.
	 */
	const MODELS = array(
		'publish-draft'                       => 'Publish the changes to {post}',
		'update-template'                     => 'Replace {template}',
		'trash-content'                       => 'Move {post} to the trash',
		'execute-php'                         => 'Run a piece of PHP code',
		'delete-plugin'                       => 'Delete the plugin {plugin}',
		'deactivate-plugin'                   => 'Switch off the plugin {plugin}',
		'activate-plugin'                     => 'Switch on the plugin {plugin}',
		'install-plugin'                      => 'Install the plugin {slug} from WordPress.org (it stays switched off)',
		'update-plugin'                       => 'Update the plugin {plugin}',
		'plugin-data-update'                  => 'Update the data of {plugin} in the database, after its update',
		'update-theme'                        => 'Update the theme {theme}',
		'activate-theme'                      => 'Switch the site to the theme {theme}',
		'delete-theme'                        => 'Delete the theme {theme}',
		'update-core'                         => 'Update WordPress',
		'delete-file'                         => 'Delete the file {path}',
		'write-file'                          => 'Write the file {path}, which the site loads as code',
		'edit-file'                           => 'Edit the file {path}, which the site loads as code',
		'delete-option'                       => 'Delete the setting {name}',
		'update-global-styles'                => 'Change the styles of the whole site (colours, fonts, spacing)',
		'set-block-style'                     => 'Change the block style {name}',
		'update-site-identity'                => 'Change the name, tagline, logo or icon of the site',
		'writing-on'                          => 'Let the AI make changes to this site',
		'woocommerce-trash-coupon'            => 'Move the coupon {code} to the trash',
		'security-ninja-set-fixes'            => 'Change the security fixes of Security Ninja',
		'security-ninja-set-login-protection' => 'Change the login protection of Security Ninja',
		'rank-math-save-redirect'             => 'Save a redirect of Rank Math: visitors of the old address go to another one',
		'rank-math-change-redirect-status'    => 'Switch a redirect of Rank Math on or off, or move it to the trash',
		'wpsc-set-setting'                    => 'Change the setting {field} of WP Super Cache',
		'w3tc-set-setting'                    => 'Change the setting {field} of W3 Total Cache',
		'litespeed-set-setting'               => 'Change the setting {field} of LiteSpeed Cache',
		'rocket-set-setting'                  => 'Change the setting {field} of WP Rocket',
		'search-replace'                      => 'Replace the address {from} with {to} in the table {table} of the database {network}',
		'cleanup-run'                         => 'Delete for good the {kind} of the database (Synenia Pro cleanup)',
	);

	/** What visitors see at once: the rest acts on the site without being a page. */
	const VISIBLE = array( 'publish-draft', 'update-template', 'trash-content', 'activate-theme', 'update-global-styles', 'set-block-style', 'update-site-identity', 'woocommerce-trash-coupon', 'rank-math-save-redirect', 'rank-math-change-redirect-status' );

	/** Longest value shown in line 1, and longest reason (#108). */
	const VALUE_MAX  = 80;
	const REASON_MAX = 300;

	/**
	 * The field that holds the id of a post for this ability, or null: the one it declares
	 * (post_field), else "id" where its model sentence names a {post} (#108: the id of a redirect is
	 * not a page). Pure.
	 */
	public static function reads_post( string $ability, ?string $post_field ): ?string {
		if ( null !== $post_field && '' !== $post_field ) {
			return $post_field;
		}
		return false !== strpos( self::MODELS[ $ability ] ?? '', '{post}' ) ? 'id' : null;
	}

	/**
	 * A value on one line, not longer than $max characters (#108: a value made up by the AI must not
	 * add lines to the dialog that look like the ones Synenia writes). Pure.
	 */
	public static function one_line( string $text, int $max ): string {
		$text = trim( (string) preg_replace( '/[\s\x00-\x1F\x7F]+/u', ' ', $text ) );
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $text ) > $max : strlen( $text ) > $max ) {
			$text = rtrim( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max - 1 ) : substr( $text, 0, $max - 1 ) ) . '…';
		}
		return $text;
	}

	/** The keys whose value names the thing changed, in the order they are tried for a text without a model. */
	const KEYS = array( 'post', 'template', 'plugin', 'theme', 'slug', 'path', 'name', 'code', 'id' );

	/**
	 * Line 1: what changes.
	 *
	 * @param string $ability Short name (without synenia/).
	 * @param array  $input   The input of the call.
	 * @param array  $names   Names read on the site, by key (post, template, plugin, theme).
	 */
	public static function what( string $ability, string $label, array $input, array $names ): string {
		$value = static function ( string $key ) use ( $input, $names ): string {
			if ( isset( $names[ $key ] ) && '' !== (string) $names[ $key ] ) {
				return self::one_line( (string) $names[ $key ], self::VALUE_MAX + 40 );
			}
			$sent = $input[ $key ] ?? ( in_array( $key, array( 'post', 'template' ), true ) ? ( $input['id'] ?? '' ) : '' );
			return is_scalar( $sent ) ? self::one_line( (string) $sent, self::VALUE_MAX ) : '';
		};
		$model = self::MODELS[ $ability ] ?? null;
		if ( null !== $model ) {
			return trim( (string) preg_replace_callback( '/\{([a-z]+)\}/', static fn( $m ) => $value( $m[1] ), $model ) );
		}
		foreach ( self::KEYS as $key ) {
			if ( '' !== $value( $key ) ) {
				return 'Run “' . self::one_line( $label, self::VALUE_MAX ) . '” on ' . $value( $key );
			}
		}
		return 'Run “' . self::one_line( $label, self::VALUE_MAX ) . '”';
	}

	/** Line 2: where it shows. */
	public static function where( string $ability ): string {
		if ( 'writing-on' === $ability ) {
			return 'Nothing changes now: the AI may make changes for the next 60 minutes.';
		}
		return in_array( $ability, self::VISIBLE, true ) ? 'Visible to visitors at once.' : 'Acts on the live site at once.';
	}

	/** Line 3: whether it can be undone. */
	public static function undo( bool $undoable ): string {
		return $undoable ? 'You can undo it from Synenia › MCP Activity.' : 'Cannot be undone from Synenia.';
	}

	/** The whole message: the four lines, who asks, then the technical detail. */
	/** #108 (17): what one approval covers for a change in batches. Pure. */
	public static function job( int $rows ): string {
		return 'This approval covers the whole job: up to ' . $rows . ' rows, in several calls, for the next 30 minutes. If anything changes, you are asked again.';
	}

	public static function message( string $site, string $what, string $where, bool $undoable, string $reason, string $ability, string $plan, ?int $job_rows = null ): string {
		$lines = array( rtrim( self::one_line( $what, 400 ), '.' ) . '.', $where, self::undo( $undoable ) );
		if ( null !== $job_rows ) {
			// #108 (17): one approval for the whole job.
			$lines[] = self::job( $job_rows );
		}
		$reason = self::one_line( $reason, self::REASON_MAX );
		if ( '' !== $reason ) {
			$lines[] = 'The AI says: ' . $reason;
		}
		$lines[] = '';
		$lines[] = 'Asked through Synenia on ' . $site . '.';
		$lines[] = '';
		$lines[] = 'Technical details (you can skip them): ' . $ability;
		$lines[] = $plan;
		return implode( "\n", $lines );
	}
}
