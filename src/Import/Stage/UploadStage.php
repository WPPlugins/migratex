<?php

namespace MigrateX\Import\Stage;

use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Remote\PullJob;

/**
 * The browser-driven upload: nothing happens server-side on a tick, and ChunkReceiver advances the job
 * once the last chunk arrives. For a job that pulls the backup from another site (site-to-site) the server
 * does the fetching itself, one slice per tick, into the same file.
 */
final class UploadStage implements Stage {

	public function name(): string {
		return 'upload';
	}

	public function label(): string {
		return __( 'Uploading archive…', 'migratex' );
	}

	public function weight(): int {
		return 25;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		if ( '' !== (string) $job->get( 'remote_url', '' ) ) {
			return PullJob::step( $job, $budget );
		}

		return StageResult::wait();
	}
}
