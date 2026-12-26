<?php
namespace epiphyt\Embed_Privacy\data;

/**
 * Find and replace HTML elements in content without serializing it again.
 * 
 * Content that has been sanitized must stay untouched apart from the
 * replaced elements, so it is never parsed and serialized as a whole.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Embed_Privacy
 * @since	1.14.1
 */
final class HTML_Elements {
	const RAW_TEXT_ELEMENTS = [ 'iframe', 'noembed', 'noframes', 'script', 'style', 'textarea', 'title', 'xmp' ];
	
	const TAG_ATTRIBUTES_PATTERN = '(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+';
	
	const VOID_ELEMENTS = [ 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' ];
	
	/**
	 * Get all elements with given tag names in the order of their appearance.
	 * 
	 * Elements inside comments as well as script, style and textarea elements
	 * are ignored. Script, style and textarea elements themselves are only
	 * returned if they are requested.
	 * 
	 * @param	string		$content Content to search in
	 * @param	string[]	$tag_names List of tag names
	 * @return	array<int, array{html: string, offset: int, start_tag: string, tag: string}> List of elements
	 */
	public static function get( $content, array $tag_names ) {
		$tag_names = \array_filter( \array_map( 'strtolower', $tag_names ), static function( $tag_name ) {
			return (bool) \preg_match( '/^[a-z][a-z0-9-]*$/', $tag_name );
		} );
		
		if ( empty( $tag_names ) ) {
			return [];
		}
		
		$skipped_tag_names = \array_diff( [ 'script', 'style', 'textarea' ], $tag_names );
		// a group that never matches keeps the group numbers stable
		$skipped_tag_pattern = ! empty( $skipped_tag_names ) ? \implode( '|', $skipped_tag_names ) : '(?!)';
		$tag_pattern = '(' . \implode( '|', $tag_names ) . ')(?=[\s\/>])' . self::TAG_ATTRIBUTES_PATTERN . '>';
		$pattern = '/<!--.*?(?:-->|\z)|<(' . $skipped_tag_pattern . ')(?=[\s\/>])' . self::TAG_ATTRIBUTES_PATTERN . '>.*?(?:<\/\1\s*>|\z)|<' . $tag_pattern . '/is';
		
		if ( ! \preg_match_all( $pattern, $content, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE ) ) {
			return [];
		}
		
		$elements = [];
		$raw_text_end = 0;
		
		foreach ( $matches as $match ) {
			// the content of raw text elements cannot contain any other element
			if ( empty( $match[2][0] ) || $match[0][1] < $raw_text_end ) {
				continue;
			}
			
			$tag_name = \strtolower( $match[2][0] );
			$offset = $match[0][1];
			$end = self::get_element_end( $content, $tag_name, $offset + \strlen( $match[0][0] ) );
			$elements[] = [
				'html' => \substr( $content, $offset, $end - $offset ),
				'offset' => $offset,
				'start_tag' => $match[0][0],
				'tag' => $tag_name,
			];
			
			if ( \in_array( $tag_name, self::RAW_TEXT_ELEMENTS, true ) ) {
				$raw_text_end = $end;
			}
		}
		
		return $elements;
	}
	
	/**
	 * Get a DOM element of an element's HTML.
	 * 
	 * Only used to read it; the DOM must never be serialized back to HTML.
	 * To read only its attributes, pass its start tag, which is much faster
	 * for elements with a lot of content.
	 * 
	 * @param	string	$element_html HTML of a single element or its start tag
	 * @param	string	$tag_name Tag name of the element
	 * @return	\DOMElement|null DOM element or null if it could not be parsed
	 */
	public static function get_dom_element( $element_html, $tag_name ) {
		$use_errors = \libxml_use_internal_errors( true );
		$dom = new \DOMDocument();
		$dom->loadHTML(
			'<html><meta charset="utf-8">' . $element_html . '</html>',
			\LIBXML_HTML_NOIMPLIED | \LIBXML_HTML_NODEFDTD
		);
		\libxml_use_internal_errors( $use_errors );
		$element = $dom->getElementsByTagName( $tag_name )->item( 0 );
		
		return $element instanceof \DOMElement ? $element : null;
	}
	
	/**
	 * Get the offset right after the end of an element.
	 * 
	 * @param	string	$content Content the element is part of
	 * @param	string	$tag_name Tag name of the element
	 * @param	int		$start_tag_end Offset right after the element's start tag
	 * @return	int Offset right after the element's end tag
	 */
	private static function get_element_end( $content, $tag_name, $start_tag_end ) {
		$quoted_tag = \preg_quote( $tag_name, '/' );
		
		if ( \in_array( $tag_name, self::VOID_ELEMENTS, true ) ) {
			// include a superfluous end tag, e.g. <embed></embed>
			if ( \preg_match( '/\G\s*<\/' . $quoted_tag . '\s*>/i', $content, $match, 0, $start_tag_end ) ) {
				return $start_tag_end + \strlen( $match[0] );
			}
			
			return $start_tag_end;
		}
		
		// the content of raw text elements cannot contain any other element
		if ( \in_array( $tag_name, self::RAW_TEXT_ELEMENTS, true ) ) {
			if ( \preg_match( '/<\/' . $quoted_tag . '\s*>/i', $content, $match, \PREG_OFFSET_CAPTURE, $start_tag_end ) ) {
				return $match[0][1] + \strlen( $match[0][0] );
			}
			
			return \strlen( $content );
		}
		
		$depth = 1;
		$offset = $start_tag_end;
		$pattern = '/<!--.*?(?:-->|\z)|<(\/?)' . $quoted_tag . '(?=[\s\/>])' . self::TAG_ATTRIBUTES_PATTERN . '>/is';
		
		while ( \preg_match( $pattern, $content, $match, \PREG_OFFSET_CAPTURE, $offset ) ) {
			$offset = $match[0][1] + \strlen( $match[0][0] );
			
			// comment
			if ( ! isset( $match[1] ) || $match[1][1] === -1 ) {
				continue;
			}
			
			$depth += $match[1][0] === '/' ? -1 : 1;
			
			if ( $depth === 0 ) {
				return $offset;
			}
		}
		
		return \strlen( $content );
	}
	
	/**
	 * Get the ranges of all comments as well as script, style and textarea elements.
	 * 
	 * Their content is no markup, so nothing must be replaced inside of them.
	 * 
	 * @since	1.14.3
	 * 
	 * @param	string	$content Content to search in
	 * @return	array<int, array{end: int, start: int}> List of ranges
	 */
	public static function get_skipped_ranges( $content ) {
		$pattern = '/<!--.*?(?:-->|\z)|<(script|style|textarea)(?=[\s\/>])' . self::TAG_ATTRIBUTES_PATTERN . '>.*?(?:<\/\1\s*>|\z)/is';
		
		// treat everything as skipped if the content cannot be parsed
		if ( \preg_match_all( $pattern, $content, $matches, \PREG_OFFSET_CAPTURE ) === false ) {
			return [
				[
					'end' => \strlen( $content ),
					'start' => 0,
				],
			];
		}
		
		return \array_map( static function( $found_range ) {
			return [
				'end' => $found_range[1] + \strlen( $found_range[0] ),
				'start' => $found_range[1],
			];
		}, $matches[0] );
	}
	
	/**
	 * Replace elements in content.
	 * 
	 * Everything apart from the replaced elements stays byte-identical.
	 * 
	 * @param	string	$content Content to replace elements in
	 * @param	array<int, array{html: string, offset: int, replace: string}>	$replacements Elements as returned by get() with their replacement
	 * @return	string Updated content
	 */
	public static function replace( $content, array $replacements ) {
		\usort( $replacements, static function( $replacement_a, $replacement_b ) {
			return $replacement_b['offset'] - $replacement_a['offset'];
		} );
		
		// start from the end to keep the offsets of all previous elements valid
		foreach ( $replacements as $replacement ) {
			$content = \substr_replace( $content, $replacement['replace'], $replacement['offset'], \strlen( $replacement['html'] ) );
		}
		
		return $content;
	}
}
