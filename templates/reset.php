<?php
/**
 * Reset Hub screen.
 *
 * @var array<string,array{icon:string,title:string,description:string,action:string,blocked:bool}> $migratex_tools
 * @var bool                                                                          $migratex_storage_ok
 */

defined( 'ABSPATH' ) || exit;

use MigrateX\Admin\Icons;

$migratex_title = __( 'Reset Hub', 'migratex' );
$migratex_icon  = 'power';
?>
<div class="wrap om-app" id="om-app" data-om-page="reset">
	<?php include MIGRATEX_DIR . 'templates/partials/header.php'; ?>

	<div class="om-layout">
		<div class="om-layout__main">
			<section class="om-card om-tools" aria-label="<?php esc_attr_e( 'Reset tools', 'migratex' ); ?>">
				<div class="om-tools__intro">
					<?php Icons::render( 'alert', 'om-tools__intro-icon' ); ?>
					<p>
						<?php esc_html_e( 'These tools permanently delete data. Create a backup first. MigrateX itself and your backups are never removed.', 'migratex' ); ?>
					</p>
				</div>

				<?php foreach ( $migratex_tools as $migratex_key => $migratex_tool ) : ?>
					<article class="om-tool" data-om-tool="<?php echo esc_attr( $migratex_key ); ?>">
						<div class="om-tool__icon"><?php Icons::render( $migratex_tool['icon'] ); ?></div>
						<div class="om-tool__text">
							<h2 class="om-tool__title"><?php echo esc_html( $migratex_tool['title'] ); ?></h2>
							<p class="om-tool__desc"><?php echo esc_html( $migratex_tool['description'] ); ?></p>
							<?php if ( ! empty( $migratex_tool['blocked'] ) ) : ?>
								<p class="om-tool__desc"><strong><?php echo esc_html( \MigrateX\Reset\ResetScope::networkMessage( (string) $migratex_key ) ); ?></strong></p>
							<?php endif; ?>
						</div>
						<div class="om-tool__actions">
							<button type="button" class="om-btn om-btn--dark" data-om-reset="<?php echo esc_attr( $migratex_key ); ?>"<?php disabled( ! $migratex_storage_ok || ! empty( $migratex_tool['blocked'] ) ); ?>><?php echo esc_html( $migratex_tool['action'] ); ?></button>
							<button type="button" class="om-btn om-btn--outline" data-om-backup<?php disabled( ! $migratex_storage_ok ); ?>><?php esc_html_e( 'Create Backup', 'migratex' ); ?></button>
						</div>
					</article>
				<?php endforeach; ?>
			</section>
		</div>

		<?php include MIGRATEX_DIR . 'templates/partials/sidebar.php'; ?>
	</div>
</div>
