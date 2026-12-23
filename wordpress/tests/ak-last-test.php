<?php
/**
 * CLI-Test 1.0.26 (Ivo 23.12., Timeouts nach APCu-Leerung), ohne WordPress, mit kleinen Platzhaltern und einer
 * nachgebildeten Tabelle wp_options (Klasse wpdb unten):
 *  - Punkt 1: Sperre auch ohne alten Stand. Wer sie nicht bekommt, wartet kurz (höchstens 3 s je Anfrage) auf das
 *    Ergebnis der anderen Anfrage; kommt nichts, wirft die Konfigurator-Seite AK_Busy (Hinweis mit 503), andere
 *    Aufrufer rechnen wie bis 1.0.25 selbst. Hinweisseite: HTTP 503 und Hinweistext.
 *  - Punkt 2: Sicherung ak_opt_db_<id> in der Datenbank (gepackt, ohne Autoload): nach einer Leerung des Objektcaches
 *    kein Neurechnen; ältere Version (ak_cache_ver) gilt nicht als aktuell, nur als alter Stand während eine andere
 *    Anfrage rechnet; drop_weapon löscht sie.
 *  - Punkt 3: payload_ids() sammelt alle Teile einer Seite, prime_items() lädt sie in wenigen Sammelaufrufen.
 *  - Punkt 4: Zeitbremse: AK_Busy('zeit'), nichts gespeichert, Sperre frei; ohne guard() keine Bremse; Freigabe
 *    gehaltener Sperren am Ende der Anfrage.
 *  - Punkt 5: Whitelist der Felder für die Waffenauswahl (ak_picker_gen), nur Waffen, Begriffe nur bei Änderung.
 * Aufruf: php wordpress/tests/ak-last-test.php (dauert wegen der Wartezeiten rund 8 s)
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
ob_start(); // CLI: sonst gelten die Header nach der ersten Ausgabe als gesendet (Prüfung HTTP 503).

$GLOBALS['opts']      = array( 'ak_cache_ver' => 7, 'ak_picker_gen' => 1 );
$GLOBALS['trans']     = array(); // Transients (live: nur im Objektcache APCu).
$GLOBALS['actions']   = array();
$GLOBALS['computes']  = 0;
$GLOBALS['status']    = 0;
$GLOBALS['primed']    = array();
$GLOBALS['products']  = array(
	100 => array( 'role' => 'waffe' ),
	101 => array( 'role' => 'waffe' ),
	102 => array( 'role' => 'waffe' ),
	200 => array( 'role' => 'optik' ),
	300 => array( 'role' => 'zubehoer', 'parent' => 301 ),
	301 => array( 'role' => '' ),
);

function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['trans'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['trans'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['trans'][ $k ] ); return true; }
function add_action( $hook, $cb, $prio = 10, $n = 1 ) { $GLOBALS['actions'][ $hook ][] = $cb; }
function do_action( $hook, ...$a ) {}
function wp_next_scheduled( $h ) { return true; }
function wp_schedule_single_event( $t, $h ) { return true; }
function get_post_type( $id ) { return isset( $GLOBALS['products'][ $id ] ) ? ( isset( $GLOBALS['products'][ $id ]['parent'] ) ? 'product_variation' : 'product' ) : false; }
function wp_get_post_parent_id( $id ) { return $GLOBALS['products'][ $id ]['parent'] ?? 0; }
function get_post_meta( $id, $key, $single = false ) {
	if ( '_ak_gesperrt' === $key ) {
		$GLOBALS['computes']++; // blocked() ist der erste Schritt von compute_options_for_weapon().
	}
	if ( '_ak_role' === $key ) {
		return $GLOBALS['products'][ $id ]['role'] ?? '';
	}
	if ( '_thumbnail_id' === $key ) {
		return isset( $GLOBALS['products'][ $id ] ) ? 9000 + $id : '';
	}
	return '';
}
function get_posts( $args ) { return array(); }
function get_the_terms( $id, $tax ) { return false; }
function wp_get_post_terms( $id, $tax, $a = array() ) { return array(); }
function get_term_by( ...$a ) { return false; }
function wc_get_product_terms( ...$a ) { return array(); }
function is_wp_error( $x ) { return false; }
function wc_get_product( $id ) { return false; }
function get_post( $id ) {
	if ( ! isset( $GLOBALS['products'][ $id ] ) ) {
		return null;
	}
	return (object) array( 'ID' => $id, 'post_type' => get_post_type( $id ), 'post_parent' => $GLOBALS['products'][ $id ]['parent'] ?? 0 );
}
function _prime_post_caches( $ids, $t = true, $m = true ) { $GLOBALS['primed'][] = array( 'posts', array_values( $ids ) ); }
function update_meta_cache( $type, $ids ) { $GLOBALS['primed'][] = array( 'meta', array_values( $ids ) ); }
function update_object_term_cache( $ids, $type ) { $GLOBALS['primed'][] = array( 'terms', array_values( $ids ) ); }
function status_header( $c ) { $GLOBALS['status'] = $c; }
function add_filter( $h, $cb, $p = 10, $n = 1 ) {}
function did_action( $h ) { return 0; }
function esc_url( $u ) { return $u; }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function add_query_arg( $a ) { return '/konfigurator/?waffe=100'; }
function get_the_title( $id ) { return 'Waffe ' . $id; }
function nocache_headers() {}

/** Nachbildung von wp_options für try_lock(), die Sicherung und die Wartefunktion. */
class wpdb {
	public $options = 'wp_options';
	public $rows    = array();
	public $on_read = null; // Rückruf bei jedem Lesen (simuliert die andere Anfrage).
	public function prepare( $sql, ...$args ) {
		return array( $sql, $args );
	}
	public function query( $q ) {
		list( $sql, $a ) = $q;
		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
			if ( isset( $this->rows[ $a[0] ] ) ) {
				return 0;
			}
			$this->rows[ $a[0] ] = $a[1];
			return 1;
		}
		if ( 0 === strpos( $sql, 'INSERT INTO' ) && false !== strpos( $sql, 'ON DUPLICATE KEY UPDATE' ) ) {
			$this->rows[ $a[0] ] = $a[1];
			return 1;
		}
		if ( 0 === strpos( $sql, 'DELETE' ) ) {
			if ( isset( $this->rows[ $a[0] ] ) && (string) $this->rows[ $a[0] ] === (string) $a[1] ) {
				unset( $this->rows[ $a[0] ] );
				return 1;
			}
			return 0;
		}
		throw new Exception( 'unbekannte Abfrage ' . $sql );
	}
	public function get_var( $q ) {
		list( $sql, $a ) = $q;
		if ( $this->on_read ) {
			call_user_func( $this->on_read, $a[0], $this );
		}
		return $this->rows[ $a[0] ] ?? null;
	}
	public function delete( $table, $where ) {
		unset( $this->rows[ $where['option_name'] ] );
		return 1;
	}
}
$GLOBALS['wpdb'] = new wpdb();
class WP_Post {
	public $ID;
	public $post_title = '';
	public $post_parent = 0;
	public function __construct( $id ) { $this->ID = $id; }
}

