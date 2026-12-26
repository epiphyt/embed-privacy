<?php
namespace epiphyt\Embed_Privacy\integration;

use epiphyt\Embed_Privacy\data\HTML_Elements;
use epiphyt\Embed_Privacy\handler\Shortcode;

/**
 * Twitter/X integration for Embed Privacy.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Embed_Privacy
 * @since	1.10.5
 */
class X {
	/**
	 * Initialize functionality.
	 */
	public static function init() {
		\add_filter( 'embed_privacy_custom_oembed_replacement', [ self::class, 'set_local_tweet' ], 10, 3 );
	}
	
	/**
	 * Get the direct child nodes of an element by its inner HTML.
	 * 
	 * @param	string	$inner_html Inner HTML of an element
	 * @return	array<int, array{html: string, start_tag: string, tag: string, type: string}> List of child nodes of type element, text or other
	 */
	private static function get_child_nodes( $inner_html ) {
		$child_nodes = [];
		$depth = 0;
		$position = 0;
		$element_start = 0;
		$element_start_tag = '';
		$element_tag_name = '';
		\preg_match_all(
			'/<!--.*?(?:-->|\z)|<(\/?)([a-z][a-z0-9-]*)(?=[\s\/>])' . HTML_Elements::TAG_ATTRIBUTES_PATTERN . '>/is',
			$inner_html,
			$matches,
			\PREG_SET_ORDER | \PREG_OFFSET_CAPTURE
		);
		
		foreach ( $matches as $match ) {
			$token_start = $match[0][1];
			$token_end = $token_start + \strlen( $match[0][0] );
			$is_comment = ! isset( $match[2] ) || $match[2][1] === -1;
			$is_end_tag = ! $is_comment && $match[1][0] === '/';
			$tag_name = $is_comment ? '' : \strtolower( $match[2][0] );
			$is_void = ! $is_comment
				&& (
					\in_array( $tag_name, HTML_Elements::VOID_ELEMENTS, true )
					|| \substr( $match[0][0], -2 ) === '/>'
				);
				
			if ( $depth > 0 ) {
				if ( $is_comment ) {
					continue;
				}
				
				if ( $is_end_tag ) {
					--$depth;
				}
				else if ( ! $is_void ) {
					++$depth;
				}
				
				if ( $depth === 0 ) {
					$child_nodes[] = [
						'html' => \substr( $inner_html, $element_start, $token_end - $element_start ),
						'start_tag' => $element_start_tag,
						'tag' => $element_tag_name,
						'type' => 'element',
					];
					$position = $token_end;
				}
				
				continue;
			}
			
			if ( $token_start > $position ) {
				$child_nodes[] = [
					'html' => \substr( $inner_html, $position, $token_start - $position ),
					'start_tag' => '',
					'tag' => '',
					'type' => 'text',
				];
			}
			
			$position = $token_end;
			
			if ( $is_comment || $is_end_tag ) {
				$child_nodes[] = [
					'html' => $match[0][0],
					'start_tag' => '',
					'tag' => $tag_name,
					'type' => 'other',
				];
				
				continue;
			}
			
			if ( $is_void ) {
				$child_nodes[] = [
					'html' => $match[0][0],
					'start_tag' => $match[0][0],
					'tag' => $tag_name,
					'type' => 'element',
				];
				
				continue;
			}
			
			$depth = 1;
			$element_start = $token_start;
			$element_start_tag = $match[0][0];
			$element_tag_name = $tag_name;
		}
		
		if ( $depth > 0 ) {
			$child_nodes[] = [
				'html' => \substr( $inner_html, $element_start ),
				'start_tag' => $element_start_tag,
				'tag' => $element_tag_name,
				'type' => 'element',
			];
		}
		else if ( $position < \strlen( $inner_html ) ) {
			$child_nodes[] = [
				'html' => \substr( $inner_html, $position ),
				'start_tag' => '',
				'tag' => '',
				'type' => 'text',
			];
		}
		
		return $child_nodes;
	}
	
