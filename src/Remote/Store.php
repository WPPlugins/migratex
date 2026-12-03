<?php

namespace MigrateX\Remote;

/**
 * Where the one active connection key and the failed-attempt counters are kept. WordPress options in
 * production; an array in tests.
 */
interface Store {

	/**
	 * @return mixed Null when nothing is stored under the name.
	 */
	public function get( string $name );

	/**
	 * @param mixed $value
	 */
	public function set( string $name, $value ): void;

	public function delete( string $name ): void;
}
