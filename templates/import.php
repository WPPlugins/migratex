<?php
/**
 * Import screen.
 *
 * @var string $migratex_chunk_mb
 * @var string $migratex_php_upload
 * @var string $migratex_extension
 * @var string $migratex_free_space
 * @var string $migratex_memory_note
 * @var bool   $migratex_storage_ok
 */

defined( 'ABSPATH' ) || exit;

use MigrateX\Admin\Icons;

$migratex_title = __( 'Import site', 'migratex' );
$migratex_icon  = 'download';

$migratex_sources = array(
	'file' => array( 'file', __( 'FILE', 'migratex' ), true ),
	'url'  => array( 'link', __( 'URL', 'migratex' ), false ),
	'ftp'  => array( 'server', __( 'FTP', 'migratex' ), false ),
	'dbox' => array( 'box', __( 'DROPBOX', 'migratex' ), false ),
);
?>
<div class="wrap om-app" id="om-app" data-om-page="import">
	<?php include MIGRATEX_DIR . 'templates/partials/header.php'; ?>

	<div class="om-layout">
		<div class="om-layout__main">

			<?php include MIGRATEX_DIR . 'templates/partials/resume-banner.php'; ?>

			<section class="om-card" aria-label="<?php esc_attr_e( 'Import a site', 'migratex' ); ?>">
				<div class="om-drop<?php echo $migratex_storage_ok ? '' : ' is-disabled'; ?>" data-om-drop tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Choose a backup to import', 'migratex' ); ?>">
					<?php Icons::render( 'upload-cloud', 'om-drop__icon' ); ?>
					<p class="om-drop__title"><?php esc_html_e( 'Drag & Drop a backup to import it', 'migratex' ); ?></p>

					<div class="om-dropdown" data-om-dropdown>
						<button type="button" class="om-btn om-btn--outline om-export-btn" data-om-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-controls="om-import-menu"<?php disabled( ! $migratex_storage_ok ); ?>>
							<?php Icons::render( 'bars' ); ?>
							<span><?php esc_html_e( 'IMPORT FROM', 'migratex' ); ?></span>
						</button>
						<ul class="om-menu" id="om-import-menu" role="menu" hidden>
							<?php foreach ( $migratex_sources as $migratex_key => $migratex_source ) : ?>
								<li role="none">
									<?php if ( $migratex_source[2] ) : ?>
										<button type="button" role="menuitem" class="om-menu__item" data-om-target="<?php echo esc_attr( $migratex_key ); ?>">
											<?php Icons::render( $migratex_source[0] ); ?>
											<span class="om-menu__label"><?php echo esc_html( $migratex_source[1] ); ?></span>
										</button>
									<?php else : ?>
										<span role="menuitem" class="om-menu__item is-disabled" aria-disabled="true">
											<?php Icons::render( $migratex_source[0] ); ?>
											<span class="om-menu__label"><?php echo esc_html( $migratex_source[1] ); ?></span>
											<span class="om-badge"><?php esc_html_e( 'Soon', 'migratex' ); ?></span>
										</span>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>

					<input type="file" class="om-drop__input" data-om-file accept=".<?php echo esc_attr( $migratex_extension ); ?>" hidden>
					<p class="om-drop__rule" data-om-drop-error role="alert" hidden></p>
				</div>

				<div class="om-note">
					<?php Icons::render( 'info', 'om-note__icon' ); ?>
					<div>
						<p>
							<strong><?php esc_html_e( 'Chunking enabled:', 'migratex' ); ?></strong>
							<?php
							printf(
								/* translators: 1: server upload limit, 2: chunk size in MB */
								esc_html__( 'your server’s upload limit (%1$s) does not apply. The backup is sent in %2$s MB pieces, so there is no file size restriction.', 'migratex' ),
								esc_html( $migratex_php_upload ),
								esc_html( (string) $migratex_chunk_mb )
							);
							?>
						</p>
						<?php if ( '' !== $migratex_free_space ) : ?>
							<p>
								<?php
								printf(
									/* translators: %s: free disk space */
									esc_html__( 'Free disk space: %s. A restore needs about 2.5 times the backup size while it runs.', 'migratex' ),
									esc_html( $migratex_free_space )
								);
								?>
							</p>
						<?php endif; ?>
						<p><?php esc_html_e( 'The live database is only replaced at the very last step. If anything fails before that, your site is left as it was.', 'migratex' ); ?></p>
					</div>
				</div>
			</section>
		</div>

		<?php include MIGRATEX_DIR . 'templates/partials/sidebar.php'; ?>
	</div>
</div>
