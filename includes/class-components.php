<?php
/**
 * The plugins and themes a scan covers, and the PHP files inside each.
 *
 * @package TLPCC
 */

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

/**
 * Lists installed components without loading or running their code.
 */
final class Components {

	/**
	 * Plugins and themes to scan.
	 *
	 * @param string   $scope 'active' or 'all'.
	 * @param string[] $only  Optional plugin folder names or theme slugs to keep.
	 * @return array<string, array> Keyed by 'plugin:<basename>' or 'theme:<stylesheet>'.
	 */
	public static function get( $scope, array $only = array() ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugin_updates = get_site_transient( 'update_plugins' );
		$theme_updates  = get_site_transient( 'update_themes' );
		$self           = plugin_basename( TLPCC_FILE );
		$list           = array();

		foreach ( get_plugins() as $basename => $data ) {
			if ( $basename === $self || ( 'active' === $scope && ! is_plugin_active( $basename ) ) ) {
				continue;
			}
			$folder = dirname( $basename );
			$slug   = '.' === $folder ? basename( $basename, '.php' ) : $folder;
			if ( $only && ! in_array( $slug, $only, true ) ) {
				continue;
			}
			$list[ 'plugin:' . $basename ] = array(
				'type'    => 'plugin',
				'slug'    => $slug,
				'name'    => $data['Name'],
				'version' => $data['Version'],
				'path'    => '.' === $folder ? WP_PLUGIN_DIR . '/' . $basename : WP_PLUGIN_DIR . '/' . $folder,
				'update'  => isset( $plugin_updates->response[ $basename ]->new_version ) ? $plugin_updates->response[ $basename ]->new_version : '',
			);
		}

		$active_themes = array_unique( array( get_stylesheet(), get_template() ) );
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			if ( ( 'active' === $scope && ! in_array( $stylesheet, $active_themes, true ) ) || ( $only && ! in_array( $stylesheet, $only, true ) ) ) {
				continue;
			}
			$list[ 'theme:' . $stylesheet ] = array(
				'type'    => 'theme',
				'slug'    => $stylesheet,
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
				'path'    => $theme->get_stylesheet_directory(),
				'update'  => isset( $theme_updates->response[ $stylesheet ]['new_version'] ) ? $theme_updates->response[ $stylesheet ]['new_version'] : '',
			);
		}

		return $list;
	}

	/**
	 * PHP files of a component, relative to its folder, in a stable order.
	 *
	 * Symlinked folders are not followed, and folders that never run on a live
	 * site (version control, node_modules, test suites) are skipped.
	 *
	 * @param string $path Component folder, or a single-file plugin.
	 * @return string[]
	 */
	public static function files( $path ) {
		if ( is_file( $path ) ) {
			return array( basename( $path ) );
		}
		if ( ! is_dir( $path ) ) {
			return array();
		}

		/**
		 * Folder names a scan skips.
		 *
		 * @param string[] $dirs Folder names.
		 */
		$skip  = apply_filters( 'tlpcc_excluded_dirs', array( '.git', '.svn', 'node_modules', 'tests', 'test', '.github' ) );
		$dir   = new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS );
		$tree  = new \RecursiveCallbackFilterIterator(
			$dir,
			static function ( $file ) use ( $skip ) {
				return $file->isDir() ? ! in_array( $file->getFilename(), $skip, true ) : 'php' === strtolower( $file->getExtension() );
			}
		);
		$files = array();
		$base  = strlen( trailingslashit( $path ) );
		foreach ( new \RecursiveIteratorIterator( $tree ) as $file ) {
			$files[] = str_replace( '\\', '/', substr( $file->getPathname(), $base ) );
		}
		sort( $files );
		return $files;
	}

	/**
	 * Absolute path of a file inside a component.
	 *
	 * @param array  $component Component from get().
	 * @param string $relative  Path from files().
	 * @return string
	 */
	public static function absolute( array $component, $relative ) {
		return is_file( $component['path'] ) ? $component['path'] : trailingslashit( $component['path'] ) . $relative;
	}
}
