<?php
/**
 * Integrationstest 1.0.26.3 (live 25.12. mit 1.0.26.2: jede Etappe des Vorrechnens «Speicherbremse bei 200–220 MB»,
 * «0 Waffen gerechnet» nach 2–3 s; «Waffenauswahl g: Neubau im Hintergrund abgebrochen (Speicher)»):
 *  - stage_cap(): Grenze im Vorrechnen = Stand nach der ersten Waffe + MEM_GROW, mindestens MEM_HARD, höchstens MEM_PICKER.
 *  - warm_stage(): rechnet auch dann Waffen, wenn die geladenen Teile schon über MEM_HARD liegen (bis 1.0.26.2: 0 Waffen);
 *    über MEM_PICKER greift die Bremse weiter (AK_Busy bzw. Abbruch, kein Fatal).
 *  - prime_parts(): in Häppchen (PRIME_CHUNK), Filter ak_prime_parts = false lädt nichts.
 *  - free_memory()/return_memory(): mit externem Objektcache sinkt der vom System belegte Speicher (gc_mem_caches).
 *  - /ak/v1/stats: cache = { version, ak_code_ver, ak_cache_ver, waffen, offen, naechste_etappe } (Ivo T1).
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (Testumgebung, möglichst viele Teile), ändert Merker
 * (am Ende zurückgesetzt):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-speicher-etappe-test.php
 * Mit externem Objektcache (APCu Manager o. ä., php -d apc.enable_cli=1) zusätzlich die Prüfung «Speicher sinkt».
 */

$load = getenv( 'AK_WP_LOAD' );
if ( ! $load || ! file_exists( $load ) ) {
	echo "Übersprungen: AK_WP_LOAD (Pfad zu wp-load.php einer Testumgebung) fehlt.\n";
	exit( 0 );
}
define( 'DOING_CRON', true );
$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = '/wp-cron.php';
require $load;

$fail = 0;
$n    = 0;
function check( $name, $got, $want ) {
	global $fail, $n;
	$n++;
	if ( $got !== $want ) {
		$fail++;
		echo "FEHLER $name\n  erwartet: " . json_encode( $want ) . "\n  erhalten: " . json_encode( $got ) . "\n";
	} else {
		echo "ok   $name\n";
	}
}
function set_static( $prop, $value ) {
	$r = new ReflectionProperty( 'AK_Data', $prop );
	$r->setAccessible( true );
	$r->setValue( null, $value );
}
function mb( $b ) {
	return round( $b / 1048576, 1 ) . ' MB';
}
global $wpdb;

check( 'AK_VERSION 1.0.26.3 oder später', version_compare( AK_VERSION, '1.0.26.3', '>=' ), true );

// stage_cap.
check( 'stage_cap: niedriger Stand → MEM_HARD', AK_Data::stage_cap( 0.3 ), AK_Data::MEM_HARD );
check( 'stage_cap: Stand + MEM_GROW', abs( AK_Data::stage_cap( 0.72 ) - ( 0.72 + AK_Data::MEM_GROW ) ) < 1e-9, true );
check( 'stage_cap: höchstens MEM_PICKER', AK_Data::stage_cap( 0.84 ), AK_Data::MEM_PICKER );

// prime_parts: Filter und Häppchen.
$parts = 0;
foreach ( array( 'montage', 'optik', 'magnifier', 'zubehoer' ) as $r ) {
	$parts += count( AK_Data::products_by_role( $r ) );
}
$f_off = function () { return false; };
add_filter( 'ak_prime_parts', $f_off );
$q0 = $wpdb->num_queries;
AK_Data::prime_parts();
check( 'prime_parts: Filter ak_prime_parts = false lädt nichts', $wpdb->num_queries - $q0, 0 );
remove_filter( 'ak_prime_parts', $f_off );
AK_Data::free_memory();
$q0 = $wpdb->num_queries;
$m0 = memory_get_usage( true );
AK_Data::prime_parts();
$q      = $wpdb->num_queries - $q0;
$chunks = (int) ceil( max( 1, $parts ) / AK_Data::PRIME_CHUNK );
check( "prime_parts: $parts Teile in Häppchen, $q Abfragen (höchstens " . ( 10 + 8 * $chunks ) . ')', $q <= 10 + 8 * $chunks, true );
$m_prime = memory_get_usage( true ) - $m0;
echo '     prime_parts belegt ' . mb( $m_prime ) . " (vom System)\n";

// free_memory + return_memory: mit externem Objektcache sinkt der belegte Speicher.
$ext = wp_using_ext_object_cache();
if ( $ext ) {
	$before = memory_get_usage( true );
	$freed  = AK_Data::free_memory();
	$after  = memory_get_usage( true );
	echo '     free_memory: ' . mb( $before ) . ' → ' . mb( $after ) . "\n";
	check( 'free_memory mit externem Objektcache: freigegeben', $freed, true );
	check( 'free_memory: vom System belegter Speicher sinkt (gc_mem_caches)', $parts < 200 || $after < $before, true );
} else {
	echo "     (ohne externen Objektcache: Prüfung «Speicher sinkt» übersprungen)\n";
}

