<?php

namespace MigrateX\Admin\Page;

use MigrateX\Archive\Library;
use MigrateX\Http\Download;

final class BackupsPage extends Page {

	public function render(): void {
		$backups = array();

		foreach ( Library::all() as $backup ) {
			$backup['url']     = Download::url( $backup['file'] );
			$backup['created'] = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $backup['created'] );
			$backups[]         = $backup;
		}

		$this->template( 'backups', array( 'backups' => $backups ) );
	}
}
