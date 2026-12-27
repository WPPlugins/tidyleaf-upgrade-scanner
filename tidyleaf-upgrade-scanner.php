<?php
/**
 * Plugin Name:       Tidyleaf PHP Compatibility Checker for PHP 8
 * Description:       PHP compatibility checker: scan your plugins and themes for PHP 8 compatibility (any target from 7.4 to 8.4) before you upgrade. Runs on your own server, no exec() needed, nothing leaves your site.
 * Version:           1.2.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Tidyleaf
 * Author URI:        https://tidyleaf.github.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tidyleaf-upgrade-scanner
 *
 * @package TLPCC
 */

defined( 'ABSPATH' ) || exit;

define( 'TLPCC_VERSION', '1.2.1' );
define( 'TLPCC_FILE', __FILE__ );
define( 'TLPCC_DIR', plugin_dir_path( __FILE__ ) );

require_once TLPCC_DIR . 'includes/class-components.php';
require_once TLPCC_DIR . 'includes/class-engine.php';
require_once TLPCC_DIR . 'includes/class-hints.php';
require_once TLPCC_DIR . 'includes/class-job.php';
require_once TLPCC_DIR . 'includes/class-report.php';

add_action( TLPCC\Job::CRON_HOOK, array( 'TLPCC\Job', 'cron_step' ) );

if ( is_admin() ) {
	require_once TLPCC_DIR . 'includes/class-admin.php';
	TLPCC\Admin::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once TLPCC_DIR . 'includes/class-cli.php';
	WP_CLI::add_command( 'phpcompat', 'TLPCC\CLI' );
}
