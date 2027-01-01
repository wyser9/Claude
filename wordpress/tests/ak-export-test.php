<?php
/**
 * Integrationstest Nacht-Export (1.0.28, Viktor 02.01.2027): AK_Export und GET /ak/v1/export.
 *  - Termin 04:15 Ortszeit (auch über die Zeitumstellung), Ereignis ak_nacht_export geplant.
 *  - Datei in uploads/ak-export/ (.htaccess «Require all denied», index.php), Name zufällig, gzip, nur die letzten 3.
 *  - Inhalt: alle Produkte mit Rolle (mit _ak-Feldern), Konfig-Kerndaten je Waffe, Merker ak_emp_last_*, Zählung.
 *  - sichtbar = AK_Frontend::picker_ids() = data-anzahl der Waffenauswahl; Gründe der ausgeblendeten.
 *  - Etappen: mit Etappenlänge 0 s gleiche Zeilen wie in einem Stück.
 *  - Route: nur Admins, ?nur=zaehlung, Seiten, ganze Datei; rechnet nichts neu.
 *
 * Braucht ein echtes WordPress mit WooCommerce und dem Plugin (NUR Testumgebung, ändert kurz zwei Waffen und stellt
 * sie wieder her, legt Export-Dateien an und räumt sie weg):
 *   AK_WP_LOAD=/pfad/zu/wp-load.php php wordpress/tests/ak-export-test.php
 */

$load = getenv( 'AK_WP_LOAD' );
if ( ! $load || ! file_exists( $load ) ) {
	echo "Übersprungen: AK_WP_LOAD (Pfad zu wp-load.php einer Testumgebung) fehlt.\n";
	exit( 0 );
}
$_SERVER['HTTP_HOST']       = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI']     = '/wp-cron.php';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Test)';
require $load;

$fail = 0;
$n    = 0;
function check( $name, $got, $want ) {
	global $fail, $n;
	$n++;
	if ( $got !== $want ) {
		$fail++;
		echo "FEHLER $name\n  erwartet: " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n  erhalten: " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n";
	} else {
		echo "ok   $name\n";
	}
}
function lines_of( $file ) {
	$out = array();
	foreach ( explode( "\n", trim( gzdecode_all( $file ) ) ) as $l ) {
		$out[] = json_decode( $l, true );
	}
	return $out;
}
function gzdecode_all( $file ) {
	$gz = gzopen( $file, 'rb' );
	$s  = '';
	while ( ! gzeof( $gz ) ) {
		$s .= gzread( $gz, 65536 );
	}
	gzclose( $gz );
	return $s;
}
function rest( $query ) {
	$req = new WP_REST_Request( 'GET', '/ak/v1/export' );
	$req->set_query_params( $query );
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
}

global $wpdb;
AK_Data::log( 'Test ak-export Start' );
$dir = AK_Export::dir();
foreach ( (array) glob( $dir . 'konfig-*' ) as $f ) {
	unlink( $f );
}
delete_option( AK_Export::CURRENT );
delete_option( AK_Export::STATE );

// --- Termin -----------------------------------------------------------------------------------------------------
$tz_old = get_option( 'timezone_string' );
update_option( 'timezone_string', 'Europe/Zurich' );
$zh = new DateTimeZone( 'Europe/Zurich' );
$at = function ( $s ) use ( $zh ) {
	return ( new DateTimeImmutable( $s, $zh ) )->getTimestamp();
};
$fmt = function ( $ts ) use ( $zh ) {
	return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $zh )->format( 'Y-m-d H:i' );
};
check( 'Termin: 03:00 → heute 04:15', $fmt( AK_Export::next_run( $at( '2027-01-05 03:00' ) ) ), '2027-01-05 04:15' );
check( 'Termin: 04:15 → morgen', $fmt( AK_Export::next_run( $at( '2027-01-05 04:15' ) ) ), '2027-01-06 04:15' );
check( 'Termin: Zeitumstellung März bleibt 04:15', $fmt( AK_Export::next_run( $at( '2027-03-27 12:00' ) ) ), '2027-03-28 04:15' );
check( 'Termin: Zeitumstellung Oktober bleibt 04:15', $fmt( AK_Export::next_run( $at( '2027-10-30 12:00' ) ) ), '2027-10-31 04:15' );
wp_clear_scheduled_hook( AK_Export::HOOK );
define( 'WP_CLI', true ); // ensure_schedule nur in Admin/Cron/CLI
AK_Export::ensure_schedule();
check( 'Cron: ak_nacht_export um 04:15 Ortszeit geplant', $fmt( (int) wp_next_scheduled( AK_Export::HOOK ) ), $fmt( AK_Export::next_run() ) );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
check( 'Route ohne Export: 404', rest( array() )[0], 404 );

