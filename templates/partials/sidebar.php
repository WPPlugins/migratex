<?php
/**
 * Right-hand column: support channels and the feedback form.
 *
 * The form is submitted by assets/js/feedback.js through the plugin's own endpoint
 * (feedback/send), which checks the nonce and capability and then emails the developer.
 * Support addresses come from MigrateX\Support\Contact and can be filtered.
 */

defined( 'ABSPATH' ) || exit;

use MigrateX\Admin\Icons;
use MigrateX\Http\Controller\FeedbackController;
use MigrateX\Support\Contact;
?>
<aside class="om-side" aria-label="<?php esc_attr_e( 'Support and feedback', 'migratex' ); ?>">
	<div class="om-card om-side__card">

		<h2 class="om-side__title"><?php esc_html_e( 'CONTACT SUPPORT', 'migratex' ); ?></h2>
		<ul class="om-contact">
			<?php foreach ( Contact::channels() as $migratex_key => $migratex_channel ) : ?>
				<li>
					<a class="om-contact__link om-contact__link--<?php echo esc_attr( (string) $migratex_key ); ?>" href="<?php echo esc_url( $migratex_channel['url'], array( 'https', 'http', 'mailto' ) ); ?>"<?php echo ! empty( $migratex_channel['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
						<?php Icons::render( (string) $migratex_channel['icon'], 'om-contact__icon' ); ?>
						<span class="om-contact__text">
							<strong><?php echo str_replace( '@', '@<wbr>', esc_html( $migratex_channel['label'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped first; only a line-break hint is added. ?></strong>
							<small><?php echo esc_html( $migratex_channel['detail'] ); ?></small>
						</span>
						<?php if ( ! empty( $migratex_channel['external'] ) ) : ?>
							<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'migratex' ); ?></span>
						<?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>

		<form class="om-feedback" data-om-feedback novalidate>
			<h2 class="om-side__title"><?php esc_html_e( 'LEAVE FEEDBACK', 'migratex' ); ?></h2>

			<div class="om-field">
				<label for="om-fb-email"><?php esc_html_e( 'Your email', 'migratex' ); ?></label>
				<input type="email" id="om-fb-email" name="email" value="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" required autocomplete="email" maxlength="254">
			</div>

			<div class="om-field">
				<label for="om-fb-type"><?php esc_html_e( 'Feedback type', 'migratex' ); ?></label>
				<span class="om-select-wrap om-select-wrap--block">
					<select id="om-fb-type" name="type" class="om-select">
						<?php foreach ( FeedbackController::types() as $migratex_value => $migratex_label ) : ?>
							<option value="<?php echo esc_attr( $migratex_value ); ?>"><?php echo esc_html( $migratex_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php Icons::render( 'chevron-down', 'om-select-wrap__icon' ); ?>
				</span>
			</div>

			<div class="om-field">
				<label for="om-fb-message"><?php esc_html_e( 'Message', 'migratex' ); ?></label>
				<textarea id="om-fb-message" name="message" rows="4" required maxlength="<?php echo esc_attr( (string) FeedbackController::MAX_MESSAGE ); ?>" placeholder="<?php esc_attr_e( 'Describe your issue or suggestion...', 'migratex' ); ?>"></textarea>
			</div>

			<button type="submit" class="om-btn om-btn--solid om-feedback__send" data-om-feedback-send>
				<?php Icons::render( 'loader', 'om-feedback__spinner' ); ?>
				<?php Icons::render( 'send', 'om-feedback__plane' ); ?>
				<span data-om-feedback-label><?php esc_html_e( 'Send Feedback', 'migratex' ); ?></span>
			</button>

			<p class="om-feedback__status" data-om-feedback-status role="status" aria-live="polite" hidden></p>

			<p class="om-feedback__privacy"><?php esc_html_e( 'Sends your message and email, this site’s address, and the WordPress, PHP and MigrateX versions to the developer.', 'migratex' ); ?></p>
		</form>
	</div>
</aside>
