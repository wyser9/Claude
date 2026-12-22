<?php
// Aufruf: php tests/test-docs.php  (ohne WordPress)
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/class-akd-docs.php';
$fail = 0;
function t( $l, $c, $x = '' ) { global $fail; if ( ! $c ) { $fail++; echo "FAIL $l $x\n"; } else { echo "ok   $l\n"; } }
$d = function ( $s ) { return gmmktime( 0, 0, 0, (int) substr( $s, 3, 2 ), (int) substr( $s, 0, 2 ), (int) substr( $s, 6, 4 ) ); };
$now = $d( '28.11.2026' );

t( 'Ausweis', 'ausweis' === AKD_Docs::classify( 'Ausweis Muster.pdf' ) );
t( 'ID-Karte', 'ausweis' === AKD_Docs::classify( 'ID_Muster_Hans.jpg' ) );
t( 'Identitätskarte', 'ausweis' === AKD_Docs::classify( 'Identitätskarte.pdf' ) );
t( 'Pass', 'ausweis' === AKD_Docs::classify( 'Pass Hans.pdf' ) );
t( 'Passfoto kein Pass? (Teilwort)', null === AKD_Docs::classify( 'Passfoto.pdf' ) );
t( 'Ausländerausweis', 'ausweis' === AKD_Docs::classify( 'Ausländerausweis B bis 30.06.2028.pdf' ) );
t( 'Niederlassungsbewilligung', 'ausweis' === AKD_Docs::classify( 'Niederlassungsbewilligung C.pdf' ) );
t( 'Permis de séjour', 'ausweis' === AKD_Docs::classify( 'Permis de séjour.pdf' ) );
t( 'Führerausweis zählt nicht', null === AKD_Docs::classify( 'Führerausweis.pdf' ) );
t( 'Sammler = Ausnahmebewilligung (1.9.6)', 'ausnahme' === AKD_Docs::classify( '04.06.2026 Sammler Roy.pdf' ) );
t( 'Ausnahmebewilligung', 'ausnahme' === AKD_Docs::classify( 'Ausnahmebewilligung 2026-01-05.pdf' ) );
$r = AKD_Docs::evaluate( array( array( 'name' => '04.06.2026 Sammler Roy.pdf', 'created' => 0 ), array( 'name' => '12.12.2025 Waffenerwerbsschein.jpg', 'created' => 0 ), array( 'name' => '11.10.2025 Sammler Roy TLR-8XG.pdf', 'created' => 0 ) ), $now );
t( 'neuestes Dokument zählt (Sammler 04.06.2026)', $d( '04.06.2026' ) === $r['docs']['ausnahme']['date'] && $d( '04.06.2028' ) === $r['docs']['ausnahme']['until'] && $d( '12.12.2025' ) === $r['docs']['wes']['date'] );
t( 'WES', 'wes' === AKD_Docs::classify( 'WES 2025.pdf' ) );
t( 'Waffenerwerbsschein', 'wes' === AKD_Docs::classify( 'Waffenerwerbsschein_Muster.pdf' ) );
t( 'Strafregister', 'strafregister' === AKD_Docs::classify( 'Strafregisterauszug Muster.pdf' ) );
t( 'Jagdschein', 'jagdschein' === AKD_Docs::classify( 'Jagdpass 2026.pdf' ) );
t( 'Rechnung unbekannt', null === AKD_Docs::classify( 'Rechnung RE2026.pdf' ) );
t( 'Wesen kein WES', null === AKD_Docs::classify( 'Wesemann.pdf' ) );

t( 'Datum d.m.Y', array( $d( '31.05.2031' ) ) === AKD_Docs::dates( 'Ausweis bis 31.05.2031.pdf' ) );
t( 'Datum Y-m-d', array( $d( '12.03.2025' ) ) === AKD_Docs::dates( 'WES_2025-03-12.pdf' ) );
t( 'Datum Ymd', array( $d( '01.11.2026' ) ) === AKD_Docs::dates( 'Strafregister 20261101.pdf' ) );
t( 'Monat/Jahr = Monatsende', array( $d( '31.05.2031' ) ) === AKD_Docs::dates( 'ID 05.2031.pdf' ) );
t( 'd.m.yy', array( $d( '12.03.2025' ) ) === AKD_Docs::dates( 'WES 12.03.25.pdf' ) );
t( 'Kein Datum aus Jahr allein', array() === AKD_Docs::dates( 'WES 2025.pdf' ) );
t( 'Ungültiges Datum', array() === AKD_Docs::dates( 'Scan 45.13.2026.pdf' ) );

