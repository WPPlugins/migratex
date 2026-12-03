<?php

namespace MigrateX\Reset\Stage;

use MigrateX\Database\Connection;
use MigrateX\Database\PrefixMigrator;
use MigrateX\Database\Sql;
use MigrateX\Database\TempTables;
use MigrateX\Job\Budget;
use MigrateX\Job\JobState;
use MigrateX\Job\Stage;
use MigrateX\Job\StageResult;
use MigrateX\Reset\ResetScope;
use MigrateX\Support\HookIsolation;
use MigrateX\Support\Logger;

/**
 * Builds a brand-new WordPress database next to the live one, using WordPress's own installer.
 *
 * wp_install() runs against scratch tables (omtmp_<prefix>*), so the live site is not touched
 * while it works and a failure here costs nothing. What the person keeps:
 *
 *   - their administrator: same id, login, e-mail and password hash, and their logged-in
 *     session, so the browser is not signed out when the tables change under it
 *   - the site's address and title, language and search-engine visibility
 *   - MigrateX, as the only active plugin
 *
 * Everything else is WordPress's fresh-install default. The SwapDatabaseStage makes it live.
 */
final class PrepareDatabaseStage implements Stage {

	/** Hooks that other plugins use to react to users and posts being created. They must not see the installer's. */
	private const MUTED_HOOKS = array( 'user_register', 'profile_update', 'wp_insert_user', 'wp_insert_post', 'save_post', 'transition_post_status', 'wp_insert_comment', 'comment_post', 'added_option', 'updated_option', 'set_user_role', 'wp_install' );

	public function name(): string {
		return 'prepare';
	}

	public function label(): string {
		return __( 'Installing a fresh database…', 'migratex' );
	}

	public function weight(): int {
		return 10;
	}

	public function run( JobState $job, Budget $budget ): StageResult {
		global $wpdb;

		if ( ! ResetScope::runs( (string) $job->get( 'scope' ), $this->name() ) ) {
			return StageResult::next();
		}
		if ( ResetScope::blockedOnNetwork( (string) $job->get( 'scope' ) ) ) {
			return StageResult::fail( 'om_multisite_blocked', ResetScope::networkMessage( (string) $job->get( 'scope' ) ) );
		}

		if ( $job->get( 'prepared' ) ) {
			return StageResult::next();
		}

		$live    = $wpdb->base_prefix;
		$scratch = TempTables::TMP . $live;
		$conn    = new Connection( $wpdb );

		if ( strlen( $scratch ) > 24 ) {
			return StageResult::fail( 'om_prefix', __( 'The table prefix is too long to prepare a fresh database next to the live one.', 'migratex' ) );
		}

		$admin = $this->administrator( (int) $job->userId() );
		if ( null === $admin ) {
			return StageResult::fail( 'om_no_admin', __( 'The administrator who started the reset could not be found, so nothing was changed.', 'migratex' ) );
		}

		$keep = array();
		foreach ( array( 'siteurl', 'home', 'blogname', 'WPLANG', 'blog_public' ) as $option ) {
			$keep[ $option ] = get_option( $option );
		}

		// A previous attempt may have died half-way: always start from nothing.
		TempTables::dropAll( $wpdb, TempTables::TMP );

		$error = $this->install( $scratch, $admin, $keep, $job->id() );
		if ( null !== $error ) {
			TempTables::dropAll( $wpdb, TempTables::TMP );

			return StageResult::fail( 'om_install', $error );
		}

		$error = $this->adjust( $conn, $scratch, $live, $admin, $keep, (string) $job->get( 'default_theme', '' ) );
		if ( null !== $error ) {
			TempTables::dropAll( $wpdb, TempTables::TMP );

			return StageResult::fail( 'om_install', $error );
		}

		$tables = TempTables::listWithPrefix( $wpdb, TempTables::TMP );
		foreach ( array( 'options', 'users', 'usermeta', 'posts' ) as $required ) {
			if ( ! in_array( $scratch . $required, $tables, true ) ) {
				TempTables::dropAll( $wpdb, TempTables::TMP );

				return StageResult::fail( 'om_install', __( 'WordPress did not create all of its tables, so nothing was changed.', 'migratex' ) );
			}
		}

		Logger::log( $job->id(), sprintf( 'Prepare: %d fresh tables built under %s.', count( $tables ), $scratch ) );
		$job->set( 'prepared', true );
		$job->setDetail( array( 'tables' => count( $tables ) ) );

		return StageResult::next();
	}

