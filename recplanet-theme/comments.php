<?php
/**
 * Comments on blog posts and parks: members only, each one approved by an editor first (RP\Comments).
 * A member sees their own comments that are still waiting, marked as such; everyone else sees approved ones only.
 * Park pages print their own "Notes from visitors" heading, so the heading here is for posts.
 */
if ( post_password_required() ) {
	return;
}
$rp_is_park = 'rp_park' === get_post_type();
$rp_n       = (int) get_comments_number();
?>
<section class="comments" id="comments">
  <?php if ( ! $rp_is_park ) : ?><h2 class="h26"><?php echo esc_html( $rp_n ? rp_count( $rp_n, 'comment', 'comments' ) : 'Comments' ); ?></h2><?php endif; ?>

  <?php if ( have_comments() ) : ?>
    <ol class="comment-list">
      <?php
      wp_list_comments( [
		'style'       => 'ol',
		'short_ping'  => true,
		'avatar_size' => 40,
		'max_depth'   => 2,
		'callback'    => function ( WP_Comment $c, array $args, int $depth ) {
			$waiting = '0' === (string) $c->comment_approved;
			?>
			<li id="comment-<?php comment_ID(); ?>" <?php comment_class( $waiting ? 'waiting' : '', $c ); ?>>
			  <article class="cm">
			    <header><?php echo get_avatar( $c, 40, '', '', [ 'class' => 'av' ] ); ?><b><?php echo esc_html( get_comment_author( $c ) ); ?></b><time datetime="<?php echo esc_attr( get_comment_date( 'c', $c ) ); ?>"><?php echo esc_html( get_comment_date( 'j F Y', $c ) ); ?></time></header>
			    <?php if ( $waiting ) : ?><p class="note" style="margin:0 0 6px">Waiting for approval. Only you can see it until an editor approves it.</p><?php endif; ?>
			    <div class="entry"><?php comment_text( $c ); ?></div>
			    <?php if ( ! $waiting ) { comment_reply_link( array_merge( $args, [ 'depth' => $depth, 'max_depth' => $args['max_depth'], 'before' => '<div class="reply">', 'after' => '</div>' ] ), $c ); } ?>
			  </article>
			<?php
		},
	  ] );
      ?>
    </ol>
    <?php the_comments_navigation(); ?>
  <?php elseif ( comments_open() ) : ?>
    <p class="note"><?php echo $rp_is_park ? 'No notes yet. Been here? Tell other visitors what it is like.' : 'No comments yet.'; ?></p>
  <?php endif; ?>

  <?php if ( comments_open() ) : ?>
    <?php if ( ! is_user_logged_in() ) : ?>
      <div class="upload signin-to" id="respond">
        <b class="ttl"><?php echo $rp_is_park ? 'Add a note' : 'Join the conversation'; ?></b>
        <p class="note" style="margin:0">Members can comment. Joining is free; an editor reads each comment before it shows.</p>
        <div class="row-btns"><a class="btn btn-lime" href="<?php echo esc_url( wp_registration_url() ); ?>">Join free</a><a class="btn btn-ghost" href="<?php echo esc_url( wp_login_url( get_permalink() . '#respond' ) ); ?>">Sign in</a></div>
      </div>
    <?php else : ?>
      <?php
      comment_form( [
		'class_form'           => 'upload comment-form',
		'title_reply'          => $rp_is_park ? 'Add a note' : 'Leave a comment',
		'title_reply_before'   => '<b id="reply-title" class="ttl">',
		'title_reply_after'    => '</b>',
		'logged_in_as'         => '<p class="note" style="margin:0">Commenting as ' . esc_html( wp_get_current_user()->display_name ) . '. An editor reads each comment before it shows.</p>',
		'comment_notes_after'  => '',
		'comment_field'        => '<label for="comment">Your comment<textarea id="comment" name="comment" rows="5" maxlength="5000" required></textarea></label>',
		'label_submit'         => 'Send for approval',
		'class_submit'         => 'btn btn-orange',
		'submit_button'        => '<button name="%1$s" type="submit" id="%2$s" class="%3$s">%4$s</button>',
	  ] );
      ?>
    <?php endif; ?>
  <?php endif; ?>
</section>
