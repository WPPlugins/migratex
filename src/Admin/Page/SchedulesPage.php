<?php

namespace MigrateX\Admin\Page;

use MigrateX\Schedule\Scheduler;
use MigrateX\Schedule\ScheduleSettings;

/**
 * The Schedules screen: automated backups, how many to keep, and who to tell.
 */
final class SchedulesPage extends Page {

	public function render(): void {
		$settings = ScheduleSettings::get();
		$state    = ScheduleSettings::state();
		$format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$next     = Scheduler::scheduledFor();

		/** @var \WP_Locale $wp_locale */
		global $wp_locale;
		$weekdays = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$weekdays[ $i ] = $wp_locale->get_weekday( $i );
		}

		$this->template(
			'schedules',
			array(
				'settings'    => $settings,
				'weekdays'    => $weekdays,
				'admin_email' => (string) get_option( 'admin_email' ),
				'timezone'    => wp_timezone_string(),
				'next_human'  => ( ! empty( $settings['enabled'] ) && null !== $next ) ? wp_date( $format, $next ) : '',
				'last_human'  => $this->lastRun( $state, $format ),
				'last_status' => (string) $state['status'],
				'providers'   => $this->providers(),
			)
		);
	}

	/**
	 * One plain sentence about the last scheduled run, for the status line.
	 *
	 * @param array<string,mixed> $state
	 */
	private function lastRun( array $state, string $format ): string {
		switch ( $state['status'] ) {
			case 'success':
				return sprintf(
					/* translators: 1: date and time, 2: file name, 3: size */
					__( 'Last backup: %1$s, %2$s (%3$s).', 'migratex' ),
					wp_date( $format, (int) $state['finished'] ),
					$state['file'],
					$state['size']
				);
			case 'failed':
				return sprintf(
					/* translators: %s: the reason */
					__( 'The last scheduled backup failed: %s', 'migratex' ),
					$state['message']
				);
			case 'running':
				return __( 'A scheduled backup is running now.', 'migratex' );
			case 'postponed':
			case 'skipped':
				return (string) $state['message'];
			default:
				return __( 'No scheduled backup has run yet.', 'migratex' );
		}
	}

	/**
	 * Storage providers that will be added later: shown, not usable.
	 *
	 * @return array<string,array{icon:string,title:string}>
	 */
	private function providers(): array {
		return array(
			'gdrive'   => array(
				'icon'  => 'cloud',
				'title' => __( 'Google Drive', 'migratex' ),
			),
			'dropbox'  => array(
				'icon'  => 'box',
				'title' => __( 'Dropbox', 'migratex' ),
			),
			'onedrive' => array(
				'icon'  => 'cloud',
				'title' => __( 'OneDrive', 'migratex' ),
			),
			'ftp'      => array(
				'icon'  => 'server',
				'title' => __( 'FTP', 'migratex' ),
			),
			'more'     => array(
				'icon'  => 'plus-circle',
				'title' => __( 'More Providers', 'migratex' ),
			),
		);
	}
}
