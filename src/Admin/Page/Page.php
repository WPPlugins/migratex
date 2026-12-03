<?php

namespace MigrateX\Admin\Page;

use MigrateX\Filesystem\Paths;
use MigrateX\Plugin;

abstract class Page {

	/** @var Plugin */
	protected $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	abstract public function render(): void;

	/**
	 * Renders templates/<name>.php with the given variables in scope.
	 *
	 * @param array<string,mixed> $vars
	 */
	protected function template( string $name, array $vars = array() ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'migratex' ), '', array( 'response' => 403 ) );
		}

		$vars['storage_ok'] = Paths::ensureStorage();

		// Templates see every variable with an migratex_ prefix, so nothing they define can collide with another plugin's.
		$prefixed = array();
		foreach ( $vars as $key => $value ) {
			$prefixed[ 'migratex_' . $key ] = $value;
		}
		$vars = $prefixed;

		// Variables are passed explicitly rather than extracted into the global scope.
		( static function ( string $__file, array $__vars ): void {
			// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			extract( $__vars, EXTR_SKIP );
			include $__file;
		} )( MIGRATEX_DIR . 'templates/' . $name . '.php', $vars );
	}
}
