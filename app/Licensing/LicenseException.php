<?php

declare(strict_types=1);

namespace App\Licensing;

use RuntimeException;

/** A licensing step that did not work; the message is written for an administrator. */
final class LicenseException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $revoked = false)
    {
        parent::__construct($message);
    }
}
