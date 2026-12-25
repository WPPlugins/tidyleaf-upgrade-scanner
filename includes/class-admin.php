<?php

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

final class Admin {

	const PAGE = 'tidyleaf-php-compat';
	const CAP  = 'manage_options';

	const PRO_URL = 'https://buy.polar.sh/polar_cl_BQjs2adqXI2v68G583BDXodLMPknOWtapa7yy2lF8sU';

	const MAX_ROWS = 300;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_tlpcc_start', array( __CLASS__, 'ajax_start' ) );
		add_action( 'wp_ajax_tlpcc_step', array( __CLASS__, 'ajax_step' ) );
		add_action( 'wp_ajax_tlpcc_cancel', array( __CLASS__, 'ajax_cancel' ) );
		add_action( 'admin_post_tlpcc_csv', array( __CLASS__, 'download_csv' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TLPCC_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	private static function has_pro() {
		return class_exists( 'TLUSP\\License' );
	}

	public static function row_meta( $meta, $plugin ) {
		if ( plugin_basename( TLPCC_FILE ) === $plugin && ! self::has_pro() ) {
			$meta[] = '<a href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Pro: scheduled scans and email reports', 'tidyleaf-upgrade-scanner' ) . '</a>';
		}
		return $meta;
	}

	public static function menu() {
		add_management_page(
			__( 'Tidyleaf PHP Compatibility Checker for PHP 8', 'tidyleaf-upgrade-scanner' ),
			__( 'PHP Compatibility', 'tidyleaf-upgrade-scanner' ),
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Scan', 'tidyleaf-upgrade-scanner' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( 'tools_page_' . self::PAGE !== $hook ) {
			return;
		}
		$url = plugin_dir_url( TLPCC_FILE ) . 'admin/';
		wp_enqueue_style( 'tlpcc-admin', $url . 'admin.css', array(), TLPCC_VERSION );
		wp_enqueue_script( 'tlpcc-admin', $url . 'admin.js', array(), TLPCC_VERSION, true );
		wp_localize_script(
			'tlpcc-admin',
			'tlpcc',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'tlpcc' ),
				'text'  => array(
					/* translators: 1: components finished, 2: components in total. */
					'progress' => __( '%1$s of %2$s plugins and themes scanned', 'tidyleaf-upgrade-scanner' ),
					/* translators: 1: plugin or theme name, 2: files scanned, 3: files in total. */
					'current'  => __( 'Now scanning %1$s (%2$s of %3$s files)', 'tidyleaf-upgrade-scanner' ),
					'error'    => __( 'The scan request failed. It will continue in the background; reload this page to check on it.', 'tidyleaf-upgrade-scanner' ),
				),
			)
		);
	}

	public static function ajax_start() {
		check_ajax_referer( 'tlpcc', 'nonce' );
		self::require_cap();
		$version = isset( $_POST['version'] ) ? sanitize_text_field( wp_unslash( $_POST['version'] ) ) : '';
		$scope   = isset( $_POST['scope'] ) && 'all' === $_POST['scope'] ? 'all' : 'active';
		if ( ! in_array( $version, Engine::VERSIONS, true ) ) {
			wp_send_json_error( null, 400 );
		}
		wp_send_json_success( Job::progress( Job::start( $version, $scope ) ) );
	}

	public static function ajax_step() {
		check_ajax_referer( 'tlpcc', 'nonce' );
		self::require_cap();
		$job = Job::step( min( 8, Job::budget() ) );
		if ( ! $job ) {
			wp_send_json_error( null, 404 );
		}
		wp_send_json_success( Job::progress( $job ) );
	}

	public static function ajax_cancel() {
		check_ajax_referer( 'tlpcc', 'nonce' );
		self::require_cap();
		Job::cancel();
		wp_send_json_success();
	}

	private static function require_cap() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
	}

	public static function download_csv() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tidyleaf-upgrade-scanner' ), 403 );
		}
		check_admin_referer( 'tlpcc_csv' );
		$job = Job::get();
		if ( ! $job ) {
			wp_die( esc_html__( 'There is no scan to download yet.', 'tidyleaf-upgrade-scanner' ) );
		}
		$name = sprintf( 'php-%s-compatibility-%s.csv', $job['version'], gmdate( 'Y-m-d', $job['started'] ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streams the download to the browser, no file is written.
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, Report::header(), ',', '"', '\\' );
		foreach ( $job['components'] as $key => $component ) {
			foreach ( Job::issues( $key ) as $issue ) {
				fputcsv( $out, Report::row( $component, $issue ), ',', '"', '\\' );
			}
			foreach ( empty( $component['unread'] ) ? array() : $component['unread'] as $unread ) {
				fputcsv( $out, Report::unread_row( $component, $unread ), ',', '"', '\\' );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the output stream opened above.
		fclose( $out );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$job     = Job::get();
		$running = $job && 'running' === $job['status'];
		$version = $job ? $job['version'] : '8.4';
		$scope   = $job ? $job['scope'] : 'active';
		?>
		<div class="wrap tlpcc">
			<h1><?php esc_html_e( 'Tidyleaf PHP Compatibility Checker for PHP 8', 'tidyleaf-upgrade-scanner' ); ?></h1>
			<p class="tlpcc-lead">
				<?php
				printf(
					/* translators: %s: PHP version the site runs now. */
					esc_html__( 'This site runs PHP %s. Pick the version you want to move to, and the checker reads the code of your plugins and themes for anything that breaks or is deprecated there. Nothing is executed and nothing leaves your server.', 'tidyleaf-upgrade-scanner' ),
					esc_html( PHP_VERSION )
				);
				?>
			</p>

			<form id="tlpcc-form" class="tlpcc-card">
				<label>
					<?php esc_html_e( 'Target PHP version', 'tidyleaf-upgrade-scanner' ); ?>
					<select name="version">
						<?php foreach ( array_reverse( Engine::VERSIONS ) as $option ) : ?>
							<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $option, $version ); ?>><?php echo esc_html( 'PHP ' . $option ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<fieldset>
					<label><input type="radio" name="scope" value="active" <?php checked( 'active', $scope ); ?>> <?php esc_html_e( 'Active plugins and theme', 'tidyleaf-upgrade-scanner' ); ?></label>
					<label><input type="radio" name="scope" value="all" <?php checked( 'all', $scope ); ?>> <?php esc_html_e( 'Everything installed', 'tidyleaf-upgrade-scanner' ); ?></label>
				</fieldset>
				<button type="submit" class="button button-primary" <?php disabled( $running ); ?>><?php esc_html_e( 'Scan now', 'tidyleaf-upgrade-scanner' ); ?></button>
				<button type="button" id="tlpcc-cancel" class="button" <?php echo $running ? '' : 'hidden'; ?>><?php esc_html_e( 'Stop', 'tidyleaf-upgrade-scanner' ); ?></button>
			</form>

			<div id="tlpcc-progress" class="tlpcc-card" data-running="<?php echo $running ? '1' : '0'; ?>" <?php echo $running ? '' : 'hidden'; ?>>
				<progress max="100" value="0"></progress>
				<p class="tlpcc-progress-text"><?php esc_html_e( 'Starting...', 'tidyleaf-upgrade-scanner' ); ?></p>
				<p class="description"><?php esc_html_e( 'You can leave this page: the scan continues in the background and the results will be here when you come back.', 'tidyleaf-upgrade-scanner' ); ?></p>
			</div>

			<?php
			if ( $job && ! $running ) {
				self::render_results( $job );
			}
			?>
		</div>
		<?php
	}

	private static function render_results( array $job ) {
		if ( 'failed' === $job['status'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The scanner could not run on this site:', 'tidyleaf-upgrade-scanner' ) . ' ' . esc_html( isset( $job['error'] ) ? $job['error'] : '' ) . '</p></div>';
			return;
		}
		$counts = array(
			'errors'   => 0,
			'warnings' => 0,
			'unread'   => 0,
			'clean'    => 0,
		);
		foreach ( $job['components'] as $component ) {
			if ( 'done' !== $component['status'] ) {
				continue;
			}
			$bucket = $component['errors'] ? 'errors' : ( $component['warnings'] ? 'warnings' : ( $component['skipped'] ? 'unread' : 'clean' ) );
			++$counts[ $bucket ];
		}
		$csv = wp_nonce_url( admin_url( 'admin-post.php?action=tlpcc_csv' ), 'tlpcc_csv' );
		?>
		<div class="tlpcc-summary tlpcc-card">
			<h2>
				<?php
				printf(
					/* translators: 1: PHP version, 2: date. */
					esc_html__( 'Results for PHP %1$s, scanned %2$s', 'tidyleaf-upgrade-scanner' ),
					esc_html( $job['version'] ),
					esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $job['started'] ) )
				);
				?>
			</h2>
			<?php if ( 'cancelled' === $job['status'] ) : ?>
				<p><?php esc_html_e( 'This scan was stopped before it finished; the list shows what it covered.', 'tidyleaf-upgrade-scanner' ); ?></p>
			<?php endif; ?>
			<?php if ( empty( $job['scanner'] ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'This result was made by a version of the checker that missed some code. Scan again.', 'tidyleaf-upgrade-scanner' ); ?></p></div>
			<?php endif; ?>
			<ul class="tlpcc-totals">
				<li class="tlpcc-bad"><strong><?php echo esc_html( number_format_i18n( $counts['errors'] ) ); ?></strong> <?php esc_html_e( 'will likely break', 'tidyleaf-upgrade-scanner' ); ?></li>
				<li class="tlpcc-warn"><strong><?php echo esc_html( number_format_i18n( $counts['warnings'] ) ); ?></strong> <?php esc_html_e( 'have deprecation warnings', 'tidyleaf-upgrade-scanner' ); ?></li>
				<li class="tlpcc-part"><strong><?php echo esc_html( number_format_i18n( $counts['unread'] ) ); ?></strong> <?php esc_html_e( 'not fully checked', 'tidyleaf-upgrade-scanner' ); ?></li>
				<li class="tlpcc-ok"><strong><?php echo esc_html( number_format_i18n( $counts['clean'] ) ); ?></strong> <?php esc_html_e( 'found no problems', 'tidyleaf-upgrade-scanner' ); ?></li>
			</ul>
			<p><a class="button" href="<?php echo esc_url( $csv ); ?>"><?php esc_html_e( 'Download report (CSV)', 'tidyleaf-upgrade-scanner' ); ?></a></p>
			<?php if ( ! self::has_pro() ) : ?>
				<p class="tlpcc-meta">
					<?php esc_html_e( 'Optional: Tidyleaf Upgrade Scanner Pro runs this scan on a schedule, emails the report with what changed since the last scan, and makes a white-label client report.', 'tidyleaf-upgrade-scanner' ); ?>
					<a href="<?php echo esc_url( self::PRO_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'About Pro', 'tidyleaf-upgrade-scanner' ); ?></a>
				</p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Errors are code that fails on the chosen version (a fatal error or a removed feature). Warnings are deprecations: the code still runs but logs notices and will break in a later version. This is a static check: it reads the code and cannot see code paths that only run on old PHP versions, so treat it as a list to verify on a staging copy.', 'tidyleaf-upgrade-scanner' ); ?></p>
		</div>
		<?php
		$order = array_keys( $job['components'] );
		usort(
			$order,
			static function ( $a, $b ) use ( $job ) {
				$x = $job['components'][ $a ];
				$y = $job['components'][ $b ];
				return array( $y['errors'], $y['warnings'], $y['skipped'] ) <=> array( $x['errors'], $x['warnings'], $x['skipped'] );
			}
		);
		foreach ( $order as $key ) {
			self::render_component( $key, $job['components'][ $key ] );
		}
	}

	private static function render_component( $key, array $component ) {
		$type = 'plugin' === $component['type'] ? __( 'Plugin', 'tidyleaf-upgrade-scanner' ) : __( 'Theme', 'tidyleaf-upgrade-scanner' );
		if ( 'done' !== $component['status'] ) {
			$class = 'tlpcc-none';
			$label = __( 'Not scanned', 'tidyleaf-upgrade-scanner' );
		} elseif ( $component['errors'] ) {
			$class = 'tlpcc-bad';
			/* translators: 1: number of errors, 2: number of warnings. */
			$label = sprintf( __( '%1$s errors, %2$s warnings', 'tidyleaf-upgrade-scanner' ), number_format_i18n( $component['errors'] ), number_format_i18n( $component['warnings'] ) );
		} elseif ( $component['warnings'] ) {
			$class = 'tlpcc-warn';
			/* translators: %s: number of warnings. */
			$label = sprintf( __( '%s warnings', 'tidyleaf-upgrade-scanner' ), number_format_i18n( $component['warnings'] ) );
		} elseif ( $component['skipped'] ) {
			$class = 'tlpcc-part';
			$label = __( 'Not fully checked', 'tidyleaf-upgrade-scanner' );
		} else {
			$class = 'tlpcc-ok';
			$label = __( 'No problems found', 'tidyleaf-upgrade-scanner' );
		}
		if ( $component['skipped'] && ( $component['errors'] || $component['warnings'] ) ) {
			/* translators: %s: number of files. */
			$label .= ', ' . sprintf( _n( '%s file not checked', '%s files not checked', $component['skipped'], 'tidyleaf-upgrade-scanner' ), number_format_i18n( $component['skipped'] ) );
		}
		$unread   = empty( $component['unread'] ) ? array() : $component['unread'];
		$left_out = empty( $component['left_out'] ) ? array() : $component['left_out'];
		$issues = ( $component['errors'] || $component['warnings'] ) ? Job::issues( $key ) : array();
		?>
		<details class="tlpcc-component <?php echo esc_attr( $class ); ?>">
			<summary>
				<span class="tlpcc-badge"><?php echo esc_html( $label ); ?></span>
				<strong><?php echo esc_html( $component['name'] ); ?></strong>
				<span class="tlpcc-meta"><?php echo esc_html( $type . ' ' . $component['version'] ); ?></span>
				<?php if ( $component['update'] ) : ?>
					<span class="tlpcc-update">
						<?php
						/* translators: %s: version number. */
						echo esc_html( sprintf( __( 'Update to %s available', 'tidyleaf-upgrade-scanner' ), $component['update'] ) );
						?>
					</span>
				<?php endif; ?>
			</summary>
			<div class="tlpcc-body">
				<p class="tlpcc-meta">
					<?php
					echo esc_html( __( 'PHP files checked:', 'tidyleaf-upgrade-scanner' ) . ' ' . number_format_i18n( $component['files_done'] - $component['skipped'] ) . '. ' );
					echo esc_html( __( 'Not fully checked:', 'tidyleaf-upgrade-scanner' ) . ' ' . number_format_i18n( $component['skipped'] ) . '.' );
					?>
				</p>
				<?php if ( $unread ) : ?>
					<ul class="tlpcc-unread">
						<?php foreach ( $unread as $entry ) : ?>
							<li><code><?php echo esc_html( Report::location( $entry ) ); ?></code> <?php echo esc_html( Report::reason( $entry ) ); ?></li>
						<?php endforeach; ?>
					</ul>
					<?php if ( $component['skipped'] > count( $unread ) ) : ?>
						<p class="tlpcc-meta">
							<?php echo esc_html( __( 'More files were not checked than are listed here. Files listed:', 'tidyleaf-upgrade-scanner' ) . ' ' . number_format_i18n( count( $unread ) ) ); ?>
						</p>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( $left_out ) : ?>
					<p class="tlpcc-meta">
						<?php echo esc_html( __( 'Folders left out of the scan:', 'tidyleaf-upgrade-scanner' ) . ' ' . implode( ', ', $left_out ) ); ?>
					</p>
				<?php endif; ?>
				<?php if ( $issues ) : ?>
					<p class="tlpcc-advice"><?php echo esc_html( Hints::for_component( $component ) ); ?></p>
					<table class="widefat striped">
						<thead><tr>
							<th><?php esc_html_e( 'File and line', 'tidyleaf-upgrade-scanner' ); ?></th>
							<th><?php esc_html_e( 'Severity', 'tidyleaf-upgrade-scanner' ); ?></th>
							<th><?php esc_html_e( 'Problem', 'tidyleaf-upgrade-scanner' ); ?></th>
							<th><?php esc_html_e( 'How to fix', 'tidyleaf-upgrade-scanner' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( array_slice( $issues, 0, self::MAX_ROWS ) as $issue ) : ?>
							<tr>
								<td><code><?php echo esc_html( $issue['file'] . ':' . $issue['line'] ); ?></code></td>
								<td><span class="tlpcc-sev tlpcc-sev-<?php echo esc_attr( $issue['type'] ); ?>"><?php echo esc_html( 'error' === $issue['type'] ? __( 'Error', 'tidyleaf-upgrade-scanner' ) : __( 'Warning', 'tidyleaf-upgrade-scanner' ) ); ?></span></td>
								<td><?php echo esc_html( $issue['message'] ); ?></td>
								<td><?php echo esc_html( Hints::for_source( $issue['source'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php if ( count( $issues ) > self::MAX_ROWS ) : ?>
						<p class="tlpcc-meta">
							<?php
							/* translators: 1: number of findings shown, 2: number of findings in the CSV report. */
							echo esc_html( sprintf( __( 'Showing the first %1$s findings. The CSV report lists up to %2$s for each plugin or theme.', 'tidyleaf-upgrade-scanner' ), number_format_i18n( self::MAX_ROWS ), number_format_i18n( Job::MAX_STORED_ISSUES ) ) );
							?>
						</p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}
}
