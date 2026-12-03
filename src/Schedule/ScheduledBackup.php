<?php

namespace MigrateX\Schedule;

use MigrateX\Export\ExportOptions;
use MigrateX\Job\JobState;
use MigrateX\Plugin;
use MigrateX\Support\Environment;

/**
 * One scheduled backup, run with nobody watching.
 *
 * It is the ordinary export job, driven by this class instead of by a browser: create the job, call
 * the same runner the Export screen's ticks call, and when the request's time is up, hand over to a
 * follow-up cron event that carries on from the saved cursor. Nothing here is a second exporter.
 *
 * Before it starts it checks that nothing else is moving the site's data (an export, import or reset),
 * and puts itself off if something is. After the archive exists it applies the retention limit and
 * sends the notification.
 */
final class ScheduledBackup {

	/** How often a busy site is asked again, and how many times, before the run is given up. */
	private const RETRY_AFTER = 900;
	private const MAX_RETRIES = 6;

	/** A scheduled job that has made no progress for this long is abandoned. */
	private const STALE_AFTER = 6 * HOUR_IN_SECONDS;

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * @param int $retry 0 for the scheduled run; 1.. for a run that was put off.
	 */
	public function run( int $retry = 0 ): void {
		$settings = ScheduleSettings::get();

		if ( empty( $settings['enabled'] ) ) {
			Scheduler::unschedule();

			return;
		}

		// Keep the next regular run exactly where the settings say, whatever happens below.
		if ( 0 === $retry ) {
			Scheduler::apply( $settings );
		}

		$busy = $this->busyWith();
		if ( null !== $busy ) {
			$this->postpone( $settings, $retry, $busy );

			return;
		}

		Environment::ignoreUserAbort( true );
		wp_raise_memory_limit( 'admin' );

		try {
			$job = $this->plugin->jobStore()->create(
				'export',
				0, // nobody is signed in: the job belongs to the system, not to a user.
				array(
					'site_url'  => home_url(),
					'site_name' => get_bloginfo( 'name' ),
					'options'   => ExportOptions::fromJson( '' )->toArray(),
					'scheduled' => true,
				)
			);
		} catch ( \Throwable $e ) {
			$this->failed( $settings, $e->getMessage() );

			return;
		}

		ScheduleSettings::updateState(
			array(
				'status'    => 'running',
				'job_id'    => $job->id(),
				'started'   => time(),
				'postponed' => 0,
				'message'   => '',
			)
		);

		$this->drive( $job, $settings );
	}

	public function resume( string $job_id ): void {
		$settings = ScheduleSettings::get();
		$job      = 1 === preg_match( '/^[a-f0-9]{32}$/', $job_id ) ? $this->plugin->jobStore()->load( $job_id ) : null;

		if ( null === $job ) {
			$this->failed( $settings, __( 'The backup job disappeared before it finished.', 'migratex' ) );

			return;
		}
		if ( ! $job->isTerminal() && time() - $job->updatedAt() > self::STALE_AFTER ) {
			$this->failed( $settings, __( 'The backup stopped making progress and was abandoned.', 'migratex' ) );

			return;
		}

		Environment::ignoreUserAbort( true );
		wp_raise_memory_limit( 'admin' );
		$this->drive( $job, $settings );
	}

	/**
	 * Ticks the job until it ends or this request has no time left; in that case a follow-up event takes over.
	 *
	 * @param array<string,mixed> $settings
	 */
	private function drive( JobState $job, array $settings ): void {
		$runner   = $this->plugin->jobRunner();
		$deadline = microtime( true ) + $this->window();
		$tick     = Environment::tickSeconds();

		do {
			$job = $runner->tick( $job );
			if ( $job->isTerminal() ) {
				break;
			}
			// Another request holds this job's lock: give it a moment instead of spinning.
			$wait = (int) $job->nextHint()['delay_ms'];
			if ( $wait > 0 ) {
				usleep( min( 2000, $wait ) * 1000 );
			}
		} while ( microtime( true ) + $tick < $deadline );

		if ( ! $job->isTerminal() ) {
			wp_schedule_single_event( time() + 30, Scheduler::CONTINUE, array( $job->id() ) );

			return;
		}

		$this->finish( $job, $settings );
	}

