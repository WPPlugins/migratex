<?php

namespace MigrateX\Archive;

use MigrateX\Export\ExportOptions;

/**
 * Decides what goes into an export.
 *
 * Paths here are relative to wp-content and use forward slashes.
 */
final class Exclusions {

	/** Directory names skipped wherever they appear. */
	private const DIR_NAMES = array( '.git', '.svn', '.hg', 'node_modules', '.idea' );

	/** File names skipped wherever they appear. */
	private const FILE_NAMES = array( '.DS_Store', 'Thumbs.db', 'error_log', 'debug.log' );

	/** Paths (and everything below them) skipped. */
	private const PATHS = array(
		'cache',
		'upgrade',
		'backups',
		'ai1wm-backups',
		'updraft',
		'wflogs',
		'uploads/cache',
		'uploads/migratex-backups',
		'uploads/ai1wm-backups',
	);

	/**
	 * @return string[]
	 */
	private static function paths(): array {
		$paths   = self::PATHS;
		$paths[] = 'plugins/' . self::ownFolder();

		return array_values( array_unique( (array) apply_filters( 'migratex_excluded_paths', $paths ) ) );
	}

	public static function isExcluded( string $relative, bool $is_dir ): bool {
		$name = basename( $relative );

		if ( $is_dir && in_array( $name, self::DIR_NAMES, true ) ) {
			return true;
		}

		if ( ! $is_dir && in_array( $name, self::FILE_NAMES, true ) ) {
			return true;
		}

		foreach ( self::paths() as $path ) {
			if ( $relative === $path || 0 === strpos( $relative, $path . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Where the scan starts: themes and uploads in full, but only the plugins that
	 * are active. Inactive plugins are dead weight and often the largest part.
	 *
	 * @return array{dirs:string[],files:string[]}
	 */
	public static function roots( string $content_dir, ?ExportOptions $options = null ): array {
		$dirs  = array();
		$files = array();

		foreach ( array( 'uploads', 'themes', 'mu-plugins', 'languages' ) as $dir ) {
			if ( 'uploads' === $dir && null !== $options && $options->excludeMedia() ) {
				continue;
			}

			if ( 'themes' === $dir && null !== $options && $options->excludeInactiveThemes() ) {
				// Keep the active theme and, for a child theme, its parent.
				foreach ( array_unique( array( get_stylesheet(), get_template() ) ) as $theme ) {
					if ( '' !== $theme && Format::isSafeName( $theme ) ) {
						$dirs[] = 'themes/' . $theme;
					}
				}
				continue;
			}

			$dirs[] = $dir;
		}

		foreach ( self::activePlugins() as $plugin ) {
			$folder = dirname( $plugin );
			if ( '.' === $folder ) {
				$files[] = 'plugins/' . $plugin; // Single-file plugin such as hello.php.
			} else {
				$dirs[] = 'plugins/' . $folder;
			}
		}

		$roots = (array) apply_filters(
			'migratex_export_roots',
			array(
				'dirs'  => array_values( array_unique( $dirs ) ),
				'files' => array_values( array_unique( $files ) ),
			)
		);

		$keep_dirs = array();
		foreach ( (array) ( $roots['dirs'] ?? array() ) as $dir ) {
			if ( ! self::isExcluded( (string) $dir, true ) && is_dir( $content_dir . '/' . $dir ) ) {
				$keep_dirs[] = (string) $dir;
			}
		}

		$keep_files = array();
		foreach ( (array) ( $roots['files'] ?? array() ) as $file ) {
			if ( ! self::isExcluded( (string) $file, false ) && is_file( $content_dir . '/' . $file ) ) {
				$keep_files[] = (string) $file;
			}
		}

		return array(
			'dirs'  => $keep_dirs,
			'files' => $keep_files,
		);
	}

	/**
	 * @return string[] Plugin basenames such as "akismet/akismet.php".
	 */
	private static function activePlugins(): array {
		$active = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$clean = array();
		foreach ( $active as $plugin ) {
			$plugin = (string) $plugin;
			if ( '' !== $plugin && Format::isSafeName( $plugin ) ) {
				$clean[] = $plugin;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Folder name of this plugin, so an export never contains the tool that made it.
	 */
	public static function ownFolder(): string {
		return dirname( plugin_basename( MIGRATEX_FILE ) );
	}
}
