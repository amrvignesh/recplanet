<?php
/**
 * Titles, descriptions, canonicals, pagination links, structured data, social images, thin-page noindex.
 */

defined( 'ABSPATH' ) || exit;

/**
 * The longest run of whole sentences from $text that fits in $max characters; '' when even the first does not.
 * Sentences end at . ! or ? followed by a space and a capital or digit, except after an initial or a common
 * abbreviation ("Thomas L. Crowley", "St. Johns", "Mt. Hood").
 */
function rp_sentences_within( string $text, int $max ): string {
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
	$out  = '';
	$from = 0;
	preg_match_all( '/[.!?]["\'”’)]*\s+(?=[A-Z0-9"“])/u', $text, $m, PREG_OFFSET_CAPTURE );
	$ends = array_map( fn( $x ) => $x[1] + strlen( rtrim( $x[0] ) ), $m[0] );
	$ends[] = strlen( $text );
	foreach ( $ends as $end ) {
		$sentence = trim( substr( $text, $from, $end - $from ) );
		$word     = preg_match( '/(\S+)[.!?]["\'”’)]*$/u', $sentence, $w ) ? $w[1] : '';
		if ( $end < strlen( $text ) && ( preg_match( '/^[A-Z]$/', $word ) || preg_match( '/^(St|Mt|Ft|Dr|Jr|Sr|Mr|Mrs|Ms|Ave|Rd|Blvd|Hwy|No|Co|Inc|Corp|U\.S|Pt|Lt|Gen|Rev|approx|e\.g|i\.e|vs|etc)$/i', $word ) ) ) {
			continue;     // not a sentence end: keep $from where it is and read on
		}
		$from = $end;
		if ( '' === $sentence || ! preg_match( '/[.!?]["\'”’)]*$/u', $sentence ) ) {
			break;        // a fragment with no full stop (text cut off mid-sentence): stop before it
		}
		$next = '' === $out ? $sentence : $out . ' ' . $sentence;
		if ( mb_strlen( $next ) > $max ) {
			break;
		}
		$out = $next;
	}
	return $out;
}

/**
 * A park's meta description, at most 155 characters: the editor's own (rp_meta_description) when there is one,
 * else whole sentences from the description, never the rules and ordinances many records carry ("Park Ordinances
 * *The following are prohibited…") or phone-number lines, else a sentence made from the record.
 */
function rp_park_meta_description( int $id, int $max = 155 ): string {
	$own = trim( (string) get_post_meta( $id, 'rp_meta_description', true ) );
	if ( '' !== $own ) {
		return $own;
	}
	$text = html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) get_post_field( 'post_content', $id ) ) ), ENT_QUOTES, 'UTF-8' );
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
	// Everything from the rules block on goes: "Jackson Mississippi Park Ordinances *The following are prohibited…".
	$text = preg_split( '/\*|\b(?:Park )?(?:Ordinances|Rules and Regulations|Rules & Regulations)\b|\bPark Rules\b|\bThe following (?:are|is) prohibited/u', $text )[0];
	$keep = [];
	foreach ( preg_split( '/(?<=[.!?])\s+(?=[A-Z])/u', $text ) as $s ) {
		if ( preg_match( '/prohibit|ordinance|please call|to contact|\(?\d{3}\)?[-.\s]\d{3}[-.\s]\d{4}|e-?mail|https?:|www\./i', $s ) ) {
			continue;
		}
		$keep[] = $s;
	}
	$desc  = rp_sentences_within( implode( ' ', $keep ), $max );
	$acts  = wp_get_object_terms( $id, 'rp_activity', [ 'fields' => 'names' ] );
	$acts  = is_array( $acts ) ? array_values( array_filter( $acts, fn( $a ) => in_array( $a, RP\ACTIVITIES, true ) ) ) : [];
	if ( '' === $desc ) {
		// Nothing usable written: say what and where it is.
		$acres = get_post_meta( $id, 'rp_acreage', true );
		$place = rp_park_place_line( $id );
		for ( $n = min( 4, count( $acts ) ); $n >= 0; $n-- ) {
			$desc = get_the_title( $id ) . ( '' !== $acres && (float) $acres > 0 ? ' is a ' . RP\format_acres( (float) $acres, (float) $acres < 10 ? 2 : 0 ) . '-acre park' : ' is a park' ) . ( $place ? ' in ' . $place : '' ) . ( $n ? ' with ' . strtolower( implode( ', ', array_slice( $acts, 0, $n ) ) ) : '' ) . '.';
			if ( mb_strlen( $desc ) <= $max ) {
				return $desc;
			}
		}
		return mb_strlen( $desc ) <= $max ? $desc : rtrim( mb_substr( $desc, 0, $max - 1 ), " ,;:" ) . '…';
	}
	// Room left over: name what you can do there.
	for ( $n = min( 5, count( $acts ) ); $n > 0; $n-- ) {
		$more = $desc . ' Activities: ' . implode( ', ', array_slice( $acts, 0, $n ) ) . '.';
		if ( mb_strlen( $more ) <= $max ) {
			return $more;
		}
	}
	return $desc;
}

