<?php
namespace epiphyt\Embed_Privacy\embed;

use epiphyt\Embed_Privacy\data\Providers;
use epiphyt\Embed_Privacy\Embed_Privacy;

/**
 * Embed replacement representation.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Embed_Privacy
 * @since	1.10.0
 */
final class Replacement {
	const RAW_TEXT_ELEMENTS = [ 'iframe', 'noembed', 'noframes', 'script', 'style', 'textarea', 'title', 'xmp' ];
	
	const TAG_ATTRIBUTES_PATTERN = '(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+';
	
	const VOID_ELEMENTS = [ 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' ];
	
	/**
	 * @var		string Original content
	 */
	private $content = '';
	
	/**
	 * @var		\epiphyt\Embed_privacy\embed\Provider|null Current processed provider for this replacement
	 */
	private $provider;
	
	/**
	 * @var		\epiphyt\Embed_privacy\embed\Provider[] List of matching providers for this replacement
	 */
	private $providers = [];
	
	/**
	 * @var		array List of replacements
	 */
	private $replacements = [];
	
	/**
	 * Replacement constructor
	 * 
	 * @param	string	$content Original embedded content
	 * @param	string	$url Embedded content URL
	 */
	public function __construct( $content, $url = '' ) {
		$this->content = $content;
		$this->set_provider( $content, $url );
	}
	
	/**
	 * Get the content with an overlay.
	 * 
	 * @param	array										$attributes Embed attributes
	 * @param	\epiphyt\Embed_Privacy\embed\Provider|null	$provider Embed provider
	 * @return	string Content with embeds replaced by an overlay
	 */
	public function get( array $attributes = [], $provider = null ) {
		/**
		 * Filter the content after it has been replaced with an overlay.
		 * 
		 * @since	1.10.0
		 * 
		 * @param	string	$content Replaced content
		 */
		$content = (string) \apply_filters( 'embed_privacy_overlay_replaced_content', $this->content );
		
		/**
		 * If set to true, unknown providers are not handled via Embed Privacy.
		 * 
		 * @since	1.5.0
		 * 
		 * @param	bool	$ignore_unknown Whether unknown providers should be ignored
		 * @param	string	$content The original content
		 */
		$ignore_unknown_providers = (bool) \apply_filters( 'embed_privacy_ignore_unknown_providers', false, $content );
		
		// we don't need to process an empty content as it never contains an embed
		if ( \trim( $content ) === '' ) {
			return $content;
		}
		
		// get default external content
		// special case for youtube-nocookie.com as it is part of YouTube provider
		if ( ! $ignore_unknown_providers || \str_contains( $content, 'youtube-nocookie.com' ) ) {
			if ( $provider instanceof Provider ) {
				$this->provider = $provider;
				$content = $this->replace( $content, $attributes );
			}
			else {
				foreach ( $this->get_providers() as $provider ) {
					$this->provider = $provider;
					$content = $this->replace( $content, $attributes );
				}
			}
			
			$this->provider = null;
		}
		
		return $content;
	}
	
	/**
	 * Get a DOM element of an element's HTML.
	 * 
	 * Only used to read its attributes; the DOM is never serialized back to HTML.
	 * 
	 * @since	1.14.1
	 * 
	 * @param	string	$html HTML of a single element
	 * @param	string	$tag Tag name of the element
	 * @return	\DOMElement|null DOM element or null if it could not be parsed
	 */
	private static function get_dom_element( $html, $tag ) {
		$dom = new \DOMDocument();
		$dom->loadHTML(
			'<html><meta charset="utf-8">' . $html . '</html>',
			\LIBXML_HTML_NOIMPLIED | \LIBXML_HTML_NODEFDTD
		);
		$element = $dom->getElementsByTagName( $tag )->item( 0 );
		
		return $element instanceof \DOMElement ? $element : null;
	}
	
	/**
	 * Get the offset right after the end of an element.
	 * 
	 * @since	1.14.1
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
	 * Get all elements with given tag names in the order of their appearance.
	 * 
	 * Elements inside comments as well as script, style and textarea elements
	 * are ignored.
	 * 
	 * @since	1.14.1
	 * 
	 * @param	string		$content Content to search in
	 * @param	string[]	$tags List of tag names
	 * @return	array<int, array{html: string, offset: int, tag: string}> List of elements
	 */
	private static function get_elements( $content, array $tags ) {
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
				'tag' => $tag,
			];
		}
		
