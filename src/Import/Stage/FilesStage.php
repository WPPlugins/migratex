<?php

namespace MigrateX\Import\Stage;

use MigrateX\Archive\Format;
use MigrateX\Filesystem\Mover;
use MigrateX\Filesystem\Paths;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;

/**
 * Puts the extracted media and language files where WordPress expects them.
 *
 * Only data is placed here. Themes, plugins and must-use plugins are code: moving
 * them while the old database is still live would run the new code under the old
 * settings, so they stay in staging until FinalizeStage has switched the database
 * (see FinalizeStage::CODE_ROOTS).
 *
 * Cursor:
 *   tasks  relative paths under wp-content, e.g. "uploads/2024"
 *   i      index of the next task
 */
final class FilesStage implements Stage {

	/** Data folders that are safe to replace before the database swap. */
	private const DATA_ROOTS = array( 'languages', 'uploads' );

	public function name(): string {
		return 'files';
	}

	public function label(): string {
		return __( 'Restoring media files…', 'migratex' );
	}

	public function weight(): int {
		return 14;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		$dir     = Paths::job( $job->id() );
		$staging = $dir . '/staging/' . Format::CONTENT_DIR;
		$content = Paths::content();
		$trash   = $dir . '/trash';

		if ( null === $job->cursor( 'tasks' ) ) {
			$job->setCursor( 'tasks', Mover::plan( $staging, (array) apply_filters( 'migratex_import_roots', self::DATA_ROOTS ) ) );
			$job->setCursor( 'i', 0 );
		}

		$tasks = (array) $job->cursor( 'tasks', array() );
		$index = (int) $job->cursor( 'i', 0 );

		try {
			while ( $index < count( $tasks ) && ! $budget->exhausted() ) {
				$relative = (string) $tasks[ $index ];
				Mover::place( $staging . '/' . $relative, $content . '/' . $relative, $trash, $content, $job->id() );

				++$index;
				$job->setCursor( 'i', $index );
				$job->setStageProgress( $index / max( 1, count( $tasks ) ) );
				$job->setDetail(
					array(
						'item'  => $relative,
						'done'  => $index,
						'total' => count( $tasks ),
					)
				);
				$budget->commit();
				$budget->unit();
			}
		} catch ( \RuntimeException $e ) {
			return StageResult::fail( 'om_files', $e->getMessage() );
		}

		return $index < count( $tasks ) ? StageResult::more() : StageResult::next();
	}
}
