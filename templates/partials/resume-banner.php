<?php
/**
 * Shown when a restore is already on the server: after a reload or a closed tab, or one that
 * started on another screen. Filled in by OM.restore.offerResume() (assets/js/restore.js).
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="om-banner" data-om-resume hidden>
	<p data-om-resume-text><strong><?php esc_html_e( 'An import is already in progress.', 'migratex' ); ?></strong>
	<span data-om-resume-help></span></p>
	<div class="om-banner__actions">
		<button type="button" class="om-btn om-btn--solid" data-om-resume-go hidden><?php esc_html_e( 'Resume', 'migratex' ); ?></button>
		<button type="button" class="om-btn om-btn--quiet" data-om-resume-cancel><?php esc_html_e( 'Cancel the import', 'migratex' ); ?></button>
	</div>
</div>
