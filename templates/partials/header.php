<?php
/**
 * Shared page header: an icon and an uppercase title over a flat rule.
 *
 * @var string $migratex_title      Page title.
 * @var string $migratex_icon       Icon name from MigrateX\Admin\Icons.
 * @var bool   $migratex_storage_ok Whether the backups folder is writable.
 */

defined( 'ABSPATH' ) || exit;

use MigrateX\Admin\Icons;
?>
<header class="om-header">
	<h1 class="om-header__title">
		<?php Icons::render( $migratex_icon, 'om-header__icon' ); ?>
		<span><?php echo esc_html( $migratex_title ); ?></span>
	</h1>
</header>

<?php if ( ! $migratex_storage_ok ) : ?>
	<div class="notice notice-error inline om-notice">
		<p>
			<?php
			printf(
				/* translators: %s: folder path */
				esc_html__( 'MigrateX cannot write to %s. Make that folder writable by the web server, then reload.', 'migratex' ),
				'<code>' . esc_html( \MigrateX\Filesystem\Paths::root() ) . '</code>'
			);
			?>
		</p>
	</div>
<?php endif; ?>
