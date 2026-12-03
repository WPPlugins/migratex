<?php

namespace MigrateX;

use MigrateX\Admin\ExposureNotice;
use MigrateX\Admin\Menu;
use MigrateX\Export\ExportPipeline;
use MigrateX\Filesystem\Paths;
use MigrateX\Http\Download;
use MigrateX\Http\Router;
use MigrateX\Import\ImportPipeline;
use MigrateX\Job\Janitor;
use MigrateX\Job\JobRunner;
use MigrateX\Job\JobStore;
use MigrateX\Remote\Auth;
use MigrateX\Remote\OptionStore;
use MigrateX\Remote\RemoteStreamController;
use MigrateX\Reset\ResetPipeline;
use MigrateX\Schedule\Scheduler;
use MigrateX\Support\Hookable;

/**
 * Composition root. Owns the shared services and boots every module once.
 */
final class Plugin {

	/** @var Plugin|null */
	private static $instance = null;

	/** @var bool */
	private $booted = false;

	/** @var JobStore|null */
	private $store = null;

	/** @var JobRunner|null */
	private $runner = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		foreach ( $this->modules() as $module ) {
			$module->register();
		}
	}

	/**
	 * Lazily built so that merely loading the plugin never touches the filesystem.
	 */
	public function jobStore(): JobStore {
		if ( null === $this->store ) {
			$this->store = new JobStore( Paths::jobs() );
		}

		return $this->store;
	}

	public function jobRunner(): JobRunner {
		if ( null === $this->runner ) {
			$this->runner = new JobRunner(
				$this->jobStore(),
				array(
					'export' => new ExportPipeline(),
					'import' => new ImportPipeline(),
					'reset'  => new ResetPipeline(),
				)
			);
		}

		return $this->runner;
	}

	/**
	 * @return Hookable[]
	 */
	private function modules(): array {
		return array(
			new Router( $this ),
			new Menu( $this ),
			new Download(),
			new ExposureNotice(),
			new RemoteStreamController( new Auth( new OptionStore() ) ),
			new Janitor( $this ),
			new Scheduler( $this ),
		);
	}
}
