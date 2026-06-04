<?php
/**
 * Parses YouTube sermon video titles into structured metadata.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracts sermon title, speaker, scripture, Bible book, series, and event type
 * from a YouTube video title string.
 *
 * Common title formats at CCLA:
 *   "Title" | Book Chapter:Verse | Pastor Name
 *   Title | Book Chapter | Pastor Name
 *   "Title" Book Chapter:Verse | Pastor Name
 *   Title - Series Name | Book Chapter:Verse | Pastor Name
 *
 * The parser strips fields from right-to-left (speaker → scripture → series → title)
 * so each step works on a progressively cleaner string.
 */
class SERVANTLY_SI_Title_Parser {

	/**
	 * Canonical Bible book names, sorted longest-first to avoid partial matches.
	 *
	 * @var string[]
	 */
	private const BIBLE_BOOKS = array(
		'Song of Solomon', // also matched as "Song of Songs" below.
		'Song of Songs',
		'1 Thessalonians',
		'2 Thessalonians',
		'1 Corinthians',
		'2 Corinthians',
		'1 Chronicles',
		'2 Chronicles',
		'Lamentations',
		'Ecclesiastes',
		'Deuteronomy',
		'Revelation',
		'1 Timothy',
		'2 Timothy',
		'Philippians',
		'Colossians',
		'Zechariah',
		'Habakkuk',
		'Zephaniah',
		'1 Samuel',
		'2 Samuel',
		'Nehemiah',
		'Proverbs',
		'Galatians',
		'Ephesians',
		'Philemon',
		'1 Peter',
		'2 Peter',
		'1 Kings',
		'2 Kings',
		'Matthew',
		'Numbers',
		'Genesis',
		'Exodus',
		'Leviticus',
		'Joshua',
		'Judges',
		'Psalms',
		'Psalm',
		'Isaiah',
		'Jeremiah',
		'Ezekiel',
		'Daniel',
		'Obadiah',
		'Malachi',
		'Romans',
		'Hebrews',
		'James',
		'Nahum',
		'Micah',
		'Hosea',
		'Jonah',
		'Haggai',
		'Ruth',
		'Ezra',
		'Esther',
		'Joel',
		'Amos',
		'Acts',
		'John',
		'Luke',
		'Mark',
		'Titus',
		'Jude',
		'1 John',
		'2 John',
		'3 John',
		'Job',
	);

	/**
	 * Event keywords to detect special services (all lowercase).
	 *
	 * @var string[]
	 */
	private const EVENT_KEYWORDS = array(
		"men's breakfast",
		'mens breakfast',
		"women's conference",
		'flourish',
		'memorial service',
		'christmas eve',
		'good friday',
		'easter',
		'passion week',
		'q&a',
		'mission',
		'testimony',
		'worship night',
		'night of worship',
		'brunch',
		'conference',
	);

	/**
	 * Strip emoji, hashtags, and normalize whitespace (same first step as parse()).
	 * Used by the default parser and by optional delimiter-based title mapping.
	 *
	 * @param string $raw_title Original YouTube title.
	 * @return array{working: string, hashtags: string[]}
	 */
	public static function prepare_title_string( string $raw_title ): array {
		// Strip emoji and other Unicode symbol/pictograph characters from the title.
		$clean_title = (string) preg_replace(
			'/[\x{0080}-\x{00BF}'   // Latin-1 control/symbols.
			. '\x{2000}-\x{206F}'   // General punctuation (zero-width spaces etc.).
			. '\x{2190}-\x{21FF}'   // Arrows (↩ ↪ ↺ ↻ ⇒ etc.).
			. '\x{2200}-\x{22FF}'   // Mathematical operators.
			. '\x{2300}-\x{23FF}'   // Miscellaneous Technical (⏰ ⌨ etc.).
			. '\x{2400}-\x{243F}'   // Control Pictures.
			. '\x{2440}-\x{245F}'   // OCR.
			. '\x{2460}-\x{24FF}'   // Enclosed Alphanumerics.
			. '\x{2500}-\x{257F}'   // Box Drawing.
			. '\x{2580}-\x{259F}'   // Block Elements.
			. '\x{25A0}-\x{25FF}'   // Geometric Shapes.
			. '\x{2600}-\x{26FF}'   // Misc Symbols (☀ ❤ ✅ ♥ etc.).
			. '\x{2700}-\x{27BF}'   // Dingbats.
			. '\x{27C0}-\x{27EF}'   // Misc Mathematical Symbols-A.
			. '\x{2900}-\x{297F}'   // Supplemental Arrows-B.
			. '\x{2B00}-\x{2BFF}'   // Misc Symbols and Arrows.
			. '\x{1F300}-\x{1F5FF}' // Misc Symbols & Pictographs.
			. '\x{1F600}-\x{1F64F}' // Emoticons.
			. '\x{1F680}-\x{1F6FF}' // Transport & Map.
			. '\x{1F700}-\x{1F77F}' // Alchemical.
			. '\x{1F780}-\x{1F7FF}' // Geometric Shapes Extended.
			. '\x{1F800}-\x{1F8FF}' // Supplemental Arrows-C.
			. '\x{1F900}-\x{1F9FF}' // Supplemental Symbols & Pictographs.
			. '\x{1FA00}-\x{1FA6F}' // Chess Symbols.
			. '\x{1FA70}-\x{1FAFF}' // Symbols & Pictographs Extended-A.
			. '\x{E0000}-\x{E01FF}' // Tags / variation selectors supplement.
			. '\x{FE00}-\x{FE0F}'   // Variation Selectors.
			. '\x{200B}-\x{200F}'   // Zero-width spaces / directional marks.
			. '\x{200D}'            // Zero-width joiner.
			. '\x{20E3}'            // Combining enclosing keycap.
			. ']+/u',
			'',
			$raw_title
		);

		$hashtags = array();
		$working  = (string) preg_replace_callback(
			'/#([\w]+)/u',
			static function ( array $m ) use ( &$hashtags ): string {
				$hashtags[] = sanitize_text_field( $m[1] );
				return '';
			},
			$clean_title
		);
		$working  = trim( (string) preg_replace( '/\s+/', ' ', $working ) );

		return array(
			'working'  => $working,
			'hashtags' => $hashtags,
		);
	}

