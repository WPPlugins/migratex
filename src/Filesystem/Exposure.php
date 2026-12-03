<?php

namespace MigrateX\Filesystem;

/**
 * Whether the web server hands out files from the backups folder to anyone who asks.
 *
 * Apache and IIS read the .htaccess and web.config this plugin writes. Nginx reads neither, so on Nginx the
 * folder is open unless the site owner adds a rule. Names in it cannot be guessed (see Paths::ensureStorage()),
 * but a path that leaks (a log, a referrer, a screenshot) must not be enough, so the admin is told.
 *
 * The check asks for one harmless text file the plugin wrote into the folder, nginx.conf, over HTTP. A 200
 * with its marker means the folder is served. 403, 404 and every other answer mean it is protected, and a
 * request that fails altogether (a site that cannot reach itself) proves nothing and raises no warning.
 */
final class Exposure {

	/** The snippet file, which doubles as the file the check requests. */
	public const SNIPPET = 'nginx.conf';

	private const MARKER = 'migratex-exposure-check';

	private const TRANSIENT = 'migratex_exposure';

	/** How long an answer is remembered, in seconds. */
	private const TTL = 43200;

	/**
	 * The rule Nginx needs, with the file's own explanation.
	 */
	public static function nginxSnippet(): string {
		return "# " . self::MARKER . "\n" .
			"# Nginx does not read .htaccess or web.config, so it serves this folder to anyone who asks for a file in it.\n" .
			"# Add the rule below to the server { } block of your site, ABOVE any location that serves static files\n" .
			"# (for example `location ~* \\.(css|js|png)$ { ... }`), then reload Nginx (nginx -s reload).\n" .
			"# Backups stay downloadable from Backups > Download, which checks your login first.\n" .
			"\n" .
			"location ~* /" . Paths::dirName() . "/ {\n" .
			"\tdeny all;\n" .
			"\treturn 403;\n" .
			"}\n";
	}

	/**
	 * True only when the folder is known to be reachable from the web. Cached for half a day.
	 */
	public static function isExposed(): bool {
		if ( ! (bool) apply_filters( 'migratex_exposure_check_enabled', true ) ) {
			return false;
		}

		$known = get_transient( self::TRANSIENT );
		if ( is_string( $known ) && '' !== $known ) {
			return 'exposed' === $known;
		}

		$state = self::probe();
		set_transient( self::TRANSIENT, $state, 'unknown' === $state ? HOUR_IN_SECONDS : self::TTL );

		return 'exposed' === $state;
	}

	/**
	 * Forgets the cached answer, so the next page view asks again (after the owner adds the rule).
	 */
	public static function forget(): void {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * @return string 'exposed', 'protected' or 'unknown'.
	 */
	private static function probe(): string {
		if ( ! is_file( Paths::root() . '/' . self::SNIPPET ) ) {
			return 'unknown';
		}

		$response = wp_remote_get(
			Paths::rootUrl() . '/' . self::SNIPPET,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'sslverify'           => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for requests a site makes to itself.
			)
		);

		if ( is_wp_error( $response ) ) {
			return 'unknown';
		}

		if ( 200 === (int) wp_remote_retrieve_response_code( $response ) && false !== strpos( (string) wp_remote_retrieve_body( $response ), self::MARKER ) ) {
			return 'exposed';
		}

		return 'protected';
	}
}
