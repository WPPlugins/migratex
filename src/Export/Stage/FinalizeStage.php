<?php

namespace MigrateX\Export\Stage;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.rename_rename -- Chunked streaming of archives and dumps that can be gigabytes; WP_Filesystem would buffer whole files in memory; rename() is the atomic swap.

use MigrateX\Archive\ArchiveReader;
use MigrateX\Archive\ArchiveWriter;
use MigrateX\Filesystem\Paths;
use MigrateX\Filesystem\SafeFile;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Support\Format;

/**
 * Seals the archive with its end marker, moves it to the backups folder and
 * discards the scratch files.
 */
final class FinalizeStage implements Stage {

	public function name(): string {
		return 'finalize';
	}

	public function label(): string {
		return __( 'Creating archive package...', 'migratex' );
	}

	public function weight(): int {
		return 3;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		$dir   = Paths::job( $job->id() );
		$name  = (string) $job->get( 'archive_name' );
		$final = Paths::archives() . '/' . $name;
		$part  = $dir . '/archive.part';

		// A previous attempt may have died between the rename and the state save.
		if ( ! is_file( $part ) && is_file( $final ) ) {
			return $this->finish( $job, $final, $name );
		}

		$handle = SafeFile::openAppendLocked( $part, (int) $job->get( 'archive_offset', 0 ) );
		if ( null === $handle ) {
			$budget->endTick();

			return StageResult::more( 1500 ); // another request still has the archive open.
		}
		$writer = new ArchiveWriter( $handle );
		$writer->writeEof( (int) $job->get( 'archive_entries', 0 ) );
		$writer->flush();
		fclose( $handle );

		// Never hand out an archive that cannot be restored: walk every header once before sealing it.
		try {
			$this->selfCheck( $part, (int) $job->get( 'archive_entries', 0 ) );
		} catch ( \RuntimeException $e ) {
			return StageResult::fail( 'om_archive_invalid', $e->getMessage() );
		}

		if ( ! rename( $part, $final ) ) {
			return StageResult::fail( 'om_move', __( 'Cannot move the finished archive into the backups folder.', 'migratex' ) );
		}

		foreach ( array( 'dump.sql', 'inventory.ndjson' ) as $scratch ) {
			if ( is_file( $dir . '/' . $scratch ) ) {
				@unlink( $dir . '/' . $scratch ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}

		return $this->finish( $job, $final, $name );
	}

	/**
	 * Follows the header chain from the first entry to the end marker. Costs one small read per
	 * file, and turns an archive that would later fail to extract into an error right here.
	 *
	 * @throws \RuntimeException
	 */
	private function selfCheck( string $part, int $entries ): void {
		clearstatcache( true, $part );
		$size   = (int) filesize( $part );
		$handle = fopen( $part, 'rb' );
		if ( false === $handle ) {
			throw new \RuntimeException( 'Cannot re-read the finished archive to check it.' );
		}

		try {
			$reader = new ArchiveReader( $handle, $size );
			$reader->assertMagic();

			$offset = $reader->firstEntryOffset();
			$count  = 0;
			while ( true ) {
				$head = $reader->header( $offset );
				if ( \MigrateX\Archive\Format::TYPE_EOF === $head['type'] ) {
					break;
				}
				$offset = $head['next'];
				++$count;
			}

			if ( $head['next'] !== $size || $count !== $entries ) {
				throw new \RuntimeException( sprintf( 'The archive failed its self-check: found %d files in %d bytes, expected %d files. Nothing was saved; run the export again.', (int) $count, (int) $head['next'], (int) $entries ) );
			}
		} catch ( \RuntimeException $e ) {
			throw new \RuntimeException( 'The archive failed its self-check and was not saved: ' . esc_html( $e->getMessage() ) );
		} finally {
			fclose( $handle );
		}
	}

	private function finish( JobState $job, string $final, string $name ): StageResult {
		clearstatcache( true, $final );
		$size = (int) filesize( $final );

		$job->setResult(
			array(
				'file'       => $name,
				'size'       => $size,
				'size_human' => Format::bytes( $size ),
				'size_mb'    => round( $size / 1048576, 1 ),
				'site_name'  => (string) $job->get( 'site_name', '' ),
				'site_slug'  => (string) $job->get( 'site_slug', 'site' ),
				'ext'        => MIGRATEX_ARCHIVE_EXT,
				'files'      => (int) $job->get( 'inv_files', 0 ),
				'created'    => time(),
			)
		);

		return StageResult::next();
	}
}
