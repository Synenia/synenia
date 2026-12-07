<?php
/**
 * Tracking audit: which tags a page carries, with which ids, and where on the site tracking
 * code comes from (plugins, options, content, theme files). Reads only; scan() and problems()
 * are pure.
 *
 * It reads the HTML a visitor receives, without running JavaScript: it sees that a tag is on
 * the page, not that it fires, and not the tags a container loads once it runs.
 */

namespace Synenia\Modules\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tracking {

	/** Kind => pattern whose first group is the id of the tag ('' when the tag has no id to read). */
	const TAGS = array(
		'google_tag_manager' => '/\b(GTM-[A-Z0-9]{4,10})\b/',
		'google_analytics_4' => '/\b(G-[A-Z0-9]{8,12})\b/',
		'universal_analytics' => '/\b(UA-\d{4,10}-\d{1,3})\b/',
		'google_ads'         => '/\b(AW-\d{8,12})\b/',
		'meta_pixel'         => '/(?:fbq\(\s*[\'"]init[\'"]\s*,\s*[\'"]?|facebook\.com\/tr\?id=)(\d{8,20})/',
		'microsoft_clarity'  => '/(?:clarity\.ms\/tag\/|[\'"]clarity[\'"]\s*,\s*[\'"]script[\'"]\s*,\s*[\'"])([a-z0-9]{6,16})/',
		'hotjar'             => '/hjid\s*:\s*(\d{4,12})/',
		'tiktok_pixel'       => '/ttq\.load\(\s*[\'"]([A-Z0-9]{10,30})/',
		'linkedin_insight'   => '/_linkedin_partner_id\s*=\s*[\'"]?(\d{4,12})/',
		'pinterest_tag'      => '/pintrk\(\s*[\'"]load[\'"]\s*,\s*[\'"](\d{8,20})/',
		'microsoft_ads'      => '/(bat\.bing\.com)/',
		'matomo'             => '/\b((?:matomo|piwik)\.js)\b/',
	);

	/** Script file => what loads it more than once means. */
	const LOADERS = array(
		'gtm.js'      => 'googletagmanager.com/gtm.js',
		'gtag.js'     => 'googletagmanager.com/gtag/js',
		'fbevents.js' => 'connect.facebook.net',
	);

	/** Consent platform => text (or texts) that gives it away in a page, in lower case. */
	const CONSENT = array(
		'iubenda'            => 'iubenda',
		'cookieyes'          => 'cookieyes',
		// The script and its id; plugins (PixelYourSite) print settings named cookiebot_…, which are not it.
		'cookiebot'          => array( 'cookiebot.com', 'cookiebot.eu', 'id="cookiebot"' ),
		'complianz'          => 'cmplz',
		'onetrust'           => 'onetrust',
		'axeptio'            => 'axeptio',
		'webtoffee'          => 'cookie-law-info',
		'real-cookie-banner' => 'real-cookie-banner',
		'borlabs'            => 'borlabs',
		'moove-gdpr'         => 'moove_gdpr',
	);

	/** Folder of a plugin => what it does for tracking. */
	const PLUGINS = array(
		'duracelltomi-google-tag-manager'       => 'tag manager',
		'google-site-kit'                       => 'google tags',
		'pixelyoursite'                         => 'pixel',
		'pixelyoursite-pro'                     => 'pixel',
		'facebook-for-woocommerce'              => 'pixel',
		'official-facebook-pixel'               => 'pixel',
		'easy-meta-capi'                        => 'pixel',
		'google-analytics-for-wordpress'        => 'analytics',
		'woocommerce-google-analytics-integration' => 'analytics',
		'ga-google-analytics'                   => 'analytics',
		'insert-headers-and-footers'            => 'code snippets',
		'header-footer-code-manager'            => 'code snippets',
		'code-snippets'                         => 'code snippets',
		'wp-headers-and-footers'                => 'code snippets',
		'complianz-gdpr'                        => 'consent',
		'cookie-law-info'                       => 'consent',
		'cookiebot'                             => 'consent',
		'iubenda-cookie-law-solution'           => 'consent',
		'real-cookie-banner'                    => 'consent',
		'flying-scripts'                        => 'delays scripts',
		'wp-rocket'                             => 'delays scripts',
		'perfmatters'                           => 'delays scripts',
		'litespeed-cache'                       => 'delays scripts',
	);