// --- Lauf in einem Stück ----------------------------------------------------------------------------------------
wp_set_current_user( 0 );
$t0 = microtime( true );
$r  = AK_Export::run_now();
$dt = microtime( true ) - $t0;
check( 'Lauf: fertig', $r, 'fertig' );
$cur  = get_option( AK_Export::CURRENT );
$file = AK_Export::current_file();
check( 'Datei: Name konfig-<Zeit>-<20 zufällige Zeichen>.jsonl.gz', (bool) preg_match( '/^konfig-\d{8}-\d{6}-[A-Za-z0-9]{20}\.jsonl\.gz$/', basename( $file ) ), true );
check( 'Datei: gzip', substr( file_get_contents( $file ), 0, 2 ), "\x1f\x8b" );
check( 'Ordner: .htaccess Require all denied', trim( file_get_contents( $dir . '.htaccess' ) ), 'Require all denied' );
check( 'Ordner: index.php', file_exists( $dir . 'index.php' ), true );
check( 'Ordner: keine .part übrig', glob( $dir . '*.part' ), array() );
check( 'Status gelöscht', get_option( AK_Export::STATE ), false );

$L    = lines_of( $file );
$head = array_shift( $L );
$by   = array( 'produkt' => array(), 'konfig' => array(), 'merker' => array() );
foreach ( $L as $l ) {
	$by[ $l['typ'] ][] = $l;
}
$n_role = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_ak_role' AND m.meta_value<>'' WHERE p.post_type='product' AND p.post_status IN ('publish','draft','private','pending')" );
$n_waf  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_ak_role' AND m.meta_value='waffe' WHERE p.post_type='product' AND p.post_status IN ('publish','draft','private','pending')" );
$n_mark = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( AK_Data::EMPTY_MARK ) . '%' ) );
check( 'Kopf: erste Zeile', $head['typ'], 'kopf' );
check( 'Kopf: Zeilen je Typ', $head['zeilen'], array( 'produkt' => count( $by['produkt'] ), 'konfig' => count( $by['konfig'] ), 'merker' => count( $by['merker'] ) ) );
check( 'Produkte: alle mit Rolle (alle Status)', count( $by['produkt'] ), $n_role );
check( 'Konfig: eine Zeile je Waffe', count( $by['konfig'] ), $n_waf );
check( 'Merker: alle ak_emp_last_*', count( $by['merker'] ), $n_mark );
$p0 = $by['produkt'][0];
check( 'Produkt: Felder wie /ak/v1/products', array_keys( array_diff_key( AK_Rest::status( $p0['id'] ), $p0 ) ), array() );
check( 'Produkt: _ak-Felder unter «ak» (mit role)', $p0['ak']['role'] ?? null, $p0['role'] );
$k0 = $by['konfig'][0];
check( 'Konfig: Schnittstellen, Slots, Bild', array( isset( $k0['ifs'], $k0['slots'] ), array_key_exists( 'bild', $k0 ), array_keys( $k0['slots'] ) ), array( true, true, array_keys( AK_Data::SLOTS ) ) );
check( 'Konfig: Bild mit url, w, h', is_array( $k0['bild'] ) ? array_keys( $k0['bild'] ) : null, array( 'url', 'w', 'h' ) );

