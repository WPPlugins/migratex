<?php

namespace MigrateX\Admin\Page;

use MigrateX\Archive\Library;
use MigrateX\Remote\Auth;
use MigrateX\Remote\OptionStore;
use MigrateX\Remote\Transport;

/**
 * Site-to-Site: send a backup of this site to another site (source), or pull one from another site
 * (destination). Both halves live on one screen because every site can be either.
 */
final class SiteToSitePage extends Page {

	public function render(): void {
		$backups = array();
		foreach ( Library::all() as $backup ) {
			$backup['created'] = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $backup['created'] );
			$backups[]         = $backup;
		}

		$this->template(
			'remote',
			array(
				'backups'         => $backups,
				'active'          => ( new Auth( new OptionStore() ) )->status(),
				'insecure_reason' => Transport::insecureReason( home_url() ),
				'ttl_minutes'     => (int) ( Auth::TTL / 60 ),
			)
		);
	}
}