	/** What tracking code looks like where it is stored (options, content, files). */
	const STORED = array( 'googletagmanager.com', 'fbq(', 'gtag(', 'connect.facebook.net', 'clarity.ms', 'static.hotjar.com' );

	const MAX_ROWS  = 30;
	const MAX_FILES = 1500;
	const MAX_FILE  = 500000;

	/**
	 * What one page carries. Pure.
	 *
	 * @return array{tags: array, loaders: array<string, int>, consent: array, data_layer: array, held_back: array<string, int>}
	 */
	public static function scan( string $html ): array {
		// Only where code is: scripts (inline and src), the noscript fallbacks and their iframes and images.
		$code = '';
		if ( preg_match_all( '#<script\b[^>]*>.*?</script>|<noscript\b[^>]*>.*?</noscript>#is', $html, $blocks ) ) {
			$code = implode( "\n", $blocks[0] );
		}

		$tags = array();
		foreach ( self::TAGS as $kind => $pattern ) {
			if ( preg_match_all( $pattern, $code, $found ) ) {
				foreach ( array_count_values( $found[1] ) as $id => $times ) {
					$tags[] = array(
						'kind'  => $kind,
						'id'    => (string) $id,
						'times' => (int) $times,
					);
				}
			}
		}

		$loaders = array();
		foreach ( self::LOADERS as $name => $needle ) {
			$loaders[ $name ] = substr_count( $code, $needle );
		}

		$lower    = strtolower( $html );
		$platform = array();
		foreach ( self::CONSENT as $name => $needles ) {
			foreach ( (array) $needles as $needle ) {
				if ( false !== strpos( $lower, $needle ) ) {
					$platform[] = $name;
					break;
				}
			}
		}

		$events = array();
		if ( preg_match_all( '/[\'"]?event[\'"]?\s*:\s*[\'"]([A-Za-z0-9_.\-]{2,60})[\'"]/', $code, $found ) ) {
			$events = array_values( array_unique( $found[1] ) );
		}

		// #79: every gtag('consent','default',{…}) of the page. One with "region" holds only there:
		// the general one (without region) is default_values, the others are by region.
		$defaults = array();
		$regional = array();
		if ( preg_match_all( '/[\'"]consent[\'"]\s*,\s*[\'"]default[\'"]\s*,\s*\{((?:[^{}]|\[[^\]]*\])*)\}/', $code, $calls ) ) {
			foreach ( $calls[1] as $body ) {
				$values = self::consent_values( $body );
				$region = array();
				if ( preg_match( '/[\'"]?region[\'"]?\s*:\s*\[([^\]]*)\]/', $body, $list ) && preg_match_all( '/[\'"]([A-Za-z]{2}(?:-[A-Za-z0-9]{1,3})?)[\'"]/', $list[1], $codes ) ) {
					$region = array_map( 'strtoupper', $codes[1] );
				}
				if ( $region ) {
					$regional[] = array( 'region' => $region, 'values' => (object) $values );
				} elseif ( ! $defaults ) {
					$defaults = $values;
				}
			}
		}

		return array(
			'tags'       => $tags,
			'loaders'    => $loaders,
			'consent'    => array(
				'platforms'            => $platform,
				'consent_mode_default' => (bool) preg_match( '/[\'"]consent[\'"]\s*,\s*[\'"]default[\'"]/', $code ),
				'default_values'       => (object) $defaults,
				'regional_defaults'    => $regional,
			),
			'data_layer' => array(
				'present' => false !== strpos( $code, 'dataLayer' ),
				'events'  => array_slice( $events, 0, 30 ),
			),
			'held_back'  => array(
				'delayed'               => preg_match_all( '/<script\b[^>]*type=[\'"](?:rocketlazyloadscript|litespeed\/javascript|flying-scripts)[\'"]/i', $html ),
				'blocked_until_consent' => preg_match_all( '/<script\b[^>]*type=[\'"]text\/plain[\'"]/i', $html ),
			),
		);
	}

	/** Countries of the European Economic Area, and the UK and Switzerland, where the default is denied (#79). */
	const EEA = array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO', 'GB', 'CH' );

