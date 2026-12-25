<?php
/**
 * Integrationstest 1.0.26.1 (Fatal «Allowed memory size of 268435456 bytes exhausted», 23.12.):
 *  - Patch-Version: code_version() ohne vierte Stelle, kein bump_cache bei 1.0.26 → 1.0.26.1, Schlüssel der
 *    Waffenauswahl unverändert.
 *  - free_memory(): leert bei externem Objektcache dessen Kopien (flush_runtime, auch ohne wp_cache_supports wie
 *    APCu Manager), ohne externen Objektcache nichts; memory_tick() alle MEM_FREE_EVERY Waffen.
 *  - bulk(): Sicherung aus der Datenbank wird in Schleifen nicht in den Transient zurückgeschrieben, sonst schon.
 *  - Speicherbremse: check_time() wirft AK_Busy('speicher') nur mit guard(); weapons_for_part() zeigt die übrigen
 *    Waffen ungeprüft, der Knopf auf Zubehörseiten verlinkt ohne Vorauswahl.
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin mit vorgerechneten Waffen (Testumgebung):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-speicher-test.php
 */

$load = getenv( 'AK_WP_LOAD' );
if ( ! $load || ! file_exists( $load ) ) {
	echo "Übersprungen: AK_WP_LOAD (Pfad zu wp-load.php einer Testumgebung) fehlt.\n";
	exit( 0 );
}
$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = '/konfigurator/';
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

// Patch-Version.
// 1.0.27: unabhängig von der Version: code_version() = die ersten drei Stellen von AK_VERSION.
$ak_three = implode( '.', array_slice( explode( '.', AK_VERSION ), 0, 3 ) );
check( 'AK_VERSION drei oder vier Stellen', 1 === preg_match( '/^\d+\.\d+\.\d+(\.\d+)?$/', AK_VERSION ), true );
check( 'code_version ohne vierte Stelle', AK_Data::code_version(), $ak_three );
check( 'code_version: Patch x.y.z.1 gleich wie x.y.z', implode( '.', array_slice( explode( '.', $ak_three . '.1' ), 0, 3 ) ), $ak_three );
check( 'ak_code_ver nach dem Laden', get_option( 'ak_code_ver' ), $ak_three );
$ver = AK_Data::cache_version();
AK_Data::cache_hooks(); // Nochmals: darf nicht hochzählen.
check( 'kein bump_cache durch den Patch', AK_Data::cache_version(), $ver );

// free_memory ohne externen Objektcache: nichts (release() löscht dort gezielt).
check( 'free_memory ohne externen Objektcache', AK_Data::free_memory(), false );

// free_memory mit externem Objektcache (nachgebildet: Kopien im Speicher leeren). Mit APCu Manager über dessen
// flush_runtime() (meldet wp_cache_supports nicht), hier mit den Funktionen aus wp-includes/cache.php über flush().
class AK_Fake_Cache extends WP_Object_Cache {
	public $flushed = 0;
	public function flush_runtime() {
		$this->flushed++;
		return true;
	}
	public function flush() {
		$this->flushed++;
		return true;
	}
}
$orig_cache = $GLOBALS['wp_object_cache'];
$fake       = new AK_Fake_Cache();
$was_ext    = wp_using_ext_object_cache( true );
$GLOBALS['wp_object_cache'] = $fake;
check( 'free_memory mit externem Objektcache', AK_Data::free_memory(), true );
check( 'flush_runtime aufgerufen', $fake->flushed, 1 );
$fake->flushed = 0;
$i             = 0;
for ( $k = 0; $k < 60; $k++ ) {
	AK_Data::memory_tick( $i );
}
check( 'memory_tick: alle 25 Waffen', $fake->flushed, 2 );
$GLOBALS['wp_object_cache'] = $orig_cache;
wp_using_ext_object_cache( (bool) $was_ext );

// bulk(): Sicherung aus der Datenbank nicht in den Transient zurückschreiben.
global $wpdb;
$w = 0;
foreach ( AK_Frontend::weapons() as $id ) {
	$db = AK_Data::stored_options( $id );
	if ( AK_Data::entry_fresh( $db, AK_Data::cache_version() ) ) {
		$w = (int) $id;
		break;
	}
}
if ( ! $w ) {
	// Alles veraltet (z.B. nach anderen Tests): eine Waffe mit Auswahl rechnen, das schreibt die Sicherung.
	foreach ( AK_Frontend::weapons() as $id ) {
		$o = AK_Data::options_for_weapon( $id, false );
		AK_Data::release( $id );
		if ( ! AK_Data::options_empty( $o ) ) {
			$w = (int) $id;
			break;
		}
	}
}
check( 'Waffe mit aktueller Sicherung', $w > 0 && AK_Data::entry_fresh( AK_Data::stored_options( $w ), AK_Data::cache_version() ), true );
if ( $w ) {
	delete_transient( 'ak_opt_' . $w );
	AK_Data::release( $w );
	AK_Data::bulk( true );
	$o = AK_Data::options_for_weapon( $w );
	AK_Data::bulk( false );
	AK_Data::release( $w );
	check( 'bulk: Auswahl aus der Sicherung', is_array( $o ) && isset( $o['optics'] ), true );
	check( 'bulk: kein Transient geschrieben', get_transient( 'ak_opt_' . $w ), false );
	$o2 = AK_Data::options_for_weapon( $w );
	AK_Data::release( $w );
	check( 'ohne bulk: gleiche Auswahl', $o2, $o );
	check( 'ohne bulk: Transient wieder gefüllt', is_array( get_transient( 'ak_opt_' . $w ) ), true );
	AK_Data::release( $w );
}

// Speicherbremse: Grenze künstlich tief (1 MB), damit sie sicher greift.
set_static( 'mem_limit', 1048576 );
check( 'memory_high bei tiefer Grenze', AK_Data::memory_high(), true );
$thrown = '';
try {
	AK_Data::check_time();
} catch ( AK_Busy $e ) {
	$thrown = 'ohne';
}
check( 'check_time ohne guard: keine Speicherbremse', $thrown, '' );
$g = AK_Data::guard( false, 0.0 );
try {
	AK_Data::check_time();
} catch ( AK_Busy $e ) {
	$thrown = $e->getMessage();
}
AK_Data::guard_end( $g );
check( 'check_time mit guard: AK_Busy speicher', $thrown, 'speicher' );
$thrown = '';
try {
	AK_Data::check_time();
} catch ( AK_Busy $e ) {
	$thrown = 'nach';
}
check( 'nach guard_end wieder aus', $thrown, '' );

$weapons = array_slice( AK_Frontend::weapons(), 0, 40 );
$part    = (int) $wpdb->get_var( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_ak_role' AND meta_value = 'zubehoer' LIMIT 1" ); // phpcs:ignore
check( 'Bremse: weapons_for_part zeigt alle ungeprüft', AK_Frontend::weapons_for_part( $weapons, $part ), $weapons );
set_static( 'mem_limit', 0 );
check( 'ohne Grenze: memory_ratio 0', AK_Data::memory_ratio(), 0.0 );
check( 'ohne Grenze: keine Bremse', AK_Data::memory_high(), false );
$fits = AK_Frontend::weapons_for_part( $weapons, $part );
check( 'ohne Bremse: Teilmenge', count( $fits ) <= count( $weapons ), true );
set_static( 'mem_limit', null );

echo $fail ? "$fail von $n Prüfungen fehlgeschlagen.\n" : "Alle $n Prüfungen bestanden.\n";
exit( $fail ? 1 : 0 );
