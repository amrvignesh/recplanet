<?php
/**
 * Template Name: Write a post
 * Members write blog posts here; every one waits for an editor before it goes live. Saved by the plugin
 * (RP\Member_Posts). A member can edit or withdraw a post while it waits; "Your posts" lists theirs.
 */
if ( ! defined( 'DONOTCACHEPAGE' ) ) {
	define( 'DONOTCACHEPAGE', true );     // the form and the list are the member's own
}
nocache_headers();
$rp_can  = current_user_can( RP\Member_Posts::CAP );
$rp_edit = $rp_can ? RP\Member_Posts::editable( (int) ( $_GET['edit'] ?? 0 ) ) : null;
if ( $rp_can ) {
	wp_enqueue_media();     // the Add Media window, for photos inside the text
}
get_header();
the_post();
$rp_park  = $rp_edit ? (int) get_post_meta( $rp_edit->ID, 'rp_park_id', true ) : 0;
$rp_tags  = $rp_edit ? implode( ', ', wp_get_post_tags( $rp_edit->ID, [ 'fields' => 'names' ] ) ) : '';
$rp_saved = sanitize_key( $_GET['rp_saved'] ?? '' );
$rp_said  = [ 'new' => 'Thank you. Your post is waiting for an editor and goes live once it is approved. Its status shows under Your posts below.', 'updated' => 'Your changes are saved. The post is still waiting for an editor.', 'withdrawn' => 'The post was withdrawn.' ];
?>
<div class="wrap writer">
  <div class="phead one">
    <div>
      <div class="eyebrow">Blog</div>
      <h1><?php echo $rp_edit ? 'Edit your post' : esc_html( get_the_title() ); ?></h1>
      <p class="lead" style="margin-top:14px">Write about a park, a trail, a trip or a day outside. An editor reads every post before it goes on the <a href="<?php echo esc_url( home_url( '/blog/' ) ); ?>">blog</a>, and you can change or withdraw it until then.</p>
    </div>
  </div>

  <?php if ( isset( $rp_said[ $rp_saved ] ) ) : ?><div class="notice-ok"><?php echo esc_html( $rp_said[ $rp_saved ] ); ?></div><?php endif; ?>
  <?php if ( ! empty( $_GET['rp_error'] ) ) : ?><div class="notice-bad"><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['rp_error'] ) ) ); ?></div><?php endif; ?>

  <?php if ( ! is_user_logged_in() ) : ?>
    <div class="upload signin-to">
      <b class="ttl">Sign in to write</b>
      <p class="note" style="margin:0">Members write for the blog. Joining is free.</p>
      <div class="row-btns"><a class="btn btn-lime" href="<?php echo esc_url( wp_registration_url() ); ?>">Join free</a><a class="btn btn-ghost" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">Sign in</a></div>
    </div>
  <?php elseif ( ! $rp_can ) : ?>
    <p class="note">Your account can't write posts. Ask an editor to add the Member role.</p>
  <?php else : ?>
    <form class="upload write-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
      <?php wp_nonce_field( 'rp_save_post' ); ?>
      <input type="hidden" name="action" value="rp_save_post">
      <?php if ( $rp_edit ) : ?><input type="hidden" name="post_id" value="<?php echo (int) $rp_edit->ID; ?>"><?php endif; ?>
      <div class="hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

      <label for="w_title">Title<input id="w_title" type="text" name="post_title" required maxlength="160" value="<?php echo esc_attr( $rp_edit ? $rp_edit->post_title : '' ); ?>" placeholder="A morning on the Trinity River trail"></label>

      <div class="w-editor">
        <span class="lbl">Your post <small>Use <b>Add Media</b> to put photos in the text.</small></span>
        <?php
        wp_editor( $rp_edit ? $rp_edit->post_content : '', 'rp_content', [
			'textarea_name' => 'rp_content',
			'media_buttons' => true,
			'textarea_rows' => 16,
			'teeny'         => false,
			'quicktags'     => [ 'buttons' => 'strong,em,link,ul,ol,li,block,close' ],
			'tinymce'       => [
				'toolbar1'      => 'formatselect,bold,italic,bullist,numlist,blockquote,link,unlink,undo,redo',
				'toolbar2'      => '',
				'block_formats' => 'Paragraph=p;Heading=h2;Subheading=h3',
			],
		] );
        ?>
      </div>

      <div class="grid2">
        <label for="w_cover">Cover photo <small>(optional; otherwise the first photo in the text)</small><input id="w_cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp"><?php if ( $rp_edit && has_post_thumbnail( $rp_edit ) ) : ?><span class="note" style="margin:4px 0 0">It has a cover already; choose a file only to replace it.</span><?php endif; ?></label>
        <label for="tags">Tags <small>(optional, comma separated)</small><input id="tags" type="text" name="tags" maxlength="200" value="<?php echo esc_attr( $rp_tags ); ?>" placeholder="hiking, Texas, autumn"></label>
      </div>
      <label for="park_q">Which park is it about? <small>(optional)</small><input id="park_q" type="text" name="park_name" placeholder="Start typing a park name" autocomplete="off" list="park_list" value="<?php echo esc_attr( $rp_park ? get_the_title( $rp_park ) : '' ); ?>"><datalist id="park_list"></datalist><input type="hidden" name="park_id" id="park_id" value="<?php echo (int) $rp_park; ?>"></label>

      <label class="ck"><input type="checkbox" name="rights" value="1" required>I wrote this, and the photos in it are mine.</label>
      <div class="row-btns">
        <button class="btn btn-orange" type="submit"><?php echo $rp_edit ? 'Save changes' : 'Send for review'; ?></button>
        <?php if ( $rp_edit ) : ?><a class="btn btn-ghost" href="<?php echo esc_url( get_permalink() ); ?>">Cancel</a><?php endif; ?>
      </div>
      <p class="note" style="margin:0">Up to <?php echo (int) RP\Member_Posts::PER_DAY; ?> new posts a day, <?php echo (int) RP\Member_Posts::MAX_IMGS; ?> photos in each, photos up to 20 MB. See the <a href="<?php echo esc_url( home_url( '/rules/' ) ); ?>">rules</a>.</p>
    </form>

    <?php $rp_mine = RP\Member_Posts::mine(); if ( $rp_mine ) : ?>
    <section class="yours" id="yours">
      <h2 class="h26">Your posts</h2>
      <div class="plist">
        <?php foreach ( $rp_mine as $p ) : $st = $p->post_status; ?>
          <div class="prow mine">
            <span class="pname"><?php echo esc_html( get_the_title( $p ) ?: 'Untitled' ); ?></span>
            <span class="badge s-<?php echo esc_attr( $st ); ?>"><?php echo esc_html( 'publish' === $st ? 'Live' : ( 'pending' === $st ? 'Waiting for review' : 'Not published' ) ); ?></span>
            <span class="acts">
              <?php if ( 'publish' === $st ) : ?><a href="<?php echo esc_url( get_permalink( $p ) ); ?>">Read</a>
              <?php elseif ( 'pending' === $st ) : ?>
                <a href="<?php echo esc_url( add_query_arg( 'edit', $p->ID, get_permalink() ) ); ?>">Edit</a>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Withdraw this post? It will not be published.');">
                  <?php wp_nonce_field( 'rp_withdraw_post_' . $p->ID ); ?><input type="hidden" name="action" value="rp_withdraw_post"><input type="hidden" name="post_id" value="<?php echo (int) $p->ID; ?>">
                  <button type="submit" class="linkish">Withdraw</button>
                </form>
              <?php endif; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>
  <?php endif; ?>
  <div style="height:40px"></div>
</div>
<?php get_footer(); ?>
