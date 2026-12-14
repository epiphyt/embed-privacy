<?php
namespace epiphyt\Embed_Privacy\thumbnail\provider;

use epiphyt\Embed_Privacy\Embed_Privacy;
use epiphyt\Embed_Privacy\thumbnail\Thumbnail;

/**
 * An abstract implementation of a thumbnail provider.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Embed_Privacy
 */
abstract class Thumbnail_Provider implements Thumbnail_Provider_Interface {
	const ALLOWED_MIME_TYPES = [
		'image/gif',
		'image/jpeg',
		'image/png',
		'image/webp',
	];
	
	/**
	 * @var		string[] List of valid domains for the thumbnail provider
	 */
	public static $domains = [];
	
	/**
	 * @var		string Thumbnail provider name
	 */
	public static $name = '';
	
	/**
	 * Download an image and store it as thumbnail.
	 * 
	 * @since	1.14.1
	 * 
	 * @param	string	$image_url URL of the image to download
	 * @param	string	$thumbnail_path Path to store the thumbnail at
	 * @return	bool Whether the thumbnail has been stored
	 */
	protected static function download_image( $image_url, $thumbnail_path ) {
		if ( empty( $image_url ) || ! \is_string( $image_url ) ) {
			return false;
		}
		
		if ( ! \function_exists( 'download_url' ) ) {
			require_once \ABSPATH . 'wp-admin/includes/file.php';
		}
		
		$file = \download_url( $image_url );
		
		if ( \is_wp_error( $file ) ) {
			return false;
		}
		
		if (
			! \in_array( \wp_get_image_mime( $file ), self::ALLOWED_MIME_TYPES, true )
			|| ! Embed_Privacy::get_wp_filesystem()->move( $file, $thumbnail_path )
		) {
			\wp_delete_file( $file );
			
			return false;
		}
		
		return true;
	}
	
	/**
	 * {@inheritDoc}
	 */
	public static function get( $data, $url ) { } // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction.EmptyFunction
	
	/**
	 * {@inheritDoc}
	 */
	public static function get_id( $url ) { } // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction.EmptyFunction
	
	/**
	 * {@inheritDoc}
	 */
	public static function get_path( $filename ) {
		return Thumbnail::get_directory()['base_dir'] . '/' . $filename;
	}
	
	/**
	 * {@inheritDoc}
	 */
	public static function get_title() {
		return '';
	}
	
	/**
	 * {@inheritDoc}
	 */
	public static function get_url( $filename ) {
		return Thumbnail::get_directory()['base_url'] . '/' . $filename;
	}
	
	/**
	 * {@inheritDoc}
	 */
	public static function is_provider_embed( $url ) {
		$host = \wp_parse_url( (string) $url, \PHP_URL_HOST );
		
		if ( empty( $host ) || ! \is_string( $host ) ) {
			return false;
		}
		
		$host = \strtolower( \rtrim( $host, '.' ) );
		
		foreach ( static::$domains as $domain ) {
			if ( $host === $domain || \str_ends_with( $host, '.' . $domain ) ) {
				return true;
			}
		}
		
		return false;
	}
	
	/**
	 * Check whether an ID of an embedded content can safely be used in a filename.
	 * 
	 * @since	1.14.1
	 * 
	 * @param	mixed	$id ID of the embedded content
	 * @return	bool Whether the ID is valid
	 */
	public static function is_valid_id( $id ) {
		return ( \is_string( $id ) || \is_int( $id ) ) && \preg_match( '/^[A-Za-z0-9_-]+$/D', (string) $id ) === 1;
	}
	
	/**
	 * {@inheritDoc}
	 */
	public static function save( $id, $url, $thumbnail_url = '' ) { } // phpcs:ignore SlevomatCodingStandard.Functions.DisallowEmptyFunction.EmptyFunction
}
