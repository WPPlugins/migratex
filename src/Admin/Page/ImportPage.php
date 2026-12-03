<?php

namespace MigrateX\Admin\Page;

use MigrateX\Support\Environment;
use MigrateX\Support\Format;

final class ImportPage extends Page {

	public function render(): void {
		$this->template(
			'import',
			array(
				'chunk_mb'    => Environment::chunkBytes() / 1048576,
				'php_upload'  => Format::bytes( (int) wp_max_upload_size() ),
				'extension'   => MIGRATEX_ARCHIVE_EXT,
				'free_space'  => $this->freeSpace(),
				'memory_note' => Environment::memoryLimitBytes() > 0 ? Format::bytes( (int) Environment::memoryLimitBytes() ) : __( 'unlimited', 'migratex' ),
			)
		);
	}

	/**
	 * @return string Human readable free space, or an empty string if the host hides it.
	 */
	private function freeSpace(): string {
		$free = Environment::freeDiskSpace( \MigrateX\Filesystem\Paths::root() );

		return null === $free ? '' : Format::bytes( (int) $free );
	}
}
