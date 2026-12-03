<?php

namespace MigrateX\Reset\Stage;

use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Reset\Purger;
use MigrateX\Reset\ResetScope;

/**
 * Deletes every theme except WordPress's default one and switches the site to it.
 *
 * The default theme is chosen and checked before anything is deleted. With none installed the
 * stage fails untouched rather than leave the site with no theme.
 */
final class ThemesStage implements Stage {

	public function name(): string {
		return 'themes';
	}

	public function label(): string {
		return __( 'Resetting themes…', 'migratex' );
	}

	public function weight(): int {
		return 10;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		if ( ! ResetScope::runs( (string) $job->get( 'scope' ), $this->name() ) ) {
			return StageResult::next();
		}

		if ( ResetScope::blockedOnNetwork( (string) $job->get( 'scope' ) ) ) {
			return StageResult::fail( 'om_multisite_blocked', ResetScope::networkMessage( (string) $job->get( 'scope' ) ) );
		}

		$default = ResetScope::defaultTheme();
		if ( null === $default ) {
			return StageResult::fail( 'om_no_default_theme', __( 'No default WordPress theme is installed to fall back to, so no theme was removed. Install one (for example Twenty Twenty-Five) and try again.', 'migratex' ) );
		}

		$dir  = ResetScope::themesDir();
		$keep = array( $default, 'index.php' );

		$before = (int) $job->cursor( 'total', 0 );
		if ( 0 === $before ) {
			$before = max( 1, Purger::remaining( $dir, $keep ) );
			$job->setCursor( 'total', $before );
			$job->set( 'removed_themes', array_values( array_diff( (array) scandir( $dir ), array( '.', '..' ), $keep ) ) );
		}

		$done = Purger::emptyDir( $dir, $keep, $budget );

		$left = Purger::remaining( $dir, $keep );
		$job->setStageProgress( min( 0.99, 1 - $left / $before ) );
		$job->setDetail( array( 'removed' => max( 0, $before - $left ), 'total' => $before ) );

		if ( ! $done ) {
			return StageResult::more();
		}

		update_option( 'template', $default );
		update_option( 'stylesheet', $default );
		delete_option( 'theme_switched' );
		foreach ( (array) $job->get( 'removed_themes', array() ) as $slug ) {
			delete_option( 'theme_mods_' . $slug );
		}
		wp_clean_themes_cache();

		return StageResult::next();
	}
}
