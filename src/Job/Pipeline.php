<?php

namespace MigrateX\Job;

interface Pipeline {

	/**
	 * Ordered stages. The first one is where a new job starts.
	 *
	 * @return Stage[]
	 */
	public function stages(): array;

	/**
	 * Called once when a job fails or is cancelled, to undo anything outside the
	 * job directory (for example temporary database tables).
	 */
	public function abort( JobState $job ): void;
}
