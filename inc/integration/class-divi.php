<?php
namespace epiphyt\Embed_Privacy\integration;

use epiphyt\Embed_Privacy\data\Providers;
use epiphyt\Embed_Privacy\embed\Template;
use epiphyt\Embed_Privacy\Embed_Privacy;
use epiphyt\Embed_Privacy\handler\Theme;

/**
 * Divi integration for Embed Privacy.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Embed_Privacy
 * @since	1.10.0
 */
final class Divi {
	/**
	 * @since	1.14.1
	 * @var		int Nesting level of the dynamic content currently being resolved
	 */
	private static $dynamic_content_level = 0;
	
	/**
	 * @since	1.14.1
	 * @var		string[] Overlay markup generated while resolving dynamic content
	 */
	private static $overlay_markup = [];
	
	/**
	 * @since	1.14.1
	 * @var		array<string, string> Overlay markup by its placeholder
	 */
	private static $overlay_placeholders = [];
	
	/**
	 * Initialize functionality.
	 */
	public function init() {
		\add_action( 'embed_privacy_register_assets', [ self::class, 'register_assets' ], 10, 2 );
		\add_filter( 'embed_privacy_print_assets', [ self::class, 'enqueue_assets' ] );
		\add_filter( 'et_builder_resolve_dynamic_content', [ self::class, 'add_dynamic_content_filter' ], 5 );
		\add_filter( 'et_builder_resolve_dynamic_content', [ self::class, 'remove_dynamic_content_filter' ], \PHP_INT_MAX );
		\add_filter( 'et_module_process_display_conditions', [ self::class, 'replace_google_maps' ], 10, 3 );
		\add_filter( 'et_pb_enqueue_google_maps_script', '__return_false' );
	}
	
	/**
	 * Add filters for dynamic content.
	 * 
	 * Divi runs wp_kses_post() over dynamic content, which removes the script
	 * and input elements of an overlay. Thus, overlay markup generated while
	 * resolving dynamic content is protected from it and the embed stored in it
	 * is sanitized separately.
	 * 
	 * @since	1.10.9
	 * @since	1.14.1 Protect generated overlay markup instead of allowing script elements
	 * @since	1.14.3 Sanitize embeds stored in overlays
	 * 
	 * @param	string	$content Current dynamic content
	 * @return	string Current dynamic content
	 */
	public static function add_dynamic_content_filter( $content ) {
		if ( self::$dynamic_content_level === 0 ) {
			\add_filter( 'embed_privacy_overlay_embed_html', [ self::class, 'sanitize_embed_html' ], \PHP_INT_MAX );
			\add_filter( 'embed_privacy_template_markup', [ self::class, 'register_overlay_markup' ], \PHP_INT_MAX, 3 );
			\add_filter( 'pre_kses', [ self::class, 'protect_overlay_markup' ], \PHP_INT_MAX );
		}
		
		++self::$dynamic_content_level;
		
		return $content;
	}
	
	/**
	 * Allow script tags in post, since Divi runs a wp_kses_post over the embed.
	 * 
	 * @deprecated	1.14.1 Generated overlay markup is protected from wp_kses_post() instead
	 * @since		1.10.9
	 * 
	 * @param	array	$allowed_html List of allowed HTML tags and attributes
	 * @param	string	$context Current context
	 * @return	array Unchanged list of allowed HTML
	 */
	public static function allow_script_in_post( array $allowed_html, $context ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		\_doing_it_wrong(
			__METHOD__,
			\esc_html__( 'This method is outdated and will be removed in the future.', 'embed-privacy' ),
			'1.14.1'
		);
		
		return $allowed_html;
	}
	
	/**
	 * Enqueue assets.
	 */
	public static function enqueue_assets() {
		if ( Theme::is( 'Divi' ) ) {
			\wp_enqueue_script( 'embed-privacy-divi' );
			\wp_enqueue_style( 'embed-privacy-divi' );
		}
	}
	
	/**
	 * Replace Google Maps Markup in Divi.
	 * 
	 * @param	string				$output Current output
	 * @param	string				$render_method Divi render method
	 * @param	\ET_Builder_Module	$module Module instance
	 * @return	string Updated output
	 */
	public static function replace_google_maps( $output, $render_method, $module ) {
		if ( $render_method === 'render_as_builder_data' ) {
			return $output;
		}
		
		if ( ! $module instanceof \ET_Builder_Module_Map ) {
			return $output;
		}
		
		global $wp_scripts;
		Embed_Privacy::get_instance()->has_embed = true;
		Embed_Privacy::get_instance()->frontend->print_assets();
		
		$output .= \sprintf(
			'<script id="%1$s">
				$.ajax( {
					url: "%2$s",
					dataType: "script",
					success: function() {
						embed_privacy_et_pb_init_maps();
					},
				} );
			</script>',
			\esc_attr( $wp_scripts->registered['google-maps-api']->handle . '-embed-privacy' ),
			\esc_url(
				\add_query_arg(
					[
						'key' => \et_pb_get_google_api_key(),
						'v' => 3,
						'ver' => $wp_scripts->registered['google-maps-api']->ver,
					],
					$wp_scripts->registered['google-maps-api']->src
				)
			)
		);
		$output .= "<script>
		var embed_privacy_et_pb_map=$('.et_pb_map_container');
		var embed_privacy_et_pb_init_maps = function embed_privacy_et_pb_init_maps() {
			embed_privacy_et_pb_map.each(function() {
				embed_privacy_et_pb_map_init($(this));
			});
		};
		</script>";
		
		return Template::get( Providers::get_instance()->get_by_name( 'google-maps' ), $output );
	}
	
