<?php
defined( 'ABSPATH' ) || exit;

/**
 * Two jobs that run on the website itself, so they need no paid service.
 *
 * DAILY looks for new grants on Grants.gov and the EU Funding & Tenders Portal, both free and public.
 * LINKS runs every hour and checks each grant's link once a day. Its database requests also
 * keep Supabase's free plan active, so the project isn't paused.
 */
class OLGE_GF_Jobs {

	const DAILY = 'olge_gf_daily_finder';
	const LINKS = 'olge_gf_check_links';

	const EU_OPEN = '31094502'; // The portal's code for a call that is open now. 31094501 is only announced.

	/** Roughly what one euro is worth. Used only to put EU grants in the right US$ amount filter. */
	const USD_PER_EUR = 1.15;

	/** A grant is listed only when its title matches one of these. */
	const TOPICS = array(
		'Clean energy'            => '/\b(renewable|solar|photovoltaics?|wind (energy|power|farm)|offshore wind|geothermal|hydropower|hydrogen|biofuels?|bioenergy|clean energy|energy efficien\w+|energy storage|wave and tidal|energy access|energy communit\w+|heat pumps?)\b/i',
		'Biodiversity'            => '/\b(biodiversity|wildlife|endangered species|threatened species|species recovery|habitats?|nature restoration|nature-based|ecosystems?|reforestation|forest (restoration|conservation|landscape)|invasive (alien )?species|pollinators?|wetlands?|conservation (partner|project|program|fund|grant)\w*)\b/i',
		'Climate adaptation'      => '/\b(climate (adaptation|resilien\w+|change adaptation|preparedness)|adaptation to climate|maladaptation|drought resilien\w+|flood resilien\w+|coastal resilien\w+|wildfire (resilien|preparedness|defen)\w*|extreme (weather|events))\b/i',
		'Ocean conservation'      => '/\b(oceans?|marine|coral reefs?|coastal (zone|habitat|restoration|ecosystem)\w*|fisher(y|ies)|estuar\w+|sea turtles?|mangroves?|seagrass)\b/i',
		'Sustainable agriculture' => '/\b(sustainable (agriculture|farming|food)|organic (farm\w*|agriculture|transition|research)|agroecolog\w+|agroforestry|soil health|regenerative|living soils?|(beginning|small|urban) farm\w*|specialty crop|farmers? market|local food)\b/i',
		'Clean transport'         => '/\b(zero[- ]emission|low[- ]emission (vehicle|transit|bus)\w*|electric (vehicle|bus|mobility|ferry|truck)\w*|e-?mobility|EV charging|clean (transport\w*|school bus\w*|ports?|vehicles?)|sustainable (mobility|transport\w*)|active transport\w*|heavy duty veh\w*|waterborne transport)\b/i',
	);

	/** Words that show a call is about something else, or isn't open to everyone. */
	const NOT_OURS = '/\b(cancer|clinical|disease|medical|medicine|health|drugs?|nuclear|cyber\w*|defen[cs]e|military|weapons?|fellowships?|scholarships?|sole source|single source|cooperative ecosystem studies units?|CESU|notice of intent|request for information|intent to award|limited competition)\b/i';

