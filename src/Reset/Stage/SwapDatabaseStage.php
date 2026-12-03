<?php

namespace MigrateX\Reset\Stage;

use MigrateX\Database\Connection;
use MigrateX\Database\Sql;
use MigrateX\Database\TableInfo;
use MigrateX\Database\TempTables;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Reset\ResetScope;
use MigrateX\Support\Logger;

/**
 * Makes the fresh database live: one RENAME TABLE statement moves every live table aside and
 * every prepared table into its place, so MySQL does all of it or none of it. Tables that
 * plugins had added under the same prefix go with the old set.
 *
 * Runs last, after the files have been dealt with, because it is the one step that cannot be
 * undone. If it fails, the site is exactly as it was.
 */
final class SwapDatabaseStage implements Stage {

	public function name(): string {
		return 'swap';
	}

	public function label(): string {
		return __( 'Switching to the fresh database…', 'migratex' );
	}

	public function weight(): int {
		return 10;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		global $wpdb;

		$scope = (string) $job->get( 'scope' );
		if ( ! ResetScope::runs( $scope, $this->name() ) ) {
			return $this->finish( $scope );
		}

		if ( ResetScope::blockedOnNetwork( (string) $job->get( 'scope' ) ) ) {
			return StageResult::fail( 'om_multisite_blocked', ResetScope::networkMessage( (string) $job->get( 'scope' ) ) );
		}

		$live    = $wpdb->base_prefix;
		$scratch = TempTables::listWithPrefix( $wpdb, TempTables::TMP );
		Logger::log( $job->id(), sprintf( 'Swap: %d prepared tables, %d set-aside tables, swapped flag %s.', count( $scratch ), count( TempTables::listWithPrefix( $wpdb, TempTables::OLD ) ), $job->get( 'swapped' ) ? 'set' : 'not set' ) );

		// No scratch tables left: an earlier request swapped them and was interrupted before it finished.
		// The set-aside copies of the old tables are the proof, even if the request died before it
		// could record the swap.
		if ( ! $scratch && ( $job->get( 'swapped' ) || TempTables::listWithPrefix( $wpdb, TempTables::OLD ) ) ) {
			$job->set( 'swapped', true );
			$budget->commit(); // before cleaning up: the set-aside tables are the only proof, and finish() drops them.

			return $this->finish( $scope );
		}
		if ( ! $scratch ) {
			return StageResult::fail( 'om_nothing_prepared', __( 'The fresh database is missing, so nothing was changed.', 'migratex' ) );
		}

		$conn  = new Connection( $wpdb );
		$pairs = array();
		foreach ( ( new TableInfo( $wpdb ) )->tables( $live ) as $table ) {
			$old = TempTables::oldName( $table );
			if ( null === $old ) {
				return StageResult::fail( 'om_table_name', sprintf( 'Table name too long to set aside: %s', $table ) );
			}
			$pairs[] = Sql::ident( $table ) . ' TO ' . Sql::ident( $old );
		}
		foreach ( $scratch as $table ) {
			$pairs[] = Sql::ident( $table ) . ' TO ' . Sql::ident( substr( $table, strlen( TempTables::TMP ) ) );
		}

		// One statement: every rename happens, or none does.
		if ( ! $conn->exec( 'RENAME TABLE ' . implode( ', ', $pairs ) ) ) {
			return StageResult::fail( 'om_swap', sprintf( 'Could not switch to the fresh database: %s. The site was left unchanged.', $conn->error() ) );
		}

		// Record it at once, before anything else can fail or be killed: with neither scratch tables nor
		// this flag, the next request could not tell a finished swap from one that never happened.
		$job->set( 'swapped', true );
		$budget->commit();
		Logger::log( $job->id(), 'Swap: tables renamed.' );

		return $this->finish( $scope );
	}

	private function finish( string $scope ): StageResult {
		global $wpdb;

		TempTables::dropAll( $wpdb, TempTables::OLD );
		wp_cache_flush();

		/**
		 * Fires when a Reset Hub tool has finished.
		 *
		 * @param string $scope plugins, themes, media, database or full.
		 */
		do_action( 'migratex_reset_complete', $scope );

		return StageResult::next();
	}
}