// sichtbar = Waffenauswahl (data-anzahl).
wp_set_current_user( 0 );
$vis  = AK_Frontend::picker_ids();
$html = AK_Frontend::build_picker( 0 );
preg_match( '/data-anzahl="(\d+)"/', $html, $m );
$z = $head['zaehlung'];
check( 'Zählung: sichtbar = picker_ids()', $z['waffen']['sichtbar'], count( $vis ) );
check( 'Zählung: sichtbar = data-anzahl der Waffenauswahl', $z['waffen']['sichtbar'], (int) $m[1] );
check( 'Zählung: sichtbar + ausgeblendet = Waffen', $z['waffen']['sichtbar'] + $z['waffen']['ausgeblendet'], $n_waf );
check( 'Zählung: Gründe summieren sich', array_sum( $z['waffen']['ausgeblendet_gruende'] ), $z['waffen']['ausgeblendet'] );
check( 'Zählung: eingemessen = ready', $z['eingemessen'], count( array_filter( $by['produkt'], function ( $p ) { return $p['ready']; } ) ) );
check( 'Zählung: in der Option wie im Kopf', $cur['zaehlung'], $z );
echo "     lokal: {$cur['zeilen']['produkt']} Produkte, gzip " . round( $cur['bytes'] / 1024, 1 ) . ' KB, entpackt ' . round( $cur['roh'] / 1024 ) . ' KB, ' . round( $dt, 2 ) . " s, Peak {$cur['peak_mb']} MB\n";

// --- Etappen (Etappenlänge 0 s: nach jedem Schritt eine neue Etappe) --------------------------------------------
add_filter( 'ak_export_etappe_sekunden', '__return_zero' );
$r = AK_Export::run_now();
remove_filter( 'ak_export_etappe_sekunden', '__return_zero' );
$cur2 = get_option( AK_Export::CURRENT );
$L2   = lines_of( AK_Export::current_file() );
$h2   = array_shift( $L2 );
$strip = function ( $rows ) {
	return array_map( 'json_encode', $rows );
};
check( 'Etappen: fertig in mehreren Etappen', array( $r, $cur2['etappen'] > 2 ), array( 'fertig', true ) );
check( 'Etappen: gleiche Zeilen wie in einem Stück', $strip( $L2 ), $strip( $L ) );
check( 'Etappen: gleiche Zählung', $h2['zaehlung'], $z );

// Etappe über Cron planen: stage() plant die nächste Etappe.
AK_Export::begin();
add_filter( 'ak_export_etappe_sekunden', '__return_zero' );
$r = AK_Export::stage();
remove_filter( 'ak_export_etappe_sekunden', '__return_zero' );
check( 'Cron-Etappe: weiter und nächste Etappe geplant', array( $r, (bool) wp_next_scheduled( AK_Export::HOOK_STAGE ) ), array( 'weiter', true ) );
// Vorrechnen läuft: Export wartet.
$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", AK_Data::WARM_LOCK, (string) time() ) );
wp_cache_delete( AK_Data::WARM_LOCK, 'options' );
wp_cache_delete( 'notoptions', 'options' );
check( 'Vorrechnen läuft: Export wartet', AK_Export::stage( false ), 'besetzt' );
AK_Data::release_lock( AK_Data::WARM_LOCK );
wp_cache_delete( 'notoptions', 'options' );
while ( 'weiter' === AK_Export::stage( false ) ) {
}
wp_clear_scheduled_hook( AK_Export::HOOK_STAGE );

// --- Nur die letzten 3 --------------------------------------------------------------------------------------------
sleep( 1 );
AK_Export::run_now();
$files = glob( $dir . 'konfig-*.jsonl.gz' );
check( 'Aufräumen: nur die letzten 3 Dateien', count( $files ), 3 );
check( 'Aufräumen: aktuelle Datei ist dabei', in_array( AK_Export::current_file(), $files, true ), true );

// --- Gründe: eine Waffe Entwurf, eine nicht lieferbar ------------------------------------------------------------
$w1 = (int) $vis[0];
$w2 = (int) $vis[1];
$s1 = get_post_status( $w1 );
$s2 = get_post_meta( $w2, '_stock_status', true );
wp_update_post( array( 'ID' => $w1, 'post_status' => 'draft' ) );
update_post_meta( $w2, '_stock_status', 'outofstock' );
AK_Export::run_now();
$g = get_option( AK_Export::CURRENT )['zaehlung'];
wp_update_post( array( 'ID' => $w1, 'post_status' => $s1 ) );
update_post_meta( $w2, '_stock_status', $s2 );
check( 'Gründe: Entwurf = nicht_veroeffentlicht', $g['waffen']['ausgeblendet_gruende']['nicht_veroeffentlicht'], $z['waffen']['ausgeblendet_gruende']['nicht_veroeffentlicht'] + 1 );
check( 'Gründe: outofstock = nicht_lieferbar', $g['waffen']['ausgeblendet_gruende']['nicht_lieferbar'], $z['waffen']['ausgeblendet_gruende']['nicht_lieferbar'] + 1 );
check( 'Gründe: sichtbar zwei weniger', $g['waffen']['sichtbar'], $z['waffen']['sichtbar'] - 2 );
$names = wp_list_pluck( $g['ausgeblendet_liste'], 'grund', 'id' );
check( 'Gründe: Liste nennt die Waffen', array( $names[ $w1 ] ?? '', $names[ $w2 ] ?? '' ), array( 'nicht_veroeffentlicht', 'nicht_lieferbar' ) );
AK_Export::run_now(); // wieder Ausgangsstand

