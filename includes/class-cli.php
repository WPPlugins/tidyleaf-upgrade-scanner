<?php
/**
 * WP-CLI command: wp phpcompat scan.
 *
 * @package TLPCC
 */

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

/**
 * Check plugins and themes for PHP version compatibility.
 */
final class CLI {

	/**
	 * Scan plugins and themes against a target PHP version.
	 *
	 * Runs in the foreground and does not touch the scan shown in wp-admin.
	 * Exits with status 1 when any error is found, so it can gate a deploy.
	 *
	 * ## OPTIONS
	 *
	 * [<slug>...]
	 * : Only these plugin folders or theme slugs.
	 *
	 * [--version=<version>]
	 * : Target PHP version.
	 * ---
	 * default: '8.4'
	 * options:
	 *   - '7.4'
	 *   - '8.0'
	 *   - '8.1'
	 *   - '8.2'
	 *   - '8.3'
	 *   - '8.4'
	 * ---
	 *
	 * [--scope=<scope>]
	 * : Active plugins and theme, or everything installed.
	 * ---
	 * default: all
	 * options:
	 *   - active
	 *   - all
	 * ---
	 *
	 * [--format=<format>]
	 * : table and json summarise each plugin or theme; csv lists every finding.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp phpcompat scan --version=8.4
	 *     wp phpcompat scan woocommerce --format=csv > woocommerce-php84.csv
	 *
	 * @param array $args       Slugs.
	 * @param array $assoc_args Options.
	 */
	public function scan( $args, $assoc_args ) {
		$version    = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'version', '8.4' );
		$scope      = \WP_CLI\Utils\get_flag_value( $assoc_args, 'scope', 'all' );
		$format     = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$components = Components::get( $scope, $args );
		if ( ! $components ) {
			\WP_CLI::error( 'No plugins or themes match.' );
		}

		$engine  = new Engine( $version );
		$rows    = array();
		$csv     = array( Report::header() );
		$failing = 0;
		$quiet   = 'table' !== $format;

		foreach ( $components as $component ) {
			$files    = Components::files( $component['path'] );
			$counts   = array(
				'errors'   => 0,
				'warnings' => 0,
				'skipped'  => 0,
			);
			$progress = $quiet ? null : \WP_CLI\Utils\make_progress_bar( $component['name'], count( $files ) );
			foreach ( $files as $relative ) {
				$result = $engine->scan_file( Components::absolute( $component, $relative ) );
				$counts['skipped'] += $result['skipped'] ? 1 : 0;
				foreach ( $result['issues'] as $issue ) {
					++$counts[ 'error' === $issue['type'] ? 'errors' : 'warnings' ];
					$csv[] = Report::row( $component, array( 'file' => $relative ) + $issue );
				}
				if ( $progress ) {
					$progress->tick();
				}
			}
			if ( $progress ) {
				$progress->finish();
			}
			$failing += $counts['errors'] ? 1 : 0;
			$rows[]   = array(
				'type'     => $component['type'],
				'slug'     => $component['slug'],
				'version'  => $component['version'],
				'files'    => count( $files ),
				'errors'   => $counts['errors'],
				'warnings' => $counts['warnings'],
				'skipped'  => $counts['skipped'],
				'update'   => $component['update'],
			);
		}

		if ( 'csv' === $format ) {
			foreach ( $csv as $line ) {
				\WP_CLI::line( self::csv_line( $line ) );
			}
		} else {
			\WP_CLI\Utils\format_items( $format, $rows, array_keys( $rows[0] ) );
		}

		if ( $failing ) {
			\WP_CLI::halt( 1 );
		}
		if ( ! $quiet ) {
			\WP_CLI::success( sprintf( 'No errors for PHP %s.', $version ) );
		}
	}

	/**
	 * One CSV line.
	 *
	 * @param string[] $cells Cells.
	 * @return string
	 */
	private static function csv_line( array $cells ) {
		return implode(
			',',
			array_map(
				static function ( $cell ) {
					return '"' . str_replace( '"', '""', $cell ) . '"';
				},
				$cells
			)
		);
	}
}
