<?php

namespace MigrateX\Database;

/**
 * WordPress stores a few keys with the table prefix baked into their names. When the
 * archive's prefix differs from this site's, renaming the tables is not enough:
 * these rows must be renamed too, or every user loses their role and capabilities.
 */
final class PrefixMigrator {

	private const OPTION_SUFFIXES = array( 'user_roles' );

	private const USERMETA_SUFFIXES = array(
		'capabilities',
		'user_level',
		'user-settings',
		'user-settings-time',
		'dashboard_quick_press_last_post_id',
	);

	/**
	 * @return string|null An error message, or null on success.
	 */
	public static function migrate( Connection $conn, string $src, string $dst, string $options_table, string $usermeta_table ): ?string {
		if ( $src === $dst ) {
			return null;
		}

		foreach ( self::OPTION_SUFFIXES as $suffix ) {
			$sql = sprintf(
				'UPDATE %s SET option_name = %s WHERE option_name = %s',
				Sql::ident( $options_table ),
				Sql::quote( $dst . $suffix ),
				Sql::quote( $src . $suffix )
			);
			if ( ! $conn->exec( $sql ) ) {
				return $conn->error();
			}
		}

		foreach ( self::USERMETA_SUFFIXES as $suffix ) {
			$sql = sprintf(
				'UPDATE %s SET meta_key = %s WHERE meta_key = %s',
				Sql::ident( $usermeta_table ),
				Sql::quote( $dst . $suffix ),
				Sql::quote( $src . $suffix )
			);
			if ( ! $conn->exec( $sql ) ) {
				return $conn->error();
			}
		}

		return null;
	}
}
