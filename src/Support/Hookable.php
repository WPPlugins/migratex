<?php

namespace MigrateX\Support;

/**
 * A module that attaches its own WordPress hooks when the plugin boots.
 */
interface Hookable {

	public function register(): void;
}
