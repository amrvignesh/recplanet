<?php
/**
 * Template Name: Account
 * A member's own account: a menu on the left (a row of tabs on phones), one section at a time on the right, each at
 * its own address (?tab=profile|password|photos|posts|comments|delete) so links, Back and messages land in place.
 * Name, email (confirmed by a link sent to the new address), password, what they have added, and deleting the
 * account. Saved by the plugin (RP\Account).
 */
if ( ! defined( 'DONOTCACHEPAGE' ) ) {
	define( 'DONOTCACHEPAGE', true );     // every part of it is the member's own
}
nocache_headers();
get_header();
the_post();
$rp_u     = wp_get_current_user();
$rp_saved = sanitize_key( $_GET['rp_saved'] ?? '' );
$rp_said  = [
	'details'         => 'Saved.',
	'email'           => 'Almost done: we sent a link to your new address. Open it while signed in and the change takes effect. Until then your old address stays.',
	'email_confirmed' => 'Your new email address is confirmed. Use it to sign in from now on.',
	'password'        => 'Your password is changed.',
	'deleted'         => 'Your account is deleted. What you added stays on RecPlanet without your name. Thank you for being part of it.',
];
$rp_notice = ( isset( $rp_said[ $rp_saved ] ) ? '<div class="notice-ok">' . esc_html( $rp_said[ $rp_saved ] ) . '</div>' : '' )
	. ( ! empty( $_GET['rp_error'] ) ? '<div class="notice-bad">' . esc_html( sanitize_text_field( wp_unslash( $_GET['rp_error'] ) ) ) . '</div>' : '' );
