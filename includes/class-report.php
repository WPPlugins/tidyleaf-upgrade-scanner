<?php
/**
 * CSV report rows, shared by the admin download and WP-CLI.
 *
 * @package TLPCC
 */

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

/**
 * One row per finding.
 */
final class Report {

	/**
	 * Column headings.
	 *
	 * @return string[]
	 */
	public static function header() {
		return array( 'type', 'name', 'version', 'file', 'line', 'severity', 'problem', 'how_to_fix', 'sniff' );
	}

	/**
	 * Row for one finding.
	 *
	 * @param array $component Component data.
	 * @param array $issue     Finding with file, line, type, message, source.
	 * @return string[]
	 */
	public static function row( array $component, array $issue ) {
		return array_map(
			array( __CLASS__, 'cell' ),
			array(
				$component['type'],
				$component['name'],
				$component['version'],
				$issue['file'],
				(string) $issue['line'],
				$issue['type'],
				$issue['message'],
				Hints::for_source( $issue['source'] ),
				$issue['source'],
			)
		);
	}

	/**
	 * Keep spreadsheet apps from running a cell as a formula.
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	private static function cell( $value ) {
		return preg_match( '/^[=+\-@\t\r]/', (string) $value ) ? "'" . $value : (string) $value;
	}
}
