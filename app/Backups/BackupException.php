<?php

declare(strict_types=1);

namespace App\Backups;

use RuntimeException;

/** A backup or a restore that cannot go on. The message is shown to the operator and never holds a secret. */
final class BackupException extends RuntimeException {}
