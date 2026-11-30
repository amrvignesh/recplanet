<?php
/** A country, state, county or city. */
get_header();
$t     = get_queried_object();
$level = get_term_meta( $t->term_id, 'rp_level', true );
$filter = rp_place_filter();
$base   = rp_place_url( $t, $filter );
$stats  = rp_place_stats( $t, $filter );
[ $where, $args ] = rp_place_where( $t, $filter );
$acts    = rp_index_activities( $where, $args );
$largest = rp_index_rows( $where, $args, 'acres DESC', 1 );
$sort    = sanitize_key( $_GET['sort'] ?? 'name' );
$order   = 'acres' === $sort ? 'acres DESC' : ( 'checked' === $sort ? 'post_id DESC' : 'title ASC' );
$paged   = max( 1, (int) get_query_var( 'paged' ) );
$per     = 50;
$rows    = rp_index_rows( $where, $args, $order, $per, ( $paged - 1 ) * $per );
$children = get_terms( [ 'taxonomy' => 'rp_place', 'parent' => $t->term_id, 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => 60 ] );
$bbox    = $GLOBALS['wpdb']->get_row( $GLOBALS['wpdb']->prepare( "SELECT MIN(lat) a, MAX(lat) b, MIN(lng) c, MAX(lng) d FROM " . RP\table( 'park_index' ) . " WHERE ($where) AND lat IS NOT NULL", $args ) );
$chain   = rp_place_chain( $t );
$labels  = [ 'country' => 'Country', 'state' => 'State', 'county' => 'County', 'city' => 'City' ];
$parent  = $t->parent ? get_term( $t->parent, 'rp_place' ) : null;
$lead    = sprintf( '%s %s across %s acres%s. %s',
	number_format( $stats['count'] ), $filter ? rp_filter_phrase( $filter, $stats['count'] ) . ' in ' . $t->name . ( $parent ? ', ' . $parent->name : '' ) : ( 1 === $stats['count'] ? 'public place on file' : 'public places on file' ), RP\format_acres( $stats['acres'], 0 ),
	$largest ? ', from ' . $largest[0]->title . ' at ' . RP\format_acres( (float) $largest[0]->acres, 0 ) . ' acres down' : '',
	$acts ? ucfirst( strtolower( array_key_first( $acts ) ) ) . ' is the most common activity, at ' . number_format( reset( $acts ) ) . ' places. ' : '' ) . 'Every one was checked by a person.';
