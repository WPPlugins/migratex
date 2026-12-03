<?php

namespace MigrateX\Admin\Page;

use MigrateX\Reset\ResetScope;

/**
 * The Reset Hub: five tools, each with its destructive button and a "Create Backup" button.
 */
final class ResetPage extends Page {

	public function render(): void {
		$tools = $this->tools();
		foreach ( $tools as $key => $tool ) {
			$tools[ $key ]['blocked'] = ResetScope::blockedOnNetwork( (string) $key );
		}

		$this->template( 'reset', array( 'tools' => $tools ) );
	}

	/**
	 * @return array<string,array{icon:string,title:string,description:string,action:string}>
	 */
	private function tools(): array {
		return array(
			ResetScope::PLUGINS  => array(
				'icon'        => 'plug',
				'title'       => __( 'Plugin Purge', 'migratex' ),
				'description' => __( 'Quickly removes all installed plugins from your WordPress site. Ideal for troubleshooting conflicts or starting fresh with plugin installations.', 'migratex' ),
				'action'      => __( 'Purge Plugins', 'migratex' ),
			),
			ResetScope::THEMES   => array(
				'icon'        => 'palette',
				'title'       => __( 'Theme Reset', 'migratex' ),
				'description' => __( 'Deletes all themes and reactivates the default WordPress theme. Useful for reverting to a clean state or resolving theme-related issues.', 'migratex' ),
				'action'      => __( 'Reset Themes', 'migratex' ),
			),
			ResetScope::MEDIA    => array(
				'icon'        => 'image',
				'title'       => __( 'Media Clean-Up', 'migratex' ),
				'description' => __( 'Deletes all files from the media library (wp-content/uploads). Useful for freeing up disk space.', 'migratex' ),
				'action'      => __( 'Clean-Up Media', 'migratex' ),
			),
			ResetScope::DATABASE => array(
				'icon'        => 'database',
				'title'       => __( 'Database Reset', 'migratex' ),
				'description' => __( 'Wipes and resets the WordPress database tables to a fresh installation state while preserving your current admin login credentials. All other plugins are deactivated (only MigrateX stays active).', 'migratex' ),
				'action'      => __( 'Reset Database', 'migratex' ),
			),
			ResetScope::FULL     => array(
				'icon'        => 'power',
				'title'       => __( 'Full Site Reset', 'migratex' ),
				'description' => __( 'Completely resets your WordPress installation to default factory settings (removes all plugins, custom themes, media uploads, and database content).', 'migratex' ),
				'action'      => __( 'Full Site Reset', 'migratex' ),
			),
		);
	}
}
