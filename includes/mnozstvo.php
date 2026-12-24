<?php
defined( 'ABSPATH' ) || exit;

/** Prepočet množstiev („1/2“, „1 1/2“, „2–3“, „0,5“, „½“). Rovnaký postup je v assets/app.js (prepocitaj). */
class Rcp_Mnozstvo {

	const ZLOMKY = array( '½' => 0.5, '¼' => 0.25, '¾' => 0.75, '⅓' => 0.33333333, '⅔' => 0.66666667, '⅛' => 0.125 );

	public static function prepocitaj( string $m, float $k ): string {
		if ( '' === $m || abs( $k - 1 ) < 0.0001 ) {
			return $m;
		}
		return (string) preg_replace_callback(
			'~(\d+)\s+(\d+)/(\d+)|(\d+)/(\d+)|(\d+)?\s*([½¼¾⅓⅔⅛])|(\d+(?:[.,]\d+)?)~u',
			function ( $x ) use ( $k ) {
				if ( isset( $x[8] ) && '' !== $x[8] ) {
					$v = (float) str_replace( ',', '.', $x[8] );
				} elseif ( isset( $x[7] ) && '' !== $x[7] ) {
					$v = (float) ( $x[6] ?? 0 ) + self::ZLOMKY[ $x[7] ];
				} elseif ( isset( $x[5] ) && '' !== $x[5] ) {
					$v = (int) $x[5] ? $x[4] / $x[5] : 0;
				} else {
					$v = $x[1] + ( (int) $x[3] ? $x[2] / $x[3] : 0 );
				}
				return self::cislo( $v * $k );
			},
			$m
		);
	}

	public static function cislo( float $v ): string {
		$s = number_format( $v, $v >= 100 ? 0 : ( $v >= 10 ? 1 : 2 ), ',', '' );
		return strpos( $s, ',' ) !== false ? rtrim( rtrim( $s, '0' ), ',' ) : $s;
	}
}
