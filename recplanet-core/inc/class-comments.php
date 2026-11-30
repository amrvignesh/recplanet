<?php
namespace RP;

defined( 'ABSPATH' ) || exit;

/**
 * Comments: members only, and every one waits for an editor.
 *
 *   - Signed-in members comment on blog posts and on parks ("Notes from visitors"). Photos take no new comments.
 *   - Every comment from someone who cannot moderate is held, including a member's comment on their own post (core
 *     would approve that one), whatever the Discussion settings say. Editors approve them under Comments.
 *   - Ten comments an hour per member, on top of core's flood check.
 *   - The commenter is emailed when their comment is approved; core already emails moderators about each new one and
 *     tells a post's author when a comment on it is approved.
 *   - The theme's comments.php draws the list and the form; Jetpack's / WordPress.com's own comment form is switched
 *     off for these post types so that one is used.
 */
class Comments {

	const PER_HOUR = 10;

	/**
	 * Called when the plugin file loads, before plugins_loaded: WordPress.com's comment layer (Jetpack Comments or
	 * "Verbum", from the wpcomsh mu-plugin) decides on plugins_loaded whether to take over the comment form, and it
	 * would also let visitors comment through Facebook without an account. An empty enable_verbum_commenting turns
	 * it off, so the theme's comments.php and the rules below apply.
	 */
	public static function early(): void {
		add_filter( 'pre_option_enable_verbum_commenting', fn() => '0' );
	}

	public static function init(): void {
		add_filter( 'pre_option_comment_registration', fn() => '1' );
		add_filter( 'pre_option_comment_moderation', fn() => '1' );
		add_filter( 'pre_option_comment_previously_approved', fn() => '0' );
		add_filter( 'pre_comment_approved', [ __CLASS__, 'hold' ], 20, 2 );
		add_filter( 'comments_open', [ __CLASS__, 'open' ], 10, 2 );
		add_filter( 'pings_open', [ __CLASS__, 'open' ], 10, 2 );
		foreach ( [ 'post', POST_PARK, POST_PHOTO ] as $type ) {
			add_filter( "jetpack_comment_form_enabled_for_$type", '__return_false' );
		}
		add_action( 'transition_comment_status', [ __CLASS__, 'approved' ], 10, 3 );
		add_filter( 'get_comment_link', [ __CLASS__, 'park_link' ], 10, 2 );
	}

	/**
	 * A comment on a park links to the park's own address plus #comment-N. Core's form would be
	 * /{st}/{city}/{park}/comment-page-1/, which no park rule matches (park URLs are the old site's exact paths), and
	 * the 404 handler then sent the member to a same-named park elsewhere. The same link is where the member lands
	 * after commenting.
	 */
	public static function park_link( string $link, $comment ): string {
		$c = get_comment( $comment );
		if ( ! $c || POST_PARK !== get_post_type( (int) $c->comment_post_ID ) ) {
			return $link;
		}
		return get_permalink( (int) $c->comment_post_ID ) . '#comment-' . $c->comment_ID;
	}

	/** Open on published blog posts (each post's own setting still counts) and published parks; never on photos. */
	public static function open( bool $open, $post_id ): bool {
		$p = get_post( $post_id );
		if ( ! $p ) {
			return $open;
		}
		if ( POST_PHOTO === $p->post_type ) {
			return false;
		}
		if ( POST_PARK === $p->post_type ) {
			return 'publish' === $p->post_status;
		}
		return $open;
	}

	/** Hold every comment from anyone who cannot moderate; leave spam and trash verdicts alone; limit the rate. */
	public static function hold( $approved, array $data ) {
		if ( is_wp_error( $approved ) || in_array( $approved, [ 'spam', 'trash' ], true ) ) {
			return $approved;
		}
		$user = (int) ( $data['user_id'] ?? 0 );
		if ( $user && user_can( $user, 'moderate_comments' ) ) {
			return $approved;
		}
		$key = 'rp_comment_rl_' . ( $user ?: Votes::voter_hash() );
		$n   = (int) get_transient( $key );
		if ( $n >= self::PER_HOUR ) {
			return new \WP_Error( 'comment_flood', 'That is ' . self::PER_HOUR . ' comments in an hour. Please wait a while before writing another.', 429 );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return 0;
	}

	/** Tell the commenter when an editor approves their comment. */
	public static function approved( string $new, string $old, \WP_Comment $c ): void {
		if ( 'approved' !== $new || 'unapproved' !== $old || ! $c->user_id || (int) $c->user_id === get_current_user_id() ) {
			return;
		}
		$u = get_userdata( (int) $c->user_id );
		if ( ! $u ) {
			return;
		}
		wp_mail( $u->user_email, '[RecPlanet] Your comment is live',
			'Hello ' . $u->display_name . ",\n\nYour comment on \"" . get_the_title( (int) $c->comment_post_ID ) . '" has been approved:' . "\n" . get_comment_link( $c ) . "\n" );
	}
}