	/**
	 * How long one cron request may spend ticking: well inside the host's limit.
	 */
	private function window(): float {
		$max = (int) ini_get( 'max_execution_time' );

		return (float) apply_filters( 'migratex_schedule_window', $max > 0 ? $max * 0.7 : 45.0 );
	}

	/**
	 * @param array<string,mixed> $settings
	 */
	private function finish( JobState $job, array $settings ): void {
		if ( JobState::COMPLETE !== $job->status() ) {
			$error = $job->toArray()['error'];
			$this->failed( $settings, is_array( $error ) && ! empty( $error['message'] ) ? (string) $error['message'] : __( 'The backup was cancelled.', 'migratex' ), $job->id() );

			return;
		}

		$result = $job->toArray()['result'];
		$file   = (string) ( $result['file'] ?? '' );
		ScheduleSettings::rememberFile( $file );

		$pruned = Retention::apply( $settings, $this->plugin->jobStore(), $file );
		$next   = Scheduler::scheduledFor();

		ScheduleSettings::updateState(
			array(
				'status'   => 'success',
				'finished' => time(),
				'file'     => $file,
				'size'     => (string) ( $result['size_human'] ?? '' ),
				'message'  => '',
				'job_id'   => $job->id(),
				'pruned'   => $pruned['deleted'],
			)
		);

		Notifier::success(
			$settings,
			array(
				'file'     => $file,
				'size'     => (string) ( $result['size_human'] ?? '' ),
				'seconds'  => max( 0, time() - (int) ScheduleSettings::state()['started'] ),
				'pruned'   => $pruned['deleted'],
				'next_run' => $next,
			)
		);

		/**
		 * Fires when a scheduled backup has been made and old ones pruned.
		 *
		 * @param string   $file   Archive file name.
		 * @param string[] $pruned Names of the backups deleted to stay within the limit.
		 */
		do_action( 'migratex_scheduled_backup_complete', $file, $pruned['deleted'] );
	}

	/**
	 * @param array<string,mixed> $settings
	 */
	private function failed( array $settings, string $reason, string $job_id = '' ): void {
		ScheduleSettings::updateState(
			array(
				'status'   => 'failed',
				'finished' => time(),
				'message'  => $reason,
				'job_id'   => $job_id,
			)
		);
		Notifier::failure( $settings, $reason );

		do_action( 'migratex_scheduled_backup_failed', $reason );
	}

	/**
	 * An export, import or reset that is still running, whoever started it: all three work on the same
	 * files and tables, and a backup taken in the middle of one would be damaged.
	 *
	 * @return string|null The kind of job in the way, or null when the site is free.
	 */
	private function busyWith(): ?string {
		$store = $this->plugin->jobStore();

		foreach ( $store->ids() as $id ) {
			$job = $store->load( $id );
			if ( null !== $job && ! $job->isTerminal() && in_array( $job->type(), array( 'export', 'import', 'reset' ), true ) ) {
				return $job->type();
			}
		}

		return null;
	}

	/**
	 * @param array<string,mixed> $settings
	 */
	private function postpone( array $settings, int $retry, string $busy ): void {
		if ( $retry >= self::MAX_RETRIES ) {
			ScheduleSettings::updateState(
				array(
					'status'    => 'skipped',
					'finished'  => time(),
					'postponed' => $retry,
					'message'   => sprintf(
						/* translators: %s: export, import or reset */
						__( 'Skipped: another %s was still running after several tries.', 'migratex' ),
						$busy
					),
				)
			);
			Notifier::failure( $settings, (string) ScheduleSettings::state()['message'] );

			return;
		}

		wp_schedule_single_event( time() + self::RETRY_AFTER, Scheduler::HOOK, array( $retry + 1 ) );
		ScheduleSettings::updateState(
			array(
				'status'    => 'postponed',
				'postponed' => $retry + 1,
				'message'   => sprintf(
					/* translators: %s: export, import or reset */
					__( 'Waiting: an %s is running. Trying again in 15 minutes.', 'migratex' ),
					$busy
				),
			)
		);
	}
}
