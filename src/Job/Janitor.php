<?php

namespace MigrateX\Job;

use MigrateX\Plugin;
use MigrateX\Support\Hookable;

/**
 * Daily housekeeping: removes working directories of finished or abandoned jobs.
 * Finished archives in archives/ are never touched; they are the user's backups.
 */
final class Janitor implements Hookable {

	private const HOOK = 'migratex_janitor';

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( self::HOOK, array( $this, 'purge' ) );

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	public function purge(): void {
		$store = $this->plugin->jobStore();

		foreach ( $store->ids() as $id ) {
			$job = $store->load( $id );

			if ( null === $job ) {
				// state.json missing or unreadable: orphaned directory.
				$store->delete( $id );
				continue;
			}

			$age = time() - $job->updatedAt();

			if ( $job->isTerminal() && $age > DAY_IN_SECONDS ) {
				$store->delete( $id );
			} elseif ( ! $job->isTerminal() && $age > 2 * DAY_IN_SECONDS ) {
				$store->delete( $id );
			}
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
