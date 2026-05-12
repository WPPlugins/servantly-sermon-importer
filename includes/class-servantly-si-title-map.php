<?php
/**
 * Optional delimiter-based YouTube title → sermon fields mapping.
 *
 * When enabled, titles are split on a chosen delimiter into a fixed number of
 * segments; each segment maps to sermon_title, scripture, speaker, series, book,
 * or ignore. If the segment count does not match or any segment is empty, the
 * built-in SERVANTLY_SI_Title_Parser is used instead.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Delimiter-based title mapping for imports.
 */
class SERVANTLY_SI_Title_Map {

	/**
	 * Resolve delimiter string from saved options.
	 *
	 * @param array<string, mixed> $opts Plugin options.
	 */
	public static function delimiter_string( array $opts ): string {
		$type = isset( $opts['title_map_delimiter'] ) ? sanitize_key( (string) $opts['title_map_delimiter'] ) : 'pipe';
		switch ( $type ) {
			case 'comma':
				return ',';
			case 'semicolon':
				return ';';
			case 'tab':
				return "\t";
			case 'custom':
				$c = isset( $opts['title_map_custom_delimiter'] ) ? (string) $opts['title_map_custom_delimiter'] : '';
				$c = trim( sanitize_text_field( $c ) );
				return '' !== $c ? $c : '|';
			case 'pipe':
			default:
				return '|';
		}
	}

	/**
	 * Try to parse a title using delimiter mapping.
	 *
	 * @param string               $raw_title Full YouTube title.
	 * @param array<string, mixed> $opts      Plugin options (title_map_* keys).
	 * @return array<string, mixed>|null Same shape as SERVANTLY_SI_Title_Parser::parse(), or null to fall back.
	 */
	public static function try_parse( string $raw_title, array $opts ): ?array {
		if ( empty( $opts['title_map_enabled'] ) || '1' !== (string) $opts['title_map_enabled'] ) {
			return null;
		}

		$n = isset( $opts['title_map_segment_count'] ) ? absint( $opts['title_map_segment_count'] ) : 0;
		if ( $n < 2 || $n > 8 ) {
			return null;
		}

		$slots = $opts['title_map_slots'] ?? array();
		if ( ! is_array( $slots ) || count( $slots ) !== $n ) {
			return null;
		}

		$delim = self::delimiter_string( $opts );
		if ( '' === $delim ) {
			return null;
		}

		$prepared = SERVANTLY_SI_Title_Parser::prepare_title_string( $raw_title );
		$working  = $prepared['working'];

		$parts = explode( $delim, $working );
		if ( count( $parts ) !== $n ) {
			return null;
		}

		foreach ( $parts as $p ) {
			if ( '' === trim( $p ) ) {
				return null;
			}
		}

		$allowed = array( 'ignore', 'sermon_title', 'scripture', 'speaker', 'series', 'book' );

		$result = array(
			'sermon_title' => '',
			'scripture'    => '',
			'book'         => '',
			'speaker'      => '',
			'series'       => '',
			'event_type'   => '',
			'is_event'     => false,
			'hashtags'     => $prepared['hashtags'],
		);

		for ( $i = 0; $i < $n; $i++ ) {
			$field = sanitize_key( (string) ( $slots[ $i ] ?? 'ignore' ) );
			if ( ! in_array( $field, $allowed, true ) || 'ignore' === $field ) {
				continue;
			}
			$val = sanitize_text_field( trim( (string) ( $parts[ $i ] ?? '' ) ) );
			if ( '' === $val ) {
				continue;
			}
			if ( isset( $result[ $field ] ) && '' !== $result[ $field ] ) {
				continue;
			}
			$result[ $field ] = $val;
		}

		if ( '' === $result['sermon_title'] ) {
			return null;
		}

		$event_meta           = SERVANTLY_SI_Title_Parser::event_metadata_for_working( $working );
		$result['is_event']   = $event_meta['is_event'];
		$result['event_type'] = $event_meta['event_type'];

		if ( '' === $result['book'] && '' !== $result['scripture'] ) {
			$result['book'] = SERVANTLY_SI_Title_Parser::book_from_scripture( $result['scripture'] );
		}

		return $result;
	}
}
