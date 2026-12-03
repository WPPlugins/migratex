<?php

namespace MigrateX\Http;

/**
 * Thrown by controllers for expected failures. The router turns it into an error envelope.
 */
final class HttpException extends \RuntimeException {

	/** @var string */
	private $error_code;

	/** @var int */
	private $status;

	public function __construct( string $error_code, string $message, int $status = 400 ) {
		parent::__construct( $message );
		$this->error_code = $error_code;
		$this->status     = $status;
	}

	public function errorCode(): string {
		return $this->error_code;
	}

	public function status(): int {
		return $this->status;
	}
}
