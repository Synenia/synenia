<?php
/**
 * Writing files: the checks before a write, the write itself with its read-back, edit, delete, and the plan a dry run shows. Files reads; this class changes.
 */

namespace Synenia\Modules\Files;

use Synenia\Journal\Target;
use Synenia\Storage\Paths;
use Synenia\Safety\Code_Files;
use Synenia\Safety\Snippet_Files;
use Synenia\Output\Scrubber;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class File_Writer {

	/**
	 * What the Base writes, by its fixed rule: the CSS files of the active child theme, and nothing
	 * else (no PHP, JavaScript, HTML, SVG, other files, nothing in the parent theme or in plugins).
	 * Null when the file is allowed. Pure.
	 *
	 * The style.css of the child theme is not deleted: WordPress would go back to the default theme
	 * (validate_current_theme()), and undo puts the file back but not the theme.
	 *
	 * @param string $absolute  The file, real path.
	 * @param string $child_dir The folder of the active theme, when it is a child theme; '' otherwise.
	 * @param string $action    write, edit or delete.
	 */
	public static function base_rule( string $absolute, string $child_dir, string $action = 'write' ): ?WP_Error {
		$absolute = str_replace( '\\', '/', $absolute );
		if ( 'delete' === $action && self::is_child_style( $absolute, $child_dir ) ) {
			return new WP_Error( 'synenia_pro_feature', 'The style.css of the child theme is not deleted: WordPress would switch the site to another theme. Remove the rules inside it instead, or tell the user.' );
		}
		$name     = strtolower( basename( $absolute ) );
		$parts    = explode( '.', $name );
		array_shift( $parts );
		$css = array( 'css' ) === $parts; // One extension, css: x.php.css or x.min.css are not plain CSS files here.
		if ( '' !== $child_dir && $css && Paths::is_inside( $absolute, rtrim( str_replace( '\\', '/', $child_dir ), '/' ) ) ) {
			return null;
		}
		return new WP_Error(
			'synenia_pro_feature',
			'' === $child_dir
				? 'On this site the AI writes no files: the theme in use is not a child theme, and writing code or other files is part of Synenia Pro. Change the look with synenia/update-global-styles, or tell the user.'
				: 'On this site the AI writes only the CSS files of the active child theme (' . Paths::relative( $child_dir ) . '/*.css). Writing code (PHP, JavaScript) or other files is part of Synenia Pro. Tell the user.'
		);
	}

	/**
	 * The refusal of the rule for a path the AI gives, before anything else runs (Ability::authorize(),
	 * so the person is not asked to confirm a change the rule refuses anyway). Null when the path is
	 * allowed or cannot be read (the tool then gives its own error).
	 */
	public static function refusal_for( string $path, string $action ): ?WP_Error {
		$absolute = Paths::is_wp_config_request( $path ) ? (string) Paths::wp_config() : Paths::resolve( $path, 'write' !== $action );
		return is_string( $absolute ) && '' !== $absolute ? self::allowed( $absolute, $action ) : null;
	}

	/**
	 * Whether this file may be written, changed or deleted: the rule of the Base, which an add-on may
	 * widen (Extension::WRITE_RULE; Synenia Pro with its key). Null when it may.
	 *
	 * @param string $absolute Real path.
	 * @param string $action   write, edit or delete.
	 */
	public static function allowed( string $absolute, string $action ): ?WP_Error {
		$child   = function_exists( 'is_child_theme' ) && is_child_theme() ? (string) ( realpath( get_stylesheet_directory() ) ?: get_stylesheet_directory() ) : '';
		$refusal = self::base_rule( $absolute, $child, $action );
		/**
		 * The rule of what the AI may write. The Base allows only the CSS of the active child theme;
		 * Synenia Pro widens it (null: allowed). The other checks (core, uploads) stay.
		 *
		 * @param \WP_Error|null $refusal  Why the Base refuses, or null.
		 * @param string         $absolute The file.
		 * @param string         $action   write, edit or delete.
		 */
		$refusal = apply_filters( \Synenia\Kernel\Extension::WRITE_RULE, $refusal, $absolute, $action );
		return $refusal instanceof WP_Error ? $refusal : null;
	}

	/** The fields of the header of a theme that WordPress reads in style.css. */
	const THEME_HEADER = array( 'Theme Name', 'Theme URI', 'Description', 'Author', 'Author URI', 'Version', 'Template', 'Status', 'Tags', 'Text Domain', 'Domain Path', 'Requires at least', 'Tested up to', 'Requires PHP', 'Update URI', 'License', 'License URI' );

	/** Whether the file is the style.css of the child theme, the one that holds its header. Pure. */
	public static function is_child_style( string $absolute, string $child_dir ): bool {
		$child = rtrim( str_replace( '\\', '/', $child_dir ), '/' );
		return '' !== $child && strtolower( str_replace( '\\', '/', $absolute ) ) === strtolower( $child . '/style.css' );
	}

	/**
	 * The header of a theme as WordPress reads it (get_file_data: the first 8 KB, one line per
	 * field). Pure.
	 *
	 * @return array<string, string>
	 */
	public static function theme_header( string $css ): array {
		$head = str_replace( "\r", "\n", substr( $css, 0, 8192 ) );
		$out  = array();
		foreach ( self::THEME_HEADER as $field ) {
			$out[ $field ] = preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote( $field, '/' ) . ':(.*)$/mi', $head, $match ) ? trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) ) : '';
		}
		return $out;
	}

	/**
	 * The refusal for a write that changes the header of the child theme (Template: says which parent
	 * loads its PHP, Theme Name which theme is active), or null. An add-on may allow it
	 * (Extension::WRITE_RULE, action "header").
	 *
	 * @param string $absolute Real path.
	 * @param string $content  What the file will hold.
	 */
	public static function header_refusal( string $absolute, string $content ): ?WP_Error {
		$child = function_exists( 'is_child_theme' ) && is_child_theme() ? (string) ( realpath( get_stylesheet_directory() ) ?: get_stylesheet_directory() ) : '';
		if ( ! self::is_child_style( $absolute, $child ) || ! is_file( $absolute ) ) {
			return null;
		}
		$before = self::theme_header( (string) Files::read_text( $absolute ) );
		$after  = self::theme_header( $content );
		if ( $before === $after ) {
			return null;
		}
		$changed = array_keys( array_diff_assoc( $after, $before ) + array_diff_assoc( $before, $after ) );
		$refusal = new WP_Error( 'synenia_pro_feature', 'This changes the header of the child theme (' . implode( ', ', $changed ) . ' in style.css): WordPress reads it to know which theme and which parent theme to load. Keep the comment at the top of style.css as it is and change only the CSS rules, or tell the user.' );
		$refusal = apply_filters( \Synenia\Kernel\Extension::WRITE_RULE, $refusal, $absolute, 'header' );
		return $refusal instanceof WP_Error ? $refusal : null;
	}

	/**
	 * A file in the uploads folder the browser would run as a page of the site (HTML,
	 * JavaScript, XSL, SVG or XML with a script): never written, with Synenia Pro too, like
	 * upload-media (reopened #33, decision of Francesco of 2026-11-28). Before the filter the add-on
	 * uses, so no key widens it.
	 */
	public static function uploads_refusal( string $absolute, string $content ): ?WP_Error {
		$uploads = function_exists( 'wp_get_upload_dir' ) ? wp_get_upload_dir() : array();
		$base    = str_replace( '\\', '/', (string) ( $uploads['basedir'] ?? '' ) );
		$real    = '' !== $base ? str_replace( '\\', '/', (string) ( realpath( $base ) ?: $base ) ) : '';
		if ( '' === $real || ! Paths::is_inside( $absolute, $real ) ) {
			return null;
		}
		$why = self::uploads_name_refusal( basename( $absolute ), self::upload_extensions() )
			?? \Synenia\Modules\Gutenberg\Abilities\Upload_Media::refusal( basename( $absolute ), $content )
			?? self::image_bytes_refusal( basename( $absolute ), $content );
		return null === $why ? null : new WP_Error( 'synenia_denied', str_replace( 'the media library does not take it', 'the uploads folder does not take it', $why ) );
	}

	/**
	 * Extensions a server may run as code when they stand anywhere in a name (Apache with
	 * AddHandler, as on cPanel: x.php.jpg runs as PHP). #79.
	 */
	const CODE = array( 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'pl', 'py', 'cgi', 'asp', 'aspx', 'jsp', 'sh' );

	/** The first bytes of each kind of image, by extension (#79: a .jpg with HTML inside is not written). */
	const IMAGE_BYTES = array(
		'jpg'  => array( "\xFF\xD8\xFF" ),
		'jpeg' => array( "\xFF\xD8\xFF" ),
		'jpe'  => array( "\xFF\xD8\xFF" ),
		'png'  => array( "\x89PNG\r\n\x1a\n" ),
		'gif'  => array( 'GIF87a', 'GIF89a' ),
		'bmp'  => array( 'BM' ),
		'ico'  => array( "\0\0\1\0" ),
		'tif'  => array( "II*\0", "MM\0*" ),
		'tiff' => array( "II*\0", "MM\0*" ),
	);

	/**
	 * Why the bytes are not the image the extension says, or null (#79): write-file in uploads
	 * checks what upload-media gets from WordPress, which reads the bytes of an image. WebP must
	 * be RIFF….WEBP, AVIF and HEIC an ISO box ftyp. Pure.
	 */
	public static function image_bytes_refusal( string $name, string $bytes ): ?string {
		$extension = strtolower( (string) pathinfo( rtrim( $name, ". \t" ), PATHINFO_EXTENSION ) );
		$ok        = null;
		if ( isset( self::IMAGE_BYTES[ $extension ] ) ) {
			$ok = false;
			foreach ( self::IMAGE_BYTES[ $extension ] as $head ) {
				$ok = $ok || 0 === strncmp( $bytes, $head, strlen( $head ) );
			}
		} elseif ( 'webp' === $extension ) {
			$ok = 0 === strncmp( $bytes, 'RIFF', 4 ) && 'WEBP' === substr( $bytes, 8, 4 );
		} elseif ( in_array( $extension, array( 'avif', 'heic', 'heif' ), true ) ) {
			$ok = 'ftyp' === substr( $bytes, 4, 4 );
		}
		return false === $ok ? 'The content is not a .' . $extension . ' image (its first bytes say otherwise): the uploads folder only takes an image whose bytes match its name. Nothing was written.' : null;
	}

	/** Extensions WordPress lets this user put in the media library, plus json (served as data, never as a page). */
	private static function upload_extensions(): array {
		$types = function_exists( 'get_allowed_mime_types' ) ? array_keys( get_allowed_mime_types() ) : array();
		return array_merge( explode( '|', strtolower( implode( '|', $types ) ) ), array( 'json' ) );
	}

	/**
	 * Why a name cannot be written in uploads, or null (second round of #33). Without an extension,
	 * or with one the media library does not know (.rss), the server may send it as a page; a name
	 * that starts with a dot (.htaccess, .user.ini) changes how the server reads the folder; an
	 * extension of a page in the middle (x.html.abc) makes it a page on Apache. Pure.
	 *
	 * @param string[] $known Extensions the media library takes.
	 */
	public static function uploads_name_refusal( string $name, array $known ): ?string {
		$name = rtrim( $name, ". \t" );
		if ( '' === $name || '.' === $name[0] ) {
			return 'A file whose name starts with a dot (such as .htaccess or .user.ini) changes how the server reads the uploads folder: the uploads folder does not take it.';
		}
		$parts = explode( '.', strtolower( $name ) );
		array_shift( $parts );
		$last = array_pop( $parts );
		if ( null === $last || ! in_array( $last, $known, true ) ) {
			return 'In the uploads folder only files with an extension of the media library are written (jpg, png, pdf, css, json…): the server could send this one as a page. Nothing was written.';
		}
		foreach ( $parts as $part ) {
			if ( in_array( $part, self::CODE, true ) ) {
				return 'The name holds .' . $part . ' in the middle: some servers read every extension of a name, and would run it as code. Nothing was written.';
			}
			if ( in_array( $part, \Synenia\Modules\Gutenberg\Abilities\Upload_Media::PAGES, true ) || in_array( $part, \Synenia\Modules\Gutenberg\Abilities\Upload_Media::MARKUP, true ) ) {
				return 'The name holds .' . $part . ' in the middle: some servers read every extension of a name, and would send it as a page. Nothing was written.';
			}
		}
		return null;
	}

	/**
	 * Checks whether a file may be written or deleted.
	 *
	 * @param string $absolute Real path.
	 * @param bool   $delete   Whether this is a delete.
	 */

	public static function check_writable( string $absolute, bool $delete = false ): ?WP_Error {
		$rel = Paths::relative( $absolute );
		if ( Paths::wp_config() === $absolute ) {
			return new WP_Error(
				'synenia_denied',
				null === self::allowed( $absolute, 'edit' )
					? 'wp-config.php cannot be overwritten or deleted. Use synenia/edit-file for small changes such as debug constants.'
					: 'wp-config.php is not changed by the AI on this site. Tell the user what to change there (for example the debug constants) and let them do it at the hosting.'
			);
		}
		if ( Paths::is_core( $absolute ) && ! in_array( basename( $absolute ), array( '.htaccess', 'robots.txt' ), true ) ) {
			return new WP_Error( 'synenia_denied', 'WordPress core files are not edited: ' . $rel );
		}
		$uploads = wp_get_upload_dir();
		$base    = str_replace( '\\', '/', (string) ( realpath( $uploads['basedir'] ) ?: $uploads['basedir'] ) );
		if ( ! $delete && Code_Files::is_php_file( $absolute ) && Paths::is_inside( $absolute, $base ) ) {
			return new WP_Error( 'synenia_denied', 'PHP files are not allowed in the uploads folder.' );
		}
		if ( is_dir( $absolute ) ) {
			return new WP_Error( 'synenia_is_dir', 'This is a folder, not a file: ' . $rel );
		}
		// Then the rule of what the AI may write (the Base: the CSS of the active child theme).
		$refusal = self::allowed( $absolute, $delete ? 'delete' : 'write' );
		if ( $refusal ) {
			return $refusal;
		}
		if ( file_exists( $absolute ) && ! wp_is_writable( $absolute ) ) {
			return new WP_Error( 'synenia_not_writable', 'The file is not writable by the web server: ' . $rel );
		}
		return null;
	}

	/**
	 * Writes content after a PHP syntax check. Journal, read-back check and site
	 * health are applied by the pipeline around the ability.
	 *
	 * @param string $absolute Real path.
	 * @param string $content  New content.
	 * @return array|WP_Error
	 */
	public static function save( string $absolute, string $content ) {
		if ( strlen( $content ) > Files::MAX_WRITE_BYTES ) {
			return new WP_Error( 'synenia_too_large', 'Content larger than 5 MB.' );
		}
		/**
		 * A file write about to happen: an error stops it. Synenia Pro checks the syntax of PHP.
		 *
		 * @param \WP_Error|null $error    null.
		 * @param string         $absolute The file.
		 * @param string         $content  What it will hold.
		 */
		$error = self::header_refusal( $absolute, $content ) ?? self::uploads_refusal( $absolute, $content ) ?? apply_filters( \Synenia\Kernel\Extension::BEFORE_WRITE, null, $absolute, $content );
		if ( $error instanceof WP_Error ) {
			return $error;
		}
		if ( Snippet_Files::is_inside( $absolute ) ) {
			Snippet_Files::dir(); // Creates the folder with its index.php.
		}
		if ( ! is_dir( dirname( $absolute ) ) && ! wp_mkdir_p( dirname( $absolute ) ) ) {
			return new WP_Error( 'synenia_write_failed', 'Could not create the folder for ' . Paths::relative( $absolute ) );
		}
		if ( false === @file_put_contents( $absolute, $content ) ) { // phpcs:ignore
			return new WP_Error( 'synenia_write_failed', 'Could not write ' . Paths::relative( $absolute ) );
		}
		$out = array(
			'path'   => Paths::relative( $absolute ),
			'bytes'  => strlen( $content ),
			'sha256' => hash( 'sha256', $content ),
		);
		$opcache = Code_Files::reset_opcache( $absolute );
		if ( $opcache ) {
			$out['opcache_warning'] = $opcache;
		}
		return $out;
	}

	public static function write( array $input ) {
		$absolute = Paths::resolve( (string) $input['path'], false );
		if ( is_wp_error( $absolute ) ) {
			return $absolute;
		}
		$error = self::check_writable( $absolute );
		if ( $error ) {
			return $error;
		}
		$existed = is_file( $absolute );
		$result  = self::save( $absolute, (string) $input['content'] );
		if ( is_array( $result ) ) {
			$result['created'] = ! $existed;
		}
		return $result;
	}

	public static function edit( array $input ) {
		$absolute = Paths::is_wp_config_request( (string) $input['path'] ) ? (string) Paths::wp_config() : Paths::resolve( (string) $input['path'] );
		if ( is_wp_error( $absolute ) ) {
			return $absolute;
		}
		$old = (string) $input['old_string'];
		$new = (string) $input['new_string'];
		if ( '' === $old || $old === $new ) {
			return new WP_Error( 'synenia_bad_edit', 'old_string must be non-empty and different from new_string.' );
		}
		$is_config = Paths::wp_config() === $absolute;
		$refusal   = self::allowed( (string) $absolute, 'edit' );
		if ( $refusal ) {
			return $refusal;
		}
		if ( $is_config && ( false !== strpos( $old, Scrubber::MARK ) || false !== strpos( $new, Scrubber::MARK ) ) ) {
			return new WP_Error( 'synenia_denied', 'Edits to wp-config.php cannot include redacted values.' );
		}
		if ( ! $is_config ) {
			$error = self::check_writable( $absolute );
			if ( $error ) {
				return $error;
			}
		}
		$content = Files::read_text( $absolute );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		$count = substr_count( $content, $old );
		if ( 0 === $count ) {
			return new WP_Error( 'synenia_edit_not_found', 'old_string was not found in the file. Read the file again and copy the exact text, including whitespace.' );
		}
		$all = ! empty( $input['replace_all'] );
		if ( $count > 1 && ! $all ) {
			return new WP_Error( 'synenia_edit_ambiguous', 'old_string appears ' . $count . ' times. Add more surrounding text to make it unique, or pass replace_all=true.' );
		}
		$updated = $all ? str_replace( $old, $new, $content ) : substr_replace( $content, $new, strpos( $content, $old ), strlen( $old ) );

		$result = self::save( $absolute, $updated );
		if ( is_array( $result ) ) {
			$result['replacements'] = $all ? $count : 1;
		}
		return $result;
	}

	public static function delete( array $input ) {
		$absolute = Paths::resolve( (string) $input['path'] );
		if ( is_wp_error( $absolute ) ) {
			return $absolute;
		}
		$error = self::check_writable( $absolute, true );
		if ( $error ) {
			return $error;
		}
		if ( ! @unlink( $absolute ) ) { // phpcs:ignore
			return new WP_Error( 'synenia_delete_failed', 'Could not delete ' . Paths::relative( $absolute ) );
		}
		Code_Files::reset_opcache( $absolute );
		return array( 'deleted' => Paths::relative( $absolute ) );
	}

	/**
	 * Warnings for PHP just written where the agent adds its own code (snippets, mu-plugins, themes)
	 * when it touches what a setting of an active plugin already covers. Plugin folders are left
	 * out: the code of a plugin would match its own settings.
	 *
	 * @param mixed $result What write() or edit() returned.
	 * @return string[]
	 */
	public static function covered( $result ): array {
		if ( ! is_array( $result ) || empty( $result['path'] ) || ! Code_Files::is_php_file( (string) $result['path'] ) ) {
			return array();
		}
		$path = (string) $result['path'];
		$own  = false;
		foreach ( array( Snippet_Files::path(), WPMU_PLUGIN_DIR, get_theme_root() ) as $folder ) {
			$own = $own || 0 === strpos( $path, trailingslashit( Paths::relative( str_replace( '\\', '/', (string) $folder ) ) ) );
		}
		$absolute = $own ? Paths::resolve( $path ) : null;
		if ( ! is_string( $absolute ) || ! is_file( $absolute ) || filesize( $absolute ) > 300000 ) {
			return array();
		}
		$settings = \Synenia\Plugin::registry()->covering();
		return $settings ? \Synenia\Knowledge\Covered::warnings( $path, (string) file_get_contents( $absolute ), $settings ) : array(); // phpcs:ignore
	}

	public static function path_property(): array {
		return array(
		'type'        => 'string',
		'description' => 'Path relative to the WordPress root, e.g. "wp-content/themes/astra-child/style.css".',
	);
	}

	public static function verify_property(): array {
		return array(
		'type'        => 'boolean',
		'default'     => true,
		'description' => 'For files the site runs: load the site after writing and restore the previous version on a fatal error.',
	);
	}

	/** Dry-run preview of write-file, edit-file and delete-file. */
	public static function plan( string $action, array $input ): array {
		$path = (string) ( $input['path'] ?? '' );
		$abs  = Paths::is_wp_config_request( $path ) ? (string) Paths::wp_config() : Paths::resolve( $path, 'write' !== $action );
		if ( is_wp_error( $abs ) ) {
			return array( 'path' => $path, 'would_fail' => $abs->get_error_message() );
		}
		$refusal = self::allowed( (string) $abs, 'write' === $action ? 'write' : $action );
		if ( $refusal ) {
			return array( 'path' => $path, 'would_fail' => $refusal->get_error_message() );
		}
		$exists = is_file( $abs );
		$plan   = array(
			'action'       => $action,
			'path'         => Paths::relative( $abs ),
			'exists'       => $exists,
			'current_size' => $exists ? (int) filesize( $abs ) : 0,
		);
		if ( $exists && $plan['current_size'] > \Synenia\Journal\Targets\File_Target::MAX_BYTES ) {
			// #108: the journal keeps no copy over 10 MB: the confirmation must not promise an undo.
			$plan['backup'] = false;
		}
		$blocked = 'edit' === $action && Paths::wp_config() === $abs ? null : self::check_writable( $abs, 'delete' === $action );
		if ( $blocked ) {
			$plan['would_fail'] = $blocked->get_error_message();
			return $plan;
		}
		if ( 'write' === $action ) {
			$plan['new_size'] = strlen( (string) ( $input['content'] ?? '' ) );
			$new              = (string) ( $input['content'] ?? '' );
		} elseif ( 'edit' === $action ) {
			$content = $exists ? (string) Files::read_text( $abs ) : '';
			$old     = (string) ( $input['old_string'] ?? '' );
			$count   = '' === $old ? 0 : substr_count( $content, $old );
			$plan['occurrences']  = $count;
			$plan['replacements'] = ! empty( $input['replace_all'] ) ? $count : min( 1, $count );
			if ( 0 === $count ) {
				$plan['would_fail'] = 'old_string was not found in the file.';
			} elseif ( $count > 1 && empty( $input['replace_all'] ) ) {
				$plan['would_fail'] = 'old_string appears ' . $count . ' times.';
			}
			$new = 1 === $count || ! empty( $input['replace_all'] ) ? str_replace( $old, (string) ( $input['new_string'] ?? '' ), $content ) : $content;
		}
		if ( isset( $new ) ) {
			// What the write would say before it happens (Synenia Pro: the syntax of PHP).
			$error = self::header_refusal( $abs, $new ) ?? apply_filters( \Synenia\Kernel\Extension::BEFORE_WRITE, null, $abs, $new );
			if ( $error instanceof WP_Error ) {
				$plan['would_fail'] = $plan['would_fail'] ?? $error->get_error_message();
			}
		}
		return $plan;
	}

	/**
	 * Journal target for a path given by the agent, or none if the path is invalid
	 * (the ability then fails with the path error).
	 */
	public static function target( string $path, bool $must_exist ): array {
		$absolute = Paths::is_wp_config_request( $path ) ? Paths::wp_config() : Paths::resolve( $path, $must_exist );
		return is_string( $absolute ) && '' !== $absolute ? array( Target::file( $absolute ) ) : array();
	}

	/** Read-back check: the file on disk has the content that was written. */
	public static function verify_written( array $data ): ?WP_Error {
		if ( empty( $data['path'] ) || empty( $data['sha256'] ) ) {
			return null;
		}
		$absolute = Paths::is_wp_config_request( $data['path'] ) ? Paths::wp_config() : Paths::resolve( $data['path'] );
		clearstatcache();
		if ( ! is_string( $absolute ) || ! is_file( $absolute ) || hash_file( 'sha256', $absolute ) !== $data['sha256'] ) {
			return new WP_Error( 'synenia_verify_failed', 'After writing, ' . $data['path'] . ' does not contain what was written (another process, a filter or the disk changed it).' );
		}
		return null;
	}
}
