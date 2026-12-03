<?php

namespace MigrateX\Import;

use MigrateX\Filesystem\Paths;
use MigrateX\Support\Environment;
use MigrateX\Support\Format;

/**
 * Checks that this server can take a restore before any of it is started: enough free disk space for what
 * is about to be extracted, and every folder that will receive files can actually be written to.
 *
 * Nothing here changes site data. It runs while the archive is still being verified, so a server that
 * cannot take the restore says so up front instead of failing half-way through extraction or file placement.
 */
final class Preflight {

	/** Free space kept beyond the payload: the extracted database, temporary files, and a margin. */
	private const MIN_HEADROOM = 67108864;

	/**
	 * @param string   $job_dir Working folder of this job (the archive is extracted into it).
	 * @param int      $payload Bytes the archive will extract to. It is stored uncompressed, so this is its payload size.
	 * @param string[] $roots   Folders inside wp-content the archive writes to ('' means wp-content itself).
	 * @return array{code:string,message:string}|null The first problem, or null when the restore can go ahead.
	 */
	public static function check( string $job_dir, int $payload, array $roots ): ?array {
		$needed = $payload + max( self::MIN_HEADROOM, (int) ( $payload / 10 ) );

		$free = Environment::freeDiskSpace( $job_dir );
		if ( null !== $free && $free < $needed ) {
			return array(
				'code'    => 'om_disk_space',
				'message' => sprintf(
					/* translators: 1: space needed, 2: space free */
					__( 'Not enough free disk space to restore this backup: about %1$s is needed and %2$s is free. Nothing was changed.', 'migratex' ),
					Format::bytes( $needed ),
					Format::bytes( (int) $free )
				),
			);
		}

		// Files are moved from the job folder into wp-content. On another disk that is a copy, which needs room there too.
		if ( ! self::sameDisk( $job_dir, Paths::content() ) ) {
			$free_content = Environment::freeDiskSpace( Paths::content() );
			if ( null !== $free_content && $free_content < $payload + self::MIN_HEADROOM ) {
				return array(
					'code'    => 'om_disk_space',
					'message' => sprintf(
						/* translators: 1: space needed, 2: space free */
						__( 'Not enough free disk space in wp-content to restore this backup: about %1$s is needed and %2$s is free. Nothing was changed.', 'migratex' ),
						Format::bytes( $payload + self::MIN_HEADROOM ),
						Format::bytes( (int) $free_content )
					),
				);
			}
		}

		// Where the archive is unpacked first.
		if ( ! wp_mkdir_p( $job_dir ) || ! Environment::canWriteTo( $job_dir ) ) {
			return self::notWritable( 'wp-content/uploads/' . basename( Paths::root() ) );
		}

		// Where its files end up.
		$content = Paths::content();
		foreach ( array_unique( $roots ) as $root ) {
			$dir = '' === $root ? $content : $content . '/' . $root;

			// A folder that does not exist yet is created inside wp-content, so that must be writable.
			$target = is_dir( $dir ) ? $dir : $content;
			if ( ! Environment::canWriteTo( $target ) ) {
				return self::notWritable( 'wp-content' . ( is_dir( $dir ) && '' !== $root ? '/' . $root : '' ) );
			}
		}

		return null;
	}

	/**
	 * @return array{code:string,message:string}
	 */
	private static function notWritable( string $folder ): array {
		return array(
			'code'    => 'om_not_writable',
			'message' => sprintf(
				/* translators: %s: folder path */
				__( 'The folder %s is not writable by WordPress, so this backup cannot be restored here. Fix its permissions and try again. Nothing was changed.', 'migratex' ),
				$folder
			),
		);
	}

	private static function sameDisk( string $a, string $b ): bool {
		$device = static function ( string $path ) {
			while ( ! is_dir( $path ) && dirname( $path ) !== $path ) {
				$path = dirname( $path );
			}
			$stat = @stat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unknown means "assume the same disk".

			return is_array( $stat ) ? $stat['dev'] : null;
		};

		$da = $device( $a );
		$db = $device( $b );

		return null === $da || null === $db || $da === $db;
	}
}
