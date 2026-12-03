<?php
/**
 * Site-to-Site screen.
 *
 * @var array<int,array<string,mixed>>    $migratex_backups
 * @var array<string,mixed>|null          $migratex_active          The key that is out there now, if any (never its secret).
 * @var string|null                       $migratex_insecure_reason Why this site cannot be used, or null.
 * @var int                               $migratex_ttl_minutes
 * @var bool                              $migratex_storage_ok
 */

defined( 'ABSPATH' ) || exit;

use MigrateX\Admin\Icons;

$migratex_title = __( 'Site-to-Site', 'migratex' );
$migratex_icon  = 'sync';
?>
<div class="wrap om-app" id="om-app" data-om-page="remote">
	<?php include MIGRATEX_DIR . 'templates/partials/header.php'; ?>

	<div class="om-layout">
		<div class="om-layout__main">
			<?php include MIGRATEX_DIR . 'templates/partials/resume-banner.php'; ?>

			<section class="om-card om-remote" aria-labelledby="om-remote-source-title">
				<h2 class="om-remote__title" id="om-remote-source-title"><?php esc_html_e( 'Send this site (source)', 'migratex' ); ?></h2>
				<p class="om-remote__help">
					<?php
					printf(
						/* translators: %d: minutes */
						esc_html__( 'Pick a backup and generate a connection key. Paste the key on the other site. The key works once and expires after %d minutes. Anyone who has the whole key can use it until then, so do not share it.', 'migratex' ),
						(int) $migratex_ttl_minutes
					);
					?>
				</p>

				<?php if ( null !== $migratex_insecure_reason ) : ?>
					<p class="om-run__error" role="alert"><?php echo esc_html( $migratex_insecure_reason ); ?></p>
				<?php elseif ( ! $migratex_backups ) : ?>
					<p class="om-remote__help">
						<?php esc_html_e( 'There is no backup to send yet.', 'migratex' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=migratex' ) ); ?>"><?php esc_html_e( 'Create one first.', 'migratex' ); ?></a>
					</p>
				<?php else : ?>
					<div class="om-field">
						<label for="om-remote-file"><?php esc_html_e( 'Backup to send', 'migratex' ); ?></label>
						<select id="om-remote-file" data-om-remote-file>
							<?php foreach ( $migratex_backups as $migratex_backup ) : ?>
								<option value="<?php echo esc_attr( $migratex_backup['file'] ); ?>">
									<?php echo esc_html( $migratex_backup['file'] . ' · ' . $migratex_backup['size_human'] . ' · ' . $migratex_backup['created'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
					<button type="button" class="om-btn om-btn--solid" data-om-remote-create>
						<?php Icons::render( 'shield' ); ?><span><?php esc_html_e( 'Generate Connection Key', 'migratex' ); ?></span>
					</button>
				<?php endif; ?>

				<p class="om-run__error" data-om-remote-error role="alert" hidden></p>

				<div class="om-remote__key" data-om-remote-keybox<?php echo $migratex_active ? '' : ' hidden'; ?>>
					<div class="om-field" data-om-remote-keyfield hidden>
						<label for="om-remote-key"><?php esc_html_e( 'Connection key', 'migratex' ); ?></label>
						<textarea id="om-remote-key" data-om-remote-key readonly rows="4" spellcheck="false"></textarea>
					</div>
					<p class="om-remote__status" data-om-remote-status role="status">
						<?php if ( $migratex_active ) : ?>
							<?php
							printf(
								/* translators: %s: backup file name */
								esc_html__( 'A connection key for %s is active. It cannot be shown again; revoke it and generate a new one if you need it.', 'migratex' ),
								'<strong>' . esc_html( (string) $migratex_active['file'] ) . '</strong>'
							);
							?>
						<?php endif; ?>
					</p>
					<p class="om-remote__countdown">
						<?php esc_html_e( 'Expires in', 'migratex' ); ?>
						<strong data-om-remote-countdown data-om-seconds="<?php echo esc_attr( (string) ( $migratex_active ? $migratex_active['expires_in'] : 0 ) ); ?>">--:--</strong>
					</p>
					<div class="om-remote__actions">
						<button type="button" class="om-btn om-btn--outline" data-om-remote-copy hidden>
							<?php Icons::render( 'file' ); ?><span><?php esc_html_e( 'Copy key', 'migratex' ); ?></span>
						</button>
						<button type="button" class="om-btn om-btn--danger" data-om-remote-revoke>
							<?php Icons::render( 'trash' ); ?><span><?php esc_html_e( 'Revoke', 'migratex' ); ?></span>
						</button>
					</div>
				</div>
			</section>

			<section class="om-card om-remote" aria-labelledby="om-remote-dest-title">
				<h2 class="om-remote__title" id="om-remote-dest-title"><?php esc_html_e( 'Receive a site (destination)', 'migratex' ); ?></h2>
				<p class="om-remote__help"><?php esc_html_e( 'Paste the connection key from the other site. This site connects to it directly and pulls the backup in pieces, then restores it. Your current site is replaced, exactly as with an import.', 'migratex' ); ?></p>
				<?php if ( ! $migratex_storage_ok ) : ?>
					<p class="om-run__error" role="alert"><?php esc_html_e( 'The backups folder is not writable, so nothing can be received here.', 'migratex' ); ?></p>
				<?php endif; ?>
				<div class="om-field">
					<label for="om-remote-input"><?php esc_html_e( 'Connection key', 'migratex' ); ?></label>
					<textarea id="om-remote-input" data-om-remote-input rows="4" spellcheck="false" autocomplete="off" placeholder="omk1.…"></textarea>
				</div>
				<button type="button" class="om-btn om-btn--solid" data-om-remote-pull<?php echo $migratex_storage_ok ? '' : ' disabled'; ?>>
					<?php Icons::render( 'sync' ); ?><span><?php esc_html_e( 'Connect & Pull', 'migratex' ); ?></span>
				</button>
				<p class="om-run__error" data-om-pull-error role="alert" hidden></p>
			</section>
		</div>

		<?php include MIGRATEX_DIR . 'templates/partials/sidebar.php'; ?>
	</div>
</div>
