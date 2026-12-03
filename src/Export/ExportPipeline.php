<?php

namespace MigrateX\Export;

use MigrateX\Export\Stage\ArchiveStage;
use MigrateX\Export\Stage\DatabaseStage;
use MigrateX\Export\Stage\FinalizeStage;
use MigrateX\Export\Stage\InitStage;
use MigrateX\Export\Stage\InventoryStage;
use MigrateX\Filesystem\Paths;
use MigrateX\Filesystem\SafeFile;
use MigrateX\Job\JobState;
use MigrateX\Job\Pipeline;

final class ExportPipeline implements Pipeline {

	public function stages(): array {
		return array(
			new InitStage(),
			new DatabaseStage(),
			new InventoryStage(),
			new ArchiveStage(),
			new FinalizeStage(),
		);
	}

	/**
	 * A failed or cancelled export must not leave gigabytes of half-built archive behind.
	 */
	public function abort( JobState $job ): void {
		$dir = Paths::job( $job->id() );

		foreach ( array( 'archive.part', 'dump.sql', 'inventory.ndjson' ) as $scratch ) {
			SafeFile::deleteTree( $dir . '/' . $scratch );
		}
	}
}