// Alles da.
$r = AKD_Docs::evaluate( array(
	array( 'name' => 'Ausweis bis 31.05.2031.pdf', 'created' => 0 ),
	array( 'name' => 'WES 12.03.2025.pdf', 'created' => 0 ),
	array( 'name' => 'Rechnung.pdf', 'created' => 0 ),
), $now );
t( 'vollständig', 'ok' === $r['status'], print_r( $r, true ) );
t( 'unbekannte Datei gemeldet', array( 'Rechnung.pdf' ) === $r['unknown'] );
t( 'WES bis 12.03.2027', $d( '12.03.2027' ) === $r['docs']['wes']['until'] );

// WES zu alt, Strafregister frisch per Upload-Datum.
$r = AKD_Docs::evaluate( array(
	array( 'name' => 'Ausweis bis 31.05.2031.pdf', 'created' => 0 ),
	array( 'name' => 'WES 01.11.2024.pdf', 'created' => 0 ),
	array( 'name' => 'Strafregisterauszug.pdf', 'created' => $d( '15.10.2026' ) ),
), $now );
t( 'Strafregister nur per Upload-Datum: prüfen (1.9.9, Ivo H24)', 'pruefen' === $r['status'] && 'Upload-Datum' === $r['docs']['strafregister']['date_source'] );
t( 'WES zu alt', 'fehlt' === $r['docs']['wes']['status'] );

// Strafregister 4 Monate alt.
$r = AKD_Docs::evaluate( array(
	array( 'name' => 'Ausweis bis 31.05.2031.pdf', 'created' => 0 ),
	array( 'name' => 'Strafregister 01.07.2026.pdf', 'created' => 0 ),
), $now );
t( 'Strafregister zu alt -> fehlt', 'fehlt' === $r['status'] && 1 === count( $r['missing'] ) );

// Ausweis abgelaufen, mehrere Kopien: neueste zählt.
$r = AKD_Docs::evaluate( array(
	array( 'name' => 'Ausweis bis 01.01.2020.pdf', 'created' => 0 ),
	array( 'name' => 'Ausweis bis 01.01.2030.pdf', 'created' => 0 ),
	array( 'name' => 'WES 12.03.2025.pdf', 'created' => 0 ),
), $now );
t( 'neueste Ausweiskopie zählt', 'ok' === $r['status'] );
$r = AKD_Docs::evaluate( array(
	array( 'name' => 'ID bis 01.01.2026.pdf', 'created' => 0 ),
	array( 'name' => 'WES 12.03.2025.pdf', 'created' => 0 ),
), $now );
t( 'Ausweis abgelaufen -> fehlt', 'fehlt' === $r['status'] && false !== strpos( $r['missing'][0], 'abgelaufen' ) );

// Ausweis ohne Datum.
$r = AKD_Docs::evaluate( array(
	array( 'name' => 'Ausweis.pdf', 'created' => $d( '01.01.2020' ) ),
	array( 'name' => 'WES 12.03.2025.pdf', 'created' => 0 ),
), $now );
t( 'Ausweis ohne Datum -> prüfen', 'pruefen' === $r['status'] );

// Nichts.
$r = AKD_Docs::evaluate( array(), $now );
t( 'nichts vorhanden -> fehlt, 2 Punkte', 'fehlt' === $r['status'] && 2 === count( $r['missing'] ) );

// Grenzfall: WES genau 2 Jahre alt am Stichtag noch gültig.
$r = AKD_Docs::evaluate( array( array( 'name' => 'Ausweis 12.2030.pdf', 'created' => 0 ), array( 'name' => 'WES 28.11.2024.pdf', 'created' => 0 ) ), $now );
t( 'WES genau 2 Jahre noch ok', 'ok' === $r['status'] );

