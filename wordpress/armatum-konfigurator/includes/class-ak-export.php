<?php
/**
 * Ab 1.0.28 (Viktor 02.01.2027, Sven: kein externes Skript mit Passwort): Nacht-Export der Konfigurator-Daten.
 *
 * WP-Cron-Ereignis ak_nacht_export um 04:15 Ortszeit (über den bestehenden Host-Cron, wp-cron.php). Der Lauf geht in
 * Etappen (ak_nacht_export_etappe) mit Zeit- und Speicherbremse wie das Vorrechnen (WARM_STAGE_SECONDS,
 * MEM_HARD, Pause warm_pause()) und schreibt eine Datei in wp-content/uploads/ak-export/ (.htaccess «Require all
 * denied», index.php, zufälliger Name, gzip). Die letzten KEEP Dateien bleiben.
 *
 * Datei: gzip, eine JSON-Zeile je Eintrag («JSON Lines»):
 *   {"typ":"kopf", "stand", "plugin", "cache_ver", "zaehlung", "zeilen"}   erste Zeile
 *   {"typ":"produkt", ... wie /ak/v1/products (AK_Rest::status), "ak": {alle _ak-Felder}}
 *   {"typ":"konfig", "id", "sku", "ifs", "outs", "slots", "bild", "mmPerPx", "plattform", "kaliber_mm"}   je Waffe
 *   {"typ":"merker", "id", "v", "e"}   Optionen ak_emp_last_<id> («Auswahl leer»)
 * Die Zählung steht im Kopf und in der Option ak_export_aktuell (kommt als Letztes, die Datei wird dafür neu gepackt).
 *
 * Lesen: GET /ak/v1/export (manage_woocommerce), siehe AK_Rest::export(). Die Route rechnet nichts neu.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AK_Export {

	const HOOK       = 'ak_nacht_export';
	const HOOK_STAGE = 'ak_nacht_export_etappe';
	const STATE      = 'ak_export_state';   // laufender Export (nicht autoload)
	const CURRENT    = 'ak_export_aktuell'; // fertige Datei und Zählung (nicht autoload)
	const LOCK       = 'ak_lock_export';
	const LOCK_TTL   = 120;
	const DIR        = 'ak-export';
	const KEEP       = 3;
	const HOUR       = 4;
	const MINUTE     = 15;
	const CHUNK      = 50;          // Produkte je Schritt (Beiträge und Felder gesammelt laden)
	const MAX_AGE    = 21600;       // ein Lauf älter als 6 h gilt als abgebrochen und beginnt neu
	const STATUSES   = array( 'publish', 'draft', 'private', 'pending' ); // wie /ak/v1/products

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'start' ) );
		add_action( self::HOOK_STAGE, array( __CLASS__, 'stage' ) );
		add_action( 'init', array( __CLASS__, 'ensure_schedule' ) );
	}

	/** Nächstes 04:15 Ortszeit (Einstellung Zeitzone der Website) als Unix-Zeit. */
	public static function next_run( $now = null ) {
		$tz  = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'Europe/Zurich' );
		$now = null === $now ? time() : (int) $now;
		$d   = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( self::HOUR, self::MINUTE, 0 );
		if ( $d->getTimestamp() <= $now ) {
			$d = $d->modify( '+1 day' )->setTime( self::HOUR, self::MINUTE, 0 );
		}
		return $d->getTimestamp();
	}

	/**
	 * Einzelnes Ereignis für das nächste 04:15 planen (statt «daily»: bleibt über die Zeitumstellung bei 04:15).
	 * Nur im Admin, im Cron und in der Kommandozeile (wp_next_scheduled liest die geladene Option cron).
	 */
	public static function ensure_schedule() {
		$ctx = ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || is_admin() || ( defined( 'WP_CLI' ) && WP_CLI );
		if ( $ctx && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( self::next_run(), self::HOOK );
		}
	}

	/** Ereignis 04:15: nächsten Termin planen, Lauf beginnen (oder einen laufenden fortsetzen). */
	public static function start() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( self::next_run( time() + 60 ), self::HOOK );
		$st = get_option( self::STATE );
		if ( ! is_array( $st ) || time() - (int) $st['start'] > self::MAX_AGE ) {
			self::begin();
		}
		self::stage();
	}

	/** Neuen Lauf anlegen (Zieldatei .part, Zähler leer). */
	public static function begin() {
		$old = get_option( self::STATE );
		if ( is_array( $old ) && ! empty( $old['part'] ) && file_exists( $old['part'] ) ) {
			wp_delete_file( $old['part'] );
		}
		$dir = self::dir();
		if ( ! $dir ) {
			AK_Data::log( 'Nacht-Export: Ordner ' . self::DIR . ' nicht schreibbar.' );
			return false;
		}
		$name = 'konfig-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 20, false, false );
		$st   = array(
			'start'   => time(),
			'name'    => $name,
			'part'    => $dir . $name . '.part',
			'phase'   => 'produkte',
			'after'   => 0,
			'zeilen'  => array( 'produkt' => 0, 'konfig' => 0, 'merker' => 0 ),
			'rollen'  => array(),
			'waffen'  => array(), // id => array( status, ready ) für die Gründe
			'etappen' => 0,
			'peak_mb' => 0,
		);
		file_put_contents( $st['part'], '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		update_option( self::STATE, $st, false );
		return true;
	}

	/** Etappenlänge in Sekunden (wie das Vorrechnen), Filter ak_export_etappe_sekunden (Tests). */
	public static function stage_seconds() {
		return max( 0, (int) apply_filters( 'ak_export_etappe_sekunden', AK_Data::WARM_STAGE_SECONDS ) );
	}

	/** Eine Etappe. Rückgabe: 'fertig', 'weiter' (nächste Etappe geplant), 'besetzt' oder 'kein_lauf'. */
	public static function stage( $schedule = true ) {
		$st = get_option( self::STATE );
		if ( ! is_array( $st ) ) {
			return 'kein_lauf';
		}
		// Nicht gleichzeitig mit dem Vorrechnen (beide gross) und nicht doppelt.
		if ( get_option( AK_Data::WARM_LOCK ) || ! AK_Data::try_lock( self::LOCK, self::LOCK_TTL ) ) {
			if ( $schedule ) {
				wp_schedule_single_event( time() + AK_Data::warm_pause(), self::HOOK_STAGE );
			}
			return 'besetzt';
		}
		$t0  = microtime( true );
		$out = 'weiter';
		AK_Data::bulk( true );
		try {
			++$st['etappen'];
			$fh = fopen( $st['part'], 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! $fh ) {
				throw new RuntimeException( 'Datei nicht schreibbar' );
			}
			while ( true ) {
				if ( 'produkte' === $st['phase'] ) {
					$ids = self::next_ids( (int) $st['after'] );
					if ( ! $ids ) {
						$st['phase'] = 'merker';
					} else {
						self::write_products( $fh, $ids, $st );
						$st['after'] = (int) end( $ids );
					}
				} elseif ( 'merker' === $st['phase'] ) {
					self::write_marks( $fh, $st );
					$st['phase'] = 'zaehlung';
				} else {
					fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					$fh  = null;
					$out = self::finish( $st ) ? 'fertig' : 'fehler';
					break;
				}
				self::tidy();
				$st['peak_mb'] = max( $st['peak_mb'], AK_Data::peak_mb() );
				if ( microtime( true ) - $t0 > self::stage_seconds() || AK_Data::memory_high( AK_Data::MEM_HARD ) ) {
					break;
				}
			}
			if ( $fh ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		} catch ( Throwable $e ) {
			AK_Data::log( 'Nacht-Export: Abbruch ' . $e->getMessage() );
			$out = 'fehler';
		} finally {
			AK_Data::bulk( false );
			AK_Data::release_lock( self::LOCK );
		}
		if ( 'fertig' === $out || 'fehler' === $out ) {
			if ( 'fehler' === $out && ! empty( $st['part'] ) && file_exists( $st['part'] ) ) {
				wp_delete_file( $st['part'] );
			}
			delete_option( self::STATE );
			AK_Data::log( 'Nacht-Export: ' . $out . ', ' . (int) $st['etappen'] . ' Etappen, Peak ' . $st['peak_mb'] . ' MB' );
			return $out;
		}
		update_option( self::STATE, $st, false );
		if ( $schedule ) {
			wp_schedule_single_event( time() + AK_Data::warm_pause(), self::HOOK_STAGE );
		}
		return 'weiter';
	}

	/** Ganzen Export sofort (WP-CLI, Tests): Etappen ohne Pause hintereinander. */
	public static function run_now( $max_stages = 1000 ) {
		self::begin();
		$n = 0;
		do {
			$r = self::stage( false );
		} while ( 'weiter' === $r && ++$n < $max_stages );
		return $r;
	}

	/** Nächste Produkte mit Rolle nach ID (Cursor statt Liste im Speicher). */
	private static function next_ids( $after ) {
		global $wpdb;
		$in = "'" . implode( "','", array_map( 'esc_sql', self::STATUSES ) ) . "'";
		return array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_ak_role' AND m.meta_value <> '' WHERE p.post_type = 'product' AND p.post_status IN ($in) AND p.ID > %d GROUP BY p.ID ORDER BY p.ID ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$after,
					self::CHUNK
				)
			)
		);
	}

	/** Produkte schreiben: Zeile «produkt» (Status wie /ak/v1/products plus alle _ak-Felder), bei Waffen «konfig». */
	private static function write_products( $fh, $ids, &$st ) {
		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $ids, true, true );
		}
		foreach ( $ids as $id ) {
			$row = AK_Rest::status( $id );
			$ak  = array();
			foreach ( (array) get_post_meta( $id ) as $k => $v ) {
				if ( 0 === strpos( (string) $k, '_ak_' ) ) {
					$ak[ substr( $k, 4 ) ] = maybe_unserialize( $v[0] );
				}
			}
			ksort( $ak );
			$row['ak'] = $ak;
			$role      = (string) $row['role'];
			if ( ! isset( $st['rollen'][ $role ] ) ) {
				$st['rollen'][ $role ] = array( 'gesamt' => 0, 'eingemessen' => 0, 'geprueft' => 0, 'warnung' => 0 );
			}
			++$st['rollen'][ $role ]['gesamt'];
			$st['rollen'][ $role ]['eingemessen'] += $row['ready'] ? 1 : 0;
			$st['rollen'][ $role ]['geprueft']    += '' !== $row['checked'] ? 1 : 0;
			$st['rollen'][ $role ]['warnung']     += $row['warn'] ? 1 : 0;
			self::line( $fh, array( 'typ' => 'produkt' ) + $row );
			++$st['zeilen']['produkt'];
			if ( 'waffe' === $role ) {
				$st['waffen'][ $id ] = array( (string) $row['status'], $row['ready'] ? 1 : 0 );
				self::line(
					$fh,
					array(
						'typ'        => 'konfig',
						'id'         => $id,
						'sku'        => $row['sku'],
						'ifs'        => $row['ifs'],
						'outs'       => $row['outs'],
						'slots'      => $row['slots'],
						'bild'       => isset( $row['points']['img'] ) ? $row['points']['img'] : null,
						'image_id'   => $row['image_id'],
						'mmPerPx'    => $row['mmPerPx'],
						'plattform'  => $row['plattform'],
						'kaliber_mm' => $row['kaliber_mm'],
						'waffenart'  => $row['waffenart'],
					)
				);
				++$st['zeilen']['konfig'];
			}
			unset( $row, $ak );
		}
	}

	/** Merker «Auswahl leer» (ak_emp_last_<id>) mit einer Abfrage. */
	private static function write_marks( $fh, &$st ) {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like( AK_Data::EMPTY_MARK ) . '%' )
		);
		$len = strlen( AK_Data::EMPTY_MARK );
		foreach ( (array) $rows as $r ) {
			$m = maybe_unserialize( $r->option_value );
			self::line(
				$fh,
				array(
					'typ' => 'merker',
					'id'  => (int) substr( $r->option_name, $len ),
					'v'   => is_array( $m ) && isset( $m['v'] ) ? (int) $m['v'] : null,
					'e'   => is_array( $m ) && isset( $m['e'] ) ? (int) $m['e'] : null,
				)
			);
			++$st['zeilen']['merker'];
		}
	}

	/**
	 * Zählung. sichtbar = AK_Frontend::picker_ids() (genau die Regel der Waffenauswahl, data-anzahl), als Besucher
	 * gerechnet (Cron hat keinen Benutzer; sonst würden Entwürfe mitzählen).
	 */
	public static function count( $st ) {
		$user = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
		wp_set_current_user( 0 );
		$weg     = array();
		$missing = array();
		$visible = AK_Frontend::picker_ids( 0, $missing, $weg );
		wp_set_current_user( $user );
		$gruende = array(
			'nicht_veroeffentlicht' => 0,
			'nicht_eingemessen'     => 0,
			'nicht_lieferbar'       => 0,
			'nicht_kaufbar'         => 0,
			'keine_optionen'        => 0,
		);
		$liste   = array();
		$vis     = array_flip( array_map( 'intval', $visible ) );
		foreach ( $st['waffen'] as $id => $w ) {
			if ( isset( $vis[ $id ] ) ) {
				continue;
			}
			if ( isset( $weg[ $id ] ) ) {
				$g = $weg[ $id ];
			} elseif ( 'publish' !== $w[0] ) {
				$g = 'nicht_veroeffentlicht';
			} else {
				$g = 'nicht_eingemessen';
			}
			$gruende[ $g ] = isset( $gruende[ $g ] ) ? $gruende[ $g ] + 1 : 1;
			$liste[]       = array( 'id' => (int) $id, 'sku' => (string) get_post_meta( $id, '_sku', true ), 'name' => get_the_title( $id ), 'grund' => $g );
		}
		usort(
			$liste,
			function ( $a, $b ) {
				return strcmp( $a['grund'] . $a['sku'] . $a['name'], $b['grund'] . $b['sku'] . $b['name'] );
			}
		);
		$rollen = $st['rollen'];
		ksort( $rollen );
		return array(
			'produkte'    => array_sum( array_column( $rollen, 'gesamt' ) ),
			'eingemessen' => array_sum( array_column( $rollen, 'eingemessen' ) ),
			'je_rolle'    => $rollen,
			'waffen'      => array(
				'gesamt'               => count( $st['waffen'] ),
				'eingemessen'          => isset( $rollen['waffe'] ) ? $rollen['waffe']['eingemessen'] : 0,
				'sichtbar'             => count( $visible ),
				'ausgeblendet'         => count( $liste ),
				'ausgeblendet_gruende' => $gruende,
				'ohne_merker'          => count( $missing ),
			),
			'ausgeblendet_liste' => $liste,
		);
	}

	/** Zählung, Kopf vorn, gzip (zeilenweise, ohne die Datei in den Speicher zu laden), Aufräumen. */
	private static function finish( $st ) {
		$z    = self::count( $st );
		$head = array(
			'typ'       => 'kopf',
			'stand'     => wp_date( 'c' ),
			'plugin'    => defined( 'AK_VERSION' ) ? AK_VERSION : '',
			'cache_ver' => AK_Data::cache_version(),
			'zeilen'    => $st['zeilen'],
			'zaehlung'  => $z,
		);
		$file = dirname( $st['part'] ) . '/' . $st['name'] . '.jsonl.gz';
		$in   = fopen( $st['part'], 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$gz   = gzopen( $file . '.tmp', 'wb6' );
		if ( ! $in || ! $gz ) {
			return false;
		}
		gzwrite( $gz, wp_json_encode( $head, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
		$raw = 0;
		while ( ! feof( $in ) ) {
			$buf = fread( $in, 262144 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( false === $buf ) {
				break;
			}
			$raw += strlen( $buf );
			gzwrite( $gz, $buf );
		}
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		gzclose( $gz );
		rename( $file . '.tmp', $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $st['part'] );
		$cur = array(
			'datei'    => basename( $file ),
			'stand'    => $head['stand'],
			'bytes'    => (int) filesize( $file ),
			'roh'      => $raw,
			'zeilen'   => $st['zeilen'],
			'etappen'  => (int) $st['etappen'],
			'dauer_s'  => time() - (int) $st['start'],
			'peak_mb'  => max( $st['peak_mb'], AK_Data::peak_mb() ),
			'zaehlung' => $z,
		);
		update_option( self::CURRENT, $cur, false );
		self::prune();
		return true;
	}

	/** Nur die letzten KEEP Dateien behalten, liegengebliebene .part älter als MAX_AGE löschen. */
	public static function prune() {
		$dir = self::dir();
		if ( ! $dir ) {
			return;
		}
		$files = glob( $dir . 'konfig-*.jsonl.gz' );
		usort(
			$files,
			function ( $a, $b ) {
				return strcmp( basename( $b ), basename( $a ) ); // Name beginnt mit Datum und Zeit (UTC)
			}
		);
		$cur = get_option( self::CURRENT );
		$cur = is_array( $cur ) ? $cur['datei'] : '';
		$n   = 0;
		foreach ( $files as $f ) {
			if ( ++$n > self::KEEP && basename( $f ) !== $cur ) {
				wp_delete_file( $f );
			}
		}
		$st = get_option( self::STATE );
		foreach ( (array) glob( $dir . 'konfig-*.part' ) as $f ) {
			if ( ( ! is_array( $st ) || $st['part'] !== $f ) && time() - filemtime( $f ) > self::MAX_AGE ) {
				wp_delete_file( $f );
			}
		}
	}

	/** Ordner mit .htaccess und index.php (anlegen, falls nötig). Rückgabe Pfad mit / am Ende oder ''. */
	public static function dir() {
		$up = wp_upload_dir( null, false );
		if ( empty( $up['basedir'] ) ) {
			return '';
		}
		$dir = trailingslashit( $up['basedir'] ) . self::DIR . '/';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! file_exists( $dir . '.htaccess' ) ) {
			file_put_contents( $dir . '.htaccess', "Require all denied\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return is_writable( $dir ) ? $dir : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Pfad der aktuellen Datei oder ''. */
	public static function current_file() {
		$cur = get_option( self::CURRENT );
		if ( ! is_array( $cur ) || empty( $cur['datei'] ) || ! preg_match( '/^konfig-[0-9-]+-[A-Za-z0-9]{20}\.jsonl\.gz$/', $cur['datei'] ) ) {
			return '';
		}
		$f = self::dir() . $cur['datei'];
		return file_exists( $f ) ? $f : '';
	}

	/**
	 * Zeilen der aktuellen Datei lesen (zeilenweise aus dem gzip, nichts neu rechnen).
	 *
	 * @param string $typ    '' = alle Einträge ausser dem Kopf, sonst produkt|konfig|merker.
	 * @param int    $offset Anzahl zu überspringender Zeilen (nach Filter).
	 * @param int    $limit  höchstens so viele Zeilen (0 = alle).
	 * @return array|null array( kopf, zeilen ) oder null ohne Datei.
	 */
	public static function read( $typ = '', $offset = 0, $limit = 0 ) {
		$f = self::current_file();
		if ( ! $f ) {
			return null;
		}
		$gz = gzopen( $f, 'rb' );
		if ( ! $gz ) {
			return null;
		}
		$head  = json_decode( (string) gzgets( $gz ), true );
		$rows  = array();
		$i     = 0;
		$needle = '' === $typ ? '' : '{"typ":"' . $typ . '"';
		while ( ! gzeof( $gz ) ) {
			$l = gzgets( $gz );
			if ( false === $l || '' === trim( $l ) ) {
				continue;
			}
			if ( '' !== $needle && 0 !== strpos( $l, $needle ) ) {
				continue;
			}
			if ( $i++ < $offset ) {
				continue;
			}
			$rows[] = json_decode( $l, true );
			if ( $limit && count( $rows ) >= $limit ) {
				break;
			}
		}
		gzclose( $gz );
		return array( $head, $rows );
	}

	/** Eine JSON-Zeile schreiben. */
	private static function line( $fh, $row ) {
		fwrite( $fh, wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Speicher der Anfrage nach jedem Schritt freigeben (Objektcache-Kopien, eigene Merker). */
	private static function tidy() {
		if ( ! AK_Data::free_memory() && function_exists( 'wp_using_ext_object_cache' ) && ! wp_using_ext_object_cache() ) {
			wp_cache_flush(); // ohne externen Objektcache nur der Speicher dieser Anfrage
		}
		global $wpdb;
		if ( is_object( $wpdb ) && method_exists( $wpdb, 'flush' ) ) {
			$wpdb->flush();
		}
		AK_Data::return_memory();
	}
}
