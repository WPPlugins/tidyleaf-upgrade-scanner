<?php

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

final class Engine {

	const VERSIONS = array( '7.4', '8.0', '8.1', '8.2', '8.3', '8.4' );

	const MAX_FILE_BYTES = 1048576;

	const NOT_TOKENIZED = array( 'Internal.Tokenizer.Exception', 'Internal.DetectLineEndings', 'Internal.LocalFile' );

	private $config;

	private $ruleset;

	private $upgrade;

	private $same;

	public function __construct( $version ) {
		if ( ! in_array( $version, self::VERSIONS, true ) ) {
			throw new \InvalidArgumentException( 'Unknown PHP version' );
		}
		$vendor = TLPCC_DIR . 'vendor/';
		require_once $vendor . 'squizlabs/php_codesniffer/autoload.php';
		foreach ( array(
			'PHP_CODESNIFFER_VERBOSITY' => 0,
			'PHP_CODESNIFFER_CBF'       => false,
		) as $name => $value ) {
			if ( ! defined( $name ) ) {
				define( $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- PHP_CodeSniffer's own constants.
			}
		}
		class_exists( '\PHP_CodeSniffer\Util\Tokens' );

		$standards = array(
			$vendor . 'phpcompatibility/php-compatibility',
			$vendor . 'phpcompatibility/phpcompatibility-paragonie',
			$vendor . 'phpcompatibility/phpcompatibility-wp',
			$vendor . 'phpcsstandards/phpcsutils',
		);
		$this->config  = new \PHP_CodeSniffer\Config(
			array(
				'-q',
				'--ignore-annotations',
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
		$this->same    = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION === $version;
	}

	public static function memory_needed( $path ) {
		$bytes = is_file( $path ) ? filesize( $path ) : 0;
		return $bytes > self::MAX_FILE_BYTES ? 0 : 250 * $bytes;
	}

	public function scan_file( $path ) {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return self::unread( 'unreadable' );
		}
		if ( filesize( $path ) > self::MAX_FILE_BYTES ) {
			return self::unread( 'large' );
		}
		$syntax = self::syntax_error( $path );
		$file   = new \PHP_CodeSniffer\Files\LocalFile( $path, $this->ruleset, $this->config );
		try {
			$file->process();
		} catch ( \Throwable $e ) {
			return self::unread( 'failed' );
		}
		$issues = array();
		$reason = '';
		foreach ( array(
			'error'   => $file->getErrors(),
			'warning' => $file->getWarnings(),
		) as $type => $lines ) {
			foreach ( $lines as $line => $columns ) {
				foreach ( $columns as $messages ) {
					foreach ( $messages as $message ) {
						$source = $message['source'];
						$sniff  = explode( '.', $source . '..' )[2];
						if ( in_array( $source, self::NOT_TOKENIZED, true ) ) {
							$reason = 'failed';
						}
						if ( 0 === strpos( $source, 'Internal.' ) || ( $this->upgrade && 0 === strpos( $sniff, 'New' ) ) ) {
							continue;
						}
						$issues[] = array(
							'line'    => (int) $line,
							'type'    => 'ArgumentFunctionsReportCurrentValue' === $sniff ? 'warning' : $type,
							'message' => $message['message'],
							'source'  => $source,
						);
					}
				}
			}
		}
		$file->cleanUp();
		if ( $syntax && ! self::explained( $syntax['line'], $issues, $this->same ) ) {
			if ( $this->same ) {
				$issues[] = array(
					'line'    => $syntax['line'],
					'type'    => 'error',
					'message' => $syntax['message'],
					'source'  => 'TLPCC.File.SyntaxError.Found',
				);
			} elseif ( '' === $reason ) {
				$reason = 'syntax';
			}
		}
		usort(
			$issues,
			static function ( $a, $b ) {
				return $a['line'] - $b['line'];
			}
		);
		return array(
			'issues'  => $issues,
			'skipped' => '' !== $reason,
			'reason'  => $reason,
			'line'    => 'syntax' === $reason ? $syntax['line'] : 0,
		);
	}

	private static function unread( $reason ) {
		return array(
			'issues'  => array(),
			'skipped' => true,
			'reason'  => $reason,
			'line'    => 0,
		);
	}

	// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- reads a local file; the handler keeps notices about the scanned code out of the site's log and is restored below.
	private static function syntax_error( $path ) {
		$code = (string) file_get_contents( $path );
		set_error_handler( '__return_true' );
		try {
			token_get_all( $code, TOKEN_PARSE );
		} catch ( \Error $e ) {
			return array(
				'line'    => $e->getLine(),
				'message' => $e->getMessage(),
			);
		} finally {
			restore_error_handler();
		}
		return null;
	}

	private static function explained( $line, array $issues, $errors_only ) {
		foreach ( $issues as $issue ) {
			if ( $line === $issue['line'] && ( ! $errors_only || 'error' === $issue['type'] ) ) {
				return true;
			}
		}
		return false;
	}
}
