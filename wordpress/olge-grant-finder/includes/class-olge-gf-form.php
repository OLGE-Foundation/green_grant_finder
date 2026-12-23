<?php
defined( 'ABSPATH' ) || exit;

/** The grant form and its checks, shared by funders and the admin. */
class OLGE_GF_Form {

	/**
	 * Cleans and checks form input.
	 *
	 * @return array{0:array,1:array} Clean data, and errors by field.
	 */
	public static function clean( array $in, string $mode ): array {
		$in    = wp_unslash( $in );
		$err   = array();
		$admin = 'admin' === $mode;
		$raw   = fn( $k ) => is_string( $in[ $k ] ?? null ) ? trim( $in[ $k ] ) : '';
		$txt   = fn( $k, $max = 200 ) => mb_substr( sanitize_text_field( $raw( $k ) ), 0, $max );
		$many  = fn( $k, $list ) => array_values( array_intersect( $list, array_map( 'wp_unslash', array_filter( (array) ( $in[ $k ] ?? array() ), 'is_string' ) ) ) );

		$d = array(
			'title'         => $txt( 'title', 200 ),
			'provider'      => $txt( 'provider', 150 ),
			'description'   => mb_substr( sanitize_textarea_field( $raw( 'description' ) ), 0, 3000 ),
			'countries'     => $txt( 'countries', 300 ),
			'sectors'       => $many( 'sectors', OLGE_GF_Data::SECTORS ),
			'regions'       => $many( 'regions', OLGE_GF_Data::REGIONS ),
			'eligibility'   => $many( 'eligibility', OLGE_GF_Data::ELIGIBILITY ),
			'contact_email' => sanitize_email( $raw( 'contact_email' ) ),
			'notes'         => mb_substr( sanitize_textarea_field( $raw( 'notes' ) ), 0, 1000 ),
		);
		if ( $admin ) {
			$d['amount_text'] = $txt( 'amount_text', 200 );
		}
		foreach ( array(
			'title'       => 'Enter the name of the grant.',
			'provider'    => 'Enter the organisation that gives the grant.',
			'description' => 'Describe what the grant pays for.',
			'sectors'     => 'Tick at least one topic.',
			'regions'     => 'Tick at least one region.',
			'eligibility' => 'Tick who can apply.',
		) as $k => $m ) {
			if ( ! $d[ $k ] ) {
				$err[ $k ] = $m;
			}
		}
		if ( ! is_email( $d['contact_email'] ) && ! ( $admin && '' === $raw( 'contact_email' ) ) ) {
			$err['contact_email'] = 'Enter a valid email address.';
		}

		$url = $raw( 'url' );
		if ( '' !== $url && ! preg_match( '~^https?://~i', $url ) ) {
			$url = 'https://' . $url;
		}
		$d['url'] = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! $d['url'] || strlen( $d['url'] ) > 800 || ! str_contains( (string) wp_parse_url( $d['url'], PHP_URL_HOST ), '.' ) ) {
			$err['url'] = 'Enter a full web address, such as https://example.org/grant.';
		}

		foreach ( array( 'amount_min', 'amount_max' ) as $k ) {
			$n       = str_replace( array( ',', ' ', '$' ), '', $raw( $k ) );
			$d[ $k ] = $n;
			if ( '' !== $n && ( ! preg_match( '/^\d{1,12}(\.\d+)?$/', $n ) ) ) {
				$err[ $k ] = 'Enter a number, such as 25000.';
			}
		}
		if ( ! isset( $err['amount_min'], $err['amount_max'] ) && '' !== $d['amount_min'] && '' !== $d['amount_max'] && (float) $d['amount_min'] > (float) $d['amount_max'] ) {
			$err['amount_max'] = 'The largest amount must be at least the smallest amount.';
		}

