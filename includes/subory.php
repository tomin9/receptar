<?php
defined( 'ABSPATH' ) || exit;

/**
 * Skeny a fotky. Ukladajú sa ako JPEG do uploads/receptar pod náhodným menom, priečinok je pre web zavretý
 * a obrázok vydá len plugin prihlásenému členovi rodiny (adresa /recepty/subor/<id>).
 */
class Rcp_Subory {

	const MAX_BYTES = 25 * MB_IN_BYTES;
	const VELKOSTI  = array( 'nahlad' => 480, 'claude' => 1568 );   // najdlhšia strana v px

	private static $ids = null;

	public static function dir(): string {
		$u = wp_upload_dir( null, false );
		return trailingslashit( $u['basedir'] ) . 'receptar';
	}

	public static function ensure_dir(): bool {
		$d = self::dir();
		if ( ! wp_mkdir_p( $d ) ) { return false; }
		if ( ! file_exists( $d . '/.htaccess' ) ) {
			file_put_contents( $d . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		}
		if ( ! file_exists( $d . '/index.php' ) ) { file_put_contents( $d . '/index.php', "<?php\n" ); }
		return true;
	}

	private static function row( array $r ): array {
		return array( 'id' => (int) $r['id'], 'typ' => $r['typ'], 'nazov' => $r['nazov'], 'sirka' => (int) $r['sirka'], 'vyska' => (int) $r['vyska'], 'vytvorene' => (int) $r['vytvorene'], 'kto' => Rcp_Recepty::meno( (int) $r['vytvoril'] ) );
	}

	public static function exists( $id ): bool {
		global $wpdb;
		if ( null === self::$ids ) {
			self::$ids = array_flip( array_map( 'intval', (array) $wpdb->get_col( 'SELECT id FROM ' . Rcp_DB::t( 'subory' ) ) ) );
		}
		return isset( self::$ids[ (int) $id ] );
	}

	/** Skeny, ktoré ešte nie sú pri žiadnom recepte. */
	public static function neprepisane(): array {
		global $wpdb;
		$used = Rcp_Recepty::used_files();
		$out  = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . Rcp_DB::t( 'subory' ) . " WHERE typ = 'sken' ORDER BY id", ARRAY_A ) as $r ) {
			if ( ! isset( $used[ (int) $r['id'] ] ) ) { $out[] = self::row( $r ); }
		}
		return $out;
	}

	private static function record( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Rcp_DB::t( 'subory' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return $r ? $r : null;
	}

	/** Prijme nahraný obrázok, prekóduje ho na JPEG (tým zmiznú aj údaje o polohe) a uloží. @return array|WP_Error */
	public static function upload( array $file, string $typ, string $nazov ) {
		global $wpdb;
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$velky = in_array( (int) ( $file['error'] ?? 0 ), array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true );
			return new WP_Error( 'rcp_subor', $velky ? 'Súbor je pre tento server priveľký.' : 'Súbor sa nepodarilo nahrať.', array( 'status' => 400 ) );
		}
		if ( filesize( $file['tmp_name'] ) > self::MAX_BYTES ) {
			return new WP_Error( 'rcp_subor', 'Súbor je väčší ako 25 MB.', array( 'status' => 400 ) );
		}
		$i = @getimagesize( $file['tmp_name'] );
		if ( ! $i || ! in_array( $i[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) || $i[0] * $i[1] > 60000000 ) {
			return new WP_Error( 'rcp_subor', 'Toto nie je obrázok, ktorý viem uložiť (JPG, PNG alebo WebP).', array( 'status' => 400 ) );
		}
		if ( ! self::ensure_dir() ) {
			return new WP_Error( 'rcp_subor', 'Na serveri sa nedá vytvoriť priečinok na obrázky.', array( 'status' => 500 ) );
		}
		wp_raise_memory_limit( 'image' );
		$kluc = bin2hex( random_bytes( 16 ) );
		$out  = self::resize( $file['tmp_name'], self::dir() . '/' . $kluc . '.jpg', 2600, 86 );
		if ( is_wp_error( $out ) ) { return $out; }
		$ok = $wpdb->insert( Rcp_DB::t( 'subory' ), array(
			'kluc' => $kluc, 'typ' => 'fotka' === $typ ? 'fotka' : 'sken', 'nazov' => Rcp_Recepty::text( $nazov, 200 ),
			'sirka' => $out[0], 'vyska' => $out[1], 'vytvoril' => get_current_user_id(), 'vytvorene' => time(),
		) );
		if ( ! $ok ) {
			wp_delete_file( self::dir() . '/' . $kluc . '.jpg' );
			return new WP_Error( 'rcp_db', 'Obrázok sa nepodarilo zapísať.', array( 'status' => 500 ) );
		}
		self::$ids = null;
		return self::row( self::record( (int) $wpdb->insert_id ) );
	}

	/** @return array|WP_Error [šírka, výška] */
	private static function resize( string $src, string $dst, int $max, int $q ) {
		$e = wp_get_image_editor( $src );
		if ( is_wp_error( $e ) ) { return new WP_Error( 'rcp_subor', 'Server nevie spracovať tento obrázok.', array( 'status' => 500 ) ); }
		if ( method_exists( $e, 'maybe_exif_rotate' ) ) { $e->maybe_exif_rotate(); }
		$s = $e->get_size();
		if ( max( $s['width'], $s['height'] ) > $max ) {
			$r = $e->resize( $max, $max, false );
			if ( is_wp_error( $r ) ) { return $r; }
		}
		$e->set_quality( $q );
		$f = $e->save( $dst, 'image/jpeg' );
		if ( is_wp_error( $f ) ) { return new WP_Error( 'rcp_subor', 'Obrázok sa nepodarilo uložiť na server.', array( 'status' => 500 ) ); }
		if ( $f['path'] !== $dst ) { rename( $f['path'], $dst ); }
		return array( (int) $f['width'], (int) $f['height'] );
	}

	/** Cesta k súboru v danej veľkosti; zmenšeniny sa vyrobia pri prvom použití. */
	public static function path( int $id, string $velkost = '' ): ?string {
		$r = self::record( $id );
		if ( ! $r ) { return null; }
		$orig = self::dir() . '/' . $r['kluc'] . '.jpg';
		if ( ! is_readable( $orig ) ) { return null; }
		if ( ! isset( self::VELKOSTI[ $velkost ] ) ) { return $orig; }
		$p = self::dir() . '/' . $r['kluc'] . '-' . $velkost . '.jpg';
		if ( ! is_readable( $p ) ) {
			wp_raise_memory_limit( 'image' );
			$q = 'claude' === $velkost ? 80 : 74;
			do {   // obrázok pre Claude musí zostať pod limitom odpovede konektora (1 MB aj s kódovaním)
				if ( is_wp_error( self::resize( $orig, $p, self::VELKOSTI[ $velkost ], $q ) ) ) { return $orig; }
				clearstatcache( true, $p );
				$q -= 15;
			} while ( 'claude' === $velkost && filesize( $p ) > 640000 && $q > 20 );
		}
		return $p;
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		$r = self::record( $id );
		if ( ! $r ) { return false; }
		foreach ( array_merge( array( '' ), array_keys( self::VELKOSTI ) ) as $v ) {
			$p = self::dir() . '/' . $r['kluc'] . ( $v ? '-' . $v : '' ) . '.jpg';
			if ( file_exists( $p ) ) { wp_delete_file( $p ); }
		}
		self::$ids = null;
		return (bool) $wpdb->delete( Rcp_DB::t( 'subory' ), array( 'id' => $id ) );
	}

	/** Raz denne odstráni fotky jedál, ktoré nikto nepriradil k receptu (napr. zrušená úprava). Skenov sa nedotýka. */
	public static function cleanup(): void {
		global $wpdb;
		$used = Rcp_Recepty::used_files();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Rcp_DB::t( 'subory' ) . " WHERE typ = 'fotka' AND vytvorene < %d", time() - 7 * DAY_IN_SECONDS ) ) as $id ) {
			if ( ! isset( $used[ (int) $id ] ) ) { self::delete( (int) $id ); }
		}
	}
}
