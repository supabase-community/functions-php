<?php

declare(strict_types=1);

namespace Supabase\Functions\Exception;

use Psr\Http\Message\ResponseInterface;

final class FunctionsHttpException extends FunctionsException
{
    public function __construct(
        public readonly int $status,
        public readonly string $responseBody,
        public readonly ResponseInterface $response,
        ?string $message = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message ?? "Edge Function returned a non-2xx status code ({$status})", $status, $previous);
    }
}
