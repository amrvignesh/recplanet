<?php
namespace RP;

defined( 'ABSPATH' ) || exit;

/**
 * Hub pages: an editor-written introduction for any place page, narrowed or not (/al/hunting/, /tx/houston/,
 * /world/ca/hiking/). Written under RecPlanet › Hub pages; kept in the option rp_hub_intros as
 *   path => [ 'html' => …, 'status' => 'draft'|'publish', 'updated' => timestamp ]
 * A published intro shows above the list and becomes the page's meta description; a draft shows only to editors,
 * marked as a draft, so it can be read in place before it goes out.
 */
class Hubs {

	const OPTION = 'rp_hub_intros';
	const CAP    = 'edit_rp_parks';

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 12 );
		add_action( 'admin_post_rp_save_hub', [ __CLASS__, 'save' ] );
		add_action( 'admin_post_rp_delete_hub', [ __CLASS__, 'delete' ] );
	}

	/** "/al/hunting/" from a full URL or a path; '' when it is not a path on this site. */
	public static function path( string $url ): string {
		$p = (string) wp_parse_url( trim( $url ), PHP_URL_PATH );
		$p = strtolower( trim( $p, '/' ) );
		return '' === $p || ! preg_match( '#^[a-z0-9/_-]+$#', $p ) ? '' : '/' . $p . '/';
	}

	public static function all(): array {
		$all = get_option( self::OPTION, [] );
		return is_array( $all ) ? $all : [];
	}

	/** The published intro for a page (editors also get a draft); '' when there is none. */
	public static function intro( string $url ): string {
		$row = self::all()[ self::path( $url ) ] ?? null;
		if ( ! $row ) {
			return '';
		}
		return 'publish' === ( $row['status'] ?? '' ) ? (string) $row['html'] : '';
	}

	/** The intro block for a place page: the published intro, or a marked draft for editors. */
	public static function block( string $url ): string {
		$row = self::all()[ self::path( $url ) ] ?? null;
		if ( ! $row || '' === trim( (string) ( $row['html'] ?? '' ) ) ) {
			return '';
		}
		$draft = 'publish' !== ( $row['status'] ?? '' );
		if ( $draft && ! current_user_can( self::CAP ) ) {
			return '';
		}
		$edit = current_user_can( self::CAP ) ? ' <a href="' . esc_url( admin_url( 'admin.php?page=rp-hubs&path=' . rawurlencode( self::path( $url ) ) ) ) . '">Edit</a>' : '';
		return '<div class="hub-intro entry' . ( $draft ? ' draft' : '' ) . '">'
			. ( $draft ? '<p class="draft-flag">Draft introduction: only editors see it until it is published.' . $edit . '</p>' : ( $edit ? '<p class="edit-flag">' . trim( $edit ) . '</p>' : '' ) )
			. wpautop( wp_kses_post( (string) $row['html'] ) ) . '</div>';
	}

	// ------------------------------------------------------------------ admin

	public static function menu(): void {
		add_submenu_page( 'rp-inbox', 'Hub pages', 'Hub pages', self::CAP, 'rp-hubs', [ __CLASS__, 'render' ] );
	}

	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$all  = self::all();
		$path = self::path( (string) wp_unslash( $_GET['path'] ?? '' ) );
		$row  = $path ? ( $all[ $path ] ?? [ 'html' => '', 'status' => 'draft' ] ) : [ 'html' => '', 'status' => 'draft' ];
		echo '<div class="wrap"><h1>Hub pages</h1>';
		echo '<p>An introduction for any place page: a state, county or city, or one narrowed to an activity such as <code>/al/hunting/</code>. It shows above the list of places and becomes the page&rsquo;s description in search results. A draft shows only to editors, on the page itself, marked as a draft.</p>';
		if ( ! empty( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success"><p>Saved.</p></div>';
		}
		if ( ! empty( $_GET['error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['error'] ) ) ) . '</p></div>';
		}
		if ( $all ) {
			echo '<table class="widefat striped" style="max-width:900px;margin:16px 0"><thead><tr><th>Page</th><th>Status</th><th>Updated</th><th></th></tr></thead><tbody>';
			ksort( $all );
			foreach ( $all as $p => $r ) {
				echo '<tr><td><a href="' . esc_url( home_url( $p ) ) . '" target="_blank" rel="noopener">' . esc_html( $p ) . '</a></td><td>' . ( 'publish' === ( $r['status'] ?? '' ) ? 'Published' : '<b>Draft</b>' ) . '</td><td>' . esc_html( ! empty( $r['updated'] ) ? wp_date( 'j M Y', (int) $r['updated'] ) : '' ) . '</td><td><a href="' . esc_url( admin_url( 'admin.php?page=rp-hubs&path=' . rawurlencode( $p ) ) ) . '">Edit</a></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<h2>' . ( $path && isset( $all[ $path ] ) ? 'Edit ' . esc_html( $path ) : 'New introduction' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="max-width:900px">';
		wp_nonce_field( 'rp_save_hub' );
		echo '<input type="hidden" name="action" value="rp_save_hub">';
		echo '<p><label><b>Page address</b><br><input type="text" name="path" class="regular-text" value="' . esc_attr( $path ) . '" placeholder="/al/hunting/" required></label><br><span class="description">The part after recplanet.com, or paste the whole address.</span></p>';
		wp_editor( (string) $row['html'], 'rp_hub_html', [ 'textarea_name' => 'html', 'textarea_rows' => 12, 'media_buttons' => false ] );
		echo '<p><label><input type="radio" name="status" value="draft"' . checked( 'publish' !== $row['status'], true, false ) . '> Draft (editors only)</label> &nbsp; <label><input type="radio" name="status" value="publish"' . checked( 'publish' === $row['status'], true, false ) . '> Published</label></p>';
		submit_button( 'Save introduction' );
		echo '</form>';
		if ( $path && isset( $all[ $path ] ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Delete this introduction?\');">';
			wp_nonce_field( 'rp_delete_hub' );
			echo '<input type="hidden" name="action" value="rp_delete_hub"><input type="hidden" name="path" value="' . esc_attr( $path ) . '">';
			submit_button( 'Delete', 'delete small', 'submit', false );
			echo '</form>';
		}
		echo '</div>';
	}

	public static function save(): void {
		check_admin_referer( 'rp_save_hub' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		$path = self::path( (string) wp_unslash( $_POST['path'] ?? '' ) );
		$back = admin_url( 'admin.php?page=rp-hubs' );
		if ( '' === $path ) {
			wp_safe_redirect( add_query_arg( 'error', rawurlencode( 'Give the page address, for example /al/hunting/.' ), $back ) );
			exit;
		}
		$all          = self::all();
		$all[ $path ] = [
			'html'    => wp_kses_post( (string) wp_unslash( $_POST['html'] ?? '' ) ),
			'status'  => 'publish' === ( $_POST['status'] ?? '' ) ? 'publish' : 'draft',
			'updated' => time(),
		];
		update_option( self::OPTION, $all, false );
		wp_safe_redirect( add_query_arg( [ 'path' => rawurlencode( $path ), 'saved' => 1 ], $back ) );
		exit;
	}

	public static function delete(): void {
		check_admin_referer( 'rp_delete_hub' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		$all = self::all();
		unset( $all[ self::path( (string) wp_unslash( $_POST['path'] ?? '' ) ) ] );
		update_option( self::OPTION, $all, false );
		wp_safe_redirect( admin_url( 'admin.php?page=rp-hubs' ) );
		exit;
	}

	// ------------------------------------------------------------------ the "at a glance" facts

	/**
	 * Facts for a place page from the index rows behind it: how many places each kind of steward manages, the top
	 * stewards by name, and the cities (or states, or counties) the places are in. Cached for a day per page.
	 */
	public static function glance( string $where, array $args, string $by ): array {
		global $wpdb;
		$key = 'rp_glance_' . md5( $where . '|' . wp_json_encode( $args ) . '|' . $by );
		$out = get_transient( $key );
		if ( is_array( $out ) ) {
			return $out;
		}
		$idx = table( 'park_index' );
		$q   = fn( string $sql ) => $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql );
		$out = [
			'levels'   => $q( "SELECT steward_level k, COUNT(*) n, COALESCE(SUM(acres),0) a FROM $idx WHERE ($where) GROUP BY steward_level ORDER BY n DESC" ),
			'stewards' => $q( "SELECT steward_term k, COUNT(*) n, COALESCE(SUM(acres),0) a FROM $idx WHERE ($where) AND steward_term > 0 GROUP BY steward_term ORDER BY n DESC, a DESC LIMIT 6" ),
			'places'   => in_array( $by, [ 'city', 'state', 'county' ], true ) ? $q( "SELECT $by k, COUNT(*) n, COALESCE(SUM(acres),0) a FROM $idx WHERE ($where) AND $by <> '' GROUP BY $by ORDER BY n DESC, a DESC LIMIT 10" ) : [],
		];
		set_transient( $key, $out, DAY_IN_SECONDS );
		return $out;
	}
}
