<?php

namespace MigrateX\Import\Stage;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Chunked streaming of archives and dumps that can be gigabytes; WP_Filesystem would buffer whole files in memory.

use MigrateX\Archive\ArchiveReader;
use MigrateX\Archive\Format;
use MigrateX\Filesystem\Paths;
use MigrateX\Import\Preflight;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;

/**
 * Confirms the upload is a complete, readable archive before anything is extracted,
 * and reads package.json so incompatibilities surface now rather than mid-restore.
 */
final class AssembleStage implements Stage {

	private const MAX_PACKAGE_BYTES = 1048576;

	public function name(): string {
		return 'assemble';
	}

	public function label(): string {
		return __( 'Verifying archive…', 'migratex' );
	}

	public function weight(): int {
		return 2;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		try {
			$path = Paths::importArchive( $job );
		} catch ( \RuntimeException $e ) {
			return StageResult::fail( 'om_bad_source', $e->getMessage() );
		}
		clearstatcache( true, $path );

		$expected = (int) $job->get( 'size', 0 );
		$actual   = is_file( $path ) ? (int) filesize( $path ) : -1;

		if ( $actual !== $expected ) {
			return StageResult::fail(
				'om_size_mismatch',
				sprintf(
					/* translators: 1: received bytes, 2: expected bytes */
					__( 'The uploaded file is %1$s bytes but %2$s were expected.', 'migratex' ),
					number_format_i18n( max( 0, $actual ) ),
					number_format_i18n( $expected )
				)
			);
		}

		// An upload is only complete when every chunk was stored. The size alone cannot show that: the
		// working file is sparse, so a missing chunk leaves a hole of zeros of the right overall length.
		// ChunkReceiver records the count when the last chunk lands; backups taken from the library have none.
		$total    = (int) $job->get( 'total_chunks', 0 );
		$received = $job->get( 'chunks_received' );
		if ( $total > 0 && null !== $received && (int) $received !== $total ) {
			return StageResult::fail( 'om_size_mismatch', __( 'Some parts of the upload are missing. Cancel and upload the file again.', 'migratex' ) );
		}

		$handle = fopen( $path, 'rb' );
		if ( false === $handle ) {
			return StageResult::fail( 'om_read', __( 'Cannot read the uploaded archive.', 'migratex' ) );
		}

		$package = null;
		try {
			$reader = new ArchiveReader( $handle, $actual );
			$reader->assertMagic();
			$reader->assertEndMarker();

			$first = $reader->header( $reader->firstEntryOffset() );
			if ( Format::PACKAGE !== $first['name'] || $first['size'] > self::MAX_PACKAGE_BYTES ) {
				return StageResult::fail( 'om_no_package', __( 'The archive has no package.json at its start.', 'migratex' ) );
			}

			$reader->seek( $first['data'] );
			$package = json_decode( (string) fread( $handle, $first['size'] ), true );

			// Follow every entry header from start to end marker, so damage anywhere in the file is found now,
			// before a byte is extracted. It reads one small header per file and stops for the next request
			// when time runs out, so a large archive never holds up a single one.
			$walk = $this->walk( $job, $reader, $budget, $actual );
			if ( $walk instanceof StageResult ) {
				return $walk;
			}
		} catch ( \RuntimeException $e ) {
			return StageResult::fail( 'om_bad_archive', $e->getMessage() );
		} finally {
			fclose( $handle );
		}

		if ( ! is_array( $package ) ) {
			return StageResult::fail( 'om_bad_package', __( 'The archive metadata is unreadable.', 'migratex' ) );
		}

		// The archive is sound. Before anything is extracted, check that this server can take it.
		$problem = Preflight::check( Paths::job( $job->id() ), (int) $job->get( 'payload_bytes', 0 ), (array) $job->get( 'payload_roots', array() ) );
		if ( null !== $problem ) {
			return StageResult::fail( $problem['code'], $problem['message'] );
		}

		$job->set( 'package', $package );

		return StageResult::next();
	}

	/**
	 * Walks the entry headers, resuming from the cursor, and records what the archive holds.
	 *
	 * @return StageResult|null A failure, or more() when it has to continue in the next request; null when the walk is complete.
	 * @throws \RuntimeException On a damaged header.
	 */
	private function walk( JobState $job, ArchiveReader $reader, Budget $budget, int $size ): ?StageResult {
		$offset  = (int) $job->cursor( 'walk', $reader->firstEntryOffset() );
		$entries = (int) $job->cursor( 'walk_entries', 0 );
		$bytes   = (int) $job->cursor( 'walk_bytes', 0 );
		$roots   = (array) $job->cursor( 'walk_roots', array() );
		$steps   = 0;

		while ( true ) {
			$head = $reader->header( $offset );

			if ( Format::TYPE_EOF === $head['type'] ) {
				if ( (int) $head['count'] !== $entries ) {
					return StageResult::fail( 'om_count', __( 'The archive entry count does not match; it is damaged.', 'migratex' ) );
				}
				break;
			}

			if ( Format::TYPE_FILE !== $head['type'] ) {
				return StageResult::fail( 'om_entry_type', __( 'The archive contains an unknown entry type.', 'migratex' ) );
			}

			if ( ! Format::isSafeName( $head['name'] ) || ! Format::isAllowedName( $head['name'] ) ) {
				return StageResult::fail( 'om_unsafe_entry', __( 'The archive contains an unsafe file path and was rejected.', 'migratex' ) );
			}

			// Which wp-content folders will receive files: 'plugins', 'uploads', ... or '' for wp-content itself.
			if ( 0 === strpos( $head['name'], Format::CONTENT_DIR . '/' ) ) {
				$parts = explode( '/', $head['name'] );
				$roots[ count( $parts ) > 2 ? $parts[1] : '' ] = true;
			}

			++$entries;
			$bytes += $head['size'];
			$offset = $head['next'];

			if ( 0 === ++$steps % 500 ) {
				$job->setStageProgress( min( 0.99, $offset / max( 1, $size ) ) );
				$job->setDetail(
					array(
						'files'       => $entries,
						'bytes'       => $offset,
						'total_bytes' => $size,
					)
				);
				$budget->unit();
				if ( $budget->exhausted() ) {
					$job->setCursor( 'walk', $offset );
					$job->setCursor( 'walk_entries', $entries );
					$job->setCursor( 'walk_bytes', $bytes );
					$job->setCursor( 'walk_roots', $roots );
					$job->setStageProgress( min( 0.99, $offset / max( 1, $size ) ) );
					return StageResult::more();
				}
			}
		}

		$job->set( 'payload_bytes', $bytes );
		$job->set( 'payload_roots', array_map( 'strval', array_keys( $roots ) ) );
		$job->setDetail( array( 'files' => $entries ) );

		return null;
	}
}
