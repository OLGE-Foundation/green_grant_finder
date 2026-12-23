<?php
defined( 'ABSPATH' ) || exit;

/** Settings, fixed lists and the connection to the database. */
class OLGE_GF_Data {

	const OPTION = 'olge_gf_settings';
	const CACHE  = 'olge_gf_directory';
	const BACKUP = 'olge_gf_directory_backup';
	const COOKIE = 'olge_gf_session';

	const SECTORS     = array( 'Clean energy', 'Biodiversity', 'Climate adaptation', 'Ocean conservation', 'Sustainable agriculture', 'Clean transport' );
	const REGIONS     = array( 'Global', 'South Asia', 'Sub-Saharan Africa', 'Latin America', 'Europe', 'Southeast Asia', 'North America', 'Middle East & North Africa' );
	const ELIGIBILITY = array( 'NGOs', 'Startups', 'SMEs', 'Individuals', 'Research institutions' );
	const AMOUNTS     = array( 'under_50k' => 'Under $50K', '50k_500k' => '$50K to $500K', 'over_500k' => '$500K and above', 'unstated' => 'Amount not stated' );
	const SORTS       = array( 'deadline' => 'Closing soonest', 'amount' => 'Largest amount', 'new' => 'Newest added' );

	public static function settings(): array {
		return wp_parse_args(
			(array) get_option( self::OPTION, array() ),
			array(
				'url'          => '',
				'key'          => '',
				'token'        => '',
				'page_id'      => 0,
				'preview'      => 1,
				'notify'       => get_option( 'admin_email' ),
				'finder'       => 1,
				'finder_limit' => 5,
				'band_image'   => '',
			)
		);
	}

	/**
	 * Calls the database. Runs only on the server: the secret never reaches a browser.
	 *
	 * @return array|WP_Error
	 */
	public static function call( string $action, array $data = array() ) {
		$s = self::settings();
		if ( ! $s['url'] || ! $s['token'] ) {
			return new WP_Error( 'olge_gf_setup', 'The grant finder is not connected to its database yet.' );
		}
		$res = wp_remote_post(
			rtrim( $s['url'], '/' ) . '/rest/v1/rpc/gf_api',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type' => 'application/json',
					'apikey'       => $s['key'],
				),
				'body'    => wp_json_encode(
					array(
						'p_token'  => $s['token'],
						'p_action' => $action,
						'p_data'   => (object) $data,
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code ) {
			return new WP_Error( 'olge_gf_db', 'Database error ' . $code . ': ' . ( is_array( $body ) ? ( $body['message'] ?? '' ) : '' ) );
		}
		return is_array( $body ) ? $body : array();
	}

	/** Every open grant. Cached, with the last good copy kept in case the database is unreachable. */
	public static function grants(): array {
		$list = get_transient( self::CACHE );
		if ( ! is_array( $list ) ) {
			$r = self::call( 'directory' );
			if ( is_wp_error( $r ) || ! isset( $r['grants'] ) ) {
				$list = get_option( self::BACKUP );
				$list = is_array( $list ) ? $list : array();
				set_transient( self::CACHE, $list, MINUTE_IN_SECONDS );
			} else {
				$list = $r['grants'];
				set_transient( self::CACHE, $list, 10 * MINUTE_IN_SECONDS );
				update_option( self::BACKUP, $list, false );
			}
		}
		// The saved copy can be older than a closing date.
		return array_values( array_filter( $list, fn( $g ) => ! self::closed( $g ) ) );
	}

	public static function closed( array $g ): bool {
		return $g['deadline'] && $g['deadline'] < gmdate( 'Y-m-d' );
	}

	/** One grant by its address. Closed grants still have a page, so shared links keep working. */
	public static function find( string $slug ): ?array {
		foreach ( self::grants() as $g ) {
			if ( $g['slug'] === $slug ) {
				return $g;
			}
		}
		$key = 'olge_gf_one_' . md5( $slug );
		$g   = get_transient( $key );
		if ( false === $g ) {
			$g = self::call( 'grant', array( 'slug' => $slug ) );
			$g = is_wp_error( $g ) ? array() : $g;
			set_transient( $key, $g, 10 * MINUTE_IN_SECONDS );
		}
		return $g ?: null;
	}

	/** Call after any change that visitors should see. */
	public static function refresh(): void {
		delete_transient( self::CACHE );
		do_action( 'litespeed_purge', 'olge_gf' );
		$page = (int) self::settings()['page_id'];
		if ( $page ) {
			do_action( 'litespeed_purge_post', $page );
			clean_post_cache( $page );
		}
	}

	public static function finder_url( array $args = array() ): string {
		$page = (int) self::settings()['page_id'];
		$url  = $page ? (string) get_permalink( $page ) : home_url( '/' );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	public static function grant_url( string $slug ): string {
		return home_url( '/grant/' . $slug . '/' );
	}

	/** The funder's own words where we have them, otherwise the range in US dollars. */
	public static function amount( array $g ): string {
		if ( $g['amount_text'] ) {
			return $g['amount_text'];
		}
		$usd = fn( $n ) => 'US$' . number_format( (float) $n );
		$a   = $g['amount_min'];
		$b   = $g['amount_max'];
		if ( null !== $a && null !== $b ) {
			return (float) $a === (float) $b ? $usd( $a ) : $usd( $a ) . ' to ' . $usd( $b );
		}
		return null !== $b ? 'Up to ' . $usd( $b ) : ( null !== $a ? 'From ' . $usd( $a ) : 'Not stated' );
	}

	public static function date( string $ymd ): string {
		return date_i18n( 'j M Y', strtotime( $ymd . ' 12:00 UTC' ) );
	}

	public static function related( array $grant, int $max = 3 ): array {
		$scored = array();
		foreach ( self::grants() as $g ) {
			if ( $g['id'] === $grant['id'] ) {
				continue;
			}
			$score = 3 * count( array_intersect( $g['sectors'], $grant['sectors'] ) ) + 2 * count( array_intersect( $g['regions'], $grant['regions'] ) ) + count( array_intersect( $g['eligibility'], $grant['eligibility'] ) );
			if ( array_intersect( $g['sectors'], $grant['sectors'] ) ) {
				$scored[] = array( $score, $g );
			}
		}
		usort( $scored, fn( $a, $b ) => $b[0] <=> $a[0] ?: strcmp( $a[1]['title'], $b[1]['title'] ) );
		return array_column( array_slice( $scored, 0, $max ), 1 );
	}
}
