<?php
defined( 'ABSPATH' ) || exit;

/**
 * Prihlásenie konektora v Claude alebo ChatGPT (OAuth 2.1, PKCE S256, dynamická registrácia). Človek sa prihlási svojím účtom
 * vo WordPresse a klikne „Povoliť“. V databáze sú len odtlačky tokenov.
 *
 *   /recepty-oauth/.well-known/…            opis servera (aj na koreňových adresách s cestou, kde ich Claude hľadá)
 *   /recepty-oauth/register|authorize|token|revoke
 */
class Rcp_OAuth {

	const ACCESS_TTL  = HOUR_IN_SECONDS;
	const REFRESH_TTL = 180 * DAY_IN_SECONDS;
	const CODE_TTL    = 10 * MINUTE_IN_SECONDS;
	const SCOPE       = 'recepty';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'route' ), 0 );
	}

	public static function issuer(): string { return home_url( '/recepty-oauth' ); }
	public static function mcp_url(): string { return rest_url( RCP_NS . '/mcp' ); }

	/* ---------------------------------------------------------------- úložisko */

	private static function hash( string $typ, string $token ): string {
		return hash_hmac( 'sha256', $typ . '|' . $token, wp_salt( 'auth' ) . '|receptar' );
	}
	private static function random(): string {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	}
	private static function put( string $typ, string $token, int $uid, string $client, array $data, int $ttl ): void {
		global $wpdb;
		$wpdb->insert( Rcp_DB::t( 'tokeny' ), array(
			'odtlacok' => self::hash( $typ, $token ), 'typ' => $typ, 'user_id' => $uid, 'client_id' => $client,
			'data' => wp_json_encode( $data ), 'plati_do' => $ttl ? time() + $ttl : 0, 'vytvorene' => time(),
		) );
	}
	private static function find( string $typ, string $token ): ?array {
		global $wpdb;
		if ( '' === $token ) { return null; }
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Rcp_DB::t( 'tokeny' ) . ' WHERE odtlacok = %s AND typ = %s', self::hash( $typ, $token ), $typ ), ARRAY_A );
		if ( ! $r || ( (int) $r['plati_do'] && (int) $r['plati_do'] < time() ) ) { return null; }
		$r['data'] = json_decode( (string) $r['data'], true );
		$r['data'] = is_array( $r['data'] ) ? $r['data'] : array();
		return $r;
	}
	/** True dostane len ten, kto záznam naozaj odstránil – kód sa tak nedá použiť dvakrát. */
	private static function consume( array $r ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( Rcp_DB::t( 'tokeny' ), array( 'id' => $r['id'] ) );
	}
	public static function cleanup(): void {
		global $wpdb;
		$t = Rcp_DB::t( 'tokeny' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE plati_do > 0 AND plati_do < %d", time() ) );
		// registrácie, ktoré nikto nedokončil
		$live = $wpdb->get_col( "SELECT DISTINCT client_id FROM $t WHERE typ = 'obnova'" );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, client_id FROM $t WHERE typ = 'app' AND vytvorene < %d", time() - 7 * DAY_IN_SECONDS ) ) as $c ) {
			if ( ! in_array( $c->client_id, $live, true ) ) { $wpdb->delete( $t, array( 'id' => $c->id ) ); }
		}
	}
	public static function connections( int $uid ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT client_id) FROM ' . Rcp_DB::t( 'tokeny' ) . " WHERE user_id = %d AND typ = 'obnova' AND plati_do > %d", $uid, time() ) );
	}
	public static function disconnect( int $uid ): void {
		global $wpdb;
		$wpdb->delete( Rcp_DB::t( 'tokeny' ), array( 'user_id' => $uid ) );
	}

	/* ---------------------------------------------------------------- smerovanie */

	public static function route(): void {
		$path = rtrim( Rcp_App::request_path(), '/' );
		$mcp  = preg_quote( (string) wp_parse_url( self::mcp_url(), PHP_URL_PATH ), '#' );
		if ( preg_match( '#^(/recepty-oauth/\.well-known/oauth-protected-resource|/\.well-known/oauth-protected-resource' . $mcp . ')$#', $path ) ) {
			self::json( array(
				'resource'                 => self::mcp_url(),
				'authorization_servers'    => array( self::issuer() ),
				'bearer_methods_supported' => array( 'header' ),
				'scopes_supported'         => array( self::SCOPE ),
				'resource_name'            => 'Rodinný receptár',
			) );
		}
		if ( preg_match( '#^(/recepty-oauth/\.well-known/(oauth-authorization-server|openid-configuration)|/\.well-known/(oauth-authorization-server|openid-configuration)/recepty-oauth)$#', $path ) ) {
			self::json( array(
				'issuer'                                => self::issuer(),
				'authorization_endpoint'                => self::issuer() . '/authorize',
				'token_endpoint'                        => self::issuer() . '/token',
				'registration_endpoint'                 => self::issuer() . '/register',
				'revocation_endpoint'                   => self::issuer() . '/revoke',
				'response_types_supported'              => array( 'code' ),
				'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
				'code_challenge_methods_supported'      => array( 'S256' ),
				'token_endpoint_auth_methods_supported' => array( 'none' ),
				'scopes_supported'                      => array( self::SCOPE ),
				'authorization_response_iss_parameter_supported' => true,
			) );
		}
		if ( ! preg_match( '#^/recepty-oauth/(register|authorize|token|revoke)$#', $path, $m ) ) { return; }
		$method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
		if ( 'authorize' === $m[1] ) { self::authorize( 'POST' === $method ); }
		if ( 'OPTIONS' === $method ) { self::json( new stdClass() ); }
		if ( 'POST' !== $method ) { self::error( 'invalid_request', 'Použi POST.', 405 ); }
		call_user_func( array( __CLASS__, $m[1] ) );
	}

	private static function json( $data, int $status = 200 ): void {
		Rcp_App::no_cache();
		status_header( $status );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Access-Control-Allow-Headers: Authorization, Content-Type, Mcp-Protocol-Version' );
		echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}
	private static function error( string $e, string $desc, int $status = 400 ): void {
		self::json( array( 'error' => $e, 'error_description' => $desc ), $status );
	}
	private static function input(): array {
		$in = wp_unslash( $_POST );
		if ( ! $in ) {
			$j  = json_decode( (string) file_get_contents( 'php://input' ), true );
			$in = is_array( $j ) ? $j : array();
		}
		return array_map( function ( $v ) { return is_scalar( $v ) ? (string) $v : ''; }, $in );
	}

	/** Vrátiť sa smie len do Claude, do ChatGPT (iba na jeho dve adresy pre konektory) alebo na vlastný počítač (Claude Code). */
	public static function redirect_ok( string $u ): bool {
		$p = wp_parse_url( $u );
		if ( ! is_array( $p ) || empty( $p['scheme'] ) || empty( $p['host'] ) || isset( $p['fragment'] ) || isset( $p['user'] ) ) { return false; }
		$h = strtolower( $p['host'] );
		if ( in_array( $h, array( 'localhost', '127.0.0.1' ), true ) ) { return in_array( $p['scheme'], array( 'http', 'https' ), true ); }
		if ( 'https' !== $p['scheme'] || isset( $p['port'] ) ) { return false; }
		if ( 'chatgpt.com' === $h ) { return (bool) preg_match( '#^/connector(_platform_oauth_redirect|/oauth/[A-Za-z0-9_-]+)$#', (string) ( $p['path'] ?? '' ) ); }
		return in_array( $h, (array) apply_filters( 'receptar_redirect_hosts', array( 'claude.ai', 'claude.com' ) ), true );
	}

	/** Ako sa volá aplikácia, do ktorej sa človek po súhlase vráti. */
	public static function kto( string $redirect_uri ): string {
		$h = strtolower( (string) wp_parse_url( $redirect_uri, PHP_URL_HOST ) );
		return 'chatgpt.com' === $h ? 'ChatGPT' : ( in_array( $h, array( 'localhost', '127.0.0.1' ), true ) ? 'Claude Code' : 'Claude' );
	}

	/* ---------------------------------------------------------------- registrácia aplikácie */

	private static function register(): void {
		$key = 'rcp_reg_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$n   = (int) get_transient( $key );
		if ( $n >= 30 ) { self::error( 'temporarily_unavailable', 'Priveľa pokusov, skús to o hodinu.', 429 ); }
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		$b    = json_decode( (string) file_get_contents( 'php://input' ), true );
		$uris = is_array( $b ) && is_array( $b['redirect_uris'] ?? null ) ? array_values( $b['redirect_uris'] ) : array();
		if ( ! $uris || count( $uris ) > 10 ) { self::error( 'invalid_redirect_uri', 'Chýba redirect_uris.' ); }
		foreach ( $uris as $u ) {
			if ( ! is_string( $u ) || ! self::redirect_ok( $u ) ) { self::error( 'invalid_redirect_uri', 'Nepovolená návratová adresa.' ); }
		}
		$id   = 'rcp_' . self::random();
		$name = Rcp_Recepty::text( $b['client_name'] ?? 'Claude', 80 );
		self::put( 'app', $id, 0, $id, array( 'uris' => $uris, 'nazov' => $name ), 0 );
		self::json( array(
			'client_id' => $id, 'client_id_issued_at' => time(), 'client_name' => $name, 'redirect_uris' => $uris,
			'grant_types' => array( 'authorization_code', 'refresh_token' ), 'response_types' => array( 'code' ),
			'token_endpoint_auth_method' => 'none', 'scope' => self::SCOPE,
		), 201 );
	}

	/* ---------------------------------------------------------------- súhlas */

	private static function authorize( bool $post ): void {
		$src = wp_unslash( $post ? $_POST : $_GET );
		$p   = array();
		foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' ) as $k ) {
			$p[ $k ] = is_string( $src[ $k ] ?? null ) ? $src[ $k ] : '';
		}
		$app = self::find( 'app', $p['client_id'] );
		if ( ! $app || ! in_array( $p['redirect_uri'], (array) ( $app['data']['uris'] ?? array() ), true ) ) {
			Rcp_App::page( 'Toto pripojenie nepoznám', '<p>Odober konektor v Claude alebo ChatGPT a pridaj ho znova.</p>', 400 );
		}
		$back = function ( array $q ) use ( $p ) {
			$q = array_filter( $q + array( 'state' => $p['state'], 'iss' => self::issuer() ), 'strlen' );
			Rcp_App::no_cache();
			wp_redirect( $p['redirect_uri'] . ( strpos( $p['redirect_uri'], '?' ) === false ? '?' : '&' ) . http_build_query( $q, '', '&', PHP_QUERY_RFC3986 ) );
			exit;
		};
		if ( 'code' !== $p['response_type'] ) { $back( array( 'error' => 'unsupported_response_type' ) ); }
		if ( 'S256' !== $p['code_challenge_method'] || ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $p['code_challenge'] ) ) {
			$back( array( 'error' => 'invalid_request', 'error_description' => 'PKCE S256 is required' ) );
		}
		if ( '' !== $p['resource'] && untrailingslashit( $p['resource'] ) !== untrailingslashit( self::mcp_url() ) ) {
			$back( array( 'error' => 'invalid_target' ) );
		}
		$here = self::issuer() . '/authorize?' . http_build_query( array_filter( $p, 'strlen' ), '', '&', PHP_QUERY_RFC3986 );
		if ( ! is_user_logged_in() ) {
			Rcp_App::no_cache();
			wp_safe_redirect( wp_login_url( $here ) );
			exit;
		}
		$u = wp_get_current_user();
		if ( ! current_user_can( RCP_CAP ) ) {
			Rcp_App::page( 'Tento účet nemá prístup', '<p>Účet <b>' . esc_html( $u->display_name ) . '</b> nemá prístup k receptáru.</p><p><a href="' . esc_url( wp_logout_url( $here ) ) . '">Prihlásiť sa iným účtom</a></p>', 403 );
		}
		if ( $post ) {
			if ( ! wp_verify_nonce( (string) ( $src['_rcp'] ?? '' ), 'rcp_suhlas_' . $p['client_id'] ) ) {
				Rcp_App::page( 'Stránka bola otvorená pridlho', '<p>Spusti pripojenie znova.</p>', 400 );
			}
			if ( '1' !== ( $src['ano'] ?? '' ) ) { $back( array( 'error' => 'access_denied' ) ); }
			$code = self::random();
			self::put( 'kod', $code, (int) $u->ID, $p['client_id'], array( 'uri' => $p['redirect_uri'], 'vyzva' => $p['code_challenge'] ), self::CODE_TTL );
			$back( array( 'code' => $code ) );
		}
		$hidden = wp_nonce_field( 'rcp_suhlas_' . $p['client_id'], '_rcp', false, false );
		foreach ( $p as $k => $v ) { $hidden .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">'; }
		$kto = self::kto( $p['redirect_uri'] );
		Rcp_App::page(
			'Pripojiť receptár do ' . $kto . '?',
			'<p>Prihlásený účet: <b>' . esc_html( $u->display_name ) . '</b>. ' . esc_html( $kto ) . ' (' . esc_html( (string) wp_parse_url( $p['redirect_uri'], PHP_URL_HOST ) ) . ') bude môcť:</p>'
			. '<ul><li>čítať recepty, poznámky po varení a skeny</li><li>pridávať a upravovať recepty, staršie verzie zostanú uložené</li><li>zapísať, ako varenie dopadlo</li><li>čítať tvoj denník jedál a zapisovať doň</li><li>čítať nákupný zoznam a pridávať naň</li></ul>'
			. '<p>Mazať nevie nič. Pripojenie zrušíš v ' . esc_html( $kto ) . ' alebo v receptári v časti Pripojenie Claude a ChatGPT.</p>'
			. '<form method="post" action="' . esc_url( self::issuer() . '/authorize' ) . '">' . $hidden
			. '<p class="tlacidla"><button class="btn hlavne" name="ano" value="1">Povoliť</button> <button class="btn" name="ano" value="0">Zamietnuť</button></p></form>'
		);
	}

	/* ---------------------------------------------------------------- tokeny */

	private static function token(): void {
		$in     = self::input();
		$client = $in['client_id'] ?? '';
		if ( ! self::find( 'app', $client ) ) { self::error( 'invalid_client', 'Neznáma aplikácia.', 401 ); }
		$grant = $in['grant_type'] ?? '';

		if ( 'authorization_code' === $grant ) {
			$r = self::find( 'kod', $in['code'] ?? '' );
			if ( ! $r || ! self::consume( $r ) || $r['client_id'] !== $client || ( $r['data']['uri'] ?? '' ) !== ( $in['redirect_uri'] ?? '' ) ) {
				self::error( 'invalid_grant', 'Kód je neplatný alebo už bol použitý.' );
			}
			$v = $in['code_verifier'] ?? '';
			$c = rtrim( strtr( base64_encode( hash( 'sha256', $v, true ) ), '+/', '-_' ), '=' );
			if ( ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $v ) || ! hash_equals( (string) $r['data']['vyzva'], $c ) ) {
				self::error( 'invalid_grant', 'Overenie PKCE zlyhalo.' );
			}
			self::issue( (int) $r['user_id'], $client );
		}
		if ( 'refresh_token' === $grant ) {
			$r = self::find( 'obnova', $in['refresh_token'] ?? '' );
			if ( ! $r || $r['client_id'] !== $client ) { self::error( 'invalid_grant', 'Pripojenie vypršalo, pripoj receptár znova.' ); }
			// Starý token platí ešte dve minúty, aby súbežné požiadavky nepadli.
			global $wpdb;
			$wpdb->update( Rcp_DB::t( 'tokeny' ), array( 'plati_do' => min( (int) $r['plati_do'], time() + 120 ) ), array( 'id' => $r['id'] ) );
			self::issue( (int) $r['user_id'], $client );
		}
		self::error( 'unsupported_grant_type', 'Podporované: authorization_code, refresh_token.' );
	}

	private static function issue( int $uid, string $client ): void {
		if ( ! user_can( $uid, RCP_CAP ) ) { self::error( 'invalid_grant', 'Účet už nemá prístup k receptáru.' ); }
		$a = self::random();
		$o = self::random();
		self::put( 'pristup', $a, $uid, $client, array(), self::ACCESS_TTL );
		self::put( 'obnova', $o, $uid, $client, array(), self::REFRESH_TTL );
		self::json( array( 'access_token' => $a, 'token_type' => 'Bearer', 'expires_in' => self::ACCESS_TTL, 'refresh_token' => $o, 'scope' => self::SCOPE ) );
	}

	private static function revoke(): void {
		global $wpdb;
		$in = self::input();
		foreach ( array( 'pristup', 'obnova' ) as $typ ) {
			$r = self::find( $typ, $in['token'] ?? '' );
			if ( $r && $r['client_id'] === ( $in['client_id'] ?? '' ) ) {
				$wpdb->delete( Rcp_DB::t( 'tokeny' ), array( 'user_id' => $r['user_id'], 'client_id' => $r['client_id'] ) );
			}
		}
		self::json( new stdClass() );
	}

	/** Číslo používateľa podľa hlavičky Authorization, inak 0. */
	public static function user_from_request(): int {
		$h = array( $_SERVER['HTTP_AUTHORIZATION'] ?? '', $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '' );
		if ( function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $k => $v ) {
				if ( 'authorization' === strtolower( (string) $k ) ) { $h[] = $v; }
			}
		}
		foreach ( $h as $x ) {
			if ( preg_match( '/^\s*Bearer\s+(\S+)\s*$/i', (string) $x, $m ) ) {
				$r = self::find( 'pristup', $m[1] );
				return $r && user_can( (int) $r['user_id'], RCP_CAP ) ? (int) $r['user_id'] : 0;
			}
		}
		return 0;
	}
}