	/**
	 * Derive Bible book name from a scripture string (first matching book prefix).
	 *
	 * @param string $scripture Scripture reference text.
	 * @return string Canonical book name or empty.
	 */
	public static function book_from_scripture( string $scripture ): string {
		$scripture = trim( $scripture );
		if ( '' === $scripture ) {
			return '';
		}
		foreach ( self::BIBLE_BOOKS as $book ) {
			if ( stripos( $scripture, $book ) === 0 ) {
				return $book;
			}
		}
		return '';
	}

	/**
	 * Event keyword flags for a normalized title string (after prepare_title_string).
	 *
	 * @param string $working Normalized title.
	 * @return array{is_event: bool, event_type: string}
	 */
	public static function event_metadata_for_working( string $working ): array {
		$title_lower = strtolower( $working );
		foreach ( self::EVENT_KEYWORDS as $keyword ) {
			if ( str_contains( $title_lower, $keyword ) ) {
				return array(
					'is_event'   => true,
					'event_type' => sanitize_text_field( ucwords( $keyword ) ),
				);
			}
		}
		return array(
			'is_event'   => false,
			'event_type' => '',
		);
	}

	/**
	 * Parse a video title into sermon metadata.
	 *
	 * @param string $raw_title The original YouTube video title.
	 * @return array{
	 *   sermon_title: string,
	 *   scripture: string,
	 *   book: string,
	 *   speaker: string,
	 *   series: string,
	 *   event_type: string,
	 *   is_event: bool,
	 * }
	 */
	public function parse( string $raw_title ): array {
		$prepared = self::prepare_title_string( $raw_title );
		$working  = $prepared['working'];

		$result = array(
			'sermon_title' => sanitize_text_field( $raw_title ),
			'scripture'    => '',
			'book'         => '',
			'speaker'      => '',
			'series'       => '',
			'event_type'   => '',
			'is_event'     => false,
			'hashtags'     => $prepared['hashtags'],
		);

		$event_meta           = self::event_metadata_for_working( $working );
		$result['is_event']   = $event_meta['is_event'];
		$result['event_type'] = $event_meta['event_type'];

		// 1. Extract speaker — "| Pastor Name" or trailing "Pastor Name".
		$speaker_patterns = array(
			'/\|\s*Pastor\s+([A-Z][a-z]+(?:\s+[A-Z][a-z]+)?)/u',
			'/\|\s*([A-Z][a-z]+\s+[A-Z][a-z]+)\s*$/u',
			'/Pastor\s+([A-Z][a-z]+(?:\s+[A-Z][a-z]+)?)\s*$/u',
		);
		foreach ( $speaker_patterns as $pattern ) {
			if ( preg_match( $pattern, $working, $matches ) ) {
				$name              = trim( $matches[1] );
				$result['speaker'] = sanitize_text_field(
					stripos( $name, 'pastor' ) === 0 ? $name : 'Pastor ' . $name
				);
				$working           = trim( (string) preg_replace( $pattern, '', $working, 1 ), " \t|" );
				break;
			}
		}

		// 2. Extract scripture reference (e.g. "John 3:16-18", "1 Cor 5:1-5").
		$scripture_pattern = '/([1-3]?\s?[A-Z][a-z]+\.?\s+\d+(?::\d+(?:-\d+)?)?(?:\s*[-&,]\s*\d+(?::\d+(?:-\d+)?)?)?)/u';
		if ( preg_match( $scripture_pattern, $working, $matches ) ) {
			$result['scripture'] = sanitize_text_field( trim( $matches[1] ) );
			$pos                 = strpos( $working, $matches[0] );
			$working             = trim( substr( $working, 0, (int) $pos ), " \t|" );
		}

		// 3. Extract series — a pipe-separated segment that doesn't look like a
		// scripture reference or speaker name, e.g. "Title | Series Name | ...".
		// We look for a trailing pipe-delimited word group after the title portion.
		$pipe_segments = array_map( 'trim', explode( '|', $working ) );
		if ( count( $pipe_segments ) >= 2 ) {
			// The last segment is likely a series if it contains no scripture-like pattern.
			$candidate = end( $pipe_segments );
			if ( ! preg_match( '/\d+:\d+/', $candidate ) && strlen( $candidate ) > 2 ) {
				$result['series'] = sanitize_text_field( trim( $candidate, " \t\"'" ) );
				array_pop( $pipe_segments );
				$working = implode( '|', $pipe_segments );
			}
		}

		// 4. Match Bible book in the working title.
		foreach ( self::BIBLE_BOOKS as $book ) {
			if ( preg_match( '/\b' . preg_quote( $book, '/' ) . '\b/iu', $working ) ) {
				$result['book'] = $book;
				break;
			}
		}

		// Fallback: derive book from the scripture reference.
		if ( '' === $result['book'] && '' !== $result['scripture'] ) {
			$result['book'] = self::book_from_scripture( $result['scripture'] );
		}

		// 5. Clean up sermon title — strip surrounding quotes, pipes, extra whitespace.
		$clean = trim( $working, " \t\"'|" );
		$clean = (string) preg_replace( '/\s+/', ' ', $clean );
		if ( '' !== $clean ) {
			$result['sermon_title'] = sanitize_text_field( $clean );
		}

		return $result;
	}
}