// --- Route ------------------------------------------------------------------------------------------------------
wp_set_current_user( 0 );
check( 'Route: ohne Anmeldung gesperrt', rest( array( 'nur' => 'zaehlung' ) )[0], 401 );
wp_set_current_user( (int) $admin[0] );
$cur = get_option( AK_Export::CURRENT );
list( $st, $d ) = rest( array( 'nur' => 'zaehlung' ) );
check( 'Route ?nur=zaehlung: 200 mit Zählung', array( $st, $d['zaehlung'] ), array( 200, $cur['zaehlung'] ) );
list( $st, $d ) = rest( array( 'nur' => 'kopf' ) );
check( 'Route ?nur=kopf: Kopfzeile', array( $st, $d['kopf']['typ'], $d['kopf']['zeilen'] ), array( 200, 'kopf', $cur['zeilen'] ) );
list( $st, $d ) = rest( array( 'seite' => 2, 'pro_seite' => 100, 'typ' => 'produkt' ) );
check( 'Route Seite 2 (100 Produkte)', array( $st, count( $d['zeilen'] ), $d['seiten'], $d['zeilen'][0]['typ'] ), array( 200, min( 100, max( 0, $cur['zeilen']['produkt'] - 100 ) ), (int) ceil( $cur['zeilen']['produkt'] / 100 ), 'produkt' ) );
$alle = array();
for ( $s = 1; $s <= $d['seiten']; $s++ ) {
	$alle = array_merge( $alle, rest( array( 'seite' => $s, 'pro_seite' => 100, 'typ' => 'produkt' ) )[1]['zeilen'] );
}
check( 'Route: alle Seiten = alle Produkte, ohne Doppel', count( array_unique( wp_list_pluck( $alle, 'id' ) ) ), $cur['zeilen']['produkt'] );
list( $st, $d ) = rest( array( 'typ' => 'konfig' ) );
check( 'Route ganz (typ=konfig)', array( $st, count( $d['zeilen'] ), $d['seiten'] ), array( 200, $cur['zeilen']['konfig'], 1 ) );
list( $st, $d ) = rest( array() );
check( 'Route ganz: alle Zeilen', array( $st, count( $d['zeilen'] ) ), array( 200, array_sum( $cur['zeilen'] ) ) );
check( 'Route: pro_seite über 1000 abgelehnt', rest( array( 'seite' => 1, 'pro_seite' => 5000 ) )[0], 400 );

// Rechnet nichts neu: Feld ändern, Route liefert den Stand der Datei; wenige Abfragen.
$pid  = (int) $alle[0]['id'];
$old  = get_post_meta( $pid, '_ak_hinweis', true );
update_post_meta( $pid, '_ak_hinweis', 'Test Export ' . wp_generate_password( 6, false ) );
$q0 = $wpdb->num_queries;
list( , $d ) = rest( array( 'seite' => 1, 'pro_seite' => 100, 'typ' => 'produkt' ) );
$q = $wpdb->num_queries - $q0;
check( 'Route rechnet nicht neu (geändertes Feld nicht in der Antwort)', $d['zeilen'][0]['ak']['hinweis'] ?? '', $alle[0]['ak']['hinweis'] ?? '' );
check( "Route: höchstens 3 Abfragen ($q)", $q <= 3, true );
$old ? update_post_meta( $pid, '_ak_hinweis', $old ) : delete_post_meta( $pid, '_ak_hinweis' );

