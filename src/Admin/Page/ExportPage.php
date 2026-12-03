<?php

namespace MigrateX\Admin\Page;

final class ExportPage extends Page {

	public function render(): void {
		$this->template( 'export', array( 'site_name' => get_bloginfo( 'name' ) ) );
	}
}