require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-data.php';
require dirname( __DIR__ ) . '/armatum-konfigurator/includes/class-ak-frontend.php';

$fail = 0;
$n    = 0;
function check( $name, $got, $want ) {
	global $fail, $n;
	$n++;
	if ( $got !== $want ) {
		$fail++;
		echo "FEHLER $name\n  erwartet: " . json_encode( $want ) . "\n  erhalten: " . json_encode( $got ) . "\n";
	}
}
/** Neue Anfrage: Speicher der Anfrage leeren (Memo, Wartezeit, alter Stand, gehaltene Sperren). */
function new_request() {
	foreach ( array( 'options_memo' => array(), 'waited' => 0.0, 'stale_served' => array(), 'held_locks' => array(), 'role_memo' => array() ) as $p => $v ) {
		$r = new ReflectionProperty( 'AK_Data', $p );
		$r->setAccessible( true );
		$r->setValue( null, $v );
	}
	$GLOBALS['wpdb']->on_read = null;
}
function flush_cache() { $GLOBALS['trans'] = array(); } // APCu-Leerung: Transients weg, wp_options bleibt.
$db = $GLOBALS['wpdb'];

// ---------- Punkt 2: Sicherung in der Datenbank ----------
new_request();
$o1 = AK_Data::options_for_weapon( 100 );
check( 'P2 erste Anfrage rechnet', $GLOBALS['computes'], 1 );
check( 'P2 Transient geschrieben', AK_Data::entry_fresh( get_transient( 'ak_opt_100' ), 7 ), true );
check( 'P2 Sicherung ak_opt_db_100 geschrieben', isset( $db->rows['ak_opt_db_100'] ), true );
check( 'P2 Sicherung gepackt (nur ASCII, z:)', 0 === strpos( $db->rows['ak_opt_db_100'], 'z:' ) && ! preg_match( '/[^\x20-\x7e]/', $db->rows['ak_opt_db_100'] ), true );
check( 'P2 Sicherung = Auswahl, Version 7', AK_Data::stored_options( 100 ), array( 'v' => 7, 'o' => $o1 ) );
check( 'P2 Sperre wieder frei', isset( $db->rows['ak_lock_100'] ), false );
check( 'P2 Merker «Auswahl leer» wie bisher', get_option( 'ak_emp_last_100' ), array( 'v' => 7, 'e' => 1 ) );

