<?php
namespace epiphyt\Embed_Privacy\integration;

use Elementor\Plugin;
use epiphyt\Embed_Privacy\data\HTML_Elements;
use epiphyt\Embed_Privacy\data\Providers;
use epiphyt\Embed_Privacy\embed\Template;
use epiphyt\Embed_Privacy\Embed_Privacy;
use epiphyt\Embed_Privacy\System;

/**
 * Elementor integration for Embed Privacy.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Embed_Privacy
 * @since	1.10.0
 */
final class Elementor {
	/**
	 * Initialize functionality.
	 */
	public static function init() {
		\add_action( 'embed_privacy_print_assets', [ self::class, 'enqueue_assets' ] );
		\add_action( 'embed_privacy_register_assets', [ self::class, 'register_assets' ], 10, 2 );
		\add_filter( 'embed_privacy_overlay_replaced_content', [ self::class, 'replace_youtube' ] );
	}
	
	/**
	 * Enqueue assets.
	 */
	public static function enqueue_assets() {
		if ( self::is_used() ) {
			\wp_enqueue_script( 'embed-privacy-elementor-video' );
			\wp_enqueue_style( 'embed-privacy-elementor' );
		}
	}
	
	/**
	 * Get an overlay for Elementor YouTube videos.
	 * 
	 * @param	string	$content The content
	 * @return	string The content with an embed overlay (if needed)
	 */
	private static function get_youtube_overlay( $content ) {
		$provider = Providers::get_instance()->get_by_name( 'youtube' );
		$replacements = [];
		$skip_until = 0;
		
		foreach ( HTML_Elements::get( $content, [ 'div' ] ) as $item ) {
			if (
				$item['offset'] < $skip_until
				|| (
					! \str_contains( $item['start_tag'], 'youtube_url' )
					&& ! \str_contains( $item['start_tag'], 'e-youtube' )
				)
			) {
				continue;
			}
			
			$element = HTML_Elements::get_dom_element( $item['start_tag'], 'div' );
			
			if ( ! $element instanceof \DOMElement ) {
				continue;
			}
			
			$data_settings = $element->getAttribute( 'data-settings' );
			
			if (
				! \str_contains( $data_settings, 'youtube_url' )
				&& $element->getAttribute( 'data-e-type' ) !== 'e-youtube'
			) {
				continue;
			}
			
			$settings = \json_decode( $data_settings );
			$args = [];
			
			if ( ! empty( $settings->youtube_url ) ) {
				$args['embed_url'] = $settings->youtube_url;
			}
			else if ( ! empty( $settings->source ) ) {
				$args['embed_url'] = $settings->source;
			}
			
			$overlay = Template::get( $provider, $item['html'], $args );
			
			if ( \str_contains( $overlay, 'embed-privacy-container' ) ) {
				$replacements[] = [
					'html' => $item['html'],
					'offset' => $item['offset'],
					'replace' => $overlay,
				];
				$skip_until = $item['offset'] + \strlen( $item['html'] );
			}
		}
		
		if ( ! empty( $replacements ) ) {
			Embed_Privacy::get_instance()->did_replacements = \array_merge( Embed_Privacy::get_instance()->did_replacements, $replacements );
			Embed_Privacy::get_instance()->has_embed = true;
			$content = HTML_Elements::replace( $content, $replacements );
		}
		
		return $content;
	}
	
	/**
	 * Check if a post is written in Elementor.
	 * 
	 * @return	bool Whether Elementor has been used
	 */
	public static function is_used() {
		$id = \get_queried_object_id();
		
		return System::is_plugin_active( 'elementor/elementor.php' )
			&& $id
			&& Plugin::$instance->documents->get( $id )
			&& Plugin::$instance->documents->get( $id )->is_built_with_elementor();
	}
	
	/**
	 * Register assets.
	 * 
	 * @param	bool	$is_debug Whether debug mode is enabled
	 * @param	string	$suffix A filename suffix
	 */
	public static function register_assets( $is_debug, $suffix ) {
		if ( \file_exists( \EPI_EMBED_PRIVACY_BASE . 'assets/js/elementor-video' . $suffix . '.js' ) ) {
			$js_file_url = \EPI_EMBED_PRIVACY_URL . 'assets/js/elementor-video' . $suffix . '.js';
			$file_version = $is_debug ? \filemtime( \EPI_EMBED_PRIVACY_BASE . 'assets/js/elementor-video' . $suffix . '.js' ) : \EMBED_PRIVACY_VERSION;
			
			\wp_register_script( 'embed-privacy-elementor-video', $js_file_url, [], $file_version, [ 'strategy' => 'defer' ] );
			\wp_localize_script( 'embed-privacy-elementor-video', 'embedPrivacyElementor', [
				'videoTitle' => \__( 'YouTube video', 'embed-privacy' ),
			] );
		}
		
		if ( \file_exists( \EPI_EMBED_PRIVACY_BASE . 'assets/style/elementor' . $suffix . '.css' ) ) {
			$css_file_url = \EPI_EMBED_PRIVACY_URL . 'assets/style/elementor' . $suffix . '.css';
			$file_version = $is_debug ? \filemtime( \EPI_EMBED_PRIVACY_BASE . 'assets/style/elementor' . $suffix . '.css' ) : \EMBED_PRIVACY_VERSION;
			
			\wp_register_style( 'embed-privacy-elementor', $css_file_url, [], $file_version );
		}
	}
	
	/**
	 * Replace YouTube videos.
	 * As they are not embedded via regular iframe, we need to handle them manually.
	 * 
	 * @param	string	$content Current replaced content
	 * @return	string Updated replaced content
	 */
	public static function replace_youtube( $content ) {
		if ( ! self::is_used() ) {
			return $content;
		}
		
		// video elements
		if (
			\str_contains( $content, 'youtube.com\/watch' )
			|| \str_contains( $content, 'youtube.com/watch' )
			|| \str_contains( $content, 'youtu.be\/' )
			|| \str_contains( $content, 'youtu.be/' )
			|| \str_contains( $content, 'e-youtube' )
		) {
			$content = self::get_youtube_overlay( $content );
			
			// make sure to register the assets, as they may not be registered
			if ( self::is_used() ) {
				$is_debug = \defined( 'WP_DEBUG' ) && \WP_DEBUG;
				$suffix = ( $is_debug ? '' : '.min' );
				
				self::register_assets( $is_debug, $suffix );
				self::enqueue_assets();
			}
			
			Embed_Privacy::get_instance()->frontend->print_assets();
		}
		
		return $content;
	}
}
