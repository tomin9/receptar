<?php
defined( 'ABSPATH' ) || exit;

/** Rozhranie pre webovú kuchárku (/wp-json/receptar/v1/…), len pre prihlásených s prístupom. */
class Rcp_Rest {

	const DNI = 92;   // koľko dní denníka dostane web naraz

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function data(): array {
		return array(
			'recepty' => Rcp_Recepty::all(),
			'varenia' => Rcp_Recepty::varenia(),
			'skeny'   => Rcp_Subory::neprepisane(),
			'pripojenia' => Rcp_OAuth::connections( get_current_user_id() ),
			'oblubene' => Rcp_Dennik::oblubene( get_current_user_id() ),
			'ciele'    => Rcp_Dennik::ciele( get_current_user_id() ),
			'dennik'   => Rcp_Dennik::zaznamy( get_current_user_id(), wp_date( 'Y-m-d', time() - self::DNI * DAY_IN_SECONDS ), wp_date( 'Y-m-d', time() + 8 * DAY_IN_SECONDS ) ),
			'nakup'    => Rcp_Dennik::nakup(),
		);
	}

	private static function body( WP_REST_Request $r ): array {
		$j = $r->get_json_params();
		return is_array( $j ) ? $j : array();
	}

	private static function done( bool $ok ) {
		return $ok ? array( 'ok' => true ) : new WP_Error( 'rcp_nenajdeny', 'Záznam sa nenašiel.', array( 'status' => 404 ) );
	}

	public static function routes(): void {
		$add = function ( string $path, string $method, callable $cb ) {
			register_rest_route( RCP_NS, $path, array(
				'methods'             => $method,
				'callback'            => $cb,
				'permission_callback' => function () { return current_user_can( RCP_CAP ); },
			) );
		};

		$add( '/vsetko', 'GET', function () { return self::data(); } );
		$add( '/pripojenia', 'DELETE', function () {
			Rcp_OAuth::disconnect( get_current_user_id() );
			return array( 'ok' => true );
		} );
		$add( '/kos', 'GET', function () { return Rcp_Recepty::all( true ); } );
		$add( '/recepty', 'POST', function ( $r ) { return Rcp_Recepty::create( self::body( $r ) ); } );
		$add( '/recepty/(?P<id>\d+)', 'POST', function ( $r ) {
			$b = self::body( $r );
			return Rcp_Recepty::update( (int) $r['id'], $b, isset( $b['verzia'] ) ? (int) $b['verzia'] : null );
		} );
		$add( '/recepty/(?P<id>\d+)', 'DELETE', function ( $r ) { return self::done( Rcp_Recepty::set_trashed( (int) $r['id'], true ) ); } );
		$add( '/recepty/(?P<id>\d+)/obnov', 'POST', function ( $r ) { return self::done( Rcp_Recepty::set_trashed( (int) $r['id'], false ) ); } );
		$add( '/recepty/(?P<id>\d+)/natrvalo', 'DELETE', function ( $r ) { return self::done( Rcp_Recepty::destroy( (int) $r['id'] ) ); } );
		$add( '/recepty/(?P<id>\d+)/verzie', 'GET', function ( $r ) { return Rcp_Recepty::verzie( (int) $r['id'] ); } );
		$add( '/recepty/(?P<id>\d+)/verzie/(?P<v>\d+)', 'POST', function ( $r ) { return Rcp_Recepty::restore_version( (int) $r['id'], (int) $r['v'] ); } );
		$add( '/recepty/(?P<id>\d+)/varenia', 'POST', function ( $r ) { return Rcp_Recepty::add_varenie( (int) $r['id'], self::body( $r ) ); } );
		$add( '/varenia/(?P<id>\d+)', 'DELETE', function ( $r ) { return self::done( Rcp_Recepty::delete_varenie( (int) $r['id'] ) ); } );
		$add( '/oblubene/(?P<id>\d+)', 'POST', function ( $r ) { return Rcp_Dennik::set_oblubeny( get_current_user_id(), (int) $r['id'], ! empty( self::body( $r )['ano'] ) ); } );
		$add( '/ciele', 'POST', function ( $r ) { return Rcp_Dennik::set_ciele( get_current_user_id(), self::body( $r ) ); } );
		$add( '/dennik', 'POST', function ( $r ) { return Rcp_Dennik::pridaj( get_current_user_id(), self::body( $r ) ); } );
		$add( '/dennik/(?P<id>\d+)', 'DELETE', function ( $r ) { return self::done( Rcp_Dennik::zmaz( get_current_user_id(), (int) $r['id'] ) ); } );
		$add( '/nakup', 'POST', function ( $r ) { return Rcp_Dennik::nakup_pridaj( self::body( $r ) ); } );
		$add( '/nakup/kupene', 'DELETE', function () { return array( 'zmazane' => Rcp_Dennik::nakup_vycisti() ); } );
		$add( '/nakup/(?P<id>\d+)', 'POST', function ( $r ) { return self::done( Rcp_Dennik::nakup_kupene( (int) $r['id'], ! empty( self::body( $r )['kupene'] ) ) ); } );
		$add( '/nakup/(?P<id>\d+)', 'DELETE', function ( $r ) { return self::done( Rcp_Dennik::nakup_zmaz( (int) $r['id'] ) ); } );
		$add( '/subory', 'POST', function ( $r ) {
			$f = $r->get_file_params();
			return Rcp_Subory::upload( is_array( $f['subor'] ?? null ) ? $f['subor'] : array(), (string) $r->get_param( 'typ' ), (string) $r->get_param( 'nazov' ) );
		} );
		$add( '/subory/(?P<id>\d+)', 'DELETE', function ( $r ) {
			$id = (int) $r['id'];
			if ( isset( Rcp_Recepty::used_files()[ $id ] ) ) {
				return new WP_Error( 'rcp_pouzity', 'Tento obrázok patrí k receptu, najprv ho odober tam.', array( 'status' => 409 ) );
			}
			return self::done( Rcp_Subory::delete( $id ) );
		} );
	}
}
