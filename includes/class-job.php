<?php

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

final class Job {

	const OPTION        = 'tlpcc_job';
	const FILES_OPTION  = 'tlpcc_files';
	const ISSUES_PREFIX = 'tlpcc_issues_';
	const LOCK          = 'tlpcc_lock';
	const CRON_HOOK     = 'tlpcc_cron_step';

	const MAX_STORED_ISSUES = 5000;
	const MAX_LISTED_UNREAD = 200;

	public static function get() {
		wp_cache_delete( self::OPTION, 'options' );
		$job = get_option( self::OPTION );
		return is_array( $job ) ? $job : null;
	}

	public static function start( $version, $scope ) {
		self::clear();
		$components = array();
		foreach ( Components::get( $scope ) as $key => $component ) {
			$components[ $key ] = $component + array(
				'status'      => 'queued',
				'files_total' => 0,
				'files_done'  => 0,
				'skipped'     => 0,
				'unread'      => array(),
				'left_out'    => array(),
				'errors'      => 0,
				'warnings'    => 0,
			);
		}
		$job = array(
			'version'    => $version,
			'scanner'    => TLPCC_VERSION,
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

	public static function cancel() {
		$job = self::get();
		if ( $job && 'running' === $job['status'] ) {
			$job['status']   = 'cancelled';
			$job['finished'] = time();
			update_option( self::OPTION, $job, false );
		}
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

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

	public static function issues( $key ) {
		$issues = get_option( self::issues_option( $key ), array() );
		return is_array( $issues ) ? $issues : array();
	}

	public static function cron_step() {
		$job = self::step( self::budget() );
		if ( $job && 'running' === $job['status'] && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	public static function budget() {
		$limit = (int) ini_get( 'max_execution_time' );
		return $limit > 0 ? max( 3, min( 20, $limit - 10 ) ) : 20;
	}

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
						do_action( 'tlpcc_scan_finished', $job );
						break;
					}
					$files                                    = Components::files( $job['components'][ $next ]['path'], $left_out );
					$job['current']                           = $next;
					$job['cursor']                            = 0;
					$job['inflight']                          = null;
					$job['components'][ $next ]['status']      = 'scanning';
					$job['components'][ $next ]['files_total'] = count( $files );
					$job['components'][ $next ]['left_out']    = array_slice( $left_out, 0, self::MAX_LISTED_UNREAD );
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

				$too_big = memory_get_usage() + Engine::memory_needed( $path ) > $limit * 0.9;
				if ( $too_big && $scanned ) {
					unset( $component );
					break;
				}

				if ( $too_big || $job['inflight'] === $job['cursor'] ) {
					self::add_unread( $component, $relative, $too_big ? 'memory' : 'stopped' );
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
					self::add_unread( $component, $relative, $result['reason'], $result['line'] );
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

	private static function add_unread( array &$component, $file, $reason, $line = 0 ) {
		++$component['skipped'];
		if ( empty( $component['unread'] ) || count( $component['unread'] ) < self::MAX_LISTED_UNREAD ) {
			$component['unread'][] = array(
				'file'   => $file,
				'line'   => $line,
				'reason' => $reason,
			);
		}
	}

	private static function next_queued( array $job ) {
		foreach ( $job['components'] as $key => $component ) {
			if ( 'queued' === $component['status'] ) {
				return $key;
			}
		}
		return null;
	}

	private static function issues_option( $key ) {
		return self::ISSUES_PREFIX . md5( $key );
	}
}