new_request();
flush_cache();
$o2 = AK_Data::options_for_weapon( 100 );
check( 'P2 nach APCu-Leerung: kein Neurechnen', $GLOBALS['computes'], 1 );
check( 'P2 nach APCu-Leerung: gleiche Auswahl', $o2, $o1 );
check( 'P2 nach APCu-Leerung: Transient wieder gefüllt', AK_Data::entry_fresh( get_transient( 'ak_opt_100' ), 7 ), true );
check( 'P2 kein alter Stand gemeldet', AK_Data::served_stale( 100 ), false );

new_request();
flush_cache();
$GLOBALS['opts']['ak_cache_ver'] = 8; // Teil geändert (bump_cache): Sicherung veraltet.
AK_Data::options_for_weapon( 100 );
check( 'P2 veraltete Sicherung (Version 7 < 8): neu gerechnet', $GLOBALS['computes'], 2 );
check( 'P2 Sicherung jetzt Version 8', AK_Data::stored_options( 100 )['v'], 8 );

new_request();
flush_cache();
$GLOBALS['opts']['ak_cache_ver'] = 9;
$db->rows['ak_lock_100']        = (string) time(); // Andere Anfrage rechnet gerade.
$t   = microtime( true );
$got = AK_Data::options_for_weapon( 100 );
check( 'P2 alte Sicherung als Überbrückung (Sperre belegt)', $got, $o1 );
check( 'P2 Überbrückung ohne Warten', microtime( true ) - $t < 0.2, true );
check( 'P2 Überbrückung: nicht gerechnet', $GLOBALS['computes'], 2 );
check( 'P2 Überbrückung gemeldet (Seite nicht in den Seiten-Cache)', AK_Data::served_stale( 100 ), true );
check( 'P2 Überbrückung nicht im Memo', AK_Data::options_for_weapon( 100 ) === $o1 && 2 === $GLOBALS['computes'], true );
unset( $db->rows['ak_lock_100'] );

new_request();
check( 'P2 Warenkorb (allow_stale=false) nutzt alte Sicherung nie', AK_Data::options_for_weapon( 100, false ) === $o1 && 3 === $GLOBALS['computes'], true );
AK_Data::drop_weapon( 100 );
check( 'P2 drop_weapon löscht Sicherung', isset( $db->rows['ak_opt_db_100'] ), false );

$sample = array( 'v' => 3, 'o' => array( 'optics' => array( 5 => array( 6, 7 ) ), 'mounts' => array( 6, 7 ), 'parts' => array( 'lampe' => array( 9 ) ) ) );
check( 'P2 pack/unpack', AK_Data::unpack_value( AK_Data::pack_value( $sample ) ), $sample );
check( 'P2 unpack beschädigt', AK_Data::unpack_value( 'z:%%%' ), null );
check( 'P2 unpack unbekannt', AK_Data::unpack_value( 'xyz' ), null );
check( 'P2 unpack ohne Objekte', AK_Data::unpack_value( 's:' . serialize( new ArrayObject() ) ) instanceof ArrayObject, false );
$db->rows['ak_opt_db_555'] = 'kaputt';
check( 'P2 beschädigte Sicherung = keine', AK_Data::stored_options( 555 ), null );

