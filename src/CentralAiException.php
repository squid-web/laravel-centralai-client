<?php

namespace SquidWeb\CentralAi;

use RuntimeException;

/**
 * An error from Central AI. `errorCode` is the code from `{"error": {"code", "message"}}`
 * (e.g. ip_not_allowed, budget_exceeded, invalid_request) or, for a failed job, the
 * job's `error.code`.
 */
class CentralAiException extends RuntimeException
{
    /** @param array<string, mixed> $details */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 0,
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }
}
