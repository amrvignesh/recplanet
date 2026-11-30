<?php
namespace RP;

defined( 'ABSPATH' ) || exit;

/**
 * A member's own account, at /account/ (theme template page-account.php). Members never see wp-admin, so this is
 * where they change their name, email and password, see what they have added, and delete the account.
 *
 *   - Email: a new address takes effect only after the member opens the link sent to it (the one email this page
 *     sends; the site sends members nothing but account confirmation, email verification and two-factor mail).
 *   - Password: the current one is required; the member stays signed in.
 *   - Delete: confirmed with the password. Everything the member added (photos, posts, uploads, comments, votes,
 *     answers, prize-draw records) moves to a new, unique anonymous account with no role and no email, so photos and
 *     vote counts stay whole; then the member's own account is removed. Editors and administrators cannot delete
 *     their accounts here.
 */
class Account {

	const EMAIL_TTL = 2 * DAY_IN_SECONDS;

	public static function init(): void {
		foreach ( [ 'rp_account_details', 'rp_account_password', 'rp_account_delete' ] as $a ) {
			add_action( "admin_post_$a", [ __CLASS__, str_replace( 'rp_account_', '', $a ) ] );
			add_action( "admin_post_nopriv_$a", fn() => self::go( wp_login_url( self::page() ) ) );
		}
		add_action( 'template_redirect', [ __CLASS__, 'confirm_email' ] );
		// Members get no mail but account confirmation, email verification and two-factor messages.
		add_filter( 'send_password_change_email', [ __CLASS__, 'staff_only' ], 10, 3 );
		add_filter( 'send_email_change_email', [ __CLASS__, 'staff_only' ], 10, 3 );
		add_filter( 'pre_option_comments_notify', fn() => '0' );
	}

	public static function page(): string {
		return home_url( '/account/' );
	}

	/** Core's "your password / email was changed" notices: kept for editors and administrators only. */
	public static function staff_only( $send, $user, $userdata ): bool {
		return (bool) $send && isset( $user['ID'] ) && user_can( (int) $user['ID'], 'edit_posts' );
	}

	/** A member may delete their own account here; editors and administrators may not. */
	public static function can_delete( int $user_id ): bool {
		return $user_id > 0 && ! user_can( $user_id, 'edit_posts' ) && ! user_can( $user_id, 'edit_rp_parks' );
	}

	/** The address waiting for confirmation, or ''. */
	public static function pending_email( int $user_id ): string {
		$p = get_user_meta( $user_id, 'rp_pending_email', true );
		return is_array( $p ) && ( $p['time'] ?? 0 ) + self::EMAIL_TTL > time() ? (string) $p['email'] : '';
	}

	// ------------------------------------------------------------------ handlers

