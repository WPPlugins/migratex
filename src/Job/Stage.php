<?php

namespace MigrateX\Job;

/**
 * One step of a pipeline.
 *
 * run() must do a bounded amount of work, leave the cursor pointing at the first
 * unit NOT yet made durable, and be safe to call again after a crash. The runner
 * loops it until the budget is spent, so a stage may do one batch per call or
 * loop internally while $budget->exhausted() is false.
 */
interface Stage {

	/** Stable identifier stored in state.json. */
	public function name(): string;

	/** Translated, human-readable status line. */
	public function label(): string;

	/** Share of the overall progress bar. Only the ratios between stages matter. */
	public function weight(): int;

	public function run( JobState $job, Budget $budget ): StageResult;
}
