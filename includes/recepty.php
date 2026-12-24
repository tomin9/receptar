<?php
defined( 'ABSPATH' ) || exit;

/** Recepty, ich staršie verzie a záznamy z varenia. Používa ju web (REST) aj konektor (MCP). */
class Rcp_Recepty {

	const KATEGORIE = array( 'Polievky', 'Hlavné jedlá', 'Prílohy', 'Šaláty', 'Omáčky a nátierky', 'Raňajky a večere', 'Koláče a dezerty', 'Vianočné pečivo', 'Chlieb a pečivo', 'Zaváraniny', 'Nápoje', 'Iné' );

	/* ---------------------------------------------------------------- čistenie vstupu */

	/** Obyčajný text. Značky HTML sa neodstraňujú – pri zobrazení sa všade vypisujú ako text. */
	public static function text( $v, int $max, bool $riadky = false ): string {
		if ( ! is_scalar( $v ) ) {
			return '';
		}
		$s = wp_check_invalid_utf8( (string) $v, true );
		$s = str_replace( array( "\r\n", "\r" ), "\n", $s );
		$s = (string) preg_replace( $riadky ? '/[^\P{C}\n\t]+/u' : '/\p{C}+/u', $riadky ? '' : ' ', $s );
		return mb_substr( trim( $s ), 0, $max );
	}

	private static function cislo_alebo_null( $v, float $max ): ?float {
		if ( is_string( $v ) ) {
			$v = str_replace( ',', '.', trim( $v ) );
		}
		if ( null === $v || '' === $v || ! is_numeric( $v ) || $v <= 0 ) {
			return null;
		}
		return min( $max, round( (float) $v, 2 ) );
	}

	private static function texty( $v, int $pocet, int $max, bool $riadky = false ): array {
		$out = array();
		foreach ( is_array( $v ) ? $v : array() as $x ) {
			$x = self::text( $x, $max, $riadky );
			if ( '' !== $x ) {
				$out[] = $x;
			}
		}
		return array_slice( $out, 0, $pocet );
	}

	/** Zloží záznam receptu: polia z $in prepíšu $old, ostatné zostanú. */
	public static function clean( array $in, array $old = array() ): array {
		$d    = $old + array(
			'nazov' => '', 'kategoria' => 'Iné', 'stitky' => array(), 'od_koho' => '', 'porcie' => null, 'jednotka_porcii' => '',
			'cas_pripravy' => null, 'cas_varenia' => null, 'suroviny' => array(), 'postup' => array(), 'poznamka' => '',
			'overit' => array(), 'fotka' => 0, 'skeny' => array(),
			'kcal' => null, 'bielkoviny' => null, 'sacharidy' => null, 'tuky' => null,   // výživové hodnoty na jednu porciu
		);
		$has  = function ( $k ) use ( $in ) { return array_key_exists( $k, $in ); };

		if ( $has( 'nazov' ) ) { $d['nazov'] = self::text( $in['nazov'], 200 ); }
		if ( $has( 'kategoria' ) ) {
			$k = self::text( $in['kategoria'], 60 );
			$d['kategoria'] = 'Iné';
			foreach ( self::KATEGORIE as $x ) {
				if ( self::norm( $x ) === self::norm( $k ) ) { $d['kategoria'] = $x; }
			}
		}
		if ( $has( 'stitky' ) ) { $d['stitky'] = array_values( array_unique( self::texty( $in['stitky'], 12, 40 ) ) ); }
		if ( $has( 'od_koho' ) ) { $d['od_koho'] = self::text( $in['od_koho'], 120 ); }
		if ( $has( 'porcie' ) ) { $d['porcie'] = self::cislo_alebo_null( $in['porcie'], 1000 ); }
		if ( $has( 'jednotka_porcii' ) ) { $d['jednotka_porcii'] = self::text( $in['jednotka_porcii'], 40 ); }
		foreach ( array( 'cas_pripravy', 'cas_varenia' ) as $k ) {
			if ( $has( $k ) ) {
				$c       = self::cislo_alebo_null( $in[ $k ], 20160 );
				$d[ $k ] = null === $c ? null : (int) round( $c );
			}
		}
		if ( $has( 'suroviny' ) ) {
			$d['suroviny'] = array();
			foreach ( array_slice( is_array( $in['suroviny'] ) ? $in['suroviny'] : array(), 0, 120 ) as $s ) {
				if ( is_string( $s ) ) { $s = array( 'nazov' => $s ); }
				if ( ! is_array( $s ) ) { continue; }
				$x = array(
					'skupina'  => self::text( $s['skupina'] ?? '', 80 ),
					'mnozstvo' => self::text( $s['mnozstvo'] ?? '', 40 ),
					'jednotka' => self::text( $s['jednotka'] ?? '', 40 ),
					'nazov'    => self::text( $s['nazov'] ?? '', 200 ),
					'poznamka' => self::text( $s['poznamka'] ?? '', 200 ),
				);
				if ( '' !== $x['nazov'] ) { $d['suroviny'][] = $x; }
			}
		}
		if ( $has( 'postup' ) ) { $d['postup'] = self::texty( $in['postup'], 80, 3000, true ); }
		if ( $has( 'poznamka' ) ) { $d['poznamka'] = self::text( $in['poznamka'], 5000, true ); }
		if ( $has( 'overit' ) ) { $d['overit'] = self::texty( $in['overit'], 30, 400 ); }
		if ( $has( 'fotka' ) ) { $d['fotka'] = Rcp_Subory::exists( (int) $in['fotka'] ) ? (int) $in['fotka'] : 0; }
		if ( $has( 'skeny' ) ) {
			$ids        = array_unique( array_map( 'intval', is_array( $in['skeny'] ) ? $in['skeny'] : array() ) );
			$d['skeny'] = array_values( array_slice( array_filter( $ids, array( 'Rcp_Subory', 'exists' ) ), 0, 20 ) );
		}
		if ( $has( 'kcal' ) ) { $d['kcal'] = self::cislo_alebo_null( $in['kcal'], 10000 ); }
		foreach ( Rcp_Dennik::MAKRA as $k ) {
			if ( $has( $k ) ) { $d[ $k ] = self::cislo_alebo_null( $in[ $k ], 1000 ); }
			$d[ $k ] = null === $d[ $k ] ? null : round( (float) $d[ $k ], 1 );
		}
		$d['kcal']   = null === $d['kcal'] ? null : (int) round( (float) $d['kcal'] );
		$d['porcie'] = null === $d['porcie'] ? null : (float) $d['porcie'];
		return $d;
	}

