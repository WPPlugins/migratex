<?php

namespace MigrateX\Reset\Stage;

use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Reset\Purger;
use MigrateX\Reset\ResetScope;

/**
 * Empties the media library: the attachment records first (so the library is not left listing
 * files that are gone), then whatever else is in wp-content/uploads.
 *
 * MigrateX's backups folder is never touched; it is not "media", and it holds every archive.
 */
final class MediaStage implements Stage {

	private const BATCH = 25;

	public function name(): string {
		return 'media';
	}

	public function label(): string {
		return __( 'Cleaning up media…', 'migratex' );
	}

	public function weight(): int {
		return 25;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		global $wpdb;

		if ( ! ResetScope::runs( (string) $job->get( 'scope' ), $this->name() ) ) {
			return StageResult::next();
		}

		if ( ResetScope::blockedOnNetwork( (string) $job->get( 'scope' ) ) ) {
			return StageResult::fail( 'om_multisite_blocked', ResetScope::networkMessage( (string) $job->get( 'scope' ) ) );
		}

		$dir  = ResetScope::uploadsDir();
		$keep = ResetScope::uploadsToKeep();

		// ---- 1. the library entries, which also removes each one's files and thumbnails
		if ( ! $job->cursor( 'records_done' ) ) {
			$deleted = (int) $job->cursor( 'deleted', 0 );

			while ( ! $budget->exhausted() ) {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type = 'attachment' ORDER BY ID LIMIT %d", $wpdb->posts, self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Core table name; direct execution required for site migration/reset routines.
				if ( ! $ids ) {
					$job->setCursor( 'records_done', true );
					break;
				}
				foreach ( $ids as $id ) {
					if ( ! wp_delete_attachment( (int) $id, true ) ) {
						// Cannot be deleted (a plugin vetoed it, or it is not an attachment any more): remove the row
						// directly so the loop cannot spin on it.
						$wpdb->delete( $wpdb->posts, array( 'ID' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct execution required for site migration/reset routines.
						$wpdb->delete( $wpdb->postmeta, array( 'post_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct execution required for site migration/reset routines.
					}
					++$deleted;
				}
				$job->setCursor( 'deleted', $deleted );
				$job->setDetail( array( 'removed' => $deleted ) );
				$budget->commit();
				$budget->unit();
			}

			if ( ! $job->cursor( 'records_done' ) ) {
				$job->setStageProgress( 0.3 );

				return StageResult::more();
			}
			$budget->commit();
		}

		// ---- 2. the files
		$before = (int) $job->cursor( 'total', 0 );
		if ( 0 === $before ) {
			$before = max( 1, Purger::remaining( $dir, $keep ) );
			$job->setCursor( 'total', $before );
		}

		$done = Purger::emptyDir( $dir, $keep, $budget );

		$left = Purger::remaining( $dir, $keep );
		$job->setStageProgress( min( 0.99, 0.3 + 0.7 * ( 1 - $left / $before ) ) );
		$job->setDetail( array( 'removed' => (int) $job->cursor( 'deleted', 0 ), 'folders_left' => $left ) );

		return $done ? StageResult::next() : StageResult::more();
	}
}
