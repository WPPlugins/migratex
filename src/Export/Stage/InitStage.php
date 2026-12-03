<?php

namespace MigrateX\Export\Stage;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Chunked streaming of archives and dumps that can be gigabytes; WP_Filesystem would buffer whole files in memory.

use MigrateX\Archive\ArchiveWriter;
use MigrateX\Filesystem\Paths;
use MigrateX\Filesystem\SafeFile;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Support\PackageInfo;

/**
 * Prepares the workspace and starts the archive with its package.json, so an
 * importer can read where the site came from before touching any other byte.
 */
final class InitStage implements Stage {

	public function name(): string {
		return 'init';
	}

	public function label(): string {
		return __( 'Preparing export...', 'migratex' );
	}

	public function weight(): int {
		return 2;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		if ( ! Paths::ensureStorage() ) {
			return StageResult::fail( 'om_storage', __( 'Cannot create the backup folder inside wp-content/uploads. Check its permissions.', 'migratex' ) );
		}

		$package = PackageInfo::build( (array) $job->get( 'options', array() ) );
		$json    = wp_json_encode( $package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		// Recreated from scratch every time, so a retry after a crash cannot leave stale bytes.
		$handle = SafeFile::openAppend( Paths::job( $job->id() ) . '/archive.part', 0 );
		$writer = new ArchiveWriter( $handle );
		$writer->writeMagic();
		$writer->addString( \MigrateX\Archive\Format::PACKAGE, (string) $json );
		$writer->flush();

		$job->set( 'archive_offset', $writer->offset() );
		$job->set( 'archive_entries', 1 );
		$job->set( 'site_name', $package['site_name'] );
		$job->set( 'site_slug', $this->slug( (string) $package['site_name'] ) );
		$job->set( 'archive_name', $this->fileName( (string) $package['site_name'] ) );
		fclose( $handle );

		return StageResult::next();
	}

	/**
	 * Readable, and safe on every filesystem and in a download header. The last part is a 128-bit random
	 * token (32 hex characters), so the name of a finished backup cannot be guessed.
	 */
	private function fileName( string $site_name ): string {
		return sprintf( '%s-%s-%s.%s', $this->slug( $site_name ), gmdate( 'Ymd-His' ), bin2hex( random_bytes( 16 ) ), MIGRATEX_ARCHIVE_EXT );
	}

	private function slug( string $site_name ): string {
		$slug = sanitize_title( $site_name );

		return '' === $slug ? 'site' : substr( $slug, 0, 40 );
	}
}