/** Small line icons for the menu, drawn in the text colour. */
$rp_icon = function ( string $k ): string {
	$d = [
		'profile'  => '<circle cx="10" cy="7" r="3.5"/><path d="M3.5 17c.8-3.3 3.4-5 6.5-5s5.7 1.7 6.5 5"/>',
		'password' => '<rect x="4" y="9" width="12" height="8" rx="2"/><path d="M7 9V6.5a3 3 0 0 1 6 0V9"/>',
		'photos'   => '<rect x="3" y="5.5" width="14" height="11" rx="2"/><circle cx="10" cy="11" r="3"/><path d="M7.5 5.5 8.5 3.5h3l1 2"/>',
		'posts'    => '<path d="M4 16.5h3l8.5-8.5a2.1 2.1 0 0 0-3-3L4 13.5z"/><path d="M11 6.5l3 3"/>',
		'comments' => '<path d="M4 4.5h12a1.5 1.5 0 0 1 1.5 1.5v7a1.5 1.5 0 0 1-1.5 1.5H9l-4 3v-3H4A1.5 1.5 0 0 1 2.5 13V6A1.5 1.5 0 0 1 4 4.5z"/>',
		'delete'   => '<path d="M4 6h12M8 6V4h4v2M6 6l.8 10.5h6.4L14 6"/>',
	];
	return '<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $d[ $k ] ?? '' ) . '</svg>';
};
?>
<div class="wrap account">
  <?php if ( ! is_user_logged_in() ) : ?>
  <div class="phead one"><div><div class="eyebrow">Your account</div><h1>Your account</h1></div></div>
  <?php echo $rp_notice; ?>
  <div class="upload signin-to">
    <b class="ttl">Sign in to see your account</b>
    <div class="row-btns"><a class="btn btn-lime" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">Sign in</a><a class="btn btn-ghost" href="<?php echo esc_url( wp_registration_url() ); ?>">Join free</a></div>
  </div>
  <div style="height:40px"></div>
  <?php else :
	$rp_photos   = get_posts( [ 'post_type' => 'rp_photo', 'author' => $rp_u->ID, 'post_status' => [ 'pending', 'publish' ], 'posts_per_page' => 100, 'orderby' => 'date', 'order' => 'DESC' ] );
	$rp_posts    = RP\Member_Posts::mine();
	$rp_comments = get_comments( [ 'user_id' => $rp_u->ID, 'status' => [ 'approve', 'hold', 'spam' ], 'number' => 100, 'orderby' => 'comment_date_gmt', 'order' => 'DESC' ] );
	$rp_tabs     = [
		'profile'  => [ 'Profile', 'Your name and email' ],
		'password' => [ 'Password', 'Change your password' ],
		'photos'   => [ 'My photos', count( $rp_photos ) ],
		'posts'    => [ 'My blog posts', count( $rp_posts ) ],
		'comments' => [ 'My comments', count( $rp_comments ) ],
	];
	if ( RP\Account::can_delete( $rp_u->ID ) ) {
		$rp_tabs['delete'] = [ 'Delete account', '' ];
	}
	$rp_tab     = sanitize_key( $_GET['tab'] ?? 'profile' );
	$rp_tab     = isset( $rp_tabs[ $rp_tab ] ) ? $rp_tab : 'profile';
	$rp_pending = RP\Account::pending_email( $rp_u->ID );
	$rp_link    = fn( string $k ) => esc_url( 'profile' === $k ? get_permalink() : add_query_arg( 'tab', $k, get_permalink() ) );
	$rp_status  = fn( string $st ) => 'publish' === $st ? [ 'publish', 'Live' ] : ( 'pending' === $st ? [ 'pending', 'Waiting for review' ] : [ 'trash', 'Not published' ] );
  ?>
  <div class="acct">
    <aside class="acct-side">
      <div class="acct-who">
        <span class="acct-av" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( $rp_u->display_name, 0, 1 ) ) ); ?></span>
        <span><b><?php echo esc_html( $rp_u->display_name ); ?></b><small>Member since <?php echo esc_html( wp_date( 'F Y', strtotime( $rp_u->user_registered ) ) ); ?></small></span>
      </div>
      <nav class="acct-nav" aria-label="Your account">
        <?php foreach ( $rp_tabs as $k => [ $label, $extra ] ) : ?>
          <?php if ( 'photos' === $k ) : ?><span class="acct-sep" aria-hidden="true">What you have added</span><?php endif; ?>
          <a class="<?php echo esc_attr( trim( ( $k === $rp_tab ? 'on ' : '' ) . ( 'delete' === $k ? 'danger' : '' ) ) ); ?>" href="<?php echo $rp_link( $k ); ?>"<?php echo $k === $rp_tab ? ' aria-current="page"' : ''; ?>>
            <?php echo $rp_icon( $k ); ?><span><?php echo esc_html( $label ); ?></span><?php if ( is_int( $extra ) ) : ?><b class="cnt"><?php echo esc_html( number_format( $extra ) ); ?></b><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
    </aside>

    <section class="acct-main" aria-labelledby="acctTitle">
      <h1 id="acctTitle"><?php echo esc_html( $rp_tabs[ $rp_tab ][0] ); ?></h1>
      <?php echo $rp_notice; ?>

      <?php if ( 'profile' === $rp_tab ) : ?>
        <form class="upload" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <?php wp_nonce_field( 'rp_account_details' ); ?><input type="hidden" name="action" value="rp_account_details">
          <label for="a_name">Name <small>(shown next to your photos, posts and comments)</small><input id="a_name" type="text" name="display_name" required maxlength="60" autocomplete="name" value="<?php echo esc_attr( $rp_u->display_name ); ?>"></label>
          <label for="a_email">Email <small>(for signing in; never shown)</small><input id="a_email" type="email" name="email" required maxlength="120" autocomplete="email" value="<?php echo esc_attr( $rp_u->user_email ); ?>"></label>
          <?php if ( $rp_pending ) : ?><p class="note" style="margin:0">Waiting for you to confirm <b><?php echo esc_html( $rp_pending ); ?></b>: open the link we sent there. Saving another address replaces the request.</p><?php endif; ?>
          <p class="note" style="margin:0">Changing your email? We send a link to the new address; it takes effect once you open it. You sign in with your email or the username <b><?php echo esc_html( $rp_u->user_login ); ?></b>.</p>
          <div class="row-btns"><button class="btn btn-orange" type="submit">Save</button></div>
        </form>

      <?php elseif ( 'password' === $rp_tab ) : ?>
        <form class="upload" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <?php wp_nonce_field( 'rp_account_password' ); ?><input type="hidden" name="action" value="rp_account_password">
          <input type="text" name="username" value="<?php echo esc_attr( $rp_u->user_login ); ?>" autocomplete="username" hidden>
          <label for="a_cur">Current password<input id="a_cur" type="password" name="current" required autocomplete="current-password"></label>
          <label for="a_new">New password <small>(at least eight characters)</small><input id="a_new" type="password" name="new" required minlength="8" autocomplete="new-password"></label>
          <label for="a_again">New password again<input id="a_again" type="password" name="again" required minlength="8" autocomplete="new-password"></label>
          <div class="row-btns"><button class="btn btn-orange" type="submit">Change password</button><a href="<?php echo esc_url( wp_lostpassword_url() ); ?>">Forgotten your current one?</a></div>
        </form>

      <?php elseif ( 'photos' === $rp_tab ) : ?>
        <div class="acct-bar"><p class="note" style="margin:0">Photos show once an editor approves them.</p><a class="btn btn-orange" href="<?php echo esc_url( home_url( '/contest/#enter' ) ); ?>">Add a photo</a></div>
        <?php if ( $rp_photos ) : ?><div class="acct-photos">
          <?php foreach ( $rp_photos as $p ) : $live = 'publish' === $p->post_status; ?>
            <<?php echo $live ? 'a href="' . esc_url( get_permalink( $p ) ) . '"' : 'div'; ?> class="acct-photo">
              <span class="img"><?php echo has_post_thumbnail( $p ) ? get_the_post_thumbnail( $p, 'medium', [ 'loading' => 'lazy' ] ) : ''; ?></span>
              <b><?php echo esc_html( get_the_title( $p ) ); ?></b>
              <span class="meta"><span class="badge s-<?php echo $live ? 'publish' : 'pending'; ?>"><?php echo $live ? 'Live' : 'Waiting for review'; ?></span><?php if ( $live ) : ?><span><?php echo esc_html( rp_count( (int) get_post_meta( $p->ID, 'rp_votes', true ), 'vote', 'votes' ) ); ?></span><?php endif; ?></span>
            </<?php echo $live ? 'a' : 'div'; ?>>
          <?php endforeach; ?></div>
        <?php else : ?><div class="acct-empty">No photos yet. Any recreational photo can enter the contest: a trail, a lake, a day out.</div><?php endif; ?>

      <?php elseif ( 'posts' === $rp_tab ) : ?>
        <div class="acct-bar"><p class="note" style="margin:0">Posts go on the blog once an editor approves them; until then you can edit or withdraw them.</p><a class="btn btn-orange" href="<?php echo esc_url( home_url( '/write/' ) ); ?>">Write a post</a></div>
        <?php if ( $rp_posts ) : ?><div class="plist">
          <?php foreach ( $rp_posts as $p ) : [ $cls, $lbl ] = $rp_status( $p->post_status ); ?>
            <div class="prow mine"><span class="pname"><?php echo 'publish' === $p->post_status ? '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>' : esc_html( get_the_title( $p ) ?: 'Untitled' ); ?><small class="cmt"><?php echo esc_html( wp_date( 'j F Y', strtotime( $p->post_modified_gmt . ' UTC' ) ) ); ?></small></span><span class="badge s-<?php echo esc_attr( $cls ); ?>"><?php echo esc_html( $lbl ); ?></span><span class="acts"><?php if ( 'pending' === $p->post_status ) : ?><a href="<?php echo esc_url( add_query_arg( 'edit', $p->ID, home_url( '/write/' ) ) ); ?>">Edit</a><?php endif; ?></span></div>
          <?php endforeach; ?></div>
        <?php else : ?><div class="acct-empty">No posts yet. Write about a park, a trail or a trip.</div><?php endif; ?>

      <?php elseif ( 'comments' === $rp_tab ) : ?>
        <p class="note" style="margin:0 0 12px">Comments show once an editor approves them.</p>
        <?php if ( $rp_comments ) : ?><div class="plist">
          <?php foreach ( $rp_comments as $c ) : $ok = '1' === (string) $c->comment_approved; $bad = in_array( $c->comment_approved, [ 'spam', 'trash' ], true ); ?>
            <div class="prow mine"><span class="pname"><a href="<?php echo esc_url( $ok ? get_comment_link( $c ) : get_permalink( (int) $c->comment_post_ID ) ); ?>"><?php echo esc_html( get_the_title( (int) $c->comment_post_ID ) ); ?></a><small class="cmt"><?php echo esc_html( wp_trim_words( $c->comment_content, 20 ) ); ?></small></span><span class="badge s-<?php echo $ok ? 'publish' : ( $bad ? 'trash' : 'pending' ); ?>"><?php echo $ok ? 'Live' : ( $bad ? 'Not published' : 'Waiting for approval' ); ?></span><span class="acts"></span></div>
          <?php endforeach; ?></div>
        <?php else : ?><div class="acct-empty">No comments yet. Members can comment on blog posts and add notes to parks.</div><?php endif; ?>

      <?php elseif ( 'delete' === $rp_tab ) : ?>
        <form class="upload danger" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Delete your account? This cannot be undone.');">
          <?php wp_nonce_field( 'rp_account_delete' ); ?><input type="hidden" name="action" value="rp_account_delete">
          <p style="margin:0">Your name, email and password are removed and you are signed out. What you added stays on RecPlanet without your name: your photos, posts and comments move to an anonymous account, and your votes still count. This cannot be undone.</p>
          <label for="a_delpw">Your password<input id="a_delpw" type="password" name="password" required autocomplete="current-password"></label>
          <label class="ck"><input type="checkbox" name="sure" value="1" required>I understand: delete my account.</label>
          <div class="row-btns"><button class="btn btn-ghost danger-btn" type="submit">Delete my account</button></div>
        </form>
      <?php endif; ?>
    </section>
  </div>
  <?php endif; ?>
</div>
<?php get_footer(); ?>
