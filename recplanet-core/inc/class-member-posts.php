<?php
namespace RP;

defined( 'ABSPATH' ) || exit;

/**
 * Members write blog posts from /write/ (theme template page-write.php) and never see wp-admin.
 *
 *   - Every submission is a `post` with status pending, authored by the member. An editor publishes it (approve) or
 *     moves it to the trash (decline) from the normal Posts screen, which shows a pending count.
 *   - A member can edit or withdraw a post only while it is pending; once live, changes go through an editor.
 *   - Content goes through WordPress's kses (members lack unfiltered_html); links get rel="nofollow ugc".
 *   - Photos inside the text come from the media window, limited for members to images of 20 MB or less and to
 *     their own uploads.
 *   - Editors are emailed about each submission; the member is emailed when it goes live or is declined.
 * Posts written here carry the meta rp_member_post = 1, which is what the emails key on.
 */
class Member_Posts {

	const CAP       = 'rp_write_posts';
	const PER_DAY   = 3;
	const MAX_CHARS = 30000;
	const MAX_IMGS  = 15;
	const MAX_BYTES = 20 * 1024 * 1024;     // the same ceiling as contest photos

	public static function init(): void {
		add_action( 'admin_post_rp_save_post', [ __CLASS__, 'save' ] );
		add_action( 'admin_post_rp_withdraw_post', [ __CLASS__, 'withdraw' ] );
		foreach ( [ 'rp_save_post', 'rp_withdraw_post' ] as $a ) {
			add_action( "admin_post_nopriv_$a", fn() => self::go( wp_login_url( self::page() ) ) );
		}
		add_filter( 'upload_mimes', [ __CLASS__, 'mimes' ], 20 );
		add_filter( 'wp_handle_upload_prefilter', [ __CLASS__, 'prefilter' ] );
		add_filter( 'ajax_query_attachments_args', [ __CLASS__, 'own_media' ] );
		add_filter( 'map_meta_cap', [ __CLASS__, 'own_attachment' ], 10, 4 );
		add_action( 'transition_post_status', [ __CLASS__, 'status_changed' ], 10, 3 );
		add_action( 'admin_menu', [ __CLASS__, 'badge' ], 99 );
	}

	/** The /write/ page. */
	public static function page(): string {
		return home_url( '/write/' );
	}

	/** Members and anyone else who cannot edit other people's posts: the limits below apply to them. */
	private static function limited(): bool {
		return is_user_logged_in() && ! current_user_can( 'edit_others_posts' );
	}

	/** A post the current member may still change: theirs, a blog post, waiting for review. */
	public static function editable( int $id ): ?\WP_Post {
		$p = $id ? get_post( $id ) : null;
		return ( $p && 'post' === $p->post_type && 'pending' === $p->post_status && (int) $p->post_author === get_current_user_id() ) ? $p : null;
	}

	/** The member's posts for the "Your posts" list: waiting, live, and declined (trashed by an editor). */
	public static function mine(): array {
		if ( ! is_user_logged_in() ) {
			return [];
		}
		$q = new \WP_Query( [
			'post_type' => 'post', 'author' => get_current_user_id(), 'post_status' => [ 'pending', 'publish', 'trash' ],
			'posts_per_page' => 50, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true,
		] );
		// A post the member withdrew themselves is gone from the list; one an editor declined stays, marked.
		return array_values( array_filter( $q->posts, fn( $p ) => 'trash' !== $p->post_status || get_post_meta( $p->ID, 'rp_declined', true ) ) );
	}

	// ------------------------------------------------------------------ saving

