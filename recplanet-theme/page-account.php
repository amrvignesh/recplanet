<?php
/**
 * Template Name: Account
 * A member's own account: name, email (confirmed by a link sent to the new address), password, what they have
 * added, and deleting the account. Saved by the plugin (RP\Account).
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
$rp_post_url = fn( WP_Post $p ) => 'publish' === $p->post_status ? get_permalink( $p ) : '';
?>
<div class="wrap writer account">
  <div class="phead one">
    <div>
      <div class="eyebrow">Your account</div>
      <h1><?php echo is_user_logged_in() ? esc_html( $rp_u->display_name ) : 'Your account'; ?></h1>
      <?php if ( is_user_logged_in() ) : ?><p class="lead" style="margin-top:14px">Your name, email and password, and everything you have added to RecPlanet.</p><?php endif; ?>
    </div>
  </div>

  <?php if ( isset( $rp_said[ $rp_saved ] ) ) : ?><div class="notice-ok"><?php echo esc_html( $rp_said[ $rp_saved ] ); ?></div><?php endif; ?>
  <?php if ( ! empty( $_GET['rp_error'] ) ) : ?><div class="notice-bad"><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['rp_error'] ) ) ); ?></div><?php endif; ?>

  <?php if ( ! is_user_logged_in() ) : ?>
    <div class="upload signin-to">
      <b class="ttl">Sign in to see your account</b>
      <div class="row-btns"><a class="btn btn-lime" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">Sign in</a><a class="btn btn-ghost" href="<?php echo esc_url( wp_registration_url() ); ?>">Join free</a></div>
    </div>
  <?php else : $rp_pending = RP\Account::pending_email( $rp_u->ID ); ?>

  <div class="acct-grid">
    <form class="upload" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="details">
      <b class="ttl">Your details</b>
      <?php wp_nonce_field( 'rp_account_details' ); ?><input type="hidden" name="action" value="rp_account_details">
      <label for="a_name">Name <small>(shown next to your photos, posts and comments)</small><input id="a_name" type="text" name="display_name" required maxlength="60" autocomplete="name" value="<?php echo esc_attr( $rp_u->display_name ); ?>"></label>
      <label for="a_email">Email <small>(for signing in; never shown)</small><input id="a_email" type="email" name="email" required maxlength="120" autocomplete="email" value="<?php echo esc_attr( $rp_u->user_email ); ?>"></label>
      <?php if ( $rp_pending ) : ?><p class="note" style="margin:0">Waiting for you to confirm <b><?php echo esc_html( $rp_pending ); ?></b>: open the link we sent there. Saving another address replaces the request.</p><?php endif; ?>
      <p class="note" style="margin:0">Signing in: your email, or the username <b><?php echo esc_html( $rp_u->user_login ); ?></b>.</p>
      <div class="row-btns"><button class="btn btn-orange" type="submit">Save</button></div>
    </form>

    <form class="upload" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="password">
      <b class="ttl">Password</b>
      <?php wp_nonce_field( 'rp_account_password' ); ?><input type="hidden" name="action" value="rp_account_password">
      <input type="text" name="username" value="<?php echo esc_attr( $rp_u->user_login ); ?>" autocomplete="username" hidden>
      <label for="a_cur">Current password<input id="a_cur" type="password" name="current" required autocomplete="current-password"></label>
      <label for="a_new">New password <small>(at least eight characters)</small><input id="a_new" type="password" name="new" required minlength="8" autocomplete="new-password"></label>
      <label for="a_again">New password again<input id="a_again" type="password" name="again" required minlength="8" autocomplete="new-password"></label>
      <div class="row-btns"><button class="btn btn-orange" type="submit">Change password</button><a href="<?php echo esc_url( wp_lostpassword_url() ); ?>">Forgotten it?</a></div>
    </form>
  </div>

  <?php
  $rp_photos   = get_posts( [ 'post_type' => 'rp_photo', 'author' => $rp_u->ID, 'post_status' => [ 'pending', 'publish' ], 'posts_per_page' => 100, 'orderby' => 'date', 'order' => 'DESC' ] );
  $rp_posts    = RP\Member_Posts::mine();
  $rp_comments = get_comments( [ 'user_id' => $rp_u->ID, 'status' => [ 'approve', 'hold', 'spam' ], 'number' => 50, 'orderby' => 'comment_date_gmt', 'order' => 'DESC' ] );
  ?>
  <section class="yours" id="activity">
    <h2 class="h26">What you have added</h2>

    <h3 class="acct-h">Photos <small><?php echo esc_html( number_format( count( $rp_photos ) ) ); ?></small> <a href="<?php echo esc_url( home_url( '/contest/#enter' ) ); ?>">Add a photo</a></h3>
    <?php if ( $rp_photos ) : ?><div class="plist">
      <?php foreach ( $rp_photos as $p ) : $live = 'publish' === $p->post_status; ?>
        <div class="prow mine"><span class="pname"><?php echo $live ? '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>' : esc_html( get_the_title( $p ) ); ?></span><span class="badge s-<?php echo $live ? 'publish' : 'pending'; ?>"><?php echo $live ? 'Live' : 'Waiting for review'; ?></span><span class="acts"><?php echo $live ? esc_html( number_format( (int) get_post_meta( $p->ID, 'rp_votes', true ) ) . ' votes' ) : ''; ?></span></div>
      <?php endforeach; ?></div>
    <?php else : ?><p class="note">No photos yet.</p><?php endif; ?>

    <h3 class="acct-h">Blog posts <small><?php echo esc_html( number_format( count( $rp_posts ) ) ); ?></small> <a href="<?php echo esc_url( home_url( '/write/' ) ); ?>">Write a post</a></h3>
    <?php if ( $rp_posts ) : ?><div class="plist">
      <?php foreach ( $rp_posts as $p ) : $st = $p->post_status; ?>
        <div class="prow mine"><span class="pname"><?php echo $rp_post_url( $p ) ? '<a href="' . esc_url( $rp_post_url( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>' : esc_html( get_the_title( $p ) ?: 'Untitled' ); ?></span><span class="badge s-<?php echo esc_attr( $st ); ?>"><?php echo esc_html( 'publish' === $st ? 'Live' : ( 'pending' === $st ? 'Waiting for review' : 'Not published' ) ); ?></span><span class="acts"><?php if ( 'pending' === $st ) : ?><a href="<?php echo esc_url( add_query_arg( 'edit', $p->ID, home_url( '/write/' ) ) ); ?>">Edit</a><?php endif; ?></span></div>
      <?php endforeach; ?></div>
    <?php else : ?><p class="note">No posts yet.</p><?php endif; ?>

    <h3 class="acct-h">Comments <small><?php echo esc_html( number_format( count( $rp_comments ) ) ); ?></small></h3>
    <?php if ( $rp_comments ) : ?><div class="plist">
      <?php foreach ( $rp_comments as $c ) : $ok = '1' === (string) $c->comment_approved; ?>
        <div class="prow mine"><span class="pname"><a href="<?php echo esc_url( $ok ? get_comment_link( $c ) : get_permalink( (int) $c->comment_post_ID ) ); ?>"><?php echo esc_html( get_the_title( (int) $c->comment_post_ID ) ); ?></a><small class="cmt"><?php echo esc_html( wp_trim_words( $c->comment_content, 16 ) ); ?></small></span><span class="badge s-<?php echo $ok ? 'publish' : 'pending'; ?>"><?php echo $ok ? 'Live' : ( 'spam' === $c->comment_approved || 'trash' === $c->comment_approved ? 'Not published' : 'Waiting for approval' ); ?></span><span class="acts"></span></div>
      <?php endforeach; ?></div>
    <?php else : ?><p class="note">No comments yet.</p><?php endif; ?>
  </section>

  <?php if ( RP\Account::can_delete( $rp_u->ID ) ) : ?>
  <section class="yours" id="delete">
    <h2 class="h26">Delete your account</h2>
    <form class="upload danger" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Delete your account? This cannot be undone.');">
      <?php wp_nonce_field( 'rp_account_delete' ); ?><input type="hidden" name="action" value="rp_account_delete">
      <p style="margin:0">Your name, email and password are removed and you are signed out. What you added stays on RecPlanet without your name: your photos, posts and comments move to an anonymous account, and your votes still count. This cannot be undone.</p>
      <label for="a_delpw">Your password<input id="a_delpw" type="password" name="password" required autocomplete="current-password"></label>
      <label class="ck"><input type="checkbox" name="sure" value="1" required>I understand: delete my account.</label>
      <div class="row-btns"><button class="btn btn-ghost danger-btn" type="submit">Delete my account</button></div>
    </form>
  </section>
  <?php endif; ?>
  <?php endif; ?>
  <div style="height:40px"></div>
</div>
<?php get_footer(); ?>