	/** The consent types and their value in the body of one gtag('consent','default',{…}). Pure. */
	private static function consent_values( string $body ): array {
		$out = array();
		if ( preg_match_all( '/[\'"]?(ad_storage|analytics_storage|ad_user_data|ad_personalization|functionality_storage|personalization_storage|security_storage)[\'"]?\s*:\s*[\'"](granted|denied)[\'"]/', $body, $pairs, PREG_SET_ORDER ) ) {
			foreach ( $pairs as $pair ) {
				$out[ $pair[1] ] = $pair[2];
			}
		}
		return $out;
	}

	/** The types that need consent in the EU and are granted. Pure. */
	private static function granted( array $values ): array {
		$granted = array_keys( array_intersect( $values, array( 'granted' ) ) );
		return array_values( array_intersect( $granted, array( 'ad_storage', 'analytics_storage', 'ad_user_data', 'ad_personalization' ) ) );
	}

	/**
	 * What is wrong in the scan of one page, in plain sentences. Pure.
	 *
	 * @param array $scan Result of scan().
	 * @return string[]
	 */
	public static function problems( array $scan ): array {
		$out   = array();
		$kinds = array();
		foreach ( $scan['tags'] as $tag ) {
			$kinds[ $tag['kind'] ][] = $tag['id'];
		}
		foreach ( $kinds as $kind => $ids ) {
			if ( count( $ids ) > 1 && ! in_array( $kind, array( 'google_ads', 'microsoft_ads', 'matomo' ), true ) ) {
				$out[] = 'More than one ' . str_replace( '_', ' ', $kind ) . ' id on the page (' . implode( ', ', $ids ) . '): check which one is wanted.';
			}
		}
		foreach ( $scan['loaders'] as $name => $times ) {
			if ( $times > 2 ) { // A snippet names its script twice at most (loader and noscript).
				$out[] = $name . ' is named ' . $times . ' times: the tag is probably loaded twice.';
			}
		}
		$has_gtm    = isset( $kinds['google_tag_manager'] );
		$outside    = array_diff( array_keys( $kinds ), array( 'google_tag_manager' ) );
		$hard_coded = array_filter( array( $scan['loaders']['gtag.js'] ?? 0, $scan['loaders']['fbevents.js'] ?? 0 ) );
		if ( $has_gtm && $hard_coded ) {
			$out[] = 'Tags are written in the page next to the Google Tag Manager container (' . implode( ', ', array_map( static fn( $k ) => str_replace( '_', ' ', $k ), $outside ) ) . '): move them into the container, or they fire twice once they are there too.';
		}
		if ( $kinds && ! $scan['consent']['platforms'] ) {
			$out[] = 'Tracking tags and no consent platform found on the page.';
		}
		if ( ( $has_gtm || isset( $kinds['google_analytics_4'] ) || isset( $kinds['google_ads'] ) ) && ! $scan['consent']['consent_mode_default'] ) {
			$out[] = 'Google tags and no Consent Mode default in the page: it may be set inside the container, check there.';
		}
		$granted = self::granted( (array) ( $scan['consent']['default_values'] ?? array() ) );
		if ( $granted ) {
			$out[] = 'The Consent Mode default already grants ' . implode( ', ', $granted ) . ' before the visitor chooses: for visitors of the European Union the default is denied.';
		}
		foreach ( (array) ( $scan['consent']['regional_defaults'] ?? array() ) as $entry ) {
			$granted = self::granted( (array) $entry['values'] );
			$europe  = array_values( array_filter( (array) $entry['region'], static fn( $code ) => in_array( substr( (string) $code, 0, 2 ), self::EEA, true ) ) );
			if ( $granted && $europe ) {
				$out[] = 'The Consent Mode default for ' . implode( ', ', $europe ) . ' grants ' . implode( ', ', $granted ) . ' before the visitor chooses: in the European Economic Area the default is denied.';
			}
		}
		if ( $scan['held_back']['delayed'] > 0 ) {
			$out[] = $scan['held_back']['delayed'] . ' script(s) are delayed by an optimisation plugin: a tag among them starts late or only after the first interaction.';
		}
		return $out;
	}

	/** Plugins of the site that take part in tracking: folder => role, only the active ones. Pure. */
	public static function plugins( array $active_files ): array {
		$out = array();
		foreach ( $active_files as $file ) {
			$folder = strtok( (string) $file, '/' );
			if ( isset( self::PLUGINS[ $folder ] ) ) {
				$out[ $folder ] = self::PLUGINS[ $folder ];
			}
		}
		return $out;
	}

