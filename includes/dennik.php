<?php
defined( 'ABSPATH' ) || exit;

/** Denník jedál a ciele (každý člen rodiny má vlastné), obľúbené recepty a spoločný nákupný zoznam. Používa ich web (REST) aj konektor (MCP). */
class Rcp_Dennik {

	const JEDLA = array( 'ranajky' => 'Raňajky', 'obed' => 'Obed', 'olovrant' => 'Olovrant', 'vecera' => 'Večera' );
	const CIELE = array( 'kcal' => 2000, 'bielkoviny' => 130, 'sacharidy' => 250, 'tuky' => 67 );
	const MAKRA = array( 'bielkoviny', 'sacharidy', 'tuky' );

	/** Platný dátum RRRR-MM-DD, inak dnešok. */
	public static function datum( $v ): string {
		$v = is_scalar( $v ) ? (string) $v : '';
		return preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $v : wp_date( 'Y-m-d' );
	}

	private static function cislo( $v, float $max, int $miest = 1 ): ?float {
		if ( is_string( $v ) ) { $v = str_replace( ',', '.', trim( $v ) ); }
		return is_numeric( $v ) && $v >= 0 ? min( $max, round( (float) $v, $miest ) ) : null;
	}

	/* ---------------------------------------------------------------- ciele a obľúbené */

	public static function ciele( int $uid ): array {
		$c   = get_user_meta( $uid, 'rcp_ciele', true );
		$out = self::CIELE;
		foreach ( is_array( $c ) ? $c : array() as $k => $v ) {
			if ( isset( $out[ $k ] ) && is_numeric( $v ) && $v > 0 ) { $out[ $k ] = (int) $v; }
		}
		return $out;
	}

	public static function set_ciele( int $uid, array $in ): array {
		$c = self::ciele( $uid );
		foreach ( $c as $k => $stare ) {
			$v = self::cislo( $in[ $k ] ?? null, 'kcal' === $k ? 20000 : 2000, 0 );
			if ( null !== $v && $v > 0 ) { $c[ $k ] = (int) $v; }
		}
		update_user_meta( $uid, 'rcp_ciele', $c );
		return $c;
	}

	public static function oblubene( int $uid ): array {
		$o = get_user_meta( $uid, 'rcp_oblubene', true );
		return array_values( array_unique( array_filter( array_map( 'intval', is_array( $o ) ? $o : array() ) ) ) );
	}

	public static function set_oblubeny( int $uid, int $recept_id, bool $ano ): array {
		$o = array_diff( self::oblubene( $uid ), array( $recept_id ) );
		if ( $ano && Rcp_Recepty::get( $recept_id ) ) { $o[] = $recept_id; }
		$o = array_slice( array_values( $o ), -500 );
		update_user_meta( $uid, 'rcp_oblubene', $o );
		return $o;
	}

	/* ---------------------------------------------------------------- denník jedál */

	private static function zaznam( array $r ): array {
		return array(
			'id' => (int) $r['id'], 'datum' => $r['datum'], 'jedlo' => $r['jedlo'], 'recept_id' => (int) $r['recept_id'], 'nazov' => $r['nazov'], 'porcie' => (float) $r['porcie'],
			'kcal' => (int) $r['kcal'], 'bielkoviny' => (float) $r['bielkoviny'], 'sacharidy' => (float) $r['sacharidy'], 'tuky' => (float) $r['tuky'],
		);
	}

