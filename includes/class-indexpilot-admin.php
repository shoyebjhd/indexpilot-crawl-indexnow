<?php
/**
 * IndexPilot WP-Admin Studio & Sitemap Audit Handlers
 *
 * @package IndexPilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IndexPilot_Admin {

	/**
	 * Register Studio admin menu, assets & AJAX handlers.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_indexpilot_submit_urls', array( __CLASS__, 'ajax_submit_urls' ) );
		add_action( 'wp_ajax_indexpilot_save_settings', array( __CLASS__, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_indexpilot_save_gone', array( __CLASS__, 'ajax_save_gone' ) );
		add_action( 'wp_ajax_indexpilot_audit_sitemap', array( __CLASS__, 'ajax_audit_sitemap' ) );
	}

	/**
	 * Register top-level IndexPilot Studio page.
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'IndexPilot', 'indexpilot' ),
			__( 'IndexPilot', 'indexpilot' ),
			'manage_options',
			'indexpilot',
			array( __CLASS__, 'render_page' ),
			'dashicons-controls-repeat',
			67
		);
	}

	/**
	 * Load Studio styles and JS strictly on IndexPilot screen.
	 *
	 * @param string $hook Current admin hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'toplevel_page_indexpilot' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'indexpilot-admin', INDEXPILOT_URL . 'assets/admin.css', array(), INDEXPILOT_VERSION );
		wp_enqueue_script( 'indexpilot-admin', INDEXPILOT_URL . 'assets/admin.js', array(), INDEXPILOT_VERSION, true );
		wp_localize_script(
			'indexpilot-admin',
			'IndexPilotAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'indexpilot_nonce' ),
			)
		);
	}

	/**
	 * AJAX: Ping URLs manually via IndexNow.
	 */
	public static function ajax_submit_urls() {
		check_ajax_referer( 'indexpilot_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'indexpilot' ) ), 403 );
		}
		$raw   = (string) wp_unslash( $_POST['urls'] ?? '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$urls  = array_filter( array_map( 'trim', (array) $lines ) );
		$res   = IndexPilot_Crawler::submit_urls( $urls, 'manual-batch' );
		if ( ! empty( $res['ok'] ) ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res, 400 );
	}

	/**
	 * AJAX: Save IndexNow & Archive X-Robots-Tag hygiene settings.
	 */
	public static function ajax_save_settings() {
		check_ajax_referer( 'indexpilot_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'indexpilot' ) ), 403 );
		}
		$raw  = wp_unslash( $_POST );
		$key  = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) ( $raw['api_key'] ?? '' ) );
		$cur  = indexpilot_get_settings();
		$data = array(
			'api_key'           => '' !== $key ? $key : $cur['api_key'],
			'auto_ping_publish' => ! empty( $raw['auto_ping_publish'] ) ? 1 : 0,
			'ping_types'        => sanitize_text_field( (string) ( $raw['ping_types'] ?? 'post,page' ) ),
			'noindex_feeds'     => ! empty( $raw['noindex_feeds'] ) ? 1 : 0,
			'noindex_search'    => ! empty( $raw['noindex_search'] ) ? 1 : 0,
			'noindex_author'    => ! empty( $raw['noindex_author'] ) ? 1 : 0,
			'noindex_date'      => ! empty( $raw['noindex_date'] ) ? 1 : 0,
		);
		update_option( INDEXPILOT_OPT_SETTINGS, $data, false );
		wp_send_json_success( array( 'message' => __( 'IndexPilot crawl settings saved.', 'indexpilot' ) ) );
	}

	/**
	 * AJAX: Save 410 Gone path rules cleanly.
	 */
	public static function ajax_save_gone() {
		check_ajax_referer( 'indexpilot_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'indexpilot' ) ), 403 );
		}
		$raw   = (string) wp_unslash( $_POST['rules'] ?? '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$clean = array();
		foreach ( (array) $lines as $ln ) {
			$p = '/' . ltrim( sanitize_text_field( trim( (string) $ln ) ), '/' );
			if ( strlen( $p ) > 1 ) {
				$clean[] = $p;
			}
		}
		update_option( INDEXPILOT_OPT_GONE, array_values( array_unique( $clean ) ), false );
		wp_send_json_success(
			array(
				'count'   => count( array_unique( $clean ) ),
				'message' => __( 'HTTP 410 Gone de-index rules updated.', 'indexpilot' ),
			)
		);
	}

	/**
	 * AJAX: Probe live XML Sitemap index + child entries cleanly.
	 */
	public static function ajax_audit_sitemap() {
		check_ajax_referer( 'indexpilot_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'indexpilot' ) ), 403 );
		}
		$target = esc_url_raw( (string) wp_unslash( $_POST['sitemap_url'] ?? home_url( '/sitemaps.xml' ) ) );
		if ( ! wp_http_validate_url( $target ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid or disallowed sitemap URL.', 'indexpilot' ) ), 400 );
		}
		$res    = wp_safe_remote_get( $target, array( 'timeout' => 8 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			$target = home_url( '/wp-sitemap.xml' );
			$res    = wp_safe_remote_get( $target, array( 'timeout' => 8 ) );
		}
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 500 );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = (string) wp_remote_retrieve_body( $res );
		preg_match_all( '#<loc>([^<]+)</loc>#i', $body, $m );
		$locs = array_slice( $m[1] ?? array(), 0, 20 );

		wp_send_json_success(
			array(
				'url'     => $target,
				'status'  => $code,
				'found'   => count( $m[1] ?? array() ),
				'samples' => $locs,
				'message' => sprintf(
					/* translators: 1: HTTP status, 2: total <loc> entries found. */
					__( 'Sitemap HTTP %1$d — %2$d entries detected.', 'indexpilot' ),
					$code,
					count( $m[1] ?? array() )
				),
			)
		);
	}

	/**
	 * Render IndexPilot Studio admin dashboard.
	 */
	public static function render_page() {
		$cfg       = indexpilot_get_settings();
		$gone      = indexpilot_get_gone_rules();
		$log       = get_option( INDEXPILOT_OPT_LOG, array() );
		$log       = is_array( $log ) ? $log : array();
		$key_url   = home_url( '/' . $cfg['api_key'] . '.txt' );
		$ok_pings  = 0;
		foreach ( $log as $entry ) {
			if ( in_array( (int) ( $entry['code'] ?? 0 ), array( 200, 202 ), true ) ) {
				++$ok_pings;
			}
		}
		$rate     = count( $log ) > 0 ? (int) round( ( $ok_pings / count( $log ) ) * 100 ) : 100;
		$dash_off = 175.9 - ( 175.9 * $rate / 100 );
		?>
		<div class="wrap ip-studio">
			<div class="ip-hero">
				<div>
					<div class="ip-kicker">
						<span class="ip-dot"></span>
						<span><?php esc_html_e( 'Instant Indexing, 410 Crawl Guard & Sitemap Auditor', 'indexpilot' ); ?></span>
						<span class="ip-ver"><?php echo esc_html( 'v' . INDEXPILOT_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'IndexPilot Crawl & Search Discovery Studio', 'indexpilot' ); ?></h1>
					<p><?php esc_html_e( 'Notify search engines immediately via IndexNow on publish, verify XML sitemaps live, serve clean HTTP 410 Gone responses on retired URLs, and keep RSS/search traps out of the index.', 'indexpilot' ); ?></p>
				</div>
				<div class="ip-hero-actions">
					<a class="ip-btn ip-btn-ghost" href="<?php echo esc_url( $key_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Verify Key .txt File', 'indexpilot' ); ?></a>
					<button type="button" class="ip-btn ip-btn-primary" id="ip-audit-sitemap-btn"><?php esc_html_e( 'Audit Live XML Sitemap', 'indexpilot' ); ?></button>
				</div>
			</div>

			<div class="ip-kpi-grid">
				<div class="ip-card ip-gauge-card">
					<svg class="ip-ring" viewBox="0 0 68 68" aria-hidden="true">
						<circle class="ip-ring-bg" cx="34" cy="34" r="28"></circle>
						<circle class="ip-ring-fg" cx="34" cy="34" r="28" stroke-dasharray="175.9" stroke-dashoffset="<?php echo esc_attr( number_format( $dash_off, 1 ) ); ?>"></circle>
					</svg>
					<div>
						<div class="ip-kpi-lbl"><?php esc_html_e( 'IndexNow Delivery', 'indexpilot' ); ?></div>
						<div class="ip-kpi-val"><?php echo esc_html( (string) $rate ); ?><span>%</span></div>
						/* translators: %d: Count of logged IndexNow notifications. */
						<div class="ip-kpi-sub"><?php echo esc_html( sprintf( __( '%d logged ping(s)', 'indexpilot' ), count( $log ) ) ); ?></div>
					</div>
				</div>
				<div class="ip-card">
					<div class="ip-kpi-lbl"><?php esc_html_e( '410 Gone Rules', 'indexpilot' ); ?></div>
					<div class="ip-kpi-val"><?php echo esc_html( (string) count( $gone ) ); ?></div>
					<div class="ip-kpi-sub"><?php esc_html_e( 'Fast de-indexing without soft-404 waste', 'indexpilot' ); ?></div>
				</div>
				<div class="ip-card">
					<div class="ip-kpi-lbl"><?php esc_html_e( 'Verification Key', 'indexpilot' ); ?></div>
					<div class="ip-kpi-val"><code><?php echo esc_html( substr( (string) $cfg['api_key'], 0, 10 ) ); ?>...</code></div>
					<div class="ip-kpi-sub"><?php esc_html_e( 'Served automatically over HTTPS', 'indexpilot' ); ?></div>
				</div>
			</div>

			<div class="ip-tabs">
				<button type="button" class="ip-tab is-active" data-tab="ping"><?php esc_html_e( 'IndexNow Push & Audit Log', 'indexpilot' ); ?></button>
				<button type="button" class="ip-tab" data-tab="gone"><?php esc_html_e( '410 Gone & Crawl Headers', 'indexpilot' ); ?></button>
				<button type="button" class="ip-tab" data-tab="sitemap"><?php esc_html_e( 'XML Sitemap Inspector', 'indexpilot' ); ?></button>
			</div>

			<section class="ip-pane is-active" data-pane="ping">
				<div class="ip-two-col">
					<form id="ip-push-form" class="ip-panel">
						<div class="ip-panel-head"><h2><?php esc_html_e( 'Manual Batch IndexNow Ping', 'indexpilot' ); ?></h2></div>
						<label class="ip-field">
							<span><?php esc_html_e( 'Enter Same-Host URLs (1 per line, max 500)', 'indexpilot' ); ?></span>
							<textarea name="urls" rows="5" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>"></textarea>
						</label>
						<button type="submit" class="ip-btn ip-btn-primary"><?php esc_html_e( 'Submit URLs to IndexNow', 'indexpilot' ); ?></button>
					</form>
					<div class="ip-panel">
						<div class="ip-panel-head"><h2><?php esc_html_e( 'Recent IndexNow Pings', 'indexpilot' ); ?></h2></div>
						<div class="ip-table-wrap">
							<table class="ip-table">
								<thead><tr><th><?php esc_html_e( 'UTC Time', 'indexpilot' ); ?></th><th><?php esc_html_e( 'Trigger', 'indexpilot' ); ?></th><th><?php esc_html_e( 'HTTP', 'indexpilot' ); ?></th><th><?php esc_html_e( 'Count', 'indexpilot' ); ?></th></tr></thead>
								<tbody>
									<?php if ( empty( $log ) ) : ?>
										<tr><td colspan="4"><?php esc_html_e( 'No IndexNow submissions recorded yet.', 'indexpilot' ); ?></td></tr>
									<?php else : ?>
										<?php foreach ( array_slice( $log, 0, 12 ) as $row ) : ?>
											<tr>
												<td><?php echo esc_html( (string) ( $row['time'] ?? '' ) ); ?></td>
												<td><code><?php echo esc_html( (string) ( $row['trigger'] ?? '' ) ); ?></code></td>
												<td><span class="ip-pill <?php echo in_array( (int) ( $row['code'] ?? 0 ), array( 200, 202 ), true ) ? 'is-ok' : 'is-err'; ?>"><?php echo esc_html( (string) (int) ( $row['code'] ?? 0 ) ); ?></span></td>
												<td><?php echo esc_html( (string) (int) ( $row['count'] ?? 0 ) ); ?></td>
											</tr>
										<?php endforeach; ?>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</section>

			<section class="ip-pane" data-pane="gone">
				<div class="ip-two-col">
					<form id="ip-gone-form" class="ip-panel">
						<div class="ip-panel-head"><h2><?php esc_html_e( 'HTTP 410 Gone De-Index Rules', 'indexpilot' ); ?></h2></div>
						<label class="ip-field">
							<span><?php esc_html_e( 'Removed URL Paths or Prefix Wildcards (1 per line, e.g. /legacy-spam/*)', 'indexpilot' ); ?></span>
							<textarea name="rules" rows="6" placeholder="/old-deleted-promo/&#10;/spam-archive/*"><?php echo esc_textarea( implode( "\n", $gone ) ); ?></textarea>
						</label>
						<button type="submit" class="ip-btn ip-btn-primary"><?php esc_html_e( 'Save 410 Rules', 'indexpilot' ); ?></button>
					</form>
					<form id="ip-settings-form" class="ip-panel">
						<div class="ip-panel-head"><h2><?php esc_html_e( 'Auto-Ping & Archive X-Robots-Tag Hygiene', 'indexpilot' ); ?></h2></div>
						<label class="ip-field"><span><?php esc_html_e( 'IndexNow Key', 'indexpilot' ); ?></span><input type="text" name="api_key" value="<?php echo esc_attr( (string) $cfg['api_key'] ); ?>"></label>
						<label class="ip-field"><span><?php esc_html_e( 'Auto-Ping Post Types', 'indexpilot' ); ?></span><input type="text" name="ping_types" value="<?php echo esc_attr( (string) $cfg['ping_types'] ); ?>"></label>
						<div class="ip-checks">
							<label><input type="checkbox" name="auto_ping_publish" value="1" <?php checked( ! empty( $cfg['auto_ping_publish'] ) ); ?>> <?php esc_html_e( 'Auto-ping IndexNow on publish/update', 'indexpilot' ); ?></label>
							<label><input type="checkbox" name="noindex_feeds" value="1" <?php checked( ! empty( $cfg['noindex_feeds'] ) ); ?>> <?php esc_html_e( 'Emit X-Robots-Tag: noindex on RSS feeds', 'indexpilot' ); ?></label>
							<label><input type="checkbox" name="noindex_search" value="1" <?php checked( ! empty( $cfg['noindex_search'] ) ); ?>> <?php esc_html_e( 'Noindex internal ?s= search archives', 'indexpilot' ); ?></label>
							<label><input type="checkbox" name="noindex_author" value="1" <?php checked( ! empty( $cfg['noindex_author'] ) ); ?>> <?php esc_html_e( 'Noindex author archive enumeration', 'indexpilot' ); ?></label>
							<label><input type="checkbox" name="noindex_date" value="1" <?php checked( ! empty( $cfg['noindex_date'] ) ); ?>> <?php esc_html_e( 'Noindex thin date archives', 'indexpilot' ); ?></label>
						</div>
						<button type="submit" class="ip-btn ip-btn-primary"><?php esc_html_e( 'Save Crawl Hygiene', 'indexpilot' ); ?></button>
					</form>
				</div>
			</section>

			<section class="ip-pane" data-pane="sitemap">
				<div class="ip-panel">
					<div class="ip-panel-head"><h2><?php esc_html_e( 'Live XML Sitemap Inspector', 'indexpilot' ); ?></h2></div>
					<div class="ip-url-bar">
						<input type="url" id="ip-sitemap-input" value="<?php echo esc_attr( home_url( '/sitemaps.xml' ) ); ?>">
						<button type="button" class="ip-btn ip-btn-primary" id="ip-run-sitemap-btn"><?php esc_html_e( 'Probe Sitemap XML', 'indexpilot' ); ?></button>
					</div>
					<pre class="ip-pre" id="ip-sitemap-out"><?php esc_html_e( 'Click "Probe Sitemap XML" to inspect live child sitemaps or URL counts.', 'indexpilot' ); ?></pre>
				</div>
			</section>
			<div class="ip-toast" id="ip-toast" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}
