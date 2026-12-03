<?php

namespace MigrateX\Archive;

/**
 * The archive file is not in the state this writer left it in, which means another process is
 * writing to it. Not a failure of the export: the caller backs off and retries from its last
 * committed offset, because the file is the only thing both writers could corrupt.
 */
final class ArchiveConflictException extends \RuntimeException {
}
