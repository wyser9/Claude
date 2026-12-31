<?php
/**
 * 1.0.28 (Julia 31.12.): Storno-Satz bei Waffen auf Bestellung mit Lieferzeit aus den hinterlegten Daten,
 * Lieferzeile der Waffe, und (Viktor 31.12.) gezieltes Leeren der Kopien /konfigurator/?waffe=<id> in WP Super Cache.
 * Aufruf aus dem Repo-Stamm: php wordpress/tests/ak-storno-test.php   (ohne WordPress, Platzhalter-Funktionen)
 */
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['meta']    = array();
$GLOBALS['parents'] = array();
$GLOBALS['opts']    = array( 'ak_page_id' => 500, 'home' => 'https://armatum.ch' );
$GLOBALS['actions'] = array();
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function wp_get_post_parent_id( $id ) { return $GLOBALS['parents'][ $id ] ?? 0; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function get_permalink( $id ) { return 500 === (int) $id ? 'https://armatum.ch/konfigurator/' : ''; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function do_action( $h, ...$a ) { $GLOBALS['actions'][] = array( $h, $a ); }
function add_action() {}
function add_filter() {}
function add_shortcode() {}

require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-data.php';
require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-frontend.php';

$fails = 0;
$count = 0;
function check( $label, $got, $want ) {
	global $fails, $count;
	$count++;
	if ( $got !== $want ) {
		$fails++;
		echo "FEHLER  $label\n  erhalten: " . var_export( $got, true ) . "\n  erwartet: " . var_export( $want, true ) . "\n";
	} else {
		echo "ok      $label\n";
	}
}

// --- Wortlaut ---------------------------------------------------------------------------------
$alt = 'Storno und Rückgabe ausgeschlossen, sobald wir beim Lieferanten bestellt haben.';
check( 'Bisheriger Satz unverändert (Waffenauswahl, Teile)', AK_Frontend::STORNO, $alt );

$GLOBALS['meta'][32067] = array( '_armatum_liefertermin' => 'im Februar 2027' );
$w = array( 'id' => 32067, 'lager' => 'onbackorder' );
check( 'Waffe mit Liefertermin', AK_Frontend::waffe_storno_text( $w ), 'Auf Bestellung, voraussichtlich lieferbar im Februar 2027. Weil wir die Waffe für dich bestellen, sind ' . $alt );
check( 'Waffe mit Liefertermin: Zusammenfassung', AK_Frontend::waffe_liefer_text( $w ), 'Auf Bestellung, voraussichtlich lieferbar im Februar 2027' );

$GLOBALS['meta'][30777] = array( '_armatum_lieffrist' => 'ca. 4 Monate' );
check( 'Waffe mit Lieferfrist «ca. 4 Monate»', AK_Frontend::waffe_storno_text( array( 'id' => 30777, 'lager' => 'onbackorder' ) ), 'Auf Bestellung, voraussichtlich lieferbar in ca. 4 Monaten. Weil wir die Waffe für dich bestellen, sind ' . $alt );

$w0 = array( 'id' => 16763, 'lager' => 'onbackorder' );
check( 'Waffe ohne hinterlegte Lieferzeit: keine Zeitangabe', AK_Frontend::waffe_storno_text( $w0 ), 'Auf Bestellung. Weil wir die Waffe für dich bestellen, sind ' . $alt );
check( 'Ohne Lieferzeit: Zusammenfassung nur «Auf Bestellung»', AK_Frontend::waffe_liefer_text( $w0 ), 'Auf Bestellung' );
check( 'Waffe an Lager: kein Satz', AK_Frontend::waffe_storno_text( array( 'id' => 1, 'lager' => 'instock' ) ), '' );
check( 'Waffe an Lager: Zusammenfassung «An Lager»', AK_Frontend::waffe_liefer_text( array( 'id' => 1, 'lager' => 'instock' ) ), 'An Lager' );
check( 'Waffe nicht lieferbar: kein Satz, keine Zeile', array( AK_Frontend::waffe_storno_text( array( 'id' => 1, 'lager' => 'outofstock' ) ), AK_Frontend::waffe_liefer_text( array( 'id' => 1, 'lager' => 'outofstock' ) ) ), array( '', '' ) );

// Variante: Lieferzeit am Elternprodukt
$GLOBALS['parents'][701] = 700;
$GLOBALS['meta'][700]    = array( '_armatum_liefertermin' => 'Mitte März 2027' );
check( 'Variante: Liefertermin vom Elternprodukt', AK_Frontend::liefer_zeitraum( 701 ), 'Mitte März 2027' );

// Zeitraum aus verschiedenen Schreibweisen (nur aus Daten, «voraussichtlich» immer davor)
check( 'Termin ohne «im»', AK_Frontend::zeitraum_text( 'Februar 2027', true ), 'im Februar 2027' );
check( 'Termin «ab KW 12» wie hinterlegt', AK_Frontend::zeitraum_text( 'ab KW 12', true ), 'ab KW 12' );
check( 'Frist «2–3 Wochen»', AK_Frontend::zeitraum_text( '2–3 Wochen', false ), 'in 2–3 Wochen' );
check( 'Frist «10 Arbeitstage»', AK_Frontend::zeitraum_text( '10 Arbeitstage', false ), 'in 10 Arbeitstagen' );
check( 'Frist unlesbar: keine Zeitangabe', AK_Frontend::zeitraum_text( 'auf Anfrage', false ), '' );
$GLOBALS['meta'][900] = array( '_armatum_lieffrist' => 'auf Anfrage' );
check( 'Unlesbare Frist: Satz ohne Zeit', AK_Frontend::waffe_storno_text( array( 'id' => 900, 'lager' => 'onbackorder' ) ), 'Auf Bestellung. Weil wir die Waffe für dich bestellen, sind ' . $alt );
foreach ( array( $w, array( 'id' => 30777, 'lager' => 'onbackorder' ) ) as $x ) {
	$t = AK_Frontend::waffe_storno_text( $x );
	check( 'Mit Zeit immer «voraussichtlich lieferbar»', false !== strpos( $t, ', voraussichtlich lieferbar ' ), true );
	check( 'Endet wörtlich mit dem bisherigen Satz', substr( $t, -strlen( $alt ) ), $alt );
}

// --- WP Super Cache: nur die Kopien dieser Waffe -------------------------------------------------
$tmp = sys_get_temp_dir() . '/ak-wpsc-' . getmypid() . '/';
$GLOBALS['cache_path']     = $tmp;
$GLOBALS['blog_cache_dir'] = $tmp;
function get_supercache_dir() { return $GLOBALS['cache_path'] . 'supercache/armatum.ch/'; }
$sc = $tmp . 'supercache/armatum.ch/konfigurator/';
@mkdir( $sc, 0777, true );
@mkdir( $tmp . 'meta', 0777, true );
$put = function ( $dir, $name, $uri, $meta_prefix ) {
	file_put_contents( $dir . $meta_prefix . $name, '<?php die(); ?>' . json_encode( array( 'uri' => $uri, 'blog_id' => 1, 'post' => 0 ) ) );
};
// neue Ablage (Supercache-Ordner der Seite)
foreach ( array(
	'a' => 'armatum.ch/konfigurator/?waffe=32067',
	'b' => 'armatum.ch/konfigurator/?waffe=32067&einstieg=produkt&teile=1,2',
	'c' => 'armatum.ch/konfigurator/?einstieg=liste&waffe=32067',
	'd' => 'armatum.ch/konfigurator/?waffe=320670',
	'e' => 'armatum.ch/konfigurator/?waffe=16763',
	'f' => 'armatum.ch/konfigurator/?teil=32067',
	'g' => 'armatum.ch/andere-seite/?waffe=32067',
) as $k => $uri ) {
	file_put_contents( $sc . "wp-cache-$k.php", '<?php die(); ?><html>' . $k . '</html>' );
	$put( $sc, "wp-cache-$k.php", $uri, 'meta-' );
}
file_put_contents( $sc . 'index-https.html', '<html>Waffenauswahl</html>' );
// alte Ablage (Cache-Ordner, Meta in meta/)
foreach ( array( 'h' => 'armatum.ch/konfigurator/?waffe=32067&teile=5', 'i' => 'armatum.ch/konfigurator/?waffe=19681' ) as $k => $uri ) {
	file_put_contents( $tmp . "wp-cache-$k.php", '<?php die(); ?><html>' . $k . '</html>' );
	$put( $tmp . 'meta/', "wp-cache-$k.php", $uri, '' );
}
$n = AK_Data::purge_weapon_pages( 32067 );
check( 'WPSC: 4 Kopien der Waffe gelöscht (3 neu, 1 alt)', $n, 4 );
check( 'WPSC: Daten- und Meta-Dateien der Waffe weg', array( is_file( $sc . 'wp-cache-a.php' ), is_file( $sc . 'meta-wp-cache-b.php' ), is_file( $sc . 'wp-cache-c.php' ), is_file( $tmp . 'wp-cache-h.php' ), is_file( $tmp . 'meta/wp-cache-h.php' ) ), array( false, false, false, false, false ) );
check( 'WPSC: andere Waffen, Teil-Link, andere Seite und Waffenauswahl bleiben', array( is_file( $sc . 'wp-cache-d.php' ), is_file( $sc . 'wp-cache-e.php' ), is_file( $sc . 'wp-cache-f.php' ), is_file( $sc . 'wp-cache-g.php' ), is_file( $sc . 'index-https.html' ), is_file( $tmp . 'wp-cache-i.php' ) ), array( true, true, true, true, true, true ) );
check( 'WPSC: Aktion ak_weapon_pages_purged', end( $GLOBALS['actions'] ), array( 'ak_weapon_pages_purged', array( 32067, 4 ) ) );
check( 'WPSC: zweiter Aufruf findet nichts mehr', AK_Data::purge_weapon_pages( 32067 ), 0 );
check( 'uri-Prüfung: Host vorne, Gross/klein im Pfad', AK_Data::uri_is_weapon_page( 'armatum.ch/Konfigurator/?waffe=7', '/konfigurator/', 7 ), true );
check( 'uri-Prüfung: ohne Query nie', AK_Data::uri_is_weapon_page( 'armatum.ch/konfigurator/', '/konfigurator/', 7 ), false );
unset( $GLOBALS['cache_path'] );
check( 'Ohne WP Super Cache (kein cache_path): false', AK_Data::purge_weapon_pages( 32067 ), false );
// aufräumen
foreach ( array_merge( glob( $sc . '*' ), glob( $tmp . 'meta/*' ), glob( $tmp . '*.php' ) ) as $f ) { @unlink( $f ); }
@rmdir( $sc ); @rmdir( $tmp . 'supercache/armatum.ch' ); @rmdir( $tmp . 'supercache' ); @rmdir( $tmp . 'meta' ); @rmdir( $tmp );

// --- Auslöser: _ak-Feld einer Waffe → gezielt leeren (statisch) ------------------------------------
$data = (string) file_get_contents( dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-data.php' );
check( 'Auslöser: _ak-Feld einer Waffe', 1 === preg_match( "/'_ak_role' \\), true \\) && 'waffe' === self::role\\( \\(int\\) \\\$object_id \\) \\) \\{\\s*\\\$parent = self::parent_of\\( \\(int\\) \\\$object_id \\);\\s*self::queue_weapon_pages/", $data ), true );
check( 'Auslöser: Rolle einer Waffe (alt oder neu)', false !== strpos( $data, "if ( 'waffe' === \$old || 'waffe' === \$new ) {" ), true );
check( 'Auslöser: Lieferzeit-Feld einer Waffe', false !== strpos( $data, "in_array( \$key, AK_Frontend::LIEFER_META, true ) && 'waffe' === self::role(" ), true );
$a    = strpos( $data, 'public static function purge_weapon_pages(' );
$body = substr( $data, $a, strpos( $data, 'public static function uri_is_weapon_page(' ) - $a );
check( 'Kein Leeren der ganzen Seite im neuen Weg', 0 === preg_match( '/wpsc_delete_post_cache\(|wp_cache_clear_cache\(|prune_super_cache\(|wp_cache_post_change\(/', $body ), true );

// --- Browser: Storno-Satz beim Knopf, Leiste am Handy, Schalter, Lieferzeit in der Zusammenfassung ---------------
// Testseiten aus ak-mobile/gen.php (Waffe auf Bestellung, ohne vorgewählte Teile), einmal mit und einmal ohne Termin.
$root = dirname( __DIR__, 2 );
$bt   = sys_get_temp_dir() . '/ak-storno-' . getmypid();
@mkdir( $bt );
$gen  = 'cd ' . escapeshellarg( $bt ) . ' && AK_RESTORE= AK_WAFFE_LAGER=onbackorder %s php ' . escapeshellarg( $root . '/wordpress/tests/ak-mobile/gen.php' ) . ' ' . escapeshellarg( $root . '/wordpress/armatum-konfigurator' ) . ' %s 1 2>&1';
$o1   = array();
exec( sprintf( $gen, 'AK_LIEFERTERMIN=' . escapeshellarg( 'im Februar 2027' ), escapeshellarg( $bt . '/mit.html' ) ), $o1, $r1 );
exec( sprintf( $gen, '', escapeshellarg( $bt . '/ohne.html' ) ), $o1, $r2 );
check( 'Testseiten gebaut (ak-mobile/gen.php)', 0 === $r1 && 0 === $r2, true );
exec( 'command -v node', $o2, $has_node );
if ( 0 !== $has_node ) {
	echo "Browserteil übersprungen: node fehlt.\n";
} elseif ( 0 === $r1 && 0 === $r2 ) {
	$np  = trim( (string) shell_exec( 'npm root -g 2>/dev/null' ) );
	$cmd = ( $np ? 'NODE_PATH=' . escapeshellarg( $np ) . ' ' : '' ) . 'node ' . escapeshellarg( __DIR__ . '/ak-storno/check.js' ) . ' ' . escapeshellarg( $bt . '/mit.html' ) . ' ' . escapeshellarg( $bt . '/ohne.html' ) . ' 2>&1';
	$o3  = array();
	exec( $cmd, $o3, $r3 );
	echo implode( "\n", $o3 ) . "\n";
	check( 'Browser: ak-storno/check.js', 0 === $r3, true );
}
array_map( 'unlink', glob( $bt . '/*' ) ?: array() );
@rmdir( $bt );

echo "\n{$count} Prüfungen, {$fails} Fehler\n";
exit( $fails ? 1 : 0 );
