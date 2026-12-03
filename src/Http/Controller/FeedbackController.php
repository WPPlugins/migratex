<?php

namespace MigrateX\Http\Controller;

use MigrateX\Http\HttpException;
use MigrateX\Http\Request;
use MigrateX\Http\Response;
use MigrateX\Support\Contact;
use MigrateX\Support\MailGuard;

/**
 * Sends the sidebar feedback form to the developer by email.
 *
 * Reaches this point only through Router, so the nonce and the manage_options capability
 * have already been checked by Guard, like every other route.
 *
 * What is sent is exactly what the form's note tells the user: their message and email
 * address, the site URL, and the WordPress, PHP and plugin versions.
 */
final class FeedbackController extends Controller {

	public const MAX_MESSAGE = 5000;

	/** Messages one user may send per hour. Filterable with migratex_feedback_rate_limit. */
	private const DEFAULT_LIMIT = 5;

	/**
	 * @return array<string,string> Value => label, in the order the form lists them.
	 */
	public static function types(): array {
		return array(
			'bug'      => __( 'Bug Report', 'migratex' ),
			'feature'  => __( 'Feature Request', 'migratex' ),
			'question' => __( 'General Question', 'migratex' ),
		);
	}

	public function send( Request $request ): Response {
		// Validated as typed, not "repaired": sanitize_email() would quietly turn a malformed or
		// malicious value (line breaks, a second address) into some other valid-looking address.
		// is_email() already rejects spaces, commas and multiple @, and the check below rejects
		// anything that could start a new header line.
		$email = trim( $request->raw( 'email' ) );
		if ( 1 === preg_match( '/[\r\n\x00<>,;]/', $email ) || ! is_email( $email ) ) {
			throw new HttpException( 'om_fb_email', esc_html__( 'Please enter a valid email address so we can reply.', 'migratex' ), 400 );
		}

		$types = self::types();
		$type  = $request->str( 'type' );
		if ( ! isset( $types[ $type ] ) ) {
			throw new HttpException( 'om_fb_type', esc_html__( 'Please choose what kind of feedback this is.', 'migratex' ), 400 );
		}

		// Tags are removed and line breaks kept; control characters never reach the mail.
		$message = trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', sanitize_textarea_field( $request->raw( 'message' ) ) ) );
		if ( '' === $message ) {
			throw new HttpException( 'om_fb_message', esc_html__( 'Please write a message.', 'migratex' ), 400 );
		}
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $message ) > self::MAX_MESSAGE : strlen( $message ) > self::MAX_MESSAGE ) {
			throw new HttpException( 'om_fb_long', sprintf( /* translators: %s: character limit */ esc_html__( 'Please keep the message under %s characters.', 'migratex' ), esc_html( number_format_i18n( self::MAX_MESSAGE ) ) ), 400 );
		}

		// The page sends the same id with every attempt at one message. If an earlier attempt got the
		// mail out but its reply was lost (a proxy error page), a retry through the other transport
		// must not send it a second time.
		$request_id = $request->str( 'request_id' );
		$done_key   = 1 === preg_match( '/^[a-f0-9-]{8,64}$/', $request_id ) ? 'migratex_fb_done_' . $request_id : '';
		if ( '' !== $done_key && get_transient( $done_key ) ) {
			return Response::data( array( 'message' => __( 'Thank you! Your feedback has been sent.', 'migratex' ) ) );
		}

		// A form that sends mail is a magnet for abuse (a stolen session, a script in a loop).
		$key   = 'migratex_fb_' . get_current_user_id();
		$sent  = (int) get_transient( $key );
		$limit = max( 1, (int) apply_filters( 'migratex_feedback_rate_limit', self::DEFAULT_LIMIT ) );
		if ( $sent >= $limit ) {
			throw new HttpException( 'om_fb_rate', esc_html__( 'You have sent several messages in the last hour. Please wait a while, or use WhatsApp or email instead.', 'migratex' ), 429 );
		}

		$label   = $types[ $type ];
		$site    = site_url();
		$subject = (string) preg_replace( '/[\r\n]+/', ' ', sprintf( '[MigrateX Feedback] %s from %s', $label, $site ) );
		$body    = implode(
			"\n",
			array(
				'Type: ' . $label,
				'From: ' . $email,
				'',
				'Message:',
				$message,
				'',
				'--- Environment ---',
				'Site URL: ' . $site,
				'WordPress: ' . get_bloginfo( 'version' ),
				'PHP: ' . PHP_VERSION,
				'MigrateX: ' . MIGRATEX_VERSION,
			)
		);

		// The address was validated above and contains no line break, so it cannot add headers.
		// MailGuard never lets a broken mail setup throw or hang: it answers yes or no, quickly.
		$guard     = new MailGuard();
		$delivered = $guard->send( Contact::recipient(), $subject, $body, array( 'Reply-To: ' . $email ) );

		if ( ! $delivered ) {
			// HTTP 200 with success:false, not a 5xx: a CDN or proxy would swap a 5xx body for its own
			// error page and the person would never see this message.
			return Response::failure(
				'om_fb_mail',
				__( 'Could not send email due to server mail configuration. Please contact via WhatsApp.', 'migratex' )
			);
		}

		if ( '' !== $done_key ) {
			set_transient( $done_key, 1, 10 * MINUTE_IN_SECONDS );
		}

		// Only a message that actually left counts against the limit.
		set_transient( $key, $sent + 1, HOUR_IN_SECONDS );

		return Response::data( array( 'message' => __( 'Thank you! Your feedback has been sent.', 'migratex' ) ) );
	}
}