/** Acres as saved, without padding: 0.44, 29.26, 10, 403,819. */
function rp_acres_as_saved( float $acres ): string {
	$s = number_format( $acres, 2, '.', ',' );
	return str_contains( $s, '.' ) ? rtrim( rtrim( $s, '0' ), '.' ) : $s;
}

/**
 * A park's page title: "Name, City, State: 29.26 acres", the acreage exactly as saved and always kept when there is
 * one. Shortened for search results (about 65 characters with " – RecPlanet") by giving up place words first: the
 * state as a code, then the city, then the state. Returns [ title, keep the site name ].
 */
function rp_park_seo_title( int $id, int $max = 65 ): array {
	$name    = get_the_title( $id );
	$city    = (string) get_post_meta( $id, 'rp_city', true );
	$state   = (string) get_post_meta( $id, 'rp_state', true );
	$country = get_post_meta( $id, 'rp_country', true ) ?: 'us';
	$full    = rp_park_place_line( $id );
	$code    = 'us' === $country ? $state : RP\region_name( $country, $state );
	$short   = implode( ', ', array_filter( [ $city, $code ] ) );
	$acres   = get_post_meta( $id, 'rp_acreage', true );
	$ac      = '' !== $acres && (float) $acres > 0 ? ': ' . rp_acres_as_saved( (float) $acres ) . ' ' . ( 1.0 === (float) $acres ? 'acre' : 'acres' ) : '';
	$site    = ' – RecPlanet';
	$tries   = array_unique( array_filter( [
		$name . ( $full ? ', ' . $full : '' ) . $ac,
		$name . ( $short ? ', ' . $short : '' ) . $ac,
		$name . ( $code ? ', ' . $code : '' ) . $ac,
		$name . $ac,
	] ) );
	foreach ( $tries as $t ) {
		if ( mb_strlen( $t . $site ) <= $max ) {
			return [ $t, true ];
		}
	}
	return [ end( $tries ), false ];     // a long name: drop the site name rather than the acreage or the park's own words
}

/**
 * What people search for, per activity, for titles and headings of place and activity pages: "Public hunting land
 * in Alabama", "Dog parks near you". Activities not listed use their own name.
 */
