<?php
/**
 * Export screen.
 *
 * @var string $migratex_site_name
 * @var bool   $migratex_storage_ok
 */

defined( 'ABSPATH' ) || exit;

use MigrateX\Admin\Icons;

$migratex_title = __( 'Export site', 'migratex' );
$migratex_icon  = 'upload';

/**
 * Where an export can go. Only FILE works today; the rest are shown, disabled, so the menu
 * reads as a destination list. Each entry: icon, label, enabled.
 */
$migratex_destinations = array(
	'file'   => array( 'file', __( 'FILE', 'migratex' ), true ),
	'ftp'    => array( 'server', __( 'FTP', 'migratex' ), false ),
	'gdrive' => array( 'cloud', __( 'GOOGLE DRIVE', 'migratex' ), false ),
	'dbox'   => array( 'box', __( 'DROPBOX', 'migratex' ), false ),
	's3'     => array( 'hard-drive', __( 'AMAZON S3', 'migratex' ), false ),
);

/**
 * The header every find/replace row wears. The two chips show a placeholder until the fields are typed
 * in (export.js swaps their text, and puts the placeholder back when a field is emptied).
 */
$migratex_find_title = sprintf(
	/* translators: 1: "text" placeholder, 2: "another-text" placeholder */
	esc_html__( 'Search for %1$s Replace with %2$s in the database', 'migratex' ),
	'<code class="om-ph" data-om-chip="find" data-om-default="' . esc_attr__( 'text', 'migratex' ) . '">' . esc_html__( 'text', 'migratex' ) . '</code>',
	'<code class="om-ph" data-om-chip="replace" data-om-default="' . esc_attr__( 'another-text', 'migratex' ) . '">' . esc_html__( 'another-text', 'migratex' ) . '</code>'
);
?>
<div class="wrap om-app" id="om-app" data-om-page="export">
	<?php include MIGRATEX_DIR . 'templates/partials/header.php'; ?>

	<div class="om-layout">
		<div class="om-layout__main">
			<section class="om-card" aria-label="<?php esc_attr_e( 'Export your site', 'migratex' ); ?>">

				<section class="om-find" data-om-find aria-label="<?php esc_attr_e( 'Find and replace', 'migratex' ); ?>">
					<p class="om-hint om-hint--tight"><?php esc_html_e( 'Optional. The text is changed everywhere it appears in the exported database, including inside serialized data.', 'migratex' ); ?></p>

					<div class="om-find__rows" data-om-rows></div>

					<button type="button" class="om-btn om-btn--add" data-om-add-row>
						<?php Icons::render( 'plus' ); ?>
						<span><?php esc_html_e( 'ADD', 'migratex' ); ?></span>
					</button>

					<template data-om-row-template>
						<details class="om-find__row" data-om-row open>
							<summary class="om-find__head">
								<span class="om-find__title"><?php echo $migratex_find_title; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped strings above. ?></span>
								<?php Icons::render( 'chevron-right', 'om-find__chevron' ); ?>
							</summary>
							<div class="om-find__body">
								<div class="om-find__fields">
									<label>
										<span class="screen-reader-text"><?php esc_html_e( 'Search for', 'migratex' ); ?></span>
										<input type="text" data-om-find-input maxlength="1000" autocomplete="off" spellcheck="false" placeholder="<?php esc_attr_e( 'Search for', 'migratex' ); ?>">
									</label>
									<label>
										<span class="screen-reader-text"><?php esc_html_e( 'Replace with', 'migratex' ); ?></span>
										<input type="text" data-om-replace-input maxlength="1000" autocomplete="off" spellcheck="false" placeholder="<?php esc_attr_e( 'Replace with', 'migratex' ); ?>">
									</label>
								</div>
								<button type="button" class="om-find__remove" data-om-remove-row aria-label="<?php esc_attr_e( 'Remove this row', 'migratex' ); ?>" title="<?php esc_attr_e( 'Remove this row', 'migratex' ); ?>">
									<?php Icons::render( 'trash' ); ?>
								</button>
							</div>
						</details>
					</template>
				</section>

				<details class="om-accordion om-accordion--advanced" data-om-advanced>
					<summary>
						<?php Icons::render( 'chevron-right', 'om-accordion__chevron' ); ?>
						<span class="om-accordion__title"><?php esc_html_e( 'Advanced options (click to expand)', 'migratex' ); ?></span>
					</summary>
					<div class="om-accordion__body om-advanced__body">
						<label class="om-check"><span class="om-checkbox"><input type="checkbox" data-om-option="exclude_revisions"><?php Icons::render( 'check', 'om-checkbox__tick' ); ?></span> <?php esc_html_e( 'Do not export post revisions', 'migratex' ); ?></label>
						<label class="om-check"><span class="om-checkbox"><input type="checkbox" data-om-option="exclude_spam"><?php Icons::render( 'check', 'om-checkbox__tick' ); ?></span> <?php esc_html_e( 'Do not export spam comments', 'migratex' ); ?></label>
						<label class="om-check"><span class="om-checkbox"><input type="checkbox" data-om-option="exclude_inactive_themes"><?php Icons::render( 'check', 'om-checkbox__tick' ); ?></span> <?php esc_html_e( 'Do not export inactive themes', 'migratex' ); ?></label>
						<label class="om-check"><span class="om-checkbox"><input type="checkbox" data-om-option="exclude_media"><?php Icons::render( 'check', 'om-checkbox__tick' ); ?></span> <?php esc_html_e( 'Do not export media library (files)', 'migratex' ); ?></label>
					</div>
				</details>

				<div class="om-actions">
					<div class="om-dropdown" data-om-dropdown>
						<button type="button" class="om-btn om-btn--outline om-export-btn" data-om-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-controls="om-export-menu"<?php disabled( ! $migratex_storage_ok ); ?>>
							<?php Icons::render( 'upload' ); ?>
							<span><?php esc_html_e( 'EXPORT SITE TO', 'migratex' ); ?></span>
							<?php Icons::render( 'chevron-down', 'om-caret' ); ?>
						</button>
						<ul class="om-menu" id="om-export-menu" role="menu" hidden>
							<?php foreach ( $migratex_destinations as $migratex_key => $migratex_destination ) : ?>
								<li role="none">
									<?php if ( $migratex_destination[2] ) : ?>
										<button type="button" role="menuitem" class="om-menu__item" data-om-target="<?php echo esc_attr( $migratex_key ); ?>">
											<?php Icons::render( $migratex_destination[0] ); ?>
											<span class="om-menu__label"><?php echo esc_html( $migratex_destination[1] ); ?></span>
										</button>
									<?php else : ?>
										<span role="menuitem" class="om-menu__item is-disabled" aria-disabled="true">
											<?php Icons::render( $migratex_destination[0] ); ?>
											<span class="om-menu__label"><?php echo esc_html( $migratex_destination[1] ); ?></span>
											<span class="om-badge"><?php esc_html_e( 'Soon', 'migratex' ); ?></span>
										</span>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
					<p class="om-hint om-hint--inline">
						<?php
						printf(
							/* translators: %s: link to backups screen */
							esc_html__( 'Finished exports are kept on the server under %s.', 'migratex' ),
							'<a href="' . esc_url( admin_url( 'admin.php?page=migratex-backups' ) ) . '">' . esc_html__( 'Backups', 'migratex' ) . '</a>'
						);
						?>
					</p>
				</div>
			</section>
		</div>

		<?php include MIGRATEX_DIR . 'templates/partials/sidebar.php'; ?>
	</div>
</div>
