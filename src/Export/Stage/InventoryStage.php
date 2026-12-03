<?php

namespace MigrateX\Export\Stage;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Chunked streaming of archives and dumps that can be gigabytes; WP_Filesystem would buffer whole files in memory.

use MigrateX\Archive\FileInventory;
use MigrateX\Archive\Format;
use MigrateX\Export\ExportOptions;
use MigrateX\Filesystem\Paths;
use MigrateX\Filesystem\SafeFile;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;

/**
 * Lists every file to archive into inventory.ndjson. The database dump is line one,
 * so it lands right after package.json in the archive.
 */
final class InventoryStage implements Stage {

	public function name(): string {
		return 'inventory';
	}

	public function label(): string {
		return __( 'Scanning files...', 'migratex' );
	}

	public function weight(): int {
		return 8;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		$dir  = Paths::job( $job->id() );
		$path = $dir . '/inventory.ndjson';
		$out  = SafeFile::openAppend( $path, (int) $job->cursor( 'offset', 0 ) );

		if ( null === $job->cursor( 'scan' ) ) {
			clearstatcache( true, $dir . '/dump.sql' );
			$dump_size = (int) filesize( $dir . '/dump.sql' );

			$line = wp_json_encode(
				array(
					'a' => Format::DATABASE,
					'f' => $dir . '/dump.sql',
					's' => $dump_size,
					'm' => time(),
				),
				JSON_UNESCAPED_SLASHES
			);
			SafeFile::writeAll( $out, $line . "\n" );

			$scan          = FileInventory::newCursor( Paths::content(), ExportOptions::fromArray( (array) $job->get( 'options', array() ) ) );
			$scan['files'] = 1;
			$scan['bytes'] = $dump_size;
			$job->setCursor( 'scan', $scan );
		}

		$scan      = (array) $job->cursor( 'scan' );
		$inventory = new FileInventory( Paths::content() );
		$complete  = $inventory->scan( $scan, $out, $budget );

		fflush( $out );
		$job->setCursor( 'scan', $scan );
		$job->setCursor( 'offset', (int) ftell( $out ) );
		fclose( $out );

		$job->setDetail(
			array(
				'files' => (int) $scan['files'],
				'bytes' => (int) $scan['bytes'],
			)
		);

		if ( ! $complete ) {
			// The total is unknown while scanning; creep towards (never reach) the end.
			$job->setStageProgress( min( 0.95, 1 - 1 / ( 1 + $scan['files'] / 5000 ) ) );

			return StageResult::more();
		}

		$job->set( 'inv_files', (int) $scan['files'] );
		$job->set( 'inv_bytes', (int) $scan['bytes'] );

		return StageResult::next();
	}
}
