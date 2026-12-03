<?php

namespace MigrateX\Export\Stage;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Chunked streaming of archives and dumps that can be gigabytes; WP_Filesystem would buffer whole files in memory.

use MigrateX\Archive\ArchiveConflictException;
use MigrateX\Archive\ArchiveWriter;
use MigrateX\Filesystem\Paths;
use MigrateX\Filesystem\SafeFile;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Support\Environment;
use MigrateX\Support\Logger;

/**
 * Copies the inventoried files into archive.part, in blocks, across as many ticks as it takes.
 *
 * Cursor:
 *   inv     byte offset in inventory.ndjson of the next line to read
 *   arc     committed length of archive.part
 *   entry   the file being copied, or null: {name, src, size, done, start, end, next_inv}
 *   entries files completed so far
 *   bytes   payload bytes completed so far
 *
 * A file that is still growing is archived at the size it had when it was listed.
 * A file that vanishes or shrinks mid-copy is dropped and the archive is cut back to
 * where that entry began, so the archive never holds a short entry.
 */
final class ArchiveStage implements Stage {

	private const MAX_CONFLICTS = 40;

	public function name(): string {
		return 'archive';
	}

	public function label(): string {
		return __( 'Archiving files...', 'migratex' );
	}

	public function weight(): int {
		return 62;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		$dir = Paths::job( $job->id() );

		$arc_offset = (int) $job->cursor( 'arc', (int) $job->get( 'archive_offset', 0 ) );
		// Locks the archive itself before anything is cut back, so a second tick for this job (a retried
		// request while the first is still writing) backs off instead of truncating the file under it.
		$archive = SafeFile::openAppendLocked( $dir . '/archive.part', $arc_offset );
		if ( null === $archive ) {
			return $this->backOff( $job, $budget, 'the archive is being written by another request' );
		}
		$writer    = new ArchiveWriter( $archive );
		$inventory = fopen( $dir . '/inventory.ndjson', 'rb' );
		if ( false === $inventory ) {
			fclose( $archive );
			return StageResult::fail( 'om_inventory', __( 'The file list is missing.', 'migratex' ) );
		}

		$block   = Environment::copyBlockBytes();
		$entry   = $job->cursor( 'entry' );
		$entries = (int) $job->cursor( 'entries', 0 );
		$bytes   = (int) $job->cursor( 'bytes', 0 );
		$next    = (int) $job->cursor( 'inv', 0 );
		$source  = null;
		$more    = true;

		try {
			while ( ! $budget->exhausted() ) {
				if ( null === $entry ) {
					fseek( $inventory, $next );
					$line = fgets( $inventory );

					if ( false === $line ) {
						$more = false;
						break;
					}

					$item = json_decode( $line, true );
					$next_inv = (int) ftell( $inventory );

					if ( ! is_array( $item ) || ! isset( $item['a'], $item['f'], $item['s'] ) ) {
						$next = $next_inv;
						continue;
					}

					clearstatcache( true, (string) $item['f'] );
					$size = @filesize( (string) $item['f'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( false === $size || ! is_readable( (string) $item['f'] ) ) {
						Logger::log( $job->id(), 'Skipped (unreadable): ' . $item['a'] );
						$next = $next_inv;
						continue;
					}

					$entry = array(
						'name'     => (string) $item['a'],
						'src'      => (string) $item['f'],
						'size'     => (int) $size,
						'done'     => 0,
						'start'    => $writer->offset(),
						'next_inv' => $next_inv,
					);
					$writer->beginEntry( $entry['name'], $entry['size'], (int) ( $item['m'] ?? 0 ) );
					$entry['end'] = $writer->offset() + $entry['size']; // where the file must end once the payload is written.
					$writer->assertExclusive();
				}

				if ( null === $source ) {
					$source = fopen( $entry['src'], 'rb' );
					if ( false !== $source ) {
						fseek( $source, $entry['done'] );
					}
				}

				$abandon = false === $source;

				while ( ! $abandon && $entry['done'] < $entry['size'] && ! $budget->exhausted() ) {
					$want = (int) min( $block, $entry['size'] - $entry['done'] );
					$data = fread( $source, $want );

					if ( false === $data || strlen( $data ) !== $want ) {
						$abandon = true;
						break;
					}

					$writer->write( $data );
					$writer->assertExclusive();
					$entry['done'] += $want;
					$this->report( $job, $entries, $bytes, $entry ); // so a heartbeat in the middle of a big file shows its bytes moving.
					$budget->unit();
				}

				if ( $abandon ) {
					Logger::log( $job->id(), 'Dropped (changed while archiving): ' . $entry['name'] );
					$writer->truncateTo( (int) $entry['start'] );
					$next  = (int) $entry['next_inv'];
					$entry = null;
					$this->closeSource( $source );
					$source = null;
				} elseif ( $entry['done'] >= $entry['size'] ) {
					if ( isset( $entry['end'] ) ) {
						$writer->assertOffset( (int) $entry['end'], (string) $entry['name'] );
					}
					++$entries;
					$bytes += $entry['size'];
					$next   = (int) $entry['next_inv'];
					$entry  = null;
					$this->closeSource( $source );
					$source = null;
				}

				// The entry state and the archive length always describe the same moment.
				$budget->unit();
				$writer->flush();
				$job->setCursor( 'arc', $writer->offset() );
				$job->setCursor( 'entry', $entry );
				$job->setCursor( 'inv', $next );
				$job->setCursor( 'entries', $entries );
				$job->setCursor( 'bytes', $bytes );

				$this->report( $job, $entries, $bytes, $entry );
			}

		} catch ( ArchiveConflictException $e ) {
			$this->closeSource( $source );
			fclose( $inventory );
			fclose( $archive );

			return $this->backOff( $job, $budget, $e->getMessage() );
		}

		$this->closeSource( $source );
		fclose( $inventory );

		if ( $more ) {
			fclose( $archive );
			return StageResult::more();
		}

		$writer->flush();
		$job->set( 'archive_offset', $writer->offset() );
		$job->set( 'archive_entries', (int) $job->get( 'archive_entries', 0 ) + $entries );
		$job->set( 'archive_payload_bytes', $bytes );
		fclose( $archive );

		return StageResult::next();
	}

	/**
	 * Another request is writing this job's archive. Nothing was changed; end this turn and let the
	 * browser come back, giving up only if it keeps happening.
	 */
	private function backOff( JobState $job, Budget $budget, string $why ): StageResult {
		$conflicts = (int) $job->get( 'archive_conflicts', 0 ) + 1;
		$job->set( 'archive_conflicts', $conflicts );
		Logger::log( $job->id(), 'Archive writer backed off (' . $conflicts . '): ' . $why );

		if ( $conflicts > self::MAX_CONFLICTS ) {
			return StageResult::fail( 'om_archive_busy', __( 'Another process keeps writing to this export. Cancel it and run the export again.', 'migratex' ) );
		}

		$budget->endTick();

		return StageResult::more( 1500 );
	}

	/**
	 * @param resource|false|null $source
	 */
	private function closeSource( $source ): void {
		if ( is_resource( $source ) ) {
			fclose( $source );
		}
	}

	/**
	 * @param array<string,mixed>|null $entry
	 */
	private function report( JobState $job, int $entries, int $bytes, ?array $entry ): void {
		$total_bytes = max( 1, (int) $job->get( 'inv_bytes', 0 ) );
		$done        = $bytes + ( $entry ? (int) $entry['done'] : 0 );

		$job->setStageProgress( min( 0.99, $done / $total_bytes ) );
		$job->setDetail(
			array(
				'files'       => $entries,
				'total_files' => (int) $job->get( 'inv_files', 0 ),
				'bytes'       => $done,
				'total_bytes' => (int) $job->get( 'inv_bytes', 0 ),
				'file'        => $entry ? $entry['name'] : '',
			)
		);
	}
}
