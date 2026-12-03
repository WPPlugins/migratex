<?php

namespace MigrateX\Import\Stage;

use MigrateX\Archive\Format;
use MigrateX\Database\Connection;
use MigrateX\Database\Sql;
use MigrateX\Database\TableInfo;
use MigrateX\Database\TempTables;
use MigrateX\Filesystem\Maintenance;
use MigrateX\Filesystem\Mover;
use MigrateX\Filesystem\Paths;
use MigrateX\Filesystem\SafeFile;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Support\Logger;

/**
 * Last stage: makes the restored site live. In this order:
 *
 *  1. Clear the working files (multi-tick, harmless to repeat; the live site is untouched).
 *  2. Enter maintenance mode, then swap the restored database in, atomically.
 *  3. Only now put the restored themes, plugins and must-use plugins in place.
 *  4. Flush caches and leave maintenance mode.
 *  5. Drop the previous tables, tidy up and report completion.
 *
 * Code goes after the swap on purpose. Until step 2 finishes, WordPress is still running
 * the old database, whose settings name the old plugins and theme; replacing those
 * folders earlier would load new code under old settings.
 *
 * Steps 2 to 4 run inside one request and inside maintenance mode (see Maintenance), so
 * the interval in which the database and the code disagree is invisible to everyone
 * else: other requests get a 503 instead of running mismatched code. Maintenance mode
 * is released in a `finally` block, so an exception cannot leave the site offline.
 *
 * The swap replaces the users table, which can invalidate the admin's session. Anything
 * slow therefore happens in step 1, and after the swap the job is flagged `swapped`:
 * it can no longer be cancelled (that would leave the new database with the old code)
 * and any administrator may resume it.
 */
final class FinalizeStage implements Stage {

	/** Folders that hold executable code. Placed only after the database swap. */
	public const CODE_ROOTS = array( 'themes', 'plugins', 'mu-plugins' );

	public function name(): string {
		return 'finalize';
	}

	public function label(): string {
		return __( 'Finishing up…', 'migratex' );
	}

	public function weight(): int {
		return 11;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		if ( ! $job->get( 'swapped' ) ) {
			try {
				if ( ! $this->clearWorkingFiles( $job, $budget ) ) {
					$job->setStageProgress( 0.3 );
					return StageResult::more();
				}
			} catch ( \RuntimeException $e ) {
				return StageResult::fail( 'om_cleanup', $e->getMessage() );
			}
		}

		$maintenance = new Maintenance();

		try {
			if ( ! $job->get( 'swapped' ) ) {
				$failure = $this->swap( $job, $maintenance );
				if ( null !== $failure ) {
					return $failure;
				}

				$job->set( 'swapped', true );
				$budget->commit();

				$this->afterSwap();

				/**
				 * Fires right after the restored database went live and before any restored
				 * theme or plugin is placed. Maintenance mode is on while it runs.
				 */
				do_action( 'migratex_tables_swapped', $job );
			} else {
				// Resuming after an interruption: the window is open again until the code is in.
				$this->enterMaintenance( $job, $maintenance );
			}

			$placed = $this->placeCode( $job, $maintenance );
			$this->flushCaches( $job, $placed );
		} catch ( \Throwable $e ) {
			Logger::log( $job->id(), sprintf( 'Finalize failed after %s: %s', $job->get( 'swapped' ) ? 'the swap' : 'starting', $e->getMessage() ) );

			return StageResult::fail( 'om_finalize', $this->failureMessage( $job, $e ) );
		} finally {
			// Runs on success, on a returned failure and on an exception alike.
			$maintenance->disable();
		}

		return $this->finish( $job, $budget );
	}

	private function failureMessage( JobState $job, \Throwable $e ): string {
		if ( ! $job->get( 'swapped' ) ) {
			return $e->getMessage();
		}

		return sprintf(
			/* translators: 1: error, 2: folder holding the files that were not copied */
			__( 'The restored database is already live, but not every theme or plugin could be copied: %1$s. The restored files are kept for 24 hours in %2$s.', 'migratex' ),
			$e->getMessage(),
			'wp-content/uploads/' . basename( Paths::root() ) . '/jobs/' . $job->id() . '/staging/wp-content'
		);
	}