		$v             = $raw( 'deadline' );
		$date          = DateTime::createFromFormat( '!Y-m-d', $v );
		$d['deadline'] = $date && $date->format( 'Y-m-d' ) === $v ? $v : '';
		if ( '' !== $v && ( ! $d['deadline'] || ( ! $admin && $v < gmdate( 'Y-m-d' ) ) ) ) {
			$err['deadline'] = $admin ? 'Enter a valid date.' : 'Choose a date from today onwards.';
		}
		return array( $d, $err );
	}

	public static function fields( array $g, string $mode ): void {
		$admin = 'admin' === $mode;
		$val   = fn( $k ) => (string) ( $g[ $k ] ?? '' );
		$num   = fn( $k ) => isset( $g[ $k ] ) ? rtrim( rtrim( number_format( (float) $g[ $k ], 2, '.', '' ), '0' ), '.' ) : '';
		$req   = ' <span class="gf-req">(required)</span>';
		$field = function ( string $k, string $label, string $input, string $class = '', string $hint = '' ) {
			echo '<div class="gf-field ' . esc_attr( $class ) . '" data-field="' . esc_attr( $k ) . '"><label for="gff-' . esc_attr( $k ) . '">' . $label . '</label>' . $input . ( $hint ? '<p class="gf-hint" id="gff-' . esc_attr( $k ) . '-hint">' . esc_html( $hint ) . '</p>' : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built below from escaped values.
		};
		$input = fn( $k, $value, $attrs ) => '<input id="gff-' . $k . '" name="' . $k . '" value="' . esc_attr( $value ) . '" ' . $attrs . '>';
		$ticks = function ( string $k, string $legend, array $list ) use ( $g, $req ) {
			echo '<fieldset class="gf-field gf-wide gf-checks" data-field="' . esc_attr( $k ) . '"><legend>' . esc_html( $legend ) . $req . '</legend><div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $list as $x ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $k ) . '[]" value="' . esc_attr( $x ) . '"' . checked( in_array( $x, $g[ $k ] ?? array(), true ), true, false ) . '> ' . esc_html( $x ) . '</label>';
			}
			echo '</div></fieldset>';
		};

		echo '<div class="gf-grid">';
		$field( 'title', 'Grant name' . $req, $input( 'title', $val( 'title' ), 'maxlength="200" required' ), 'gf-wide' );
		$field( 'provider', 'Organisation giving the grant' . $req, $input( 'provider', $val( 'provider' ), 'maxlength="150" required' ) );
		$field( 'contact_email', $admin ? 'Contact email, not published' : 'Your email, not published' . $req, $input( 'contact_email', $val( 'contact_email' ), 'type="email" autocomplete="email"' . ( $admin ? '' : ' required' ) ) );
		$field( 'description', 'What does it pay for?' . $req, '<textarea id="gff-description" name="description" rows="5" maxlength="3000" required>' . esc_textarea( $val( 'description' ) ) . '</textarea>', 'gf-wide' );
		$field( 'url', 'Web page for applying' . $req, $input( 'url', $val( 'url' ), 'inputmode="url" placeholder="https://" required' ), 'gf-wide' );
		$field( 'amount_min', 'Smallest amount in US$', $input( 'amount_min', $num( 'amount_min' ), 'inputmode="numeric" placeholder="10000"' ) );
		$field( 'amount_max', 'Largest amount in US$', $input( 'amount_max', $num( 'amount_max' ), 'inputmode="numeric" placeholder="50000"' ) );
		if ( $admin ) {
			$field( 'amount_text', 'Amount as shown to visitors', $input( 'amount_text', $val( 'amount_text' ), 'maxlength="200"' ), 'gf-wide', 'Use the funder\'s own currency, such as EUR 60,000 to 200,000. Leave empty to show the US$ amounts.' );
		}
		$field( 'deadline', 'Closing date', $input( 'deadline', $val( 'deadline' ), 'type="date" aria-describedby="gff-deadline-hint"' ), '', 'Leave empty if it is open all year.' );
		$field( 'countries', 'Countries', $input( 'countries', $val( 'countries' ), 'maxlength="300" placeholder="Kenya, Uganda" aria-describedby="gff-countries-hint"' ), '', 'Only if it is limited to certain countries.' );
		$ticks( 'sectors', 'Topics', OLGE_GF_Data::SECTORS );
		$ticks( 'regions', 'Regions', OLGE_GF_Data::REGIONS );
		$ticks( 'eligibility', 'Who can apply', OLGE_GF_Data::ELIGIBILITY );
		$field( 'notes', $admin ? 'Notes, not published' : 'Anything else we should know?', '<textarea id="gff-notes" name="notes" rows="2" maxlength="1000">' . esc_textarea( $val( 'notes' ) ) . '</textarea>', 'gf-wide' );
		echo '</div>';
	}
}
