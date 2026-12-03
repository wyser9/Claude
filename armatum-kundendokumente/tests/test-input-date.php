<?php
// Aufruf: php tests/test-input-date.php  (ohne WordPress) – Datumsfelder im Upload-Formular (1.8.1)
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
class AKD_Check { const META_BIRTH = 'b'; const META_BIRTH_SENT = 'bs'; }
require __DIR__ . '/../includes/class-akd-docs.php';
require __DIR__ . '/../includes/class-akd-upload.php';
$fail = 0;
function t( $l, $c, $x = '' ) { global $fail; if ( ! $c ) { $fail++; echo "FAIL $l $x\n"; } else { echo "ok   $l\n"; } }
$f = function ( $s, $b = false ) { $t = AKD_Upload::input_date( $s, $b ); return $t ? gmdate( 'd.m.Y', $t ) : ''; };
foreach ( array( '15.03.1975', '15.3.1975', '15/03/1975', '15-03-1975', '15. 03. 1975', '15,03,1975', '1975-03-15', '15031975', ' 15.03.1975 ', '15.03.75', '150375' ) as $in ) {
	t( "Geburtsdatum «{$in}»", '15.03.1975' === $f( $in, true ), $f( $in, true ) );
}
t( 'Geburtsdatum 1948', '01.02.1948' === $f( '01.02.1948', true ) );
t( 'Geburtsdatum 03.04.05 = 2005', '03.04.2005' === $f( '03.04.05', true ) );
foreach ( array( '31.05.2031', '31.5.2031', '31/05/2031', '31052031', '31.05.31', '2031-05-31', '31. 05. 2031' ) as $in ) {
	t( "Ablaufdatum «{$in}»", '31.05.2031' === $f( $in ), $f( $in ) );
}
t( 'Unsinn', '' === $f( 'abc' ) && '' === $f( '' ) && '' === $f( '31.02.2030' ) && '' === $f( '1975', true ) );
echo $fail ? "\n$fail FEHLER\n" : "\nAlle Tests ok\n";
exit( $fail ? 1 : 0 );
