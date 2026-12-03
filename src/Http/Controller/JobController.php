<?php

namespace MigrateX\Http\Controller;

use MigrateX\Http\Request;
use MigrateX\Http\Response;
use MigrateX\Job\Progress;

/**
 * Operations common to export and import jobs.
 */
final class JobController extends Controller {

	/**
	 * Read-only snapshot. Never advances the job, so it is safe to call from a
	 * second tab or after a reload to re-attach the progress UI.
	 */
	public function status( Request $request ): Response {
		return Response::job( $this->ownedJob( $request ) );
	}

	/**
	 * What the progress screen polls, usually while a tick is still running in another request. It reads
	 * the progress files only: it takes no job lock and writes nothing, so it can neither wait for the work
	 * nor hold it up. `since` is the last log line number the page already has.
	 */
	public function progress( Request $request ): Response {
		$job = $this->ownedJob( $request );

		return Response::data( Progress::snapshot( $job, max( 0, $request->int( 'since' ) ) ) );
	}

	public function cancel( Request $request ): Response {
		$job = $this->ownedJob( $request );

		return Response::job( $this->runner->cancel( $job ) );
	}
}
