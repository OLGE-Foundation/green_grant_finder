<?php
defined( 'ABSPATH' ) || exit;

/** Grant Finder in the WordPress dashboard. */
class OLGE_GF_Admin {

	const CAP = 'edit_others_pages';

	public static function init(): void {
		add_action(
			'admin_menu',
			function () {
				add_menu_page( 'Green Grant Finder', 'Grant Finder', self::CAP, 'olge-grant-finder', array( __CLASS__, 'grants' ), 'dashicons-money-alt', 27 );
				add_submenu_page( 'olge-grant-finder', 'Grants', 'Grants', self::CAP, 'olge-grant-finder', array( __CLASS__, 'grants' ) );
				add_submenu_page( 'olge-grant-finder', 'Grant Finder activity', 'Activity', self::CAP, 'olge-gf-activity', array( __CLASS__, 'activity' ) );
				add_submenu_page( 'olge-grant-finder', 'Grant Finder settings', 'Settings', 'manage_options', 'olge-gf-settings', array( __CLASS__, 'settings' ) );
			}
		);
		add_action( 'admin_post_olge_gf', array( __CLASS__, 'handle' ) );
		add_action(
			'admin_enqueue_scripts',
			function ( $hook ) {
				if ( str_contains( $hook, 'olge-gf-' ) || str_contains( $hook, 'olge-grant-finder' ) ) {
					wp_enqueue_style( 'olge-gf-admin', OLGE_GF_URL . 'assets/admin.css', array(), OLGE_GF_VERSION );
				}
			}
		);
	}

	private static function open( string $title, string $button = '' ): void {
		echo '<div class="wrap gf-admin"><h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1> ' . $button . '<hr class="wp-header-end">'; // phpcs:ignore WordPress.Security.EscapeOutput
		$note = get_transient( 'olge_gf_note_' . get_current_user_id() );
		if ( $note ) {
			delete_transient( 'olge_gf_note_' . get_current_user_id() );
			echo '<div class="notice notice-' . esc_attr( $note[0] ) . ' is-dismissible"><p>' . esc_html( $note[1] ) . '</p></div>';
		}
	}

	private static function form( string $do, string $attrs = '' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $attrs . '><input type="hidden" name="action" value="olge_gf"><input type="hidden" name="gf_do" value="' . esc_attr( $do ) . '">' . wp_nonce_field( 'olge_gf', '_wpnonce', true, false );
	}

	private static function broken( $r ): bool {
		if ( ! is_wp_error( $r ) ) {
			return false;
		}
		echo '<div class="notice notice-error"><p>' . esc_html( $r->get_error_message() ) . '</p></div></div>';
		return true;
	}

