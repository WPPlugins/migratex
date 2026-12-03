<?php

namespace MigrateX;

/**
 * Minimal PSR-4 loader, used when Composer's vendor/ directory is absent.
 */
final class Autoloader {

	private const PREFIX = 'MigrateX\\';

	public static function register( string $base_dir ): void {
		spl_autoload_register(
			static function ( string $class ) use ( $base_dir ): void {
				if ( strncmp( $class, self::PREFIX, strlen( self::PREFIX ) ) !== 0 ) {
					return;
				}

				$relative = substr( $class, strlen( self::PREFIX ) );
				$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';

				if ( is_file( $file ) ) {
					require $file;
				}
			}
		);
	}
}