// --- Walters export_lesen.py liest die Ausgabe der Route (per Connector als konfig-aktuell.json abgelegt) ---------
$reader = '/mnt/project-files/konfigurator/werkzeuge/export_lesen.py';
if ( file_exists( $reader ) && trim( (string) shell_exec( 'command -v python3' ) ) ) {
	$tmp  = sys_get_temp_dir() . '/ak-export-lesen-' . wp_generate_password( 8, false );
	$py   = 'import sys, json; sys.path.insert(0, sys.argv[1]); import export_lesen as E; P = E.produkte(); M = E.leer_merker() or {}; z = E.zaehlung() or {}; '
		. 'k = [w for w in P if E.konfig_kern(w)]; print(json.dumps([len(P), len(M), len(k), (z.get("waffen") or {}).get("sichtbar"), E.export_stand()]))';
	$want = array( $cur['zeilen']['produkt'], $cur['zeilen']['merker'], $cur['zeilen']['konfig'], $cur['zaehlung']['waffen']['sichtbar'], $cur['stand'] );
	$pages = array();
	for ( $s = 1, $max = 1; $s <= $max; $s++ ) {
		$d       = rest( array( 'seite' => $s, 'pro_seite' => 300 ) )[1];
		$max     = $d['seiten'];
		$pages[] = $d;
	}
	$formen = array(
		'eine Antwort'    => wp_json_encode( rest( array() )[1] ),
		'Liste der Seiten' => wp_json_encode( $pages ),
		'JSON Lines'      => gzdecode_all( AK_Export::current_file() ),
	);
	foreach ( $formen as $was => $inhalt ) {
		wp_mkdir_p( $tmp );
		file_put_contents( $tmp . '/konfig-aktuell.json', $inhalt );
		$got = json_decode( (string) shell_exec( 'KATALOG_EXPORT=' . escapeshellarg( $tmp . '/' ) . ' python3 -I -B -c ' . escapeshellarg( $py ) . ' ' . escapeshellarg( dirname( $reader ) ) . ' 2>&1' ), true );
		check( "export_lesen.py liest konfig-aktuell.json ($was)", $got, $want );
		unlink( $tmp . '/konfig-aktuell.json' );
	}
	rmdir( $tmp );
} else {
	echo "     (export_lesen.py oder python3 fehlt: Prüfung übersprungen)\n";
}

// --- Speicherbremse: mit knappem memory_limit in vielen Etappen, gleiches Ergebnis -----------------------------
$bin = defined( 'PHP_BINARY' ) && PHP_BINARY ? PHP_BINARY : 'php';
$sub = sys_get_temp_dir() . '/ak-export-mem-' . wp_generate_password( 8, false ) . '.php';
file_put_contents( $sub, '<?php $_SERVER["HTTP_HOST"]="localhost"; $_SERVER["REQUEST_URI"]="/wp-cron.php"; require ' . var_export( $load, true ) . '; $lim = (int) ( memory_get_usage( true ) / 0.69 ); ini_set( "memory_limit", (string) $lim ); $r = AK_Export::run_now(); $c = get_option( AK_Export::CURRENT ); echo json_encode( array( $r, $c["etappen"], $c["zeilen"], $c["zaehlung"]["waffen"]["sichtbar"] ) );' );
$out = (string) shell_exec( escapeshellarg( $bin ) . ' ' . escapeshellarg( $sub ) . ' 2>/dev/null' );
unlink( $sub );
preg_match( '/\[.*\]\s*$/', $out, $mm );
$got = $mm ? json_decode( $mm[0], true ) : null;
check( 'Speicherbremse: fertig in vielen Etappen, gleiche Zeilen und Zählung', $got ? array( $got[0], $got[1] > 3, $got[2], $got[3] ) : $out, array( 'fertig', true, $cur['zeilen'], $cur['zaehlung']['waffen']['sichtbar'] ) );

// --- Aufräumen --------------------------------------------------------------------------------------------------
foreach ( (array) glob( $dir . 'konfig-*' ) as $f ) {
	unlink( $f );
}
delete_option( AK_Export::CURRENT );
delete_option( AK_Export::STATE );
wp_clear_scheduled_hook( AK_Export::HOOK_STAGE );
$tz_old ? update_option( 'timezone_string', $tz_old ) : delete_option( 'timezone_string' );

echo "\n{$n} Prüfungen, {$fail} Fehler\n";
exit( $fail ? 1 : 0 );