// Dienstausweis / Feuerwaffenpass (Pascal 18.12.).
t( 'Dienstausweis kein normaler Ausweis', 'dienstausweis' === AKD_Docs::classify( '01.03.2024 Dienstausweis Hans.pdf' ) );
t( 'Polizeiausweis', 'dienstausweis' === AKD_Docs::classify( 'Polizeiausweis.jpg' ) );
t( 'Feuerwaffenpass kein Pass', 'feuerwaffenpass' === AKD_Docs::classify( '31.12.2029 Feuerwaffenpass Hans.pdf' ) );
t( 'Europäischer Waffenpass', 'feuerwaffenpass' === AKD_Docs::classify( 'Europäischer Waffenpass.pdf' ) );
$f = array( array( 'name' => 'Ausweis 12.2030.pdf', 'created' => 0 ), array( 'name' => '31.12.2029 Feuerwaffenpass Hans.pdf', 'created' => 0 ) );
t( 'EFP bei Waffe: fehlt', 'fehlt' === AKD_Docs::evaluate( $f, $now )['status'] );
t( 'EFP bei Munition: prüfen', 'pruefen' === AKD_Docs::evaluate( $f, $now, true )['status'] && 'pruefen' === AKD_Docs::evaluate( $f, $now, true )['docs']['feuerwaffenpass']['status'] );
$f[1]['name'] = '31.12.2025 Feuerwaffenpass Hans.pdf';
t( 'EFP abgelaufen: fehlt auch bei Munition', 'fehlt' === AKD_Docs::evaluate( $f, $now, true )['status'] );
t( 'Dienstausweis bei Munition: prüfen', 'pruefen' === AKD_Docs::evaluate( array( $f[0], array( 'name' => '01.03.2028 Dienstausweis.pdf', 'created' => 0 ) ), $now, true )['status'] );
t( 'Dienstausweis ohne Datum: prüfen (Julia 21.12.)', 'pruefen' === AKD_Docs::evaluate( array( $f[0], array( 'name' => 'Dienstausweis.pdf', 'created' => 0 ) ), $now, true )['status'] );
t( 'Dienstausweis abgelaufen zählt nicht', 'fehlt' === AKD_Docs::evaluate( array( $f[0], array( 'name' => '01.03.2024 Dienstausweis.pdf', 'created' => 0 ) ), $now, true )['status'] );
$dl = function ( $names ) use ( $f, $now ) { return AKD_Docs::evaluate( array_merge( array( $f[0] ), array_map( function ( $n ) { return array( 'name' => $n, 'created' => 0 ); }, $names ) ), $now, true ); };
t( 'Militärpolizei zählt nicht (Julia 21.12.)', 'fehlt' === $dl( array( 'Militärpolizei Legitimationskarte.pdf' ) )['status'] && 'fehlt' === $dl( array( 'Legitimation MP Hans.pdf' ) )['docs']['dienstausweis']['status'] );
t( 'neuer ohne Datum schlägt alten abgelaufenen (Ivo H3)', 'pruefen' === $dl( array( '15.03.2026 Dienstausweis Paula.pdf', 'Dienstausweis Paula.pdf' ) )['status'] );
t( 'gültiger datierter vor undatiertem', '31.12.2030' === gmdate( 'd.m.Y', $dl( array( 'Dienstausweis Paula.pdf', '31.12.2030 Dienstausweis Paula.pdf' ) )['docs']['dienstausweis']['until'] ) );
t( 'Dienstausweis prüfen: nichts weiteres verlangt (Ivo H5)', array() === array_values( array_filter( $dl( array( 'Dienstausweis Paula.pdf' ) )['missing'], function ( $m ) { return false !== strpos( $m, 'Waffenerwerbsschein' ); } ) ) );
t( 'Waffe mit Dienstausweis: WES weiter verlangt', 'fehlt' === AKD_Docs::evaluate( array( $f[0], array( 'name' => 'Dienstausweis.pdf', 'created' => 0 ) ), $now, false )['status'] );
t( 'Dienstausweis gültig bis: prüfen', 'pruefen' === AKD_Docs::evaluate( array( $f[0], array( 'name' => '01.03.2030 Dienstausweis.pdf', 'created' => 0 ) ), $now, true )['status'] );
t( 'WES bleibt ok neben EFP', 'ok' === AKD_Docs::evaluate( array( $f[0], array( 'name' => 'WES 01.11.2026.pdf', 'created' => 0 ), $f[1] ), $now, true )['status'] );

// 1.9.6 Julia 22.12.: drei Fälle.
$id  = array( 'name' => 'Ausweis 31.05.2031.pdf', 'created' => 0 );
$wes = array( 'name' => 'WES 01.11.2026.pdf', 'created' => 0 );
$aus = array( 'name' => '01.10.2026 Ausnahmebewilligung Sammler.pdf', 'created' => 0 );
$r = AKD_Docs::evaluate( array( $id, $wes ), $now, false, array( 'ausnahme' => true ) );
t( 'Julia 1: WES reicht nie für Sammlerwaffe', 'fehlt' === $r['status'] && preg_grep( '/Ausnahmebewilligung/', $r['missing'] ), print_r( $r['missing'], true ) );
$r = AKD_Docs::evaluate( array( $id, $wes ), $now, false, array( 'wes_post' => true ) );
t( 'Julia 2: gespeicherter WES zählt nicht für Waffe', 'fehlt' === $r['status'] && preg_grep( '/im Original/', $r['missing'] ) && ! preg_grep( '/Strafregister/', $r['missing'] ) );
$r = AKD_Docs::evaluate( array( $id, $wes ), $now, true );
t( 'Julia 2: gespeicherter WES zählt für Munition', 'ok' === $r['status'] );
$r = AKD_Docs::evaluate( array( $id, array( 'name' => 'WES 01.10.2024.pdf', 'created' => 0 ) ), $now, true );
t( 'Julia 2: WES älter als 2 Jahre zählt auch für Munition nicht', 'fehlt' === $r['status'] );
$r = AKD_Docs::evaluate( array( $id, $aus ), $now, false, array( 'ausnahme' => true ) );
t( 'Julia 3: gespeicherte Ausnahmebewilligung bei Waffe nur «prüfen»', 'pruefen' === $r['status'] && ! $r['missing'] );
$r = AKD_Docs::evaluate( array( $id, $aus ), $now, true );
t( 'Ausnahmebewilligung zählt für Munition', 'ok' === $r['status'] );
$r = AKD_Docs::evaluate( array( $id, $aus, $wes ), $now, false, array( 'ausnahme' => true, 'wes_post' => true ) );
t( 'Sammler + WES-Waffe: fehlt bis WES-Original', 'fehlt' === $r['status'] && 1 === count( $r['missing'] ) );

