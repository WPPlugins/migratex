<?php

namespace MigrateX\Http\Controller;

use MigrateX\Export\ExportOptions;
use MigrateX\Http\Request;
use MigrateX\Http\Response;

final class ExportController extends Controller {

	/**
	 * Creates an export job, or re-attaches to the user's unfinished one so that
	 * a page reload or second tab resumes instead of starting a competing export.
	 * Does no work itself; the pump's first tick starts the pipeline.
	 */
	public function start( Request $request ): Response {
		$job = $this->store->findActive( 'export', get_current_user_id() );

		if ( null === $job ) {
			$this->assertNoResetRunning();
			$options = ExportOptions::fromJson( $request->raw( 'options' ) );

			$job = $this->store->create(
				'export',
				get_current_user_id(),
				array(
					'site_url'  => home_url(),
					'site_name' => get_bloginfo( 'name' ),
					'options'   => $options->toArray(),
				)
			);
		}

		return Response::job( $job );
	}

	public function tick( Request $request ): Response {
		$job = $this->ownedJob( $request, 'export' );

		return Response::job( $this->runner->tick( $job ) );
	}
}
