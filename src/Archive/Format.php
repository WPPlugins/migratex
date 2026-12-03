<?php

namespace MigrateX\Archive;

/**
 * The .wpmig container.
 *
 *   magic  8 bytes  "OMIG" 00 01 00 00         (last two bytes: format version 1.0)
 *   entry* ...
 *   eof    one entry of type "eof"
 *
 * Each entry is:
 *
 *   uint32 big-endian   length of the header JSON
 *   header JSON         {"t":"f","n":"wp-content/uploads/a.jpg","s":1234,"m":1700000000}
 *   payload             exactly "s" bytes
 *
 * Entry order is fixed so an importer can validate before it extracts anything:
 * package.json, database.sql, then wp-content/... files, then the eof entry whose
 * "c" field is the entry count. A file with no eof entry was cut off mid-upload.
 *
 * Sequential by design: both writing and reading need only forward I/O, so the
 * archive can be produced and consumed in slices across many requests.
 */
final class Format {

	public const VERSION     = 1;
	public const MAGIC       = "OMIG\x00\x01\x00\x00";
	public const MAX_HEADER  = 65536;
	public const TYPE_FILE   = 'f';
	public const TYPE_EOF    = 'eof';
	public const PACKAGE     = 'package.json';
	public const DATABASE    = 'database.sql';
	public const CONTENT_DIR = 'wp-content';

	public static function header( string $name, int $size, int $mtime ): string {
		$json = wp_json_encode(
			array(
				't' => self::TYPE_FILE,
				'n' => $name,
				's' => $size,
				'm' => $mtime,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		if ( false === $json ) {
			throw new \RuntimeException( 'Cannot encode an archive entry header.' );
		}

		return pack( 'N', strlen( $json ) ) . $json;
	}

	public static function eof( int $entries ): string {
		$json = wp_json_encode(
			array(
				't' => self::TYPE_EOF,
				'n' => '',
				's' => 0,
				'm' => time(),
				'c' => $entries,
			)
		);

		return pack( 'N', strlen( (string) $json ) ) . $json;
	}

	/**
	 * Whether an entry name is safe to join onto an extraction directory.
	 *
	 * Rejects anything that could escape it: parent segments, absolute paths, drive
	 * letters, backslashes (which are separators on Windows), stream wrappers and NUL.
	 * Names inside a trusted archive are still treated as hostile input.
	 */
	public static function isSafeName( string $name ): bool {
		if ( '' === $name || strlen( $name ) > 4096 ) {
			return false;
		}

		if ( false !== strpos( $name, "\0" ) || false !== strpos( $name, '\\' ) || '/' === $name[0] ) {
			return false;
		}

		if ( false !== strpos( $name, ':' ) ) {
			return false;
		}

		foreach ( explode( '/', $name ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment || strlen( $segment ) > 255 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Only these top-level names are ever extracted.
	 */
	public static function isAllowedName( string $name ): bool {
		if ( self::PACKAGE === $name || self::DATABASE === $name ) {
			return true;
		}

		return 0 === strpos( $name, self::CONTENT_DIR . '/' ) && strlen( $name ) > strlen( self::CONTENT_DIR ) + 1;
	}
}
