<?php

declare(strict_types=1);

namespace Supabase\Functions;

use Psr\Http\Message\ResponseInterface;

final readonly class FunctionsResponse
{
    public function __construct(
        public mixed $data,
        public int $status,
        public ResponseInterface $rawResponse,
    ) {}

    public function text(): string
    {
        $stream = $this->rawResponse->getBody();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        return (string) $stream;
    }

    public function raw(): ResponseInterface
    {
        return $this->rawResponse;
    }
}
