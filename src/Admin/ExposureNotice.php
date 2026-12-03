<?php

namespace MigrateX\Admin;

use MigrateX\Filesystem\Exposure;
use MigrateX\Filesystem\Paths;
use MigrateX\Support\Hookable;

/**
 * A warning on MigrateX's own screens, for administrators only, when the backups folder is served to the web
 * (typically Nginx, which ignores .htaccess). Says exactly what to add.
 */
final class ExposureNotice implements Hookable {

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) || ! $this->onOurScreen() || ! Exposure::isExposed() ) {
			return;
		}

		$rule = 'location ~* /' . Paths::dirName() . '/ { deny all; return 403; }';
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Your MigrateX backups folder can be opened directly from the web.', 'migratex' ); ?></strong>
				<?php esc_html_e( 'Your web server ignores the .htaccess and web.config files that protect it (this is normal on Nginx). File names cannot be guessed, but anyone who learns one could download a backup without logging in. Add this rule to your Nginx server block, above any static-file location, and reload Nginx:', 'migratex' ); ?>
			</p>
			<p><code><?php echo esc_html( $rule ); ?></code></p>
			<p>
				<?php
				printf(
					/* translators: %s: file path */
					esc_html__( 'The same rule, with notes, is in %s. The warning goes away by itself once the folder is blocked.', 'migratex' ),
					'<code>' . esc_html( 'wp-content/uploads/' . Paths::dirName() . '/' . Exposure::SNIPPET ) . '</code>'
				);
				?>
			</p>
		</div>
		<?php
	}

	private function onOurScreen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return null !== $screen && false !== strpos( (string) $screen->id, 'migratex' );
	}
}