// ---------- Punkt 1: Sperre ohne alten Stand, Warten, Hinweis ----------
new_request();
flush_cache();
$GLOBALS['opts']['ak_cache_ver'] = 10;
$db->rows['ak_lock_101']        = (string) time();
$reads                          = 0;
$db->on_read                    = function ( $name, $w ) use ( &$reads ) {
	if ( 'ak_opt_db_101' === $name && ++$reads >= 3 ) { // 1. Lesen vor der Sperre, dann je 0.3 s: nach rund 0.6 s fertig.
		$w->rows['ak_opt_db_101'] = AK_Data::pack_value( array( 'v' => 10, 'o' => array( 'optics' => array(), 'parts' => array( 'x' => array( 1 ) ) ) ) );
		unset( $w->rows['ak_lock_101'] );
	}
};
$t   = microtime( true );
$got = AK_Data::options_for_weapon( 101 );
$dt  = microtime( true ) - $t;
check( 'P1 wartet auf die andere Anfrage und nimmt ihr Ergebnis', $got, array( 'optics' => array(), 'parts' => array( 'x' => array( 1 ) ) ) );
check( 'P1 dabei nicht selbst gerechnet', $GLOBALS['computes'], 3 );
check( 'P1 Wartezeit rund 0.6 s', $dt > 0.5 && $dt < 1.2, true );

new_request();
flush_cache();
$db->rows['ak_lock_102'] = (string) time();
$guard                   = AK_Data::guard( true, AK_Data::page_deadline() );
$t                       = microtime( true );
$err                     = '';
try {
	AK_Data::options_for_weapon( 102 );
} catch ( AK_Busy $e ) {
	$err = $e->getMessage();
}
$dt = microtime( true ) - $t;
AK_Data::guard_end( $guard );
check( 'P1 Seite ohne Stand nach Warten: AK_Busy(sperre)', $err, 'sperre' );
check( 'P1 höchstens rund 3 s gewartet', $dt > 2.8 && $dt < 3.6, true );
check( 'P1 nicht mitgerechnet', $GLOBALS['computes'], 3 );
check( 'P1 fremde Sperre nicht angetastet', isset( $db->rows['ak_lock_102'] ), true );
// Gleiche Anfrage, andere Stelle (z.B. Produktseite, ohne guard): Wartezeit verbraucht, rechnet wie bis 1.0.25 selbst.
$t = microtime( true );
AK_Data::options_for_weapon( 102 );
check( 'P1 ohne guard: selbst gerechnet, ohne weiteres Warten', 4 === $GLOBALS['computes'] && microtime( true ) - $t < 0.2, true );
check( 'P1 ohne guard: fremde Sperre bleibt', isset( $db->rows['ak_lock_102'] ), true );
unset( $db->rows['ak_lock_102'] );

new_request();
flush_cache();
$GLOBALS['opts']['ak_cache_ver'] = 11;
delete_option( 'ak_emp_last_102' );
unset( $db->rows['ak_opt_db_102'] );
$db->rows['ak_lock_102'] = (string) time();
$polls                   = 0;
$db->on_read             = function ( $name, $w ) use ( &$polls ) {
	if ( 'ak_opt_db_102' === $name && ++$polls >= 2 ) {
		unset( $w->rows['ak_lock_102'] ); // Andere Anfrage bricht ab (Zeitbremse) und gibt die Sperre frei.
	}
};
$guard = AK_Data::guard( true, AK_Data::page_deadline() );
$t     = microtime( true );
$err   = '';
try {
	AK_Data::options_for_weapon( 102 );
} catch ( AK_Busy $e ) {
	$err = $e->getMessage();
}
AK_Data::guard_end( $guard );
check( 'P1 Sperre frei ohne Ergebnis: nicht länger warten', '' !== $err && microtime( true ) - $t < 0.5, true );

