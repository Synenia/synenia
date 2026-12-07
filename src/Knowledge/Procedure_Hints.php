<?php
/**
 * Which procedure fits what the user asked for (#159). The user does not know the names of the
 * procedures: when the AI passes user_request to synenia/agent-context, Synenia compares it with
 * the phrases a user writes for each procedure (in English and Italian) and, if one fits, tells
 * the AI to name that procedure and ask whether to use it.
 *
 * Deterministic: lower case, no accents, keywords matched at the start of a word ("velocizz"
 * finds "velocizzare", "seo" does not find "museo"). No AI and no call outside the site. The
 * table lives in the Base for the procedures of the Pro too: on a Base site without the add-on
 * they are not in the library, and the suggestion still says that they exist in Synenia Pro.
 */

namespace Synenia\Knowledge;

use Synenia\Kernel\Levels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Procedure_Hints {

	/**
	 * Name => title (used when the library of the site does not have the procedure), what it does
	 * in a few words (for the example sentence) and the phrases of a user, already normalized
	 * (see normalize()). A phrase is found at the start of a word; one that ends with a space must
	 * also end the word ("cart " is not "cartella"). A phrase counts once per request; the
	 * procedure with most phrases wins.
	 */
	const TABLE = array(
		'health-check'           => array(
			'title'   => 'Site health check',
			'pitch'   => 'it checks updates, PHP errors, scheduled tasks, email, caches and the home page in one go and tells you what needs attention',
			'phrases' => array( 'health', 'salute', 'check up', 'checkup', 'stato del sito', 'come sta il sito', 'controllo generale', 'controllo del sito', 'controllo completo', 'controlla il sito', 'controllare il sito', 'verifica il sito', 'verifica del sito', 'check the site', 'site check', 'general check', 'is the site ok', 'il sito e ok', 'tutto a posto', 'tutto ok', 'everything ok', 'everything fine' ),
		),
		'safe-updates'           => array(
			'title'   => 'Safe updates',
			'pitch'   => 'it updates one thing at a time and checks after each step that the site still works',
			'phrases' => array( 'aggiornament', 'aggiorna i plugin', 'aggiorna plugin', 'aggiornare i plugin', 'aggiornare plugin', 'aggiorna wordpress', 'aggiornare wordpress', 'aggiorna il tema', 'aggiorna tutto', 'updates', 'update the plugins', 'update plugins', 'update wordpress', 'update the theme', 'update everything', 'upgrade', 'nuova versione', 'new version' ),
		),
		'security-report'        => array(
			'title'   => 'Security report',
			'pitch'   => 'it reads how the site stands on security and tells you the few things worth doing first, without changing anything',
			'phrases' => array( 'security', 'sicurezza', 'secure', 'hack', 'malware', 'virus', 'firewall', 'wordfence', 'vulnerab', 'brute force', 'attacc', 'attack', 'two factor', 'due fattori', '2fa' ),
		),
		'broken-site'            => array(
			'title'   => 'Site broken or slow',
			'pitch'   => 'it looks for the cause first (error log, recent changes, updates) and proposes one small fix at a time',
			'phrases' => array( 'broken', 'rotto', 'non funziona', 'not working', 'doesn t work', 'does not work', 'pagina bianca', 'schermata bianca', 'white page', 'white screen', 'blank page', 'errore critico', 'critical error', 'fatal', 'error 500', 'errore 500', '500 error', 'internal server error', 'non si apre', 'non carica', 'not loading', 'won t load', 'doesn t load', 'improvvis', 'suddenly', 'crash', 'e caduto', 'e giu ', 'down ', 'offline', 'irraggiungibile', 'unreachable' ),
		),
		'speed-up'               => array(
			'title'   => 'Speed up the site',
			'pitch'   => 'it checks cache, images and scripts in nine steps and gives you a before-and-after report',
			'phrases' => array( 'slow', 'lento', 'lenta', 'lenti', 'lentezza', 'velocizz', 'velocita', 'piu veloce', 'sia veloce', 'non e veloce', 'speed', 'faster', 'pagespeed', 'lighthouse', 'core web vitals', 'gtmetrix', 'cache', 'caching', 'performance', 'prestazion', 'caricamento', 'load time', 'loading time', 'lcp', 'ttfb', 'lazy load', 'minif', 'immagini pesanti', 'heavy images' ),
		),
		'landing-page'           => array(
			'title'   => 'Landing page with Elementor',
			'pitch'   => 'it builds the page with Elementor section by section, in a way you can edit later',
			'phrases' => array( 'landing', 'pagina di atterraggio', 'pagina di vendita', 'sales page' ),
		),
		'build-page'             => array(
			'title'   => 'Build a page with Gutenberg',
			'pitch'   => 'it builds the page with the block editor, so you can change it yourself and it works on computer, tablet and phone',
			'phrases' => array( 'crea una pagina', 'creare una pagina', 'nuova pagina', 'rifai la pagina', 'rifare la pagina', 'create a page', 'build a page', 'new page', 'redo the page', 'gutenberg', 'block editor', 'editor a blocchi' ),
		),
		'delivery-report'        => array(
			'title'   => 'Delivery report',
			'pitch'   => 'it writes a clear report for the client of what was done on the site',
			'phrases' => array( 'report per il cliente', 'report al cliente', 'resoconto', 'riepilogo dei lavori', 'lavori fatti', 'cosa e stato fatto', 'client report', 'report for the client', 'delivery report', 'what was done' ),
		),
		'tracking-gtm'           => array(
			'title'   => 'Tracking with Google Tag Manager',
			'pitch'   => 'it finds the tags already there and brings the tracking together in one Google Tag Manager container',
			'phrases' => array( 'tag manager', 'gtm', 'data layer', 'datalayer', 'tracciament', 'tracking', 'conversioni ', 'conversions' ),
		),
		'tracking-pixelyoursite' => array(
			'title'   => 'Tracking with PixelYourSite',
			'pitch'   => 'it checks the pixels sent through PixelYourSite, finds the doubles, checks consent and sets the events',
			'phrases' => array( 'pixelyoursite', 'meta pixel', 'facebook pixel', 'pixel di meta', 'pixel di facebook', 'tiktok pixel', 'tracciament', 'tracking', 'conversioni ', 'conversions' ),
		),
		'e-commerce'             => array(
			'title'   => 'Shop check',
			'pitch'   => 'it checks pages, payments, shipping, taxes, emails and orders of the WooCommerce shop',
			'phrases' => array( 'woocommerce', 'negozio', 'shop', 'ecommerce', 'e commerce', 'checkout', 'carrello', 'cart ', 'pagament', 'payment', 'spedizion', 'shipping', 'ordini', 'orders', 'coupon' ),
		),
		'cleanup'                => array(
			'title'   => 'Clean up the site',
			'pitch'   => 'it finds unused plugins, themes, database leftovers and media, says what each removal costs and removes one thing at a time with your yes',
			'phrases' => array( 'pulizia', 'pulisci', 'pulire', 'ripul', 'clean', 'unused', 'inutilizzat', 'non usat', 'leftover', 'residui', 'avanzi', 'bloat', 'orphan', 'orfan', 'revisioni ', 'revisions', 'spazio su disco', 'disk space' ),
		),
		'migration'              => array(
			'title'   => 'Migration or change of domain',
			'pitch'   => 'it fixes what still names the old address and lists, in order, the steps to do outside the site',
			'phrases' => array( 'migra', 'trasferi', 'transfer', 'spostare il sito', 'sposta il sito', 'spostato il sito', 'move the site', 'moved the site', 'nuovo hosting', 'cambio hosting', 'cambiare hosting', 'new hosting', 'new host', 'change hosting', 'cambio di dominio', 'cambio dominio', 'cambiare dominio', 'nuovo dominio', 'new domain', 'change of domain', 'change the domain', 'vecchio indirizzo', 'old address', 'vecchio url', 'old url', 'search replace', 'search and replace' ),
		),
		'seo-audit'              => array(
			'title'   => 'SEO audit',
			'pitch'   => 'it checks indexing, titles, descriptions, sitemap, broken links, redirects and structured data without changing anything',
			'phrases' => array( 'seo', 'posizionamento', 'ranking', 'indicizz', 'indexing', 'search console', 'sitemap', 'robots', 'meta description', 'meta descrizion', 'canonical', '404', 'dati strutturati', 'structured data', 'motori di ricerca', 'search engine', 'serp', 'keyword', 'parole chiave', 'su google', 'on google' ),
		),
	);

	/** At most this many procedures are suggested: the best, or two when they tie. */
	const MAX = 2;

	/** Letters with accents and their plain form. */
	const ACCENTS = array(
		'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
		'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
		'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
		'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
		'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
		'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss',
	);

	/** A text as the phrases are written: lower case, no accents, words of a-z and 0-9 split by one space. Pure. */
	public static function normalize( string $text ): string {
		$text = strtr( mb_strtolower( $text, 'UTF-8' ), self::ACCENTS );
		return trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', $text ) );
	}

	/**
	 * The procedures that fit a request: the ones with most phrases found, at most MAX (more that
	 * tie is a request too vague: none). Only among $names, in the order of TABLE. Pure.
	 *
	 * @param string[]|null $names The procedures to consider; null = all of TABLE.
	 * @return string[]
	 */
	public static function match( string $request, ?array $names = null ): array {
		$text = ' ' . self::normalize( $request ) . ' ';
		if ( '  ' === $text ) {
			return array();
		}
		$scores = array();
		foreach ( self::TABLE as $name => $hint ) {
			if ( null !== $names && ! in_array( $name, $names, true ) ) {
				continue;
			}
			$score = 0;
			foreach ( $hint['phrases'] as $phrase ) {
				if ( false !== strpos( $text, ' ' . $phrase ) ) {
					++$score;
				}
			}
			if ( $score > 0 ) {
				$scores[ $name ] = $score;
			}
		}
		if ( array() === $scores ) {
			return array();
		}
		$best = array_keys( $scores, max( $scores ), true );
		return count( $best ) > self::MAX ? array() : $best;
	}

	/**
	 * The suggestion for agent-context, or null. Pure.
	 *
	 * @param string                $request What the user asked for.
	 * @param array<string, string> $listed  The procedures the agent can follow now (Procedures::names()): name => when.
	 * @param string                $level   Level of the site (Levels::site()).
	 * @param array<string, string> $titles  Titles of the library of the site, name => title, for the procedures it has.
	 * @param array                 $table   The levels table (Levels::TABLE).
	 * @return array{name: string, title: string, available: bool, say: string, also?: array}|null
	 */
	public static function suggest( string $request, array $listed, string $level, array $titles = array(), array $table = Levels::TABLE ): ?array {
		// A procedure is suggested when the agent can follow it, or when it is of a level this site does not have.
		$open = array();
		foreach ( array_keys( self::TABLE ) as $name ) {
			if ( isset( $listed[ $name ] ) ) {
				$open[ $name ] = true;
			} elseif ( ! Procedures::allowed_in( $table, $level, $name ) ) {
				$open[ $name ] = false;
			}
		}
		$found = self::match( $request, array_keys( $open ) );
		if ( array() === $found ) {
			return null;
		}
		$items = array();
		foreach ( $found as $name ) {
			$title   = '' !== (string) ( $titles[ $name ] ?? '' ) ? (string) $titles[ $name ] : self::TABLE[ $name ]['title'];
			$items[] = array(
				'name'      => $name,
				'title'     => $title,
				'available' => $open[ $name ],
				'say'       => $open[ $name ] ? self::say( $name, $title ) : self::say_pro( $name, $title ),
			);
		}
		// The one the agent can follow first; a choice is offered only between two it can follow.
		usort( $items, static fn( array $a, array $b ): int => (int) $b['available'] - (int) $a['available'] );
		$first = $items[0];
		if ( isset( $items[1] ) ) {
			if ( $first['available'] && $items[1]['available'] ) {
				$first['say'] .= ' Another Synenia procedure fits as well ("also"): name both and let the user choose.';
			} elseif ( $first['available'] ) {
				$first['say'] .= ' Another one fits too ("also") but is part of Synenia Pro: at most one line about it.';
			}
			$first['also'] = $items[1];
		}
		return $first;
	}

	/** What the AI does with a procedure it can follow. Pure. */
	public static function say( string $name, string $title ): string {
		return 'The request of the user fits the Synenia procedure "' . $title . '" (' . $name . '). Before you start, name it to the user as a procedure of Synenia, say in a few words what it does and ask whether to use it, in the language of the user. For example: "There is a Synenia procedure for this, *' . $title . '*: ' . self::TABLE[ $name ]['pitch'] . '. Shall we use it?" If they say yes, call synenia/get-procedure with name "' . $name . '" and follow its steps. If they say no, do only what they asked.';
	}

	/** What the AI says of a procedure of Synenia Pro on a Base site: one line, without insisting. Pure. */
	public static function say_pro( string $name, string $title ): string {
		return 'The request of the user fits the Synenia procedure "' . $title . '" (' . $name . '), which is part of Synenia Pro; this site has the Base. Tell the user so in one line, without insisting, then do only what they asked.';
	}

	/** The suggestion for this site, or null: none for an empty request. */
	public static function for_request( string $request ): ?array {
		if ( '' === trim( $request ) ) {
			return null;
		}
		$titles = array();
		foreach ( Procedures::library() as $name => $def ) {
			$titles[ $name ] = (string) ( $def['title'] ?? '' );
		}
		return self::suggest( $request, Procedures::names(), Levels::site(), $titles );
	}
}