function rp_activity_noun( string $name ): string {
	$map = [
		'Hunting' => 'Public hunting land', 'Fishing' => 'Fishing spots', 'Camping' => 'Camping and campgrounds', 'Playground' => 'Playgrounds',
		'Restrooms' => 'Parks with public restrooms', 'Hiking' => 'Hiking trails and parks', 'Dog-Park' => 'Dog parks', 'Swimming' => 'Swimming spots',
		'Skate Park' => 'Skate parks', 'Disc-Golf' => 'Disc golf courses', 'Basketball' => 'Basketball courts', 'Tennis' => 'Tennis courts',
		'Soccer' => 'Soccer fields', 'Baseball' => 'Baseball fields', 'Softball' => 'Softball fields', 'Picnicking' => 'Picnic areas',
		'Volleyball' => 'Volleyball courts', 'Biking' => 'Biking trails and parks', 'Walking' => 'Walking trails and parks', 'Boating' => 'Boating and boat ramps',
		'Kayaking' => 'Kayaking spots', 'Canoeing' => 'Canoeing spots', 'Sprayground' => 'Spraygrounds and splash pads', 'Golf' => 'Golf courses',
		'Horse Back Riding' => 'Horseback riding trails', 'Archery Range' => 'Archery ranges', 'Cross-Country Skiing' => 'Cross-country skiing',
	];
	return $map[ $name ] ?? ucfirst( strtolower( $name ) );
}

/** The heading of a place page narrowed to an activity or facility: "Public hunting land", "Playgrounds". */
function rp_filter_heading( WP_Term $f ): string {
	return 'rp_activity' === $f->taxonomy ? rp_activity_noun( $f->name ) : rp_filter_label( $f );
}

