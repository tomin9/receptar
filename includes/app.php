<?php
defined( 'ABSPATH' ) || exit;

/** Webová kuchárka na /recepty/…, obrázky a prihlásenie. Ostatných adries webu sa nedotýka. */
class Rcp_App {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'route' ), 1 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'cookie' ), 10, 3 );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_style' ) );
	}

	public static function url( string $path = '' ): string {
		return home_url( '/recepty/' . $path );
	}

	public static function request_path(): string {
		$path = rawurldecode( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ) );
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) { $path = substr( $path, strlen( $home ) ); }
		return '/' . ltrim( $path, '/' );
	}

	public static function no_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		nocache_headers();
	}

	public static function route(): void {
		if ( is_admin() || wp_doing_cron() || empty( $_SERVER['REQUEST_URI'] ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) { return; }
		$path = self::request_path();
		if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true ) ) { return; }
		if ( ! preg_match( '#^/recepty(/|$)#', $path ) ) { return; }

		if ( preg_match( '#^/recepty/subor/(\d+)$#', $path, $m ) ) { self::file( (int) $m[1] ); }
		if ( '/recepty/manifest.json' === $path ) { self::manifest(); }
		if ( '/recepty/nonce' === $path ) {
			self::no_cache();
			$ok = is_user_logged_in() && current_user_can( RCP_CAP );
			status_header( $ok ? 200 : 401 );
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( array( 'nonce' => $ok ? wp_create_nonce( 'wp_rest' ) : '' ) );
			exit;
		}
		self::shell();
	}

	private static function shell(): void {
		self::no_cache();
		$here = home_url( self::request_path() );
		// Receptár musí bežať na rovnakej adrese ako web, inak by prihlásenie neplatilo.
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$req  = strtolower( (string) preg_replace( '/:\d+$/', '', (string) ( $_SERVER['HTTP_HOST'] ?? $host ) ) );
		if ( $req !== $host && in_array( $req, array( 'www.' . $host, preg_replace( '/^www\./', '', $host ) ), true ) ) {
			wp_safe_redirect( $here, 301 );
			exit;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $here ) );
			exit;
		}
		if ( ! current_user_can( RCP_CAP ) ) {
			self::page( 'Tento účet nemá prístup', '<p>Správca webu ti ho dá vo WordPresse: Používatelia, rola Rodina.</p><p><a href="' . esc_url( wp_logout_url( $here ) ) . '">Prihlásiť sa iným účtom</a></p>', 403 );
		}
		$cfg = array(
			'api'       => esc_url_raw( rest_url( RCP_NS ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'zaklad'    => (string) wp_parse_url( self::url(), PHP_URL_PATH ),
			'web'       => get_bloginfo( 'name' ),
			'ja'        => Rcp_Recepty::meno( get_current_user_id() ),
			'kategorie' => Rcp_Recepty::KATEGORIE,
			'konektor'  => Rcp_OAuth::mcp_url(),
			'odhlasit'  => html_entity_decode( wp_logout_url( self::url() ) ),
			'spravca'   => current_user_can( 'create_users' ) ? admin_url( 'user-new.php' ) : '',
			'nastavenia' => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=receptar' ) : '',
			'pdf'       => RCP_URL . 'assets/pdf/',
			'dnes'      => wp_date( 'Y-m-d' ),
			'jedla'     => Rcp_Dennik::JEDLA,
			'dni'       => Rcp_Rest::DNI,
		) + Rcp_Rest::data();
		header( "Content-Security-Policy: default-src 'self'; img-src 'self' blob: data:; style-src 'self' 'unsafe-inline'; worker-src 'self' blob:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'" );
		self::head( get_bloginfo( 'name' ) . ' – recepty', 200 );
		echo '<div id="app" aria-live="off"><p class="nacitavam">Otváram receptár…</p></div>';
		echo '<noscript><p>Receptár potrebuje zapnutý JavaScript.</p></noscript>';
		echo '<script type="application/json" id="rcp-data">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
		echo '<script src="' . esc_url( RCP_URL . 'assets/app.js?v=' . RCP_VERSION ) . '" defer></script></body></html>';
		exit;
	}

	private static function head( string $title, int $status ): void {
		status_header( $status );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Frame-Options: DENY' );
		header( 'Referrer-Policy: same-origin' );
		$a = RCP_URL . 'assets/';
		echo '<!doctype html><html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
			. '<title>' . esc_html( $title ) . '</title><meta name="robots" content="noindex">'
			. '<meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)"><meta name="theme-color" content="#0e1411" media="(prefers-color-scheme: dark)">'
			. '<meta name="apple-mobile-web-app-title" content="Recepty"><link rel="manifest" href="' . esc_url( self::url( 'manifest.json' ) ) . '" crossorigin="use-credentials">'
			. '<link rel="icon" href="' . esc_url( $a . 'ikony/ikona-192.png' ) . '"><link rel="apple-touch-icon" href="' . esc_url( $a . 'ikony/ikona-180.png' ) . '">'
			. '<link rel="stylesheet" href="' . esc_url( $a . 'app.css?v=' . RCP_VERSION ) . '"><script src="' . esc_url( $a . 'tema.js?v=' . RCP_VERSION ) . '"></script></head><body>';
	}

	/** Jednoduchá stránka so správou (súhlas pre Claude, chyby). $html musí byť už ošetrené. */
	public static function page( string $title, string $html, int $status = 200 ): void {
		self::no_cache();
		header( "Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'" );
		self::head( $title, $status );
		echo '<main class="sprava"><h1>' . esc_html( $title ) . '</h1>' . $html . '</main></body></html>';
		exit;
	}

	private static function file( int $id ): void {
		if ( ! is_user_logged_in() || ! current_user_can( RCP_CAP ) ) {
			self::no_cache();
			status_header( 403 );
			exit;
		}
		$v = isset( $_GET['v'] ) ? sanitize_key( wp_unslash( $_GET['v'] ) ) : '';
		$p = Rcp_Subory::path( $id, 'nahlad' === $v ? 'nahlad' : '' );
		if ( ! $p ) {
			status_header( 404 );
			exit;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		status_header( 200 );
		header( 'Content-Type: image/jpeg' );
		header( 'Content-Length: ' . filesize( $p ) );
		header( 'Cache-Control: private, max-age=2592000, immutable' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		while ( ob_get_level() ) { ob_end_clean(); }
		readfile( $p );
		exit;
	}

	private static function manifest(): void {
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		status_header( 200 );
		$i = RCP_URL . 'assets/ikony/';
		echo wp_json_encode( array(
			'name' => 'Rodinný receptár', 'short_name' => 'Recepty', 'lang' => 'sk', 'start_url' => self::url(), 'scope' => self::url(), 'display' => 'standalone',
			'background_color' => '#ffffff', 'theme_color' => '#ffffff',
			'icons' => array(
				array( 'src' => $i . 'ikona-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
				array( 'src' => $i . 'ikona-512.png', 'sizes' => '512x512', 'type' => 'image/png' ),
			),
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/* ---------------------------------------------------------------- prihlásenie */

	/** Členovia rodiny idú po prihlásení rovno do receptára, nie do administrácie. */
	public static function login_redirect( $to, $requested, $user ) {
		if ( $user instanceof WP_User && user_can( $user, RCP_CAP ) && ! user_can( $user, 'edit_posts' ) && ( '' === (string) $requested || 0 === strpos( (string) $requested, admin_url() ) ) ) {
			return self::url();
		}
		return $to;
	}

	/** „Zapamätať si ma“ platí pre rodinu 90 dní, aby sa v kuchyni nebolo treba stále prihlasovať. Správcu sa to netýka. */
	public static function cookie( $dlzka, $uid, $remember ) {
		return $remember && user_can( $uid, RCP_CAP ) && ! user_can( $uid, 'edit_posts' ) ? 90 * DAY_IN_SECONDS : $dlzka;
	}

	/** Vzhľad receptára má prihlásenie len vtedy, keď sa človek vracia do receptov. */
	public static function login_style(): void {
		$to = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? (string) wp_parse_url( wp_unslash( $_REQUEST['redirect_to'] ), PHP_URL_PATH ) : '';
		if ( ! preg_match( '#/recepty(-oauth)?(/|$)#', $to ) ) { return; }
		wp_enqueue_style( 'receptar-login', RCP_URL . 'assets/login.css', array(), RCP_VERSION );
	}
}
