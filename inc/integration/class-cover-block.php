<?php
namespace epiphyt\Embed_Privacy\integration;

use epiphyt\Embed_Privacy\data\HTML_Elements;

/**
 * Cover Block integration for Embed Privacy.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Embed_Privacy
 * @since	1.13.0
 */
final class Cover_Block {
	/**
	 * Initialize functionality.
	 */
	public static function init() {
		\add_filter( 'the_content', [ self::class, 'replace_background_dim' ], 1000 );
	}
	
	/**
	 * Get the first element with a specific class.
	 * 
	 * @param	array<int, array{html: string, offset: int, start_tag: string, tag: string}>	$found_elements Elements as returned by HTML_Elements::get()
	 * @param	string	$class_name Class name
	 * @param	int		$start_offset Offset to start searching from
	 * @param	int		$end_offset Offset to stop searching at
	 * @return	array{html: string, offset: int, start_tag: string, tag: string}|null The element or null
	 */
	private static function get_first_element_by_class( array $found_elements, $class_name, $start_offset = 0, $end_offset = \PHP_INT_MAX ) {
		foreach ( $found_elements as $found_element ) {
			if ( $found_element['offset'] < $start_offset ) {
				continue;
			}
			
			if ( $found_element['offset'] >= $end_offset ) {
				return null;
			}
			
			if ( self::has_class( $found_element, $class_name ) ) {
				return $found_element;
			}
		}
		
		return null;
	}
	
	/**
	 * Check whether an element has a specific class.
	 * 
	 * @param	array{html: string, offset: int, start_tag: string, tag: string}	$found_element Element as returned by HTML_Elements::get()
	 * @param	string	$class_name Class name
	 * @return	bool Whether the element has the class
	 */
	private static function has_class( array $found_element, $class_name ) {
		if ( ! \str_contains( $found_element['start_tag'], $class_name ) ) {
			return false;
		}
		
		$dom_element = HTML_Elements::get_dom_element( $found_element['start_tag'], $found_element['tag'] );
		
		if ( ! $dom_element instanceof \DOMElement ) {
			return false;
		}
		
		$classes = \preg_split( '/\s+/', \trim( $dom_element->getAttribute( 'class' ) ) );
		
		return \in_array( $class_name, $classes, true );
	}
	
	/**
	 * Check whether markup between the start tag of a parent element and an
	 * element closes all elements it opens, which makes the element a direct
	 * child of the parent element.
	 * 
	 * @param	string	$preceding_markup Markup between the parent's start tag and the element
	 * @return	bool Whether the element is a direct child
	 */
	private static function is_direct_child( $preceding_markup ) {
		$depth = 0;
		\preg_match_all(
			'/<!--.*?(?:-->|\z)|<(\/?)([a-z][a-z0-9-]*)(?=[\s\/>])' . HTML_Elements::TAG_ATTRIBUTES_PATTERN . '>/is',
			$preceding_markup,
			$matches,
			\PREG_SET_ORDER
		);
		
		foreach ( $matches as $match ) {
			// comment
			if ( empty( $match[2] ) ) {
				continue;
			}
			
			if ( $match[1] === '/' ) {
				--$depth;
			}
			else if (
				! \in_array( \strtolower( $match[2] ), HTML_Elements::VOID_ELEMENTS, true )
				&& \substr( $match[0], -2 ) !== '/>'
			) {
				++$depth;
			}
		}
		
		return $depth === 0;
	}
	
	/**
	 * Replace the background dimming element within cover blocks.
	 * 
	 * That makes the overlay content accessible to allow interaction
	 * while preservice the dimming functionality.
	 * 
	 * @param	string	$content Post/page content
	 * @return	string Updated content
	 */
	public static function replace_background_dim( $content ) {
		if (
			! \str_contains( $content, 'embed-privacy-container' )
			|| ! \str_contains( $content, 'wp-block-cover' )
			|| ! \str_contains( $content, 'wp-block-cover__embed-background' )
		) {
			return $content;
		}
		
		$elements = HTML_Elements::get( $content, [ 'article', 'aside', 'div', 'figure', 'footer', 'header', 'main', 'section', 'span' ] );
		$replacements = [];
		
		foreach ( $elements as $cover ) {
			if ( ! self::has_class( $cover, 'wp-block-cover' ) ) {
				continue;
			}
			
			$cover_end = $cover['offset'] + \strlen( $cover['html'] );
			$embed_background = self::get_first_element_by_class( $elements, 'wp-block-cover__embed-background', $cover['offset'] + 1, $cover_end );
			$inner_offset = $cover['offset'] + \strlen( $cover['start_tag'] );
			
			// only process covers with the embed background as a direct child
			if (
				! $embed_background
				|| ! self::is_direct_child( \substr( $content, $inner_offset, $embed_background['offset'] - $inner_offset ) )
			) {
				continue;
			}
			
			$dim = self::get_first_element_by_class( $elements, 'wp-block-cover__background', $cover['offset'] + 1, $cover_end );
			$container = self::get_first_element_by_class( $elements, 'embed-privacy-container', $cover['offset'] + 1, $cover_end );
			
			if ( ! $dim || ! $container ) {
				continue;
			}
			
			$container_end = $container['offset'] + \strlen( $container['html'] );
			$overlay = self::get_first_element_by_class( $elements, 'embed-privacy-overlay', $container['offset'] + 1, $container_end );
			
			// move the dim right before the overlay so the overlay paints on top of it
			if ( $overlay ) {
				$target_offset = $overlay['offset'];
			}
			else {
				$target_offset = $container_end;
				
				if ( \preg_match( '/<\/' . \preg_quote( $container['tag'], '/' ) . '\s*>\z/i', $container['html'], $matches ) ) {
					$target_offset -= \strlen( $matches[0] );
				}
			}
			
			$dim_end = $dim['offset'] + \strlen( $dim['html'] );
			
			// the dim cannot be moved inside itself
			if ( $target_offset > $dim['offset'] && $target_offset < $dim_end ) {
				continue;
			}
			
			$replacements[] = [
				'html' => $dim['html'],
				'offset' => $dim['offset'],
				'replace' => '',
			];
			$replacements[] = [
				'html' => '',
				'offset' => $target_offset,
				'replace' => $dim['html'],
			];
		}
		
		return HTML_Elements::replace( $content, $replacements );
	}
}
