<?php

namespace MigrateX\Database;

/**
 * Runs the statements of a restore through WordPress's database object, set up for it (see RestoreDb).
 *
 * Statements are executed with wpdb's own query methods. What RestoreDb changes is what a dump
 * replay needs changed: no "query" filter from other plugins, no refusal of text the table's charset
 * cannot hold, and a dropped connection reported to this class, which restores the session settings
 * before repeating the statement.
 */
final class Connection {

	/** @var RestoreDb */
	private $db;

	/** @var int */
	private $errno = 0;

	/** @var string */
	private $error = '';

	/** @var string */
	private $charset;

	/** @var bool Whether prepareSession() is running, so that it does not reconnect inside itself. */
	private $preparing = false;

	public function __construct( \wpdb $db, string $charset = '' ) {
		$this->db      = new RestoreDb( $db );
		$this->charset = $charset;
	}

	/**
	 * Applies the session settings a faithful restore needs. Repeated after a reconnect.
	 *
	 * NO_AUTO_VALUE_ON_ZERO keeps explicit 0 ids as 0, and an otherwise empty sql_mode
	 * switches off strict mode and zero-date checks that old dumps would trip over.
	 */
	public function prepareSession(): void {
		$this->preparing = true;

		try {
			$this->exec( "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'" );
			$this->exec( 'SET SESSION foreign_key_checks = 0' );
			$this->exec( 'SET SESSION unique_checks = 1' );

			if ( 1 === preg_match( '/^[a-z0-9_]{2,32}$/i', $this->charset ) && ! $this->exec( 'SET NAMES ' . $this->charset ) ) {
				// The destination server may not know the source's charset (utf8mb4 on very old MySQL).
				$this->exec( 'SET NAMES ' . ( $this->db->charset ?: 'utf8' ) );
			}
		} finally {
			$this->preparing = false;
		}
	}

	public function exec( string $sql ): bool {
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			if ( false !== $this->db->run( $sql ) ) {
				$this->errno = 0;
				$this->error = '';

				return true;
			}

			$this->remember();

			if ( 0 === $attempt && ! $this->preparing && $this->recover() ) {
				continue;
			}

			return false;
		}

		return false;
	}

	/**
	 * Rows of a SELECT as associative arrays, or null on error (see error()).
	 *
	 * @param bool $numeric Rows indexed by position instead of by column name.
	 * @return array<int,array<int|string,string|null>>|null
	 */
	public function select( string $sql, bool $numeric = false ): ?array {
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$rows = $this->db->rows( $sql, $numeric );
			if ( null !== $rows ) {
				$this->errno = 0;
				$this->error = '';

				return $rows;
			}

			$this->remember();

			if ( 0 === $attempt && $this->recover() ) {
				continue;
			}

			return null;
		}

		return null;
	}

	public function errno(): int {
		return $this->errno;
	}

	public function error(): string {
		return $this->error;
	}

	private function remember(): void {
		$this->errno = $this->db->errno();
		$this->error = $this->db->message();
	}

	/**
	 * After a lost connection (2006 "server has gone away", 2013 "lost connection"): reconnects and restores
	 * the session, and says whether the statement should be tried again.
	 */
	private function recover(): bool {
		if ( ! $this->db->connectionLost() || ! $this->db->reconnect() ) {
			return false;
		}

		$this->prepareSession();

		return true;
	}
}
