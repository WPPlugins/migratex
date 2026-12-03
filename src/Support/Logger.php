<?php

namespace MigrateX\Support;

use MigrateX\Filesystem\Paths;

/**
 * Per-job log file. Capped so a pathological job cannot fill the disk with log lines.
 */
final class Logger {

	private const MAX_BYTES = 524288;

	public static function log( string $job_id, string $message ): void {
		if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $job_id ) ) {
			return;
		}

		$file = Paths::job( $job_id ) . '/job.log';
		if ( is_file( $file ) && filesize( $file ) > self::MAX_BYTES ) {
			return;
		}

		// Single line, no control characters: file names come from user content.
		$message = preg_replace( '/[\x00-\x1f\x7f]+/', ' ', $message );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		@file_put_contents( $file, gmdate( 'Y-m-d H:i:s' ) . ' ' . $message . "\n", FILE_APPEND );

		// The same notes (a file skipped, a retry, a failure) belong in the live activity log too.
		\MigrateX\Job\Progress::log( $job_id, $message );
	}
}