	/**
	 * @return array<string,mixed>|null The administrator's user row and stored sessions.
	 */
	private function administrator( int $user_id ): ?array {
		global $wpdb;

		$user = get_userdata( $user_id );
		if ( ! $user || ! user_can( $user, 'manage_options' ) ) {
			return null;
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ID = %d', $wpdb->users, $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Core table name; direct execution required for site migration/reset routines.
		if ( ! is_array( $row ) ) {
			return null;
		}

		$row['_sessions'] = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM %i WHERE user_id = %d AND meta_key = 'session_tokens'", $wpdb->usermeta, $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Core table name; direct execution required for site migration/reset routines.

		return $row;
	}

	/**
	 * Runs wp_install() against the scratch prefix, then puts the live prefix back.
	 *
	 * @param array<string,mixed> $admin
	 * @param array<string,mixed> $keep
	 * @return string|null An error message.
	 */
	private function install( string $scratch, array $admin, array $keep, string $job_id ): ?string {
		global $wpdb, $wp_filter;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Run the installer as if no plugin or theme were installed. Their hooks fire on everything it does
		// and some throw (Elementor: "Invalid post." for a post that only exists on the live site). Core
		// and MigrateX keep their hooks; everything is put back in the finally block below.
		$isolated = HookIsolation::isolate();

		// The installer announces itself by e-mail, may test the web server's rewrite rules with a
		// request to the site, and fires the same hooks as a real user or post being created.
		$muted = array();
		foreach ( self::MUTED_HOOKS as $hook ) {
			if ( isset( $wp_filter[ $hook ] ) ) {
				$muted[ $hook ] = $wp_filter[ $hook ];
				unset( $wp_filter[ $hook ] );
			}
		}
		$no_mail = static function () {
			return true;
		};
		add_filter( 'pre_wp_mail', $no_mail, 1 );
		add_filter( 'got_url_rewrite', '__return_false', 1 );

		$live  = $wpdb->set_prefix( $scratch );
		$error = null;

		try {
			if ( is_wp_error( $live ) ) {
				throw new \RuntimeException( esc_html( $live->get_error_message() ) );
			}
			// The roles object remembers the live prefix; point it at the scratch tables so the installer
			// writes "omtmp_wp_user_roles", which PrefixMigrator then renames like any other prefix.
			wp_roles()->for_site();
			$result = wp_install(
				(string) $keep['blogname'],
				(string) $admin['user_login'],
				(string) $admin['user_email'],
				(bool) $keep['blog_public'],
				'',
				wp_generate_password( 24, true, true ), // replaced by the real hash in adjust().
				is_string( $keep['WPLANG'] ) ? $keep['WPLANG'] : ''
			);
			if ( is_wp_error( $result ) ) {
				throw new \RuntimeException( esc_html( $result->get_error_message() ) ); // a hook replaced the result: report its reason, not a generic one.
			}
			if ( ! is_array( $result ) || empty( $result['user_id'] ) ) {
				throw new \RuntimeException( esc_html__( 'WordPress could not install itself into the scratch tables.', 'migratex' ) );
			}
		} catch ( \Throwable $e ) {
			// A bare message such as "Invalid post." says nothing about who threw it. Say where, and keep the
			// call chain in the job log, so a failure on someone else's site can be traced to the plugin,
			// theme or core function responsible.
			$error = $e->getMessage() . ' ' . $this->origin( $e );
			Logger::log( $job_id, sprintf( 'Install threw %s: %s | %s', get_class( $e ), $e->getMessage(), $this->trace( $e ) ) );
		} finally {
			$wpdb->set_prefix( is_string( $live ) ? $live : $wpdb->base_prefix );
			wp_roles()->for_site();
			remove_filter( 'pre_wp_mail', $no_mail, 1 );
			remove_filter( 'got_url_rewrite', '__return_false', 1 );
			foreach ( $muted as $hook => $callbacks ) {
				$wp_filter[ $hook ] = $callbacks;
			}
			HookIsolation::restore( $isolated );
			wp_cache_flush();
		}

		return $error;
	}

	/**
	 * "(thrown in wp-content/plugins/x/y.php:12)": where an exception came from, relative to the WordPress folder.
	 */
	private function origin( \Throwable $e ): string {
		return '(' . sprintf(
			/* translators: 1: file path, 2: line number */
			__( 'thrown in %1$s:%2$d', 'migratex' ),
			str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $e->getFile() ) ),
			$e->getLine()
		) . ')';
	}

	/**
	 * The first frames of the call chain, one line, for the job log.
	 */
	private function trace( \Throwable $e ): string {
		$frames = array();
		foreach ( array_slice( $e->getTrace(), 0, 12 ) as $frame ) {
			$where    = isset( $frame['file'] ) ? str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $frame['file'] ) ) . ':' . ( $frame['line'] ?? 0 ) : '[internal]';
			$frames[] = ( isset( $frame['class'] ) ? $frame['class'] . '::' : '' ) . $frame['function'] . ' @ ' . $where;
		}

		return $this->origin( $e ) . ' via ' . implode( ' <- ', $frames );
	}

	/**
	 * Puts the person's identity and the site's address into the freshly installed tables.
	 *
	 * @param array<string,mixed> $admin
	 * @param array<string,mixed> $keep
	 * @return string|null An error message.
	 */
	private function adjust( Connection $conn, string $scratch, string $live, array $admin, array $keep, string $default_theme ): ?string {
		global $wpdb;

		$options  = Sql::ident( $scratch . 'options' );
		$users    = Sql::ident( $scratch . 'users' );
		$usermeta = Sql::ident( $scratch . 'usermeta' );
		$posts    = Sql::ident( $scratch . 'posts' );
		$old_id   = (int) $admin['ID'];
		$new_id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE user_login = %s', $scratch . 'users', (string) $admin['user_login'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scratch table of the fresh database; direct execution required for the reset routine.
		if ( $new_id < 1 ) {
			return __( 'The administrator was not created in the fresh database.', 'migratex' );
		}

		$set_option = static function ( string $name, string $value ) use ( $conn, $options ): bool {
			return $conn->exec( sprintf( 'INSERT INTO %s (option_name, option_value, autoload) VALUES (%s, %s, %s) ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)', $options, Sql::quote( $name ), Sql::quote( $value ), Sql::quote( 'yes' ) ) );
		};

		$statements = array();

		// The site keeps its address, title and language.
		foreach ( array( 'siteurl', 'home', 'blogname' ) as $name ) {
			$statements[] = array( $set_option, $name, (string) $keep[ $name ] );
		}
		if ( is_string( $keep['WPLANG'] ) && '' !== $keep['WPLANG'] ) {
			$statements[] = array( $set_option, 'WPLANG', $keep['WPLANG'] );
		}
		$statements[] = array( $set_option, 'active_plugins', maybe_serialize( array( ResetScope::ownPluginFile() ) ) );
		if ( '' !== $default_theme ) {
			$statements[] = array( $set_option, 'template', $default_theme );
			$statements[] = array( $set_option, 'stylesheet', $default_theme );
		}
		foreach ( $statements as list( $fn, $name, $value ) ) {
			if ( ! $fn( $name, $value ) ) {
				return $conn->error();
			}
		}

		// Rewrite rules are rebuilt on the first request; the installer's copy describes the scratch site.
		$sql = array(
			'DELETE FROM ' . $options . " WHERE option_name IN ('rewrite_rules', 'recently_activated')",
			// The same administrator: same id, password hash, name and sessions.
			sprintf(
				'UPDATE %s SET user_pass = %s, user_nicename = %s, user_url = %s, user_registered = %s, display_name = %s, user_activation_key = %s WHERE ID = %d',
				$users,
				Sql::quote( (string) $admin['user_pass'] ),
				Sql::quote( (string) $admin['user_nicename'] ),
				Sql::quote( (string) $admin['user_url'] ),
				Sql::quote( (string) $admin['user_registered'] ),
				Sql::quote( (string) $admin['display_name'] ),
				Sql::quote( '' ),
				$new_id
			),
		);
		if ( $new_id !== $old_id ) {
			$sql[] = sprintf( 'UPDATE %s SET ID = %d WHERE ID = %d', $users, $old_id, $new_id );
			$sql[] = sprintf( 'UPDATE %s SET user_id = %d WHERE user_id = %d', $usermeta, $old_id, $new_id );
			$sql[] = sprintf( 'UPDATE %s SET post_author = %d WHERE post_author = %d', $posts, $old_id, $new_id );
		}
		$sql[] = sprintf( 'ALTER TABLE %s AUTO_INCREMENT = %d', $users, $old_id + 1 );
		if ( is_string( $admin['_sessions'] ) && '' !== $admin['_sessions'] ) {
			$sql[] = sprintf( 'DELETE FROM %s WHERE user_id = %d AND meta_key = %s', $usermeta, $old_id, Sql::quote( 'session_tokens' ) );
			$sql[] = sprintf( 'INSERT INTO %s (user_id, meta_key, meta_value) VALUES (%d, %s, %s)', $usermeta, $old_id, Sql::quote( 'session_tokens' ), Sql::quote( (string) $admin['_sessions'] ) );
		}

		foreach ( $sql as $statement ) {
			if ( ! $conn->exec( $statement ) ) {
				return $conn->error();
			}
		}

		// "omtmp_wp_user_roles" -> "wp_user_roles", "omtmp_wp_capabilities" -> "wp_capabilities", and so on.
		return PrefixMigrator::migrate( $conn, $scratch, $live, $scratch . 'options', $scratch . 'usermeta' );
	}
}
