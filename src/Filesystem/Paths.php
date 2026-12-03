<?php

namespace MigrateX\Filesystem;

/**
 * Single source of truth for where the plugin may read and write.
 *
 * Step 3 extends this with per-job directories and archive naming.
 */
final class Paths {

	private const DIR_NAME = 'migratex-backups';

	public static function root(): string {
		$uploads = wp_upload_dir( null, false );

		return wp_normalize_path( trailingslashit( $uploads['basedir'] ) . self::DIR_NAME );
	}

	/**
	 * Whether an entry directly inside uploads/ is this plugin's storage (the current folder or the
	 * old one), which restores and resets must never overwrite or delete.
	 */
	public static function isStorageName( string $name ): bool {
		return self::DIR_NAME === $name;
	}

	public static function dirName(): string {
		return self::DIR_NAME;
	}

	/**
	 * The folder's public address, used only to find out whether the web server hands its files out (see Exposure).
	 */
	public static function rootUrl(): string {
		$uploads = wp_upload_dir( null, false );

		return trailingslashit( $uploads['baseurl'] ) . self::DIR_NAME;
	}

	public static function archives(): string {
		return self::root() . '/archives';
	}

	public static function jobs(): string {
		return self::root() . '/jobs';
	}

	/**
	 * Working directory of one job. The id is validated, so it cannot carry a path.
	 */
	public static function job( string $job_id ): string {
		if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $job_id ) ) {
			throw new \InvalidArgumentException( 'Malformed job id.' );
		}

		return self::jobs() . '/' . $job_id;
	}

	/**
	 * The archive an import job reads: its own uploaded copy, or, when restoring from the
	 * Backups screen, the file already on the server. A stored server path is re-checked
	 * against the backups folder every time, so a tampered state file cannot point the
	 * importer at an arbitrary file.
	 *
	 * @throws \RuntimeException
	 */
	public static function importArchive( \MigrateX\Job\JobState $job ): string {
		$source = $job->get( 'archive_path' );

		if ( is_string( $source ) && '' !== $source ) {
			if ( ! self::contains( self::archives(), $source ) || is_link( $source ) ) {
				throw new \RuntimeException( 'The backup file is outside the backups folder.' );
			}

			return $source;
		}

		return self::job( $job->id() ) . '/upload.part';
	}

	/**
	 * The wp-content directory being exported or restored into. Filterable so
	 * tests and unusual layouts can redirect it.
	 */
	public static function content(): string {
		return untrailingslashit( wp_normalize_path( (string) apply_filters( 'migratex_content_dir', WP_CONTENT_DIR ) ) );
	}

	/**
	 * Creates the storage tree and drops web-server deny rules into it.
	 *
	 * .htaccess (Apache) and web.config (IIS) deny every direct request. Nginx reads neither, so an
	 * nginx.conf snippet with the matching rule is written for the site owner to include, and Exposure
	 * warns in the admin when the folder is still reachable. Whatever the server does, nothing here is
	 * guessable: every job lives in a folder named with 128 random bits (JobStore::create()) and every
	 * finished archive ends in a 128-bit random token (Export InitStage), and archives are only ever
	 * handed out through the authenticated download endpoint, never linked.
	 */
	public static function ensureStorage(): bool {
		foreach ( array( self::root(), self::archives(), self::jobs() ) as $dir ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return false;
			}
		}

		$root  = self::root();
		$files = array(
			'.htaccess'  => "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			Exposure::SNIPPET => Exposure::nginxSnippet(),
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);

		foreach ( $files as $name => $contents ) {
			$path = $root . '/' . $name;
			if ( ! is_file( $path ) && false === file_put_contents( $path, $contents ) ) {
				return false;
			}
		}

		// The deny rules above cover Apache and IIS (and Nginx once the snippet is included). An index file in
		// every folder also stops a listing on servers that ignore them (a server that lists a folder with no index file shows its contents).
		foreach ( array( self::archives(), self::jobs() ) as $dir ) {
			if ( ! is_file( $dir . '/index.php' ) && false === file_put_contents( $dir . '/index.php', $files['index.php'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * True when $path resolves to a location inside $base.
	 *
	 * Resolves symlinks and `..` through realpath. A path that does not exist yet
	 * is judged by its parent directory, so this works for files about to be written.
	 */
	public static function contains( string $base, string $path ): bool {
		if ( false !== strpos( $path, "\0" ) ) {
			return false;
		}

		$real_base = realpath( $base );
		if ( false === $real_base ) {
			return false;
		}

		$real = realpath( $path );
		if ( false === $real ) {
			$name = basename( $path );
			if ( '..' === $name || '.' === $name || '' === $name ) {
				return false;
			}

			$parent = realpath( dirname( $path ) );
			if ( false === $parent ) {
				return false;
			}
			$real = rtrim( $parent, '/\\' ) . DIRECTORY_SEPARATOR . $name;
		}

		$real_base = rtrim( $real_base, '/\\' ) . DIRECTORY_SEPARATOR;

		return 0 === strpos( rtrim( $real, '/\\' ) . DIRECTORY_SEPARATOR, $real_base );
	}
}
