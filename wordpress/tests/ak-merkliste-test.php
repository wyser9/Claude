<?php
/**
 * CLI-Tests für AK_Merkliste (ab 1.0.15): Blocksy-Listenformat lesen und zusammenführen.
 * Aufruf: php wordpress/tests/ak-merkliste-test.php
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../armatum-konfigurator/includes/class-ak-merkliste.php';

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

// Formate, die Blocksy speichert oder früher gespeichert hat.
check( 'v2 Array', AK_Merkliste::normalize( array( 'v' => 2, 'items' => array( array( 'id' => 5 ), array( 'id' => 7 ) ) ) ), array( array( 'id' => 5 ), array( 'id' => 7 ) ) );
check( 'v2 JSON (Cookie)', AK_Merkliste::normalize( '{"v":2,"items":[{"id":5}]}' ), array( array( 'id' => 5 ) ) );
check( 'alt: nur IDs', AK_Merkliste::normalize( '[5,"7"]' ), array( array( 'id' => 5 ), array( 'id' => 7 ) ) );
check( 'leer', AK_Merkliste::normalize( '' ), array() );
check( 'kaputt', AK_Merkliste::normalize( '{nicht json' ), array() );
check( 'Zusatzfelder bleiben', AK_Merkliste::normalize( array( 'items' => array( array( 'id' => 5, 'attributes' => array( 'a' => 'b' ) ), array( 'id' => 0 ) ) ) ), array( array( 'id' => 5, 'attributes' => array( 'a' => 'b' ) ) ) );

// Zusammenführen: neue vorne, keine Doppelten.
list( $items, $added ) = AK_Merkliste::merge( array( array( 'id' => 5 ) ), array( 7, 5, 9, 7 ) );
check( 'merge Liste', $items, array( array( 'id' => 7 ), array( 'id' => 9 ), array( 'id' => 5 ) ) );
check( 'merge Anzahl', $added, 2 );
list( $items, $added ) = AK_Merkliste::merge( array( array( 'id' => 5 ) ), array( 5 ) );
check( 'schon drauf', $added, 0 );

echo ( $fail ? "$fail von $n Prüfungen fehlgeschlagen\n" : "Alle $n Prüfungen ok\n" );
exit( $fail ? 1 : 0 );
