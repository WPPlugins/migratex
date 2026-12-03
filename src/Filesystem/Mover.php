<?php

namespace MigrateX\Filesystem;

// phpcs:disable WordPress.WP.AlternativeFunctions.rename_rename -- rename() is the atomic swap.

use MigrateX\Archive\Exclusions;
use MigrateX\Archive\Format;
use MigrateX\Support\Logger;

/**
 * Moves extracted top-level items (one theme, one plugin, one year of uploads) into
 * wp-content as units.
 *
 * Whatever is already there is moved into the job's trash folder (never deleted before the
 * new item is in place) and the new item is renamed into place. A rename is a single directory-entry change, so a multi-gigabyte
 * folder moves instantly and a crash can never leave a half-copied directory. Repeating
 * a move is safe: if the source is already gone it was placed on an earlier attempt.
 */
final class Mover {

	/**
	 * Relative paths ("themes/foo") of the items under $roots in the staging tree.
	 * This plugin's own folder and the backups folder are never included, whatever
	 * the archive contains.
	 *
	 * @param string[] $roots
	 * @return string[]
	 */
	public static function plan( string $staging_content, array $roots ): array {
		$own   = Exclusions::ownFolder();
		$tasks = array();

		foreach ( $roots as $root ) {
			$root = (string) $root;
			if ( ! Format::isSafeName( $root ) || ! is_dir( $staging_content . '/' . $root ) ) {
				continue;
			}

			foreach ( scandir( $staging_content . '/' . $root ) as $child ) {
				if ( '.' === $child || '..' === $child ) {
					continue;
				}
				if ( 'plugins' === $root && $child === $own ) {
					continue;
				}
				if ( 'uploads' === $root && Paths::isStorageName( (string) $child ) ) {
					continue;
				}
				$tasks[] = $root . '/' . $child;
			}
		}

		return $tasks;
	}

	/**
	 * @throws \RuntimeException
	 */
	public static function place( string $source, string $destination, string $trash, string $content, string $job_id ): void {
		if ( ! file_exists( $source ) && ! is_link( $source ) ) {
			return;
		}

		$parent = dirname( $destination );
		if ( ! wp_mkdir_p( $parent ) || ! Paths::contains( $content, $parent ) ) {
			throw new \RuntimeException( sprintf( 'Refusing to write outside wp-content: %s', esc_html( basename( $destination ) ) ) );
		}

		$displaced = null;
		if ( file_exists( $destination ) || is_link( $destination ) ) {
			if ( ! wp_mkdir_p( $trash ) ) {
				throw new \RuntimeException( 'Cannot create the trash folder.' );
			}

			// The old item is set aside, never deleted: it is the only copy until the new one is in place.
			// If it cannot be moved (a different filesystem from the trash, a permission), stop here with
			// the old item exactly where it was.
			$displaced = $trash . '/' . bin2hex( random_bytes( 4 ) ) . '-' . basename( $destination );
			if ( ! @rename( $destination, $displaced ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				throw new \RuntimeException( sprintf( 'Cannot set aside the existing %s, so nothing was replaced.', esc_html( basename( $destination ) ) ) );
			}
		}

		if ( @rename( $source, $destination ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return;
		}

		// Rename fails across filesystems. Copy then delete: slower and not resumable
		// mid-item, so it is only the fallback.
		Logger::log( $job_id, 'Copying across filesystems: ' . basename( $destination ) );
		if ( ! self::copyTree( $source, $destination ) ) {
			// Nothing of the new item is wanted in a half-copied state: remove it, then bring the old one back.
			SafeFile::deleteTree( $destination );
			if ( null !== $displaced && ! @rename( $displaced, $destination ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				throw new \RuntimeException( sprintf( 'Cannot move %s into place, and the previous version could not be put back; it is kept at %s.', esc_html( basename( $destination ) ), esc_html( $displaced ) ) );
			}
			throw new \RuntimeException( sprintf( 'Cannot move %s into place.', esc_html( basename( $destination ) ) ) );
		}
		SafeFile::deleteTree( $source );
	}

	private static function copyTree( string $from, string $to ): bool {
		if ( is_link( $from ) ) {
			return true; // Symlinks are never carried across.
		}

		if ( is_file( $from ) ) {
			return @copy( $from, $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		if ( ! wp_mkdir_p( $to ) ) {
			return false;
		}

		foreach ( scandir( $from ) as $entry ) {
			if ( '.' !== $entry && '..' !== $entry && ! self::copyTree( $from . '/' . $entry, $to . '/' . $entry ) ) {
				return false;
			}
		}

		return true;
	}
}
