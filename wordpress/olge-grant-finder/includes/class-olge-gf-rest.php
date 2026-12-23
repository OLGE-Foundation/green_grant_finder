<?php
defined( 'ABSPATH' ) || exit;

/** What the page's script can send: new grants, sign-in requests and saved grants. */
class OLGE_GF_Rest {

	public static function init(): void {
		add_action(
			'rest_api_init',
			function () {
				foreach ( array( 'submit', 'login', 'me', 'save', 'logout', 'delete' ) as $r ) {
					register_rest_route(
						'olge-gf/v1',
						'/' . $r,
						array(
							'methods'             => 'POST',
							'callback'            => array( __CLASS__, $r ),
							// Open to visitors. Saved grants need the sign-in cookie, which browsers only send from this site (SameSite=Lax).
							'permission_callback' => '__return_true',
						)
					);
				}
			}
		);
	}

	private static function reply( array $data, int $code = 200 ): WP_REST_Response {
		$r = new WP_REST_Response( $data, $code );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/** True once an address has sent more than $max in an hour. Only a hash of the address is kept. */
	private static function too_many( string $what, int $max ): bool {
		$key = 'olge_gf_rl_' . $what . '_' . substr( wp_hash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ), 0, 16 ); // phpcs:ignore
		$n   = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, HOUR_IN_SECONDS );
		return $n > $max;
	}

	private static function busy(): WP_REST_Response {
		return self::reply( array( 'message' => 'Too many tries. Please wait an hour and try again.' ), 429 );
	}

	private static function down( WP_Error $e ): WP_REST_Response {
		error_log( 'OLGE Grant Finder: ' . $e->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		return self::reply( array( 'message' => 'We could not reach the database just now. Please try again in a minute.' ), 503 );
	}

	public static function submit( WP_REST_Request $q ): WP_REST_Response {
		$in = $q->get_body_params();
		if ( ! empty( $in['website_confirm'] ) ) {
			return self::reply( array( 'ok' => true ) ); // Only bots fill this in.
		}
		if ( self::too_many( 'submit', 10 ) ) {
			return self::busy();
		}
		list( $d, $err ) = OLGE_GF_Form::clean( wp_slash( $in ), 'submit' );
		if ( empty( $in['consent'] ) ) {
			$err['consent'] = 'Tick the box to continue.';
		}
		if ( $err ) {
			return self::reply( array( 'errors' => $err ), 422 );
		}
		$r = OLGE_GF_Data::call( 'submit', $d + array( 'consent' => true ) );
		if ( is_wp_error( $r ) ) {
			return self::down( $r );
		}
		if ( ! empty( $r['duplicate'] ) ) {
			return self::reply( array( 'duplicate' => true, 'url' => $r['slug'] ? OLGE_GF_Data::grant_url( $r['slug'] ) : null ), 409 );
		}
		$to = OLGE_GF_Data::settings()['notify'];
		if ( is_email( $to ) ) {
			wp_mail( $to, 'New grant to review: ' . $d['title'], "{$d['title']}\n{$d['provider']}\n{$d['url']}\n\n{$d['description']}\n\nReview it: " . admin_url( 'admin.php?page=olge-grant-finder&edit=' . (int) $r['id'] ) );
		}
		return self::reply( array( 'ok' => true ) );
	}

	/** Emails a one-time sign-in link. The same link makes the account on the first visit. */
	public static function login( WP_REST_Request $q ): WP_REST_Response {
		$email = sanitize_email( (string) $q['email'] );
		if ( ! is_email( $email ) ) {
			return self::reply( array( 'errors' => array( 'email' => 'Enter a valid email address.' ) ), 422 );
		}
		if ( self::too_many( 'login', 10 ) ) {
			return self::busy();
		}
		$key = bin2hex( random_bytes( 32 ) );
		$r   = OLGE_GF_Data::call( 'login_start', array( 'email' => $email, 'token_hash' => hash( 'sha256', $key ), 'grant_id' => (int) $q['grant_id'] ?: null ) );
		if ( is_wp_error( $r ) ) {
			return self::down( $r );
		}
		if ( ! empty( $r['limited'] ) ) {
			return self::reply( array( 'message' => 'We already sent several links to this address. Use the newest one, or wait an hour.' ), 429 );
		}
		$link = add_query_arg( 'key', $key, home_url( '/grant-sign-in/' ) );
		$sent = wp_mail( $email, 'Your sign-in link for Green Grant Finder', "Open this link to sign in to Green Grant Finder and see your saved grants:\n\n$link\n\nThe link works once, for one hour. If you didn't ask for it, you can ignore this email and nothing will happen.\n\nOLGE Foundation\n" . home_url() );
		return $sent ? self::reply( array( 'ok' => true ) ) : self::reply( array( 'message' => 'We could not send the email just now. Please try again in a few minutes.' ), 503 );
	}

	private static function session( string $action, array $data = array() ): WP_REST_Response {
		$key = (string) ( $_COOKIE[ OLGE_GF_Data::COOKIE ] ?? '' ); // phpcs:ignore WordPress.Security -- only its hash is used.
		if ( ! $key ) {
			return self::reply( array( 'signed_in' => false ) );
		}
		$r = OLGE_GF_Data::call( $action, $data + array( 'session_hash' => hash( 'sha256', $key ) ) );
		if ( is_wp_error( $r ) ) {
			return self::down( $r );
		}
		if ( isset( $r['error'] ) || in_array( $action, array( 'logout', 'account_delete' ), true ) ) {
			self::cookie( '', time() - DAY_IN_SECONDS );
			return self::reply( array( 'signed_in' => false ) );
		}
		return self::reply( array( 'signed_in' => true, 'email' => $r['email'], 'saved' => $r['saved'] ) );
	}

	public static function cookie( string $value, int $expires ): void {
		setcookie( OLGE_GF_Data::COOKIE, $value, array( 'expires' => $expires, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	}

	public static function me(): WP_REST_Response {
		return self::session( 'me' );
	}

	public static function save( WP_REST_Request $q ): WP_REST_Response {
		return self::session( 'save', array( 'grant_id' => (int) $q['grant_id'], 'on' => (bool) (int) $q['on'] ) );
	}

	public static function logout(): WP_REST_Response {
		return self::session( 'logout' );
	}

	public static function delete(): WP_REST_Response {
		return self::session( 'account_delete' );
	}
}
