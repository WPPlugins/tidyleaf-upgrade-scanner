<?php

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

final class Components {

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

	public static function files( $path, &$left_out = array() ) {
		$left_out = array();
		if ( is_file( $path ) ) {
			return array( basename( $path ) );
		}
		if ( ! is_dir( $path ) ) {
			return array();
		}

		$skip  = apply_filters( 'tlpcc_excluded_dirs', array( '.git', '.svn', 'node_modules', '.github' ) );
		$base  = strlen( trailingslashit( $path ) );
		$dir   = new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS );
		$tree  = new \RecursiveCallbackFilterIterator(
			$dir,
			static function ( $file ) use ( $skip, $base, &$left_out ) {
				if ( ! $file->isDir() ) {
					return 'php' === strtolower( $file->getExtension() );
				}
				if ( in_array( $file->getFilename(), $skip, true ) ) {
					$left_out[] = str_replace( '\\', '/', substr( $file->getPathname(), $base ) );
					return false;
				}
				return true;
			}
		);
		$files = array();
		foreach ( new \RecursiveIteratorIterator( $tree ) as $file ) {
			$files[] = str_replace( '\\', '/', substr( $file->getPathname(), $base ) );
		}
		sort( $files );
		sort( $left_out );
		return $files;
	}

	public static function absolute( array $component, $relative ) {
		return is_file( $component['path'] ) ? $component['path'] : trailingslashit( $component['path'] ) . $relative;
	}
}