// Hinweisseite (render_guarded): early_weapon hat «wait» entschieden → Hinweis und HTTP 503.
$set = function ( $p, $v ) {
	$r = new ReflectionProperty( 'AK_Frontend', $p );
	$r->setAccessible( true );
	$r->setValue( null, $v );
};
$set( 'early_weapon', 102 );
$set( 'early_weapon_st', 'wait' );
$GLOBALS['status'] = 0;
$html              = AK_Frontend::render_guarded( 102 );
check( 'P1 Hinweisseite: Text', false !== strpos( $html, 'wird gerade vorbereitet' ) && false !== strpos( $html, 'ak-picker-wait' ), true );
check( 'P1 Hinweisseite: HTTP 503', $GLOBALS['status'], 503 );
// Shortcode ohne early (andere Seite): render() wirft AK_Busy → Hinweis statt Fehler.
$set( 'early_weapon', 0 );
$set( 'early_weapon_st', null );
new_request();
flush_cache();
unset( $db->rows['ak_opt_db_101'] );
$GLOBALS['opts']['ak_cache_ver'] = 12;
$db->rows['ak_lock_101']        = (string) time();
$GLOBALS['status']              = 0;
$html                           = AK_Frontend::render_guarded( 101 );
check( 'P1 render_guarded fängt AK_Busy', false !== strpos( $html, 'wird gerade vorbereitet' ) && 503 === $GLOBALS['status'], true );
unset( $db->rows['ak_lock_101'] );

// ---------- Punkt 4: Zeitbremse ----------
new_request();
flush_cache();
$GLOBALS['opts']['ak_cache_ver'] = 13;
unset( $db->rows['ak_opt_db_100'] );
delete_option( 'ak_emp_last_100' );
$guard = AK_Data::guard( true, microtime( true ) - 1 ); // Zeit schon abgelaufen.
$err   = '';
try {
	AK_Data::options_for_weapon( 100 );
} catch ( AK_Busy $e ) {
	$err = $e->getMessage();
}
AK_Data::guard_end( $guard );
check( 'P4 Zeitbremse: AK_Busy(zeit)', $err, 'zeit' );
check( 'P4 kein Teilergebnis im Transient', get_transient( 'ak_opt_100' ), false );
check( 'P4 kein Teilergebnis in der Sicherung', isset( $db->rows['ak_opt_db_100'] ), false );
check( 'P4 kein Merker', get_option( 'ak_emp_last_100' ), false );
check( 'P4 Sperre freigegeben', isset( $db->rows['ak_lock_100'] ), false );
$err = '';
try {
	AK_Data::check_time();
} catch ( AK_Busy $e ) {
	$err = 'x';
}
check( 'P4 ohne guard keine Bremse', $err, '' );
$r = new ReflectionProperty( 'AK_Data', 'held_locks' );
$r->setAccessible( true );
$db->rows['ak_lock_100'] = (string) time();
$r->setValue( null, array( 'ak_lock_100' => true ) ); // Abbruch mitten im Rechnen (finally lief nicht).
AK_Data::release_held_locks();
check( 'P4 shutdown gibt gehaltene Sperre frei', isset( $db->rows['ak_lock_100'] ), false );
check( 'P4 shutdown-Haken registriert', ! empty( $GLOBALS['actions']['shutdown'] ), true );

// ---------- Punkt 3: Vorladen ----------
$opts = array(
	'optics'     => array( 200 => array( 210 ), 201 => array() ),
	'optic_mags' => array( 200 => array( 220 ) ),
	'mounts'     => array( 210, 211 ),
	'magnifiers' => array( 220 => array( 230 ) ),
	'mag_mounts' => array( 230 ),
	'bases'      => array( 240 ),
	'via'        => array( 240 => array( 'magnifiers' => array( 221 => array() ) ) ),
	'parts'      => array( 'lampe' => array( 300, 301 ), 'laser' => array( 302 ) ),
	'adapters'   => array( 302 => array( 250 ) ),
	'slots'      => array( 300 => 'unten' ),
);
$ids = AK_Frontend::payload_ids( 100, $opts );
sort( $ids );
check( 'P3 payload_ids: alle Teile der Seite', $ids, array( 100, 200, 201, 210, 211, 220, 221, 230, 240, 250, 300, 301, 302 ) );
$GLOBALS['primed'] = array();
AK_Data::prime_items( array( 100, 200, 300, 300 ) );
check( 'P3 prime_items: Sammelaufrufe statt je Teil', array_column( $GLOBALS['primed'], 0 ), array( 'posts', 'meta', 'posts', 'meta', 'terms', 'posts', 'meta' ) );
check( 'P3 prime_items: Produkte', $GLOBALS['primed'][0][1], array( 100, 200, 300 ) );
check( 'P3 prime_items: Hauptprodukt der Variante', $GLOBALS['primed'][2][1], array( 301 ) );
check( 'P3 prime_items: Bilder', $GLOBALS['primed'][5][1], array( 9100, 9200, 9300, 9301 ) );
check( 'P3 prime_items leer', AK_Data::prime_items( array() ), 0 );

