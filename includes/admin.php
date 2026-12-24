<?php
defined( 'ABSPATH' ) || exit;

/** Nastavenia → Receptár (len správca webu). */
class Rcp_Admin {

	public static function init(): void {
		add_action( 'admin_menu', function () {
			add_options_page( 'Rodinný receptár', 'Receptár', 'manage_options', 'receptar', array( __CLASS__, 'page' ) );
		} );
		add_action( 'admin_post_rcp_nastavenia', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_rcp_zaloha', array( __CLASS__, 'backup' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( RCP_FILE ), function ( $l ) {
			return array_merge( array( '<a href="' . esc_url( Rcp_App::url() ) . '">Otvoriť recepty</a>', '<a href="' . esc_url( admin_url( 'options-general.php?page=receptar' ) ) . '">Nastavenia</a>' ), $l );
		} );
	}

	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Na toto nemáš oprávnenie.' ); }
		check_admin_referer( 'rcp_nastavenia' );
		if ( isset( $_POST['odpojit'] ) ) {
			Rcp_OAuth::disconnect( absint( $_POST['odpojit'] ) );
		} else {
			update_option( 'rcp_uvod', isset( $_POST['uvod'] ) ? '1' : '0' );
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=receptar&ulozene=1' ) );
		exit;
	}

	/** Záloha: ZIP so všetkými receptami (JSON) a obrázkami. */
	public static function backup(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Na toto nemáš oprávnenie.' ); }
		check_admin_referer( 'rcp_zaloha' );
		if ( ! class_exists( 'ZipArchive' ) ) { wp_die( 'Tento server nevie vytvoriť ZIP.' ); }
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = wp_tempnam( 'receptar' );
		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) { wp_die( 'Zálohu sa nepodarilo vytvoriť.' ); }
		global $wpdb;
		$subory = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, typ, nazov FROM ' . Rcp_DB::t( 'subory' ), ARRAY_A ) as $f ) {
			$p = Rcp_Subory::path( (int) $f['id'] );
			if ( $p ) {
				$f['subor'] = 'obrazky/' . $f['typ'] . '-' . $f['id'] . '.jpg';
				$zip->addFile( $p, $f['subor'] );
				$subory[] = $f;
			}
		}
		$zip->addFromString( 'recepty.json', (string) wp_json_encode( array(
			'vytvorene' => wp_date( 'c' ), 'recepty' => Rcp_Recepty::all(), 'kos' => Rcp_Recepty::all( true ), 'varenia' => Rcp_Recepty::varenia(), 'obrazky' => $subory,
		), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) );
		$zip->close();
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="recepty-' . wp_date( 'Y-m-d' ) . '.zip"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		while ( ob_get_level() ) { ob_end_clean(); }
		readfile( $tmp );
		wp_delete_file( $tmp );
		exit;
	}

	public static function page(): void {
		$form = function ( string $action ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
			wp_nonce_field( $action );
		};
		echo '<div class="wrap"><h1>Rodinný receptár</h1>';
		if ( isset( $_GET['ulozene'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Uložené.</p></div>'; }

		$zle = array();
		if ( '' === (string) get_option( 'permalink_structure' ) ) { $zle[] = 'Trvalé odkazy sú nastavené na „Jednoduché“, adresa /recepty/ preto nepôjde. Zmeň ich v <a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">Nastavenia → Trvalé odkazy</a>.'; }
		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) { $zle[] = 'Web nemá adresu s https. Claude sa bez nej nepripojí, zmeň obe adresy v <a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">Nastavenia → Všeobecné</a>.'; }
		if ( ! Rcp_Subory::ensure_dir() || ! wp_is_writable( Rcp_Subory::dir() ) ) { $zle[] = 'Do priečinka na obrázky sa nedá zapisovať, skeny sa neuložia.'; }
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/jpeg' ) ) ) { $zle[] = 'Server nevie spracovať obrázky (chýba GD alebo Imagick), skeny sa neuložia.'; }
		foreach ( $zle as $z ) { echo '<div class="notice notice-warning inline"><p>' . wp_kses( $z, array( 'a' => array( 'href' => array() ) ) ) . '</p></div>'; }

		echo '<p><a class="button button-primary" href="' . esc_url( Rcp_App::url() ) . '">Otvoriť recepty</a></p>';
		echo '<h2>Úvodná stránka</h2>';
		$form( 'rcp_nastavenia' );
		echo '<p><label><input type="checkbox" name="uvod" value="1"' . checked( Rcp_App::on_home(), true, false ) . '> Otvárať recepty na úvodnej stránke webu. Neprihlásený človek uvidí len prihlásenie.</label></p><p><button class="button">Uložiť</button></p></form>';

		echo '<h2>Konektor pre Claude</h2><p>V Claude otvor Nastavenia → Konektory → Pridať vlastný konektor a vlož túto adresu:</p>';
		echo '<p><input type="text" class="regular-text code" readonly value="' . esc_attr( Rcp_OAuth::mcp_url() ) . '" onclick="this.select()"></p>';

		echo '<h2>Kto má prístup</h2><p>Nového člena rodiny pridáš v <a href="' . esc_url( admin_url( 'user-new.php' ) ) . '">Používatelia → Pridať</a> s rolou <b>Rodina</b>. Uvidí len recepty, nie správu webu.</p>';
		$form( 'rcp_nastavenia' );
		echo '<table class="widefat striped" style="max-width:640px"><thead><tr><th>Meno</th><th>Pripojenia v Claude</th><th></th></tr></thead><tbody>';
		foreach ( get_users( array( 'capability' => RCP_CAP, 'number' => 100 ) ) as $u ) {
			$n = Rcp_OAuth::connections( (int) $u->ID );
			echo '<tr><td>' . esc_html( $u->display_name ) . '</td><td>' . (int) $n . '</td><td>' . ( $n ? '<button class="button" name="odpojit" value="' . (int) $u->ID . '">Odpojiť</button>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table></form>';

		echo '<h2>Záloha</h2><p>ZIP so všetkými receptami, poznámkami a skenmi.</p>';
		$form( 'rcp_zaloha' );
		echo '<p><button class="button">Stiahnuť zálohu</button></p></form></div>';
	}
}