// 1.9.7 Julia 22.12.: Strafregister-Artikel.
$str = array( 'name' => 'Strafregisterauszug 01.11.2026.pdf', 'created' => 0 );
$r = AKD_Docs::evaluate( array( $id, $wes ), $now, false, array( 'straf' => true ) );
t( 'H12: Strafregister-Artikel mit nur WES: höchstens prüfen, Auszug verlangt', 'pruefen' === $r['status'] && preg_grep( '/Strafregisterauszug/', $r['missing'] ), print_r( $r, true ) );
$r = AKD_Docs::evaluate( array( $id, $aus ), $now, false, array( 'straf' => true ) );
t( 'H12: Strafregister-Artikel mit nur Bewilligung: prüfen', 'pruefen' === $r['status'] );
$r = AKD_Docs::evaluate( array( $id ), $now, false, array( 'straf' => true ) );
t( 'H12: Strafregister-Artikel ohne alles: fehlt', 'fehlt' === $r['status'] );
$r = AKD_Docs::evaluate( array( $id, $str, $wes ), $now, false, array( 'straf' => true ) );
t( 'H12: Strafregisterauszug max. 3 Monate: ok', 'ok' === $r['status'] && ! $r['missing'] );
$r = AKD_Docs::evaluate( array( $id, array( 'name' => 'Strafregisterauszug 01.06.2026.pdf', 'created' => 0 ) ), $now, false, array( 'straf' => true ) );
t( 'H12: alter Auszug: fehlt, «zu alt»', 'fehlt' === $r['status'] && preg_grep( '/zu alt/', $r['missing'] ) );

// 1.9.8 Julia 22.12. (H19): Repetierer + Sammlerwaffe.
$aus_new = array( 'name' => '01.10.2026 Ausnahmebewilligung.pdf', 'created' => 0 );
$aus_old = array( 'name' => '01.03.2026 Ausnahmebewilligung.pdf', 'created' => 0 );
$r = AKD_Docs::evaluate( array( $id, $aus_new ), $now, false, array( 'ausnahme' => true, 'straf_too' => true ) );
t( 'H19: Bewilligung ≤3 Monate deckt Repetierer (prüfen, nichts fehlt)', 'pruefen' === $r['status'] && ! $r['missing'], print_r( $r['missing'], true ) );
$r = AKD_Docs::evaluate( array( $id, $aus_old ), $now, false, array( 'ausnahme' => true, 'straf_too' => true ) );
t( 'H19: alte Bewilligung: Auszug fehlt', 'fehlt' === $r['status'] && preg_grep( '/Strafregisterauszug/', $r['missing'] ) );
$r = AKD_Docs::evaluate( array( $id, $aus_old, $str ), $now, false, array( 'ausnahme' => true, 'straf_too' => true ) );
t( 'H19: alte Bewilligung + Auszug: prüfen', 'pruefen' === $r['status'] && ! $r['missing'] );

// 1.9.9 (Ivo H24, H25).
$r = AKD_Docs::evaluate( array( $id, array( 'name' => 'Strafregisterauszug.pdf', 'created' => $now - 10 * 86400 ) ), $now, false, array( 'straf' => true ) );
t( 'H24: Auszug ohne Datum im Namen nur «prüfen»', 'pruefen' === $r['docs']['strafregister']['status'] && 'ok' !== $r['status'] );
$r = AKD_Docs::evaluate( array( $id, array( 'name' => 'WES 01.10.2023 gültig bis 10.01.2027.pdf', 'created' => 0 ) ), $now, true );
t( 'H25: Datum in der Zukunft zählt nicht als Ausstelldatum', $d( '01.10.2023' ) === $r['docs']['wes']['date'] && 'fehlt' === $r['docs']['wes']['status'] );

echo $fail ? "\n$fail FEHLER\n" : "\nAlle Tests ok\n";
exit( $fail ? 1 : 0 );
