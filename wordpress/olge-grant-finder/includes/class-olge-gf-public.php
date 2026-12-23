<?php
defined( 'ABSPATH' ) || exit;

/** The finder, the page of each grant and the sign-in page. */
class OLGE_GF_Public {

	const PAGE = 24;

	private static ?array $grant = null;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'routes' ) );
		add_filter( 'query_vars', fn( $v ) => array_merge( $v, array( 'gf_grant', 'gf_signin', 'gf_sitemap' ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 1 );
		add_shortcode( 'olge_grant_finder', array( __CLASS__, 'finder' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 99 );
		add_filter( 'wpseo_robots', array( __CLASS__, 'yoast_robots' ) );
		add_filter( 'wpseo_sitemap_index', array( __CLASS__, 'sitemap_index' ) );
		add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( __CLASS__, 'sitemap_exclude' ) );
	}

	public static function routes(): void {
		add_rewrite_rule( '^grant/([a-z0-9-]+)/?$', 'index.php?gf_grant=$matches[1]', 'top' );
		add_rewrite_rule( '^grant-sign-in/?$', 'index.php?gf_signin=1', 'top' );
		add_rewrite_rule( '^green-grants\.xml$', 'index.php?gf_sitemap=1', 'top' );
	}

	private static function on_finder(): bool {
		$page = (int) OLGE_GF_Data::settings()['page_id'];
		return $page && is_page( $page );
	}

	private static function is_ours(): bool {
		return get_query_var( 'gf_grant' ) || get_query_var( 'gf_signin' ) || self::on_finder();
	}

	private static function hide_from_search(): bool {
		return self::is_ours() && ( OLGE_GF_Data::settings()['preview'] || get_query_var( 'gf_signin' ) || ( self::$grant && OLGE_GF_Data::closed( self::$grant ) ) );
	}

	public static function robots( array $r ): array {
		return self::hide_from_search() ? array( 'noindex' => true, 'nofollow' => true ) : $r;
	}

	public static function yoast_robots( $r ) {
		return self::hide_from_search() ? 'noindex, nofollow' : $r;
	}

	public static function sitemap_exclude( $ids ) {
		$s = OLGE_GF_Data::settings();
		return $s['preview'] && $s['page_id'] ? array_merge( (array) $ids, array( (int) $s['page_id'] ) ) : $ids;
	}

	public static function sitemap_index( $xml ) {
		return OLGE_GF_Data::settings()['preview'] ? $xml : $xml . '<sitemap><loc>' . esc_url( home_url( '/green-grants.xml' ) ) . '</loc></sitemap>';
	}

	public static function assets(): void {
		if ( self::is_ours() ) {
			wp_enqueue_style( 'olge-gf', OLGE_GF_URL . 'assets/grant-finder.css', array(), OLGE_GF_VERSION );
			wp_enqueue_script( 'olge-gf', OLGE_GF_URL . 'assets/grant-finder.js', array(), OLGE_GF_VERSION, true );
		}
	}

	/** Browser settings. Holds nothing secret. */
	private static function config( array $extra = array() ): void {
		echo '<script type="application/json" id="gf-config">' . wp_json_encode( $extra + array( 'api' => rest_url( 'olge-gf/v1/' ), 'grantBase' => home_url( '/grant/' ) ), JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
	}

	// Grant and sign-in routes -------------------------------------------------

	public static function route(): void {
		if ( get_query_var( 'gf_sitemap' ) ) {
			self::sitemap();
		}
		$slug   = (string) get_query_var( 'gf_grant' );
		$signin = (bool) get_query_var( 'gf_signin' );
		if ( ! $slug && ! $signin ) {
			return;
		}
		if ( $slug ) {
			self::$grant = OLGE_GF_Data::find( $slug );
			if ( ! self::$grant ) {
				global $wp_query;
				$wp_query->set_404();
				status_header( 404 );
				nocache_headers();
				return; // The site's own 404 page takes over.
			}
			do_action( 'litespeed_tag_add', 'olge_gf' );
		} else {
			nocache_headers();
			header( 'Referrer-Policy: no-referrer' );
			do_action( 'litespeed_control_set_nocache', 'personal sign-in link' );
			if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
				self::finish_sign_in();
			}
		}
		global $wp_query;
		$wp_query->is_home = false;
		$wp_query->is_404  = false;
		status_header( 200 );

		$title = $signin ? 'Sign in' : self::$grant['title'];
		$full  = $title . ' | Green Grant Finder | OLGE';
		$desc  = $signin ? '' : wp_html_excerpt( preg_replace( '/\s+/', ' ', self::$grant['description'] ), 155, '…' );
		$url   = $signin ? home_url( '/grant-sign-in/' ) : OLGE_GF_Data::grant_url( $slug );
		add_filter( 'pre_get_document_title', fn() => $full, 99 );
		add_filter( 'body_class', fn( $c ) => array_merge( array_diff( $c, array( 'home', 'blog' ) ), array( 'gf-page' ) ) );
		if ( defined( 'WPSEO_VERSION' ) ) {
			// Yoast describes this address as the blog, so its tags are replaced by ours.
			add_action( 'wp_head', fn() => remove_all_actions( 'wpseo_head' ), 0 );
		}
		remove_action( 'wp_head', 'rel_canonical' );
		add_action(
			'wp_head',
			function () use ( $full, $desc, $url, $signin ) {
				if ( defined( 'WPSEO_VERSION' ) ) { // Yoast prints the title itself, inside the tags removed above.
					echo '<title>' . esc_html( $full ) . '</title>' . "\n";
				}
				if ( $signin ) {
					return;
				}
				$g = self::$grant;
				echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
				echo '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
				foreach ( array( 'og:type' => 'website', 'og:title' => $g['title'], 'og:description' => $desc, 'og:url' => $url, 'og:image' => OLGE_GF_Data::settings()['band_image'] ) as $p => $c ) {
					if ( $c ) {
						echo '<meta property="' . esc_attr( $p ) . '" content="' . esc_attr( $c ) . '">' . "\n";
					}
				}
				$ld = array(
					'@context'    => 'https://schema.org',
					'@type'       => 'Grant',
					'name'        => $g['title'],
					'description' => $g['description'],
					'url'         => $url,
					'sameAs'      => $g['url'],
					'funder'      => array( '@type' => 'Organization', 'name' => $g['provider'] ),
				);
				echo '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
			},
			2
		);
		get_header();
		$img = OLGE_GF_Data::settings()['band_image'];
		echo '<main class="gf gf-single"><div class="gf-band"' . ( $img ? ' style="--gf-band:url(' . esc_url( $img ) . ')"' : '' ) . '></div><p class="gf-back"><a href="' . esc_url( OLGE_GF_Data::finder_url() ) . '">&larr; All grants</a></p>';
		$signin ? self::signin_page() : self::grant_page( self::$grant );
		echo '</main>';
		get_footer();
		exit;
	}

	private static function sitemap(): void {
		if ( OLGE_GF_Data::settings()['preview'] ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: application/xml; charset=UTF-8' );
		echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
		foreach ( OLGE_GF_Data::grants() as $g ) {
			echo '<url><loc>' . esc_url( OLGE_GF_Data::grant_url( $g['slug'] ) ) . '</loc><lastmod>' . esc_html( substr( $g['updated_at'], 0, 10 ) ) . '</lastmod></url>';
		}
		echo '</urlset>';
		exit;
	}

	/** Mail programs open links to check them, so the link is only used up when the person presses Continue. */
	private static function signin_page(): void {
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$r   = $key ? OLGE_GF_Data::call( 'login_check', array( 'token_hash' => hash( 'sha256', $key ) ) ) : array();
		echo '<div class="gf-card-lg gf-narrow">';
		if ( is_wp_error( $r ) ) {
			echo '<h1>We could not check this link</h1><p>The database did not answer. Please open the link again in a minute.</p>';
		} elseif ( empty( $r['email'] ) ) {
			echo '<h1>This sign-in link no longer works</h1><p>Each link works once, for one hour. Ask for a new one from your saved grants.</p><p><a class="gf-btn" href="' . esc_url( OLGE_GF_Data::finder_url( array( 'gf_view' => 'saved' ) ) ) . '">Get a new link</a></p>';
		} else {
			echo '<h1>Sign in to Green Grant Finder</h1><p>You are signing in as <strong>' . esc_html( $r['email'] ) . '</strong>. You stay signed in on this device for 60 days.</p><form method="post" action="' . esc_url( home_url( '/grant-sign-in/' ) ) . '"><input type="hidden" name="key" value="' . esc_attr( $key ) . '"><button class="gf-btn" type="submit">Continue</button></form>';
		}
		echo '</div>';
	}

	private static function finish_sign_in(): void {
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the key itself is the proof.
		$new = bin2hex( random_bytes( 32 ) );
		$r   = $key ? OLGE_GF_Data::call( 'login_finish', array( 'token_hash' => hash( 'sha256', $key ), 'session_hash' => hash( 'sha256', $new ) ) ) : array( 'error' => 'expired' );
		if ( is_wp_error( $r ) || isset( $r['error'] ) ) {
			return; // The page below explains that the link no longer works.
		}
		OLGE_GF_Rest::cookie( $new, time() + 60 * DAY_IN_SECONDS );
		wp_safe_redirect( OLGE_GF_Data::finder_url( array( 'gf_view' => 'saved' ) ), 303 );
		exit;
	}

	// Pieces -------------------------------------------------------------------

	private static function chips( array $items ): string {
		return '<ul class="gf-chips"><li>' . implode( '</li><li>', array_map( 'esc_html', $items ) ) . '</li></ul>';
	}

	private static function closing( array $g ): string {
		return $g['deadline'] ? ( OLGE_GF_Data::closed( $g ) ? 'Closed ' : 'Closes ' ) . OLGE_GF_Data::date( $g['deadline'] ) : 'Open all year';
	}

	/** Same markup as the browser script builds, so the first view works without it. */
	public static function card( array $g ): string {
		return '<article class="gf-card" data-id="' . (int) $g['id'] . '"><p class="gf-when">' . esc_html( self::closing( $g ) ) . '</p>'
			. '<h3><a href="' . esc_url( OLGE_GF_Data::grant_url( $g['slug'] ) ) . '">' . esc_html( $g['title'] ) . '</a></h3>'
			. '<p class="gf-by">' . esc_html( $g['provider'] ) . '</p>'
			. '<p class="gf-text">' . esc_html( wp_html_excerpt( $g['description'], 150, '…' ) ) . '</p>'
			. '<dl class="gf-mini"><div><dt>Amount</dt><dd>' . esc_html( OLGE_GF_Data::amount( $g ) ) . '</dd></div><div><dt>Region</dt><dd>' . esc_html( implode( ', ', $g['regions'] ) ) . '</dd></div><div><dt>For</dt><dd>' . esc_html( implode( ', ', $g['eligibility'] ) ) . '</dd></div></dl>'
			. self::chips( $g['sectors'] ) . '</article>';
	}

	private static function grant_page( array $g ): void {
		$closed = OLGE_GF_Data::closed( $g );
		$rows   = array(
			'Amount'        => OLGE_GF_Data::amount( $g ),
			'Closing date'  => $g['deadline'] ? OLGE_GF_Data::date( $g['deadline'] ) : 'Open all year',
			'Who can apply' => implode( ', ', $g['eligibility'] ),
			'Region'        => implode( ', ', $g['regions'] ),
			'Countries'     => (string) $g['countries'],
		);
		$auto   = array( 'grants.gov' => 'Grants.gov, the United States government\'s grant list', 'eu' => 'the EU Funding & Tenders Portal' );
		self::config();
		?>
		<div class="gf-single-grid">
			<article class="gf-card-lg">
				<?php if ( $closed ) : ?>
					<p class="gf-notice"><strong>This grant closed on <?php echo esc_html( OLGE_GF_Data::date( $g['deadline'] ) ); ?>.</strong> It may open again, so check the funder's page.</p>
				<?php endif; ?>
				<h1><?php echo esc_html( $g['title'] ); ?></h1>
				<p class="gf-by"><?php echo esc_html( $g['provider'] ); ?></p>
				<?php echo self::chips( $g['sectors'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<div class="gf-desc"><?php echo wp_kses_post( wpautop( esc_html( $g['description'] ) ) ); ?></div>
				<?php if ( isset( $auto[ $g['source'] ] ) ) : ?>
					<p class="gf-fine">Listed automatically from <?php echo esc_html( $auto[ $g['source'] ] ); ?>. The summary may be shortened.</p>
				<?php endif; ?>
			</article>
			<aside class="gf-card-lg">
				<h2>Key facts</h2>
				<dl class="gf-facts">
					<?php
					foreach ( array_filter( $rows ) as $k => $v ) {
						echo '<div><dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . ( 'Closing date' === $k && $g['deadline'] && ! $closed ? ' <span class="gf-left" data-date="' . esc_attr( $g['deadline'] ) . '"></span>' : '' ) . '</dd></div>';
					}
					?>
				</dl>
				<a class="gf-btn gf-full" href="<?php echo esc_url( $g['url'] ); ?>" target="_blank" rel="noopener"><?php echo $closed ? 'Open the funder\'s page' : 'Apply on the funder\'s site'; ?></a>
				<div class="gf-pair">
					<?php if ( ! $closed ) : ?>
					<button type="button" class="gf-btn gf-line" data-gf-save="<?php echo (int) $g['id']; ?>" aria-pressed="false">Save</button>
					<?php endif; ?>
					<button type="button" class="gf-btn gf-line" data-gf-share="<?php echo esc_url( OLGE_GF_Data::grant_url( $g['slug'] ) ); ?>" data-title="<?php echo esc_attr( $g['title'] ); ?>">Share</button>
				</div>
				<p class="gf-fine">Always check the rules on the funder's own page before you apply. <a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>">Tell us about a mistake</a>.</p>
			</aside>
		</div>
		<?php
		$rel = OLGE_GF_Data::related( $g );
		if ( $rel ) {
			echo '<section class="gf-related"><h2>Similar grants</h2><div class="gf-cards">';
			foreach ( $rel as $r ) {
				echo self::card( $r ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</div></section>';
		}
		self::login_dialog();
		self::contributors();
	}

	private static function login_dialog(): void {
		?>
		<dialog id="gf-login" class="gf-dialog gf-mid" aria-labelledby="gf-login-h">
			<button type="button" class="gf-x" data-gf-close aria-label="Close">&times;</button>
			<h2 id="gf-login-h">Sign in to save grants</h2>
			<?php self::login_form( 'dialog' ); ?>
		</dialog>
		<?php
	}

	private static function login_form( string $id ): void {
		$policy = get_privacy_policy_url();
		?>
		<p>It's free, and there is no password. We email you a link that signs you in.</p>
		<form class="gf-form gf-login-form" novalidate>
			<input type="hidden" name="grant_id" value="">
			<div class="gf-field" data-field="email"><label for="gf-email-<?php echo esc_attr( $id ); ?>">Your email</label><input id="gf-email-<?php echo esc_attr( $id ); ?>" type="email" name="email" autocomplete="email" required></div>
			<p class="gf-fine">We keep your email address and your saved grants, and use them only for this. You can delete your account at any time.<?php echo $policy ? ' <a href="' . esc_url( $policy ) . '">Privacy policy</a>' : ''; ?></p>
			<p class="gf-status" role="status"></p>
			<button class="gf-btn" type="submit">Email me a link</button>
		</form>
		<?php
	}

	public static function contributors(): void {
		?>
		<div class="gf-foot">
			<button type="button" class="gf-mute" data-gf-open="gf-contributors">Contributors</button>
		</div>
		<dialog id="gf-contributors" class="gf-dialog gf-small" aria-labelledby="gf-contributors-h">
			<button type="button" class="gf-x" data-gf-close aria-label="Close">&times;</button>
			<h2 id="gf-contributors-h">Contributors</h2>
			<p class="gf-role">Developed by</p>
			<ul>
				<li><a href="https://www.linkedin.com/in/mibrahem1/" target="_blank" rel="noopener">Monther Ibrahem</a></li>
				<li><a href="https://www.linkedin.com/in/kevinsequeira/" target="_blank" rel="noopener">Kevin Sequeira</a></li>
			</ul>
			<p class="gf-built">Built by OLGE</p>
		</dialog>
		<?php
	}

	// Finder -------------------------------------------------------------------

	private static function select( string $f, string $label, array $options, string $all = '' ): void {
		echo '<div><label for="gf-f-' . esc_attr( $f ) . '">' . esc_html( $label ) . '</label><select id="gf-f-' . esc_attr( $f ) . '" data-f="' . esc_attr( $f ) . '">';
		echo $all ? '<option value="">' . esc_html( $all ) . '</option>' : '';
		foreach ( $options as $k => $v ) {
			echo '<option value="' . esc_attr( is_int( $k ) ? $v : $k ) . '">' . esc_html( $v ) . '</option>';
		}
		echo '</select></div>';
	}

	public static function finder(): string {
		$grants = OLGE_GF_Data::grants();
		do_action( 'litespeed_tag_add', 'olge_gf' );
		ob_start();
		self::config( array( 'grants' => $grants ) );
		?>
		<div class="gf" id="green-grant-finder">
			<div class="gf-tabs" role="tablist" aria-label="Green Grant Finder">
				<button type="button" role="tab" id="gf-tab-all" data-view="all" aria-controls="gf-main" aria-selected="true">All grants</button>
				<button type="button" role="tab" id="gf-tab-saved" data-view="saved" aria-controls="gf-main" aria-selected="false" tabindex="-1">Saved grants <span class="gf-n" hidden></span></button>
			</div>
			<section id="gf-main" role="tabpanel" aria-labelledby="gf-tab-all">
				<div class="gf-panel gf-signin" id="gf-signin" hidden>
					<h2>Sign in to see your saved grants</h2>
					<?php self::login_form( 'panel' ); ?>
				</div>
				<div id="gf-tools">
				<form class="gf-panel" id="gf-filters" role="search" aria-label="Search grants">
					<div class="gf-searchrow">
						<label class="gf-sr" for="gf-q">Search grants</label>
						<input id="gf-q" type="search" placeholder="Search by grant, funder, topic or country" autocomplete="off">
						<button type="button" class="gf-btn gf-line gf-filter-toggle" aria-expanded="false" aria-controls="gf-selects">Filters</button>
						<button type="button" class="gf-btn" data-gf-open="gf-submit">Submit a grant</button>
					</div>
					<div class="gf-selects" id="gf-selects">
						<?php
						self::select( 'sector', 'Topic', OLGE_GF_Data::SECTORS, 'All topics' );
						self::select( 'region', 'Region', OLGE_GF_Data::REGIONS, 'All regions' );
						self::select( 'who', 'Who can apply', OLGE_GF_Data::ELIGIBILITY, 'Anyone' );
						self::select( 'amount', 'Amount in US$', OLGE_GF_Data::AMOUNTS, 'Any amount' );
						self::select( 'sort', 'Sort by', OLGE_GF_Data::SORTS );
						?>
					</div>
				</form>
				<div class="gf-bar">
					<p id="gf-count" role="status"><?php echo esc_html( count( $grants ) . ' open grants' ); ?></p>
					<button type="button" class="gf-textbtn" id="gf-clear" hidden>Clear filters</button>
					<button type="button" class="gf-textbtn" id="gf-share-search" hidden>Share this search</button>
				</div>
				<div class="gf-cards" id="gf-results">
					<?php
					foreach ( array_slice( $grants, 0, self::PAGE ) as $g ) {
						echo self::card( $g ); // phpcs:ignore WordPress.Security.EscapeOutput
					}
					?>
				</div>
				<p class="gf-account" id="gf-account" hidden>Signed in as <strong></strong> <button type="button" class="gf-textbtn" id="gf-logout">Sign out</button> <button type="button" class="gf-textbtn" id="gf-delete">Delete my account</button></p>
				</div>
			</section>
			<p class="gf-fine gf-note">Grants come from funders' own pages, Grants.gov and the EU Funding &amp; Tenders Portal. Always check the rules on the funder's page before you apply.</p>

			<dialog id="gf-submit" class="gf-dialog" aria-labelledby="gf-submit-h">
				<button type="button" class="gf-x" data-gf-close aria-label="Close">&times;</button>
				<h2 id="gf-submit-h">Submit a grant</h2>
				<p>It's free and needs no account. We review each grant before it appears.</p>
				<form class="gf-form" id="gf-submit-form" novalidate>
					<?php OLGE_GF_Form::fields( array(), 'submit' ); ?>
					<div class="gf-trap" aria-hidden="true"><label>Leave this empty<input name="website_confirm" tabindex="-1" autocomplete="off"></label></div>
					<div class="gf-field" data-field="consent"><label class="gf-tick"><input type="checkbox" name="consent" value="1" required> I may share these details, and I agree that OLGE stores them and publishes the grant. My email address is not published.</label></div>
					<p class="gf-status" role="status"></p>
					<button class="gf-btn" type="submit">Submit grant</button>
				</form>
			</dialog>

			<dialog id="gf-delete-ask" class="gf-dialog gf-mid" aria-labelledby="gf-delete-h">
				<button type="button" class="gf-x" data-gf-close aria-label="Close">&times;</button>
				<h2 id="gf-delete-h">Delete your account?</h2>
				<p>This removes your email address and your saved grants. It can't be undone.</p>
				<div class="gf-pair"><button type="button" class="gf-btn gf-line" data-gf-close>Keep my account</button><button type="button" class="gf-btn" id="gf-delete-yes">Delete it</button></div>
			</dialog>
			<?php
			self::login_dialog();
			self::contributors();
			?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
