<?php
/**
 * Remove the scan state and stored findings.
 *
 * @package TLPCC
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-job.php';
TLPCC\Job::clear();
