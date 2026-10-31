<?php
/**
 * In-process PHP_CodeSniffer with the PHPCompatibilityWP standard.
 *
 * The scan runs inside the current PHP request: no exec(), no shell, no phar,
 * so it works on hosts that disable process functions.
 *
 * @package TLPCC
 */

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

/**
 * Scans one file at a time against one target PHP version.
 */
final class Engine {

	const VERSIONS = array( '7.4', '8.0', '8.1', '8.2', '8.3', '8.4' );

	/** Files larger than this are almost always generated or minified code. */
	const MAX_FILE_BYTES = 1048576;

	/**
	 * PHPCS configuration.
	 *
	 * @var \PHP_CodeSniffer\Config
	 */
	private $config;

	/**
	 * Loaded sniffs.
	 *
	 * @var \PHP_CodeSniffer\Ruleset
	 */
	private $ruleset;

	/**
	 * Whether the target is at or above the PHP version running now.
	 *
	 * @var bool
	 */
	private $upgrade;

	/**
	 * Load PHPCS and the sniffs for a target version.
	 *
	 * @param string $version One of VERSIONS.
	 * @throws \InvalidArgumentException On an unknown version.
	 */
	public function __construct( $version ) {
		if ( ! in_array( $version, self::VERSIONS, true ) ) {
			throw new \InvalidArgumentException( 'Unknown PHP version' );
		}
		$vendor = TLPCC_DIR . 'vendor/';
		require_once $vendor . 'squizlabs/php_codesniffer/autoload.php';
		// Constants the bundled PHP_CodeSniffer expects its own runner to define.
		if ( ! defined( 'PHP_CODESNIFFER_VERBOSITY' ) ) {
			define( 'PHP_CODESNIFFER_VERBOSITY', 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- PHP_CodeSniffer's own constant.
		}
		if ( ! defined( 'PHP_CODESNIFFER_CBF' ) ) {
			define( 'PHP_CODESNIFFER_CBF', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- PHP_CodeSniffer's own constant.
		}
		// Defines the T_* token constants the sniffs use.
		class_exists( '\PHP_CodeSniffer\Util\Tokens' );

		$standards = array(
			$vendor . 'phpcompatibility/php-compatibility',
			$vendor . 'phpcompatibility/phpcompatibility-paragonie',
			$vendor . 'phpcompatibility/phpcompatibility-wp',
			$vendor . 'phpcsstandards/phpcsutils',
		);
		// Explicit arguments, so PHPCS never reads $_SERVER['argv'] (WP-CLI's own arguments).
		$this->config  = new \PHP_CodeSniffer\Config(
			array(
				'-q',
				'--standard=PHPCompatibilityWP',
				'--runtime-set',
				'installed_paths',
				implode( ',', $standards ),
				'--runtime-set',
				'testVersion',
				$version,
			),
			false
		);
		$this->ruleset = new \PHP_CodeSniffer\Ruleset( $this->config );
		$this->upgrade = version_compare( $version, PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, '>=' );
	}

	/**
	 * Rough peak memory, in bytes, to scan a file (measured: 130 to 220 bytes per byte).
	 *
	 * @param string $path Absolute path.
	 * @return int
	 */
	public static function memory_needed( $path ) {
		return is_file( $path ) ? 250 * filesize( $path ) : 0;
	}

	/**
	 * Problems in one file.
	 *
	 * @param string $path Absolute path.
	 * @return array{issues: array, skipped: bool} Each issue has line, type ('error'|'warning'), message, source.
	 */
	public function scan_file( $path ) {
		if ( ! is_readable( $path ) || filesize( $path ) > self::MAX_FILE_BYTES ) {
			return array(
				'issues'  => array(),
				'skipped' => true,
			);
		}
		$file = new \PHP_CodeSniffer\Files\LocalFile( $path, $this->ruleset, $this->config );
		try {
			$file->process();
		} catch ( \Throwable $e ) {
			return array(
				'issues'  => array(),
				'skipped' => true,
			);
		}
		$issues = array();
		foreach ( array(
			'error'   => $file->getErrors(),
			'warning' => $file->getWarnings(),
		) as $type => $lines ) {
			foreach ( $lines as $line => $columns ) {
				foreach ( $columns as $messages ) {
					foreach ( $messages as $message ) {
						$source = $message['source'];
						$sniff  = explode( '.', $source . '..' )[2];
						// Internal.* are PHPCS notes about the file itself (e.g. a template with no PHP code).
						// New* flag features newer than the target. Code that runs on this site today cannot
						// depend on them unguarded, so when moving up they are false alarms (usually a
						// function_exists() or defined() check PHPCS cannot see).
						if ( 0 === strpos( $source, 'Internal.' ) || ( $this->upgrade && 0 === strpos( $sniff, 'New' ) ) ) {
							continue;
						}
						$issues[] = array(
							'line'    => (int) $line,
							// A PHP 7.0 behaviour change that is already live on every supported version, and rarely matters.
							'type'    => 'ArgumentFunctionsReportCurrentValue' === $sniff ? 'warning' : $type,
							'message' => $message['message'],
							'source'  => $source,
						);
					}
				}
			}
		}
		$file->cleanUp();
		usort(
			$issues,
			static function ( $a, $b ) {
				return $a['line'] - $b['line'];
			}
		);
		return array(
			'issues'  => $issues,
			'skipped' => false,
		);
	}
}