	/* ---------------------------------------------------------------- čítanie */

	private static function row( array $r ): array {
		$d = json_decode( (string) $r['data'], true );
		return array( 'id' => (int) $r['id'] ) + self::clean( array(), is_array( $d ) ? $d : array() ) + array(
			'verzia'    => (int) $r['verzia'],
			'vytvoril'  => self::meno( (int) $r['vytvoril'] ),
			'upravil'   => self::meno( (int) $r['upravil'] ),
			'upravil_id' => (int) $r['upravil'],
			'vytvorene' => (int) $r['vytvorene'],
			'upravene'  => (int) $r['upravene'],
			'zmazane'   => (int) $r['zmazane'],
		);
	}

	public static function all( bool $kos = false ): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Rcp_DB::t( 'recepty' ) . ( $kos ? ' WHERE zmazane > 0' : ' WHERE zmazane = 0' ) . ' ORDER BY nazov', ARRAY_A );
		return array_map( array( __CLASS__, 'row' ), $rows ? $rows : array() );
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Rcp_DB::t( 'recepty' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return $r ? self::row( $r ) : null;
	}

	/** Čísla súborov použitých v receptoch (aj v tých v koši). */
	public static function used_files(): array {
		$out = array();
		foreach ( array_merge( self::all(), self::all( true ) ) as $r ) {
			foreach ( $r['skeny'] as $s ) { $out[ $s ] = true; }
			if ( $r['fotka'] ) { $out[ $r['fotka'] ] = true; }
		}
		return $out;
	}

	public static function meno( int $uid ): string {
		$u = $uid ? get_userdata( $uid ) : null;
		return $u ? (string) ( $u->first_name ? $u->first_name : $u->display_name ) : '';
	}

	public static function norm( string $s ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', mb_strtolower( remove_accents( $s ) ) ) );
	}

	/** Hľadanie bez ohľadu na diakritiku; všetky slová musia byť v recepte. */
	public static function hladaj( array $a ): array {
		$slova = array_filter( explode( ' ', self::norm( (string) ( $a['hladaj'] ?? '' ) ) ), 'strlen' );
		$kat   = self::norm( (string) ( $a['kategoria'] ?? '' ) );
		$sur   = array_filter( array_map( function ( $x ) { return is_scalar( $x ) ? self::norm( (string) $x ) : ''; }, (array) ( $a['suroviny'] ?? array() ) ), 'strlen' );
		$kto   = self::norm( (string) ( $a['od_koho'] ?? '' ) );
		$out   = array();
		foreach ( self::all() as $r ) {
			if ( '' !== $kat && self::norm( $r['kategoria'] ) !== $kat ) { continue; }
			if ( '' !== $kto && false === strpos( self::norm( $r['od_koho'] ), $kto ) ) { continue; }
			$ing = self::norm( implode( ' | ', array_column( $r['suroviny'], 'nazov' ) ) );
			foreach ( $sur as $s ) {
				if ( false === strpos( $ing, $s ) ) { continue 2; }
			}
			$meno  = self::norm( $r['nazov'] );
			$vsade = $meno . ' ' . $ing . ' ' . self::norm( $r['kategoria'] . ' ' . implode( ' ', $r['stitky'] ) . ' ' . $r['od_koho'] . ' ' . $r['poznamka'] );
			$v_mene = true;
			foreach ( $slova as $s ) {
				if ( false === strpos( $vsade, $s ) ) { continue 2; }
				if ( false === strpos( $meno, $s ) ) { $v_mene = false; }
			}
			$out[] = array( $v_mene ? 0 : 1, $r );
		}
		usort( $out, function ( $x, $y ) { return $x[0] <=> $y[0]; } );
		return array_column( $out, 1 );
	}

	/* ---------------------------------------------------------------- zápis */

	/** @return array|WP_Error */
	public static function create( array $in ) {
		global $wpdb;
		$d = self::clean( $in );
		if ( '' === $d['nazov'] ) {
			return new WP_Error( 'rcp_nazov', 'Recept potrebuje názov.', array( 'status' => 400 ) );
		}
		$now = time();
		$uid = get_current_user_id();
		$ok  = $wpdb->insert( Rcp_DB::t( 'recepty' ), array(
			'nazov' => $d['nazov'], 'data' => wp_json_encode( $d, JSON_UNESCAPED_UNICODE ), 'verzia' => 1,
			'vytvoril' => $uid, 'upravil' => $uid, 'vytvorene' => $now, 'upravene' => $now, 'zmazane' => 0,
		) );
		return $ok ? self::get( (int) $wpdb->insert_id ) : new WP_Error( 'rcp_db', 'Recept sa nepodarilo uložiť.', array( 'status' => 500 ) );
	}

	/** Upraví len poslané polia, predošlý stav odloží medzi staršie verzie. @return array|WP_Error */
	public static function update( int $id, array $in, ?int $verzia = null ) {
		global $wpdb;
		$old = self::get( $id );
		if ( ! $old || $old['zmazane'] ) {
			return new WP_Error( 'rcp_nenajdeny', 'Recept sa nenašiel.', array( 'status' => 404 ) );
		}
		if ( null !== $verzia && $verzia !== $old['verzia'] ) {
			return new WP_Error( 'rcp_zmeneny', 'Recept medzitým niekto zmenil. Otvor ho znova a úpravu zopakuj.', array( 'status' => 409 ) );
		}
		$before = self::clean( array(), array_intersect_key( $old, self::clean( array() ) ) );
		$d      = self::clean( $in, $before );
		if ( '' === $d['nazov'] ) {
			return new WP_Error( 'rcp_nazov', 'Recept potrebuje názov.', array( 'status' => 400 ) );
		}
		if ( $d === $before ) {
			return $old;
		}
		// Podmienka na verziu zaručí, že dvaja naraz si zmeny neprepíšu.
		$n = $wpdb->update(
			Rcp_DB::t( 'recepty' ),
			array( 'nazov' => $d['nazov'], 'data' => wp_json_encode( $d, JSON_UNESCAPED_UNICODE ), 'verzia' => $old['verzia'] + 1, 'upravil' => get_current_user_id(), 'upravene' => time() ),
			array( 'id' => $id, 'verzia' => $old['verzia'] )
		);
		if ( ! $n ) {
			return new WP_Error( 'rcp_zmeneny', 'Recept medzitým niekto zmenil. Otvor ho znova a úpravu zopakuj.', array( 'status' => 409 ) );
		}
		$wpdb->insert( Rcp_DB::t( 'verzie' ), array(
			'recept_id' => $id, 'verzia' => $old['verzia'], 'data' => wp_json_encode( $before, JSON_UNESCAPED_UNICODE ),
			'upravil' => $old['upravil_id'], 'upravene' => $old['upravene'],
		) );
		return self::get( $id );
	}

	public static function verzie( int $id ): array {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Rcp_DB::t( 'verzie' ) . ' WHERE recept_id = %d ORDER BY verzia DESC LIMIT 50', $id ), ARRAY_A ) as $r ) {
			$d     = json_decode( (string) $r['data'], true );
			$out[] = array( 'verzia' => (int) $r['verzia'], 'upravil' => self::meno( (int) $r['upravil'] ), 'upravene' => (int) $r['upravene'], 'data' => self::clean( array(), is_array( $d ) ? $d : array() ) );
		}
		return $out;
	}

	/** @return array|WP_Error */
	public static function restore_version( int $id, int $verzia ) {
		foreach ( self::verzie( $id ) as $v ) {
			if ( $v['verzia'] === $verzia ) { return self::update( $id, $v['data'] ); }
		}
		return new WP_Error( 'rcp_nenajdeny', 'Táto verzia sa nenašla.', array( 'status' => 404 ) );
	}

	public static function set_trashed( int $id, bool $kos ): bool {
		global $wpdb;
		return (bool) $wpdb->update( Rcp_DB::t( 'recepty' ), array( 'zmazane' => $kos ? time() : 0 ), array( 'id' => $id ) );
	}

	/** Natrvalo zmaže recept, ktorý už je v koši. Skeny sa nemažú, vrátia sa medzi neprepísané. */
	public static function destroy( int $id ): bool {
		global $wpdb;
		$r = self::get( $id );
		if ( ! $r || ! $r['zmazane'] ) { return false; }
		$wpdb->delete( Rcp_DB::t( 'varenia' ), array( 'recept_id' => $id ) );
		$wpdb->delete( Rcp_DB::t( 'verzie' ), array( 'recept_id' => $id ) );
		return (bool) $wpdb->delete( Rcp_DB::t( 'recepty' ), array( 'id' => $id ) );
	}

	/* ---------------------------------------------------------------- varenie */

	public static function varenia( int $recept_id = 0 ): array {
		global $wpdb;
		$sql  = 'SELECT * FROM ' . Rcp_DB::t( 'varenia' ) . ( $recept_id ? $wpdb->prepare( ' WHERE recept_id = %d', $recept_id ) : '' ) . ' ORDER BY datum DESC, id DESC';
		$out  = array();
		foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $r ) {
			$out[] = array(
				'id' => (int) $r['id'], 'recept_id' => (int) $r['recept_id'], 'kto' => '' !== $r['kto'] ? $r['kto'] : self::meno( (int) $r['user_id'] ),
				'datum' => $r['datum'], 'hodnotenie' => (int) $r['hodnotenie'], 'porcie' => $r['porcie'], 'poznamka' => $r['poznamka'], 'nabuduce' => $r['nabuduce'],
			);
		}
		return $out;
	}

	/** @return array|WP_Error */
	public static function add_varenie( int $recept_id, array $in ) {
		global $wpdb;
		$r = self::get( $recept_id );
		if ( ! $r || $r['zmazane'] ) {
			return new WP_Error( 'rcp_nenajdeny', 'Recept sa nenašiel.', array( 'status' => 404 ) );
		}
		$datum = (string) ( is_scalar( $in['datum'] ?? '' ) ? ( $in['datum'] ?? '' ) : '' );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $datum, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			$datum = wp_date( 'Y-m-d' );
		}
		$row = array(
			'recept_id'  => $recept_id,
			'user_id'    => get_current_user_id(),
			'kto'        => self::text( $in['kto'] ?? '', 100 ),
			'datum'      => $datum,
			'hodnotenie' => max( 0, min( 5, (int) ( is_numeric( $in['hodnotenie'] ?? null ) ? $in['hodnotenie'] : 0 ) ) ),
			'porcie'     => self::text( $in['porcie'] ?? '', 40 ),
			'poznamka'   => self::text( $in['poznamka'] ?? '', 3000, true ),
			'nabuduce'   => self::text( $in['nabuduce'] ?? '', 1000, true ),
			'vytvorene'  => time(),
		);
		if ( ! $wpdb->insert( Rcp_DB::t( 'varenia' ), $row ) ) {
			return new WP_Error( 'rcp_db', 'Záznam sa nepodarilo uložiť.', array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;
		foreach ( self::varenia( $recept_id ) as $v ) {
			if ( $v['id'] === $id ) { return $v; }
		}
		return new WP_Error( 'rcp_db', 'Záznam sa nepodarilo uložiť.', array( 'status' => 500 ) );
	}

	public static function delete_varenie( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( Rcp_DB::t( 'varenia' ), array( 'id' => $id ) );
	}
}
