<?php

declare(strict_types=1);

namespace App\Support\Outbound;

use App\Modules\ModuleApi;
use RuntimeException;

/**
 * A call through {@see OutboundHttp} failed: no answer in time (status null) or an answer that is not 2xx. The
 * message holds the status only, never the address nor the body of the answer.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::OUTBOUND_SINCE}.
 */
final class OutboundFailed extends RuntimeException
{
    public function __construct(public readonly ?int $status)
    {
        parent::__construct($status === null ? 'The service did not answer in time.' : "The service answered with status {$status}.");
    }
}