// Merker sichern (am Ende zurück).
$weapons = array_map( 'intval', AK_Frontend::weapons() );
$ver     = AK_Data::cache_version();
$saved   = array();
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( AK_Data::EMPTY_MARK ) . '%' ) ) as $r ) {
	$saved[ $r->option_name ] = $r->option_value;
}
$set_mark = function ( $w, $v ) use ( $wpdb ) {
	$name = AK_Data::EMPTY_MARK . $w;
	$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
	if ( null !== $v ) {
		$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => maybe_serialize( array( 'v' => $v, 'e' => 0 ) ), 'autoload' => 'no' ) );
	}
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
};
$open = function ( $ids ) use ( $weapons, $set_mark, $ver ) {
	foreach ( $weapons as $w ) {
		$set_mark( $w, in_array( $w, $ids, true ) ? $ver - 1 : $ver );
	}
	set_static( 'options_memo', array() );
};

try {
	$three = array_slice( $weapons, 0, 3 );
	check( 'Testumgebung: mindestens drei Waffen', count( $three ), 3 );

	// Stand nach dem Laden der Teile (wie in warm_stage) messen, dann memory_limit so setzen, dass er bei 76 % liegt
	// (über MEM_HARD, unter MEM_PICKER): bis 1.0.26.2 brach die Etappe hier vor der ersten Waffe ab.
	AK_Data::free_memory();
	AK_Data::return_memory();
	AK_Data::prime_parts();
	$loaded = memory_get_usage( true );
	AK_Data::free_memory();
	AK_Data::return_memory();
	$open( $three );
	set_static( 'mem_limit', (int) ( $loaded / 0.76 ) );
	set_static( 'mem_logged', false );
	wp_clear_scheduled_hook( 'ak_warm_cache' );
	$busy = '';
	try {
		AK_Data::warm_stage();
	} catch ( AK_Busy $e ) {
		$busy = $e->getMessage();
	}
	$left = AK_Data::warm_todo();
	echo '     Grenze ' . mb( $loaded / 0.76 ) . ', geladen ' . mb( $loaded ) . ', Peak ' . mb( memory_get_peak_usage( true ) ) . "\n";
	check( 'Teile über MEM_HARD: Etappe ohne Abbruch', $busy, '' );
	check( 'Teile über MEM_HARD: alle drei Waffen gerechnet (1.0.26.2: 0)', $left, array() );

	// Über MEM_PICKER schon vor der ersten Waffe (auch nach dem Freigeben): die Bremse greift weiter, keine Waffe.
	AK_Data::free_memory();
	AK_Data::return_memory();
	$open( $three );
	set_static( 'mem_limit', (int) ( memory_get_usage( true ) / 0.95 ) );
	set_static( 'mem_logged', false );
	$busy = '';
	try {
		AK_Data::warm_stage();
	} catch ( AK_Busy $e ) {
		$busy = $e->getMessage();
	}
	$left = AK_Data::warm_todo();
	sort( $left );
	$want = $three;
	sort( $want );
	check( 'über MEM_PICKER: Speicherbremse (Abbruch oder AK_Busy speicher)', in_array( $busy, array( '', 'speicher' ), true ), true );
	check( 'über MEM_PICKER: Waffen bleiben offen', $left, $want );
	set_static( 'mem_limit', null );
	check( 'nach der Etappe: Grenze des Vorrechnens zurückgesetzt', ( new ReflectionProperty( 'AK_Data', 'mem_cap' ) )->getValue(), 0.0 );

	// /ak/v1/stats: Stand des Vorrechnens.
	$res  = AK_Rest::stats( new WP_REST_Request( 'GET', '/ak/v1/stats' ) );
	$data = $res instanceof WP_REST_Response ? $res->get_data() : array();
	$c    = isset( $data['cache'] ) ? $data['cache'] : array();
	check( 'stats: cache.ak_cache_ver', isset( $c['ak_cache_ver'] ) ? $c['ak_cache_ver'] : null, AK_Data::cache_version() );
	check( 'stats: cache.ak_code_ver', isset( $c['ak_code_ver'] ) ? $c['ak_code_ver'] : null, (string) get_option( 'ak_code_ver', '' ) );
	check( 'stats: cache.version', isset( $c['version'] ) ? $c['version'] : null, AK_VERSION );
	check( 'stats: cache.offen = warm_todo', isset( $c['offen'] ) ? $c['offen'] : null, 3 );
	check( 'stats: cache.waffen', isset( $c['waffen'] ) ? $c['waffen'] : null, count( $weapons ) );
	check( 'stats: Pakete wie bisher', isset( $data['pakete'], $data['tage'] ), true );
} finally {
	set_static( 'mem_limit', null );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( AK_Data::EMPTY_MARK ) . '%' ) );
	foreach ( $saved as $name => $value ) {
		$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => $value, 'autoload' => 'no' ) );
		wp_cache_delete( $name, 'options' );
	}
	wp_cache_delete( 'notoptions', 'options' );
	wp_clear_scheduled_hook( 'ak_warm_cache' );
}

echo "$n Prüfungen, $fail Fehler\n";
exit( $fail ? 1 : 0 );
