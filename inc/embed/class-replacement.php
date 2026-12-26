<?php
namespace epiphyt\Embed_Privacy\embed;

use epiphyt\Embed_Privacy\data\HTML_Elements;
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
	 * Get the HTML of an embed found in the content to store in its overlay.
	 * 
	 * @since	1.14.3
	 * 
	 * @param	string	$html Embed HTML
	 * @param	array	$attributes Embed attributes
	 * @return	string Filtered embed HTML
	 */
	private function get_embed_html( $html, array $attributes ) {
		/**
		 * Filter the HTML of an embed found in the content before it is stored in its overlay.
		 * 
		 * @since	1.14.3
		 * 
		 * @param	string									$html Embed HTML
		 * @param	\epiphyt\Embed_privacy\embed\Provider	$provider Provider object
		 * @param	mixed[]									$attributes Current attributes
		 */
		return (string) \apply_filters( 'embed_privacy_overlay_embed_html', $html, $this->provider, $attributes );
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
	 * Get all matches of a regular expression in content.
	 * 
	 * Matches that start or end inside a comment or a script, style or textarea
	 * element are ignored, since replacing them would break out of it.
	 * 
	 * @since	1.14.3
	 * 
	 * @param	string	$regex Regular expression
	 * @param	string	$content Content to search in
	 * @return	array<int, array{html: string, offset: int, original_pattern: string|null}> List of matches
	 */
	private static function get_matches( $regex, $content ) {
		$matches = [];
		$offset = 0;
		$ranges = HTML_Elements::get_skipped_ranges( $content );
		
		while (
			$offset <= \strlen( $content )
			&& \preg_match( $regex, $content, $match, \PREG_OFFSET_CAPTURE, $offset )
		) {
			list( $html, $start ) = $match[0];
			$end = $start + \strlen( $html );
			// always move forward, even for an empty match
			$offset = \max( $end, $start + 1 );
			
			foreach ( $ranges as $range ) {
				if ( $start > $range['start'] && $start < $range['end'] ) {
					$offset = $range['end'];
					
					continue 2;
				}
				
				// there may be another match before or after the range
				if ( $end > $range['start'] && $end < $range['end'] ) {
					$offset = $start + 1;
					
					continue 2;
				}
			}
			
			$matches[] = [
				'html' => $html,
				'offset' => $start,
				'original_pattern' => isset( $match['original_pattern'] ) ? $match['original_pattern'][0] : null,
			];
		}
		
		return $matches;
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
	 * Check whether a URL points to the current site or one of its sub domains.
	 * 
	 * Only the host of the URL is compared, so the site's host anywhere else
	 * in the URL, e.g. in a query argument, does not count.
	 * 
	 * @since	1.14.1
	 * 
	 * @param	string	$url URL to check
	 * @return	bool Whether the URL points to the current site
	 */
	public static function is_local_url( $url ) {
		$url_host = \wp_parse_url( (string) $url, \PHP_URL_HOST );
		
		if ( empty( $url_host ) || ! \is_string( $url_host ) ) {
			return false;
		}
		
		$url_host = \strtolower( \rtrim( $url_host, '.' ) );
		$site_host = \strtolower( self::get_host() );
		
		return $url_host === $site_host || \str_ends_with( $url_host, '.' . $site_host );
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
		
		$replacements = [];
		$skip_until = 0;
		
		foreach ( HTML_Elements::get( $content, $attributes['elements'] ) as $item ) {
			// elements inside an already replaced element are part of its overlay
			if ( $item['offset'] < $skip_until ) {
				continue;
			}
			
			$element = HTML_Elements::get_dom_element( $item['start_tag'], $item['tag'] );
			
			if ( ! $element instanceof \DOMElement ) {
				continue;
			}
			
			$element_attribute = $item['tag'] === 'object' ? 'data' : $attributes['element_attribute'];
			
			if ( ! Embed_Privacy::get_instance()->run_checks( $attributes['additional_checks'], $element ) ) {
				continue;
			}
			
			// ignore embeds from the same (sub-)domain
			if ( self::is_local_url( $element->getAttribute( $element_attribute ) ) ) {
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
			
			$overlay = Template::get( $this->provider, $this->get_embed_html( $item['html'], $attributes ), $attributes );
			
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
		
		if ( ! empty( $replacements ) ) {
			$this->replacements = \array_merge( $this->replacements, $replacements );
			Embed_Privacy::get_instance()->has_embed = true;
			$content = HTML_Elements::replace( $content, $replacements );
		}
		
		// embeds for other elements need to be handled manually
		if (
			empty( $this->replacements )
			&& ! empty( $attributes['regex'] )
			&& ! $this->provider->is_unknown()
			&& ! $this->provider->is_disabled()
		) {
			$matches = self::get_matches( $attributes['regex'], $content );
			
			if ( empty( $matches ) ) {
				return $content;
			}
			
			$replacements = [];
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
			$ignored_attributes = (array) \apply_filters( 'embed_privacy_ignored_match_attributes', $ignored_attributes, \array_column( $matches, 'html' ), $this->provider );
			
			$ignored_attributes = \implode( '|', \array_map( static function( $item ) {
				return \preg_quote( \trim( $item ), '/' );
			}, $ignored_attributes ) );
			// allow wildcard
			$ignored_attributes = \str_replace( '\*', '(.*)', $ignored_attributes );
			
			foreach ( $matches as $match ) {
				$matched_content = $match['html'];
				
				if ( \str_contains( $matched_content, 'embed-privacy-' ) ) {
					continue;
				}
				
				if ( $match['original_pattern'] !== null ) {
					if ( empty( $match['original_pattern'] ) ) {
						continue;
					}
					
					// the original pattern must not be inside a href attribute
					if ( \preg_match( '/(' . $ignored_attributes . ')="([^"]*)' . \preg_quote( $match['original_pattern'], '/' ) . '/', $matched_content ) ) {
						continue;
					}
				}
				
				// if the content contains an embed wrapper class, that means that the
				// embed is broken
				if (
					$this->provider->is_system()
					&& \str_contains( $matched_content, 'class="wp-block-embed__wrapper' )
				) {
					break;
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
					$replacements[] = [
						'html' => $matched_content,
						'offset' => $match['offset'],
						'replace' => Template::get( $this->provider, $this->get_embed_html( $matched_content, $attributes ), $attributes ),
					];
				}
			}
			
			$content = HTML_Elements::replace( $content, $replacements );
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