	/**
	 * Removes the uploaded file, the SQL and everything extracted except the code
	 * folders still waiting to be installed.
	 *
	 * @return bool True when nothing is left to remove.
	 * @throws \RuntimeException
	 */
	private function clearWorkingFiles( JobState $job, Budget $budget ): bool {
		$dir     = Paths::job( $job->id() );
		$staging = $dir . '/staging';

		foreach ( array( $dir . '/upload.part', $dir . '/trash', $staging . '/' . Format::DATABASE, $staging . '/' . Format::PACKAGE ) as $path ) {
			if ( ! SafeFile::deleteTree( $path, $budget ) ) {
				return false;
			}
		}

		// Anything under wp-content that is not code (already placed by FilesStage, or unknown).
		$content = $staging . '/' . Format::CONTENT_DIR;
		if ( is_dir( $content ) ) {
			foreach ( scandir( $content ) as $entry ) {
				if ( '.' === $entry || '..' === $entry || in_array( $entry, self::CODE_ROOTS, true ) ) {
					continue;
				}
				if ( ! SafeFile::deleteTree( $content . '/' . $entry, $budget ) ) {
					return false;
				}
			}
		}

		return true;
	}

	private function enterMaintenance( JobState $job, Maintenance $maintenance ): void {
		if ( ! $maintenance->enable() ) {
			// Narrowing the race is best effort; the restore must not fail because ABSPATH is read-only.
			Logger::log( $job->id(), 'Maintenance mode unavailable (.maintenance exists or the site root is not writable); continuing without it.' );
		}
	}

	private function swap( JobState $job, Maintenance $maintenance ): ?StageResult {
		global $wpdb;

		$dst     = (string) $job->get( 'dst_prefix' );
		$conn    = new Connection( $wpdb );
		$info    = new TableInfo( $wpdb );
		$scratch = TempTables::listWithPrefix( $wpdb, TempTables::TMP );

		// No scratch tables: a previous attempt already swapped and was interrupted afterwards.
		if ( ! $scratch ) {
			$this->enterMaintenance( $job, $maintenance );

			return null;
		}

		foreach ( array( 'options', 'users', 'usermeta' ) as $required ) {
			if ( ! in_array( TempTables::TMP . $dst . $required, $scratch, true ) ) {
				return StageResult::fail( 'om_incomplete_database', __( 'The restored database is incomplete; the site was left unchanged.', 'migratex' ) );
			}
		}

		$pairs = array();
		foreach ( $info->tables( $dst ) as $live ) {
			$old = TempTables::oldName( $live );
			if ( null === $old ) {
				return StageResult::fail( 'om_table_name', sprintf( 'Table name too long to back up: %s', $live ) );
			}
			$pairs[] = Sql::ident( $live ) . ' TO ' . Sql::ident( $old );
		}
		foreach ( $scratch as $tmp ) {
			$pairs[] = Sql::ident( $tmp ) . ' TO ' . Sql::ident( substr( $tmp, strlen( TempTables::TMP ) ) );
		}

		// Everything is prepared; the next statement is the moment the database and the code
		// stop agreeing, so maintenance mode starts here, immediately before it.
		$this->enterMaintenance( $job, $maintenance );

		// One statement, so MySQL performs every rename atomically or none of them.
		if ( ! $conn->exec( 'RENAME TABLE ' . implode( ', ', $pairs ) ) ) {
			return StageResult::fail( 'om_swap', sprintf( 'Could not switch to the restored database: %s. The site was left unchanged.', $conn->error() ) );
		}

		return null;
	}