/** What this page is about, in one line: used by the title, description and social tags. */
function rp_seo_context(): array {
	$c = [ 'title' => '', 'desc' => '', 'canonical' => '', 'image' => RP_THEME_URI . '/assets/img/og-default.png', 'noindex' => false ];
	if ( is_front_page() ) {
		$w = RP\Counter::get( 'world', 'world' );
		$c['title']     = 'RecPlanet: ' . number_format( $w['count'] ) . ' parks and public lands, mapped by hand';
		$c['desc']      = 'Find parks, trails, playgrounds and public land near you. ' . number_format( $w['count'] ) . ' places across ' . RP\format_acres( $w['acres'], 0 ) . ' acres, every one checked by a person, with what you can do there.';
		$c['canonical'] = home_url( '/' );
	} elseif ( is_singular( 'rp_park' ) ) {
		$id = get_the_ID();
		[ $c['title'], $keep_site ] = rp_park_seo_title( $id );
		$c['nosite']    = ! $keep_site;
		$c['desc']      = rp_park_meta_description( $id );
		$c['canonical'] = get_permalink( $id );
		if ( has_post_thumbnail( $id ) ) {
			$c['image'] = get_the_post_thumbnail_url( $id, 'large' );
		}
	} elseif ( is_tax( 'rp_place' ) ) {
		$t = get_queried_object();
		$f = rp_place_filter();
		$s = rp_place_stats( $t, $f );
		$chain = rp_place_chain( $t );
		$level = get_term_meta( $t->term_id, 'rp_level', true );
		$where = 'city' === $level || 'county' === $level ? $t->name . ', ' . ( $chain['terms']['state']->name ?? '' ) : $t->name;
		if ( $f ) {
			$c['title']     = rp_filter_heading( $f ) . ' in ' . $where . ': ' . rp_count( $s['count'], 'place', 'places' );
			$c['desc']      = number_format( $s['count'] ) . ' ' . rp_filter_phrase( $f, $s['count'] ) . ' in ' . $where . ' across ' . RP\format_acres( $s['acres'], 0 ) . ' acres, each one checked by a person.';
			$c['canonical'] = rp_place_url( $t, $f );
			// A hub with its own written introduction describes itself in its own words.
			$intro = class_exists( 'RP\Hubs' ) ? RP\Hubs::intro( $c['canonical'] ) : '';
			if ( '' !== $intro ) {
				$c['desc'] = rp_sentences_within( html_entity_decode( wp_strip_all_tags( $intro ), ENT_QUOTES, 'UTF-8' ), 155 ) ?: $c['desc'];
			}
		} else {
			$c['title']     = $where . ': ' . ( 1 === $s['count'] ? '1 park or public land' : number_format( $s['count'] ) . ' parks and public lands' );
			$c['desc']      = number_format( $s['count'] ) . ' parks, trails and public places in ' . $where . ' across ' . RP\format_acres( $s['acres'], 0 ) . ' acres, with what you can do at each one. Checked by a person, not scraped.';
			$c['canonical'] = get_term_link( $t );
		}
		$c['noindex']   = $s['count'] < 3;
	} elseif ( is_tax( [ 'rp_activity', 'rp_facility', 'rp_steward' ] ) ) {
		$t = get_queried_object();
		$n = number_format( $t->count );
		if ( 'rp_activity' === $t->taxonomy ) {
			$c['title'] = rp_activity_noun( $t->name ) . ' near you: ' . rp_count( (int) $t->count, 'place', 'places' );
			$c['desc']  = 'Find ' . strtolower( rp_activity_noun( $t->name ) ) . ' near you: ' . $n . ' parks and public lands where you can ' . rp_activity_verb( $t->name ) . ', by state and city, each one checked by a person.';
		} elseif ( 'rp_facility' === $t->taxonomy ) {
			$c['title'] = ucfirst( $t->name ) . ': ' . rp_count( (int) $t->count, 'place', 'places' );
			$c['desc']  = $n . ' places with ' . $t->name . ', by state and city, each one checked by a person.';
		} else {
			$c['title'] = 'Managed by ' . $t->name . ': ' . rp_count( (int) $t->count, 'place', 'places' );
			$c['desc']  = $n . ' parks and public lands managed by ' . $t->name . ', with acreage and activities for each.';
		}
		$c['canonical'] = get_term_link( $t );
		$c['noindex']   = $t->count < 3;
	} elseif ( is_post_type_archive( 'rp_contest' ) ) {
		$c['title']     = 'Photo contest: rate the parks, win prizes';
		$c['desc']      = 'Members photograph parks and pin the photos to the place. Anyone can rate them, one to five stars, and prizes are drawn among voters as well as photographers.';
		$c['canonical'] = get_post_type_archive_link( 'rp_contest' );
	} elseif ( is_singular( 'rp_photo' ) ) {
		$id   = get_the_ID();
		$park = (int) get_post_meta( $id, 'rp_park_id', true );
		$c['title']     = get_the_title( $id ) . ( $park ? ' at ' . get_the_title( $park ) : '' ) . ': photo';
		$c['desc']      = 'A photo by ' . ( get_post_meta( $id, 'rp_contributor', true ) ?: get_the_author_meta( 'display_name', get_post_field( 'post_author', $id ) ) ) . ( $park ? ' taken at ' . get_the_title( $park ) : '' ) . '. Rate it from one to five stars.';
		$c['canonical'] = get_permalink( $id );
		if ( has_post_thumbnail( $id ) ) {
			$c['image'] = get_the_post_thumbnail_url( $id, 'large' );
		}
	} elseif ( is_page() ) {
		$c['canonical'] = get_permalink();
		$map = [
			'atlas'      => [ 'The atlas: every park and public land on one map', 'Zoom, filter by activity, find what is within a fifteen minute walk. Every dot is a place checked by a person.' ],
			'world'      => [ 'World Parks: every state and country on file', 'Parks and public lands across the United States, state by state, and the world beyond, with counts and acres for each.' ],
			'states'     => [ 'Every US state: parks and public lands by city', 'Pick a state, then a city. Counts and acres for each, every record checked in person.' ],
			'activities' => [ 'Activities: what do you want to do?', 'Every activity on file, from playgrounds to hang-gliding, with the number of places for each.' ],
			'about-us'   => [ 'About RecPlanet', 'Founded by Taylor Marshall in 2008. A hand-made database of parks and public lands, never scraped.' ],
			'rules'      => [ 'Photo contest rules', 'How to enter, what counts, and how prizes are drawn.' ],
		];
		$slug = get_post_field( 'post_name' );
		if ( isset( $map[ $slug ] ) ) {
			[ $c['title'], $c['desc'] ] = $map[ $slug ];
		} else {
			$c['desc'] = wp_trim_words( wp_strip_all_tags( get_post_field( 'post_content' ) ), 26, '.' );
		}
	} elseif ( is_singular( 'post' ) ) {
		$c['canonical'] = get_permalink();
		$c['desc']      = wp_trim_words( wp_strip_all_tags( get_post_field( 'post_content' ) ), 26, '.' );
		if ( has_post_thumbnail() ) {
			$c['image'] = get_the_post_thumbnail_url( get_the_ID(), 'large' );
		}
	} elseif ( is_home() ) {
		$c['title']     = 'Blog: from the trail notebook';
		$c['desc']      = 'Trips, gear and notes from parks and public lands, by RecPlanet members.';
		$c['canonical'] = get_post_type_archive_link( 'post' ) ?: home_url( '/blog/' );
	} elseif ( is_search() ) {
		$c['noindex'] = true;
	}
	if ( $c['canonical'] ) {
		// Singular pages keep their permalink exactly: park addresses have no trailing slash, and og:url must match
		// the rel=canonical WordPress prints for them.
		$c['canonical'] = is_singular() ? $c['canonical'] : user_trailingslashit( $c['canonical'] );
		$paged = (int) get_query_var( 'paged' );
		if ( $paged > 1 ) {
			$c['canonical'] = trailingslashit( $c['canonical'] ) . 'page/' . $paged . '/';
		}
	}
	return $c;
}