	/** Záznamy jedného človeka za obdobie, od najstaršieho. */
	public static function zaznamy( int $uid, string $od, string $do ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Rcp_DB::t( 'dennik' ) . ' WHERE user_id = %d AND datum >= %s AND datum <= %s ORDER BY datum, id', $uid, $od, $do ), ARRAY_A );
		return array_map( array( __CLASS__, 'zaznam' ), $rows ? $rows : array() );
	}

	public static function sucet( array $zaznamy ): array {
		$s = array( 'kcal' => 0, 'bielkoviny' => 0.0, 'sacharidy' => 0.0, 'tuky' => 0.0 );
		foreach ( $zaznamy as $z ) {
			foreach ( $s as $k => $v ) { $s[ $k ] = round( $v + $z[ $k ], 1 ); }
		}
		$s['kcal'] = (int) $s['kcal'];
		return $s;
	}

	public static function jedlo( $v ): string {
		$v = Rcp_Recepty::norm( is_scalar( $v ) ? (string) $v : '' );
		foreach ( self::JEDLA as $k => $popis ) {
			if ( $v === $k || $v === Rcp_Recepty::norm( $popis ) ) { return $k; }
		}
		return '';
	}

	/**
	 * Zapíše jedlo. S receptom sa hodnoty vypočítajú z receptu (na porciu × počet porcií), ak ich volajúci neposlal sám.
	 * Uložia sa ako hotové čísla, aby neskoršia úprava receptu nemenila minulé dni. @return array|WP_Error
	 */
	public static function pridaj( int $uid, array $in ) {
		global $wpdb;
		$jedlo = self::jedlo( $in['jedlo'] ?? '' );
		if ( '' === $jedlo ) {
			return new WP_Error( 'rcp_jedlo', 'Vyber, či ide o raňajky, obed, olovrant alebo večeru.', array( 'status' => 400 ) );
		}
		$porcie = self::cislo( $in['porcie'] ?? 1, 50, 2 );
		$porcie = $porcie ? $porcie : 1.0;
		$rid    = is_numeric( $in['recept_id'] ?? null ) ? (int) $in['recept_id'] : 0;
		$row    = array( 'user_id' => $uid, 'datum' => self::datum( $in['datum'] ?? '' ), 'jedlo' => $jedlo, 'recept_id' => 0, 'nazov' => Rcp_Recepty::text( $in['nazov'] ?? '', 200 ), 'porcie' => $porcie, 'vytvorene' => time() );
		$kcal   = self::cislo( $in['kcal'] ?? null, 20000, 0 );
		$r      = null;
		if ( $rid ) {
			$r = Rcp_Recepty::get( $rid );
			if ( ! $r || $r['zmazane'] ) {
				return new WP_Error( 'rcp_nenajdeny', 'Recept sa nenašiel.', array( 'status' => 404 ) );
			}
			$row['recept_id'] = $rid;
			$row['nazov']     = $r['nazov'];
			if ( null === $kcal && $r['kcal'] ) { $kcal = round( $r['kcal'] * $porcie ); }
		}
		if ( '' === $row['nazov'] ) {
			return new WP_Error( 'rcp_nazov', 'Napíš, čo to bolo za jedlo.', array( 'status' => 400 ) );
		}
		if ( null === $kcal ) {
			return new WP_Error( 'rcp_kcal', $r ? 'Recept nemá uvedené kalórie. Zadaj ich pre toto jedlo alebo ich doplň k receptu.' : 'Zadaj, koľko kalórií jedlo malo.', array( 'status' => 400 ) );
		}
		$row['kcal'] = (int) $kcal;
		foreach ( self::MAKRA as $k ) {
			$v = self::cislo( $in[ $k ] ?? null, 2000 );
			if ( null === $v && $r && $r[ $k ] && ! isset( $in['kcal'] ) ) { $v = round( $r[ $k ] * $porcie, 1 ); }
			$row[ $k ] = null === $v ? 0 : $v;
		}
		if ( ! $wpdb->insert( Rcp_DB::t( 'dennik' ), $row ) ) {
			return new WP_Error( 'rcp_db', 'Jedlo sa nepodarilo zapísať.', array( 'status' => 500 ) );
		}
		return self::zaznam( array( 'id' => $wpdb->insert_id ) + $row );
	}

	/** Zmazať si môže každý len vlastný záznam. */
	public static function zmaz( int $uid, int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( Rcp_DB::t( 'dennik' ), array( 'id' => $id, 'user_id' => $uid ) );
	}

	/* ---------------------------------------------------------------- nákupný zoznam (spoločný pre rodinu) */

	public static function nakup(): array {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . Rcp_DB::t( 'nakup' ) . ' ORDER BY kupene, id', ARRAY_A ) as $r ) {
			$out[] = array( 'id' => (int) $r['id'], 'nazov' => $r['nazov'], 'mnozstvo' => $r['mnozstvo'], 'recept_id' => (int) $r['recept_id'], 'kupene' => (bool) $r['kupene'] );
		}
		return $out;
	}

	/** Pridá jednu položku (nazov, mnozstvo), viac položiek (polozky) alebo všetky suroviny receptu (recept_id, porcie). @return array|WP_Error počet pridaných */
	public static function nakup_pridaj( array $in ) {
		global $wpdb;
		$nove = array();
		$rid  = is_numeric( $in['recept_id'] ?? null ) ? (int) $in['recept_id'] : 0;
		if ( $rid ) {
			$r = Rcp_Recepty::get( $rid );
			if ( ! $r || $r['zmazane'] ) {
				return new WP_Error( 'rcp_nenajdeny', 'Recept sa nenašiel.', array( 'status' => 404 ) );
			}
			$p = self::cislo( $in['porcie'] ?? null, 1000, 2 );
			$k = $p && $r['porcie'] ? $p / $r['porcie'] : 1.0;
			foreach ( $r['suroviny'] as $s ) {
				$nove[] = array( $s['nazov'], trim( Rcp_Mnozstvo::prepocitaj( $s['mnozstvo'], $k ) . ' ' . $s['jednotka'] ), $rid );
			}
		}
		$polozky = is_array( $in['polozky'] ?? null ) ? $in['polozky'] : array();
		if ( isset( $in['nazov'] ) ) { $polozky[] = array( 'nazov' => $in['nazov'], 'mnozstvo' => $in['mnozstvo'] ?? '' ); }
		foreach ( array_slice( $polozky, 0, 100 ) as $x ) {
			if ( is_string( $x ) ) { $x = array( 'nazov' => $x ); }
			if ( is_array( $x ) ) { $nove[] = array( Rcp_Recepty::text( $x['nazov'] ?? '', 200 ), Rcp_Recepty::text( $x['mnozstvo'] ?? '', 80 ), 0 ); }
		}
		$n = 0;
		if ( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Rcp_DB::t( 'nakup' ) ) + count( $nove ) > 600 ) {
			return new WP_Error( 'rcp_plny', 'Nákupný zoznam je plný. Vymaž kúpené položky.', array( 'status' => 400 ) );
		}
		foreach ( $nove as $x ) {
			if ( '' === $x[0] ) { continue; }
			$n += (int) (bool) $wpdb->insert( Rcp_DB::t( 'nakup' ), array( 'nazov' => $x[0], 'mnozstvo' => $x[1], 'recept_id' => $x[2], 'kupene' => 0, 'pridal' => get_current_user_id(), 'vytvorene' => time() ) );
		}
		return $n ? array( 'pridane' => $n ) : new WP_Error( 'rcp_prazdne', 'Nebolo čo pridať.', array( 'status' => 400 ) );
	}

	public static function nakup_kupene( int $id, bool $kupene ): bool {
		global $wpdb;
		return false !== $wpdb->update( Rcp_DB::t( 'nakup' ), array( 'kupene' => $kupene ? 1 : 0 ), array( 'id' => $id ) );
	}

	public static function nakup_zmaz( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( Rcp_DB::t( 'nakup' ), array( 'id' => $id ) );
	}

	public static function nakup_vycisti(): int {
		global $wpdb;
		return (int) $wpdb->delete( Rcp_DB::t( 'nakup' ), array( 'kupene' => 1 ) );
	}

	/** Všetko z tejto triedy do zálohy (denníky všetkých členov, ciele, obľúbené, nákup). */
	public static function zaloha(): array {
		global $wpdb;
		$ludia = array();
		foreach ( get_users( array( 'capability' => RCP_CAP, 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) {
			$ludia[] = array( 'id' => (int) $u->ID, 'meno' => $u->display_name, 'ciele' => self::ciele( (int) $u->ID ), 'oblubene' => self::oblubene( (int) $u->ID ) );
		}
		return array( 'ludia' => $ludia, 'dennik' => (array) $wpdb->get_results( 'SELECT * FROM ' . Rcp_DB::t( 'dennik' ) . ' ORDER BY datum, id', ARRAY_A ), 'nakup' => self::nakup() );
	}
}