	/** Name and email. */
	public static function details(): void {
		check_admin_referer( 'rp_account_details' );
		$u    = wp_get_current_user();
		$name = trim( sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) ) );
		if ( '' === $name || mb_strlen( $name ) > 60 ) {
			self::fail( 'Give a name of up to 60 characters. It is shown next to your photos, posts and comments.' );
		}
		if ( $name !== $u->display_name ) {
			wp_update_user( [ 'ID' => $u->ID, 'display_name' => $name, 'nickname' => $name ] );
		}
		$email = trim( sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ) );
		if ( '' !== $email && strtolower( $email ) !== strtolower( $u->user_email ) ) {
			if ( ! is_email( $email ) ) {
				self::fail( 'That email address does not look right.' );
			}
			if ( email_exists( $email ) ) {
				self::fail( 'That email already belongs to another account.' );
			}
			if ( self::too_many( 'email_' . $u->ID, 5, HOUR_IN_SECONDS ) ) {
				self::fail( 'Too many changes in an hour. Try again later.' );
			}
			$hash = wp_generate_password( 32, false, false );
			update_user_meta( $u->ID, 'rp_pending_email', [ 'email' => $email, 'hash' => wp_hash_password( $hash ), 'time' => time() ] );
			$link = add_query_arg( [ 'confirm_email' => $hash ], self::page() );
			wp_mail( $email, '[RecPlanet] Confirm your new email address',
				'Hello ' . $name . ",\n\nSomeone, probably you, asked to use this address for a RecPlanet account. To confirm it, open this link while signed in:\n\n" . $link . "\n\nThe link works for two days. If you did not ask for this, ignore this email; nothing changes.\n" );
			self::done( 'email', 'profile' );
		}
		self::done( 'details', 'profile' );
	}

	/** The link from the confirmation email: switch the address once it is opened by the same, signed-in member. */
	public static function confirm_email(): void {
		if ( empty( $_GET['confirm_email'] ) || ! is_page( 'account' ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			self::go( wp_login_url( add_query_arg( 'confirm_email', rawurlencode( (string) wp_unslash( $_GET['confirm_email'] ) ), self::page() ) ) );
		}
		$u = wp_get_current_user();
		$p = get_user_meta( $u->ID, 'rp_pending_email', true );
		$h = sanitize_text_field( wp_unslash( $_GET['confirm_email'] ) );
		if ( ! is_array( $p ) || ( $p['time'] ?? 0 ) + self::EMAIL_TTL < time() || ! wp_check_password( $h, (string) $p['hash'] ) ) {
			self::fail( 'That confirmation link has expired or belongs to another request. Ask for a new one below.' );
		}
		if ( email_exists( $p['email'] ) ) {
			delete_user_meta( $u->ID, 'rp_pending_email' );
			self::fail( 'That email now belongs to another account.' );
		}
		wp_update_user( [ 'ID' => $u->ID, 'user_email' => $p['email'] ] );
		delete_user_meta( $u->ID, 'rp_pending_email' );
		self::done( 'email_confirmed', 'profile' );
	}

	/** Password: the current one, then the new one twice. The member stays signed in. */
	public static function password(): void {
		check_admin_referer( 'rp_account_password' );
		$u = wp_get_current_user();
		if ( self::too_many( 'pw_' . $u->ID, 6, 15 * MINUTE_IN_SECONDS ) ) {
			self::fail( 'Too many tries. Wait a quarter of an hour and try again.', 'password' );
		}
		$cur = (string) wp_unslash( $_POST['current'] ?? '' );
		$new = (string) wp_unslash( $_POST['new'] ?? '' );
		if ( ! wp_check_password( $cur, $u->user_pass, $u->ID ) ) {
			self::fail( 'Your current password is not right.', 'password' );
		}
		if ( strlen( $new ) < 8 ) {
			self::fail( 'Choose a new password of at least eight characters.', 'password' );
		}
		if ( $new !== (string) wp_unslash( $_POST['again'] ?? '' ) ) {
			self::fail( 'The two new passwords are not the same.', 'password' );
		}
		wp_update_user( [ 'ID' => $u->ID, 'user_pass' => $new ] );     // core signs the member back in on this request
		self::done( 'password', 'password' );
	}

	/** Delete the account: everything the member added moves to a new anonymous account first. */
	public static function delete(): void {
		check_admin_referer( 'rp_account_delete' );
		$u = wp_get_current_user();
		if ( ! self::can_delete( $u->ID ) ) {
			self::fail( 'Editor and administrator accounts cannot be deleted here.', 'delete' );
		}
		if ( self::too_many( 'del_' . $u->ID, 6, 15 * MINUTE_IN_SECONDS ) ) {
			self::fail( 'Too many tries. Wait a quarter of an hour and try again.', 'delete' );
		}
		if ( empty( $_POST['sure'] ) || ! wp_check_password( (string) wp_unslash( $_POST['password'] ?? '' ), $u->user_pass, $u->ID ) ) {
			self::fail( 'Tick the box and enter your password to delete the account.', 'delete' );
		}
		$anon = self::anonymise( $u->ID );
		if ( ! $anon ) {
			self::fail( 'The account could not be deleted. Please write to us through the contact page.', 'delete' );
		}
		wp_logout();
		self::go( add_query_arg( 'rp_saved', 'deleted', self::page() ) );
	}

	/**
	 * Move everything a member added to a new anonymous account (no role, no email, "Anonymous member"), then remove
	 * the member. Returns the anonymous account's ID, or 0 on failure. Also used by editors over WP-CLI.
	 */
	public static function anonymise( int $user_id ): int {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$anon = wp_insert_user( [
			'user_login'   => 'anonymous-' . strtolower( wp_generate_password( 10, false, false ) ),
			'user_pass'    => wp_generate_password( 40, true, true ),
			'user_email'   => '',
			'display_name' => 'Anonymous member',
			'nickname'     => 'Anonymous member',
			'role'         => '',
		] );
		if ( is_wp_error( $anon ) ) {
			return 0;
		}
		update_user_meta( $anon, 'rp_anonymised_at', time() );
		// Comments keep their text and place in the thread; the name, email and IP they carried go.
		$wpdb->update( $wpdb->comments, [ 'user_id' => $anon, 'comment_author' => 'Anonymous member', 'comment_author_email' => '', 'comment_author_url' => '', 'comment_author_IP' => '' ], [ 'user_id' => $user_id ] );
		// Votes and "still right?" answers count on; they belong to the anonymous account now.
		foreach ( [ 'votes', 'freshness' ] as $t ) {
			$wpdb->update( table( $t ), [ 'user_id' => $anon ], [ 'user_id' => $user_id ] );
		}
		$draws = (array) get_option( 'rp_draws', [] );
		foreach ( $draws as $i => $d ) {
			if ( (int) ( $d['user_id'] ?? 0 ) === $user_id ) {
				$draws[ $i ]['user_id'] = $anon;
			}
		}
		update_option( 'rp_draws', $draws, false );
		// Photos, posts and uploads are reassigned by core as the member is removed.
		if ( ! wp_delete_user( $user_id, $anon ) ) {
			return 0;
		}
		clean_user_cache( $anon );
		return (int) $anon;
	}

	// ------------------------------------------------------------------ helpers

	private static function too_many( string $what, int $limit, int $window ): bool {
		$key = 'rp_acct_' . $what;
		$n   = (int) get_transient( $key );
		set_transient( $key, $n + 1, $window );
		return $n >= $limit;
	}

	/** Back to a tab of /account/ with a message. */
	private static function fail( string $message, string $tab = 'profile' ): void {
		self::go( add_query_arg( [ 'tab' => $tab, 'rp_error' => rawurlencode( $message ) ], self::page() ) );
	}

	private static function done( string $what, string $tab ): void {
		self::go( add_query_arg( [ 'tab' => $tab, 'rp_saved' => $what ], self::page() ) );
	}

	private static function go( string $to ): void {
		wp_safe_redirect( $to );
		exit;
	}
}