	/** Every change comes through here. */
	public static function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'You do not have access to Grant Finder.', 403 );
		}
		check_admin_referer( 'olge_gf' );
		$do   = sanitize_key( $_POST['gf_do'] ?? '' );
		$back = wp_get_referer() ?: admin_url( 'admin.php?page=olge-grant-finder' );
		$r    = array();
		$ok   = 'Saved.';
		$ids  = array_map( 'intval', (array) ( $_POST['ids'] ?? array() ) );
		switch ( $do ) {
			case 'bulk':
				$what = sanitize_key( $_POST['bulk'] ?? '' );
				if ( ! $ids || ! $what ) {
					$r = new WP_Error( 'x', 'Tick at least one grant and choose an action.' );
					break;
				}
				$r  = OLGE_GF_Data::call( 'admin_bulk', array( 'do' => $what, 'ids' => $ids ) );
				$ok = is_wp_error( $r ) ? '' : sprintf( '%d grant(s) changed.', $r['changed'] );
				break;
			case 'grant':
				$id              = (int) ( $_POST['id'] ?? 0 );
				list( $d, $err ) = OLGE_GF_Form::clean( $_POST, 'admin' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned inside.
				$status          = sanitize_key( $_POST['status'] ?? '' );
				if ( $err ) {
					// Kept for a while, so nothing typed is lost.
					set_transient( 'olge_gf_draft_' . get_current_user_id(), array( $id, $d + array( 'status' => $status ) ), 10 * MINUTE_IN_SECONDS );
					$r = new WP_Error( 'x', 'Not saved. ' . implode( ' ', $err ) );
					break;
				}
				if ( in_array( $status, array( 'pending', 'approved', 'rejected' ), true ) ) {
					$d['status'] = $status;
				}
				if ( ! $id ) {
					$d['source'] = 'admin';
				}
				$r = OLGE_GF_Data::call( 'admin_save', array( 'id' => $id ?: null, 'data' => $d ) );
				if ( is_wp_error( $r ) && str_contains( $r->get_error_message(), 'grants_fingerprint' ) ) {
					set_transient( 'olge_gf_draft_' . get_current_user_id(), array( $id, $d ), 10 * MINUTE_IN_SECONDS );
					$r = new WP_Error( 'x', 'Not saved. Another grant already has this name and funder.' );
				} elseif ( ! is_wp_error( $r ) ) {
					delete_transient( 'olge_gf_one_' . md5( $r['slug'] ) );
					$back = admin_url( 'admin.php?page=olge-grant-finder&edit=' . (int) $r['id'] );
				}
				break;
			case 'finder':
				$r  = OLGE_GF_Jobs::find( true );
				$ok = is_wp_error( $r ) ? '' : sprintf( 'The finder added %d grant(s). %s', $r['added'], implode( ', ', $r['names'] ) );
				break;
			case 'links':
				$r  = OLGE_GF_Jobs::check_links();
				$ok = is_wp_error( $r ) ? '' : ( $r ? sprintf( '%d link(s) checked, %d failed.', $r['checked'], $r['failed'] ) : 'Every link was already checked today.' );
				break;
			case 'settings':
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Only an administrator can change settings.', 403 );
				}
				$s                 = OLGE_GF_Data::settings();
				$s['notify']       = sanitize_email( wp_unslash( $_POST['notify'] ?? '' ) );
				$s['preview']      = empty( $_POST['preview'] ) ? 0 : 1;
				$s['finder']       = empty( $_POST['finder'] ) ? 0 : 1;
				$s['finder_limit'] = max( 1, min( 20, (int) ( $_POST['finder_limit'] ?? 5 ) ) );
				$s['page_id']      = (int) ( $_POST['page_id'] ?? 0 );
				update_option( OLGE_GF_Data::OPTION, $s, false );
				break;
			default:
				$r = new WP_Error( 'x', 'Unknown action.' );
		}
		OLGE_GF_Data::refresh();
		set_transient( 'olge_gf_note_' . get_current_user_id(), is_wp_error( $r ) ? array( 'error', $r->get_error_message() ) : array( 'success', $ok ), 60 );
		wp_safe_redirect( $back );
		exit;
	}

	public static function grants(): void {
		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::edit( (int) $_GET['edit'] ); // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$status = sanitize_key( $_GET['status'] ?? 'pending' ); // phpcs:ignore WordPress.Security.NonceVerification
		$q      = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$page   = max( 1, (int) ( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$base   = admin_url( 'admin.php?page=olge-grant-finder' );
		self::open( 'Green Grant Finder', '<a class="page-title-action" href="' . esc_url( $base . '&edit=0' ) . '">Add grant</a>' );
		$r = OLGE_GF_Data::call( 'admin_list', array( 'status' => $status, 'q' => $q, 'page' => $page ) );
		if ( self::broken( $r ) ) {
			return;
		}
		echo '<ul class="subsubsub">';
		foreach ( array( 'pending' => 'Waiting for review', 'approved' => 'Published', 'closed' => 'Closed', 'rejected' => 'Rejected' ) as $k => $label ) {
			echo '<li><a href="' . esc_url( $base . '&status=' . $k ) . '"' . ( $k === $status ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . (int) ( $r['counts'][ $k ] ?? 0 ) . ')</span></a></li> ';
		}
		echo '</ul><form class="gf-adminsearch"><input type="hidden" name="page" value="olge-grant-finder"><input type="hidden" name="status" value="' . esc_attr( $status ) . '"><label class="screen-reader-text" for="gf-s">Search grants</label><input id="gf-s" type="search" name="s" value="' . esc_attr( $q ) . '" placeholder="Grant or funder"> <button class="button">Search</button></form>';
		echo self::form( 'bulk' ); // phpcs:ignore WordPress.Security.EscapeOutput
		$acts = array( 'approved' => 'Approve and publish', 'rejected' => 'Reject', 'pending' => 'Move back to review', 'delete' => 'Delete for good' );
		unset( $acts[ 'closed' === $status ? 'approved' : $status ] );
		echo '<div class="tablenav top"><select name="bulk" aria-label="Action for ticked grants"><option value="">Choose an action</option>';
		foreach ( $acts as $k => $a ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $a ) . '</option>';
		}
		echo '</select> <button class="button" onclick="return this.form.bulk.value !== \'delete\' || confirm(\'Delete the ticked grants for good? The daily finder may add them again. Reject them instead to keep them out.\')">Apply</button></div>';
		echo '<table class="wp-list-table widefat striped"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Tick all"></td><th>Grant</th><th>Amount</th><th>Closes</th><th>Topics and regions</th><th>Added</th></tr></thead><tbody>';
		$from = array( 'provider' => 'Sent in by the funder', 'curated' => 'Added by OLGE', 'admin' => 'Added by OLGE', 'eu' => 'Daily finder, EU', 'grants.gov' => 'Daily finder, Grants.gov' );
		foreach ( $r['items'] as $g ) {
			echo '<tr><th class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $g['id'] . '" aria-label="Tick ' . esc_attr( $g['title'] ) . '"></th><td><strong><a href="' . esc_url( $base . '&edit=' . (int) $g['id'] ) . '">' . esc_html( $g['title'] ) . '</a></strong><br>' . esc_html( $g['provider'] ) . '<br><span class="description">' . esc_html( wp_html_excerpt( $g['description'], 110, '…' ) ) . '</span><br>';
			echo '<a href="' . esc_url( $g['url'] ) . '" target="_blank" rel="noopener">Funder\'s page</a> ';
			if ( 'approved' === $g['status'] ) {
				echo '| <a href="' . esc_url( OLGE_GF_Data::grant_url( $g['slug'] ) ) . '" target="_blank">View grant</a>';
			}
			if ( $g['review_note'] || $g['link_fails'] ) {
				echo '<br><span class="gf-warn">' . esc_html( $g['review_note'] ?: 'The link failed the last ' . (int) $g['link_fails'] . ' check(s).' ) . '</span>';
			}
			echo '</td><td>' . esc_html( OLGE_GF_Data::amount( $g ) ) . '</td><td>' . esc_html( $g['deadline'] ? OLGE_GF_Data::date( $g['deadline'] ) : 'Open all year' ) . '</td><td>' . esc_html( implode( ', ', $g['sectors'] ) ) . '<br>' . esc_html( implode( ', ', $g['regions'] ) ) . '</td><td>' . esc_html( mysql2date( 'j M Y', $g['created_at'] ) ) . '<br><span class="description">' . esc_html( $from[ $g['source'] ] ?? $g['source'] ) . '</span></td></tr>';
		}
		if ( ! $r['items'] ) {
			echo '<tr><td colspan="6">' . ( 'pending' === $status ? 'Nothing is waiting for review.' : 'No grants here.' ) . '</td></tr>';
		}
		echo '</tbody></table></form>';
		$pages = paginate_links( array( 'total' => (int) ceil( $r['total'] / 50 ), 'current' => $page, 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '' ) );
		echo $pages ? '<div class="tablenav"><div class="tablenav-pages">' . $pages . '</div></div>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
	}

	private static function edit( int $id ): void {
		$g = $id ? OLGE_GF_Data::call( 'admin_get', array( 'id' => $id ) ) : array( 'status' => 'approved' );
		self::open( $id ? 'Edit grant' : 'Add grant' );
		if ( self::broken( $g ) ) {
			return;
		}
		if ( ! $g ) {
			echo '<p>This grant no longer exists.</p></div>';
			return;
		}
		$status = $g['status'];
		$draft  = get_transient( 'olge_gf_draft_' . get_current_user_id() );
		if ( $draft ) {
			delete_transient( 'olge_gf_draft_' . get_current_user_id() );
			if ( $draft[0] === $id ) {
				$g = array_merge( $g, $draft[1] );
			}
		}
		if ( ! empty( $g['review_note'] ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $g['review_note'] ) . '</p></div>';
		}
		echo self::form( 'grant', 'class="gf-form"' ) . '<input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
		OLGE_GF_Form::fields( $g, 'admin' );
		echo '<p><label>Status <select name="status">';
		foreach ( array( 'pending' => 'Waiting for review', 'approved' => 'Published', 'rejected' => 'Rejected' ) as $k => $t ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $g['status'], $k, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select></label></p>';
		submit_button( $id ? 'Save changes' : 'Add grant' );
		echo '</form><p><a href="' . esc_url( admin_url( 'admin.php?page=olge-grant-finder&status=' . $status ) ) . '">Back to grants</a></p></div>';
	}

	public static function activity(): void {
		self::open( 'Grant Finder activity' );
		$r = OLGE_GF_Data::call( 'admin_stats' );
		$c = is_wp_error( $r ) ? $r : OLGE_GF_Data::call( 'admin_list', array( 'status' => 'pending' ) );
		if ( self::broken( $c ) ) {
			return;
		}
		echo '<div class="gf-tiles">';
		foreach ( array( 'Published grants' => $c['counts']['approved'] ?? 0, 'Waiting for review' => $c['counts']['pending'] ?? 0, 'Closed' => $c['counts']['closed'] ?? 0, 'Accounts' => $r['accounts'], 'Grants saved' => $r['saves'] ) as $k => $n ) {
			echo '<div><strong>' . esc_html( number_format_i18n( $n ) ) . '</strong>' . esc_html( $k ) . '</div>';
		}
		echo '</div><h2>Daily jobs</h2><p>New grants are looked for once a day. Each grant\'s link is checked once a day, and a grant whose link fails three days in a row goes back to review.</p>';
		foreach ( array( 'finder' => 'Look for new grants now', 'links' => 'Check links now' ) as $k => $t ) {
			echo self::form( $k, 'class="gf-inline"' ) . '<button class="button">' . esc_html( $t ) . '</button></form> '; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<table class="widefat striped gf-runs"><thead><tr><th>When</th><th>Job</th><th>Looked at</th><th>Added</th><th>Note</th></tr></thead><tbody>';
		$jobs = array( 'eu' => 'New grants, EU portal', 'grants.gov' => 'New grants, Grants.gov', 'links' => 'Link check' );
		foreach ( $r['runs'] as $x ) {
			echo '<tr><td>' . esc_html( wp_date( 'j M Y H:i', strtotime( $x['ran_at'] ) ) ) . '</td><td>' . esc_html( $jobs[ $x['job'] ] ?? $x['job'] ) . '</td><td>' . (int) $x['seen'] . '</td><td>' . (int) $x['added'] . '</td><td>' . esc_html( (string) $x['note'] ) . '</td></tr>';
		}
		echo $r['runs'] ? '' : '<tr><td colspan="5">Nothing has run yet.</td></tr>';
		$last = get_option( 'olge_gf_last_check' );
		echo '</tbody></table><p>Last contact with the database by the hourly job: ' . esc_html( $last ? wp_date( 'j M Y H:i', $last[0] ) . ' (' . $last[1] . ')' : 'not yet' ) . '. These contacts also keep the free database from being paused.</p></div>';
	}

	public static function settings(): void {
		$s = OLGE_GF_Data::settings();
		self::open( 'Grant Finder settings' );
		echo self::form( 'settings' ); // phpcs:ignore WordPress.Security.EscapeOutput
		?>
		<table class="form-table">
			<tr><th><label for="gf-page">Finder page</label></th><td><?php wp_dropdown_pages( array( 'name' => 'page_id', 'id' => 'gf-page', 'selected' => (int) $s['page_id'], 'show_option_none' => 'Choose a page', 'post_status' => array( 'publish', 'private', 'draft' ) ) ); ?><p class="description">The page that holds the shortcode [olge_grant_finder].</p></td></tr>
			<tr><th>Preview</th><td><label><input type="checkbox" name="preview" value="1" <?php checked( $s['preview'], 1 ); ?>> Ask search engines not to list the finder and its grant pages</label></td></tr>
			<tr><th><label for="gf-notify">Send alerts to</label></th><td><input id="gf-notify" type="email" class="regular-text" name="notify" value="<?php echo esc_attr( $s['notify'] ); ?>"><p class="description">Grants sent in by funders, and grants taken off for a broken link.</p></td></tr>
			<tr><th>Daily finder</th><td><label><input type="checkbox" name="finder" value="1" <?php checked( $s['finder'], 1 ); ?>> Look for new grants every day</label><br><label>Add at most <input type="number" name="finder_limit" min="1" max="20" value="<?php echo (int) $s['finder_limit']; ?>"> a day</label></td></tr>
			<tr><th>Database</th><td><?php echo $s['url'] && $s['token'] ? 'Connected' : 'Not connected'; ?></td></tr>
		</table>
		<?php
		submit_button( 'Save settings' );
		echo '</form></div>';
	}
}
