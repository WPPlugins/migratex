<?php

namespace MigrateX\Reset\Stage;

use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Reset\Purger;
use MigrateX\Reset\ResetScope;

/**
 * Deletes every plugin except MigrateX, and leaves MigrateX as the only active one.
 *
 * Plugins are removed by deleting their files, not by running their uninstall routines:
 * those are third-party code that may expect a working site, and the point of this tool is
 * to get rid of a plugin that misbehaves.
 */
final class PluginsStage implements Stage {

	public function name(): string {
		return 'plugins';
	}

	public function label(): string {
		return __( 'Removing plugins…', 'migratex' );
	}

	public function weight(): int {
		return 20;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		if ( ! ResetScope::runs( (string) $job->get( 'scope' ), $this->name() ) ) {
			return StageResult::next();
		}

		if ( ResetScope::blockedOnNetwork( (string) $job->get( 'scope' ) ) ) {
			return StageResult::fail( 'om_multisite_blocked', ResetScope::networkMessage( (string) $job->get( 'scope' ) ) );
		}

		$dir  = ResetScope::pluginsDir();
		$keep = ResetScope::pluginsToKeep();

		if ( ! is_dir( $dir . '/' . $keep[0] ) && ! is_file( $dir . '/' . $keep[0] ) ) {
			// Not "nothing to do": it means the plugin's own folder is not where WordPress says it is,
			// and deleting around a guess could remove it.
			return StageResult::fail( 'om_self_protection', __( 'MigrateX could not find its own folder, so no plugin was removed.', 'migratex' ) );
		}

		$before = (int) $job->cursor( 'total', 0 );
		if ( 0 === $before ) {
			$before = max( 1, Purger::remaining( $dir, $keep ) );
			$job->setCursor( 'total', $before );
		}

		$done = Purger::emptyDir( $dir, $keep, $budget );

		$left = Purger::remaining( $dir, $keep );
		$job->setStageProgress( min( 0.99, 1 - $left / $before ) );
		$job->setDetail( array( 'removed' => max( 0, $before - $left ), 'total' => $before ) );

		if ( ! $done ) {
			return StageResult::more();
		}

		// MigrateX stays active; every other plugin is gone.
		update_option( 'active_plugins', array( ResetScope::ownPluginFile() ) );
		delete_option( 'recently_activated' );

		return StageResult::next();
	}
}
