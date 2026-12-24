<?php
/**
 * Integrationstest 1.0.26.2 (Vorrechnen lief live nach Teil-Änderungen über eine Stunde fast ohne Pause, 24.12.):
 *  - warm_todo(): nur Waffen ohne Merker «Auswahl leer» der aktuellen Version, Vorwärm-Liste zuerst; fertige Waffen
 *    werden nicht geladen (kein Transient, keine Sicherung entpackt).
 *  - warm_stage(): rechnet nur Offenes, schreibt mit externem Objektcache keinen Transient (nur Sicherung und Merker),
 *    plant die nächste Etappe nach warm_pause(); ist nichts offen, endet der Lauf ohne neue Etappe.
 *  - warm_pause(): tagsüber WARM_PAUSE_DAY, nachts WARM_PAUSE_NIGHT, Filter ak_warm_pause.
 *  - products_by_role(): Sicherung ak_role_db_<rolle> in der Datenbank, nach Verlust des Transients keine neue Abfrage
 *    aller Teile; prime_parts() lädt alle Teile mit wenigen Abfragen.
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (Testumgebung), ändert Merker und ak_warm_cache
 * (Merker werden am Ende zurückgesetzt):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-vorrechnen-test.php
 * Mit externem Objektcache (APCu Manager, php -d apc.enable_cli=1) zusätzlich die Prüfung «kein Transient».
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
global $wpdb;

// Pause.
$hour = (int) current_time( 'G' );
check( 'warm_pause tagsüber/nachts', AK_Data::warm_pause(), ( $hour >= 6 && $hour < 22 ) ? AK_Data::WARM_PAUSE_DAY : AK_Data::WARM_PAUSE_NIGHT );
$f = function () { return 300; };
add_filter( 'ak_warm_pause', $f, 20 );
check( 'warm_pause über Filter', AK_Data::warm_pause(), 300 );
remove_filter( 'ak_warm_pause', $f, 20 );

// Merker sichern (am Ende zurück).
$weapons = array_map( 'intval', AK_Frontend::weapons() );
$ver     = AK_Data::cache_version();
$saved   = array();
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( AK_Data::EMPTY_MARK ) . '%' ) ) as $r ) {
	$saved[ $r->option_name ] = $r->option_value;
}
$set_mark = function ( $w, $v ) use ( $wpdb ) {
	$name = AK_Data::EMPTY_MARK . $w;
	if ( null === $v ) {
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
	} else {
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $name, maybe_serialize( array( 'v' => $v, 'e' => 0 ) ) ) );
	}
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
};

try {
	// Ausgangslage: alle Waffen gelten als aktuell, bis auf drei.
	$list  = AK_Data::warm_list();
	$warm  = (int) $list[0];
	$other = 0;
	foreach ( array_reverse( $weapons ) as $w ) {
		if ( ! in_array( $w, $list, true ) ) {
			$other = $w;
			break;
		}
	}
	$gone = 0;
	foreach ( $weapons as $w ) {
		if ( $w !== $warm && $w !== $other && ! in_array( $w, $list, true ) ) {
			$gone = $w;
			break;
		}
	}
	foreach ( $weapons as $w ) {
		$set_mark( $w, $ver );
	}
	check( 'warm_todo leer, wenn alles aktuell', AK_Data::warm_todo(), array() );

	$set_mark( $other, $ver - 1 ); // alte Version
	$set_mark( $gone, null );      // unbekannt
	$set_mark( $warm, $ver - 1 );  // Vorwärm-Liste, alte Version
	$todo = AK_Data::warm_todo();
	sort( $todo );
	$want = array( $warm, $other, $gone );
	sort( $want );
	check( 'warm_todo: nur die drei offenen', $todo, $want );
	check( 'warm_todo: Vorwärm-Liste zuerst', AK_Data::warm_todo()[0], $warm );

	// Fertige Waffen werden nicht geladen: keine Abfrage ak_opt_db_ ausser für die drei.
	$q0 = $wpdb->num_queries;
	AK_Data::warm_todo();
	check( 'warm_todo ohne Laden der Auswahlen (wenige Abfragen)', ( $wpdb->num_queries - $q0 ) < 20, true );

	// Etappe: rechnet die drei, schreibt Sicherung und Merker, ohne Transient bei externem Objektcache.
	$ext = wp_using_ext_object_cache();
	foreach ( $want as $w ) {
		delete_transient( 'ak_opt_' . $w );
	}
	wp_clear_scheduled_hook( 'ak_warm_cache' );
	AK_Data::warm_stage();
	check( 'Etappe: danach nichts offen (auch wenn die Sicherung schon aktuell war)', AK_Data::warm_todo(), array() );
	foreach ( $want as $w ) {
		check( "Etappe: Sicherung aktuell ($w)", AK_Data::entry_fresh( AK_Data::stored_options( $w ), $ver ), true );
		if ( $ext ) {
			check( "Etappe: kein Transient im externen Objektcache ($w)", get_transient( 'ak_opt_' . $w ), false );
		}
	}
	// Merker, die wechseln, planen über bump_picker() eine Etappe (Waffenauswahl neu); die findet nichts mehr offen
	// und plant keine weitere.
	wp_clear_scheduled_hook( 'ak_warm_cache' );
	AK_Data::warm_stage();
	check( 'Etappe ohne Offenes: keine neue Etappe geplant', wp_next_scheduled( 'ak_warm_cache' ), false );
	if ( ! $ext ) {
		echo "     (ohne externen Objektcache: Prüfung «kein Transient» übersprungen)\n";
	}

	// Seite liest danach die Sicherung (gleiches Ergebnis wie frisch gerechnet).
	set_static( 'options_memo', array() );
	$from_db = AK_Data::options_for_weapon( $warm );
	set_static( 'options_memo', array() );
	check( 'Seite: Auswahl aus der Sicherung = frisch gerechnet', $from_db, AK_Data::compute_options_for_weapon( $warm ) );

	// Abbruch (Zeit- oder Speicherbremse): nächste Etappe nach warm_pause(), nicht nach 30 s.
	wp_clear_scheduled_hook( 'ak_warm_cache' );
	$r = new ReflectionMethod( 'AK_Data', 'schedule_next_stage' );
	$r->setAccessible( true );
	$t = time();
	add_filter( 'ak_warm_pause', $f, 20 );
	$r->invoke( null );
	$next = wp_next_scheduled( 'ak_warm_cache' );
	check( 'nächste Etappe nach warm_pause()', $next >= $t + 300 && $next <= time() + 300, true );
	remove_filter( 'ak_warm_pause', $f, 20 );
	wp_clear_scheduled_hook( 'ak_warm_cache' );

	// Teile-Liste: Sicherung in der Datenbank.
	set_static( 'role_memo', array() );
	$opt = AK_Data::products_by_role( 'optik' );
	$st  = AK_Data::stored_role( 'optik' );
	check( 'ak_role_db_optik: aktuelle Version', is_array( $st ) && (int) $st['v'] === $ver, true );
	check( 'ak_role_db_optik: gleiche Liste', is_array( $st ) ? array_map( 'intval', $st['ids'] ) : null, $opt );
	delete_transient( 'ak_role_optik' );
	set_static( 'role_memo', array() );
	$q0 = $wpdb->num_queries;
	$again = AK_Data::products_by_role( 'optik' );
	check( 'ohne Transient: Liste aus der Sicherung', $again, $opt );
	check( 'ohne Transient: keine Abfrage aller Teile', ( $wpdb->num_queries - $q0 ) < 5, true );

	// prime_parts: wenige Abfragen, danach eine Waffe ohne Einzelabfragen je Teil.
	if ( function_exists( 'wp_cache_flush_runtime' ) && wp_cache_supports( 'flush_runtime' ) ) {
		wp_cache_flush_runtime();
	} elseif ( ! $ext ) {
		wp_cache_flush();
	}
	$q0 = $wpdb->num_queries;
	AK_Data::prime_parts();
	check( 'prime_parts: wenige Sammelabfragen', ( $wpdb->num_queries - $q0 ) < 40, true );
	set_static( 'options_memo', array() );
	$q0 = $wpdb->num_queries;
	AK_Data::compute_options_for_weapon( $other );
	$q = $wpdb->num_queries - $q0;
	check( "nach prime_parts: Waffe ohne Abfragen je Teil ($q)", $q < 200, true );
} finally {
	// Merker zurück.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( AK_Data::EMPTY_MARK ) . '%' ) );
	foreach ( $saved as $name => $value ) {
		$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => $value, 'autoload' => 'no' ) );
		wp_cache_delete( $name, 'options' );
	}
	wp_cache_delete( 'notoptions', 'options' );
}

echo "$n Prüfungen, $fail Fehler\n";
exit( $fail ? 1 : 0 );