?>
<?php echo rp_crumbs( array_merge( rp_place_crumbs( $t ), $filter ? [ [ rp_filter_label( $filter ), $base ] ] : [] ), $parent ? RP\format_acres( $stats['acres'] ) . ' of ' . RP\format_acres( rp_place_stats( $parent )['acres'] ) . ' ' . $parent->name . ' acres' : '' ); ?>
<div class="wrap">
  <div class="phead">
    <div>
      <div class="eyebrow"><?php echo esc_html( $labels[ $level ] ?? 'Place' ); ?><?php if ( $parent ) { echo ' · ' . esc_html( $parent->name ); } ?></div>
      <h1><?php echo esc_html( $filter ? rp_filter_heading( $filter ) . ' in ' . $t->name : $t->name ); ?></h1>
      <p class="lead" style="margin-top:14px"><?php echo esc_html( $lead ); ?></p>
      <?php if ( $acts || $filter ) : ?>
      <div class="chips" style="margin-top:18px">
        <?php if ( $filter ) : ?><a class="chip" href="<?php echo esc_url( get_term_link( $t ) ); ?>">← Everything in <?php echo esc_html( $t->name ); ?></a><?php endif; ?>
        <?php $top = array_slice( $acts, 0, 12, true ); ksort( $top, SORT_NATURAL | SORT_FLAG_CASE ); foreach ( $top as $name => $n ) : $at = get_term_by( 'name', $name, 'rp_activity' ); if ( ! $at ) continue; ?>
          <a class="chip<?php echo $filter && $filter->term_id === $at->term_id ? ' on' : ''; ?>" href="<?php echo esc_url( rp_place_url( $t, $at ) ); ?>"><?php echo rp_activity_icon( $name, 20 ) . esc_html( $name ); ?> <span class="n"><?php echo esc_html( number_format( $n ) ); ?></span></a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <div class="facts">
      <div><span class="k">Places</span><span class="v num"><?php echo esc_html( number_format( $stats['count'] ) ); ?></span></div>
      <div><span class="k">Acres</span><span class="v num"><?php echo esc_html( RP\format_acres( $stats['acres'], $stats['acres'] > 1e5 ? 0 : 2 ) ); ?></span></div>
      <?php if ( $largest ) : ?><div class="wide"><span class="k">Largest</span><span class="v"><a href="<?php echo esc_url( get_permalink( (int) $largest[0]->post_id ) ); ?>"><?php echo esc_html( $largest[0]->title ); ?></a></span></div><?php endif; ?>
      <div class="wide actions"><a class="btn btn-lime" href="<?php echo esc_url( add_query_arg( [ 'place' => $t->term_id ], home_url( '/atlas/' ) ) ); ?>">See them on the map</a></div>
    </div>
  </div>

  <?php if ( $bbox && $bbox->a && $level !== 'country' ) : $clat = ( $bbox->a + $bbox->b ) / 2; $clng = ( $bbox->c + $bbox->d ) / 2; $span = max( $bbox->b - $bbox->a, ( $bbox->d - $bbox->c ) * 0.8 ); $zoom = $span > 4 ? 6 : ( $span > 1.5 ? 8 : ( $span > 0.5 ? 10 : ( $span > 0.15 ? 12 : 13 ) ) ); ?>
  <div class="pmap wide-map"><?php echo rp_embed_map( $clat, $clng, $t->name . ' on the map', 'view', $zoom ); ?><span class="pill"><?php echo esc_html( number_format( $stats['count'] ) ); ?> places · open the atlas for every dot</span><a class="btn btn-white open" href="<?php echo esc_url( add_query_arg( [ 'place' => $t->term_id ], home_url( '/atlas/' ) ) ); ?>">Open in atlas</a></div>
  <?php endif; ?>

  <section class="two" style="padding-top:34px">
    <div>
      <?php if ( 1 === $paged && class_exists( 'RP\Hubs' ) ) { echo RP\Hubs::block( $base ); } ?>
      <div class="sortbar"><span class="lbl">Sort by</span>
        <?php foreach ( [ 'name' => 'Name', 'acres' => 'Acres', 'checked' => 'Recently added' ] as $k => $lbl ) : ?>
          <a class="<?php echo $sort === $k ? 'on' : ''; ?>" href="<?php echo esc_url( 'name' === $k ? $base : add_query_arg( 'sort', $k, $base ) ); ?>"><?php echo esc_html( $lbl ); ?></a>
        <?php endforeach; ?>
      </div>
      <div class="plist">
        <div class="phd"><span>Place</span><span>Activities</span><span style="text-align:right">Acres</span></div>
        <?php foreach ( $rows as $r ) { echo rp_park_row( $r ); } ?>
        <?php if ( ! $rows ) : ?><div class="prow"><span class="ph">Nothing on file here yet.</span></div><?php endif; ?>
      </div>
      <?php $pages = (int) ceil( $stats['count'] / $per ); if ( $pages > 1 ) : ?>
      <nav class="pager" aria-label="Pages">
        <?php if ( $paged > 1 ) : ?><a href="<?php echo esc_url( rp_page_link( $base, $paged - 1, $sort ) ); ?>">← Previous</a><?php endif; ?>
        <span>Page <?php echo (int) $paged; ?> of <?php echo (int) $pages; ?></span>
        <?php if ( $paged < $pages ) : ?><a href="<?php echo esc_url( rp_page_link( $base, $paged + 1, $sort ) ); ?>">Next →</a><?php endif; ?>
      </nav>
      <?php endif; ?>
      <?php
      // Every city in the state, A to Z, with a letter bar: the "Cities and counties" box shows only the largest.
      if ( 'state' === $level && ! $filter && 1 === $paged ) :
        // Cities sit under the state or under one of its counties. Read the parent links from the database: core's
        // cached term hierarchy (used by child_of) was left stale by the import and misses many cities.
        global $wpdb;
        $city_ids   = $wpdb->get_col( $wpdb->prepare( "SELECT tt.term_id FROM {$wpdb->term_taxonomy} tt WHERE tt.taxonomy = 'rp_place' AND tt.count > 0 AND ( tt.parent = %d OR tt.parent IN ( SELECT c.term_id FROM {$wpdb->term_taxonomy} c WHERE c.taxonomy = 'rp_place' AND c.parent = %d ) )", $t->term_id, $t->term_id ) );
        $all_cities = $city_ids ? get_terms( [ 'taxonomy' => 'rp_place', 'include' => array_map( 'intval', $city_ids ), 'hide_empty' => true, 'meta_key' => 'rp_level', 'meta_value' => 'city', 'orderby' => 'name', 'order' => 'ASC', 'number' => 0 ] ) : [];
        $all_cities = is_array( $all_cities ) ? $all_cities : [];
        $by_letter  = [];
        foreach ( is_array( $all_cities ) ? $all_cities : [] as $ct ) {
          $l = strtoupper( remove_accents( mb_substr( $ct->name, 0, 1 ) ) );
          $by_letter[ ctype_alpha( $l ) ? $l : '#' ][ RP\Rewrites::url_slug( $ct ) ] = $ct;     // a city filed twice (under a county and the state) shows once
        }
        ksort( $by_letter );
        $n_cities = array_sum( array_map( 'count', $by_letter ) );
        if ( $n_cities > 1 ) :
      ?>
      <section class="citydir" id="cities">
        <h2 class="h26">Every city in <?php echo esc_html( $t->name ); ?>, A to Z</h2>
        <p class="note" style="margin:0 0 10px"><?php echo esc_html( number_format( $n_cities ) ); ?> cities and towns with places on file.</p>
        <div class="chips azbar"><?php foreach ( range( 'A', 'Z' ) as $l ) : ?><?php if ( isset( $by_letter[ $l ] ) ) : ?><a class="chip" href="#cities-<?php echo esc_attr( strtolower( $l ) ); ?>"><?php echo esc_html( $l ); ?></a><?php else : ?><span class="chip off"><?php echo esc_html( $l ); ?></span><?php endif; ?><?php endforeach; ?></div>
        <?php foreach ( $by_letter as $l => $list ) : ?>
          <div class="az-group" id="cities-<?php echo esc_attr( '#' === $l ? 'other' : strtolower( $l ) ); ?>"><h3><?php echo esc_html( $l ); ?></h3>
            <ul><?php foreach ( $list as $ct ) : ?><li><a href="<?php echo esc_url( get_term_link( $ct ) ); ?>"><?php echo esc_html( $ct->name ); ?></a> <span class="n"><?php echo esc_html( number_format( $ct->count ) ); ?></span></li><?php endforeach; ?></ul>
          </div>
        <?php endforeach; ?>
      </section>
      <?php endif; endif; ?>
    </div>
    <div class="side">
      <?php
      $rows_r = [];
      foreach ( [ 'country', 'state', 'county', 'city' ] as $lv ) {
        if ( isset( $chain['terms'][ $lv ] ) ) { $ct = $chain['terms'][ $lv ]; $cs = rp_place_stats( $ct ); $rows_r[] = [ $ct->name, $cs['acres'], get_term_link( $ct ), $ct->term_id === $t->term_id ]; }
      }
      echo rp_acre_ribbon( $rows_r, true );
      ?>
      <?php echo rp_ad_slot( 'sidebar' ); ?>
      <?php
      // At a glance, on a page narrowed to an activity or facility: who manages the land, and where it is.
      if ( $filter && class_exists( 'RP\Hubs' ) && $stats['count'] > 1 ) :
        $by = 'state' === $level || 'county' === $level ? 'city' : ( 'country' === $level ? 'state' : '' );
        $g  = RP\Hubs::glance( $where, $args, $by );
        $cc = $chain['country'] ?? 'us';
      ?>
      <div class="box glance"><h4>At a glance</h4>
        <div class="kv"><span>Places</span><b class="num"><?php echo esc_html( number_format( $stats['count'] ) ); ?></b></div>
        <div class="kv"><span>Acres</span><b class="num"><?php echo esc_html( RP\format_acres( $stats['acres'], 0 ) ); ?></b></div>
        <?php foreach ( $g['levels'] as $lv_row ) : if ( ! isset( RP\STEWARD_LEVELS[ $lv_row->k ] ) ) continue; ?><div class="kv"><span>Managed by <?php echo esc_html( 'other' === $lv_row->k ? 'other bodies' : strtolower( 'city' === $lv_row->k ? 'a city or town' : ( 'county' === $lv_row->k ? 'a county' : ( 'state' === $lv_row->k ? 'the state' : ( 'federal' === $lv_row->k ? 'the federal government' : 'a tribe' ) ) ) ) ); ?></span><b class="num"><?php echo esc_html( number_format( (int) $lv_row->n ) ); ?></b></div><?php endforeach; ?>
      </div>
      <?php if ( $g['stewards'] ) : ?>
      <div class="box"><h4>Who manages the most</h4>
        <?php foreach ( $g['stewards'] as $sw ) : $st = get_term( (int) $sw->k, 'rp_steward' ); if ( ! $st instanceof WP_Term ) continue; ?><a class="row" href="<?php echo esc_url( get_term_link( $st ) ); ?>"><span><?php echo esc_html( $st->name ); ?></span><b class="num"><?php echo esc_html( number_format( (int) $sw->n ) ); ?></b></a><?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ( count( $g['places'] ) > 1 ) : ?>
      <div class="box"><h4><?php echo esc_html( 'city' === $by ? 'Cities with the most' : 'Where they are' ); ?></h4>
        <?php foreach ( $g['places'] as $pl ) :
          $pt = 'city' === $by ? RP\Rewrites::find_place( 'city', $cc, (string) ( $chain['state'] ?? '' ), '', RP\legacy_slug( $pl->k ) ) : RP\Rewrites::find_place( 'state', $cc, strtolower( $pl->k ), '', '' );
          $pn = $pt ? $pt->name : ( 'city' === $by ? $pl->k : RP\region_name( $cc, $pl->k ) ); ?>
          <?php if ( $pt ) : ?><a class="row" href="<?php echo esc_url( rp_place_url( $pt, $filter ) ); ?>"><span><?php echo esc_html( $pn ); ?></span><b class="num"><?php echo esc_html( number_format( (int) $pl->n ) ); ?></b></a><?php else : ?><div class="row"><span><?php echo esc_html( $pn ); ?></span><b class="num"><?php echo esc_html( number_format( (int) $pl->n ) ); ?></b></div><?php endif; ?>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php endif; ?>
      <?php if ( $children ) : ?>
      <div class="box"><h4><?php echo esc_html( 'state' === $level ? 'Cities and counties' : ( 'country' === $level ? 'States and provinces' : 'Within' ) ); ?></h4>
        <?php foreach ( array_slice( $children, 0, 15 ) as $c ) : ?><a class="row" href="<?php echo esc_url( get_term_link( $c ) ); ?>"><span><?php echo esc_html( $c->name ); ?></span><b class="num"><?php echo esc_html( number_format( $c->count ) ); ?></b></a><?php endforeach; ?>
        <?php if ( count( $children ) > 15 ) : ?><details class="morelist"><summary>All <?php echo count( $children ); ?></summary><?php foreach ( array_slice( $children, 15 ) as $c ) : ?><a class="row" href="<?php echo esc_url( get_term_link( $c ) ); ?>"><span><?php echo esc_html( $c->name ); ?></span><b class="num"><?php echo esc_html( number_format( $c->count ) ); ?></b></a><?php endforeach; ?></details><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if ( $children ) { echo rp_ad_slot( 'sidebar_2' ); } ?>
    </div>
  </section>
</div>
<?php get_footer(); ?>
