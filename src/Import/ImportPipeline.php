<?php

namespace MigrateX\Import;

use MigrateX\Database\TempTables;
use MigrateX\Import\Stage\AssembleStage;
use MigrateX\Import\Stage\DatabaseStage;
use MigrateX\Import\Stage\ExtractStage;
use MigrateX\Import\Stage\FilesStage;
use MigrateX\Import\Stage\FinalizeStage;
use MigrateX\Import\Stage\ReplaceStage;
use MigrateX\Import\Stage\UploadStage;
use MigrateX\Import\Stage\ValidateStage;
use MigrateX\Job\JobState;
use MigrateX\Job\Pipeline;
use MigrateX\Remote\PullJob;

/**
 * Upload, verify, extract, restore into scratch tables, rewrite, place files, swap.
 *
 * The live database is not modified until the very last statement, so a failure at
 * any earlier point leaves the site working.
 */
final class ImportPipeline implements Pipeline {

	public function stages(): array {
		return array(
			new UploadStage(),
			new AssembleStage(),
			new ExtractStage(),
			new ValidateStage(),
			new DatabaseStage(),
			new ReplaceStage(),
			new FilesStage(),
			new FinalizeStage(),
		);
	}

	/**
	 * Drops the scratch tables. Never touches omold_* tables: if those exist the swap
	 * already happened and they are the only copy of the previous database.
	 */
	public function abort( JobState $job ): void {
		global $wpdb;

		// A transfer from another site that failed or was cancelled: let the source delete its key now.
		PullJob::abort( $job );

		if ( $wpdb instanceof \wpdb ) {
			TempTables::dropAll( $wpdb, TempTables::TMP );
		}
	}
}
