<?php
/**
 * The background scan: state kept in options, advanced in time-boxed steps.
 *
 * A step runs from WP-Cron and from the admin page's AJAX polling, whichever
 * comes first; a lock keeps two steps from running at once. Progress is saved
 * after every file, so a step killed by a host time limit loses nothing, and a
 * file that crashed the previous step is skipped instead of retried forever.
 *
 * @package TLPCC
 */

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

/**
 * One scan at a time per site.
 */
final class Job {

	const OPTION        = 'tlpcc_job';
	const FILES_OPTION  = 'tlpcc_files';
	const ISSUES_PREFIX = 'tlpcc_issues_';
	const LOCK          = 'tlpcc_lock';
	const CRON_HOOK     = 'tlpcc_cron_step';

	/** Findings kept per component; counts stay exact beyond this. */
	const MAX_STORED_ISSUES = 5000;

	/**
	 * Current or last scan, or null.
	 *
	 * @return array|null
	 */
	public static function get() {
		// Read through to the database: another request (a cancel, or the
		// other step runner) may have changed it since this request cached it.
		wp_cache_delete( self::OPTION, 'options' );
		$job = get_option( self::OPTION );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Start a new scan, discarding the previous results.
	 *
	 * @param string $version Target PHP version.
	 * @param string $scope   'active' or 'all'.
	 * @return array The new job.
	 */
	public static function start( $version, $scope ) {
		self::clear();
		$components = array();
		foreach ( Components::get( $scope ) as $key => $component ) {
			$components[ $key ] = $component + array(
				'status'      => 'queued',
				'files_total' => 0,
				'files_done'  => 0,
				'skipped'     => 0,
				'errors'      => 0,
				'warnings'    => 0,
			);
		}
		$job = array(
			'version'    => $version,
			'scope'      => $scope,
			'status'     => 'running',
			'started'    => time(),
			'finished'   => 0,
			'components' => $components,
			'current'    => null,
			'cursor'     => 0,
			'inflight'   => null,
		);
		update_option( self::OPTION, $job, false );
		wp_schedule_single_event( time(), self::CRON_HOOK );
		return $job;
	}

	/**
	 * Stop a running scan, keeping what was found so far.
	 */
	public static function cancel() {
		$job = self::get();
		if ( $job && 'running' === $job['status'] ) {
			$job['status']   = 'cancelled';
			$job['finished'] = time();
			update_option( self::OPTION, $job, false );
		}
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Delete the scan and all stored findings.
	 */
	public static function clear() {
		$job = self::get();
		if ( $job ) {
			foreach ( array_keys( $job['components'] ) as $key ) {
				delete_option( self::issues_option( $key ) );
			}
		}
		delete_option( self::OPTION );
		delete_option( self::FILES_OPTION );
		delete_transient( self::LOCK );
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Stored findings of one component, each with file, line, type, message, source.
	 *
	 * @param string $key Component key.
	 * @return array
	 */
	public static function issues( $key ) {
		$issues = get_option( self::issues_option( $key ), array() );
		return is_array( $issues ) ? $issues : array();
	}

	/**
	 * WP-Cron entry point: run a step and queue the next while work remains.
	 */
	public static function cron_step() {
		$job = self::step( self::budget() );
		if ( $job && 'running' === $job['status'] && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	/**
	 * Seconds a step may spend scanning, within the host's time limit.
	 *
	 * @return int
	 */
	public static function budget() {
		$limit = (int) ini_get( 'max_execution_time' );
		return $limit > 0 ? max( 3, min( 20, $limit - 10 ) ) : 20;
	}

	/**
	 * Scan files until the time budget runs out.
	 *
	 * @param int $budget Seconds.
	 * @return array|null The job after this step.
	 */
	public static function step( $budget ) {
		$job = self::get();
		if ( ! $job || 'running' !== $job['status'] ) {
			return $job;
		}
		if ( get_transient( self::LOCK ) ) {
			return $job;
		}
		set_transient( self::LOCK, 1, $budget + 15 );
		wp_raise_memory_limit( 'admin' );

		$deadline = microtime( true ) + $budget;
		$limit    = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		$limit    = $limit > 0 ? $limit : PHP_INT_MAX;
		$scanned  = 0;
		$engine   = null;
		$files    = get_option( self::FILES_OPTION, array() );

		try {
			while ( microtime( true ) < $deadline ) {
				$job = self::get();
				// Cancelled from another request.
				if ( ! $job || 'running' !== $job['status'] ) {
					break;
				}

				if ( null === $job['current'] ) {
					$next = self::next_queued( $job );
					if ( null === $next ) {
						$job['status']   = 'done';
						$job['finished'] = time();
						update_option( self::OPTION, $job, false );
						delete_option( self::FILES_OPTION );
						/**
						 * Fires when a scan has covered every component.
						 *
						 * @param array $job The finished scan.
						 */
						do_action( 'tlpcc_scan_finished', $job );
						break;
					}
					$files                                    = Components::files( $job['components'][ $next ]['path'] );
					$job['current']                           = $next;
					$job['cursor']                            = 0;
					$job['inflight']                          = null;
					$job['components'][ $next ]['status']      = 'scanning';
					$job['components'][ $next ]['files_total'] = count( $files );
					update_option( self::FILES_OPTION, $files, false );
					update_option( self::OPTION, $job, false );
					continue;
				}

				$key       = $job['current'];
				$component = &$job['components'][ $key ];

				if ( $job['cursor'] >= count( $files ) ) {
					$component['status'] = 'done';
					$job['current']      = null;
					unset( $component );
					update_option( self::OPTION, $job, false );
					continue;
				}

				$relative = $files[ $job['cursor'] ];
				$path     = Components::absolute( $component, $relative );

				// Tokenising takes roughly 250 bytes of memory per byte of code. When a
				// file will not fit, end the step so the next one starts with a fresh
				// process, or skip the file if even a fresh process cannot hold it.
				$too_big = memory_get_usage() + Engine::memory_needed( $path ) > $limit * 0.9;
				if ( $too_big && $scanned ) {
					unset( $component );
					break;
				}

				// Skip that file, and a file the previous step died on.
				if ( $too_big || $job['inflight'] === $job['cursor'] ) {
					++$component['skipped'];
					++$component['files_done'];
					++$job['cursor'];
					$job['inflight'] = null;
					unset( $component );
					update_option( self::OPTION, $job, false );
					continue;
				}

				$job['inflight'] = $job['cursor'];
				update_option( self::OPTION, $job, false );

				if ( null === $engine ) {
					$engine = new Engine( $job['version'] );
				}
				$result = $engine->scan_file( $path );
				++$scanned;

				if ( $result['skipped'] ) {
					++$component['skipped'];
				}
				if ( $result['issues'] ) {
					$stored = self::issues( $key );
					foreach ( $result['issues'] as $issue ) {
						++$component[ 'error' === $issue['type'] ? 'errors' : 'warnings' ];
						if ( count( $stored ) < self::MAX_STORED_ISSUES ) {
							$stored[] = array( 'file' => $relative ) + $issue;
						}
					}
					update_option( self::issues_option( $key ), $stored, false );
				}
				++$component['files_done'];
				++$job['cursor'];
				$job['inflight'] = null;
				unset( $component );
				update_option( self::OPTION, $job, false );
			}
		} catch ( \Throwable $e ) {
			// The scanner could not load, e.g. another plugin bundles a different PHP_CodeSniffer.
			$job = self::get();
			if ( $job ) {
				$job['status']   = 'failed';
				$job['error']    = $e->getMessage();
				$job['finished'] = time();
				update_option( self::OPTION, $job, false );
			}
		} finally {
			delete_transient( self::LOCK );
		}
		return self::get();
	}

	/**
	 * Progress summary for the admin page.
	 *
	 * @param array $job Job.
	 * @return array{status: string, done: int, total: int, current: string}
	 */
	public static function progress( array $job ) {
		$done  = 0;
		$total = count( $job['components'] );
		foreach ( $job['components'] as $component ) {
			$done += 'done' === $component['status'] ? 1 : 0;
		}
		$current = $job['current'] ? $job['components'][ $job['current'] ] : null;
		return array(
			'status'     => $job['status'],
			'done'       => $done,
			'total'      => $total,
			'current'    => $current ? $current['name'] : '',
			'files_done' => $current ? $current['files_done'] : 0,
			'files_all'  => $current ? $current['files_total'] : 0,
		);
	}

	/**
	 * First component still waiting.
	 *
	 * @param array $job Job.
	 * @return string|null
	 */
	private static function next_queued( array $job ) {
		foreach ( $job['components'] as $key => $component ) {
			if ( 'queued' === $component['status'] ) {
				return $key;
			}
		}
		return null;
	}

	/**
	 * Option name holding one component's findings.
	 *
	 * @param string $key Component key.
	 * @return string
	 */
	private static function issues_option( $key ) {
		return self::ISSUES_PREFIX . md5( $key );
	}
}