	/** SQL condition: the column holds tracking code. */
	private static function like( string $column ): string {
		global $wpdb;
		$parts = array();
		foreach ( self::STORED as $needle ) {
			$parts[] = $wpdb->prepare( $column . ' LIKE %s', '%' . $wpdb->esc_like( $needle ) . '%' ); // phpcs:ignore
		}
		return '(' . implode( ' OR ', $parts ) . ')';
	}

	/**
	 * Where tracking code is stored on the site: options, content, meta of the content, files of
	 * the theme, must-use plugins and snippets. Names and places only, never the code.
	 */
	public static function sources(): array {
		global $wpdb;
		$options = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name NOT LIKE '\_transient%' AND option_name NOT LIKE '\_site\_transient%' AND option_name NOT LIKE 'synenia\_%' AND " . self::like( 'option_value' ) . ' LIMIT ' . self::MAX_ROWS ); // phpcs:ignore

		$content = array();
		$rows    = $wpdb->get_results( "SELECT ID, post_type, post_status, post_title FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_status NOT IN ('trash','auto-draft','inherit') AND " . self::like( 'post_content' ) . ' LIMIT ' . self::MAX_ROWS, ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as $row ) {
			$content[] = array(
				'post_id' => (int) $row['ID'],
				'type'    => (string) $row['post_type'],
				'status'  => (string) $row['post_status'],
				'title'   => (string) $row['post_title'],
				'where'   => 'content',
			);
		}
		$rows = $wpdb->get_results( "SELECT p.ID, p.post_type, p.post_status, p.post_title, m.meta_key FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type <> 'revision' AND p.post_status NOT IN ('trash','auto-draft','inherit') AND " . self::like( 'm.meta_value' ) . ' LIMIT ' . self::MAX_ROWS, ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as $row ) {
			$content[] = array(
				'post_id' => (int) $row['ID'],
				'type'    => (string) $row['post_type'],
				'status'  => (string) $row['post_status'],
				'title'   => (string) $row['post_title'],
				'where'   => 'meta ' . $row['meta_key'],
			);
		}

		// The places where code is put by hand first: the parent theme is the largest and the least likely.
		$folders = array_unique( array_filter( array( WP_CONTENT_DIR . '/synenia/snippets', defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : '', get_stylesheet_directory(), get_template_directory() ) ) );
		$files   = array();
		$seen    = 0;
		foreach ( $folders as $folder ) {
			if ( ! is_dir( $folder ) ) {
				continue;
			}
			$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $folder, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $items as $item ) {
				if ( $seen >= self::MAX_FILES ) {
					break 2;
				}
				if ( ! $item->isFile() || ! in_array( strtolower( $item->getExtension() ), array( 'php', 'js', 'html' ), true ) || $item->getSize() > self::MAX_FILE ) {
					continue;
				}
				++$seen;
				$text = (string) file_get_contents( $item->getPathname() ); // phpcs:ignore
				foreach ( self::STORED as $needle ) {
					$at = strpos( $text, $needle );
					if ( false !== $at ) {
						$files[] = array(
							'path'  => ltrim( str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $item->getPathname() ) ), '/' ),
							'line'  => substr_count( $text, "\n", 0, $at ) + 1,
							'found' => $needle,
						);
						break;
					}
				}
			}
		}

		return array(
			'options' => array_values( array_map( 'strval', (array) $options ) ),
			'content' => $content,
			'files'   => $files,
			'files_scanned' => $seen,
		);
	}

	/**
	 * The forms in the elements of an Elementor document: the classic widget of Elementor Pro
	 * ("form") and the form of Elementor v4 ("e-form"), each with its name, what it does after it is
	 * sent and the address it sends the visitor to (only when a redirect action is on). Pure.
	 *
	 * @param array $elements The decoded _elementor_data.
	 * @return array<int, array{kind: string, element_id: string, name: string, actions: string[], redirect: string}>
	 */
	public static function elementor_forms( array $elements ): array {
		$out = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
			$type     = (string) ( $element['elType'] ?? '' );
			$widget   = (string) ( $element['widgetType'] ?? '' );
			if ( 'widget' === $type && 'form' === $widget ) {
				$actions = array_key_exists( 'submit_actions', $settings ) ? array_values( array_map( 'strval', array_filter( (array) $settings['submit_actions'], 'is_scalar' ) ) ) : array( 'email' );
				$out[]   = self::form_point( 'form', $element, (string) self::prop( $settings['form_name'] ?? '' ), $actions, (string) self::prop( $settings['redirect_to'] ?? '' ) );
			} elseif ( 'e-form' === $type || 'e-form' === $widget ) {
				$actions  = array();
				$redirect = '';
				foreach ( (array) self::prop( $settings['actions-after-submit'] ?? array() ) as $action ) {
					$action = self::prop( $action );
					if ( is_string( $action ) && '' !== $action ) {
						$actions[] = $action;
					}
				}
				foreach ( $settings as $key => $value ) {
					if ( 'actions-after-submit' !== $key && false !== strpos( (string) $key, 'redirect' ) && '' === $redirect ) {
						$redirect = self::url_in( $value );
					}
				}
				$out[] = self::form_point( 'e-form', $element, (string) self::prop( $settings['form-name'] ?? '' ), $actions, $redirect );
			}
			if ( is_array( $element['elements'] ?? null ) ) {
				$out = array_merge( $out, self::elementor_forms( $element['elements'] ) );
			}
		}
		return $out;
	}

	private static function form_point( string $kind, array $element, string $name, array $actions, string $redirect ): array {
		$redirects = (bool) array_filter( $actions, static fn( string $a ): bool => false !== strpos( $a, 'redirect' ) );
		return array(
			'kind'       => $kind,
			'element_id' => (string) ( $element['id'] ?? '' ),
			'name'       => mb_substr( $name, 0, 120 ),
			'actions'    => $actions,
			'redirect'   => $redirects ? mb_substr( $redirect, 0, 500 ) : '',
		);
	}

	/** The value of a setting of Elementor v4 ({"$$type": …, "value": …}), or the setting itself. */
	private static function prop( $value ) {
		return is_array( $value ) && array_key_exists( '$$type', $value ) ? ( $value['value'] ?? null ) : $value;
	}

	/** The first address in a setting: a string, or a link of Elementor v4 (destination, url). */
	private static function url_in( $value, int $depth = 0 ): string {
		$value = self::prop( $value );
		if ( is_string( $value ) ) {
			return trim( $value );
		}
		if ( ! is_array( $value ) || $depth > 4 ) {
			return '';
		}
		foreach ( array( 'destination', 'url', 'href' ) as $key ) {
			if ( isset( $value[ $key ] ) ) {
				$url = self::url_in( $value[ $key ], $depth + 1 );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return '';
	}

	/** Where a conversion can happen: forms of the plugins Synenia knows, and the shop. */
	public static function conversion_points(): array {
		global $wpdb;
		$forms = array();
		$rows  = $wpdb->get_results( "SELECT p.ID, p.post_type, p.post_title FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_status = 'publish' AND ( m.meta_value LIKE '%\"widgetType\":\"form\"%' OR m.meta_value LIKE '%\"elType\":\"e-form\"%' OR m.meta_value LIKE '%\"widgetType\":\"e-form\"%' ) LIMIT 20", ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as $row ) {
			$data  = json_decode( (string) get_post_meta( (int) $row['ID'], '_elementor_data', true ), true );
			$found = is_array( $data ) ? self::elementor_forms( $data ) : array();
			$point = array(
				'plugin'  => 'elementor',
				'post_id' => (int) $row['ID'],
				'type'    => (string) $row['post_type'],
				'title'   => (string) $row['post_title'],
				'url'     => in_array( $row['post_type'], array( 'elementor_library' ), true ) ? '' : (string) get_permalink( (int) $row['ID'] ),
			);
			foreach ( $found ?: array( array() ) as $form ) {
				$forms[] = array_merge( $point, $form );
			}
		}
		foreach ( array( 'wpcf7_contact_form' => 'contact-form-7', 'wpforms' => 'wpforms' ) as $type => $plugin ) {
			if ( post_type_exists( $type ) ) {
				foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 20 ) ) as $form ) {
					$forms[] = array(
						'plugin'  => $plugin,
						'post_id' => (int) $form->ID,
						'type'    => $type,
						'title'   => (string) $form->post_title,
						'url'     => '',
					);
				}
			}
		}
		return array(
			'forms'       => $forms,
			'woocommerce' => class_exists( 'WooCommerce' ),
		);
	}
}