	/**
	 * Runs against the freshly swapped-in tables.
	 */
	private function afterSwap(): void {
		global $wpdb;

		$wpdb->flush();
		wp_cache_flush();

		// The imported site will not list this plugin as active unless it was installed
		// there too. Keep it active so the user is not left without the tool.
		$own    = plugin_basename( MIGRATEX_FILE );
		$active = (array) get_option( 'active_plugins', array() );
		if ( ! in_array( $own, $active, true ) ) {
			$active[] = $own;
			update_option( 'active_plugins', array_values( $active ) );
		}

		// Forces WordPress to rebuild permalinks on the next request.
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Moves the restored themes, plugins and mu-plugins into wp-content.
	 *
	 * The database is already live, so this must finish in the same request: a follow-up
	 * request may no longer be authenticated. Each placement is a rename, so it is quick
	 * and deliberately ignores the time budget. Maintenance mode is refreshed after each
	 * one so a slow cross-filesystem copy cannot outlive the file.
	 *
	 * @return string[] Absolute paths of everything placed.
	 * @throws \RuntimeException
	 */
	private function placeCode( JobState $job, Maintenance $maintenance ): array {
		$dir     = Paths::job( $job->id() );
		$staging = $dir . '/staging/' . Format::CONTENT_DIR;
		$content = Paths::content();
		$placed  = array();

		if ( null === $job->cursor( 'code' ) ) {
			$job->setCursor( 'code', Mover::plan( $staging, self::CODE_ROOTS ) );
			$job->setCursor( 'ci', 0 );
		}

		$tasks = (array) $job->cursor( 'code', array() );
		$index = (int) $job->cursor( 'ci', 0 );

		while ( $index < count( $tasks ) ) {
			$relative = (string) $tasks[ $index ];
			Mover::place( $staging . '/' . $relative, $content . '/' . $relative, $dir . '/trash', $content, $job->id() );
			$placed[] = $content . '/' . $relative;

			++$index;
			$job->setCursor( 'ci', $index );
			$job->setDetail(
				array(
					'item'  => $relative,
					'done'  => $index,
					'total' => count( $tasks ),
				)
			);
			$maintenance->refresh();
		}

		return $placed;
	}

	/**
	 * Makes sure nothing keeps serving the old code or the old plugin list: the object
	 * cache, PHP's file-status cache, compiled copies in OPcache, and WordPress's own
	 * cached plugin and theme headers.
	 *
	 * By now the restore has succeeded, so a failure here (a host that restricts the
	 * OPcache API, say) is logged and never allowed to fail the job.
	 *
	 * @param string[] $placed Folders and files just placed.
	 */
	private function flushCaches( JobState $job, array $placed ): void {
		try {
			wp_cache_flush();
			clearstatcache( true );

			if ( function_exists( 'wp_clean_themes_cache' ) ) {
				wp_clean_themes_cache( true );
			}
			if ( ! function_exists( 'wp_clean_plugins_cache' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			if ( function_exists( 'wp_clean_plugins_cache' ) ) {
				wp_clean_plugins_cache( true );
			}

			$this->invalidateOpcache( $placed );
		} catch ( \Throwable $e ) {
			Logger::log( $job->id(), 'Cache flush after the restore was incomplete: ' . $e->getMessage() );
		}
	}

	/**
	 * Drops compiled copies of the files just placed, so a plugin that kept its folder name
	 * does not keep running its previous version. Done directly rather than through
	 * wp_opcache_invalidate_directory(), which needs the WP_Filesystem global that does not
	 * exist here. Falls back to a full reset for very large trees.
	 *
	 * @param string[] $placed
	 */
	private function invalidateOpcache( array $placed ): void {
		if ( ! $placed || ! function_exists( 'opcache_invalidate' ) || ! filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN ) ) {
			return;
		}

		$limit = 50000;
		$count = 0;

		foreach ( $placed as $path ) {
			if ( is_file( $path ) ) {
				if ( function_exists( 'opcache_invalidate' ) ) {
					@opcache_invalidate( $path, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- restricted on some hosts.
				}
				continue;
			}

			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( 'php' === strtolower( $file->getExtension() ) ) {
					if ( function_exists( 'opcache_invalidate' ) ) {
						@opcache_invalidate( $file->getPathname(), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}

					if ( ++$count > $limit && function_exists( 'opcache_reset' ) ) {
						@opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						return;
					}
				}
			}
		}
	}

	/**
	 * After maintenance mode is off: drop the old tables, tidy up, report.
	 */
	private function finish( JobState $job, Budget $budget ): StageResult {
		global $wpdb;

		$dir = Paths::job( $job->id() );

		try {
			TempTables::dropAll( $wpdb, TempTables::OLD );

			// What is left of staging is only empty folders (and any item deliberately not placed,
			// such as another copy of this plugin), so it is removed outright. The displaced
			// folders in trash can be large: best effort within the time left, and anything
			// remaining goes with the job directory when the daily janitor purges it.
			SafeFile::deleteTree( $dir . '/staging' );
			SafeFile::deleteTree( $dir . '/trash', $budget );
		} catch ( \RuntimeException $e ) {
			// The site is already fully restored and live; leftovers are the janitor's job.
			Logger::log( $job->id(), 'Cleanup after the restore was incomplete: ' . $e->getMessage() );
		}

		$job->setResult(
			array(
				'home_url'       => home_url(),
				'login_url'      => wp_login_url(),
				'permalinks_url' => admin_url( 'options-permalink.php' ),
			)
		);

		return StageResult::next();
	}
}
