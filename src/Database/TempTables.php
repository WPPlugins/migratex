<?php

namespace MigrateX\Database;

/**
 * The scratch tables an import builds before swapping them into place.
 *
 * The restore never drops live tables while it works. Everything is first loaded
 * into `omtmp_*` copies, rewritten there, and only then renamed over the live
 * tables in one atomic statement. A failed import therefore leaves the site as it was.
 */
final class TempTables {

	public const TMP = 'omtmp_';
	public const OLD = 'omold_';

	/**
	 * @return string[]
	 */
	public static function listWithPrefix( \wpdb $db, string $prefix ): array {
		$names = $db->get_col( $db->prepare( 'SHOW TABLES LIKE %s', $db->esc_like( $prefix ) . '%' ) );

		return array_map( 'strval', (array) $names );
	}

	/**
	 * Drops every scratch table with the given prefix.
	 */
	public static function dropAll( \wpdb $db, string $prefix ): void {
		$names = self::listWithPrefix( $db, $prefix );
		if ( ! $names ) {
			return;
		}

		$conn = new Connection( $db );
		$conn->exec( 'DROP TABLE IF EXISTS ' . implode( ',', array_map( array( Sql::class, 'ident' ), $names ) ) );
	}

	/**
	 * The scratch name for a destination table, or null if it would exceed MySQL's 64 character limit.
	 */
	public static function tmpName( string $destination ): ?string {
		$name = self::TMP . $destination;

		return strlen( $name ) <= 64 ? $name : null;
	}

	public static function oldName( string $destination ): ?string {
		$name = self::OLD . $destination;

		return strlen( $name ) <= 64 ? $name : null;
	}
}
