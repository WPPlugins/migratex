<?php

namespace MigrateX\Remote;

/**
 * Options that are never autoloaded: the connection key's secret must not ride along in every page load.
 */
final class OptionStore implements Store {

	public function get( string $name ) {
		$value = get_option( $name, null );

		return false === $value ? null : $value;
	}

	public function set( string $name, $value ): void {
		update_option( $name, $value, false );
	}

	public function delete( string $name ): void {
		delete_option( $name );
	}
}