// ---------- Punkt 5: Whitelist für die Waffenauswahl ----------
foreach ( array( '_ak_role', '_ak_scale', '_price', '_regular_price', '_sale_price', '_stock_status', '_thumbnail_id', '_product_attributes', '_sku', 'attribute_pa_farbe' ) as $k ) {
	check( "P5 relevant $k", AK_Data::picker_meta_relevant( $k ), true );
}
foreach ( array( '_wc_gla_mpn', '_wc_gla_synced_at', '_bws_synced_at', '_bws_id', '_bexio_id', '_bexio_stock', '_edit_lock', '_edit_last', 'total_sales', '_ak_checked', '_stock', '_wp_old_slug', '_yoast_wpseo_title', '_product_image_gallery' ) as $k ) {
	check( "P5 nicht relevant $k", AK_Data::picker_meta_relevant( $k ), false );
}
$GLOBALS['actions'] = array();
AK_Data::picker_cache_hooks();
function fire( $hook, ...$args ) {
	foreach ( $GLOBALS['actions'][ $hook ] ?? array() as $cb ) {
		call_user_func_array( $cb, $args );
	}
}
$gen = AK_Data::picker_gen();
fire( 'updated_post_meta', 1, 100, '_wc_gla_synced_at', 'x' );
fire( 'updated_post_meta', 1, 100, '_bws_synced_at', 'x' );
fire( 'updated_post_meta', 1, 100, '_stock', 'x' );
fire( 'updated_post_meta', 1, 100, '_edit_lock', 'x' );
check( 'P5 Waffe, Felder ohne Bezug: Auswahl bleibt gültig', AK_Data::picker_gen(), $gen );
fire( 'updated_post_meta', 1, 200, '_price', '5' );
check( 'P5 Preis eines Teils: Waffenauswahl bleibt (wirkt über ak_cache_ver)', AK_Data::picker_gen(), $gen );
fire( 'updated_post_meta', 1, 100, '_price', '5' );
$g2 = AK_Data::picker_gen();
check( 'P5 Preis einer Waffe: Auswahl ungültig', $g2 > $gen, true );
fire( 'updated_post_meta', 1, 200, '_ak_role', 'waffe' );
$g3 = AK_Data::picker_gen();
check( 'P5 Rolle (_ak_role) bei jedem Produkt: ungültig', $g3 > $g2, true );
fire( 'set_object_terms', 100, array(), array( 3, 1 ), 'product_cat', false, array( 1, 3 ) );
check( 'P5 Begriffe unverändert: gültig', AK_Data::picker_gen(), $g3 );
fire( 'set_object_terms', 100, array(), array( 1, 4 ), 'product_cat', false, array( 1, 3 ) );
$g4 = AK_Data::picker_gen();
check( 'P5 Begriffe geändert: ungültig', $g4 > $g3, true );
$a              = new WP_Post( 100 );
$b              = new WP_Post( 100 );
$a->post_title  = 'Neu';
$b->post_title  = 'Alt';
fire( 'post_updated', 100, $b, $b );
check( 'P5 Speichern ohne Änderung von Titel/Status: gültig', AK_Data::picker_gen(), $g4 );
fire( 'post_updated', 100, $a, $b );
$g5 = AK_Data::picker_gen();
check( 'P5 Titel geändert: ungültig', $g5 > $g4, true );
fire( 'transition_post_status', 'draft', 'publish', $a );
check( 'P5 Status geändert: ungültig', AK_Data::picker_gen() > $g5, true );
check( 'P5 kein save_post mehr', isset( $GLOBALS['actions']['save_post'] ), false );

echo "\n$n Prüfungen, $fail Fehler\n";
exit( $fail ? 1 : 0 );
