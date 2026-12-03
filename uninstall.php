<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Archives under uploads/migratex-backups are deliberately left in place:
 * they are the user's data, and deleting a plugin must never destroy a backup.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'migratex_version' );
// Site-to-site: the connection key (and its secret) and the failed-attempt record.
delete_option( 'migratex_remote_key' );
delete_option( 'migratex_remote_failures' );
delete_option( 'migratex_active_jobs' );

// The schedule: its settings, its record of the last run, and its cron events. The backups themselves stay.
delete_option( 'migratex_schedule' );
delete_option( 'migratex_schedule_state' );
delete_option( 'migratex_scheduled_files' );
wp_clear_scheduled_hook( 'migratex_scheduled_backup_event' );
wp_clear_scheduled_hook( 'migratex_scheduled_backup_continue' );
wp_clear_scheduled_hook( 'migratex_janitor' );
