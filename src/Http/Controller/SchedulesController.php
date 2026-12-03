<?php

namespace MigrateX\Http\Controller;

use MigrateX\Http\HttpException;
use MigrateX\Http\Request;
use MigrateX\Http\Response;
use MigrateX\Schedule\Scheduler;
use MigrateX\Schedule\ScheduleSettings;

/**
 * Saves the Schedules screen. Reaches this point only through Router, so login, nonce and the
 * manage_options capability have already been checked by Guard, like every other route.
 */
final class SchedulesController extends Controller {

	/** Every setting the form sends. Anything else in the request is ignored. */
	public const FIELDS = array( 'enabled', 'frequency', 'hour', 'minute', 'weekday', 'monthday', 'retention_enabled', 'retention_max', 'retention_manual', 'notify_email', 'notify_success', 'notify_failure' );

	public function save( Request $request ): Response {
		$input = array();
		foreach ( self::FIELDS as $field ) {
			$value = $request->scalar( $field );
			if ( null !== $value ) {
				$input[ $field ] = $value;
			}
		}

		list( $settings, $errors ) = ScheduleSettings::validate( $input );
		if ( $errors ) {
			throw new HttpException( 'om_schedule_invalid', esc_html( $errors[0] ), 400 );
		}

		ScheduleSettings::save( $settings );
		$next = Scheduler::apply( $settings );

		return Response::data( self::payload( $settings, $next, __( 'Schedule saved.', 'migratex' ) ) );
	}

	/**
	 * What the page needs to redraw itself after a save.
	 *
	 * @param array<string,mixed> $settings
	 * @return array<string,mixed>
	 */
	public static function payload( array $settings, ?int $next, string $message ): array {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		return array(
			'message'    => $message,
			'settings'   => $settings,
			'next_run'   => $next,
			'next_human' => null === $next ? '' : wp_date( $format, $next ),
			'timezone'   => wp_timezone_string(),
		);
	}
}
