<?php
defined( 'ABSPATH' ) || exit;

/** Vlastné tabuľky receptára. Pri odinštalovaní pluginu sa zámerne nemažú. */
class Rcp_DB {

	const VERSION = '2';

	public static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'rcp_' . $name;
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta( 'CREATE TABLE ' . self::t( 'recepty' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			nazov varchar(200) NOT NULL DEFAULT '',
			data longtext NOT NULL,
			verzia int(11) NOT NULL DEFAULT 1,
			vytvoril bigint(20) unsigned NOT NULL DEFAULT 0,
			upravil bigint(20) unsigned NOT NULL DEFAULT 0,
			vytvorene bigint(20) NOT NULL DEFAULT 0,
			upravene bigint(20) NOT NULL DEFAULT 0,
			zmazane bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY zmazane (zmazane)
		) {$c};" );

		dbDelta( 'CREATE TABLE ' . self::t( 'verzie' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			recept_id bigint(20) unsigned NOT NULL,
			verzia int(11) NOT NULL,
			data longtext NOT NULL,
			upravil bigint(20) unsigned NOT NULL DEFAULT 0,
			upravene bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY recept_id (recept_id)
		) {$c};" );

		dbDelta( 'CREATE TABLE ' . self::t( 'varenia' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			recept_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			kto varchar(100) NOT NULL DEFAULT '',
			datum varchar(10) NOT NULL DEFAULT '',
			hodnotenie tinyint(4) NOT NULL DEFAULT 0,
			porcie varchar(40) NOT NULL DEFAULT '',
			poznamka text NOT NULL,
			nabuduce text NOT NULL,
			vytvorene bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY recept_id (recept_id)
		) {$c};" );

		dbDelta( 'CREATE TABLE ' . self::t( 'subory' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kluc char(32) NOT NULL,
			typ varchar(10) NOT NULL DEFAULT 'sken',
			nazov varchar(200) NOT NULL DEFAULT '',
			sirka int(11) NOT NULL DEFAULT 0,
			vyska int(11) NOT NULL DEFAULT 0,
			vytvoril bigint(20) unsigned NOT NULL DEFAULT 0,
			vytvorene bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY kluc (kluc)
		) {$c};" );

		dbDelta( 'CREATE TABLE ' . self::t( 'tokeny' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			odtlacok char(64) NOT NULL,
			typ varchar(10) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			client_id varchar(100) NOT NULL DEFAULT '',
			data longtext NOT NULL,
			plati_do bigint(20) NOT NULL DEFAULT 0,
			vytvorene bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY odtlacok (odtlacok),
			KEY user_typ (user_id, typ),
			KEY plati_do (plati_do)
		) {$c};" );

		dbDelta( 'CREATE TABLE ' . self::t( 'dennik' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			datum varchar(10) NOT NULL DEFAULT '',
			jedlo varchar(10) NOT NULL DEFAULT '',
			recept_id bigint(20) unsigned NOT NULL DEFAULT 0,
			nazov varchar(200) NOT NULL DEFAULT '',
			porcie decimal(6,2) NOT NULL DEFAULT 1,
			kcal int(11) NOT NULL DEFAULT 0,
			bielkoviny decimal(7,1) NOT NULL DEFAULT 0,
			sacharidy decimal(7,1) NOT NULL DEFAULT 0,
			tuky decimal(7,1) NOT NULL DEFAULT 0,
			vytvorene bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY user_datum (user_id, datum)
		) {$c};" );

		dbDelta( 'CREATE TABLE ' . self::t( 'nakup' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			nazov varchar(200) NOT NULL DEFAULT '',
			mnozstvo varchar(80) NOT NULL DEFAULT '',
			recept_id bigint(20) unsigned NOT NULL DEFAULT 0,
			kupene tinyint(1) NOT NULL DEFAULT 0,
			pridal bigint(20) unsigned NOT NULL DEFAULT 0,
			vytvorene bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY kupene (kupene)
		) {$c};" );

		self::roles();
		update_option( 'rcp_db', self::VERSION );
	}

	/** Rola „Rodina“ a oprávnenie pre správcu. */
	private static function roles(): void {
		if ( ! get_role( RCP_ROLE ) ) {
			add_role( RCP_ROLE, 'Rodina', array( 'read' => true, RCP_CAP => true ) );
		}
		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( RCP_CAP ) ) {
			$admin->add_cap( RCP_CAP );
		}
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'rcp_db' ) !== self::VERSION ) {
			self::install();
		}
	}
}
