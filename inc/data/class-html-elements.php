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
	 * are ignored.
	 * 
	 * @param	string		$content Content to search in
	 * @param	string[]	$tags List of tag names
	 * @return	array<int, array{html: string, offset: int, start_tag: string, tag: string}> List of elements
	 */
	public static function get( $content, array $tags ) {
		$tags = \array_filter( \array_map( 'strtolower', $tags ), static function( $tag ) {
			return (bool) \preg_match( '/^[a-z][a-z0-9-]*$/', $tag );
		} );
		
		if ( empty( $tags ) ) {
			return [];
		}
		
		$tag_pattern = '(' . \implode( '|', $tags ) . ')(?=[\s\/>])' . self::TAG_ATTRIBUTES_PATTERN . '>';
		$pattern = '/<!--.*?(?:-->|\z)|<(script|style|textarea)(?=[\s\/>])' . self::TAG_ATTRIBUTES_PATTERN . '>.*?(?:<\/\1\s*>|\z)|<' . $tag_pattern . '/is';
		
		if ( ! \preg_match_all( $pattern, $content, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE ) ) {
			return [];
		}
		
		$elements = [];
		
		foreach ( $matches as $match ) {
			if ( empty( $match[2][0] ) ) {
				continue;
			}
			
			$tag = \strtolower( $match[2][0] );
			$offset = $match[0][1];
			$end = self::get_element_end( $content, $tag, $offset + \strlen( $match[0][0] ) );
			$elements[] = [
				'html' => \substr( $content, $offset, $end - $offset ),
				'offset' => $offset,
				'start_tag' => $match[0][0],
				'tag' => $tag,
			];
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
	 * @param	string	$html HTML of a single element or its start tag
	 * @param	string	$tag Tag name of the element
	 * @return	\DOMElement|null DOM element or null if it could not be parsed
	 */
	public static function get_dom_element( $html, $tag ) {
		$use_errors = \libxml_use_internal_errors( true );
		$dom = new \DOMDocument();
		$dom->loadHTML(
			'<html><meta charset="utf-8">' . $html . '</html>',
			\LIBXML_HTML_NOIMPLIED | \LIBXML_HTML_NODEFDTD
		);
		\libxml_use_internal_errors( $use_errors );
		$element = $dom->getElementsByTagName( $tag )->item( 0 );
		
		return $element instanceof \DOMElement ? $element : null;
	}
	
	/**
	 * Get the offset right after the end of an element.
	 * 
	 * @param	string	$content Content the element is part of
	 * @param	string	$tag Tag name of the element
	 * @param	int		$offset Offset right after the element's start tag
	 * @return	int Offset right after the element's end tag
	 */
	private static function get_element_end( $content, $tag, $offset ) {
		$quoted_tag = \preg_quote( $tag, '/' );
		
		if ( \in_array( $tag, self::VOID_ELEMENTS, true ) ) {
			// include a superfluous end tag, e.g. <embed></embed>
			if ( \preg_match( '/\G\s*<\/' . $quoted_tag . '\s*>/i', $content, $match, 0, $offset ) ) {
				return $offset + \strlen( $match[0] );
			}
			
			return $offset;
		}
		
		// the content of raw text elements cannot contain any other element
		if ( \in_array( $tag, self::RAW_TEXT_ELEMENTS, true ) ) {
			if ( \preg_match( '/<\/' . $quoted_tag . '\s*>/i', $content, $match, \PREG_OFFSET_CAPTURE, $offset ) ) {
				return $match[0][1] + \strlen( $match[0][0] );
			}
			
			return \strlen( $content );
		}
		
		$depth = 1;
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
	 * Replace elements in content.
	 * 
	 * Everything apart from the replaced elements stays byte-identical.
	 * 
	 * @param	string	$content Content to replace elements in
	 * @param	array<int, array{html: string, offset: int, replace: string}>	$replacements Elements as returned by get() with their replacement
	 * @return	string Updated content
	 */
	public static function replace( $content, array $replacements ) {
		\usort( $replacements, static function( $a, $b ) {
			return $b['offset'] - $a['offset'];
		} );
		
		// start from the end to keep the offsets of all previous elements valid
		foreach ( $replacements as $replacement ) {
			$content = \substr_replace( $content, $replacement['replace'], $replacement['offset'], \strlen( $replacement['html'] ) );
		}
		
		return $content;
	}
}
