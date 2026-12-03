<?php

namespace MigrateX\Reset;

use MigrateX\Database\TempTables;
use MigrateX\Job\JobState;
use MigrateX\Job\Pipeline;
use MigrateX\Reset\Stage\MediaStage;
use MigrateX\Reset\Stage\PluginsStage;
use MigrateX\Reset\Stage\PrepareDatabaseStage;
use MigrateX\Reset\Stage\SwapDatabaseStage;
use MigrateX\Reset\Stage\ThemesStage;

/**
 * Every Reset Hub tool is a pipeline of the same five stages; a stage that is not part of the
 * chosen tool (see ResetScope) finishes at once. The order matters for a full reset:
 *
 *   prepare   builds the fresh database in scratch tables. Nothing live is touched.
 *   media     empties uploads
 *   plugins   deletes plugins
 *   themes    deletes themes
 *   swap      the one atomic step that makes the fresh database live
 *
 * so everything that can fail halfway comes before the only step that cannot be undone.
 */
final class ResetPipeline implements Pipeline {

	public function stages(): array {
		return array(
			new PrepareDatabaseStage(),
			new MediaStage(),
			new PluginsStage(),
			new ThemesStage(),
			new SwapDatabaseStage(),
		);
	}

	/**
	 * A failed or cancelled reset drops the scratch tables it built. After the swap there is
	 * nothing to drop: the job is past the point of no return and cannot be cancelled.
	 */
	public function abort( JobState $job ): void {
		global $wpdb;

		if ( ! $job->get( 'swapped' ) ) {
			TempTables::dropAll( $wpdb, TempTables::TMP );
		}
	}
}
