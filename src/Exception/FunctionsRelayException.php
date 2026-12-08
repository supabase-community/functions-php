<?php

declare(strict_types=1);

namespace Supabase\Functions\Exception;

use Psr\Http\Message\ResponseInterface;

final class FunctionsRelayException extends FunctionsException
{
    public function __construct(
        public readonly int $status,
        public readonly string $responseBody,
        public readonly ResponseInterface $response,
        ?string $message = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message ?? "Relay error invoking the Edge Function ({$status})", $status, $previous);
    }
}