	/**
	 * Get the local version of a tweet's blockquote.
	 * 
	 * The author text and the status link are moved into a meta cite,
	 * everything else stays byte-identical.
	 * 
	 * @param	array{html: string, offset: int, start_tag: string, tag: string}	$blockquote Blockquote as returned by HTML_Elements::get()
	 * @return	string Local blockquote
	 */
	private static function get_local_blockquote( array $blockquote ) {
		$inner_html = (string) \substr( $blockquote['html'], \strlen( $blockquote['start_tag'] ) );
		$end_tag = '';
		
		if ( \preg_match( '/<\/blockquote\s*>\z/i', $inner_html, $matches ) ) {
			$end_tag = $matches[0];
			$inner_html = (string) \substr( $inner_html, 0, -\strlen( $end_tag ) );
		}
		
		$child_nodes = self::get_child_nodes( $inner_html );
		$has_author = false;
		
		foreach ( $child_nodes as $child_node ) {
			if ( $child_node['type'] === 'text' && \trim( $child_node['html'] ) !== '' ) {
				$has_author = true;
				break;
			}
		}
		
		$author_markup = '';
		$kept_markup = '';
		$link_markup = '';
		
		foreach ( $child_nodes as $child_node ) {
			// the text node represents the author name
			if ( $child_node['type'] === 'text' && \trim( $child_node['html'] ) !== '' ) {
				$author_markup .= '<span class="embed-privacy-author-meta">' . $child_node['html'] . '</span>';
				
				continue;
			}
			
			if (
				$child_node['type'] === 'element'
				&& $child_node['tag'] === 'a'
				&& self::is_status_link( $child_node['start_tag'] )
			) {
				// without author, the link stays in place
				if ( $has_author ) {
					$link_markup .= self::get_localized_status_link( $child_node );
				}
				else {
					$kept_markup .= self::get_localized_status_link( $child_node );
				}
				
				continue;
			}
			
			$kept_markup .= $child_node['html'];
		}
		
		if ( $author_markup !== '' ) {
			$kept_markup .= '<cite class="embed-privacy-tweet-meta">' . $author_markup . $link_markup . '</cite>';
		}
		
		return $blockquote['start_tag'] . $kept_markup . $end_tag;
	}
	
	/**
	 * Transform a tweet into a local one.
	 * 
	 * @param	string	$html Embed code
	 * @return	string Local embed
	 */
	public static function get_local_tweet( $html ) {
		$replacements = [];
		
		foreach ( HTML_Elements::get( $html, [ 'script' ] ) as $script ) {
			$replacements[] = $script + [ 'replace' => '' ];
		}
		
		$tweet_html = HTML_Elements::replace( $html, $replacements );
		$replacements = [];
		$skip_until = 0;
		
		foreach ( HTML_Elements::get( $tweet_html, [ 'blockquote' ] ) as $blockquote ) {
			if ( $blockquote['offset'] < $skip_until ) {
				continue;
			}
			
			$replacements[] = $blockquote + [ 'replace' => self::get_local_blockquote( $blockquote ) ];
			$skip_until = $blockquote['offset'] + \strlen( $blockquote['html'] );
		}
		
		$tweet_html = HTML_Elements::replace( $tweet_html, $replacements );
		
		return '<div class="embed-privacy-local-tweet">' . Shortcode::escape_brackets( $tweet_html ) . '</div>';
	}
	
	/**
	 * Get a status link with its date localized.
	 * 
	 * @param	array{html: string, start_tag: string, tag: string, type: string}	$link_node Link node as returned by get_child_nodes()
	 * @return	string Link markup
	 */
	private static function get_localized_status_link( array $link_node ) {
		$link_element = HTML_Elements::get_dom_element( $link_node['html'], 'a' );
		
		if ( ! $link_element instanceof \DOMElement ) {
			return $link_node['html'];
		}
		
		$l10n_date = \wp_date( \get_option( 'date_format' ), \strtotime( $link_element->textContent ) );
		
		if ( ! \is_string( $l10n_date ) ) {
			return $link_node['html'];
		}
		
		return $link_node['start_tag'] . \htmlspecialchars( $l10n_date, \ENT_QUOTES, 'UTF-8' ) . '</a>';
	}
	
	/**
	 * Check whether a link is a link to a tweet.
	 * 
	 * @param	string	$link_start_tag Start tag of the link
	 * @return	bool Whether the link is a link to a tweet
	 */
	private static function is_status_link( $link_start_tag ) {
		$link_element = HTML_Elements::get_dom_element( $link_start_tag, 'a' );
		
		if ( ! $link_element instanceof \DOMElement ) {
			return false;
		}
		
		$link_url = $link_element->getAttribute( 'href' );
		
		return \preg_match( '/https?:\/\/twitter.com\/([^\/]+)\/status\/(\d+)/', $link_url )
			|| \preg_match( '/https?:\/\/x.com\/([^\/]+)\/status\/(\d+)/', $link_url );
	}
	
	/**
	 * Set local tweets.
	 * 
	 * @param	string									$custom_replacement Current custom replacement
	 * @param	string									$content The original content
	 * @param	\epiphyt\Embed_privacy\embed\Provider	$provider Current provider
	 * @return	string Original replacement or local tweet
	 */
	public static function set_local_tweet( $custom_replacement, $content, $provider ) {
		if ( $provider->is( 'x' ) && \get_option( 'embed_privacy_local_tweets' ) ) {
			return self::get_local_tweet( $content );
		}
		
		return $custom_replacement;
	}
}
