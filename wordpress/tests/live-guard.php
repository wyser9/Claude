<?php
/**
 * Live-Sperre für die HTTP-Tests (Pascal 02.01.2027): Serienabrufe auf armatum.ch nur über
 * /mnt/project-files/it/live-abruf/live_abruf.py. Zeigt AK_TEST_URL auf armatum.ch (auch www./Subdomain) und ist
 * AK_LIVE_OK nicht «1» (nur nach Svens Freigabe), bricht der Test mit Exit-Code 2 ab, bevor er etwas abruft.
 */
function ak_ist_live( $url ) {
	$host = strtolower( rtrim( (string) parse_url( trim( (string) $url ), PHP_URL_HOST ), '.' ) );
	return 'armatum.ch' === $host || '.armatum.ch' === substr( $host, -11 );
}
function ak_live_guard( $url ) {
	if ( ak_ist_live( $url ) && '1' !== getenv( 'AK_LIVE_OK' ) ) {
		fwrite( STDERR, "ABBRUCH: AK_TEST_URL zeigt auf armatum.ch ($url). Serienabrufe nur über live_abruf.py, Ausnahme nur mit AK_LIVE_OK=1 nach Svens Freigabe.\n" );
		exit( 2 );
	}
}
