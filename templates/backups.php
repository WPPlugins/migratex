<?php
/**
 * Backups screen.
 *
 * @var array<int,array<string,mixed>> $migratex_backups
 * @var bool                           $migratex_storage_ok
 */

defined( 'ABSPATH' ) || exit;

use MigrateX\Admin\Icons;

$migratex_title = __( 'Backups', 'migratex' );
$migratex_icon  = 'box';
?>
<div class="wrap om-app" id="om-app" data-om-page="backups">
	<?php include MIGRATEX_DIR . 'templates/partials/header.php'; ?>

	<div class="om-layout">
		<div class="om-layout__main">
			<?php include MIGRATEX_DIR . 'templates/partials/resume-banner.php'; ?>

			<section class="om-card" aria-label="<?php esc_attr_e( 'Backups on this server', 'migratex' ); ?>">

				<div class="om-empty" data-om-empty<?php echo $migratex_backups ? ' hidden' : ''; ?>>
					<?php Icons::render( 'box', 'om-empty__icon' ); ?>
					<p class="om-empty__text"><?php esc_html_e( 'No backups found. Create a new one?', 'migratex' ); ?></p>
					<a class="om-btn om-btn--outline" href="<?php echo esc_url( admin_url( 'admin.php?page=migratex' ) ); ?>">
						<?php Icons::render( 'upload' ); ?>
						<span><?php esc_html_e( 'CREATE BACKUP', 'migratex' ); ?></span>
					</a>
				</div>

				<div class="om-table-wrap" data-om-table-wrap>
					<table class="om-table" data-om-table<?php echo $migratex_backups ? '' : ' hidden'; ?>>
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'File name', 'migratex' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Date', 'migratex' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Size', 'migratex' ); ?></th>
								<th scope="col" class="om-table__actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'migratex' ); ?></span></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $migratex_backups as $migratex_backup ) : ?>
								<tr data-om-row="<?php echo esc_attr( $migratex_backup['file'] ); ?>">
									<td class="om-table__file"><span class="om-table__name"><?php Icons::render( 'file', 'om-table__icon' ); ?><span><?php echo esc_html( $migratex_backup['file'] ); ?></span></span></td>
									<td><?php echo esc_html( $migratex_backup['created'] ); ?></td>
									<td><?php echo esc_html( $migratex_backup['size_human'] ); ?></td>
									<td class="om-table__actions">
										<button type="button" class="om-btn om-btn--small" data-om-restore="<?php echo esc_attr( $migratex_backup['file'] ); ?>">
											<?php Icons::render( 'restore' ); ?><span><?php esc_html_e( 'Restore', 'migratex' ); ?></span>
										</button>
										<a class="om-btn om-btn--small" href="<?php echo esc_url( $migratex_backup['url'] ); ?>" data-om-download="<?php echo esc_attr( $migratex_backup['file'] ); ?>">
											<?php Icons::render( 'download' ); ?><span><?php esc_html_e( 'Download', 'migratex' ); ?></span>
										</a>
										<button type="button" class="om-btn om-btn--small om-btn--danger" data-om-delete="<?php echo esc_attr( $migratex_backup['file'] ); ?>">
											<?php Icons::render( 'trash' ); ?><span><?php esc_html_e( 'Delete', 'migratex' ); ?></span>
										</button>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
		</div>

		<?php include MIGRATEX_DIR . 'templates/partials/sidebar.php'; ?>
	</div>
</div>