		return $elements;
	}
	
	/**
	 * Get the (base) host of the current site.
	 * If WordPress is installed on a sub domain, the base domain is returned.
	 * 
	 * @since	1.13.0
	 * 
	 * @return	string The current site host
	 */
	private static function get_host() {
		static $hosts = [];
		$blog_id = \get_current_blog_id();
		
		if ( isset( $hosts[ $blog_id ] ) ) {
			return $hosts[ $blog_id ];
		}
		
		$host = \wp_parse_url( \home_url(), \PHP_URL_HOST );
		
		if ( ! \filter_var( $host, \FILTER_VALIDATE_IP ) ) {
			$host_array = \explode( '.', \str_replace( 'www.', '', $host ) );
			$tld_count = \count( $host_array );
			
			if ( $tld_count >= 3 && \strlen( $host_array[ $tld_count - 2 ] ) === 2 ) {
				$host = \implode( '.', \array_splice( $host_array, $tld_count - 3, 3 ) );
			}
			else if ( $tld_count >= 2 ) {
				$host = \implode( '.', \array_splice( $host_array, $tld_count - 2, $tld_count ) );
			}
		}
		
		$hosts[ $blog_id ] = $host;
		
		return $host;
	}
	
	/**
	 * Get the current provider.
	 * 
	 * @deprecated	1.10.4
	 * 
	 * @return	\epiphyt\Embed_privacy\embed\Provider|null Provider object
	 */
	public function get_provider() {
		\_doing_it_wrong(
			__METHOD__,
			\esc_html__( 'This method is outdated and will be removed in the future.', 'embed-privacy' ),
			'1.10.4'
		);
		
		return $this->provider;
	}
	
	/**
	 * Get all providers to replace an embed of.
	 * 
	 * @return	\epiphyt\Embed_privacy\embed\Provider[] Provider object
	 */
	public function get_providers() {
		return $this->providers;
	}
	
	/**
	 * Replace content with an overlay and print assets.
	 * 
	 * @param	string	$content Content to replace embeds in
	 * @param	array	$attributes Additional attributes
	 * @return	string Replaced content
	 */
	private function replace( $content, array $attributes ) {
		$new_content = $this->replace_content( $content, $attributes );
		
		if ( $new_content !== $content ) {
			Embed_Privacy::get_instance()->has_embed = true;
			Embed_Privacy::get_instance()->frontend->print_assets();
		}
		
		return $new_content;
	}
	
	/**
	 * Replace embedded content with an overlay.
	 * 
	 * @param	string	$content Content to replace embeds in
	 * @param	array	$attributes Additional attributes
	 * @return	string Updated content
	 */
	private function replace_content( $content, array $attributes ) {
		if ( empty( $content ) ) {
			return $content;
		}
		
		if ( ! $this->provider instanceof Provider ) {
			return $content;
		}
		
		/**
		 * Filter whether to ignore this embed.
		 * 
		 * @since	1.9.0
		 * 
		 * @param	bool	$ignore_embed Whether to ignore this embed
		 * @param	string	$content The original content
		 * @param	string	$provider_title Embed provider title
		 * @param	string	$provider_name Embed provider name
		 * @param	array	$attributes Additional attributes
		 */
		$ignore_embed = (bool) \apply_filters( 'embed_privacy_ignore_embed', $this->provider->is_disabled(), $content, $this->provider->get_title(), $this->provider->get_name(), $attributes );
		
		if ( $ignore_embed ) {
			return $content;
		}
		
		$attributes = \wp_parse_args( $attributes, [
			'additional_checks' => [],
			'elements' => [ 'embed', 'iframe', 'object' ],
			'element_attribute' => 'src',
			'height' => 0,
			'ignore_aspect_ratio' => false,
			'is_oembed' => false,
			'regex' => $this->provider->get_pattern( 'extended' ),
			'strip_newlines' => ! \has_blocks( $content ),
			'width' => 0,
		] );
		
		if ( $attributes['is_oembed'] ) {
			return Template::get( $this->provider, $content, $attributes );
		}
		
		// detect domain if WordPress is installed on a sub domain
		$host = self::get_host();
		$replacements = [];
		$skip_until = 0;
		$use_errors = \libxml_use_internal_errors( true );
		
		foreach ( self::get_elements( $content, $attributes['elements'] ) as $item ) {
			// elements inside an already replaced element are part of its overlay
			if ( $item['offset'] < $skip_until ) {
				continue;
			}
			
			$element = self::get_dom_element( $item['html'], $item['tag'] );
			
			if ( ! $element instanceof \DOMElement ) {
				continue;
			}
			
			$element_attribute = $item['tag'] === 'object' ? 'data' : $attributes['element_attribute'];
			
			if ( ! Embed_Privacy::get_instance()->run_checks( $attributes['additional_checks'], $element ) ) {
				continue;
			}
			
			// ignore embeds from the same (sub-)domain
			if ( \preg_match( '/https?:\/\/(.*\.)?' . \preg_quote( $host, '/' ) . '/', $element->getAttribute( $element_attribute ) ) ) {
				continue;
			}
			
			if ( $this->provider->is_unknown() ) {
				$embedded_host = \wp_parse_url( $element->getAttribute( $element_attribute ), \PHP_URL_HOST );
				
				// embeds with relative paths have no host
				// and they are local by definition, so do nothing
				// see https://github.com/epiphyt/embed-privacy/issues/27
				if ( empty( $embedded_host ) ) {
					continue;
				}
				
				$this->provider->set_title( $embedded_host );
				$this->provider->set_name( \sanitize_title( $embedded_host ) );
				
				// check URL for available provider
				foreach ( Providers::get_instance()->get_list() as $provider ) {
					if (
						$provider->is_matching( $element->getAttribute( $element_attribute ) )
						&& empty( $replacements )
					) {
						continue 2;
					}
				}
			}
			else {
				if (
					empty( $attributes['regex'] )
					|| ! \preg_match_all( $this->provider->get_pattern(), $element->getAttribute( $element_attribute ), $matches )
				) {
					continue;
				}
				
				foreach ( $matches[0] as $matched_content ) {
					/**
					 * Filter whether the replacement should take place for given matches.
					 * 
					 * @since	1.10.9
					 * 
					 * @param	bool									$should_replace Whether the replacement should take place
					 * @param	string									$matched_content Actual matched content
					 * @param	\epiphyt\Embed_privacy\embed\Provider	$provider Provider object
					 * @param	string									$content Current content
					 * @param	mixed[]									$attributes Current attributes
					 */
					$should_replace = \apply_filters( 'embed_privacy_should_replace_match', true, $matched_content, $this->provider, $content, $attributes );
					
					if ( ! $should_replace ) {
						continue 2;
					}
				}
			}
			
			/* translators: embed title */
			$attributes['embed_title'] = $element->hasAttribute( 'title' ) ? $element->getAttribute( 'title' ) : '';
			$attributes['embed_url'] = $element->getAttribute( $element_attribute );
			$attributes['height'] = $element->hasAttribute( 'height' ) ? $element->getAttribute( 'height' ) : 0;
			$attributes['width'] = $element->hasAttribute( 'width' ) ? $element->getAttribute( 'width' ) : 0;
			
			$overlay = Template::get( $this->provider, $item['html'], $attributes );
			
			if ( \str_contains( $overlay, 'embed-privacy-container' ) ) {
				$replacements[] = [
					'html' => $item['html'],
					'offset' => $item['offset'],
					'replace' => $overlay,
				];
				$skip_until = $item['offset'] + \strlen( $item['html'] );
			}
			
			// reset embed provider name
			if ( $this->provider->is_unknown() ) {
				$this->provider->set_name( '' );
				$this->provider->set_title( '' );
			}
		}
		
		\libxml_use_internal_errors( $use_errors );
		
		if ( ! empty( $replacements ) ) {
			$this->replacements = \array_merge( $this->replacements, $replacements );
			Embed_Privacy::get_instance()->has_embed = true;
			
			// replace only the embed elements themselves, starting from the end
			// to keep the offsets of all previous elements valid
			// the remaining content must stay byte-identical, since it has
			// already been sanitized and must not be serialized again
			foreach ( \array_reverse( $replacements ) as $replacement ) {
				$content = \substr_replace( $content, $replacement['replace'], $replacement['offset'], \strlen( $replacement['html'] ) );
			}
		}
		
		$i = -1;
		
		// embeds for other elements need to be handled manually
		if (
			empty( $this->replacements )
			&& ! empty( $attributes['regex'] )
			&& ! $this->provider->is_unknown()
			&& ! $this->provider->is_disabled()
			&& \preg_match_all( $attributes['regex'], $content, $matches ) >= 1
		) {
			$ignored_attributes = [
				'data-*',
				'href',
			];
			
			/**
			 * Filter ignored attributes for matches.
			 * 
			 * You can use * as a wildcard, e.g. data-*
			 * 
			 * @since	1.10.11
			 * 
			 * @param	string[]								$ignored_attributes Current list of ignored attributes
			 * @param	string[]								$matches List of matched content
			 * @param	\epiphyt\Embed_privacy\embed\Provider	$provider Current provider
			 */
			$ignored_attributes = (array) \apply_filters( 'embed_privacy_ignored_match_attributes', $ignored_attributes, $matches[0], $this->provider );
			
			$ignored_attributes = \implode( '|', \array_map( static function( $item ) {
				return \preg_quote( \trim( $item ), '/' );
			}, $ignored_attributes ) );
			// allow wildcard
			$ignored_attributes = \str_replace( '\*', '(.*)', $ignored_attributes );
			
			foreach ( $matches[0] as $matched_content ) {
				++$i;
				
				if ( \str_contains( $matched_content, 'embed-privacy-' ) ) {
					continue;
				}
				
				if ( isset( $matches['original_pattern'] ) ) {
					if ( empty( $matches['original_pattern'][ $i ] ) ) {
						continue;
					}
					
					// the original pattern must not be inside a href attribute
					if ( \preg_match( '/(' . $ignored_attributes . ')="([^"]*)' . \preg_quote( $matches['original_pattern'][ $i ], '/' ) . '/', $matched_content ) ) {
						continue;
					}
				}
				
				// if the content contains an embed wrapper class, that means that the
				// embed is broken
				if (
					$this->provider->is_system()
					&& \str_contains( $matched_content, 'class="wp-block-embed__wrapper' )
				) {
					return $content;
				}
				
				/**
				 * Filter whether the replacement should take place for given matches.
				 * 
				 * @since	1.10.9
				 * 
				 * @param	bool									$should_replace Whether the replacement should take place
				 * @param	string									$matched_content Actual matched content
				 * @param	\epiphyt\Embed_privacy\embed\Provider	$provider Provider object
				 * @param	string									$content Current content
				 * @param	mixed[]									$attributes Current attributes
				 */
				$should_replace = \apply_filters( 'embed_privacy_should_replace_match', true, $matched_content, $this->provider, $content, $attributes );
				
				if ( $should_replace ) {
					$content = \str_replace(
						$matched_content,
						Template::get(
							$this->provider,
							$matched_content,
							$attributes
						),
						$content
					);
				}
			}
		}
		
		return $content;
	}
	
	/**
	 * Set the provider for this overlay.
	 * 
	 * @param	string	$content Content to get the provider from
	 * @param	string	$url URL to the embedded content
	 */
	private function set_provider( $content, $url = '' ) {
		$cached_matches = Providers::get_instance()->get_content_matches( $content );
		$current_provider = null;
		$providers = Providers::get_instance()->get_list();
		
		if ( $cached_matches !== false && $cached_matches !== 'none' ) {
			foreach ( $cached_matches as $matched_provider ) {
				foreach ( $providers as $provider ) {
					if ( $provider->get_name() !== $matched_provider ) {
						continue;
					}
					
					$current_provider = $provider;
					
					/**
					 * Filter the overlay provider.
					 * 
					 * @since	1.10.0
					 * 
					 * @param	\epiphyt\Embed_Privacy\embed\Provider	$provider Current provider
					 * @param	string									$content Content to get the provider from
					 * @param	string									$url URL to the embedded content
					 */
					$this->providers[] = \apply_filters( 'embed_privacy_overlay_provider', $provider, $content, $url );
					
					continue 2;
				}
			}
		}
		else if ( $cached_matches !== 'none' ) {
			foreach ( $providers as $provider ) {
				if (
					! $provider->is_matching( $content, $provider->get_pattern( 'extended' ) )
					&& ( empty( $url ) || ! $provider->is_matching( $url ) )
				) {
					continue;
				}
				
				$current_provider = $provider;
				
				Providers::get_instance()->add_match( $content, $provider->get_name() );
				
				/**
				 * Filter the overlay provider.
				 * 
				 * @since	1.10.0
				 * 
				 * @param	\epiphyt\Embed_Privacy\embed\Provider	$provider Current provider
				 * @param	string									$content Content to get the provider from
				 * @param	string									$url URL to the embedded content
				 */
				$this->providers[] = \apply_filters( 'embed_privacy_overlay_provider', $provider, $content, $url );
			}
			
			if ( $current_provider === null ) {
				Providers::get_instance()->add_match( $content, '' );
			}
		}
		
		// support unknown oEmbed provider
		// see https://github.com/epiphyt/embed-privacy/issues/89
		if ( $current_provider === null && ! empty( $url ) ) {
			$parsed_url = \wp_parse_url( $url );
			$provider = isset( $parsed_url['host'] ) ? $parsed_url['host'] : '';
			$current_provider = new Provider();
			$current_provider->set_name( $provider );
			$current_provider->set_title( $provider );
		}
		
		// unknown embeds
		if ( $current_provider === null ) {
			$current_provider = new Provider();
			$current_provider->set_pattern( \preg_quote( $url, '/' ) );
		}
		
		/**
		 * This filter is documented in inc/embed/class-replacement.php.
		 */
		$this->providers[] = \apply_filters( 'embed_privacy_overlay_provider', $current_provider, $content, $url );
	}
}
