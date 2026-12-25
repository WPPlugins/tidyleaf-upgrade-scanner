<?php

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

final class Report {

	public static function header() {
		return array( 'type', 'name', 'version', 'file', 'line', 'severity', 'problem', 'how_to_fix', 'sniff' );
	}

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

	public static function unread_row( array $component, array $unread ) {
		return self::row(
			$component,
			array(
				'file'    => $unread['file'],
				'line'    => $unread['line'] ? $unread['line'] : '',
				'type'    => 'not checked',
				'message' => self::reason( $unread ),
				'source'  => 'TLPCC.File.NotChecked.' . $unread['reason'],
			)
		);
	}

	public static function location( array $unread ) {
		return $unread['line'] ? $unread['file'] . ':' . $unread['line'] : $unread['file'];
	}

	public static function reason( array $unread ) {
		switch ( $unread['reason'] ) {
			case 'large':
				return __( 'Not read: the file is larger than 1 MB.', 'tidyleaf-upgrade-scanner' );
			case 'memory':
				return __( 'Not read: the file needs more memory than this server allows.', 'tidyleaf-upgrade-scanner' );
			case 'stopped':
				return __( 'Not read: the server stopped the scan at this file.', 'tidyleaf-upgrade-scanner' );
			case 'unreadable':
				return __( 'Not read: the server could not open the file.', 'tidyleaf-upgrade-scanner' );
			case 'syntax':
				return __( 'Not fully checked: the PHP version that ran this scan cannot load this file. Either the file is broken, or its syntax is for another PHP version.', 'tidyleaf-upgrade-scanner' );
			default:
				return __( 'Not fully checked: the scanner could not make sense of this file.', 'tidyleaf-upgrade-scanner' );
		}
	}

	private static function cell( $value ) {
		return preg_match( '/^[=+\-@\t\r]/', (string) $value ) ? "'" . $value : (string) $value;
	}
}
