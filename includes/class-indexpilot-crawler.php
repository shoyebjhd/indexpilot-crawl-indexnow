<?php
/**
 * IndexPilot Frontend IndexNow, Key-File, 410 Gone & Crawl-Budget Guard
 *
 * @package IndexPilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IndexPilot_Crawler {

	/**
	 * Wire key verification file, 410 handler, crawl headers & post ping hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'serve_key_and_410' ), 0 );
		add_action( 'send_headers', array( __CLASS__, 'emit_crawl_headers' ), 10 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_publish' ), 20, 3 );
	}

	/**
	 * Serve virtual `/{key}.txt` IndexNow verification file or configured HTTP 410 Gone responses.
	 */
	public static function serve_key_and_410() {
		if ( is_admin() ) {
			return;
		}
		$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path    = (string) wp_parse_url( $req_uri, PHP_URL_PATH );
		if ( '' === $path ) {
			$path = '/';
		}

		$cfg = indexpilot_get_settings();
		$key = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $cfg['api_key'] );
		if ( '' !== $key && '/' . $key . '.txt' === $path ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
			echo esc_html( $key );
			exit;
		}

		$rules = indexpilot_get_gone_rules();
		if ( empty( $rules ) ) {
			return;
		}
		$norm_path = untrailingslashit( strtolower( $path ) );
		if ( '' === $norm_path ) {
			return;
		}

		foreach ( $rules as $rule ) {
			$r = untrailingslashit( strtolower( $rule ) );
			if ( substr( $r, -1 ) === '*' ) {
				$prefix = rtrim( substr( $r, 0, -1 ), '/' );
				if ( '' !== $prefix && 0 === strpos( $norm_path, $prefix ) ) {
					self::send_410_response();
				}
			} elseif ( $r === $norm_path ) {
				self::send_410_response();
			}
		}
	}

	/**
	 * Terminate request cleanly with HTTP 410 Gone so search engines purge deleted pages quickly.
	 */
	private static function send_410_response() {
		status_header( 410 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		wp_die(
			esc_html__( 'This resource has been permanently removed (HTTP 410 Gone).', 'indexpilot' ),
			esc_html__( '410 Gone', 'indexpilot' ),
			array( 'response' => 410 )
		);
	}

	/**
	 * Emit safe X-Robots-Tag noindex headers on low-value crawl traps when enabled.
	 */
	public static function emit_crawl_headers() {
		$cfg = indexpilot_get_settings();
		$hit = ( ! empty( $cfg['noindex_feeds'] ) && is_feed() )
			|| ( ! empty( $cfg['noindex_search'] ) && is_search() )
			|| ( ! empty( $cfg['noindex_author'] ) && is_author() )
			|| ( ! empty( $cfg['noindex_date'] ) && is_date() );

		if ( $hit ) {
			header( 'X-Robots-Tag: noindex, follow', true );
		}
	}

	/**
	 * Auto-ping IndexNow whenever enabled post types transition into published state.
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Previous post status.
	 * @param \WP_Post $post       Post object.
	 */
	public static function on_post_publish( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		$cfg = indexpilot_get_settings();
		if ( empty( $cfg['auto_ping_publish'] ) ) {
			return;
		}
		$allowed = array_filter( array_map( 'trim', explode( ',', (string) $cfg['ping_types'] ) ) );
		if ( ! in_array( $post->post_type, $allowed, true ) ) {
			return;
		}
		if ( get_transient( 'indexpilot_ping_' . (int) $post->ID ) ) {
			return;
		}
		$permalink = get_permalink( $post->ID );
		if ( $permalink ) {
			set_transient( 'indexpilot_ping_' . (int) $post->ID, 1, 60 );
			self::submit_urls( array( $permalink ), 'auto:' . $old_status . '->publish' );
		}
	}

	/**
	 * Submit one or more URLs to IndexNow API cleanly and append to bounded audit ring log.
	 *
	 * @param array<int, string> $urls    List of canonical URLs on site host.
	 * @param string             $trigger Origin trigger description.
	 * @return array<string, mixed>
	 */
	public static function submit_urls( $urls, $trigger = 'manual' ) {
		$cfg      = indexpilot_get_settings();
		$key      = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $cfg['api_key'] );
		$host     = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$clean    = array();
		foreach ( (array) $urls as $u ) {
			$u = esc_url_raw( trim( (string) $u ) );
			if ( '' !== $u && (string) wp_parse_url( $u, PHP_URL_HOST ) === $host ) {
				$clean[] = $u;
			}
		}
		$clean = array_values( array_unique( $clean ) );
		if ( empty( $clean ) || '' === $key || '' === $host ) {
			return array(
				'ok'      => false,
				'code'    => 0,
				'count'   => 0,
				'message' => __( 'No valid same-host URLs or API key.', 'indexpilot' ),
			);
		}

		$payload = array(
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => home_url( '/' . $key . '.txt' ),
			'urlList'     => array_slice( $clean, 0, 500 ),
		);

		$res = wp_safe_remote_post(
			'https://api.indexnow.org/indexnow',
			array(
				'timeout' => 8,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode( $payload ),
			)
		);

		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$ok   = in_array( $code, array( 200, 202 ), true );
		$log  = get_option( INDEXPILOT_OPT_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'time'    => gmdate( 'Y-m-d H:i:s' ),
				'trigger' => sanitize_text_field( $trigger ),
				'code'    => $code,
				'count'   => count( $clean ),
				'sample'  => $clean[0],
			)
		);
		update_option( INDEXPILOT_OPT_LOG, array_slice( $log, 0, 40 ), false );

		return array(
			'ok'      => $ok,
			'code'    => $code,
			'count'   => count( $clean ),
			'message' => $ok
				/* translators: 1: HTTP status code, 2: submitted URL count. */
				? sprintf( __( 'IndexNow accepted HTTP %1$d (%2$d URL).', 'indexpilot' ), $code, count( $clean ) )
				/* translators: %d: HTTP status code returned. */
				: sprintf( __( 'IndexNow returned HTTP %d.', 'indexpilot' ), $code ),
		);
	}
}
