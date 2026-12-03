<?php

namespace MigrateX\Support;

/**
 * Display formatting that must not change with the site's language.
 */
final class Format {

	/**
	 * A byte count as "1.6 GB". Always a dot for the decimal point and untranslated units,
	 * unlike size_format(), which follows the locale and prints "1,6 GB" on many sites.
	 * Uses 1024-based steps, like size_format().
	 */
	public static function bytes( int $bytes, int $decimals = 1 ): string {
		if ( $bytes < 1 ) {
			return '0 B';
		}

		$units = array( 'B', 'KB', 'MB', 'GB', 'TB', 'PB' );
		$power = min( (int) floor( log( $bytes, 1024 ) ), count( $units ) - 1 );
		$value = $bytes / ( 1024 ** $power );

		// Whole bytes have no fraction.
		return number_format( $value, 0 === $power ? 0 : $decimals, '.', '' ) . ' ' . $units[ $power ];
	}
}