	public static function init(): void {
		add_action( self::DAILY, array( __CLASS__, 'find' ) );
		add_action( self::LINKS, array( __CLASS__, 'check_links' ) );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( strtotime( 'tomorrow 02:00 UTC' ), 'daily', self::DAILY );
		}
		if ( ! wp_next_scheduled( self::LINKS ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::LINKS );
		}
	}

	/** @return string[] The topics a title belongs to. */
	public static function topics( string $title ): array {
		return preg_match( self::NOT_OURS, $title ) ? array() : array_keys( array_filter( self::TOPICS, fn( $re ) => (bool) preg_match( $re, $title ) ) );
	}

	/** Funders' pages are HTML. This keeps the text and cuts it at the end of a sentence. */
	public static function summary( string $html, int $max = 700 ): string {
		$t = html_entity_decode( wp_strip_all_tags( preg_replace( '~<(/p|/li|/h\d|br)[^>]*>~i', ' ', html_entity_decode( $html, ENT_QUOTES | ENT_HTML5 ) ) ), ENT_QUOTES | ENT_HTML5 );
		$t = trim( preg_replace( '/[\s\x{00a0}\x{200b}\x{feff}]+/u', ' ', $t ) );
		if ( mb_strlen( $t ) <= $max ) {
			return $t;
		}
		$t   = mb_substr( $t, 0, $max );
		$end = max( (int) mb_strrpos( $t, '. ' ), (int) mb_strrpos( $t, '; ' ) );
		return $end > $max / 3 ? rtrim( mb_substr( $t, 0, $end ), ';' ) . '.' : preg_replace( '/\s+\S*$/u', '', $t ) . '…';
	}

	private static function agent(): string {
		return 'OLGE Green Grant Finder/' . OLGE_GF_VERSION . ' (' . home_url() . ')';
	}

	private static function json( string $url, ?string $body = null, string $type = 'application/json' ): ?array {
		$args = array( 'timeout' => 20, 'user-agent' => self::agent() );
		$res  = null === $body ? wp_remote_get( $url, $args ) : wp_remote_post( $url, $args + array( 'headers' => array( 'Content-Type' => $type ), 'body' => $body ) );
		$j    = is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		return is_array( $j ) ? $j : null;
	}

	// Finder ---------------------------------------------------------------------

	/** @return array|WP_Error What was found and added. */
	public static function find( $force = false ) {
		$s = OLGE_GF_Data::settings();
		if ( ! $s['finder'] && ! $force ) {
			OLGE_GF_Data::refresh(); // Grants that closed yesterday still have to leave the cached page.
			return array( 'added' => 0, 'names' => array() );
		}
		$known = OLGE_GF_Data::call( 'finder_known' );
		if ( is_wp_error( $known ) ) {
			return $known;
		}
		$known = array_flip( $known['refs'] );
		$limit = max( 1, min( 20, (int) $s['finder_limit'] ) );
		$names = array();
		$added = 0;
		// The sources share the day's limit. If one has little to offer, the other gets the rest.
		foreach ( array( 'eu' => (int) ceil( $limit / 2 ), 'grants.gov' => $limit ) as $source => $upto ) {
			$list = 'eu' === $source ? self::eu_list() : self::us_list();
			$note = null === $list ? 'No answer from this source. The next run tries again.' : '';
			$todo = array();
			foreach ( (array) $list as $ref => $title ) {
				if ( ! isset( $known[ $ref ] ) && self::topics( $title ) ) {
					$todo[ $ref ] = $title;
				}
			}
			$items = array();
			$tries = 0;
			foreach ( self::mix( $todo ) as $ref ) {
				if ( $added + count( $items ) >= $upto || ++$tries > $limit * 4 ) {
					break;
				}
				$item = 'eu' === $source ? self::eu_item( substr( $ref, 3 ) ) : self::us_item( substr( $ref, 3 ) );
				if ( $item ) {
					$items[] = $item + array( 'sectors' => self::topics( $item['title'] ), 'source' => $source, 'source_ref' => $ref, 'status' => 'approved' );
				}
			}
			$r = OLGE_GF_Data::call( 'finder_add', array( 'job' => $source, 'seen' => count( $todo ), 'items' => $items, 'note' => $note ?: ( $items ? '' : 'Nothing new that fits.' ) ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$added += $r['added'];
			$names  = array_merge( $names, array_column( $items, 'title' ) );
		}
		OLGE_GF_Data::refresh();
		return array( 'added' => $added, 'names' => $names );
	}

	/** Takes one from each topic in turn, so a day's grants aren't all about the same thing. */
	private static function mix( array $todo ): array {
		$by = array();
		foreach ( $todo as $ref => $title ) {
			$by[ self::topics( $title )[0] ][] = $ref;
		}
		$out = array();
		while ( $by ) {
			foreach ( array_keys( $by ) as $t ) {
				$out[] = array_shift( $by[ $t ] );
				if ( ! $by[ $t ] ) {
					unset( $by[ $t ] );
				}
			}
		}
		return $out;
	}

	/** @return array<string,string>|null Reference => title. */
	private static function us_list(): ?array {
		$j = self::json( 'https://api.grants.gov/v1/api/search2', wp_json_encode( array( 'oppStatuses' => 'posted', 'fundingCategories' => 'ENV|EN|AG|NR', 'rows' => 500 ) ) );
		if ( ! isset( $j['data']['oppHits'] ) ) {
			return null;
		}
		$out = array();
		foreach ( $j['data']['oppHits'] as $o ) {
			$out[ 'us:' . $o['id'] ] = html_entity_decode( (string) $o['title'], ENT_QUOTES | ENT_HTML5 );
		}
		return $out;
	}

	private static function us_item( string $id ): ?array {
		$j = self::json( 'https://api.grants.gov/v1/api/fetchOpportunity', wp_json_encode( array( 'opportunityId' => (int) $id ) ) );
		$o = $j['data'] ?? array();
		$s = $o['synopsis'] ?? array();
		if ( ! $s ) {
			return null;
		}
		// Grants.gov's applicant codes. States, counties and tribes have no match here, so grants only for them are left out.
		$map = array( '12' => 'NGOs', '13' => 'NGOs', '20' => 'Research institutions', '06' => 'Research institutions', '21' => 'Individuals', '22' => 'SMEs', '23' => 'SMEs', '99' => 'any' );
		$who = array_unique( array_filter( array_map( fn( $t ) => $map[ str_pad( (string) $t['id'], 2, '0', STR_PAD_LEFT ) ] ?? '', $s['applicantTypes'] ?? array() ) ) );
		if ( in_array( 'any', $who, true ) ) {
			$who = self::us_anyone( self::summary( (string) ( $s['applicantEligibilityDesc'] ?? '' ), 5000 ) );
		}
		$who = array_values( $who );
		$end = strtotime( preg_replace( '/ \d\d:\d\d:\d\d [AP]M \w+$/', '', (string) ( $s['responseDate'] ?? '' ) ) );
		$text = self::summary( (string) ( $s['synopsisDesc'] ?? '' ) );
		// Without a closing date we can't tell when to take it down. Embassies' grants are for one country we can't read reliably.
		if ( ! $who || ! $end || $end < time() + 2 * DAY_IN_SECONDS || mb_strlen( $text ) < 80 || str_starts_with( (string) ( $o['owningAgencyCode'] ?? '' ), 'DOS' ) || preg_match( '/sole source|single source|notice of intent|will not be competed|not accepting (unsolicited )?applications/i', $text ) ) {
			return null;
		}
		$n    = fn( $k ) => is_numeric( $s[ $k ] ?? null ) && $s[ $k ] > 0 ? (float) $s[ $k ] : null;
		$min  = $n( 'awardFloor' );
		$max  = $n( 'awardCeiling' );
		return array(
			'title'       => self::title( (string) $o['opportunityTitle'] ),
			'provider'    => self::us_agency( $o ),
			'description' => $text,
			'amount_min'  => null !== $min && null !== $max && $min > $max ? null : $min,
			'amount_max'  => $max,
			'regions'     => array( 'North America' ),
			'countries'   => 'United States',
			'eligibility' => $who,
			'deadline'    => gmdate( 'Y-m-d', $end ),
			'url'         => 'https://www.grants.gov/search-results-detail/' . (int) $id,
		);
	}

	/**
	 * "Unrestricted" on Grants.gov often comes with a note that only states or tribes can apply, so the note decides.
	 *
	 * @return string[]
	 */
	private static function us_anyone( string $note ): array {
		$all  = array(
			'NGOs'                  => '/non-?\s?profit|501\s?\(c\)|non-?governmental/i',
			'SMEs'                  => '/(?<!non-)(?<!non)(?<!not-)\bfor-?\s?profit|commercial|small business|private (sector|entit|compan)|\bbusinesses\b/i',
			'Individuals'           => '/\bindividuals\b/i',
			'Research institutions' => '/universit|higher education|\bcolleges?\b|research (institut|organi)/i',
		);
		$note = trim( implode( ' ', preg_grep( '/not eligible|ineligible|may not apply|cannot apply/i', preg_split( '/(?<=[.;])\s+/', $note ), PREG_GREP_INVERT ) ) );
		return '' === $note ? array_keys( $all ) : array_keys( array_filter( $all, fn( $re ) => (bool) preg_match( $re, $note ) ) );
	}

	/** Some agencies put a staff member's name in the agency field. The department's name is used then. */
	private static function us_agency( array $o ): string {
		$name = (string) ( $o['synopsis']['agencyName'] ?? '' );
		if ( '' === $name || preg_match( '/Grantor|Specialist|Officer/i', $name ) ) {
			$name = (string) ( $o['topAgencyDetails']['agencyName'] ?? 'United States government' );
		}
		return self::title( $name );
	}

	/** Titles in capitals are hard to read. */
	private static function title( string $t ): string {
		$t = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $t, ENT_QUOTES | ENT_HTML5 ) ) );
		return mb_substr( $t === mb_strtoupper( $t ) ? ucwords( mb_strtolower( $t ) ) : $t, 0, 200 );
	}

	/** @return array<string,string>|null Reference => title. */
	private static function eu_list(): ?array {
		$words = array( 'biodiversity', 'renewable energy', 'ocean', 'climate adaptation', 'agroecology soil', 'zero-emission transport', 'nature restoration', 'clean energy' );
		$out   = array();
		$ok    = false;
		$mark  = 'olge' . wp_generate_password( 16, false );
		$part  = fn( $name, $data ) => "--$mark\r\nContent-Disposition: form-data; name=\"$name\"; filename=\"$name.json\"\r\nContent-Type: application/json\r\n\r\n" . wp_json_encode( $data ) . "\r\n";
		$query = array( 'bool' => array( 'must' => array( array( 'terms' => array( 'type' => array( '1', '2', '8' ) ) ), array( 'terms' => array( 'status' => array( self::EU_OPEN ) ) ) ) ) );
		foreach ( $words as $w ) {
			$j = self::json( 'https://api.tech.ec.europa.eu/search-api/prod/rest/search?apiKey=SEDIA&pageSize=50&pageNumber=1&text=' . rawurlencode( $w ), $part( 'query', $query ) . $part( 'languages', array( 'en' ) ) . "--$mark--\r\n", 'multipart/form-data; boundary=' . $mark );
			$ok = $ok || isset( $j['results'] );
			foreach ( $j['results'] ?? array() as $r ) {
				$m  = $r['metadata'] ?? array();
				$id = (string) ( $m['identifier'][0] ?? '' );
				// The portal still calls some 2023 calls open, so the date decides. IBA and co-funded partnerships are for named partners.
				if ( preg_match( '/^[A-Z][\w-]+$/i', $id ) && ! preg_match( '/-IBA|European partnership|co-?fund/i', $id . ' ' . ( $m['title'][0] ?? '' ) ) && substr( (string) max( $m['deadlineDate'] ?? array( '' ) ), 0, 10 ) > gmdate( 'Y-m-d' ) ) {
					$out[ 'eu:' . $id ] = trim( (string) $m['title'][0] );
				}
			}
		}
		return $ok ? $out : null;
	}

	private static function eu_item( string $id ): ?array {
		$t = self::json( 'https://ec.europa.eu/info/funding-tenders/opportunities/data/topicDetails/' . strtolower( rawurlencode( $id ) ) . '.json' )['TopicDetails'] ?? null;
		if ( ! $t ) {
			return null;
		}
		$ends = array();
		foreach ( $t['actions'] ?? array() as $a ) {
			if ( self::EU_OPEN === (string) ( $a['status']['id'] ?? '' ) ) {
				$ends = array_merge( $ends, $a['deadlineDates'] ?? array() );
			}
		}
		$ends = array_filter( array_map( fn( $ms ) => (int) ( $ms / 1000 ), $ends ), fn( $x ) => $x > time() + 2 * DAY_IN_SECONDS );
		// "Scope" says what the call is about. The part before it lists the outcomes the EU expects.
		$parts = preg_split( '~(<[^>]+>|\s|&nbsp;)*(Expected Outcomes?|Scope|Expected Impact)\s*:?\s*(</[^>]+>\s*)*:?~', (string) ( $t['description'] ?? '' ), 4 );
		$text  = self::summary( (string) ( preg_match( '~\bScope\s*:?\s*<~', (string) ( $t['description'] ?? '' ) ) && isset( $parts[2] ) ? $parts[2] : $parts[ count( $parts ) > 1 ? 1 : 0 ] ) );
		if ( ! $ends || mb_strlen( $text ) < 80 ) {
			return null;
		}
		$min = null;
		$max = null;
		foreach ( $t['budgetOverviewJSONItem']['budgetTopicActionMap'] ?? array() as $rows ) {
			foreach ( $rows as $b ) {
				if ( str_starts_with( (string) $b['action'], $id . ' ' ) && ! empty( $b['maxContribution'] ) ) {
					$min = min( $min ?? INF, (float) ( $b['minContribution'] ?: $b['maxContribution'] ) );
					$max = max( $max ?? 0, (float) $b['maxContribution'] );
				}
			}
		}
		$eur    = fn( $n ) => number_format( $n );
		$africa = (bool) preg_match( '/\bAfrica/i', $t['title'] );
		return array(
			'title'       => self::title( (string) $t['title'] ),
			'provider'    => 'European Commission' . ( ! empty( $t['frameworkProgramme']['description'] ) ? ', ' . trim( preg_replace( '/\s*\(.*\)$/', '', $t['frameworkProgramme']['description'] ) ) : '' ),
			'description' => $text,
			'amount_text' => null === $max ? null : 'EUR ' . ( $min < $max ? $eur( $min ) . ' to ' : '' ) . $eur( $max ) . ' per project',
			'amount_min'  => null === $max ? null : round( $min * self::USD_PER_EUR ),
			'amount_max'  => null === $max ? null : round( $max * self::USD_PER_EUR ),
			'regions'     => $africa ? array( 'Europe', 'Sub-Saharan Africa' ) : array( 'Europe' ),
			'countries'   => 'EU member states and countries linked to the programme. See the call for others.',
			'eligibility' => array( 'NGOs', 'SMEs', 'Research institutions' ),
			'deadline'    => gmdate( 'Y-m-d', min( $ends ) ),
			'url'         => 'https://ec.europa.eu/info/funding-tenders/opportunities/portal/screen/opportunities/topic-details/' . $id,
		);
	}

	// Links -------------------------------------------------------------------------

	/** @return array|WP_Error */
	public static function check_links() {
		$due = OLGE_GF_Data::call( 'links_due' );
		update_option( 'olge_gf_last_check', array( time(), is_wp_error( $due ) ? $due->get_error_message() : 'ok' ), false );
		if ( is_wp_error( $due ) || ! $due ) {
			return $due;
		}
		$items = array();
		$stop  = time() + 60;
		foreach ( $due as $g ) {
			if ( time() > $stop ) {
				break; // The next hourly run carries on.
			}
			$why     = self::broken( $g['url'] );
			$items[] = array( 'id' => $g['id'], 'ok' => '' === $why, 'why' => $why );
		}
		$r = OLGE_GF_Data::call( 'links_done', array( 'items' => $items ) );
		if ( ! is_wp_error( $r ) && $r['removed'] ) {
			OLGE_GF_Data::refresh();
			$to = OLGE_GF_Data::settings()['notify'];
			if ( is_email( $to ) ) {
				wp_mail( $to, 'Grants taken off the list: broken link', $r['removed'] . " grant(s) had a link that failed three daily checks in a row. They are waiting for review:\n" . admin_url( 'admin.php?page=olge-grant-finder&status=pending' ) );
			}
		}
		return is_wp_error( $r ) ? $r : $r + array( 'checked' => count( $items ), 'failed' => count( array_filter( $items, fn( $i ) => ! $i['ok'] ) ) );
	}

	/** Empty when the page is there, otherwise the reason. A site that refuses robots (403, 429) still counts as there. */
	public static function broken( string $url ): string {
		$res = wp_safe_remote_get( $url, array( 'timeout' => 10, 'redirection' => 5, 'limit_response_size' => 50000, 'user-agent' => 'Mozilla/5.0 (compatible; ' . self::agent() . ')' ) );
		if ( is_wp_error( $res ) ) {
			return 'the site did not answer';
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		return in_array( $code, array( 404, 410 ), true ) || $code >= 500 ? 'page error ' . $code : '';
	}
}
