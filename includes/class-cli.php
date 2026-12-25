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
	 * Exits with status 1 when any error is found, with status 2 when there is no
	 * error but a file could not be checked, and with 0 otherwise, so it can gate
	 * a deploy. Files that were not checked are listed on STDERR.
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
		$unread  = array();
		$folders = array();
		$quiet   = 'table' !== $format;

		foreach ( $components as $component ) {
			$files    = Components::files( $component['path'], $left_out );
			$counts   = array(
				'errors'   => 0,
				'warnings' => 0,
				'skipped'  => 0,
			);
			$progress = $quiet ? null : \WP_CLI\Utils\make_progress_bar( $component['name'], count( $files ) );
			foreach ( $files as $relative ) {
				$result = $engine->scan_file( Components::absolute( $component, $relative ) );
				if ( $result['skipped'] ) {
					++$counts['skipped'];
					$entry    = array(
						'file'   => $relative,
						'line'   => $result['line'],
						'reason' => $result['reason'],
					);
					$unread[] = $component['slug'] . '/' . Report::location( $entry ) . ': ' . Report::reason( $entry );
					$csv[]    = Report::unread_row( $component, $entry );
				}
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
			foreach ( $left_out as $folder ) {
				$folders[] = $component['slug'] . '/' . $folder;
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

		if ( $folders ) {
			\WP_CLI::warning( 'Folders left out of the scan: ' . implode( ', ', $folders ) );
		}
		if ( $unread ) {
			\WP_CLI::warning( sprintf( "Files not fully checked: %d. This result is incomplete.\n%s", count( $unread ), implode( "\n", $unread ) ) );
		}
		if ( $failing ) {
			\WP_CLI::halt( 1 );
		}
		if ( $unread ) {
			\WP_CLI::halt( 2 );
		}
		if ( ! $quiet ) {
			\WP_CLI::success( sprintf( 'No errors found for PHP %s.', $version ) );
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