	public static function save(): void {
		check_admin_referer( 'rp_save_post' );
		$back = self::page();
		if ( ! current_user_can( self::CAP ) ) {
			self::fail( 'Your account cannot write posts.', $back );
		}
		$id   = (int) ( $_POST['post_id'] ?? 0 );
		$post = $id ? self::editable( $id ) : null;
		if ( $id && ! $post ) {
			self::fail( 'That post can no longer be changed: it has been reviewed already.', $back );
		}
		if ( $id ) {
			$back = add_query_arg( 'edit', $id, $back );
		}
		if ( '' !== trim( (string) ( $_POST['website'] ?? '' ) ) ) {         // the honeypot
			self::fail( 'Something went wrong. Please try again.', $back );
		}
		$title   = trim( sanitize_text_field( wp_unslash( $_POST['post_title'] ?? '' ) ) );
		$content = trim( (string) wp_unslash( $_POST['rp_content'] ?? '' ) );
		if ( '' === $title || '' === trim( wp_strip_all_tags( $content ) ) ) {
			self::fail( 'Give the post a title and some text.', $back );
		}
		if ( empty( $_POST['rights'] ) ) {
			self::fail( 'Tick the box to confirm you wrote it and the photos are yours.', $back );
		}
		if ( mb_strlen( wp_strip_all_tags( $content ) ) > self::MAX_CHARS ) {
			self::fail( 'That is longer than ' . number_format( self::MAX_CHARS ) . ' characters. Split it into two posts.', $back );
		}
		if ( substr_count( strtolower( $content ), '<img' ) > self::MAX_IMGS ) {
			self::fail( 'Up to ' . self::MAX_IMGS . ' photos in one post.', $back );
		}
		if ( ! $post ) {
			$key = 'rp_write_rl_' . get_current_user_id();
			if ( (int) get_transient( $key ) >= self::PER_DAY ) {
				self::fail( self::PER_DAY . ' new posts a day is the limit. Try again tomorrow.', $back );
			}
		}

		// kses runs on save for anyone without unfiltered_html; links written by members are marked as theirs.
		$content = wp_unslash( wp_rel_ugc( wp_slash( $content ) ) );
		$data    = [
			'post_type'    => 'post',
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => 'pending',
			'post_author'  => get_current_user_id(),
		];
		if ( $post ) {
			$data['ID'] = $post->ID;
		}
		$saved = $post ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $saved ) || ! $saved ) {
			self::fail( 'Could not save the post. Try again.', $back );
		}
		$id = (int) $saved;
		if ( ! $post ) {
			set_transient( 'rp_write_rl_' . get_current_user_id(), (int) get_transient( 'rp_write_rl_' . get_current_user_id() ) + 1, DAY_IN_SECONDS );
		}
		update_post_meta( $id, 'rp_member_post', 1 );

		$tags = array_slice( array_values( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['tags'] ?? '' ) ) ) ) ) ), 0, 10 );
		wp_set_post_tags( $id, $tags, false );

		$park = (int) ( $_POST['park_id'] ?? 0 );
		if ( $park && POST_PARK === get_post_type( $park ) && 'publish' === get_post_status( $park ) ) {
			update_post_meta( $id, 'rp_park_id', $park );
		} else {
			delete_post_meta( $id, 'rp_park_id' );
		}

		self::attach_images( $id, $content );
		$cover = self::cover( $id );
		if ( is_string( $cover ) ) {
			self::fail( $cover, add_query_arg( 'edit', $id, self::page() ) );
		}

		self::tell_editors( $id, (bool) $post );
		self::go( add_query_arg( 'rp_saved', $post ? 'updated' : 'new', self::page() ) . '#yours' );
	}

	/** Photos placed in the text were uploaded before the post existed: attach the member's own to it. */
	private static function attach_images( int $id, string $content ): void {
		if ( ! preg_match_all( '/wp-image-(\d+)/', $content, $m ) ) {
			return;
		}
		foreach ( array_unique( array_map( 'intval', $m[1] ) ) as $att ) {
			$a = get_post( $att );
			if ( $a && 'attachment' === $a->post_type && (int) $a->post_author === get_current_user_id() && ! $a->post_parent ) {
				wp_update_post( [ 'ID' => $att, 'post_parent' => $id ] );
			}
		}
	}

	/** The cover: an uploaded file when one was chosen, else the first photo in the text. An error message on failure. */
	private static function cover( int $id ): ?string {
		if ( ! empty( $_FILES['cover']['tmp_name'] ) ) {
			$type = wp_check_filetype_and_ext( $_FILES['cover']['tmp_name'], $_FILES['cover']['name'] );
			if ( ! in_array( $type['type'], [ 'image/jpeg', 'image/png', 'image/webp' ], true ) ) {
				return 'The cover photo must be a JPEG, PNG or WebP image. The post was saved without it.';
			}
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			$att = media_handle_upload( 'cover', $id );
			if ( is_wp_error( $att ) ) {
				return 'The cover photo could not be saved (' . $att->get_error_message() . '). The post was saved without it.';
			}
			set_post_thumbnail( $id, $att );
			update_post_meta( $att, '_wp_attachment_image_alt', get_the_title( $id ) );
			return null;
		}
		if ( ! has_post_thumbnail( $id ) && preg_match( '/wp-image-(\d+)/', (string) get_post_field( 'post_content', $id ), $m ) ) {
			$a = get_post( (int) $m[1] );
			if ( $a && (int) $a->post_author === (int) get_post_field( 'post_author', $id ) ) {
				set_post_thumbnail( $id, $a->ID );
			}
		}
		return null;
	}

	/** Withdraw: the member's own post, while it still waits, goes to the trash. */
	public static function withdraw(): void {
		$id = (int) ( $_POST['post_id'] ?? 0 );
		check_admin_referer( 'rp_withdraw_post_' . $id );
		if ( ! self::editable( $id ) ) {
			self::fail( 'That post can no longer be withdrawn: it has been reviewed already.', self::page() );
		}
		wp_trash_post( $id );
		self::go( add_query_arg( 'rp_saved', 'withdrawn', self::page() ) . '#yours' );
	}

	private static function fail( string $message, string $back ): void {
		self::go( add_query_arg( 'rp_error', rawurlencode( $message ), $back ) );
	}

	private static function go( string $to ): void {
		wp_safe_redirect( $to );
		exit;
	}

	// ------------------------------------------------------------------ uploads by members

	/** Members upload images only. */
	public static function mimes( array $mimes ): array {
		if ( ! self::limited() ) {
			return $mimes;
		}
		return array_intersect_key( $mimes, array_flip( [ 'jpg|jpeg|jpe', 'png', 'gif', 'webp' ] ) );
	}

	public static function prefilter( array $file ): array {
		if ( self::limited() && (int) ( $file['size'] ?? 0 ) > self::MAX_BYTES ) {
			$file['error'] = 'Photos can be up to 20 MB.';
		}
		return $file;
	}

	/** In the media window a member sees only what they uploaded. */
	public static function own_media( array $args ): array {
		if ( self::limited() ) {
			$args['author'] = get_current_user_id();
		}
		return $args;
	}

	/**
	 * The media window inserts a photo into the text only for someone who may edit that attachment, which core ties
	 * to edit_posts. A writer may edit their own uploads and nothing else.
	 */
	public static function own_attachment( array $caps, string $cap, int $user_id, array $args ): array {
		if ( 'edit_post' !== $cap || empty( $args[0] ) || ! user_can( $user_id, self::CAP ) ) {
			return $caps;
		}
		$p = get_post( (int) $args[0] );
		return ( $p && 'attachment' === $p->post_type && (int) $p->post_author === $user_id ) ? [ 'upload_files' ] : $caps;
	}

	// ------------------------------------------------------------------ emails and the admin

	private static function editors_address(): string {
		return get_option( 'rp_contact_email', '' ) ?: get_option( 'admin_email' );
	}

	private static function tell_editors( int $id, bool $edited ): void {
		$who = wp_get_current_user()->display_name;
		wp_mail( self::editors_address(),
			'[RecPlanet] ' . ( $edited ? 'Edited post to review: ' : 'New post to review: ' ) . get_the_title( $id ),
			$who . ( $edited ? ' changed a post that is waiting for review.' : ' wrote a post for the blog.' ) . "\n\n"
			. 'Read and publish it (or move it to the trash to decline it):' . "\n" . admin_url( 'post.php?post=' . $id . '&action=edit' ) . "\n\n"
			. 'Everything waiting: ' . admin_url( 'edit.php?post_status=pending&post_type=post' ) . "\n" );
	}

	/** Approve = publish, decline = trash: the member hears about either, unless they withdrew it themselves. */
	public static function status_changed( string $new, string $old, \WP_Post $post ): void {
		if ( 'post' !== $post->post_type || 'pending' !== $old || ! get_post_meta( $post->ID, 'rp_member_post', true ) ) {
			return;
		}
		$author = get_userdata( (int) $post->post_author );
		if ( ! $author || (int) $post->post_author === get_current_user_id() ) {
			return;
		}
		if ( 'publish' === $new ) {
			delete_post_meta( $post->ID, 'rp_declined' );
			wp_mail( $author->user_email, '[RecPlanet] Your post is live: ' . $post->post_title,
				'Hello ' . $author->display_name . ",\n\nYour post \"" . $post->post_title . '" has been approved and is on RecPlanet now:' . "\n" . get_permalink( $post ) . "\n\nThank you for writing it.\n" );
		} elseif ( 'trash' === $new ) {
			update_post_meta( $post->ID, 'rp_declined', 1 );
			wp_mail( $author->user_email, '[RecPlanet] Your post was not published: ' . $post->post_title,
				'Hello ' . $author->display_name . ",\n\nAn editor read your post \"" . $post->post_title . '" and decided not to publish it.' . "\n" . 'If you would like to know why, write to us: ' . home_url( '/contact/' ) . "\n" );
		}
	}

	/** "Posts (3)" on the admin menu while members' posts wait, as Photos does. */
	public static function badge(): void {
		global $menu;
		$n = (int) ( wp_count_posts( 'post' )->pending ?? 0 );
		if ( ! $n || ! is_array( $menu ) ) {
			return;
		}
		foreach ( $menu as $i => $item ) {
			if ( isset( $item[2] ) && 'edit.php' === $item[2] ) {
				$menu[ $i ][0] .= ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . $n . '</span></span>';
			}
		}
	}
}