add_filter( 'document_title_parts', function ( array $parts ) {
	$c = rp_seo_context();
	if ( $c['title'] ) {
		$parts['title'] = $c['title'];
		unset( $parts['tagline'] );
		if ( ! empty( $c['nosite'] ) ) {
			unset( $parts['site'] );
		}
	}
	return $parts;
}, 20 );
add_filter( 'document_title_separator', fn() => '–' );

add_action( 'wp_head', function () {
	$c = rp_seo_context();
	if ( $c['desc'] ) {
		echo '<meta name="description" content="' . esc_attr( wp_strip_all_tags( $c['desc'] ) ) . '">' . "\n";
	}
	if ( $c['canonical'] && ! is_singular() ) {   // WordPress prints its own canonical on singular pages
		echo '<link rel="canonical" href="' . esc_url( $c['canonical'] ) . '">' . "\n";
	}
	if ( $c['noindex'] ) {
		echo '<meta name="robots" content="noindex,follow">' . "\n";
	}
	// Pagination hints for list pages.
	if ( is_tax() || is_post_type_archive() || is_home() ) {
		$paged = max( 1, (int) get_query_var( 'paged' ) );
		$base  = preg_replace( '#page/\d+/$#', '', $c['canonical'] );
		global $wp_query;
		$max = (int) $wp_query->max_num_pages;
		if ( is_tax( 'rp_place' ) ) {
			$max = (int) ceil( rp_place_stats( get_queried_object(), rp_place_filter() )['count'] / 50 );
		}
		if ( $paged > 1 ) {
			echo '<link rel="prev" href="' . esc_url( $paged > 2 ? $base . 'page/' . ( $paged - 1 ) . '/' : $base ) . '">' . "\n";
		}
		if ( $paged < $max ) {
			echo '<link rel="next" href="' . esc_url( $base . 'page/' . ( $paged + 1 ) . '/' ) . '">' . "\n";
		}
	}
	echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
}, 4 );