	/**
	 * Register assets.
	 * 
	 * @param	bool	$is_debug Whether debug mode is enabled
	 * @param	string	$suffix A filename suffix
	 */
	public static function register_assets( $is_debug, $suffix ) {
		$js_file_url = \EPI_EMBED_PRIVACY_URL . 'assets/js/divi' . $suffix . '.js';
		$file_version = $is_debug ? \filemtime( \EPI_EMBED_PRIVACY_BASE . 'assets/js/divi' . $suffix . '.js' ) : \EMBED_PRIVACY_VERSION;
		
		\wp_register_script( 'embed-privacy-divi', $js_file_url, [ 'jquery' ], $file_version, [ 'strategy' => 'defer' ] );
		
		$css_file_url = \EPI_EMBED_PRIVACY_URL . 'assets/style/divi' . $suffix . '.css';
		$file_version = $is_debug ? \filemtime( \EPI_EMBED_PRIVACY_BASE . 'assets/style/divi' . $suffix . '.css' ) : \EMBED_PRIVACY_VERSION;
		
		\wp_register_style( 'embed-privacy-divi', $css_file_url, [], $file_version );
	}
	
	/**
	 * Protect overlay markup from being sanitized.
	 * 
	 * Only markup generated by Embed Privacy itself is replaced by a
	 * placeholder, which cannot be guessed, so that any other content is
	 * sanitized as usual.
	 * 
	 * @since	1.14.1
	 * 
	 * @param	string	$content Content to sanitize
	 * @return	string Content with protected overlay markup
	 */
	public static function protect_overlay_markup( $content ) {
		if ( ! \is_string( $content ) || empty( self::$overlay_markup ) ) {
			return $content;
		}
		
		foreach ( self::$overlay_markup as $overlay_markup ) {
			// entities may already be normalized by wp_kses()
			foreach ( \array_unique( [ $overlay_markup, \wp_kses_normalize_entities( $overlay_markup ) ] ) as $sanitized_markup ) {
				if ( ! \str_contains( $content, $sanitized_markup ) ) {
					continue;
				}
				
				$placeholder = 'embed-privacy-placeholder-' . \md5( \wp_generate_uuid4() );
				self::$overlay_placeholders[ $placeholder ] = $sanitized_markup;
				$content = \str_replace( $sanitized_markup, $placeholder, $content );
			}
		}
		
		return $content;
	}
	
	/**
	 * Register overlay markup generated while resolving dynamic content.
	 * 
	 * @since	1.14.1
	 * 
	 * @param	string									$markup Overlay markup
	 * @param	\epiphyt\Embed_Privacy\embed\Provider	$provider Embed provider
	 * @param	array									$attributes Embed attributes
	 * @return	string Unchanged overlay markup
	 */
	public static function register_overlay_markup( $markup, $provider, $attributes ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		if ( ! \is_string( $markup ) || $markup === '' ) {
			return $markup;
		}
		
		// newlines are stripped after this filter
		self::$overlay_markup[] = ! empty( $attributes['strip_newlines'] ) ? \str_replace( \PHP_EOL, '', $markup ) : $markup;
		
		return $markup;
	}
	
	/**
	 * Remove filters for dynamic content and restore protected overlay markup.
	 * 
	 * @since	1.10.9
	 * @since	1.14.1 Restore protected overlay markup
	 * 
	 * @param	string	$content Current dynamic content
	 * @return	string Current dynamic content
	 */
	public static function remove_dynamic_content_filter( $content ) {
		if ( self::$dynamic_content_level > 0 ) {
			--self::$dynamic_content_level;
		}
		
		// nested dynamic content is restored with its outermost content
		if ( self::$dynamic_content_level > 0 ) {
			return $content;
		}
		
		\remove_filter( 'embed_privacy_overlay_embed_html', [ self::class, 'sanitize_embed_html' ], \PHP_INT_MAX );
		\remove_filter( 'embed_privacy_template_markup', [ self::class, 'register_overlay_markup' ], \PHP_INT_MAX );
		\remove_filter( 'pre_kses', [ self::class, 'protect_overlay_markup' ], \PHP_INT_MAX );
		
		if ( \is_string( $content ) && ! empty( self::$overlay_placeholders ) ) {
			$content = \strtr( $content, self::$overlay_placeholders );
		}
		
		self::$overlay_markup = [];
		self::$overlay_placeholders = [];
		
		return $content;
	}
	
	/**
	 * Sanitize the HTML of an embed stored in an overlay.
	 * 
	 * The overlay itself is protected from wp_kses_post() and so is the embed
	 * stored in it. Embedding elements are allowed additionally, since they are
	 * only loaded by enabling the embed.
	 * 
	 * @since	1.14.3
	 * 
	 * @param	string	$html Embed HTML
	 * @return	string Sanitized embed HTML
	 */
	public static function sanitize_embed_html( $html ) {
		$allowed_html = \wp_kses_allowed_html( 'post' );
		$allowed_html['embed'] = [
			'height' => true,
			'src' => true,
			'title' => true,
			'type' => true,
			'width' => true,
		];
		$allowed_html['iframe'] = [
			'allow' => true,
			'allowfullscreen' => true,
			'class' => true,
			'frameborder' => true,
			'height' => true,
			'id' => true,
			'loading' => true,
			'name' => true,
			'referrerpolicy' => true,
			'sandbox' => true,
			'src' => true,
			'style' => true,
			'title' => true,
			'width' => true,
		];
		
		// placeholders must not end up inside the script of another overlay
		\remove_filter( 'pre_kses', [ self::class, 'protect_overlay_markup' ], \PHP_INT_MAX );
		$html = \wp_kses( \strtr( $html, self::$overlay_placeholders ), $allowed_html );
		\add_filter( 'pre_kses', [ self::class, 'protect_overlay_markup' ], \PHP_INT_MAX );
		
		return $html;
	}
}
