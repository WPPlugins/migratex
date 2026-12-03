<?php

namespace MigrateX\Reset;

use MigrateX\Filesystem\SafeFile;
use MigrateX\Job\Budget;

/**
 * Empties a folder, minus a list of names, without ever following a symlink and without
 * running past the request's budget. Calling it again carries on with what is left.
 */
final class Purger {

	/**
	 * @param string[] $keep Entry names directly inside $dir that stay. Exact match.
	 * @return bool True once nothing but the kept entries remains.
	 * @throws \RuntimeException When something cannot be removed.
	 */
	public static function emptyDir( string $dir, array $keep, Budget $budget ): bool {
		if ( is_link( $dir ) || ! is_dir( $dir ) ) {
			return true;
		}

		$handle = opendir( $dir );
		if ( false === $handle ) {
			throw new \RuntimeException( sprintf( 'Cannot read %s.', esc_html( basename( $dir ) ) ) );
		}

		try {
			while ( false !== ( $entry = readdir( $handle ) ) ) {
				if ( '.' === $entry || '..' === $entry || in_array( $entry, $keep, true ) ) {
					continue;
				}
				if ( $budget->exhausted() ) {
					return false;
				}
				if ( ! SafeFile::deleteTree( $dir . '/' . $entry, $budget ) ) {
					return false;
				}
			}
		} finally {
			closedir( $handle );
		}

		return true;
	}

	/**
	 * Entries directly inside $dir that emptyDir() would remove.
	 *
	 * @param string[] $keep
	 */
	public static function remaining( string $dir, array $keep ): int {
		$names = is_dir( $dir ) ? (array) scandir( $dir ) : array();

		return count( array_diff( $names, array( '.', '..' ), $keep ) );
	}
}
