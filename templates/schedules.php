<?php
/**
 * Schedules screen: tabs on the left, the chosen tab's settings on the right, one form for all of it.
 *
 * @var array<string,mixed>                          $migratex_settings
 * @var array<int,string>                            $migratex_weekdays
 * @var string                                       $migratex_admin_email
 * @var string                                       $migratex_timezone
 * @var string                                       $migratex_next_human
 * @var string                                       $migratex_last_human
 * @var string                                       $migratex_last_status
 * @var array<string,array{icon:string,title:string}> $migratex_providers
 * @var bool                                         $migratex_storage_ok
 */

defined( 'ABSPATH' ) || exit;

use MigrateX\Admin\Icons;

$migratex_title = __( 'Schedules', 'migratex' );
$migratex_icon  = 'clock';

$migratex_tabs = array(
	'scheduler'    => array( 'clock', __( 'Backup Scheduler', 'migratex' ) ),
	'notification' => array( 'mail', __( 'Notification Settings', 'migratex' ) ),
	'retention'    => array( 'layers', __( 'Retention Settings', 'migratex' ) ),
);

$migratex_notify_email = '' !== $migratex_settings['notify_email'] ? $migratex_settings['notify_email'] : $migratex_admin_email;

/** Prints a numeric <select> with zero-padded labels. */
$migratex_numbers = static function ( string $migratex_name, int $migratex_from, int $migratex_to, int $migratex_selected, string $migratex_label ) {
	printf( '<span class="om-select-wrap"><select id="om-s-%1$s" name="%1$s" class="om-select" aria-label="%2$s">', esc_attr( $migratex_name ), esc_attr( $migratex_label ) );
	for ( $migratex_i = $migratex_from; $migratex_i <= $migratex_to; $migratex_i++ ) {
		printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $migratex_i, selected( $migratex_selected, $migratex_i, false ), esc_html( str_pad( (string) $migratex_i, 2, '0', STR_PAD_LEFT ) ) );
	}
	echo '</select>';
	Icons::render( 'chevron-down', 'om-select-wrap__icon' );
	echo '</span>';
};
?>
<div class="wrap om-app" id="om-app" data-om-page="schedules">
	<?php include MIGRATEX_DIR . 'templates/partials/header.php'; ?>

	<div class="om-layout">
		<div class="om-layout__main">
			<form class="om-card om-sched" data-om-sched novalidate>

				<div class="om-sched__tabs" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( 'Schedule settings', 'migratex' ); ?>">
					<?php foreach ( $migratex_tabs as $migratex_key => $migratex_tab ) : ?>
						<button type="button" class="om-tab" role="tab" id="om-tab-<?php echo esc_attr( $migratex_key ); ?>" aria-controls="om-panel-<?php echo esc_attr( $migratex_key ); ?>" aria-selected="<?php echo 'scheduler' === $migratex_key ? 'true' : 'false'; ?>" tabindex="<?php echo 'scheduler' === $migratex_key ? '0' : '-1'; ?>" data-om-tab="<?php echo esc_attr( $migratex_key ); ?>">
							<?php Icons::render( $migratex_tab[0], 'om-tab__icon' ); ?>
							<span class="om-tab__label"><?php echo esc_html( $migratex_tab[1] ); ?></span>
						</button>
					<?php endforeach; ?>

					<p class="om-sched__group" id="om-tab-group-storage"><?php esc_html_e( 'Storage providers', 'migratex' ); ?></p>
					<?php foreach ( $migratex_providers as $migratex_key => $migratex_provider ) : ?>
						<button type="button" class="om-tab om-tab--soon" role="tab" id="om-tab-<?php echo esc_attr( $migratex_key ); ?>" aria-controls="om-panel-<?php echo esc_attr( $migratex_key ); ?>" aria-selected="false" tabindex="-1" data-om-tab="<?php echo esc_attr( $migratex_key ); ?>">
							<?php Icons::render( $migratex_provider['icon'], 'om-tab__icon' ); ?>
							<span class="om-tab__label"><?php echo esc_html( $migratex_provider['title'] ); ?></span>
							<span class="om-badge"><?php esc_html_e( 'Soon', 'migratex' ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>

				<div class="om-sched__panels">

					<?php /* ------------------------------------------------------------ Backup Scheduler */ ?>
					<section class="om-panel" role="tabpanel" id="om-panel-scheduler" aria-labelledby="om-tab-scheduler" tabindex="0">
						<h2 class="om-panel__title"><?php esc_html_e( 'Backup Scheduler', 'migratex' ); ?></h2>

						<div class="om-row om-row--switch">
							<div class="om-row__text">
								<label for="om-s-enabled" class="om-row__label"><?php esc_html_e( 'Enable scheduled backups', 'migratex' ); ?></label>
								<p class="om-row__help"><?php esc_html_e( 'MigrateX makes a full backup on the schedule below and keeps it in your backups folder.', 'migratex' ); ?></p>
							</div>
							<label class="om-switch">
								<input type="checkbox" role="switch" id="om-s-enabled" name="enabled" value="1" <?php checked( $migratex_settings['enabled'] ); ?>>
								<span class="om-switch__track" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Enable scheduled backups', 'migratex' ); ?></span>
							</label>
						</div>

						<fieldset class="om-opts" data-om-when-enabled>
							<legend class="screen-reader-text"><?php esc_html_e( 'When to back up', 'migratex' ); ?></legend>

							<div class="om-opt">
								<label for="om-s-frequency" class="om-opt__label"><?php esc_html_e( 'Frequency', 'migratex' ); ?></label>
								<span class="om-select-wrap">
									<select id="om-s-frequency" name="frequency" class="om-select" data-om-frequency>
										<option value="daily"<?php selected( $migratex_settings['frequency'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'migratex' ); ?></option>
										<option value="weekly"<?php selected( $migratex_settings['frequency'], 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'migratex' ); ?></option>
										<option value="monthly"<?php selected( $migratex_settings['frequency'], 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'migratex' ); ?></option>
									</select>
									<?php Icons::render( 'chevron-down', 'om-select-wrap__icon' ); ?>
								</span>
							</div>

							<div class="om-opt" data-om-for="weekly"<?php echo 'weekly' === $migratex_settings['frequency'] ? '' : ' hidden'; ?>>
								<label for="om-s-weekday" class="om-opt__label"><?php esc_html_e( 'Day of the week', 'migratex' ); ?></label>
								<span class="om-select-wrap">
									<select id="om-s-weekday" name="weekday" class="om-select">
										<?php foreach ( $migratex_weekdays as $migratex_i => $migratex_name ) : ?>
											<option value="<?php echo (int) $migratex_i; ?>"<?php selected( (int) $migratex_settings['weekday'], $migratex_i ); ?>><?php echo esc_html( $migratex_name ); ?></option>
										<?php endforeach; ?>
									</select>
									<?php Icons::render( 'chevron-down', 'om-select-wrap__icon' ); ?>
								</span>
							</div>

							<div class="om-opt" data-om-for="monthly"<?php echo 'monthly' === $migratex_settings['frequency'] ? '' : ' hidden'; ?>>
								<label for="om-s-monthday" class="om-opt__label"><?php esc_html_e( 'Day of the month', 'migratex' ); ?></label>
								<span class="om-select-wrap">
									<select id="om-s-monthday" name="monthday" class="om-select">
										<?php for ( $migratex_i = 1; $migratex_i <= 31; $migratex_i++ ) : ?>
											<option value="<?php echo (int) $migratex_i; ?>"<?php selected( (int) $migratex_settings['monthday'], $migratex_i ); ?>><?php echo (int) $migratex_i; ?></option>
										<?php endfor; ?>
									</select>
									<?php Icons::render( 'chevron-down', 'om-select-wrap__icon' ); ?>
								</span>
								<p class="om-opt__hint"><?php esc_html_e( 'In a month without that day, the backup runs on its last day.', 'migratex' ); ?></p>
							</div>

							<div class="om-opt">
								<span class="om-opt__label" id="om-s-time-label"><?php esc_html_e( 'Time', 'migratex' ); ?></span>
								<div class="om-time" role="group" aria-labelledby="om-s-time-label">
									<?php $migratex_numbers( 'hour', 0, 23, (int) $migratex_settings['hour'], __( 'Hour', 'migratex' ) ); ?>
									<span aria-hidden="true">:</span>
									<?php $migratex_numbers( 'minute', 0, 59, (int) $migratex_settings['minute'], __( 'Minute', 'migratex' ) ); ?>
								</div>
								<p class="om-opt__hint">
									<?php
									printf(
										/* translators: %s: time zone, for example Asia/Karachi or UTC+5 */
										esc_html__( 'In your site\'s time zone (%s).', 'migratex' ),
										'<strong data-om-timezone>' . esc_html( $migratex_timezone ) . '</strong>'
									);
									?>
								</p>
							</div>
						</fieldset>

						<div class="om-status" aria-live="polite">
							<p class="om-status__line"><span class="om-status__label"><?php esc_html_e( 'Next backup', 'migratex' ); ?></span> <span data-om-next><?php echo '' !== $migratex_next_human ? esc_html( $migratex_next_human ) : esc_html__( 'Not scheduled', 'migratex' ); ?></span></p>
							<p class="om-status__line om-status__line--<?php echo esc_attr( '' === $migratex_last_status ? 'none' : $migratex_last_status ); ?>" data-om-last><?php echo esc_html( $migratex_last_human ); ?></p>
						</div>

						<div class="om-panel__footer">
							<button type="submit" class="om-btn om-btn--solid" data-om-save><span><?php esc_html_e( 'Save Changes', 'migratex' ); ?></span></button>
						</div>
					</section>

					<?php /* ------------------------------------------------------------ Notification Settings */ ?>
					<section class="om-panel" role="tabpanel" id="om-panel-notification" aria-labelledby="om-tab-notification" tabindex="0" hidden>
						<h2 class="om-panel__title"><?php esc_html_e( 'Notification Settings', 'migratex' ); ?></h2>

						<div class="om-opt">
							<label for="om-s-notify_email" class="om-opt__label"><?php esc_html_e( 'Notification email address', 'migratex' ); ?></label>
							<input type="email" id="om-s-notify_email" name="notify_email" class="om-input" value="<?php echo esc_attr( $migratex_notify_email ); ?>" maxlength="254" autocomplete="email" data-om-admin-email="<?php echo esc_attr( $migratex_admin_email ); ?>">
							<p class="om-opt__hint"><?php esc_html_e( 'Backup reports are sent here. It starts as your site\'s administrator address.', 'migratex' ); ?></p>
						</div>

						<fieldset class="om-checks">
							<legend class="om-opt__label"><?php esc_html_e( 'Send an email', 'migratex' ); ?></legend>
							<label class="om-check"><span class="om-checkbox"><input type="checkbox" name="notify_success" value="1" <?php checked( $migratex_settings['notify_success'] ); ?>><?php Icons::render( 'check', 'om-checkbox__tick' ); ?></span> <span><?php esc_html_e( 'Notify on backup success', 'migratex' ); ?></span></label>
							<label class="om-check"><span class="om-checkbox"><input type="checkbox" name="notify_failure" value="1" <?php checked( $migratex_settings['notify_failure'] ); ?>><?php Icons::render( 'check', 'om-checkbox__tick' ); ?></span> <span><?php esc_html_e( 'Notify on backup failure', 'migratex' ); ?></span></label>
						</fieldset>

						<div class="om-panel__footer">
							<button type="submit" class="om-btn om-btn--solid" data-om-save><span><?php esc_html_e( 'Save Changes', 'migratex' ); ?></span></button>
						</div>
					</section>

					<?php /* ------------------------------------------------------------ Retention Settings */ ?>
					<section class="om-panel" role="tabpanel" id="om-panel-retention" aria-labelledby="om-tab-retention" tabindex="0" hidden>
						<h2 class="om-panel__title"><?php esc_html_e( 'Retention Settings', 'migratex' ); ?></h2>

						<div class="om-row om-row--switch">
							<div class="om-row__text">
								<label for="om-s-retention_enabled" class="om-row__label"><?php esc_html_e( 'Limit the number of backups stored locally', 'migratex' ); ?></label>
							</div>
							<label class="om-switch">
								<input type="checkbox" role="switch" id="om-s-retention_enabled" name="retention_enabled" value="1" <?php checked( $migratex_settings['retention_enabled'] ); ?>>
								<span class="om-switch__track" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Limit the number of backups stored locally', 'migratex' ); ?></span>
							</label>
						</div>

						<div class="om-opt" data-om-when-retention>
							<label for="om-s-retention_max" class="om-opt__label"><?php esc_html_e( 'Maximum backups to retain', 'migratex' ); ?></label>
							<input type="number" id="om-s-retention_max" name="retention_max" class="om-input om-input--short" min="1" max="365" step="1" inputmode="numeric" value="<?php echo (int) $migratex_settings['retention_max']; ?>" aria-describedby="om-s-retention-help">
						</div>

						<p class="om-opt__hint om-opt__hint--block" id="om-s-retention-help">
							<?php esc_html_e( 'When a new scheduled backup completes, the oldest backup archive exceeding this number will be safely deleted to conserve disk space.', 'migratex' ); ?>
						</p>

						<label class="om-check om-check--block" data-om-when-retention>
							<span class="om-checkbox"><input type="checkbox" name="retention_manual" value="1" <?php checked( $migratex_settings['retention_manual'] ); ?>><?php Icons::render( 'check', 'om-checkbox__tick' ); ?></span>
							<span>
								<?php esc_html_e( 'Also count backups I made by hand', 'migratex' ); ?>
								<small><?php esc_html_e( 'Off by default: only backups made by this schedule are ever deleted, so a backup you took before a change is never removed automatically.', 'migratex' ); ?></small>
							</span>
						</label>

						<div class="om-panel__footer">
							<button type="submit" class="om-btn om-btn--solid" data-om-save><span><?php esc_html_e( 'Save Changes', 'migratex' ); ?></span></button>
						</div>
					</section>

					<?php /* ------------------------------------------------------------ Storage providers (later) */ ?>
					<?php foreach ( $migratex_providers as $migratex_key => $migratex_provider ) : ?>
						<section class="om-panel om-panel--soon" role="tabpanel" id="om-panel-<?php echo esc_attr( $migratex_key ); ?>" aria-labelledby="om-tab-<?php echo esc_attr( $migratex_key ); ?>" tabindex="0" hidden>
							<h2 class="om-panel__title"><?php echo esc_html( $migratex_provider['title'] ); ?></h2>
							<div class="om-soon">
								<?php Icons::render( $migratex_provider['icon'], 'om-soon__icon' ); ?>
								<p class="om-soon__title"><?php esc_html_e( 'Configurable in next phase', 'migratex' ); ?></p>
								<p class="om-soon__text"><?php esc_html_e( 'Sending backups to an online storage provider is coming. Until then, scheduled backups are kept on this server, in your backups folder.', 'migratex' ); ?></p>
							</div>
						</section>
					<?php endforeach; ?>
				</div>
			</form>
		</div>

		<?php include MIGRATEX_DIR . 'templates/partials/sidebar.php'; ?>
	</div>
</div>