/** Jetpack writes the Open Graph tags on WordPress.com; give it our title, description and image. */
add_filter( 'jetpack_open_graph_tags', function ( array $tags ) {
	$c = rp_seo_context();
	if ( $c['title'] ) {
		$tags['og:title'] = $c['title'];
	}
	if ( $c['desc'] ) {
		$tags['og:description'] = wp_strip_all_tags( $c['desc'] );
	}
	$tags['og:image'] = $c['image'];
	$tags['og:image:width']  = 1200;
	$tags['og:image:height'] = 630;
	$tags['twitter:card']    = 'summary_large_image';
	if ( $c['canonical'] ) {
		$tags['og:url'] = $c['canonical'];
	}
	return $tags;
} );
add_filter( 'jetpack_open_graph_image_default', fn() => RP_THEME_URI . '/assets/img/og-default.png' );

/** Jetpack's own meta description would duplicate ours. */
add_filter( 'jetpack_seo_meta_tags_enabled', '__return_false' );
add_filter( 'jetpack_enable_open_graph', '__return_true' );

/** Structured data beyond the park: breadcrumbs everywhere, lists on list pages, the site on the home page. */
add_action( 'wp_head', function () {
	$out = [];
	if ( is_front_page() ) {
		$out[] = [ '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'RecPlanet', 'url' => home_url( '/' ),
			'potentialAction' => [ '@type' => 'SearchAction', 'target' => [ '@type' => 'EntryPoint', 'urlTemplate' => home_url( '/?s={search_term_string}' ) ], 'query-input' => 'required name=search_term_string' ] ];
		$out[] = [ '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'RecPlanet', 'url' => home_url( '/' ), 'logo' => RP_THEME_URI . '/assets/img/logo.png', 'founder' => [ '@type' => 'Person', 'name' => 'Taylor Marshall' ], 'foundingDate' => '2008' ];
	}
	$crumbs = [];
	if ( is_singular( 'rp_park' ) ) {
		$place  = rp_park_place_term( get_the_ID() );
		$crumbs = $place ? rp_place_crumbs( $place ) : [ [ 'World', home_url( '/' ) ] ];
		$crumbs[] = [ get_the_title(), get_permalink() ];
	} elseif ( is_tax( 'rp_place' ) ) {
		$crumbs = rp_place_crumbs( get_queried_object() );
		if ( $f = rp_place_filter() ) {
			$crumbs[] = [ rp_filter_label( $f ), rp_place_url( get_queried_object(), $f ) ];
		}
	} elseif ( is_tax() ) {
		$t = get_queried_object();
		$crumbs = [ [ 'World', home_url( '/' ) ], [ ucfirst( str_replace( 'rp_', '', $t->taxonomy ) ), home_url( '/activities/' ) ], [ $t->name, get_term_link( $t ) ] ];
	}
	if ( $crumbs ) {
		$items = [];
		foreach ( $crumbs as $i => [ $name, $url ] ) {
			$items[] = [ '@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $url ];
		}
		$out[] = [ '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items ];
	}
	if ( is_tax() ) {
		$t = get_queried_object();
		if ( 'rp_place' === $t->taxonomy ) {
			[ $w, $a ] = rp_place_where( $t, rp_place_filter() );
			$rows = rp_index_rows( $w, $a, 'acres DESC', 50 );
		} elseif ( 'rp_activity' === $t->taxonomy ) {
			$i    = array_search( $t->name, RP\ACTIVITIES, true );
			$rows = rp_index_rows( '(activity_bits & %d) <> 0', [ 1 << max( 0, (int) $i ) ], 'acres DESC', 50 );
		} else {
			$rows = [];
		}
		if ( $rows ) {
			$items = [];
			foreach ( $rows as $i => $r ) {
				$items[] = [ '@type' => 'ListItem', 'position' => $i + 1, 'name' => $r->title, 'url' => get_permalink( (int) $r->post_id ) ];
			}
			$out[] = [ '@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $t->name, 'numberOfItems' => count( $items ), 'itemListElement' => $items ];
		}
	}
	foreach ( $out as $ld ) {
		echo '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
	}
}, 7 );
